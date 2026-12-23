<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\DiscountRule;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceReportsOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Branch $otherBranch;
    private AcademicYear $year;
    private Grade $otherGrade;
    private Division $otherDivision;
    private User $manager;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع التقارير 1', 'is_active' => true]);
        $this->otherBranch = Branch::create(['name' => 'فرع التقارير 2', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $otherYear = AcademicYear::create([
            'branch_id' => $this->otherBranch->id,
            'name' => '2026-2027-B2',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $otherSection = Section::create(['branch_id' => $this->otherBranch->id, 'name' => 'أساسي 2']);
        $this->otherGrade = Grade::create([
            'branch_id' => $this->otherBranch->id,
            'section_id' => $otherSection->id,
            'name' => 'أول فرع 2',
        ]);
        $this->otherDivision = Division::create([
            'branch_id' => $this->otherBranch->id,
            'grade_id' => $this->otherGrade->id,
            'academic_year_id' => $otherYear->id,
            'name' => 'أ',
        ]);

        $this->manager = $this->createUser('مدير الفرع', $this->branch->id);
        $studentUser = $this->createUser('طالب', $this->branch->id);
        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'transport_subscription' => false,
        ]);
    }

    public function test_index_lazy_loads_only_active_tab_report(): void
    {
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'collection']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Reports/Index')
                ->where('collectionReport', fn ($v) => $v !== null)
                ->where('agingReport', null)
                ->where('generalReport', null)
                ->where('nonPayersReport', null)
            );

        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'aging']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Reports/Index')
                ->where('agingReport', fn ($v) => $v !== null)
                ->where('collectionReport', null)
                ->where('generalReport', null)
            );

        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'general']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Reports/Index')
                ->where('generalReport', fn ($v) => $v !== null)
                ->where('collectionReport', null)
                ->where('agingReport', null)
            );
    }

    public function test_collection_csv_exports_arabic_direction_and_payment_method(): void
    {
        StudentPayment::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RV-REP-001',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 25000,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'review_status' => StudentPayment::REVIEW_UNREVIEWED,
            'received_by' => $this->manager->id,
        ]);

        $res = $this->actingAs($this->manager)->get(route('finance.reports.collection.csv', [
            'branch_id' => $this->branch->id,
            'from_date' => now()->startOfMonth()->toDateString(),
            'to_date' => now()->toDateString(),
        ]));

        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('RV-REP-001', $csv);
        $this->assertStringContainsString('قبض', $csv);
        $this->assertStringContainsString('تحويل بنكي', $csv);
    }

    public function test_remind_endpoints_enforce_branch_isolation_and_handle_zero_matches(): void
    {
        $this->actingAs($this->manager)
            ->post(route('finance.reports.aging.remind'), [
                'branch_id' => $this->branch->id,
                'grade_id' => $this->otherGrade->id,
                'min_days_overdue' => 10,
            ])
            ->assertSessionHasErrors('grade_id');

        $this->actingAs($this->manager)
            ->post(route('finance.reports.aging.remind'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'min_days_overdue' => 30,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($this->manager)
            ->post(route('finance.reports.non-payers.remind'), [
                'branch_id' => $this->branch->id,
                'division_id' => $this->otherDivision->id,
            ])
            ->assertSessionHasErrors('division_id');
    }

    public function test_discounts_tab_lazy_loads_filters_and_exports_csv(): void
    {
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'أول']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);
        $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-DISC-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 100000,
            'discount_total' => 10000,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 90000,
            'paid_total' => 0,
            'remaining_balance' => 90000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);

        $rule = DiscountRule::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'خصم إخوة اختباري',
            'type' => 'percentage',
            'value' => 10,
            'rule_kind' => 'sibling',
            'is_active' => true,
        ]);

        StudentDiscount::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $invoice->id,
            'discount_rule_id' => $rule->id,
            'title' => 'خصم إخوة',
            'type' => 'percentage',
            'value' => 10,
            'calculated_amount' => 10000,
            'reason' => 'وجود أخ مسجل',
            'status' => StudentDiscount::STATUS_APPROVED,
            'requested_by' => $this->manager->id,
            'approved_by' => $this->manager->id,
            'approved_at' => now(),
        ]);

        StudentDiscount::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $invoice->id,
            'title' => 'خصم معلق',
            'type' => 'fixed',
            'value' => 5000,
            'calculated_amount' => 5000,
            'reason' => 'طلب ولي أمر',
            'status' => StudentDiscount::STATUS_PENDING,
            'requested_by' => $this->manager->id,
        ]);

        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'discounts']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Reports/Index')
                ->where('discountsReport.totals.approved_count', 1)
                ->where('discountsReport.totals.approved_amount', 10000)
                ->where('discountsReport.totals.pending_count', 1)
                ->where('discountsReport.totals.pending_amount', 5000)
                ->where('collectionReport', null)
            );

        $csvRes = $this->actingAs($this->manager)->get(route('finance.reports.discounts.csv', [
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'discount_status' => 'approved',
        ]));
        $csvRes->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('INV-DISC-001', $csv);
        $this->assertStringContainsString('خصم إخوة اختباري', $csv);
        $this->assertStringContainsString('معتمد', $csv);
        $this->assertStringNotContainsString('خصم معلق', $csv);
    }

    public function test_four_new_discount_sub_reports_lazy_load_compute_variances_and_export_csv(): void
    {
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'ثاني']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'ب',
        ]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);
        $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-DISC-SUB-01',
            'issue_date' => now()->toDateString(),
            'subtotal' => 200000,
            'discount_total' => 35000,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 165000,
            'paid_total' => 0,
            'remaining_balance' => 165000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);

        // Rule standard rate = 10%
        $pctRule = DiscountRule::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'خصم تفوق قياسي',
            'type' => 'percentage',
            'value' => 10,
            'rule_kind' => 'merit',
            'is_active' => true,
        ]);

        // Fixed discount = 10,000
        StudentDiscount::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $invoice->id,
            'title' => 'منحة مقطوعة',
            'type' => 'fixed',
            'value' => 10000,
            'calculated_amount' => 10000,
            'reason' => 'قرار إداري',
            'status' => StudentDiscount::STATUS_APPROVED,
            'requested_by' => $this->manager->id,
            'approved_by' => $this->manager->id,
            'approved_at' => now(),
        ]);

        // Percentage discount with BOTH rate mismatch (15% vs 10% rule) AND amount variance (25,000 vs 30,000 expected on 200,000)
        StudentDiscount::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $invoice->id,
            'discount_rule_id' => $pctRule->id,
            'title' => 'خصم تفوق معدل',
            'type' => 'percentage',
            'value' => 15,
            'calculated_amount' => 25000,
            'reason' => 'تقدير خاص',
            'status' => StudentDiscount::STATUS_APPROVED,
            'requested_by' => $this->manager->id,
            'approved_by' => $this->manager->id,
            'approved_at' => now(),
        ]);

        // 1. Summary tab
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'discounts_summary']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('discountsSummaryReport.totals.fixed_total', 10000)
                ->where('discountsSummaryReport.totals.percentage_total', 25000)
                ->where('discountsSummaryReport.totals.total_discounts', 35000)
                ->where('fixedDiscountsReport', null)
            );

        // 2. Fixed detailed tab
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'discounts_fixed']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('fixedDiscountsReport.totals.total_count', 1)
                ->where('fixedDiscountsReport.totals.approved_amount', 10000)
                ->where('percentageDiscountsReport', null)
            );

        // 3. Percentage detailed tab + percent filter
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', [
                'branch_id' => $this->branch->id,
                'tab' => 'discounts_percentage',
                'discount_percent' => 15,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('percentageDiscountsReport.totals.total_count', 1)
                ->where('percentageDiscountsReport.totals.approved_amount', 25000)
                ->where('percentageDiscountsReport.tiers.0.percent', 15)
                ->where('percentageVariancesReport', null)
            );

        // 4. Variances audit tab
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', [
                'branch_id' => $this->branch->id,
                'tab' => 'discounts_variances',
                'only_variances' => 1,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('percentageVariancesReport.totals.checked_count', 1)
                ->where('percentageVariancesReport.totals.variances_count', 1)
                ->where('percentageVariancesReport.totals.rate_mismatch_count', 1)
                ->where('percentageVariancesReport.rows.0.expected_amount', 30000)
                ->where('percentageVariancesReport.rows.0.actual_amount', 25000)
                ->where('percentageVariancesReport.rows.0.variance_amount', -5000)
            );

        // 5. All 4 CSV export endpoints
        foreach ([
            'finance.reports.discounts-summary.csv',
            'finance.reports.discounts-fixed.csv',
            'finance.reports.discounts-percentage.csv',
            'finance.reports.discounts-variances.csv',
        ] as $routeName) {
            $res = $this->actingAs($this->manager)->get(route($routeName, [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
            ]));
            $res->assertOk();
            $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        }
    }

    public function test_digest_summary_detailed_and_students_without_discounts_reports(): void
    {
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'ثالث']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'ج',
        ]);

        // Student 1: has APPROVED discount
        $e1 = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);
        $inv1 = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $e1->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-DIG-01',
            'issue_date' => now()->toDateString(),
            'subtotal' => 100000,
            'discount_total' => 10000,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 90000,
            'paid_total' => 0,
            'remaining_balance' => 90000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);

        // Student 2: NO discount at all
        $u2 = $this->createUser('طالب', $this->branch->id);
        $s2 = Student::create(['user_id' => $u2->id, 'transport_subscription' => false]);
        $e2 = Enrollment::create([
            'student_id' => $s2->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);
        StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $s2->id,
            'enrollment_id' => $e2->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-DIG-02',
            'issue_date' => now()->toDateString(),
            'subtotal' => 100000,
            'discount_total' => 0,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 100000,
            'paid_total' => 0,
            'remaining_balance' => 100000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);

        // Student 3: PENDING discount only
        $u3 = $this->createUser('طالب', $this->branch->id);
        $s3 = Student::create(['user_id' => $u3->id, 'transport_subscription' => false]);
        $e3 = Enrollment::create([
            'student_id' => $s3->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);
        $inv3 = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $s3->id,
            'enrollment_id' => $e3->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-DIG-03',
            'issue_date' => now()->toDateString(),
            'subtotal' => 100000,
            'discount_total' => 0,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 100000,
            'paid_total' => 0,
            'remaining_balance' => 100000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);

        StudentDiscount::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $inv1->id,
            'title' => 'خصم معتمد',
            'type' => 'fixed',
            'value' => 10000,
            'calculated_amount' => 10000,
            'status' => StudentDiscount::STATUS_APPROVED,
            'requested_by' => $this->manager->id,
            'approved_by' => $this->manager->id,
            'approved_at' => now(),
        ]);

        StudentDiscount::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $s3->id,
            'invoice_id' => $inv3->id,
            'title' => 'خصم معلق فقط',
            'type' => 'fixed',
            'value' => 5000,
            'calculated_amount' => 5000,
            'status' => StudentDiscount::STATUS_PENDING,
            'requested_by' => $this->manager->id,
        ]);

        // Digest summary
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'discounts_digest_summary']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('discountsDigestSummaryReport.totals.billed_students_count', 3)
                ->where('discountsDigestSummaryReport.totals.discounted_students_count', 1)
                ->where('discountsDigestSummaryReport.totals.approved_total', 10000)
                ->where('discountsDigestSummaryReport.totals.pending_total', 5000)
                ->where('discountsDigestDetailedReport', null)
            );

        // Digest detailed
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'discounts_digest_detailed']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('discountsDigestDetailedReport.totals.divisions_count', 1)
                ->where('discountsDigestDetailedReport.totals.approved_total', 10000)
                ->where('studentsWithoutDiscountsReport', null)
            );

        // Students without discounts (include pending -> 2 students: s2 & s3)
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', ['branch_id' => $this->branch->id, 'tab' => 'students_without_discounts']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('studentsWithoutDiscountsReport.totals.total_billed_students', 3)
                ->where('studentsWithoutDiscountsReport.totals.without_discounts_count', 2)
                ->where('studentsWithoutDiscountsReport.totals.pending_only_count', 1)
            );

        // Exclude pending -> 1 student (s2 only)
        $this->actingAs($this->manager)
            ->get(route('finance.reports.index', [
                'branch_id' => $this->branch->id,
                'tab' => 'students_without_discounts',
                'exclude_pending' => 1,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('studentsWithoutDiscountsReport.totals.without_discounts_count', 1)
                ->where('studentsWithoutDiscountsReport.rows.0.student_id', $s2->id)
            );

        // All 3 CSV exports
        foreach ([
            'finance.reports.discounts-digest-summary.csv',
            'finance.reports.discounts-digest-detailed.csv',
            'finance.reports.students-without-discounts.csv',
        ] as $routeName) {
            $res = $this->actingAs($this->manager)->get(route($routeName, [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
            ]));
            $res->assertOk();
            $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        }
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
