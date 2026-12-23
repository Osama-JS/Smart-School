<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceExtraAccountStatementsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $manager;
    private Student $student;
    private StudentInvoice $invoice;
    private FinanceReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع كشوفات الحساب', 'is_active' => true]);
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

        $tuition = FeeType::create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم دراسية',
            'code' => 'TUI-STMT',
            'category' => FeeType::CATEGORY_TUITION,
            'is_active' => true,
        ]);

        $this->invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-STMT-001',
            'issue_date' => '2026-09-05',
            'subtotal' => 100000,
            'net_total' => 100000,
            'paid_total' => 40000,
            'remaining_balance' => 60000,
            'status' => StudentInvoice::STATUS_PARTIAL,
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $this->invoice->id,
            'fee_type_id' => $tuition->id,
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
            'amount' => 100000,
            'paid_amount' => 40000,
            'remaining_amount' => 60000,
            'status' => 'partial',
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'REC-STMT-001',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 40000,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'bank_name' => 'بنك الاختبار',
            'reference_no' => 'REF-991',
            'payment_date' => '2026-09-20',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->manager->id,
        ]);

        StudentLedgerEntry::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'entry_date' => '2026-09-20',
            'entry_type' => StudentLedgerEntry::TYPE_PAYMENT,
            'debit' => 0,
            'credit' => 15000,
            'running_balance' => -15000,
            'description' => 'دفعة زائدة للاختبار',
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

    public function test_all_extra_account_statement_reports(): void
    {
        $batch = $this->service->getBatchStudentStatementsReport($this->branch->id, $this->year->id, null, null, true);
        $this->assertSame(1, $batch['totals']['students_count']);
        $this->assertSame(60000.0, $batch['totals']['total_remaining']);

        $credits = $this->service->getStudentCreditBalancesReport($this->branch->id, $this->year->id);
        $this->assertSame(1, $credits['totals']['students_count']);
        $this->assertSame(15000.0, $credits['totals']['total_credit_balance']);

        $collector = $this->service->getCollectorCustodyStatementReport($this->branch->id, '2026-09-01', '2026-09-30', $this->manager->id);
        $this->assertSame(40000.0, $collector['totals']['total_receipts']);
        $this->assertSame(40000.0, $collector['totals']['open_custody_amount']);

        $bank = $this->service->getBankReconciliationStatementReport($this->branch->id, '2026-09-01', '2026-09-30', 'بنك الاختبار');
        $this->assertSame(1, $bank['totals']['banks_count']);
        $this->assertSame(40000.0, $bank['totals']['net_total']);

        $feeItems = $this->service->getStudentFeeItemStatement($this->branch->id, $this->student->id, $this->year->id);
        $this->assertSame(100000.0, $feeItems['totals']['billed_total']);
        $this->assertSame(40000.0, $feeItems['totals']['paid_total']);
        $this->assertSame(60000.0, $feeItems['totals']['remaining_total']);
    }

    public function test_extra_account_statement_csv_exports(): void
    {
        $routes = [
            'finance.reports.batch-statements.csv',
            'finance.reports.credit-balances.csv',
            'finance.reports.collector-statement.csv',
            'finance.reports.bank-statement.csv',
        ];

        foreach ($routes as $name) {
            $resp = $this->actingAs($this->manager)->get(route($name, [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
            ]));
            $resp->assertOk();
            $this->assertStringContainsString('text/csv', (string) $resp->headers->get('Content-Type'));
        }
    }
}
