<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\FinanceRevenueBudget;
use App\Models\FinanceSponsor;
use App\Models\FinanceSponsorStudent;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceGeneralBudgetsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $manager;
    private Student $student;
    private StudentInvoice $invoice;
    private FeeType $tuition;
    private FinanceReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الموازنة العامة', 'is_active' => true]);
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
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->tuition = FeeType::create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم دراسية',
            'code' => 'TUI-BUD',
            'category' => FeeType::CATEGORY_TUITION,
            'is_active' => true,
        ]);

        $this->invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-BUD-001',
            'issue_date' => '2026-09-05',
            'subtotal' => 100000,
            'discount_total' => 10000,
            'net_total' => 90000,
            'paid_total' => 50000,
            'remaining_balance' => 40000,
            'status' => StudentInvoice::STATUS_PARTIAL,
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $this->invoice->id,
            'fee_type_id' => $this->tuition->id,
            'description' => 'الرسوم الدراسية',
            'quantity' => 1,
            'unit_amount' => 100000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'line_total' => 100000,
        ]);

        StudentInstallment::create([
            'invoice_id' => $this->invoice->id,
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => '2026-09-15',
            'amount' => 90000,
            'paid_amount' => 50000,
            'remaining_amount' => 40000,
            'status' => 'partial',
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'REC-BUD-001',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 50000,
            'payment_method' => 'cash',
            'payment_date' => '2026-09-20',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->manager->id,
        ]);

        StudentDiscount::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $this->invoice->id,
            'title' => 'خصم تفوق',
            'type' => 'fixed',
            'value' => 10000,
            'calculated_amount' => 10000,
            'status' => StudentDiscount::STATUS_APPROVED,
            'requested_by' => $this->manager->id,
            'approved_by' => $this->manager->id,
            'approved_at' => now(),
        ]);

        $sponsor = FinanceSponsor::create([
            'branch_id' => $this->branch->id,
            'name' => 'مؤسسة منح للاختبار',
            'sponsor_type' => 'charity',
            'annual_budget_cap' => 100000,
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
            'coverage_value' => 25000,
            'sponsored_amount' => 25000,
            'paid_amount' => 0,
            'remaining_amount' => 25000,
            'status' => FinanceSponsorStudent::STATUS_ACTIVE,
            'start_date' => '2026-09-10',
            'created_by' => $this->manager->id,
        ]);

        $this->service = app(FinanceReportService::class);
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

    public function test_save_and_calculate_revenue_budget_report(): void
    {
        $this->actingAs($this->manager)
            ->post(route('finance.reports.revenue-budgets.save'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'budgets' => [
                    [
                        'fee_type_id' => $this->tuition->id,
                        'target_amount' => 120000,
                        'notes' => 'هدف العام الدراسي',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(
            120000.0,
            (float) FinanceRevenueBudget::where('branch_id', $this->branch->id)
                ->where('academic_year_id', $this->year->id)
                ->where('fee_type_id', $this->tuition->id)
                ->value('target_amount')
        );

        $report = $this->service->getRevenueBudgetReport($this->branch->id, $this->year->id);
        $this->assertSame(120000.0, $report['totals']['target_total']);
        $this->assertSame(100000.0, $report['totals']['billed_total']);
        $this->assertSame(50000.0, $report['totals']['collected_total']);
        $this->assertSame(-70000.0, $report['totals']['variance_total']);
    }

    public function test_cashflow_and_discounts_sponsors_budget_reports(): void
    {
        $cf = $this->service->getCashFlowBudgetReport($this->branch->id, $this->year->id);
        $this->assertSame(90000.0, $cf['totals']['expected_total']);
        $this->assertSame(50000.0, $cf['totals']['actual_net_total']);
        $this->assertSame(-40000.0, $cf['totals']['variance_total']);

        $ds = $this->service->getDiscountsAndSponsorsBudgetReport($this->branch->id, $this->year->id);
        $this->assertSame(10000.0, $ds['summary']['discounts_total']);
        $this->assertSame(100000.0, $ds['summary']['sponsors_cap_total']);
        $this->assertSame(25000.0, $ds['summary']['sponsors_sponsored_total']);
        $this->assertSame(25.0, $ds['sponsors'][0]['utilization_percent']);
    }

    public function test_budget_csv_exports_return_success(): void
    {
        foreach (['finance.reports.revenue-budget.csv', 'finance.reports.cashflow-budget.csv', 'finance.reports.discounts-budget.csv'] as $routeName) {
            $resp = $this->actingAs($this->manager)
                ->get(route($routeName, [
                    'branch_id' => $this->branch->id,
                    'academic_year_id' => $this->year->id,
                ]));
            $resp->assertOk();
            $this->assertStringContainsString('text/csv', (string) $resp->headers->get('Content-Type'));
        }
    }
}
