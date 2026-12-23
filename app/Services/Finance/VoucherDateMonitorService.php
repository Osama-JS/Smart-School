<?php

namespace App\Services\Finance;

use App\Models\FinanceVoucherDateLog;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VoucherDateMonitorService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentLedgerService $ledgerService
    ) {
    }

    public function changePaymentDate(
        StudentPayment $payment,
        string $newDate,
        int $actorId,
        string $reason,
        ?string $ip = null
    ): FinanceVoucherDateLog {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لتعديل تاريخ السند.');
        }

        return DB::transaction(function () use ($payment, $newDate, $actorId, $reason, $ip) {
            $locked = StudentPayment::withoutGlobalScope('branch_isolation')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === StudentPayment::STATUS_VOIDED) {
                throw new InvalidArgumentException('لا يمكن تعديل تاريخ سند ملغى.');
            }

            if ($locked->posting_batch_id !== null) {
                throw new InvalidArgumentException('لا يمكن تعديل تاريخ سند مُقفل ضمن دفعة إقفال صندوق.');
            }

            if ($locked->review_status === StudentPayment::REVIEW_REVIEWED) {
                throw new InvalidArgumentException('لا يمكن تعديل تاريخ سند تمت مراجعته واعتماده تدقيقياً. يرجى تحرير المراجعة أولاً.');
            }

            $oldDate = $locked->payment_date?->toDateString() ?? now()->toDateString();
            $normalizedNew = date('Y-m-d', strtotime($newDate));

            if ($oldDate === $normalizedNew) {
                throw new InvalidArgumentException('التاريخ الجديد مطابق للتاريخ الحالي للسند.');
            }

            if ($normalizedNew > now()->toDateString()) {
                throw new InvalidArgumentException('لا يمكن تعديل تاريخ السند إلى تاريخ مستقبلي.');
            }

            $this->settingsService->assertDateNotLocked((int) $locked->branch_id, $oldDate, false);
            $this->settingsService->assertDateNotLocked((int) $locked->branch_id, $normalizedNew, false);

            $locked->update(['payment_date' => $normalizedNew]);

            // Keep ledger entry dates & running balances strictly synchronized
            $updatedLedger = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
                ->where('reference_type', StudentPayment::class)
                ->where('reference_id', $locked->id)
                ->update(['entry_date' => $normalizedNew]);

            if ($updatedLedger > 0 && $locked->student_id) {
                $this->ledgerService->recalculateRunningBalances(
                    (int) $locked->student_id,
                    (int) $locked->branch_id
                );
            }

            return FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $locked->branch_id,
                'payment_id' => $locked->id,
                'old_date' => $oldDate,
                'new_date' => $normalizedNew,
                'reason' => $reason,
                'changed_by' => $actorId,
                'ip_address' => $ip,
            ]);
        });
    }

    public function bulkChangePaymentDates(
        array $paymentIds,
        string $newDate,
        int $actorId,
        string $reason,
        int $branchId,
        ?string $ip = null
    ): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $paymentIds))));
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($ids as $id) {
            $payment = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->find($id);

            if (!$payment) {
                $skipped++;
                continue;
            }

            try {
                $this->changePaymentDate($payment, $newDate, $actorId, $reason, $ip);
                $updated++;
            } catch (InvalidArgumentException $e) {
                $skipped++;
                $errors[] = "{$payment->receipt_number}: {$e->getMessage()}";
            }
        }

        return [
            'updated_count' => $updated,
            'skipped_count' => $skipped,
            'errors' => $errors,
        ];
    }

    public function getMonitorReport(int $branchId, array $filters = []): array
    {
        $setting = $this->settingsService->getForBranch($branchId);
        $lockDate = $setting->accounting_lock_date?->toDateString();

        $summaryBase = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when(!empty($filters['from_date']), fn ($q) => $q->whereDate('payment_date', '>=', $filters['from_date']))
            ->when(!empty($filters['to_date']), fn ($q) => $q->whereDate('payment_date', '<=', $filters['to_date']))
            ->when(!empty($filters['received_by']), fn ($q) => $q->where('received_by', (int) $filters['received_by']))
            ->when(!empty($filters['search']), function ($q) use ($filters) {
                $this->applyPaymentSearch($q, $filters['search']);
            });

        $activeSummaryBase = (clone $summaryBase)->where('status', '!=', StudentPayment::STATUS_VOIDED);

        $backdatedCount = (clone $activeSummaryBase)->whereRaw('DATE(payment_date) < DATE(created_at)')->count();
        $futureCount = (clone $activeSummaryBase)->whereRaw('DATE(payment_date) > DATE(created_at)')->count();
        $modifiedCount = (clone $summaryBase)->whereHas('dateLogs')->count();
        $reviewedLockedCount = (clone $activeSummaryBase)
            ->where('review_status', StudentPayment::REVIEW_REVIEWED)
            ->count();
        $voidedCount = (clone $summaryBase)->where('status', StudentPayment::STATUS_VOIDED)->count();
        $totalChangesCount = FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when(!empty($filters['from_date']), fn ($q) => $q->whereDate('created_at', '>=', $filters['from_date']))
            ->when(!empty($filters['to_date']), fn ($q) => $q->whereDate('created_at', '<=', $filters['to_date']))
            ->count();

        $paymentsQuery = $this->buildPaymentsQuery($branchId, $filters);
        $paginator = $paymentsQuery->paginate(25)->withQueryString();
        $paginator->getCollection()->transform(fn (StudentPayment $p) => $this->transformPaymentRow($p, $lockDate));

        return [
            'kpis' => [
                'backdated_count' => $backdatedCount,
                'future_count' => $futureCount,
                'modified_count' => $modifiedCount,
                'reviewed_locked_count' => $reviewedLockedCount,
                'voided_count' => $voidedCount,
                'total_changes_count' => $totalChangesCount,
                'accounting_lock_date' => $lockDate,
            ],
            'payments' => $paginator,
        ];
    }

    public function getMonitorRowsForExport(int $branchId, array $filters = [], int $limit = 1000): array
    {
        $setting = $this->settingsService->getForBranch($branchId);
        $lockDate = $setting->accounting_lock_date?->toDateString();

        return $this->buildPaymentsQuery($branchId, $filters)
            ->limit($limit)
            ->get()
            ->map(fn (StudentPayment $p) => $this->transformPaymentRow($p, $lockDate))
            ->values()
            ->all();
    }

    public function buildAuditLogsQuery(int $branchId, array $filters = [])
    {
        return FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')
            ->with([
                'payment:id,receipt_number,student_id,amount,payment_method,status',
                'payment.student.user:id,name',
                'changedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when(!empty($filters['from_date']), fn ($q) => $q->whereDate('created_at', '>=', $filters['from_date']))
            ->when(!empty($filters['to_date']), fn ($q) => $q->whereDate('created_at', '<=', $filters['to_date']))
            ->when(!empty($filters['search']), function ($q) use ($filters) {
                $term = '%' . trim((string) $filters['search']) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('reason', 'like', $term)
                        ->orWhereHas('payment', function ($pq) use ($term) {
                            $pq->withoutGlobalScope('branch_isolation')
                                ->where('receipt_number', 'like', $term)
                                ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $term));
                        })
                        ->orWhereHas('changedBy', fn ($uq) => $uq->where('name', 'like', $term));
                });
            })
            ->orderByDesc('id');
    }

    private function buildPaymentsQuery(int $branchId, array $filters = [])
    {
        $anomaly = $filters['anomaly'] ?? '';

        return StudentPayment::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'receivedBy:id,name',
                'postingBatch:id,batch_number',
                'dateLogs' => fn ($q) => $q->with('changedBy:id,name')->orderByDesc('id'),
            ])
            ->where('branch_id', $branchId)
            ->when(!empty($filters['from_date']), fn ($q) => $q->whereDate('payment_date', '>=', $filters['from_date']))
            ->when(!empty($filters['to_date']), fn ($q) => $q->whereDate('payment_date', '<=', $filters['to_date']))
            ->when(!empty($filters['received_by']), fn ($q) => $q->where('received_by', (int) $filters['received_by']))
            ->when(!empty($filters['search']), function ($q) use ($filters) {
                $this->applyPaymentSearch($q, $filters['search']);
            })
            ->when($anomaly === 'backdated', function ($q) {
                $q->where('status', '!=', StudentPayment::STATUS_VOIDED)
                    ->whereRaw('DATE(payment_date) < DATE(created_at)');
            })
            ->when($anomaly === 'future', function ($q) {
                $q->where('status', '!=', StudentPayment::STATUS_VOIDED)
                    ->whereRaw('DATE(payment_date) > DATE(created_at)');
            })
            ->when($anomaly === 'modified', fn ($q) => $q->whereHas('dateLogs'))
            ->orderByDesc('payment_date')
            ->orderByDesc('id');
    }

    private function applyPaymentSearch($query, string $search): void
    {
        $term = '%' . trim($search) . '%';
        $query->where(function ($sub) use ($term) {
            $sub->where('receipt_number', 'like', $term)
                ->orWhere('reference_no', 'like', $term)
                ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $term));
        });
    }

    private function transformPaymentRow(StudentPayment $p, ?string $lockDate): array
    {
        $payDate = $p->payment_date?->toDateString();
        $entryDate = $p->created_at?->toDateString();
        $diffDays = ($payDate && $entryDate)
            ? (int) Carbon::parse($entryDate)->startOfDay()->diffInDays(Carbon::parse($payDate)->startOfDay(), false)
            : 0;

        $isVoided = $p->status === StudentPayment::STATUS_VOIDED;
        $canEdit = true;
        $lockReason = null;

        if ($isVoided) {
            $canEdit = false;
            $lockReason = 'سند ملغى';
        } elseif ($p->posting_batch_id !== null) {
            $canEdit = false;
            $lockReason = 'مقفل بدفعة صندوق (' . ($p->postingBatch?->batch_number ?? '') . ')';
        } elseif ($p->review_status === StudentPayment::REVIEW_REVIEWED) {
            $canEdit = false;
            $lockReason = 'تمت المراجعة التدقيقية';
        } elseif ($lockDate !== null && $payDate !== null && $payDate <= $lockDate) {
            $canEdit = false;
            $lockReason = "فترة مقفلة حتى {$lockDate}";
        }

        $arr = $p->toArray();
        $arr['entry_date'] = $entryDate;
        $arr['entry_date_diff_days'] = $diffDays;
        $arr['is_backdated'] = $diffDays < 0 && !$isVoided;
        $arr['is_future'] = $diffDays > 0 && !$isVoided;
        $arr['can_edit_date'] = $canEdit;
        $arr['lock_reason'] = $lockReason;
        $arr['review_status'] = $p->review_status;

        return $arr;
    }
}
