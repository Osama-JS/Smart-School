<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\DiscountRule;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\InstallmentPlan;
use App\Models\InstallmentPlanItem;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\FinancialHoldService;
use App\Services\Finance\StudentBillingService;
use App\Services\Finance\StudentLedgerService;
use App\Services\Finance\StudentPaymentService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceServicesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private AcademicYear $prevYearA;
    private Section $sectionA;
    private Grade $gradeA;
    private Division $divisionA;
    private User $accountant;
    private User $parent;
    private Student $student1;
    private Student $student2;
    private Enrollment $enrollment1;
    private Enrollment $enrollment2;

    private FinanceSettingsService $settingsService;
    private StudentLedgerService $ledgerService;
    private FinancialHoldService $holdService;
    private StudentBillingService $billingService;
    private StudentPaymentService $paymentService;
    private FinanceReportService $reportService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->prevYearA = AcademicYear::create([
            'branch_id' => $this->branchA->id,
            'name' => '2025-2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'working_days' => ['Sunday', 'Monday'],
            'is_active' => false,
        ]);

        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday'],
            'is_active' => true,
        ]);

        $this->sectionA = Section::create(['branch_id' => $this->branchA->id, 'name' => 'الأساسي']);
        $this->gradeA = Grade::create(['branch_id' => $this->branchA->id, 'section_id' => $this->sectionA->id, 'name' => 'الأول']);
        $this->divisionA = Division::create([
            'branch_id' => $this->branchA->id,
            'grade_id' => $this->gradeA->id,
            'academic_year_id' => $this->yearA->id,
            'name' => 'أ',
        ]);

        $this->accountant = $this->createUser('محاسب', $this->branchA);
        $this->parent = $this->createUser('ولي أمر', $this->branchA);
        [$this->student1, $this->enrollment1] = $this->createStudent($this->branchA, true);
        [$this->student2, $this->enrollment2] = $this->createStudent($this->branchA, false);

        DB::table('parent_student')->insert([
            ['parent_id' => $this->parent->id, 'student_id' => $this->student1->id, 'relationship_type' => 'father', 'created_at' => now(), 'updated_at' => now()],
            ['parent_id' => $this->parent->id, 'student_id' => $this->student2->id, 'relationship_type' => 'father', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->settingsService = app(FinanceSettingsService::class);
        $this->ledgerService = app(StudentLedgerService::class);
        $this->holdService = app(FinancialHoldService::class);
        $this->billingService = app(StudentBillingService::class);
        $this->paymentService = app(StudentPaymentService::class);
        $this->reportService = app(FinanceReportService::class);
    }

    private function createUser(string $roleName, Branch $branch): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function createStudent(Branch $branch, bool $transport): array
    {
        $user = $this->createUser('طالب', $branch);
        $student = Student::create(['user_id' => $user->id, 'transport_subscription' => $transport]);
        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $this->divisionA->id,
            'academic_year_id' => $this->yearA->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        return [$student, $enrollment];
    }

    public function test_sequential_numbering_and_tax_resolution(): void
    {
        $inv1 = $this->settingsService->generateInvoiceNumber($this->branchA->id, 2026);
        $this->assertSame('INV-2026-0001', $inv1);
        $rec1 = $this->settingsService->generateReceiptNumber($this->branchA->id, StudentPayment::DIRECTION_PAYMENT, 2026);
        $ref1 = $this->settingsService->generateReceiptNumber($this->branchA->id, StudentPayment::DIRECTION_REFUND, 2026);
        $this->assertSame('REC-2026-0001', $rec1);
        $this->assertSame('REF-2026-0001', $ref1);

        $setting = $this->settingsService->updateForBranch($this->branchA->id, [
            'vat_enabled' => true,
            'vat_rate' => 15.00,
        ]);

        $tuition = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branchA->id)
            ->where('code', 'TUITION')
            ->firstOrFail();
        $tuition->update(['is_taxable' => true]);

        $this->assertSame(15.0, $this->settingsService->resolveTaxRate($setting, $tuition));
        $this->assertSame(0.0, $this->settingsService->resolveTaxRate($setting, $tuition, null, true));

        $structure = FeeStructure::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'fee_type_id' => $tuition->id,
            'grade_id' => $this->gradeA->id,
            'amount' => 100000,
            'tax_rate_override' => 5.00,
        ]);
        $this->assertSame(5.0, $this->settingsService->resolveTaxRate($setting, $tuition, $structure));
    }

    public function test_billing_transport_sibling_discount_installments_and_bulk(): void
    {
        $tuition = FeeType::withoutGlobalScope('branch_isolation')->where('branch_id', $this->branchA->id)->where('code', 'TUITION')->firstOrFail();
        $transport = FeeType::withoutGlobalScope('branch_isolation')->where('branch_id', $this->branchA->id)->where('code', 'TRANSPORT')->firstOrFail();

        FeeStructure::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'fee_type_id' => $tuition->id,
            'grade_id' => $this->gradeA->id,
            'amount' => 100000.00,
        ]);
        FeeStructure::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'fee_type_id' => $transport->id,
            'grade_id' => $this->gradeA->id,
            'amount' => 20000.00,
            'applies_only_to_transport_subscribers' => true,
        ]);

        $plan = InstallmentPlan::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'name' => 'ثلاث دفعات',
            'is_default' => true,
        ]);
        InstallmentPlanItem::create(['installment_plan_id' => $plan->id, 'installment_number' => 1, 'title' => 'ق1', 'percentage' => 33.33, 'due_date' => '2026-09-10']);
        InstallmentPlanItem::create(['installment_plan_id' => $plan->id, 'installment_number' => 2, 'title' => 'ق2', 'percentage' => 33.33, 'due_date' => '2026-12-10']);
        InstallmentPlanItem::create(['installment_plan_id' => $plan->id, 'installment_number' => 3, 'title' => 'ق3', 'percentage' => 33.34, 'due_date' => '2027-03-10']);

        $result = $this->billingService->bulkGenerateInvoices(
            $this->branchA->id,
            $this->yearA->id,
            ['grade_id' => $this->gradeA->id],
            [],
            $this->accountant->id
        );
        $this->assertSame(2, $result['created_count']);
        $this->assertSame(0, $result['skipped_count']);

        $secondRun = $this->billingService->bulkGenerateInvoices($this->branchA->id, $this->yearA->id);
        $this->assertSame(0, $secondRun['created_count']);
        $this->assertSame(2, $secondRun['skipped_count']);

        $inv1 = StudentInvoice::withoutGlobalScope('branch_isolation')->with('installments')->where('student_id', $this->student1->id)->firstOrFail();
        $inv2 = StudentInvoice::withoutGlobalScope('branch_isolation')->with('installments')->where('student_id', $this->student2->id)->firstOrFail();

        // student1 has transport: 120,000 subtotal - 10% sibling (12,000) = 108,000
        $this->assertSame(120000.0, (float) $inv1->subtotal);
        $this->assertSame(12000.0, (float) $inv1->discount_total);
        $this->assertSame(108000.0, (float) $inv1->net_total);
        $this->assertSame(108000.0, round((float) $inv1->installments->sum('amount'), 2));

        // student2 has no transport: 100,000 subtotal - 10% sibling (10,000) = 90,000
        $this->assertSame(100000.0, (float) $inv2->subtotal);
        $this->assertSame(90000.0, (float) $inv2->net_total);
        $this->assertSame(90000.0, round((float) $inv2->installments->sum('amount'), 2));
    }

    public function test_fifo_payment_parent_bulk_bank_transfer_void_and_hold_lifecycle(): void
    {
        $this->settingsService->updateForBranch($this->branchA->id, [
            'auto_block_enabled' => true,
            'auto_block_overdue_days' => 5,
            'auto_block_min_amount' => 10000.00,
        ]);

        $plan = InstallmentPlan::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'name' => 'دفعتان',
            'is_default' => true,
        ]);
        InstallmentPlanItem::create([
            'installment_plan_id' => $plan->id,
            'installment_number' => 1,
            'title' => 'ق1 متأخر',
            'percentage' => 50,
            'due_date' => now()->subDays(20)->toDateString(),
        ]);
        InstallmentPlanItem::create([
            'installment_plan_id' => $plan->id,
            'installment_number' => 2,
            'title' => 'ق2 قادم',
            'percentage' => 50,
            'due_date' => now()->addDays(30)->toDateString(),
        ]);

        $inv1 = $this->billingService->createInvoiceForStudent($this->student1, [
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'apply_sibling_discount' => false,
            'items' => [['description' => 'رسوم', 'quantity' => 1, 'unit_amount' => 100000]],
        ], $this->accountant->id);

        // Overdue installment should auto-block enrollment
        $this->assertTrue((bool) $this->enrollment1->fresh()->is_result_blocked);

        // Grant override lifts block temporarily
        $this->holdService->grantOverride($this->enrollment1, $this->accountant->id, 'مهلة أسبوع', now()->addDays(7)->toDateString());
        $this->assertFalse((bool) $this->enrollment1->fresh()->is_result_blocked);

        // Revoke override restores block
        $this->holdService->revokeOverride($this->enrollment1->fresh());
        $this->assertTrue((bool) $this->enrollment1->fresh()->is_result_blocked);

        // Cannot cancel invoice once paid
        $submission = $this->paymentService->submitBankTransfer($this->parent, $this->student1, [
            'invoice_id' => $inv1->id,
            'amount' => 50000,
            'bank_name' => 'بنك تجريبي',
            'reference_no' => 'TR-9988',
            'receipt_image_path' => 'transfers/test.jpg',
        ]);
        $payment = $this->paymentService->approveBankTransfer($submission, $this->accountant->id, 'مطابق');

        // Overdue installment paid -> auto-unblocked!
        $this->assertFalse((bool) $this->enrollment1->fresh()->is_result_blocked);
        $this->assertSame(50000.0, (float) $inv1->fresh()->remaining_balance);
        $this->assertSame(50000.0, $this->ledgerService->getCurrentBalance($this->student1->id, $this->branchA->id));

        // Guard: cancelling paid invoice throws
        $this->expectException(InvalidArgumentException::class);
        $this->billingService->cancelInvoice($inv1->fresh(), $this->accountant->id, 'خطأ');
    }

    public function test_void_payment_refund_and_reports(): void
    {
        $inv1 = $this->billingService->createInvoiceForStudent($this->student1, [
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'apply_sibling_discount' => false,
            'items' => [['description' => 'رسوم', 'quantity' => 1, 'unit_amount' => 80000]],
        ], $this->accountant->id);

        $inv2 = $this->billingService->createInvoiceForStudent($this->student2, [
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'apply_sibling_discount' => false,
            'items' => [['description' => 'رسوم', 'quantity' => 1, 'unit_amount' => 60000]],
        ], $this->accountant->id);

        $bulk = $this->paymentService->recordParentBulkPayment($this->parent, [
            'branch_id' => $this->branchA->id,
            'amount' => 100000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'student_allocations' => [
                ['student_id' => $this->student1->id, 'amount' => 60000],
                ['student_id' => $this->student2->id, 'amount' => 40000],
            ],
        ], $this->accountant->id);
        $this->assertCount(2, $bulk['payments']);
        $this->assertSame(20000.0, $this->ledgerService->getCurrentBalance($this->student1->id, $this->branchA->id));

        // Void student1's payment
        $this->paymentService->voidPayment($bulk['payments'][0], $this->accountant->id, 'خطأ في السند');
        $this->assertSame(80000.0, $this->ledgerService->getCurrentBalance($this->student1->id, $this->branchA->id));
        $this->assertSame(80000.0, (float) $inv1->fresh()->remaining_balance);

        // Refund test on student2
        $this->paymentService->recordRefund($this->student2, [
            'branch_id' => $this->branchA->id,
            'amount' => 5000,
            'direction' => StudentPayment::DIRECTION_REFUND,
        ], $this->accountant->id);
        $this->assertSame(25000.0, $this->ledgerService->getCurrentBalance($this->student2->id, $this->branchA->id));

        // Reports check
        $stats = $this->reportService->getBranchDashboardStats($this->branchA->id, $this->yearA->id);
        $this->assertSame(140000.0, $stats['total_billed']);
        $this->assertSame(40000.0, $stats['total_collected']);

        $exec = $this->reportService->getExecutiveBranchesComparison($this->yearA->id);
        $this->assertCount(2, $exec['branches']);
        $this->assertSame(140000.0, $exec['grand_totals']['total_billed']);
    }
}
