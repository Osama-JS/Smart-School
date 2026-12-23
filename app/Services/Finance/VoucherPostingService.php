<?php

namespace App\Services\Finance;

use App\Models\FinancePostingBatch;
use App\Models\FinanceSetting;
use App\Models\StudentPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VoucherPostingService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentPaymentService $paymentService
    ) {
    }

    public function shouldAutoPost(FinanceSetting $setting, float $amount, ?bool $forceDraft = null): bool
    {
        if ($forceDraft === true) {
            return false;
        }

        $mode = $setting->voucher_posting_mode ?: FinanceSetting::POSTING_AUTO;

        return match ($mode) {
            FinanceSetting::POSTING_DRAFT => false,
            FinanceSetting::POSTING_THRESHOLD => $amount <= (float) $setting->posting_approval_threshold,
            default => true,
        };
    }

    public function postPayment(
        StudentPayment $payment,
        int $posterId,
        ?array $allocations = null,
        ?int $invoiceId = null
    ): StudentPayment {
        return DB::transaction(function () use ($payment, $posterId, $allocations, $invoiceId) {
            $locked = StudentPayment::withoutGlobalScope('branch_isolation')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StudentPayment::STATUS_DRAFT) {
                throw new InvalidArgumentException('يمكن ترحيل السندات التي بحالة مسودة فقط.');
            }

            $this->settingsService->assertDateNotLocked(
                (int) $locked->branch_id,
                $locked->payment_date?->toDateString() ?? now()->toDateString(),
                false
            );

            $locked->update([
                'status' => StudentPayment::STATUS_POSTED,
                'posted_by' => $posterId,
                'posted_at' => now(),
            ]);

            $this->paymentService->allocateAndLedgerPostedPayment($locked, $allocations, $invoiceId, $posterId);

            return $locked->fresh(['allocations', 'student']);
        });
    }

    public function postBatch(array $paymentIds, int $posterId, int $branchId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $paymentIds))));
        $postedIds = [];
        $skipped = 0;

        foreach ($ids as $id) {
            $payment = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->find($id);

            if (!$payment || $payment->status !== StudentPayment::STATUS_DRAFT) {
                $skipped++;
                continue;
            }

            $posted = $this->postPayment($payment, $posterId);
            $postedIds[] = $posted->id;
        }

        return [
            'posted_count' => count($postedIds),
            'skipped_count' => $skipped,
            'payment_ids' => $postedIds,
        ];
    }

    public function updateDraftPayment(StudentPayment $payment, array $data): StudentPayment
    {
        return DB::transaction(function () use ($payment, $data) {
            $locked = StudentPayment::withoutGlobalScope('branch_isolation')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StudentPayment::STATUS_DRAFT) {
                throw new InvalidArgumentException('لا يمكن تعديل سند بعد ترحيله. عدّل المسودات فقط أو استخدم الإلغاء العكسي.');
            }

            if (isset($data['payment_date'])) {
                $this->settingsService->assertDateNotLocked((int) $locked->branch_id, (string) $data['payment_date'], true);
            }

            $allowed = ['amount', 'payment_method', 'payment_date', 'reference_no', 'bank_name', 'notes'];
            $locked->fill(array_intersect_key($data, array_flip($allowed)));
            $locked->save();

            return $locked->fresh();
        });
    }

    public function deleteDraftPayment(StudentPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $locked = StudentPayment::withoutGlobalScope('branch_isolation')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StudentPayment::STATUS_DRAFT) {
                throw new InvalidArgumentException('لا يمكن حذف سند مرحّل أو ملغى. يُسمح بحذف المسودات فقط.');
            }

            $locked->delete();
        });
    }

    public function getOpenCashboxSummary(int $branchId, ?string $date = null, ?int $cashierId = null, bool $upToDate = false): array
    {
        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'receivedBy:id,name'])
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->whereNull('posting_batch_id')
            ->when($date !== null && $date !== '', fn ($q) => $q->whereDate('payment_date', $upToDate ? '<=' : '=', $date))
            ->when($cashierId !== null, fn ($q) => $q->where('received_by', $cashierId))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        return $this->aggregateBatchTotals($payments);
    }

    public function closeDailyCashbox(
        int $branchId,
        int $closerId,
        ?string $batchDate = null,
        ?int $cashierId = null,
        ?string $notes = null
    ): FinancePostingBatch {
        $batchDate = $batchDate ?: now()->toDateString();

        return DB::transaction(function () use ($branchId, $closerId, $batchDate, $cashierId, $notes) {
            $payments = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('status', StudentPayment::STATUS_POSTED)
                ->whereNull('posting_batch_id')
                ->whereDate('payment_date', '<=', $batchDate)
                ->when($cashierId !== null, fn ($q) => $q->where('received_by', $cashierId))
                ->lockForUpdate()
                ->get();

            if ($payments->isEmpty()) {
                throw new InvalidArgumentException('لا توجد سندات مرحّلة مفتوحة لإقفال الصندوق.');
            }

            $totals = $this->aggregateBatchTotals($payments);
            $year = (int) date('Y', strtotime($batchDate));
            $batchNumber = $this->settingsService->generateBatchNumber($branchId, $year);

            $batch = FinancePostingBatch::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'batch_number' => $batchNumber,
                'batch_date' => $batchDate,
                'status' => FinancePostingBatch::STATUS_CLOSED,
                'cashier_id' => $cashierId,
                'posted_by' => $closerId,
                'posted_at' => now(),
                'payments_count' => $totals['payments_count'],
                'total_cash' => $totals['total_cash'],
                'total_bank_transfer' => $totals['total_bank_transfer'],
                'total_pos_card' => $totals['total_pos_card'],
                'total_other' => $totals['total_other'],
                'total_refunds' => $totals['total_refunds'],
                'net_total' => $totals['net_total'],
                'notes' => $notes,
            ]);

            StudentPayment::withoutGlobalScope('branch_isolation')
                ->whereIn('id', $payments->pluck('id')->all())
                ->update(['posting_batch_id' => $batch->id]);

            return $batch->fresh(['cashier:id,name', 'postedBy:id,name', 'payments.student.user:id,name']);
        });
    }

    private function aggregateBatchTotals($payments): array
    {
        $totalCash = 0.0;
        $totalBank = 0.0;
        $totalPos = 0.0;
        $totalOther = 0.0;
        $totalRefunds = 0.0;

        foreach ($payments as $p) {
            $amt = round((float) $p->amount, 2);
            if ($p->direction === StudentPayment::DIRECTION_REFUND) {
                $totalRefunds = round($totalRefunds + $amt, 2);
                continue;
            }
            if ($p->direction !== StudentPayment::DIRECTION_PAYMENT) {
                continue;
            }

            match ($p->payment_method) {
                StudentPayment::METHOD_CASH => $totalCash = round($totalCash + $amt, 2),
                StudentPayment::METHOD_BANK_TRANSFER => $totalBank = round($totalBank + $amt, 2),
                StudentPayment::METHOD_POS_CARD => $totalPos = round($totalPos + $amt, 2),
                default => $totalOther = round($totalOther + $amt, 2),
            };
        }

        $grossReceipts = round($totalCash + $totalBank + $totalPos + $totalOther, 2);

        return [
            'payments' => $payments,
            'payments_count' => $payments->count(),
            'total_cash' => $totalCash,
            'total_bank_transfer' => $totalBank,
            'total_pos_card' => $totalPos,
            'total_other' => $totalOther,
            'total_refunds' => $totalRefunds,
            'net_total' => round($grossReceipts - $totalRefunds, 2),
        ];
    }
}
