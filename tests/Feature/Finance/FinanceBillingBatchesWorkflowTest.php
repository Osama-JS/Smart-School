<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FinanceBillingBatch;
use App\Models\FinanceSponsor;
use App\Models\FinanceSponsorStudent;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\Finance\StudentBillingService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceBillingBatchesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Division $division;
    private User $manager;
    private StudentBillingService $billingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع دفعات الإنزال', 'is_active' => true]);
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

    private function createStudentWithEnrollment(): array
    {
        $user = $this->createUser('طالب');
        $student = Student::create(['user_id' => $user->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        return [$student, $enrollment];
    }

    public function test_reverse_billing_batch_skips_protected_sponsored_invoice_safely(): void
    {
        [$student1, $enrollment1] = $this->createStudentWithEnrollment();
        [$student2, $enrollment2] = $this->createStudentWithEnrollment();

        $batch = FinanceBillingBatch::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'batch_number' => 'BAT-TST-001',
            'mode' => FinanceBillingBatch::MODE_ANNUAL,
            'issue_date' => now()->toDateString(),
            'proration_percent' => 100,
            'target_count' => 2,
            'created_count' => 2,
            'updated_count' => 0,
            'skipped_count' => 0,
            'total_amount' => 100000,
            'status' => FinanceBillingBatch::STATUS_COMPLETED,
            'created_by' => $this->manager->id,
        ]);

        $invProtected = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student1->id,
            'enrollment_id' => $enrollment1->id,
            'academic_year_id' => $this->year->id,
            'billing_batch_id' => $batch->id,
            'invoice_number' => 'INV-BAT-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 50000,
            'net_total' => 50000,
            'paid_total' => 0,
            'remaining_balance' => 50000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        $invFree = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student2->id,
            'enrollment_id' => $enrollment2->id,
            'academic_year_id' => $this->year->id,
            'billing_batch_id' => $batch->id,
            'invoice_number' => 'INV-BAT-002',
            'issue_date' => now()->toDateString(),
            'subtotal' => 50000,
            'net_total' => 50000,
            'paid_total' => 0,
            'remaining_balance' => 50000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        $sponsor = FinanceSponsor::create([
            'branch_id' => $this->branch->id,
            'name' => 'جهة مانحة للاختبار',
            'sponsor_type' => 'charity',
            'is_active' => true,
            'created_by' => $this->manager->id,
        ]);

        FinanceSponsorStudent::create([
            'branch_id' => $this->branch->id,
            'sponsor_id' => $sponsor->id,
            'student_id' => $student1->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $invProtected->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 10000,
            'sponsored_amount' => 10000,
            'paid_amount' => 0,
            'remaining_amount' => 10000,
            'status' => FinanceSponsorStudent::STATUS_ACTIVE,
            'start_date' => now()->toDateString(),
            'created_by' => $this->manager->id,
        ]);

        $res = $this->billingService->reverseBillingBatch($batch, $this->manager->id, 'تصحيح دفعة');

        $this->assertSame(1, $res['cancelled_count']);
        $this->assertSame(0, $res['skipped_paid_count']);
        $this->assertSame(1, $res['skipped_protected_count']);
        $this->assertSame(FinanceBillingBatch::STATUS_PARTIALLY_REVERSED, $batch->fresh()->status);
        $this->assertSame(StudentInvoice::STATUS_CANCELLED, $invFree->fresh()->status);
        $this->assertSame(StudentInvoice::STATUS_ISSUED, $invProtected->fresh()->status);
    }

    public function test_reverse_and_notify_reject_already_reversed_batch(): void
    {
        $batch = FinanceBillingBatch::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'batch_number' => 'BAT-REV-001',
            'mode' => FinanceBillingBatch::MODE_ANNUAL,
            'issue_date' => now()->toDateString(),
            'proration_percent' => 100,
            'target_count' => 1,
            'created_count' => 1,
            'updated_count' => 0,
            'skipped_count' => 0,
            'total_amount' => 50000,
            'status' => FinanceBillingBatch::STATUS_REVERSED,
            'created_by' => $this->manager->id,
        ]);

        $this->actingAs($this->manager)
            ->post(route('finance.billing.batches.notify', $batch->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->expectException(InvalidArgumentException::class);
        $this->billingService->reverseBillingBatch($batch, $this->manager->id, 'تكرار التراجع');
    }

    public function test_preview_validates_supplementary_fee_type_and_unbilled_csv_exports(): void
    {
        $this->createStudentWithEnrollment();

        $this->actingAs($this->manager)
            ->postJson(route('finance.billing.preview'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'mode' => 'supplementary',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fee_type_id']);

        $csvResponse = $this->actingAs($this->manager)
            ->get(route('finance.billing.unbilled.csv', [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
            ]));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
    }
}
