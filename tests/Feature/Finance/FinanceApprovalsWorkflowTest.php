<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\BankTransferSubmission;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentBillingService;
use App\Services\Finance\StudentPaymentService;
use App\Support\FinancePermissions;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceApprovalsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $parent;
    private User $manager;
    private Student $student;
    private StudentInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع المراجعات', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'أول']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $this->manager = $this->createUser('مدير الفرع');
        $this->parent = $this->createUser('ولي أمر');
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-APP-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 50000,
            'net_total' => 50000,
            'paid_total' => 0,
            'remaining_balance' => 50000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);
    }

    private function createUser(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_permission_flags_hide_unauthorized_tab(): void
    {
        $role = Role::create(['name' => 'مراجع تحويلات فقط']);
        $perm = Permission::where('name', FinancePermissions::REVIEW_BANK_TRANSFERS)->firstOrFail();
        $role->permissions()->attach($perm->id);

        $reviewer = User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => 'مراجع تحويلات',
            'username' => 'rev_' . uniqid(),
            'email' => 'rev_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $response = $this->actingAs($reviewer)->get(route('finance.approvals.index'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Finance/Approvals/Index')
            ->where('can.review_transfers', true)
            ->where('can.manage_discounts', false)
            ->where('filters.tab', 'transfers')
        );
    }

    public function test_duplicate_reference_detection_and_alternate_posting_date(): void
    {
        app(FinanceSettingsService::class)->updateForBranch($this->branch->id, [
            'allow_backdated_payments' => false,
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'receipt_number' => 'REC-EXIST-1',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 10000,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => now()->toDateString(),
            'reference_no' => 'DUP-REF-777',
            'bank_name' => 'بنك الاختبار',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->manager->id,
        ]);

        $sub = BankTransferSubmission::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'parent_user_id' => $this->parent->id,
            'invoice_id' => $this->invoice->id,
            'amount' => 10000,
            'transfer_date' => now()->subDays(5)->toDateString(),
            'bank_name' => 'بنك الاختبار',
            'reference_no' => 'DUP-REF-777',
            'receipt_image_path' => 'finance/transfers/test.jpg',
            'status' => BankTransferSubmission::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->manager)->get(route('finance.approvals.index'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('transfers.0.is_duplicate_reference', true)
        );

        // Approve using today's posting_date even though transfer_date is backdated
        $payment = app(StudentPaymentService::class)->approveBankTransfer(
            $sub,
            $this->manager->id,
            'اعتماد بتاريخ اليوم',
            now()->toDateString()
        );

        $this->assertSame(now()->toDateString(), $payment->payment_date->toDateString());
        $this->assertStringContainsString('تاريخ التحويل الأصلي', (string) $payment->notes);
    }

    public function test_approve_discount_rejects_cancelled_invoice(): void
    {
        $this->invoice->update(['status' => StudentInvoice::STATUS_CANCELLED]);

        $discount = StudentDiscount::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $this->invoice->id,
            'title' => 'خصم اختبار',
            'type' => 'fixed',
            'value' => 5000,
            'calculated_amount' => 5000,
            'status' => StudentDiscount::STATUS_PENDING,
            'requested_by' => $this->manager->id,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(StudentBillingService::class)->approveDiscount($discount, $this->manager->id);
    }
}
