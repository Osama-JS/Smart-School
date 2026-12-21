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
            ->when(!empty($filters['to_date']), fn ($q) => $q->whereDate('payment_date', '<=', $filters['to_date']));

        $backdatedCount = (clone $summaryBase)->whereRaw('DATE(payment_date) < DATE(created_at)')->count();
        $futureCount = (clone $summaryBase)->whereRaw('DATE(payment_date) > DATE(created_at)')->count();
        $modifiedCount = (clone $summaryBase)->whereHas('dateLogs')->count();
        $totalChangesCount = FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->count();

        $anomaly = $filters['anomaly'] ?? '';
        $paymentsQuery = StudentPayment::withoutGlobalScope('branch_isolation')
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
                $term = '%' . trim($filters['search']) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('receipt_number', 'like', $term)
                        ->orWhere('reference_no', 'like', $term)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $term));
                });
            })
            ->when($anomaly === 'backdated', fn ($q) => $q->whereRaw('DATE(payment_date) < DATE(created_at)'))
            ->when($anomaly === 'future', fn ($q) => $q->whereRaw('DATE(payment_date) > DATE(created_at)'))
            ->when($anomaly === 'modified', fn ($q) => $q->whereHas('dateLogs'))
            ->orderByDesc('payment_date')
            ->orderByDesc('id');

        $paginator = $paymentsQuery->paginate(25)->withQueryString();
        $paginator->getCollection()->transform(function (StudentPayment $p) use ($lockDate) {
            $payDate = $p->payment_date?->toDateString();
            $entryDate = $p->created_at?->toDateString();
            $diffDays = ($payDate && $entryDate)
                ? (int) Carbon::parse($entryDate)->startOfDay()->diffInDays(Carbon::parse($payDate)->startOfDay(), false)
                : 0;

            $canEdit = true;
            $lockReason = null;
            if ($p->status === StudentPayment::STATUS_VOIDED) {
                $canEdit = false;
                $lockReason = 'سند ملغى';
            } elseif ($p->posting_batch_id !== null) {
                $canEdit = false;
                $lockReason = 'مقفل بدفعة صندوق (' . ($p->postingBatch?->batch_number ?? '') . ')';
            } elseif ($lockDate !== null && $payDate !== null && $payDate <= $lockDate) {
                $canEdit = false;
                $lockReason = "فترة مقفلة حتى {$lockDate}";
            }

            $arr = $p->toArray();
            $arr['entry_date'] = $entryDate;
            $arr['entry_date_diff_days'] = $diffDays;
            $arr['is_backdated'] = $diffDays < 0;
            $arr['is_future'] = $diffDays > 0;
            $arr['can_edit_date'] = $canEdit;
            $arr['lock_reason'] = $lockReason;
            return $arr;
        });

        return [
            'kpis' => [
                'backdated_count' => $backdatedCount,
                'future_count' => $futureCount,
                'modified_count' => $modifiedCount,
                'total_changes_count' => $totalChangesCount,
                'accounting_lock_date' => $lockDate,
            ],
            'payments' => $paginator,
        ];
    }
}
