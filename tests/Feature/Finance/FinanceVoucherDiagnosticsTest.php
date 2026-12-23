<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\PaymentAllocation;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\VoucherAuditDiagnosticsService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceVoucherDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year1;
    private AcademicYear $year2;
    private Division $division;
    private User $cashier;
    private Student $student;
    private VoucherAuditDiagnosticsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع التدقيق', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year1 = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2025-2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'working_days' => ['Sunday'],
            'is_active' => false,
        ]);
        $this->year2 = AcademicYear::create([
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
            'academic_year_id' => $this->year2->id,
            'name' => 'أ',
        ]);

        $this->cashier = $this->createUser('محاسب');
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => true]);
        Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $this->division->id,
            'academic_year_id' => $this->year2->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->service = app(VoucherAuditDiagnosticsService::class);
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

    public function test_voucher_errors_report_detects_anomalies_and_sequence_gaps(): void
    {
        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'receipt_number' => 'REC-2026-0001',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 1000,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => now()->addDays(2)->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->cashier->id,
            'posted_by' => $this->cashier->id,
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'receipt_number' => 'REC-2026-0003',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 500,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_VOIDED,
            'received_by' => $this->cashier->id,
        ]);

        $report = $this->service->getVoucherErrorsReport($this->branch->id);

        $this->assertSame(1, $report['summary']['sequence_gaps_count']);
        $this->assertSame('REC-2026-0002', $report['sequence_gaps'][0]['missing_number']);

        $allCodes = collect($report['items'])->flatMap(fn ($r) => array_column($r['errors'], 'code'))->unique()->all();
        $this->assertContains('unallocated', $allCodes);
        $this->assertContains('missing_ledger', $allCodes);
        $this->assertContains('future_date', $allCodes);
        $this->assertContains('missing_bank_meta', $allCodes);
        $this->assertContains('void_missing_reversal', $allCodes);
    }

    public function test_duplicate_vouchers_report_detects_reference_exact_and_window(): void
    {
        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'receipt_number' => 'REC-2026-0010',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 2500,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => '2026-12-01',
            'reference_no' => 'REF-DUP-99',
            'bank_name' => 'بنك',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->cashier->id,
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'receipt_number' => 'REC-2026-0011',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 2500,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => '2026-12-01',
            'reference_no' => 'REF-DUP-99',
            'bank_name' => 'بنك',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->cashier->id,
        ]);

        StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'receipt_number' => 'REC-2026-0012',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 2500,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => '2026-12-03',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->cashier->id,
        ]);

        $report = $this->service->getDuplicateVouchersReport($this->branch->id, ['dup_mode' => 'all', 'window_days' => 3]);
        $matchTypes = array_column($report['groups'], 'match_type');

        $this->assertContains('reference', $matchTypes);
        $this->assertContains('exact', $matchTypes);
        $this->assertContains('window', $matchTypes);
    }

    public function test_different_payment_items_report_detects_multi_invoice_fee_types_and_cross_year(): void
    {
        $tuition = FeeType::withoutGlobalScope('branch_isolation')->where('branch_id', $this->branch->id)->where('code', 'TUITION')->firstOrFail();
        $transport = FeeType::withoutGlobalScope('branch_isolation')->where('branch_id', $this->branch->id)->where('code', 'TRANSPORT')->firstOrFail();

        $inv1 = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year1->id,
            'invoice_number' => 'INV-OLD-1',
            'issue_date' => '2025-09-01',
            'subtotal' => 5000,
            'net_total' => 5000,
            'paid_total' => 5000,
            'remaining_balance' => 0,
            'status' => StudentInvoice::STATUS_PAID,
        ]);
        StudentInvoiceItem::create(['invoice_id' => $inv1->id, 'fee_type_id' => $tuition->id, 'description' => 'دراسية', 'quantity' => 1, 'unit_amount' => 5000, 'line_total' => 5000]);
        $inst1 = StudentInstallment::create(['invoice_id' => $inv1->id, 'branch_id' => $this->branch->id, 'student_id' => $this->student->id, 'installment_number' => 1, 'title' => 'ق1', 'due_date' => '2025-10-01', 'amount' => 5000, 'paid_amount' => 5000, 'remaining_amount' => 0, 'status' => 'paid']);

        $inv2 = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year2->id,
            'invoice_number' => 'INV-NEW-2',
            'issue_date' => '2026-09-01',
            'subtotal' => 3000,
            'net_total' => 3000,
            'paid_total' => 3000,
            'remaining_balance' => 0,
            'status' => StudentInvoice::STATUS_PAID,
        ]);
        StudentInvoiceItem::create(['invoice_id' => $inv2->id, 'fee_type_id' => $transport->id, 'description' => 'نقل', 'quantity' => 1, 'unit_amount' => 3000, 'line_total' => 3000]);
        $inst2 = StudentInstallment::create(['invoice_id' => $inv2->id, 'branch_id' => $this->branch->id, 'student_id' => $this->student->id, 'installment_number' => 1, 'title' => 'ق1', 'due_date' => '2026-10-01', 'amount' => 3000, 'paid_amount' => 3000, 'remaining_amount' => 0, 'status' => 'paid']);

        $payment = StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year2->id,
            'receipt_number' => 'REC-2026-0099',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 8000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => '2026-10-05',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $this->cashier->id,
        ]);

        PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $inv1->id, 'installment_id' => $inst1->id, 'allocated_amount' => 5000]);
        PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $inv2->id, 'installment_id' => $inst2->id, 'allocated_amount' => 3000]);

        $report = $this->service->getDifferentPaymentItemsReport($this->branch->id);

        $this->assertSame(1, $report['summary']['total_vouchers']);
        $this->assertSame(1, $report['summary']['multi_invoice_count']);
        $this->assertSame(1, $report['summary']['multi_fee_type_count']);
        $this->assertSame(1, $report['summary']['multi_installment_count']);
        $this->assertSame(1, $report['summary']['cross_year_count']);
    }
}
