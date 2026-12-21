<?php

namespace App\Services\Finance;

use App\Models\BankTransferSubmission;
use App\Models\Branch;
use App\Models\Enrollment;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use Carbon\Carbon;

class FinanceReportService
{
    public function getBranchDashboardStats(int $branchId, ?int $academicYearId = null): array
    {
        $invoiceQuery = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId));

        $totalBilled = round((float) (clone $invoiceQuery)->sum('net_total'), 2);
        $totalDiscounts = round((float) (clone $invoiceQuery)->sum('discount_total'), 2);
        $totalTax = round((float) (clone $invoiceQuery)->sum('tax_total'), 2);
        $totalCollected = round((float) (clone $invoiceQuery)->sum('paid_total'), 2);
        $totalRemaining = round((float) (clone $invoiceQuery)->sum('remaining_balance'), 2);

        $totalOverdue = round((float) StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentInstallment::STATUS_OVERDUE)
            ->where('remaining_amount', '>', 0)
            ->whereHas('invoice', function ($q) use ($academicYearId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                if ($academicYearId !== null) {
                    $q->where('academic_year_id', $academicYearId);
                }
            })
            ->sum('remaining_amount'), 2);

        $collectionRate = $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 2) : 0.0;

        $pendingTransfersCount = BankTransferSubmission::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', BankTransferSubmission::STATUS_PENDING)
            ->count();

        $pendingDiscountsCount = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentDiscount::STATUS_PENDING)
            ->count();

        $blockedStudentsCount = Enrollment::where('status', 'active')
            ->where('is_result_blocked', true)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereHas('division', fn ($q) => $q->where('branch_id', $branchId))
            ->count();

        $monthlyCollections = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = Carbon::now()->subMonths($i)->startOfMonth();
            $monthEnd = Carbon::now()->subMonths($i)->endOfMonth();

            $sum = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('status', StudentPayment::STATUS_POSTED)
                ->where('direction', StudentPayment::DIRECTION_PAYMENT)
                ->whereBetween('payment_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->sum('amount');

            $monthlyCollections[] = [
                'month' => $monthStart->format('Y-m'),
                'label' => $monthStart->translatedFormat('M Y'),
                'amount' => round((float) $sum, 2),
            ];
        }

        $paymentMethodBreakdown = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->selectRaw('payment_method, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($row) => [
                'method' => $row->payment_method,
                'count' => (int) $row->count,
                'total' => round((float) $row->total, 2),
            ])
            ->values()
            ->all();

        return [
            'total_billed' => $totalBilled,
            'total_discounts' => $totalDiscounts,
            'total_tax' => $totalTax,
            'total_collected' => $totalCollected,
            'total_remaining' => $totalRemaining,
            'total_overdue' => $totalOverdue,
            'collection_rate' => $collectionRate,
            'pending_transfers_count' => $pendingTransfersCount,
            'pending_discounts_count' => $pendingDiscountsCount,
            'blocked_students_count' => $blockedStudentsCount,
            'monthly_collections' => $monthlyCollections,
            'payment_method_breakdown' => $paymentMethodBreakdown,
        ];
    }

    public function getCollectionReport(
        int $branchId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $paymentMethod = null,
        ?int $receivedBy = null
    ): array {
        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user', 'receivedBy'])
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($paymentMethod !== null && $paymentMethod !== '', fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($receivedBy !== null, fn ($q) => $q->where('received_by', $receivedBy))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $totalReceipts = round((float) $payments
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->sum('amount'), 2);
        $totalRefunds = round((float) $payments
            ->where('direction', StudentPayment::DIRECTION_REFUND)
            ->sum('amount'), 2);
        $totalCreditNotes = round((float) $payments
            ->where('direction', StudentPayment::DIRECTION_CREDIT_NOTE)
            ->sum('amount'), 2);

        $byMethod = $payments
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->groupBy('payment_method')
            ->map(fn ($group, $method) => [
                'method' => $method,
                'count' => $group->count(),
                'total' => round((float) $group->sum('amount'), 2),
            ])
            ->values()
            ->all();

        $byCollector = $payments
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->groupBy(fn (StudentPayment $p) => $p->received_by ?? 0)
            ->map(fn ($group) => [
                'collector_id' => $group->first()->received_by,
                'collector_name' => $group->first()->receivedBy?->name ?? 'غير محدد',
                'count' => $group->count(),
                'total' => round((float) $group->sum('amount'), 2),
            ])
            ->values()
            ->all();

        return [
            'payments' => $payments,
            'total_receipts' => $totalReceipts,
            'total_refunds' => $totalRefunds,
            'total_credit_notes' => $totalCreditNotes,
            'net_collected' => round($totalReceipts - $totalRefunds, 2),
            'by_method' => $byMethod,
            'by_collector' => $byCollector,
        ];
    }

    public function getAgingReport(int $branchId, ?int $academicYearId = null, ?int $gradeId = null): array
    {
        $today = Carbon::today();

        $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->with(['student.user', 'student.currentEnrollment.division.grade', 'invoice'])
            ->where('branch_id', $branchId)
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<', $today->toDateString())
            ->whereHas('invoice', function ($q) use ($academicYearId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                if ($academicYearId !== null) {
                    $q->where('academic_year_id', $academicYearId);
                }
            })
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->get();

        $students = [];
        $totals = [
            'bucket_0_30' => 0.0,
            'bucket_31_60' => 0.0,
            'bucket_61_90' => 0.0,
            'bucket_over_90' => 0.0,
            'total_overdue' => 0.0,
        ];

        foreach ($installments as $inst) {
            $daysOverdue = max(1, (int) $inst->due_date->diffInDays($today));
            $amount = round((float) $inst->remaining_amount, 2);

            $bucket = match (true) {
                $daysOverdue <= 30 => 'bucket_0_30',
                $daysOverdue <= 60 => 'bucket_31_60',
                $daysOverdue <= 90 => 'bucket_61_90',
                default => 'bucket_over_90',
            };

            $sid = $inst->student_id;
            if (!isset($students[$sid])) {
                $students[$sid] = [
                    'student_id' => $sid,
                    'student_name' => $inst->student?->user?->name ?? '—',
                    'grade_name' => $inst->student?->currentEnrollment?->division?->grade?->name ?? '—',
                    'bucket_0_30' => 0.0,
                    'bucket_31_60' => 0.0,
                    'bucket_61_90' => 0.0,
                    'bucket_over_90' => 0.0,
                    'total_overdue' => 0.0,
                    'max_days_overdue' => 0,
                ];
            }

            $students[$sid][$bucket] = round($students[$sid][$bucket] + $amount, 2);
            $students[$sid]['total_overdue'] = round($students[$sid]['total_overdue'] + $amount, 2);
            $students[$sid]['max_days_overdue'] = max($students[$sid]['max_days_overdue'], $daysOverdue);

            $totals[$bucket] = round($totals[$bucket] + $amount, 2);
            $totals['total_overdue'] = round($totals['total_overdue'] + $amount, 2);
        }

        usort($students, fn ($a, $b) => $b['total_overdue'] <=> $a['total_overdue']);

        return [
            'students' => array_values($students),
            'totals' => $totals,
        ];
    }

    public function getExecutiveBranchesComparison(?int $academicYearId = null): array
    {
        $branches = Branch::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $rows = [];
        $grandTotals = [
            'total_billed' => 0.0,
            'total_collected' => 0.0,
            'total_remaining' => 0.0,
            'total_overdue' => 0.0,
            'blocked_students_count' => 0,
            'collection_rate' => 0.0,
        ];

        foreach ($branches as $branch) {
            $stats = $this->getBranchDashboardStats($branch->id, $academicYearId);
            $rows[] = [
                'branch_id' => $branch->id,
                'branch_name' => $branch->name,
                'total_billed' => $stats['total_billed'],
                'total_collected' => $stats['total_collected'],
                'total_remaining' => $stats['total_remaining'],
                'total_overdue' => $stats['total_overdue'],
                'collection_rate' => $stats['collection_rate'],
                'blocked_students_count' => $stats['blocked_students_count'],
                'pending_transfers_count' => $stats['pending_transfers_count'],
                'pending_discounts_count' => $stats['pending_discounts_count'],
            ];

            $grandTotals['total_billed'] = round($grandTotals['total_billed'] + $stats['total_billed'], 2);
            $grandTotals['total_collected'] = round($grandTotals['total_collected'] + $stats['total_collected'], 2);
            $grandTotals['total_remaining'] = round($grandTotals['total_remaining'] + $stats['total_remaining'], 2);
            $grandTotals['total_overdue'] = round($grandTotals['total_overdue'] + $stats['total_overdue'], 2);
            $grandTotals['blocked_students_count'] += $stats['blocked_students_count'];
        }

        $grandTotals['collection_rate'] = $grandTotals['total_billed'] > 0
            ? round(($grandTotals['total_collected'] / $grandTotals['total_billed']) * 100, 2)
            : 0.0;

        return [
            'branches' => $rows,
            'grand_totals' => $grandTotals,
        ];
    }
}
