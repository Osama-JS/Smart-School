<?php

namespace App\Services\Finance;

use App\Models\FinanceTransferVoucher;
use App\Models\FinanceVoucherReviewLog;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VoucherReviewService
{
    public function __construct(private readonly FinanceSettingsService $settingsService)
    {
    }

    public function getInspectData(int $branchId, array $filters = []): array
    {
        $voucherTypeFilter = $filters['review_voucher_type'] ?? '';
        $statusFilter = $filters['review_status'] ?? '';
        $anomalyOnly = !empty($filters['anomaly_only']);
        $search = trim((string) ($filters['review_search'] ?? ''));
        $fromDate = $filters['review_from_date'] ?? '';
        $toDate = $filters['review_to_date'] ?? '';

        $items = collect();

        if ($voucherTypeFilter === '' || $voucherTypeFilter === FinanceVoucherReviewLog::VOUCHER_PAYMENT) {
            $payments = StudentPayment::withoutGlobalScope('branch_isolation')
                ->with([
                    'student.user:id,name',
                    'receivedBy:id,name',
                    'reviewedBy:id,name',
                    'allocations',
                    'dateLogs:id,payment_id',
                ])
                ->where('branch_id', $branchId)
                ->where('status', '!=', StudentPayment::STATUS_DRAFT)
                ->when($fromDate !== '', fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
                ->when($toDate !== '', fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%' . $search . '%';
                    $q->where(function ($sub) use ($like) {
                        $sub->where('receipt_number', 'like', $like)
                            ->orWhere('reference_no', 'like', $like)
                            ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $like));
                    });
                })
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->take(200)
                ->get();

            $paymentIds = $payments->pluck('id')->all();
            $ledgerCounts = empty($paymentIds)
                ? []
                : StudentLedgerEntry::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('reference_type', StudentPayment::class)
                    ->whereIn('reference_id', $paymentIds)
                    ->where('entry_type', '!=', StudentLedgerEntry::TYPE_VOID)
                    ->groupBy('reference_id')
                    ->selectRaw('reference_id, COUNT(*) as cnt')
                    ->pluck('cnt', 'reference_id')
                    ->all();

            foreach ($payments as $p) {
                $anomalies = $this->detectPaymentAnomalies($p, (int) ($ledgerCounts[$p->id] ?? 0));
                $items->push([
                    'voucher_type' => FinanceVoucherReviewLog::VOUCHER_PAYMENT,
                    'voucher_id' => $p->id,
                    'voucher_number' => $p->receipt_number,
                    'sub_type' => $p->direction,
                    'voucher_date' => $p->payment_date?->toDateString(),
                    'amount' => round((float) $p->amount, 2),
                    'party_label' => $p->student?->user?->name ?? '—',
                    'payment_method' => $p->payment_method,
                    'reference_no' => $p->reference_no,
                    'bank_name' => $p->bank_name,
                    'status' => $p->status,
                    'review_status' => $p->review_status ?: StudentPayment::REVIEW_UNREVIEWED,
                    'reviewed_by_name' => $p->reviewedBy?->name,
                    'reviewed_at' => $p->reviewed_at?->format('Y-m-d H:i'),
                    'review_notes' => $p->review_notes,
                    'created_by_name' => $p->receivedBy?->name,
                    'anomalies' => $anomalies,
                    'anomaly_count' => count($anomalies),
                    'is_locked' => $p->posting_batch_id !== null,
                ]);
            }
        }

        if ($voucherTypeFilter === '' || $voucherTypeFilter === FinanceVoucherReviewLog::VOUCHER_TRANSFER) {
            $transfers = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
                ->with([
                    'sourceStudent.user:id,name',
                    'targetStudent.user:id,name',
                    'creator:id,name',
                    'reviewedBy:id,name',
                ])
                ->where('branch_id', $branchId)
                ->when($fromDate !== '', fn ($q) => $q->whereDate('transfer_date', '>=', $fromDate))
                ->when($toDate !== '', fn ($q) => $q->whereDate('transfer_date', '<=', $toDate))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%' . $search . '%';
                    $q->where(function ($sub) use ($like) {
                        $sub->where('voucher_number', 'like', $like)
                            ->orWhere('reason', 'like', $like)
                            ->orWhereHas('sourceStudent.user', fn ($uq) => $uq->where('name', 'like', $like))
                            ->orWhereHas('targetStudent.user', fn ($uq) => $uq->where('name', 'like', $like));
                    });
                })
                ->orderByDesc('transfer_date')
                ->orderByDesc('id')
                ->take(100)
                ->get();

            $transferIds = $transfers->pluck('id')->all();
            $transferLedgerCounts = empty($transferIds)
                ? []
                : StudentLedgerEntry::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('reference_type', FinanceTransferVoucher::class)
                    ->whereIn('reference_id', $transferIds)
                    ->whereIn('entry_type', [StudentLedgerEntry::TYPE_FEE_TRANSFER, StudentLedgerEntry::TYPE_PAYMENT_TRANSFER])
                    ->groupBy('reference_id')
                    ->selectRaw('reference_id, COUNT(*) as cnt')
                    ->pluck('cnt', 'reference_id')
                    ->all();

            foreach ($transfers as $t) {
                $anomalies = $this->detectTransferAnomalies($t, (int) ($transferLedgerCounts[$t->id] ?? 0));
                $src = $t->sourceStudent?->user?->name ?? '—';
                $tgt = $t->targetStudent?->user?->name ?? '—';
                $items->push([
                    'voucher_type' => FinanceVoucherReviewLog::VOUCHER_TRANSFER,
                    'voucher_id' => $t->id,
                    'voucher_number' => $t->voucher_number,
                    'sub_type' => $t->transfer_type,
                    'voucher_date' => $t->transfer_date?->toDateString(),
                    'amount' => round((float) $t->amount, 2),
                    'party_label' => "{$src} ← {$tgt}",
                    'payment_method' => null,
                    'reference_no' => null,
                    'bank_name' => null,
                    'status' => $t->status,
                    'review_status' => $t->review_status ?: FinanceTransferVoucher::REVIEW_UNREVIEWED,
                    'reviewed_by_name' => $t->reviewedBy?->name,
                    'reviewed_at' => $t->reviewed_at?->format('Y-m-d H:i'),
                    'review_notes' => $t->review_notes,
                    'created_by_name' => $t->creator?->name,
                    'anomalies' => $anomalies,
                    'anomaly_count' => count($anomalies),
                    'is_locked' => false,
                ]);
            }
        }

        $summary = [
            'total_count' => $items->count(),
            'unreviewed_count' => $items->where('review_status', 'unreviewed')->count(),
            'flagged_count' => $items->where('review_status', 'flagged')->count(),
            'reviewed_count' => $items->where('review_status', 'reviewed')->count(),
            'anomalies_count' => $items->filter(fn ($r) => $r['anomaly_count'] > 0)->count(),
        ];

        $filtered = $items
            ->when($statusFilter !== '', fn ($c) => $c->where('review_status', $statusFilter))
            ->when($anomalyOnly, fn ($c) => $c->filter(fn ($r) => $r['anomaly_count'] > 0))
            ->sortBy([
                fn ($a, $b) => $this->reviewPriority($a['review_status']) <=> $this->reviewPriority($b['review_status']),
                fn ($a, $b) => strcmp((string) $b['voucher_date'], (string) $a['voucher_date']),
                fn ($a, $b) => $b['voucher_id'] <=> $a['voucher_id'],
            ])
            ->values()
            ->all();

        return [
            'summary' => $summary,
            'items' => $filtered,
        ];
    }

    public function getReviewedLockedItems(int $branchId, array $filters = []): array
    {
        $merged = array_merge($filters, ['review_status' => 'reviewed', 'anomaly_only' => false]);
        $data = $this->getInspectData($branchId, $merged);

        return $data['items'];
    }

    public function markReviewed(
        int $branchId,
        string $voucherType,
        int $voucherId,
        int $actorId,
        ?string $notes = null,
        ?string $ip = null
    ) {
        return $this->transitionReviewStatus(
            $branchId,
            $voucherType,
            $voucherId,
            StudentPayment::REVIEW_REVIEWED,
            FinanceVoucherReviewLog::ACTION_REVIEWED,
            $actorId,
            $notes,
            $ip
        );
    }

    public function flagVoucher(
        int $branchId,
        string $voucherType,
        int $voucherId,
        int $actorId,
        string $notes,
        ?string $ip = null
    ) {
        $notes = trim($notes);
        if ($notes === '') {
            throw new InvalidArgumentException('يجب كتابة ملاحظة التدقيق عند تعليم السند.');
        }

        return $this->transitionReviewStatus(
            $branchId,
            $voucherType,
            $voucherId,
            StudentPayment::REVIEW_FLAGGED,
            FinanceVoucherReviewLog::ACTION_FLAGGED,
            $actorId,
            $notes,
            $ip
        );
    }

    public function bulkMarkReviewed(
        int $branchId,
        array $items,
        int $actorId,
        ?string $notes = null,
        ?string $ip = null
    ): array {
        $count = 0;
        $skipped = 0;

        foreach ($items as $row) {
            try {
                $this->markReviewed(
                    $branchId,
                    (string) ($row['voucher_type'] ?? ''),
                    (int) ($row['voucher_id'] ?? 0),
                    $actorId,
                    $notes,
                    $ip
                );
                $count++;
            } catch (InvalidArgumentException) {
                $skipped++;
            }
        }

        return ['count' => $count, 'skipped' => $skipped];
    }

    public function releaseReview(
        int $branchId,
        string $voucherType,
        int $voucherId,
        int $actorId,
        string $reason,
        ?string $ip = null
    ) {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لتحرير مراجعة السند.');
        }

        return DB::transaction(function () use ($branchId, $voucherType, $voucherId, $actorId, $reason, $ip) {
            [$model, $voucherNumber, $voucherDate] = $this->findLockedVoucher($branchId, $voucherType, $voucherId);

            if (($model->review_status ?? 'unreviewed') === 'unreviewed') {
                throw new InvalidArgumentException('هذا السند غير مراجع بالفعل.');
            }

            if ($voucherDate) {
                $this->settingsService->assertDateNotLocked($branchId, $voucherDate, false);
            }

            $oldStatus = $model->review_status ?: 'reviewed';
            $model->update([
                'review_status' => 'unreviewed',
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_notes' => $reason,
            ]);

            FinanceVoucherReviewLog::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'voucher_type' => $voucherType,
                'voucher_id' => $model->id,
                'voucher_number' => $voucherNumber,
                'action' => FinanceVoucherReviewLog::ACTION_RELEASED,
                'old_status' => $oldStatus,
                'new_status' => 'unreviewed',
                'reason' => $reason,
                'performed_by' => $actorId,
                'ip_address' => $ip,
            ]);

            return $model->fresh();
        });
    }

    public function bulkReleaseReviews(
        int $branchId,
        array $items,
        int $actorId,
        string $reason,
        ?string $ip = null
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لتحرير مراجعة السندات.');
        }

        $count = 0;
        $skipped = 0;

        foreach ($items as $row) {
            try {
                $this->releaseReview(
                    $branchId,
                    (string) ($row['voucher_type'] ?? ''),
                    (int) ($row['voucher_id'] ?? 0),
                    $actorId,
                    $reason,
                    $ip
                );
                $count++;
            } catch (InvalidArgumentException) {
                $skipped++;
            }
        }

        return ['count' => $count, 'skipped' => $skipped];
    }

    private function transitionReviewStatus(
        int $branchId,
        string $voucherType,
        int $voucherId,
        string $newStatus,
        string $action,
        int $actorId,
        ?string $notes,
        ?string $ip
    ) {
        return DB::transaction(function () use ($branchId, $voucherType, $voucherId, $newStatus, $action, $actorId, $notes, $ip) {
            [$model, $voucherNumber] = $this->findLockedVoucher($branchId, $voucherType, $voucherId);

            if ($voucherType === FinanceVoucherReviewLog::VOUCHER_PAYMENT && $model->status === StudentPayment::STATUS_DRAFT) {
                throw new InvalidArgumentException('لا يمكن مراجعة مسودة قبل ترحيلها.');
            }

            $oldStatus = $model->review_status ?: 'unreviewed';
            if ($oldStatus === $newStatus && $action === FinanceVoucherReviewLog::ACTION_REVIEWED) {
                throw new InvalidArgumentException('السند مراجع ومعتمد بالفعل.');
            }

            $model->update([
                'review_status' => $newStatus,
                'reviewed_by' => $actorId,
                'reviewed_at' => now(),
                'review_notes' => $notes ? trim($notes) : null,
            ]);

            FinanceVoucherReviewLog::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'voucher_type' => $voucherType,
                'voucher_id' => $model->id,
                'voucher_number' => $voucherNumber,
                'action' => $action,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'reason' => $notes ? trim($notes) : null,
                'performed_by' => $actorId,
                'ip_address' => $ip,
            ]);

            return $model->fresh();
        });
    }

    private function findLockedVoucher(int $branchId, string $voucherType, int $voucherId): array
    {
        if ($voucherType === FinanceVoucherReviewLog::VOUCHER_PAYMENT) {
            $model = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereKey($voucherId)
                ->lockForUpdate()
                ->firstOrFail();

            return [$model, $model->receipt_number, $model->payment_date?->toDateString()];
        }

        if ($voucherType === FinanceVoucherReviewLog::VOUCHER_TRANSFER) {
            $model = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereKey($voucherId)
                ->lockForUpdate()
                ->firstOrFail();

            return [$model, $model->voucher_number, $model->transfer_date?->toDateString()];
        }

        throw new InvalidArgumentException('نوع السند غير مدعوم للمراجعة.');
    }

    private function detectPaymentAnomalies(StudentPayment $p, int $ledgerCount): array
    {
        $anomalies = [];
        $amount = round((float) $p->amount, 2);

        if ($p->status === StudentPayment::STATUS_VOIDED) {
            $anomalies[] = ['code' => 'voided', 'severity' => 'warn', 'label' => 'سند ملغى'];
        }

        if ($p->status === StudentPayment::STATUS_POSTED && $p->direction === StudentPayment::DIRECTION_PAYMENT) {
            $allocSum = round((float) $p->allocations->sum('allocated_amount'), 2);
            if ($allocSum > 0 && abs($allocSum - $amount) > 0.01) {
                $anomalies[] = ['code' => 'alloc_mismatch', 'severity' => 'error', 'label' => 'تعارض توزيع'];
            } elseif ($p->allocations->isEmpty()) {
                $anomalies[] = ['code' => 'unallocated', 'severity' => 'warn', 'label' => 'غير موزّع على فاتورة'];
            }
        }

        if ($p->status === StudentPayment::STATUS_POSTED) {
            if ($ledgerCount === 0) {
                $anomalies[] = ['code' => 'missing_ledger', 'severity' => 'error', 'label' => 'قيد أستاذ ناقص'];
            } elseif ($ledgerCount > 1) {
                $anomalies[] = ['code' => 'duplicate_ledger', 'severity' => 'error', 'label' => 'تكرار قيد أستاذ'];
            }
        }

        if ($p->payment_date && $p->created_at && $p->payment_date->toDateString() < $p->created_at->toDateString()) {
            $anomalies[] = ['code' => 'backdated', 'severity' => 'warn', 'label' => 'تاريخ رجعي'];
        }

        if ($p->dateLogs->isNotEmpty()) {
            $anomalies[] = ['code' => 'date_modified', 'severity' => 'warn', 'label' => 'تاريخ معدّل'];
        }

        if (in_array($p->payment_method, [StudentPayment::METHOD_BANK_TRANSFER, StudentPayment::METHOD_CHEQUE], true)
            && (empty(trim((string) $p->reference_no)) || empty(trim((string) $p->bank_name)))) {
            $anomalies[] = ['code' => 'missing_ref', 'severity' => 'warn', 'label' => 'بيانات مرجع/بنك ناقصة'];
        }

        return $anomalies;
    }

    private function detectTransferAnomalies(FinanceTransferVoucher $t, int $ledgerCount): array
    {
        $anomalies = [];

        if ($t->status === FinanceTransferVoucher::STATUS_REVERSED) {
            $anomalies[] = ['code' => 'reversed', 'severity' => 'warn', 'label' => 'تحويل معكوس'];
        }

        if ($t->status === FinanceTransferVoucher::STATUS_POSTED && $ledgerCount !== 2) {
            $anomalies[] = ['code' => 'missing_ledger', 'severity' => 'error', 'label' => 'قيد أستاذ غير متوازن'];
        }

        if ($t->transfer_date && $t->created_at && $t->transfer_date->toDateString() < $t->created_at->toDateString()) {
            $anomalies[] = ['code' => 'backdated', 'severity' => 'warn', 'label' => 'تاريخ رجعي'];
        }

        return $anomalies;
    }

    private function reviewPriority(string $status): int
    {
        return match ($status) {
            'flagged' => 0,
            'unreviewed' => 1,
            default => 2,
        };
    }
}
