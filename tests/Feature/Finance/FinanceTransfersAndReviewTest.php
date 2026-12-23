<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FinanceTransferVoucher;
use App\Models\FinanceVoucherReviewLog;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\FinanceTransferVoucherService;
use App\Services\Finance\StudentLedgerService;
use App\Services\Finance\StudentPaymentService;
use App\Services\Finance\VoucherDateMonitorService;
use App\Services\Finance\VoucherPostingService;
use App\Services\Finance\VoucherReviewService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceTransfersAndReviewTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $manager;
    private Student $studentA;
    private Student $studentB;
    private StudentInvoice $invoiceA;
    private StudentInvoice $invoiceB;
    private FinanceTransferVoucherService $transferService;
    private VoucherReviewService $reviewService;
    private StudentPaymentService $paymentService;
    private VoucherPostingService $postingService;
    private VoucherDateMonitorService $dateMonitorService;
    private StudentLedgerService $ledgerService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع التحويلات', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday'],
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
        [$this->studentA, $this->invoiceA] = $this->createStudentWithInvoice($division, 'INV-A-001', 100000);
        [$this->studentB, $this->invoiceB] = $this->createStudentWithInvoice($division, 'INV-B-001', 80000);

        $this->transferService = app(FinanceTransferVoucherService::class);
        $this->reviewService = app(VoucherReviewService::class);
        $this->paymentService = app(StudentPaymentService::class);
        $this->postingService = app(VoucherPostingService::class);
        $this->dateMonitorService = app(VoucherDateMonitorService::class);
        $this->ledgerService = app(StudentLedgerService::class);
        app(FinanceSettingsService::class)->updateForBranch($this->branch->id, [
            'voucher_posting_mode' => 'auto_post',
            'allow_backdated_payments' => true,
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

    private function createStudentWithInvoice(Division $division, string $invNumber, float $amount): array
    {
        $user = $this->createUser('طالب');
        $student = Student::create(['user_id' => $user->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => $invNumber,
            'issue_date' => now()->toDateString(),
            'subtotal' => $amount,
            'net_total' => $amount,
            'paid_total' => 0,
            'remaining_balance' => $amount,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        StudentInstallment::create([
            'invoice_id' => $invoice->id,
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => now()->addDays(15)->toDateString(),
            'amount' => $amount,
            'paid_amount' => 0,
            'remaining_amount' => $amount,
            'status' => StudentInstallment::STATUS_PENDING,
        ]);

        app(StudentLedgerService::class)->recordEntry([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'entry_date' => now()->toDateString(),
            'entry_type' => StudentLedgerEntry::TYPE_INVOICE,
            'reference_type' => StudentInvoice::class,
            'reference_id' => $invoice->id,
            'debit' => $amount,
            'credit' => 0,
            'description' => "فاتورة {$invNumber}",
        ]);

        return [$student, $invoice];
    }

    public function test_remaining_fees_transfer_is_zero_sum_and_reversible(): void
    {
        $voucher = $this->transferService->createRemainingFeesTransfer($this->branch->id, [
            'source_student_id' => $this->studentA->id,
            'source_invoice_id' => $this->invoiceA->id,
            'target_student_id' => $this->studentB->id,
            'target_invoice_id' => $this->invoiceB->id,
            'amount' => 25000,
            'transfer_date' => now()->toDateString(),
            'reason' => 'نقل رسوم بين إخوة',
        ], $this->manager->id);

        $this->assertSame(FinanceTransferVoucher::STATUS_POSTED, $voucher->status);
        $this->assertSame(75000.0, (float) $this->invoiceA->fresh()->remaining_balance);
        $this->assertSame(105000.0, (float) $this->invoiceB->fresh()->remaining_balance);
        $this->assertSame(75000.0, $this->ledgerService->getCurrentBalance($this->studentA->id, $this->branch->id));
        $this->assertSame(105000.0, $this->ledgerService->getCurrentBalance($this->studentB->id, $this->branch->id));

        $this->transferService->reverseTransfer($voucher, $this->manager->id, 'خطأ في الاختيار');

        $this->assertSame(FinanceTransferVoucher::STATUS_REVERSED, $voucher->fresh()->status);
        $this->assertSame(100000.0, (float) $this->invoiceA->fresh()->remaining_balance);
        $this->assertSame(80000.0, (float) $this->invoiceB->fresh()->remaining_balance);
        $this->assertSame(100000.0, $this->ledgerService->getCurrentBalance($this->studentA->id, $this->branch->id));
        $this->assertSame(80000.0, $this->ledgerService->getCurrentBalance($this->studentB->id, $this->branch->id));
    }

    public function test_paid_amount_transfer_has_zero_cashbox_impact_and_is_reversible(): void
    {
        $this->paymentService->recordPayment($this->studentA, [
            'branch_id' => $this->branch->id,
            'invoice_id' => $this->invoiceA->id,
            'amount' => 40000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->toDateString(),
        ], $this->manager->id);

        $cashboxBefore = $this->postingService->getOpenCashboxSummary($this->branch->id);

        $voucher = $this->transferService->createPaidAmountTransfer($this->branch->id, [
            'source_student_id' => $this->studentA->id,
            'source_invoice_id' => $this->invoiceA->id,
            'target_student_id' => $this->studentB->id,
            'target_invoice_id' => $this->invoiceB->id,
            'amount' => 15000,
            'transfer_date' => now()->toDateString(),
            'reason' => 'تحويل دفعة مسددة لأخيه',
        ], $this->manager->id);

        $cashboxAfter = $this->postingService->getOpenCashboxSummary($this->branch->id);

        $this->assertSame($cashboxBefore['payments_count'], $cashboxAfter['payments_count']);
        $this->assertSame($cashboxBefore['net_total'], $cashboxAfter['net_total']);
        $this->assertSame(25000.0, (float) $this->invoiceA->fresh()->paid_total);
        $this->assertSame(75000.0, (float) $this->invoiceA->fresh()->remaining_balance);
        $this->assertSame(15000.0, (float) $this->invoiceB->fresh()->paid_total);
        $this->assertSame(65000.0, (float) $this->invoiceB->fresh()->remaining_balance);

        $this->transferService->reverseTransfer($voucher, $this->manager->id, 'إلغاء التحويل');
        $this->assertSame(40000.0, (float) $this->invoiceA->fresh()->paid_total);
        $this->assertSame(0.0, (float) $this->invoiceB->fresh()->paid_total);
    }

    public function test_review_lock_blocks_void_and_date_change_until_released(): void
    {
        $payment = $this->paymentService->recordPayment($this->studentA, [
            'branch_id' => $this->branch->id,
            'invoice_id' => $this->invoiceA->id,
            'amount' => 20000,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => now()->subDays(2)->toDateString(),
        ], $this->manager->id);

        $inspect = $this->reviewService->getInspectData($this->branch->id, ['anomaly_only' => true]);
        $codes = collect($inspect['items'])->firstWhere('voucher_id', $payment->id)['anomalies'] ?? [];
        $codeList = array_column($codes, 'code');
        $this->assertContains('backdated', $codeList);
        $this->assertContains('missing_ref', $codeList);

        $this->reviewService->markReviewed(
            $this->branch->id,
            FinanceVoucherReviewLog::VOUCHER_PAYMENT,
            $payment->id,
            $this->manager->id,
            'مراجع وسليم',
            '127.0.0.1'
        );

        try {
            $this->paymentService->voidPayment($payment->fresh(), $this->manager->id, 'محاولة إلغاء');
            $this->fail('Expected reviewed voucher to block voiding.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('تحرير المراجعة', $e->getMessage());
        }

        try {
            $this->dateMonitorService->changePaymentDate(
                $payment->fresh(),
                now()->subDay()->toDateString(),
                $this->manager->id,
                'محاولة تعديل تاريخ'
            );
            $this->fail('Expected reviewed voucher to block date change.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('تحرير المراجعة', $e->getMessage());
        }

        $this->reviewService->releaseReview(
            $this->branch->id,
            FinanceVoucherReviewLog::VOUCHER_PAYMENT,
            $payment->id,
            $this->manager->id,
            'تحرير لتصحيح السند',
            '127.0.0.1'
        );

        $this->assertSame(1, FinanceVoucherReviewLog::withoutGlobalScope('branch_isolation')
            ->where('voucher_id', $payment->id)
            ->where('action', FinanceVoucherReviewLog::ACTION_RELEASED)
            ->count());

        $voided = $this->paymentService->voidPayment($payment->fresh(), $this->manager->id, 'إلغاء بعد التحرير');
        $this->assertSame(StudentPayment::STATUS_VOIDED, $voided->status);
    }
}
