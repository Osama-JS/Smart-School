<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FinanceTransferVoucher;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceAuditReportsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Branch $otherBranch;
    private AcademicYear $year;
    private AcademicYear $otherYear;
    private Division $division;
    private User $branchManager;
    private User $admin;
    private Student $studentA;
    private Student $studentB;
    private StudentInvoice $invoiceA;
    private StudentInvoice $invoiceB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الرقابة 1', 'is_active' => true]);
        $this->otherBranch = Branch::create(['name' => 'فرع الرقابة 2', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $this->otherYear = AcademicYear::create([
            'branch_id' => $this->otherBranch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'الأول']);
        $this->division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $this->branchManager = $this->createUser('مدير الفرع', $this->branch->id);
        $this->admin = $this->createUser('مدير النظام', $this->branch->id);

        $this->studentA = Student::create(['user_id' => $this->createUser('طالب', $this->branch->id)->id, 'transport_subscription' => false]);
        $this->studentB = Student::create(['user_id' => $this->createUser('طالب', $this->branch->id)->id, 'transport_subscription' => false]);

        $enA = Enrollment::create([
            'student_id' => $this->studentA->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year->id,
            'status' => 'active',
        ]);
        $enB = Enrollment::create([
            'student_id' => $this->studentB->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year->id,
            'status' => 'active',
        ]);

        $this->invoiceA = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->studentA->id,
            'enrollment_id' => $enA->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-AUD-1',
            'issue_date' => now()->toDateString(),
            'subtotal' => 1000,
            'discount_total' => 100,
            'tax_total' => 0,
            'net_total' => 900,
            'paid_total' => 300,
            'remaining_balance' => 600,
            'status' => StudentInvoice::STATUS_PARTIAL,
        ]);

        $this->invoiceB = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->studentB->id,
            'enrollment_id' => $enB->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-AUD-2',
            'issue_date' => now()->toDateString(),
            'subtotal' => 500,
            'discount_total' => 0,
            'tax_total' => 0,
            'net_total' => 500,
            'paid_total' => 0,
            'remaining_balance' => 500,
            'status' => StudentInvoice::STATUS_OVERDUE,
        ]);
    }

    public function test_branches_comparison_guard_blocks_branch_manager_and_allows_admin(): void
    {
        // Branch manager gets redirected/fallback to voided_refunds on index
        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.index', ['tab' => 'branches_comparison']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'voided_refunds')
                ->where('branchesComparisonReport', null)
                ->where('voidedRefundsReport', fn ($v) => $v !== null)
            );

        // Branch manager gets 403 on cross-branch CSV export
        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.branches-comparison.csv'))
            ->assertForbidden();

        // Admin sees cross-branch comparison matched by academic year name
        $otherUser = $this->createUser('طالب', $this->otherBranch->id);
        $otherStudent = Student::create(['user_id' => $otherUser->id, 'transport_subscription' => false]);
        $otherSection = Section::create(['branch_id' => $this->otherBranch->id, 'name' => 'أساسي 2']);
        $otherGrade = Grade::create(['branch_id' => $this->otherBranch->id, 'section_id' => $otherSection->id, 'name' => 'الأول 2']);
        $otherDivision = Division::create([
            'branch_id' => $this->otherBranch->id,
            'grade_id' => $otherGrade->id,
            'academic_year_id' => $this->otherYear->id,
            'name' => 'أ',
        ]);
        $otherEn = Enrollment::create([
            'student_id' => $otherStudent->id,
            'division_id' => $otherDivision->id,
            'academic_year_id' => $this->otherYear->id,
            'status' => 'active',
        ]);
        StudentInvoice::create([
            'branch_id' => $this->otherBranch->id,
            'student_id' => $otherStudent->id,
            'enrollment_id' => $otherEn->id,
            'academic_year_id' => $this->otherYear->id,
            'invoice_number' => 'INV-AUD-B2',
            'issue_date' => now()->toDateString(),
            'subtotal' => 2000,
            'discount_total' => 200,
            'tax_total' => 0,
            'net_total' => 1800,
            'paid_total' => 1000,
            'remaining_balance' => 800,
            'status' => StudentInvoice::STATUS_PARTIAL,
        ]);

        $this->actingAs($this->admin)
            ->get(route('finance.reports.index', [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'tab' => 'branches_comparison',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'branches_comparison')
                ->where('branchesComparisonReport.academic_year_name', '2026-2027')
                ->where('branchesComparisonReport.grand_totals.total_billed', 3200)
                ->where('branchesComparisonReport.grand_totals.total_discounts', 300)
                ->where('branchesComparisonReport.grand_totals.total_collected', 1300)
                ->where('voidedRefundsReport', null)
                ->where('transfersReport', null)
                ->where('financialHoldsReport', null)
            );

        $csv = $this->actingAs($this->admin)->get(route('finance.reports.branches-comparison.csv', [
            'academic_year_id' => $this->year->id,
        ]));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_voided_and_refunds_report_filters_and_csv_export(): void
    {
        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->studentA->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RCP-VOID-1',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 250,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_VOIDED,
            'void_reason' => 'خطأ في المبلغ',
            'received_by' => $this->branchManager->id,
            'voided_by' => $this->admin->id,
            'voided_at' => now(),
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->studentA->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RCP-REF-1',
            'direction' => StudentPayment::DIRECTION_REFUND,
            'amount' => 100,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'notes' => 'استرداد زيادة',
            'received_by' => $this->branchManager->id,
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->studentA->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RCP-OK-1',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 300,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->branchManager->id,
        ]);

        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.index', [
                'tab' => 'voided_refunds',
                'academic_year_id' => $this->year->id,
                'from_date' => now()->subDays(2)->toDateString(),
                'to_date' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('voidedRefundsReport.summary.total_count', 2)
                ->where('voidedRefundsReport.summary.voided_count', 1)
                ->where('voidedRefundsReport.summary.voided_amount', 250)
                ->where('voidedRefundsReport.summary.refund_count', 1)
                ->where('voidedRefundsReport.summary.refund_amount', 100)
                ->where('voidedRefundsReport.summary.total_impact_amount', 350)
            );

        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.index', [
                'tab' => 'voided_refunds',
                'audit_record_type' => 'voided',
                'from_date' => now()->subDays(2)->toDateString(),
                'to_date' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('voidedRefundsReport.summary.total_count', 1)
                ->where('voidedRefundsReport.rows.0.receipt_number', 'RCP-VOID-1')
            );

        $csv = $this->actingAs($this->branchManager)->get(route('finance.reports.voided-refunds.csv'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_transfers_report_filters_and_csv_export(): void
    {
        FinanceTransferVoucher::create([
            'branch_id' => $this->branch->id,
            'voucher_number' => 'TRV-1',
            'transfer_type' => FinanceTransferVoucher::TYPE_REMAINING_FEES,
            'transfer_date' => now()->toDateString(),
            'amount' => 200,
            'status' => FinanceTransferVoucher::STATUS_POSTED,
            'review_status' => FinanceTransferVoucher::REVIEW_UNREVIEWED,
            'source_student_id' => $this->studentA->id,
            'source_invoice_id' => $this->invoiceA->id,
            'source_academic_year_id' => $this->year->id,
            'target_student_id' => $this->studentB->id,
            'target_invoice_id' => $this->invoiceB->id,
            'target_academic_year_id' => $this->year->id,
            'reason' => 'نقل رسوم',
            'created_by' => $this->branchManager->id,
        ]);

        FinanceTransferVoucher::create([
            'branch_id' => $this->branch->id,
            'voucher_number' => 'TRV-2',
            'transfer_type' => FinanceTransferVoucher::TYPE_PAID_AMOUNT,
            'transfer_date' => now()->toDateString(),
            'amount' => 150,
            'status' => FinanceTransferVoucher::STATUS_REVERSED,
            'review_status' => FinanceTransferVoucher::REVIEW_FLAGGED,
            'source_student_id' => $this->studentA->id,
            'source_invoice_id' => $this->invoiceA->id,
            'source_academic_year_id' => $this->year->id,
            'target_student_id' => $this->studentB->id,
            'target_invoice_id' => $this->invoiceB->id,
            'target_academic_year_id' => $this->year->id,
            'reason' => 'نقل دفعة',
            'reversal_reason' => 'خطأ في الطالب الهدف',
            'created_by' => $this->branchManager->id,
            'reversed_by' => $this->admin->id,
            'reversed_at' => now(),
        ]);

        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.index', [
                'tab' => 'transfers_report',
                'academic_year_id' => $this->year->id,
                'from_date' => now()->subDays(2)->toDateString(),
                'to_date' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('transfersReport.summary.total_count', 2)
                ->where('transfersReport.summary.posted_count', 1)
                ->where('transfersReport.summary.reversed_count', 1)
                ->where('transfersReport.summary.remaining_fees_amount', 200)
                ->where('transfersReport.summary.paid_amount_total', 0)
                ->where('transfersReport.summary.unreviewed_count', 1)
                ->where('transfersReport.summary.flagged_count', 1)
            );

        $csv = $this->actingAs($this->branchManager)->get(route('finance.reports.transfers.csv'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_financial_holds_report_classifies_statuses_and_exports_csv(): void
    {
        // Blocked student
        $enA = Enrollment::where('student_id', $this->studentA->id)->firstOrFail();
        $enA->update(['is_result_blocked' => true]);

        StudentInstallment::create([
            'invoice_id' => $this->invoiceA->id,
            'branch_id' => $this->branch->id,
            'student_id' => $this->studentA->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => now()->subDays(40)->toDateString(),
            'amount' => 400,
            'paid_amount' => 0,
            'remaining_amount' => 400,
            'status' => StudentInstallment::STATUS_OVERDUE,
        ]);

        // Active override student
        $enB = Enrollment::where('student_id', $this->studentB->id)->firstOrFail();
        $enB->update([
            'is_result_blocked' => false,
            'financial_block_override' => true,
            'financial_block_override_until' => now()->addDays(10)->toDateString(),
            'financial_block_override_reason' => 'وعد بالسداد',
            'financial_block_override_by' => $this->admin->id,
        ]);

        // Expired override student
        $studentC = Student::create(['user_id' => $this->createUser('طالب', $this->branch->id)->id, 'transport_subscription' => false]);
        Enrollment::create([
            'student_id' => $studentC->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year->id,
            'status' => 'active',
            'is_result_blocked' => false,
            'financial_block_override' => true,
            'financial_block_override_until' => now()->subDays(5)->toDateString(),
            'financial_block_override_reason' => 'مهلة منتهية',
            'financial_block_override_by' => $this->admin->id,
        ]);

        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.index', [
                'tab' => 'financial_holds',
                'academic_year_id' => $this->year->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('financialHoldsReport.summary.total_count', 3)
                ->where('financialHoldsReport.summary.blocked_count', 1)
                ->where('financialHoldsReport.summary.active_override_count', 1)
                ->where('financialHoldsReport.summary.expired_override_count', 1)
                ->where('financialHoldsReport.summary.total_overdue_amount', 400)
            );

        $this->actingAs($this->branchManager)
            ->get(route('finance.reports.index', [
                'tab' => 'financial_holds',
                'academic_year_id' => $this->year->id,
                'hold_status' => 'active_override',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('financialHoldsReport.summary.total_count', 1)
                ->where('financialHoldsReport.rows.0.student_id', $this->studentB->id)
            );

        $csv = $this->actingAs($this->branchManager)->get(route('finance.reports.financial-holds.csv'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    private function createUser(string $roleName, int $branchId): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        return User::create([
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'is_active' => true,
        ]);
    }
}
