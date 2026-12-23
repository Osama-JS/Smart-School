<?php

namespace App\Services\Finance;

use App\Models\AcademicYear;
use App\Models\FinanceTransferVoucher;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinanceTransferVoucherService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentLedgerService $ledgerService,
        private readonly FinancialHoldService $holdService
    ) {
    }

    public function previewTransfer(int $branchId, array $data): array
    {
        $type = $data['transfer_type'] === FinanceTransferVoucher::TYPE_PAID_AMOUNT
            ? FinanceTransferVoucher::TYPE_PAID_AMOUNT
            : FinanceTransferVoucher::TYPE_REMAINING_FEES;
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $warnings = [];

        if ($amount <= 0) {
            throw new InvalidArgumentException('مبلغ التحويل يجب أن يكون أكبر من صفر.');
        }

        $sourceStudent = Student::with('user:id,name,branch_id')->findOrFail((int) $data['source_student_id']);
        $targetStudent = Student::with('user:id,name,branch_id')->findOrFail((int) $data['target_student_id']);

        if ((int) ($sourceStudent->user?->branch_id ?? 0) !== $branchId || (int) ($targetStudent->user?->branch_id ?? 0) !== $branchId) {
            throw new InvalidArgumentException('التحويل متاح فقط بين طلاب نفس الفرع.');
        }

        $sourceInvoice = $this->resolveSourceInvoice(
            $branchId,
            $sourceStudent->id,
            $type,
            !empty($data['source_invoice_id']) ? (int) $data['source_invoice_id'] : null,
            false
        );

        $targetInvoice = $this->resolveTargetInvoice(
            $branchId,
            $targetStudent->id,
            $type,
            !empty($data['target_invoice_id']) ? (int) $data['target_invoice_id'] : null,
            false
        );

        if ($sourceStudent->id === $targetStudent->id && $sourceInvoice && $targetInvoice && $sourceInvoice->id === $targetInvoice->id) {
            throw new InvalidArgumentException('لا يمكن التحويل من نفس الفاتورة إلى نفسها.');
        }

        if (!$sourceInvoice) {
            $warnings[] = $type === FinanceTransferVoucher::TYPE_PAID_AMOUNT
                ? 'لا توجد فاتورة بها مبالغ مدفوعة متاحة للتحويل لدى الطالب المصدر.'
                : 'لا توجد فاتورة بها رسوم متبقية قابلة للتحويل لدى الطالب المصدر.';
        } else {
            $available = $type === FinanceTransferVoucher::TYPE_PAID_AMOUNT
                ? round((float) $sourceInvoice->paid_total, 2)
                : round((float) $sourceInvoice->remaining_balance, 2);

            if ($amount > $available + 0.001) {
                $warnings[] = $type === FinanceTransferVoucher::TYPE_PAID_AMOUNT
                    ? "المبلغ يتجاوز إجمالي المدفوع المتاح في فاتورة المصدر ({$available})."
                    : "المبلغ يتجاوز الرصيد المتبقي في فاتورة المصدر ({$available}).";
            }
        }

        if ($type === FinanceTransferVoucher::TYPE_PAID_AMOUNT && !$targetInvoice) {
            $warnings[] = 'لا توجد فاتورة نشطة لدى الطالب الهدف لاستقبال المبلغ المدفوع المحوّل.';
        }

        $sourceLedger = $this->ledgerService->getCurrentBalance($sourceStudent->id, $branchId);
        $targetLedger = $this->ledgerService->getCurrentBalance($targetStudent->id, $branchId);

        $sourceBeforeRemaining = $sourceInvoice ? round((float) $sourceInvoice->remaining_balance, 2) : 0.0;
        $sourceBeforePaid = $sourceInvoice ? round((float) $sourceInvoice->paid_total, 2) : 0.0;
        $targetBeforeRemaining = $targetInvoice ? round((float) $targetInvoice->remaining_balance, 2) : 0.0;
        $targetBeforePaid = $targetInvoice ? round((float) $targetInvoice->paid_total, 2) : 0.0;

        if ($type === FinanceTransferVoucher::TYPE_REMAINING_FEES) {
            $sourceAfterRemaining = max(0, round($sourceBeforeRemaining - $amount, 2));
            $sourceAfterPaid = $sourceBeforePaid;
            $sourceAfterLedger = round($sourceLedger - $amount, 2);

            $targetAfterRemaining = round($targetBeforeRemaining + $amount, 2);
            $targetAfterPaid = $targetBeforePaid;
            $targetAfterLedger = round($targetLedger + $amount, 2);
        } else {
            $sourceAfterRemaining = round($sourceBeforeRemaining + $amount, 2);
            $sourceAfterPaid = max(0, round($sourceBeforePaid - $amount, 2));
            $sourceAfterLedger = round($sourceLedger + $amount, 2);

            $targetAfterRemaining = max(0, round($targetBeforeRemaining - $amount, 2));
            $targetAfterPaid = round($targetBeforePaid + $amount, 2);
            $targetAfterLedger = round($targetLedger - $amount, 2);
        }

        return [
            'transfer_type' => $type,
            'amount' => $amount,
            'can_execute' => empty($warnings),
            'warnings' => $warnings,
            'source' => [
                'student_name' => $sourceStudent->user?->name ?? "طالب #{$sourceStudent->id}",
                'invoice_number' => $sourceInvoice?->invoice_number,
                'before_remaining' => $sourceBeforeRemaining,
                'after_remaining' => $sourceAfterRemaining,
                'before_paid' => $sourceBeforePaid,
                'after_paid' => $sourceAfterPaid,
                'before_ledger' => $sourceLedger,
                'after_ledger' => $sourceAfterLedger,
            ],
            'target' => [
                'student_name' => $targetStudent->user?->name ?? "طالب #{$targetStudent->id}",
                'invoice_number' => $targetInvoice?->invoice_number ?? ($type === FinanceTransferVoucher::TYPE_REMAINING_FEES ? 'فاتورة تكميلية جديدة' : null),
                'before_remaining' => $targetBeforeRemaining,
                'after_remaining' => $targetAfterRemaining,
                'before_paid' => $targetBeforePaid,
                'after_paid' => $targetAfterPaid,
                'before_ledger' => $targetLedger,
                'after_ledger' => $targetAfterLedger,
            ],
        ];
    }

    public function createRemainingFeesTransfer(int $branchId, array $data, int $actorId): FinanceTransferVoucher
    {
        return DB::transaction(function () use ($branchId, $data, $actorId) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ التحويل يجب أن يكون أكبر من صفر.');
            }

            $transferDate = $data['transfer_date'] ?? now()->toDateString();
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                throw new InvalidArgumentException('يجب إدخال سبب واضح لسند التحويل.');
            }

            $this->settingsService->assertDateNotLocked($branchId, $transferDate, false);

            $sourceStudent = Student::with('user:id,name,branch_id')->findOrFail((int) $data['source_student_id']);
            $targetStudent = Student::with('user:id,name,branch_id', 'currentEnrollment')->findOrFail((int) $data['target_student_id']);

            if ((int) ($sourceStudent->user?->branch_id ?? 0) !== $branchId || (int) ($targetStudent->user?->branch_id ?? 0) !== $branchId) {
                throw new InvalidArgumentException('التحويل متاح فقط بين طلاب نفس الفرع.');
            }

            $sourceInvoice = $this->resolveSourceInvoice(
                $branchId,
                $sourceStudent->id,
                FinanceTransferVoucher::TYPE_REMAINING_FEES,
                !empty($data['source_invoice_id']) ? (int) $data['source_invoice_id'] : null,
                true
            );

            if (!$sourceInvoice) {
                throw new InvalidArgumentException('لا توجد فاتورة بها رسوم متبقية لدى الطالب المصدر.');
            }

            if ($amount > round((float) $sourceInvoice->remaining_balance, 2) + 0.001) {
                throw new InvalidArgumentException('مبلغ التحويل يتجاوز الرصيد المتبقي في فاتورة المصدر.');
            }

            $targetInvoice = $this->resolveTargetInvoice(
                $branchId,
                $targetStudent->id,
                FinanceTransferVoucher::TYPE_REMAINING_FEES,
                !empty($data['target_invoice_id']) ? (int) $data['target_invoice_id'] : null,
                true
            );

            if ($sourceStudent->id === $targetStudent->id && $targetInvoice && $sourceInvoice->id === $targetInvoice->id) {
                throw new InvalidArgumentException('لا يمكن التحويل من نفس الفاتورة إلى نفسها.');
            }

            $year = (int) date('Y', strtotime($transferDate));
            $voucherNumber = $this->settingsService->generateTransferVoucherNumber($branchId, FinanceTransferVoucher::TYPE_REMAINING_FEES, $year);

            $createdTargetInvoice = false;
            if (!$targetInvoice) {
                $targetYearId = $targetStudent->currentEnrollment?->academic_year_id
                    ?? $sourceInvoice->academic_year_id
                    ?? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->orderByDesc('is_active')->value('id');

                $invNumber = $this->settingsService->generateInvoiceNumber($branchId, $year);
                $targetInvoice = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
                    'branch_id' => $branchId,
                    'student_id' => $targetStudent->id,
                    'enrollment_id' => $targetStudent->currentEnrollment?->id,
                    'academic_year_id' => $targetYearId,
                    'invoice_number' => $invNumber,
                    'issue_date' => $transferDate,
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'tax_total' => 0,
                    'carry_forward_amount' => 0,
                    'net_total' => 0,
                    'paid_total' => 0,
                    'remaining_balance' => 0,
                    'status' => StudentInvoice::STATUS_ISSUED,
                    'notes' => "فاتورة ناتجة عن سند تحويل رسوم متبقية رقم {$voucherNumber}",
                    'created_by' => $actorId,
                ]);
                $createdTargetInvoice = true;
            }

            $sourceBeforeLedger = $this->ledgerService->getCurrentBalance($sourceStudent->id, $branchId);
            $targetBeforeLedger = $this->ledgerService->getCurrentBalance($targetStudent->id, $branchId);
            $sourceBeforeRemaining = round((float) $sourceInvoice->remaining_balance, 2);
            $targetBeforeRemaining = round((float) $targetInvoice->remaining_balance, 2);

            $sourceName = $sourceStudent->user?->name ?? "طالب #{$sourceStudent->id}";
            $targetName = $targetStudent->user?->name ?? "طالب #{$targetStudent->id}";

            // Source invoice: reduce remaining & net via negative adjustment item
            $sourceItem = StudentInvoiceItem::create([
                'invoice_id' => $sourceInvoice->id,
                'fee_type_id' => null,
                'fee_structure_id' => null,
                'description' => "تحويل رسوم متبقية إلى {$targetName} ({$voucherNumber})",
                'quantity' => 1,
                'unit_amount' => -$amount,
                'discount_amount' => 0,
                'tax_rate' => 0,
                'tax_amount' => 0,
                'line_total' => -$amount,
            ]);

            $sourceInstDeltas = [];
            $left = $amount;
            $sourceInstallments = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $sourceInvoice->id)
                ->where('remaining_amount', '>', 0)
                ->orderByDesc('due_date')
                ->orderByDesc('installment_number')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            foreach ($sourceInstallments as $inst) {
                if ($left <= 0) {
                    break;
                }
                $take = min(round((float) $inst->remaining_amount, 2), $left);
                $oldAmount = round((float) $inst->amount, 2);
                $oldRemaining = round((float) $inst->remaining_amount, 2);
                $newAmount = max(round((float) $inst->paid_amount, 2), round($oldAmount - $take, 2));
                $newRemaining = max(0, round($oldRemaining - $take, 2));
                $inst->update([
                    'amount' => $newAmount,
                    'remaining_amount' => $newRemaining,
                    'status' => $this->resolveInstallmentStatus($inst->due_date, (float) $inst->paid_amount, $newRemaining),
                ]);
                $sourceInstDeltas[] = ['id' => $inst->id, 'delta' => $take];
                $left = round($left - $take, 2);
            }

            $srcSubtotal = round((float) $sourceInvoice->subtotal - $amount, 2);
            $srcNet = max(round((float) $sourceInvoice->paid_total, 2), round((float) $sourceInvoice->net_total - $amount, 2));
            $srcRem = max(0, round($srcNet - (float) $sourceInvoice->paid_total, 2));
            $sourceInvoice->update([
                'subtotal' => $srcSubtotal,
                'net_total' => $srcNet,
                'remaining_balance' => $srcRem,
                'status' => $this->determineInvoiceStatus($sourceInvoice->fresh('installments'), (float) $sourceInvoice->paid_total, $srcRem),
            ]);

            // Target invoice: add positive fee item + new installment
            $targetItem = StudentInvoiceItem::create([
                'invoice_id' => $targetInvoice->id,
                'fee_type_id' => null,
                'fee_structure_id' => null,
                'description' => "رسوم متبقية محوّلة من {$sourceName} ({$voucherNumber})",
                'quantity' => 1,
                'unit_amount' => $amount,
                'discount_amount' => 0,
                'tax_rate' => 0,
                'tax_amount' => 0,
                'line_total' => $amount,
            ]);

            $nextInstNo = (int) StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $targetInvoice->id)
                ->max('installment_number') + 1;

            $targetInstallment = StudentInstallment::withoutGlobalScope('branch_isolation')->create([
                'invoice_id' => $targetInvoice->id,
                'branch_id' => $branchId,
                'student_id' => $targetStudent->id,
                'installment_number' => $nextInstNo,
                'title' => "رسوم محوّلة ({$voucherNumber})",
                'due_date' => $transferDate,
                'amount' => $amount,
                'paid_amount' => 0,
                'remaining_amount' => $amount,
                'status' => Carbon::parse($transferDate)->lt(Carbon::today())
                    ? StudentInstallment::STATUS_OVERDUE
                    : StudentInstallment::STATUS_PENDING,
            ]);

            $tgtSubtotal = round((float) $targetInvoice->subtotal + $amount, 2);
            $tgtNet = round((float) $targetInvoice->net_total + $amount, 2);
            $tgtRem = max(0, round($tgtNet - (float) $targetInvoice->paid_total, 2));
            $targetInvoice->update([
                'subtotal' => $tgtSubtotal,
                'net_total' => $tgtNet,
                'remaining_balance' => $tgtRem,
                'status' => $this->determineInvoiceStatus($targetInvoice->fresh('installments'), (float) $targetInvoice->paid_total, $tgtRem),
            ]);

            $voucher = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'voucher_number' => $voucherNumber,
                'transfer_type' => FinanceTransferVoucher::TYPE_REMAINING_FEES,
                'transfer_date' => $transferDate,
                'amount' => $amount,
                'status' => FinanceTransferVoucher::STATUS_POSTED,
                'source_student_id' => $sourceStudent->id,
                'source_invoice_id' => $sourceInvoice->id,
                'source_academic_year_id' => $sourceInvoice->academic_year_id,
                'target_student_id' => $targetStudent->id,
                'target_invoice_id' => $targetInvoice->id,
                'target_academic_year_id' => $targetInvoice->academic_year_id,
                'reason' => $reason,
                'notes' => $data['notes'] ?? null,
                'meta' => [
                    'source_item_id' => $sourceItem->id,
                    'target_item_id' => $targetItem->id,
                    'source_installments' => $sourceInstDeltas,
                    'target_installment_id' => $targetInstallment->id,
                    'created_target_invoice' => $createdTargetInvoice,
                    'source_before_remaining' => $sourceBeforeRemaining,
                    'source_after_remaining' => $srcRem,
                    'target_before_remaining' => $targetBeforeRemaining,
                    'target_after_remaining' => $tgtRem,
                    'source_before_ledger' => $sourceBeforeLedger,
                    'source_after_ledger' => round($sourceBeforeLedger - $amount, 2),
                    'target_before_ledger' => $targetBeforeLedger,
                    'target_after_ledger' => round($targetBeforeLedger + $amount, 2),
                ],
                'review_status' => FinanceTransferVoucher::REVIEW_UNREVIEWED,
                'created_by' => $actorId,
            ]);

            $this->ledgerService->recordEntry([
                'branch_id' => $branchId,
                'student_id' => $sourceStudent->id,
                'academic_year_id' => $sourceInvoice->academic_year_id,
                'entry_date' => $transferDate,
                'entry_type' => StudentLedgerEntry::TYPE_FEE_TRANSFER,
                'reference_type' => FinanceTransferVoucher::class,
                'reference_id' => $voucher->id,
                'debit' => 0.00,
                'credit' => $amount,
                'description' => "سند تحويل رسوم متبقية رقم {$voucherNumber} إلى {$targetName}",
                'created_by' => $actorId,
            ]);

            $this->ledgerService->recordEntry([
                'branch_id' => $branchId,
                'student_id' => $targetStudent->id,
                'academic_year_id' => $targetInvoice->academic_year_id,
                'entry_date' => $transferDate,
                'entry_type' => StudentLedgerEntry::TYPE_FEE_TRANSFER,
                'reference_type' => FinanceTransferVoucher::class,
                'reference_id' => $voucher->id,
                'debit' => $amount,
                'credit' => 0.00,
                'description' => "سند تحويل رسوم متبقية رقم {$voucherNumber} من {$sourceName}",
                'created_by' => $actorId,
            ]);

            $this->holdService->evaluateStudentHold($sourceStudent, $sourceInvoice->academic_year_id);
            $this->holdService->evaluateStudentHold($targetStudent, $targetInvoice->academic_year_id);

            return $voucher->fresh(['sourceStudent.user', 'targetStudent.user', 'sourceInvoice', 'targetInvoice', 'creator']);
        });
    }

    public function createPaidAmountTransfer(int $branchId, array $data, int $actorId): FinanceTransferVoucher
    {
        return DB::transaction(function () use ($branchId, $data, $actorId) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ التحويل يجب أن يكون أكبر من صفر.');
            }

            $transferDate = $data['transfer_date'] ?? now()->toDateString();
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                throw new InvalidArgumentException('يجب إدخال سبب واضح لسند التحويل.');
            }

            $this->settingsService->assertDateNotLocked($branchId, $transferDate, false);

            $sourceStudent = Student::with('user:id,name,branch_id')->findOrFail((int) $data['source_student_id']);
            $targetStudent = Student::with('user:id,name,branch_id')->findOrFail((int) $data['target_student_id']);

            if ((int) ($sourceStudent->user?->branch_id ?? 0) !== $branchId || (int) ($targetStudent->user?->branch_id ?? 0) !== $branchId) {
                throw new InvalidArgumentException('التحويل متاح فقط بين طلاب نفس الفرع.');
            }

            $sourceInvoice = $this->resolveSourceInvoice(
                $branchId,
                $sourceStudent->id,
                FinanceTransferVoucher::TYPE_PAID_AMOUNT,
                !empty($data['source_invoice_id']) ? (int) $data['source_invoice_id'] : null,
                true
            );

            if (!$sourceInvoice) {
                throw new InvalidArgumentException('لا توجد فاتورة بها مبالغ مدفوعة لدى الطالب المصدر.');
            }

            if ($amount > round((float) $sourceInvoice->paid_total, 2) + 0.001) {
                throw new InvalidArgumentException('مبلغ التحويل يتجاوز إجمالي المدفوع في فاتورة المصدر.');
            }

            $targetInvoice = $this->resolveTargetInvoice(
                $branchId,
                $targetStudent->id,
                FinanceTransferVoucher::TYPE_PAID_AMOUNT,
                !empty($data['target_invoice_id']) ? (int) $data['target_invoice_id'] : null,
                true
            );

            if (!$targetInvoice) {
                throw new InvalidArgumentException('لا توجد فاتورة نشطة لدى الطالب الهدف لاستقبال المبلغ المدفوع.');
            }

            if ($sourceStudent->id === $targetStudent->id && $sourceInvoice->id === $targetInvoice->id) {
                throw new InvalidArgumentException('لا يمكن التحويل من نفس الفاتورة إلى نفسها.');
            }

            $year = (int) date('Y', strtotime($transferDate));
            $voucherNumber = $this->settingsService->generateTransferVoucherNumber($branchId, FinanceTransferVoucher::TYPE_PAID_AMOUNT, $year);

            $sourceBeforeLedger = $this->ledgerService->getCurrentBalance($sourceStudent->id, $branchId);
            $targetBeforeLedger = $this->ledgerService->getCurrentBalance($targetStudent->id, $branchId);
            $sourceBeforePaid = round((float) $sourceInvoice->paid_total, 2);
            $targetBeforePaid = round((float) $targetInvoice->paid_total, 2);

            $sourceName = $sourceStudent->user?->name ?? "طالب #{$sourceStudent->id}";
            $targetName = $targetStudent->user?->name ?? "طالب #{$targetStudent->id}";

            // Reverse paid amounts on source installments (LIFO)
            $sourceInstDeltas = [];
            $leftToReverse = $amount;
            $sourceInstallments = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $sourceInvoice->id)
                ->where('paid_amount', '>', 0)
                ->orderByDesc('due_date')
                ->orderByDesc('installment_number')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            foreach ($sourceInstallments as $inst) {
                if ($leftToReverse <= 0) {
                    break;
                }
                $take = min(round((float) $inst->paid_amount, 2), $leftToReverse);
                $newPaid = max(0, round((float) $inst->paid_amount - $take, 2));
                $newRem = max(0, round((float) $inst->amount - $newPaid, 2));
                $inst->update([
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newRem,
                    'status' => $this->resolveInstallmentStatus($inst->due_date, $newPaid, $newRem),
                ]);
                $sourceInstDeltas[] = ['id' => $inst->id, 'delta' => $take];
                $leftToReverse = round($leftToReverse - $take, 2);
            }

            $srcPaid = max(0, round((float) $sourceInvoice->paid_total - $amount, 2));
            $srcRem = max(0, round((float) $sourceInvoice->net_total - $srcPaid, 2));
            $sourceInvoice->update([
                'paid_total' => $srcPaid,
                'remaining_balance' => $srcRem,
                'status' => $this->determineInvoiceStatus($sourceInvoice->fresh('installments'), $srcPaid, $srcRem),
            ]);

            // Apply paid amount on target installments (FIFO)
            $targetInstDeltas = [];
            $leftToApply = $amount;
            $targetInstallments = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $targetInvoice->id)
                ->where('remaining_amount', '>', 0)
                ->orderBy('due_date')
                ->orderBy('installment_number')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($targetInstallments as $inst) {
                if ($leftToApply <= 0) {
                    break;
                }
                $take = min(round((float) $inst->remaining_amount, 2), $leftToApply);
                $newPaid = round((float) $inst->paid_amount + $take, 2);
                $newRem = max(0, round((float) $inst->amount - $newPaid, 2));
                $inst->update([
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newRem,
                    'status' => $this->resolveInstallmentStatus($inst->due_date, $newPaid, $newRem),
                ]);
                $targetInstDeltas[] = ['id' => $inst->id, 'delta' => $take];
                $leftToApply = round($leftToApply - $take, 2);
            }

            $tgtPaid = round((float) $targetInvoice->paid_total + $amount, 2);
            $tgtRem = max(0, round((float) $targetInvoice->net_total - $tgtPaid, 2));
            $targetInvoice->update([
                'paid_total' => $tgtPaid,
                'remaining_balance' => $tgtRem,
                'status' => $this->determineInvoiceStatus($targetInvoice->fresh('installments'), $tgtPaid, $tgtRem),
            ]);

            $voucher = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'voucher_number' => $voucherNumber,
                'transfer_type' => FinanceTransferVoucher::TYPE_PAID_AMOUNT,
                'transfer_date' => $transferDate,
                'amount' => $amount,
                'status' => FinanceTransferVoucher::STATUS_POSTED,
                'source_student_id' => $sourceStudent->id,
                'source_invoice_id' => $sourceInvoice->id,
                'source_academic_year_id' => $sourceInvoice->academic_year_id,
                'target_student_id' => $targetStudent->id,
                'target_invoice_id' => $targetInvoice->id,
                'target_academic_year_id' => $targetInvoice->academic_year_id,
                'reason' => $reason,
                'notes' => $data['notes'] ?? null,
                'meta' => [
                    'source_installments' => $sourceInstDeltas,
                    'target_installments' => $targetInstDeltas,
                    'source_before_paid' => $sourceBeforePaid,
                    'source_after_paid' => $srcPaid,
                    'target_before_paid' => $targetBeforePaid,
                    'target_after_paid' => $tgtPaid,
                    'source_before_ledger' => $sourceBeforeLedger,
                    'source_after_ledger' => round($sourceBeforeLedger + $amount, 2),
                    'target_before_ledger' => $targetBeforeLedger,
                    'target_after_ledger' => round($targetBeforeLedger - $amount, 2),
                    'unallocated_target_credit' => $leftToApply,
                ],
                'review_status' => FinanceTransferVoucher::REVIEW_UNREVIEWED,
                'created_by' => $actorId,
            ]);

            $this->ledgerService->recordEntry([
                'branch_id' => $branchId,
                'student_id' => $sourceStudent->id,
                'academic_year_id' => $sourceInvoice->academic_year_id,
                'entry_date' => $transferDate,
                'entry_type' => StudentLedgerEntry::TYPE_PAYMENT_TRANSFER,
                'reference_type' => FinanceTransferVoucher::class,
                'reference_id' => $voucher->id,
                'debit' => $amount,
                'credit' => 0.00,
                'description' => "سند تحويل مبلغ مدفوع رقم {$voucherNumber} إلى {$targetName}",
                'created_by' => $actorId,
            ]);

            $this->ledgerService->recordEntry([
                'branch_id' => $branchId,
                'student_id' => $targetStudent->id,
                'academic_year_id' => $targetInvoice->academic_year_id,
                'entry_date' => $transferDate,
                'entry_type' => StudentLedgerEntry::TYPE_PAYMENT_TRANSFER,
                'reference_type' => FinanceTransferVoucher::class,
                'reference_id' => $voucher->id,
                'debit' => 0.00,
                'credit' => $amount,
                'description' => "سند تحويل مبلغ مدفوع رقم {$voucherNumber} من {$sourceName}",
                'created_by' => $actorId,
            ]);

            $this->holdService->evaluateStudentHold($sourceStudent, $sourceInvoice->academic_year_id);
            $this->holdService->evaluateStudentHold($targetStudent, $targetInvoice->academic_year_id);

            return $voucher->fresh(['sourceStudent.user', 'targetStudent.user', 'sourceInvoice', 'targetInvoice', 'creator']);
        });
    }

    public function reverseTransfer(FinanceTransferVoucher $voucher, int $actorId, string $reason): FinanceTransferVoucher
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لعكس سند التحويل.');
        }

        return DB::transaction(function () use ($voucher, $actorId, $reason) {
            $locked = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
                ->whereKey($voucher->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === FinanceTransferVoucher::STATUS_REVERSED) {
                throw new InvalidArgumentException('سند التحويل معكوس بالفعل.');
            }

            if ($locked->review_status === FinanceTransferVoucher::REVIEW_REVIEWED) {
                throw new InvalidArgumentException('لا يمكن عكس سند تحويل تمت مراجعته. يرجى تحرير المراجعة أولاً.');
            }

            $transferDate = $locked->transfer_date?->toDateString() ?? now()->toDateString();
            $this->settingsService->assertDateNotLocked((int) $locked->branch_id, $transferDate, false);

            $amount = round((float) $locked->amount, 2);
            $meta = is_array($locked->meta) ? $locked->meta : [];
            $sourceInvoice = $locked->source_invoice_id
                ? StudentInvoice::withoutGlobalScope('branch_isolation')->whereKey($locked->source_invoice_id)->lockForUpdate()->first()
                : null;
            $targetInvoice = $locked->target_invoice_id
                ? StudentInvoice::withoutGlobalScope('branch_isolation')->whereKey($locked->target_invoice_id)->lockForUpdate()->first()
                : null;

            if ($locked->transfer_type === FinanceTransferVoucher::TYPE_REMAINING_FEES) {
                if (!empty($meta['source_item_id'])) {
                    StudentInvoiceItem::whereKey((int) $meta['source_item_id'])->delete();
                }
                if (!empty($meta['target_item_id'])) {
                    StudentInvoiceItem::whereKey((int) $meta['target_item_id'])->delete();
                }

                foreach (($meta['source_installments'] ?? []) as $row) {
                    $inst = StudentInstallment::withoutGlobalScope('branch_isolation')->whereKey((int) $row['id'])->lockForUpdate()->first();
                    if ($inst) {
                        $delta = round((float) $row['delta'], 2);
                        $newAmount = round((float) $inst->amount + $delta, 2);
                        $newRem = round((float) $inst->remaining_amount + $delta, 2);
                        $inst->update([
                            'amount' => $newAmount,
                            'remaining_amount' => $newRem,
                            'status' => $this->resolveInstallmentStatus($inst->due_date, (float) $inst->paid_amount, $newRem),
                        ]);
                    }
                }

                if (!empty($meta['target_installment_id'])) {
                    $tgtInst = StudentInstallment::withoutGlobalScope('branch_isolation')->whereKey((int) $meta['target_installment_id'])->lockForUpdate()->first();
                    if ($tgtInst && (float) $tgtInst->paid_amount > 0) {
                        throw new InvalidArgumentException('لا يمكن عكس التحويل لأن القسط المحوّل للطالب الهدف تم سداده جزئياً أو كلياً.');
                    }
                    $tgtInst?->delete();
                }

                if ($sourceInvoice) {
                    $srcSubtotal = round((float) $sourceInvoice->subtotal + $amount, 2);
                    $srcNet = round((float) $sourceInvoice->net_total + $amount, 2);
                    $srcRem = max(0, round($srcNet - (float) $sourceInvoice->paid_total, 2));
                    $sourceInvoice->update([
                        'subtotal' => $srcSubtotal,
                        'net_total' => $srcNet,
                        'remaining_balance' => $srcRem,
                        'status' => $this->determineInvoiceStatus($sourceInvoice->fresh('installments'), (float) $sourceInvoice->paid_total, $srcRem),
                    ]);
                }

                if ($targetInvoice) {
                    $tgtSubtotal = round((float) $targetInvoice->subtotal - $amount, 2);
                    $tgtNet = max(round((float) $targetInvoice->paid_total, 2), round((float) $targetInvoice->net_total - $amount, 2));
                    $tgtRem = max(0, round($tgtNet - (float) $targetInvoice->paid_total, 2));
                    $status = (!empty($meta['created_target_invoice']) && $tgtNet <= 0 && (float) $targetInvoice->paid_total <= 0)
                        ? StudentInvoice::STATUS_CANCELLED
                        : $this->determineInvoiceStatus($targetInvoice->fresh('installments'), (float) $targetInvoice->paid_total, $tgtRem);

                    $targetInvoice->update([
                        'subtotal' => $tgtSubtotal,
                        'net_total' => $tgtNet,
                        'remaining_balance' => $tgtRem,
                        'status' => $status,
                    ]);
                }

                $this->ledgerService->recordEntry([
                    'branch_id' => $locked->branch_id,
                    'student_id' => $locked->source_student_id,
                    'academic_year_id' => $locked->source_academic_year_id,
                    'entry_date' => now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_VOID,
                    'reference_type' => FinanceTransferVoucher::class,
                    'reference_id' => $locked->id,
                    'debit' => $amount,
                    'credit' => 0.00,
                    'description' => "عكس سند تحويل رسوم متبقية {$locked->voucher_number}: {$reason}",
                    'created_by' => $actorId,
                ]);

                $this->ledgerService->recordEntry([
                    'branch_id' => $locked->branch_id,
                    'student_id' => $locked->target_student_id,
                    'academic_year_id' => $locked->target_academic_year_id,
                    'entry_date' => now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_VOID,
                    'reference_type' => FinanceTransferVoucher::class,
                    'reference_id' => $locked->id,
                    'debit' => 0.00,
                    'credit' => $amount,
                    'description' => "عكس سند تحويل رسوم متبقية {$locked->voucher_number}: {$reason}",
                    'created_by' => $actorId,
                ]);
            } else {
                // Reverse paid amount transfer
                foreach (($meta['source_installments'] ?? []) as $row) {
                    $inst = StudentInstallment::withoutGlobalScope('branch_isolation')->whereKey((int) $row['id'])->lockForUpdate()->first();
                    if ($inst) {
                        $delta = round((float) $row['delta'], 2);
                        $newPaid = round((float) $inst->paid_amount + $delta, 2);
                        $newRem = max(0, round((float) $inst->amount - $newPaid, 2));
                        $inst->update([
                            'paid_amount' => $newPaid,
                            'remaining_amount' => $newRem,
                            'status' => $this->resolveInstallmentStatus($inst->due_date, $newPaid, $newRem),
                        ]);
                    }
                }

                foreach (($meta['target_installments'] ?? []) as $row) {
                    $inst = StudentInstallment::withoutGlobalScope('branch_isolation')->whereKey((int) $row['id'])->lockForUpdate()->first();
                    if ($inst) {
                        $delta = round((float) $row['delta'], 2);
                        $newPaid = max(0, round((float) $inst->paid_amount - $delta, 2));
                        $newRem = max(0, round((float) $inst->amount - $newPaid, 2));
                        $inst->update([
                            'paid_amount' => $newPaid,
                            'remaining_amount' => $newRem,
                            'status' => $this->resolveInstallmentStatus($inst->due_date, $newPaid, $newRem),
                        ]);
                    }
                }

                if ($sourceInvoice) {
                    $srcPaid = round((float) $sourceInvoice->paid_total + $amount, 2);
                    $srcRem = max(0, round((float) $sourceInvoice->net_total - $srcPaid, 2));
                    $sourceInvoice->update([
                        'paid_total' => $srcPaid,
                        'remaining_balance' => $srcRem,
                        'status' => $this->determineInvoiceStatus($sourceInvoice->fresh('installments'), $srcPaid, $srcRem),
                    ]);
                }

                if ($targetInvoice) {
                    $tgtPaid = max(0, round((float) $targetInvoice->paid_total - $amount, 2));
                    $tgtRem = max(0, round((float) $targetInvoice->net_total - $tgtPaid, 2));
                    $targetInvoice->update([
                        'paid_total' => $tgtPaid,
                        'remaining_balance' => $tgtRem,
                        'status' => $this->determineInvoiceStatus($targetInvoice->fresh('installments'), $tgtPaid, $tgtRem),
                    ]);
                }

                $this->ledgerService->recordEntry([
                    'branch_id' => $locked->branch_id,
                    'student_id' => $locked->source_student_id,
                    'academic_year_id' => $locked->source_academic_year_id,
                    'entry_date' => now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_VOID,
                    'reference_type' => FinanceTransferVoucher::class,
                    'reference_id' => $locked->id,
                    'debit' => 0.00,
                    'credit' => $amount,
                    'description' => "عكس سند تحويل مبلغ مدفوع {$locked->voucher_number}: {$reason}",
                    'created_by' => $actorId,
                ]);

                $this->ledgerService->recordEntry([
                    'branch_id' => $locked->branch_id,
                    'student_id' => $locked->target_student_id,
                    'academic_year_id' => $locked->target_academic_year_id,
                    'entry_date' => now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_VOID,
                    'reference_type' => FinanceTransferVoucher::class,
                    'reference_id' => $locked->id,
                    'debit' => $amount,
                    'credit' => 0.00,
                    'description' => "عكس سند تحويل مبلغ مدفوع {$locked->voucher_number}: {$reason}",
                    'created_by' => $actorId,
                ]);
            }

            $locked->update([
                'status' => FinanceTransferVoucher::STATUS_REVERSED,
                'reversed_by' => $actorId,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ]);

            if ($sourceStudent = Student::find($locked->source_student_id)) {
                $this->holdService->evaluateStudentHold($sourceStudent, $locked->source_academic_year_id);
            }
            if ($targetStudent = Student::find($locked->target_student_id)) {
                $this->holdService->evaluateStudentHold($targetStudent, $locked->target_academic_year_id);
            }

            return $locked->fresh(['sourceStudent.user', 'targetStudent.user', 'sourceInvoice', 'targetInvoice', 'reversedBy']);
        });
    }

    private function resolveSourceInvoice(int $branchId, int $studentId, string $type, ?int $invoiceId, bool $lock): ?StudentInvoice
    {
        $query = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('student_id', $studentId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);

        if ($invoiceId) {
            $query->whereKey($invoiceId);
        } elseif ($type === FinanceTransferVoucher::TYPE_PAID_AMOUNT) {
            $query->where('paid_total', '>', 0)->orderByDesc('id');
        } else {
            $query->where('remaining_balance', '>', 0)->orderBy('issue_date')->orderBy('id');
        }

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function resolveTargetInvoice(int $branchId, int $studentId, string $type, ?int $invoiceId, bool $lock): ?StudentInvoice
    {
        $query = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('student_id', $studentId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);

        if ($invoiceId) {
            $query->whereKey($invoiceId);
        } elseif ($type === FinanceTransferVoucher::TYPE_PAID_AMOUNT) {
            $query->where('remaining_balance', '>', 0)->orderBy('issue_date')->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? ($invoiceId ? null : StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('student_id', $studentId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->orderByDesc('id')
            ->first());
    }

    private function resolveInstallmentStatus($dueDate, float $paid, float $remaining): string
    {
        if ($remaining <= 0) {
            return StudentInstallment::STATUS_PAID;
        }
        $isOverdue = $dueDate && Carbon::parse($dueDate)->toDateString() < Carbon::today()->toDateString();
        if ($isOverdue) {
            return StudentInstallment::STATUS_OVERDUE;
        }

        return $paid > 0 ? StudentInstallment::STATUS_PARTIAL : StudentInstallment::STATUS_PENDING;
    }

    private function determineInvoiceStatus(StudentInvoice $invoice, float $paid, float $remaining): string
    {
        if ($invoice->status === StudentInvoice::STATUS_CANCELLED) {
            return StudentInvoice::STATUS_CANCELLED;
        }
        if ($remaining <= 0) {
            return StudentInvoice::STATUS_PAID;
        }
        $hasOverdue = $invoice->installments->contains(
            fn (StudentInstallment $i) => $i->status === StudentInstallment::STATUS_OVERDUE && (float) $i->remaining_amount > 0
        );
        if ($hasOverdue) {
            return StudentInvoice::STATUS_OVERDUE;
        }

        return $paid > 0 ? StudentInvoice::STATUS_PARTIAL : StudentInvoice::STATUS_ISSUED;
    }
}
