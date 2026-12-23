<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FinanceSponsor;
use App\Models\FinanceSponsorStudent;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentLedgerEntry;
use App\Models\User;
use App\Services\Finance\StudentBillingService;
use App\Support\FinancePermissions;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceInvoicesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Division $division;
    private User $manager;
    private User $invoiceOnlyUser;
    private Student $student;
    private Enrollment $enrollment;
    private StudentInvoice $invoice;
    private StudentBillingService $billingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الفواتير', 'is_active' => true]);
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
        $this->division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $this->manager = $this->createUser('مدير الفرع');
        $this->invoiceOnlyUser = $this->createUserWithPermissions('محرر فواتير', [
            FinancePermissions::VIEW_INVOICES,
            FinancePermissions::MANAGE_INVOICES,
        ]);

        $studentUser = $this->createUser('طالب');
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $this->enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $this->enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-TST-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 50000,
            'net_total' => 50000,
            'paid_total' => 0,
            'remaining_balance' => 50000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        $this->billingService = app(StudentBillingService::class);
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

    private function createUserWithPermissions(string $roleName, array $permissionNames): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $permissionIds = Permission::whereIn('name', $permissionNames)->pluck('id')->all();
        $role->permissions()->sync($permissionIds);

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

    public function test_cancel_invoice_is_blocked_when_active_sponsorship_exists(): void
    {
        $sponsor = FinanceSponsor::create([
            'branch_id' => $this->branch->id,
            'name' => 'مؤسسة اختبار الكفالات',
            'sponsor_type' => 'charity',
            'is_active' => true,
            'created_by' => $this->manager->id,
        ]);

        FinanceSponsorStudent::create([
            'branch_id' => $this->branch->id,
            'sponsor_id' => $sponsor->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 10000,
            'sponsored_amount' => 10000,
            'paid_amount' => 0,
            'remaining_amount' => 10000,
            'status' => FinanceSponsorStudent::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'created_by' => $this->manager->id,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->billingService->cancelInvoice($this->invoice, $this->manager->id, 'اختبار منع الإلغاء');
    }

    public function test_add_discount_strips_auto_approve_without_manage_discounts_permission(): void
    {
        $this->actingAs($this->invoiceOnlyUser)
            ->post(route('finance.invoices.discounts.store', $this->invoice->id), [
                'title' => 'خصم اختبار صلاحية',
                'type' => 'fixed',
                'value' => 5000,
                'auto_approve' => true,
            ])
            ->assertRedirect();

        $pending = StudentDiscount::where('invoice_id', $this->invoice->id)
            ->where('title', 'خصم اختبار صلاحية')
            ->firstOrFail();

        $this->assertSame(StudentDiscount::STATUS_PENDING, $pending->status);

        $this->actingAs($this->manager)
            ->post(route('finance.invoices.discounts.store', $this->invoice->id), [
                'title' => 'خصم مدير معتمد فوراً',
                'type' => 'fixed',
                'value' => 5000,
                'auto_approve' => true,
            ])
            ->assertRedirect();

        $approved = StudentDiscount::where('invoice_id', $this->invoice->id)
            ->where('title', 'خصم مدير معتمد فوراً')
            ->firstOrFail();

        $this->assertSame(StudentDiscount::STATUS_APPROVED, $approved->status);
    }

    public function test_invoices_index_sorting_and_csv_export(): void
    {
        $student2User = $this->createUser('طالب');
        $student2 = Student::create(['user_id' => $student2User->id, 'transport_subscription' => false]);
        $enrollment2 = Enrollment::create([
            'student_id' => $student2->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student2->id,
            'enrollment_id' => $enrollment2->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-TST-HIGH',
            'issue_date' => now()->toDateString(),
            'subtotal' => 120000,
            'net_total' => 120000,
            'paid_total' => 0,
            'remaining_balance' => 120000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        $response = $this->actingAs($this->manager)
            ->get(route('finance.invoices.index', ['sort' => 'highest_remaining', 'academic_year_id' => $this->year->id]));

        $response->assertOk();
        $firstInvoiceNumber = $response->viewData('page')['props']['invoices']['data'][0]['invoice_number'] ?? null;
        $this->assertSame('INV-TST-HIGH', $firstInvoiceNumber);

        $csvResponse = $this->actingAs($this->manager)
            ->get(route('finance.invoices.export-csv', ['sort' => 'highest_remaining', 'academic_year_id' => $this->year->id]));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
    }

    public function test_revoke_approved_discount_reopens_installment_and_logs_debit_reversal(): void
    {
        $installment = StudentInstallment::create([
            'invoice_id' => $this->invoice->id,
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => now()->addDays(10)->toDateString(),
            'amount' => 50000,
            'paid_amount' => 0,
            'remaining_amount' => 50000,
            'status' => StudentInstallment::STATUS_PENDING,
        ]);

        // Full discount closes remaining balance to 0
        $discount = $this->billingService->addDiscount($this->invoice, [
            'title' => 'خصم سداد مبكر كامل',
            'type' => 'fixed',
            'value' => 50000,
            'auto_approve' => true,
        ], $this->manager->id);

        $this->assertSame(0.0, (float) $this->invoice->fresh()->remaining_balance);
        $this->assertSame(0.0, (float) $installment->fresh()->remaining_amount);

        // User without MANAGE_DISCOUNTS is forbidden
        $this->actingAs($this->invoiceOnlyUser)
            ->post(route('finance.discounts.revoke', $discount->id), [
                'reason' => 'محاولة بدون صلاحية',
            ])
            ->assertForbidden();

        // Manager revokes approved discount
        $this->actingAs($this->manager)
            ->post(route('finance.discounts.revoke', $discount->id), [
                'reason' => 'عدم السداد خلال المهلة',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(StudentDiscount::STATUS_REJECTED, $discount->fresh()->status);
        $this->assertSame(50000.0, (float) $this->invoice->fresh()->net_total);
        $this->assertSame(50000.0, (float) $this->invoice->fresh()->remaining_balance);
        $this->assertSame(50000.0, (float) $installment->fresh()->remaining_amount);
        $this->assertSame(StudentInstallment::STATUS_PENDING, $installment->fresh()->status);

        $reversalEntry = StudentLedgerEntry::where('reference_type', StudentDiscount::class)
            ->where('reference_id', $discount->id)
            ->where('entry_type', StudentLedgerEntry::TYPE_VOID)
            ->first();

        $this->assertNotNull($reversalEntry);
        $this->assertSame(50000.0, (float) $reversalEntry->debit);
    }

    public function test_revoke_discount_linked_to_active_sponsor_is_rejected(): void
    {
        $discount = $this->billingService->addDiscount($this->invoice, [
            'title' => 'منحة جهة مانحة',
            'type' => 'fixed',
            'value' => 15000,
            'auto_approve' => true,
        ], $this->manager->id);

        $sponsor = FinanceSponsor::create([
            'branch_id' => $this->branch->id,
            'name' => 'مؤسسة كفالة',
            'sponsor_type' => 'charity',
            'is_active' => true,
            'created_by' => $this->manager->id,
        ]);

        FinanceSponsorStudent::create([
            'branch_id' => $this->branch->id,
            'sponsor_id' => $sponsor->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'student_discount_id' => $discount->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 15000,
            'sponsored_amount' => 15000,
            'paid_amount' => 0,
            'remaining_amount' => 15000,
            'status' => FinanceSponsorStudent::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'created_by' => $this->manager->id,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->billingService->revokeApprovedDiscount($discount, $this->manager->id, 'اختبار حماية الكفالة');
    }
}
