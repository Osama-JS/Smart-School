<?php

namespace App\Services\Finance;

use App\Models\BankTransferSubmission;
use App\Models\Branch;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\FinancePostingBatch;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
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

    public function getNonPayersReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        bool $overdueOnly = false
    ): array {
        $today = Carbon::today();

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username,phone',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->where('remaining_amount', '>', 0)
                    ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
                    ->orderBy('due_date'),
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->where('net_total', '>', 0)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->get();

        $grouped = $invoices->groupBy('student_id');
        $students = [];
        $totals = [
            'students_count' => 0,
            'total_billed' => 0.0,
            'total_overdue' => 0.0,
            'blocked_count' => 0,
        ];

        foreach ($grouped as $studentId => $studentInvoices) {
            $paidTotal = round((float) $studentInvoices->sum('paid_total'), 2);
            $remainingTotal = round((float) $studentInvoices->sum('remaining_balance'), 2);

            // Exclude students who paid any amount or have no remaining balance (e.g. 100% scholarship)
            if ($paidTotal > 0 || $remainingTotal <= 0) {
                continue;
            }

            $firstInvoice = $studentInvoices->first();
            $student = $firstInvoice?->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;

            $totalBilled = round((float) $studentInvoices->sum('net_total'), 2);
            $totalOverdue = 0.0;
            $maxDaysOverdue = 0;
            $nextDueDate = null;

            foreach ($studentInvoices as $inv) {
                foreach ($inv->installments as $inst) {
                    if (!$inst->due_date) {
                        continue;
                    }
                    $dueStr = $inst->due_date->toDateString();
                    if ($nextDueDate === null || $dueStr < $nextDueDate) {
                        $nextDueDate = $dueStr;
                    }
                    if ($inst->due_date->lt($today)) {
                        $totalOverdue = round($totalOverdue + (float) $inst->remaining_amount, 2);
                        $days = max(1, (int) $inst->due_date->diffInDays($today));
                        $maxDaysOverdue = max($maxDaysOverdue, $days);
                    }
                }
            }

            if ($overdueOnly && $totalOverdue <= 0) {
                continue;
            }

            $isBlocked = (bool) ($enrollment?->is_result_blocked ?? false);

            $students[] = [
                'student_id' => (int) $studentId,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'phone' => $student?->user?->phone ?? '',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'invoices_count' => $studentInvoices->count(),
                'total_billed' => $totalBilled,
                'total_remaining' => $remainingTotal,
                'total_overdue' => $totalOverdue,
                'next_due_date' => $nextDueDate,
                'max_days_overdue' => $maxDaysOverdue,
                'is_result_blocked' => $isBlocked,
            ];

            $totals['students_count']++;
            $totals['total_billed'] = round($totals['total_billed'] + $totalBilled, 2);
            $totals['total_overdue'] = round($totals['total_overdue'] + $totalOverdue, 2);
            if ($isBlocked) {
                $totals['blocked_count']++;
            }
        }

        usort($students, function ($a, $b) {
            if ($b['total_overdue'] !== $a['total_overdue']) {
                return $b['total_overdue'] <=> $a['total_overdue'];
            }
            return $b['total_billed'] <=> $a['total_billed'];
        });

        return [
            'students' => array_values($students),
            'totals' => $totals,
        ];
    }

    public function getStudentMovementsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        bool $nonZeroOnly = false
    ): array {
        $entries = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.currentEnrollment.division.grade:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('entry_date', '<=', $toDate))
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $grouped = $entries->groupBy('student_id');
        $students = [];
        $totals = [
            'students_count' => 0,
            'opening_balance' => 0.0,
            'total_debit' => 0.0,
            'total_credit' => 0.0,
            'invoices_total' => 0.0,
            'payments_total' => 0.0,
            'discounts_total' => 0.0,
            'refunds_total' => 0.0,
            'closing_balance' => 0.0,
            'entries_count' => 0,
        ];

        $hasFrom = $fromDate !== null && $fromDate !== '';

        foreach ($grouped as $studentId => $studentEntries) {
            $opening = 0.0;
            $periodDebit = 0.0;
            $periodCredit = 0.0;
            $invoicesTotal = 0.0;
            $paymentsTotal = 0.0;
            $discountsTotal = 0.0;
            $refundsTotal = 0.0;
            $entriesCount = 0;

            foreach ($studentEntries as $entry) {
                $entryDate = $entry->entry_date?->toDateString();
                $debit = round((float) $entry->debit, 2);
                $credit = round((float) $entry->credit, 2);

                if ($hasFrom && $entryDate !== null && $entryDate < $fromDate) {
                    $opening = round($opening + $debit - $credit, 2);
                    continue;
                }

                $entriesCount++;
                $periodDebit = round($periodDebit + $debit, 2);
                $periodCredit = round($periodCredit + $credit, 2);

                if (in_array($entry->entry_type, [StudentLedgerEntry::TYPE_INVOICE, StudentLedgerEntry::TYPE_CARRY_FORWARD], true)) {
                    $invoicesTotal = round($invoicesTotal + $debit, 2);
                } elseif ($entry->entry_type === StudentLedgerEntry::TYPE_PAYMENT) {
                    $paymentsTotal = round($paymentsTotal + $credit, 2);
                } elseif ($entry->entry_type === StudentLedgerEntry::TYPE_DISCOUNT) {
                    $discountsTotal = round($discountsTotal + $credit, 2);
                } elseif ($entry->entry_type === StudentLedgerEntry::TYPE_REFUND) {
                    $refundsTotal = round($refundsTotal + $debit, 2);
                }
            }

            $closing = round($opening + $periodDebit - $periodCredit, 2);

            if ($nonZeroOnly && abs($closing) < 0.01) {
                continue;
            }

            $student = $studentEntries->first()?->student;
            $enrollment = $student?->currentEnrollment;

            $students[] = [
                'student_id' => (int) $studentId,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'opening_balance' => $opening,
                'invoices_total' => $invoicesTotal,
                'payments_total' => $paymentsTotal,
                'discounts_total' => $discountsTotal,
                'refunds_total' => $refundsTotal,
                'period_debit' => $periodDebit,
                'period_credit' => $periodCredit,
                'closing_balance' => $closing,
                'entries_count' => $entriesCount,
            ];

            $totals['students_count']++;
            $totals['opening_balance'] = round($totals['opening_balance'] + $opening, 2);
            $totals['total_debit'] = round($totals['total_debit'] + $periodDebit, 2);
            $totals['total_credit'] = round($totals['total_credit'] + $periodCredit, 2);
            $totals['invoices_total'] = round($totals['invoices_total'] + $invoicesTotal, 2);
            $totals['payments_total'] = round($totals['payments_total'] + $paymentsTotal, 2);
            $totals['discounts_total'] = round($totals['discounts_total'] + $discountsTotal, 2);
            $totals['refunds_total'] = round($totals['refunds_total'] + $refundsTotal, 2);
            $totals['closing_balance'] = round($totals['closing_balance'] + $closing, 2);
            $totals['entries_count'] += $entriesCount;
        }

        usort($students, fn ($a, $b) => $b['closing_balance'] <=> $a['closing_balance']);

        return [
            'students' => array_values($students),
            'totals' => $totals,
        ];
    }

    public function getCashboxMovementReport(
        int $branchId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $paymentMethod = null,
        ?int $receivedBy = null,
        bool $includeDrafts = true
    ): array {
        $hasFrom = $fromDate !== null && $fromDate !== '';
        $hasTo = $toDate !== null && $toDate !== '';

        // 1. Opening balance from posted vouchers before $fromDate
        $openingBalance = 0.0;
        if ($hasFrom) {
            $openingQuery = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('status', StudentPayment::STATUS_POSTED)
                ->whereDate('payment_date', '<', $fromDate)
                ->when($paymentMethod !== null && $paymentMethod !== '', fn ($q) => $q->where('payment_method', $paymentMethod))
                ->when($receivedBy !== null, fn ($q) => $q->where('received_by', $receivedBy));

            $openIn = (float) (clone $openingQuery)
                ->where('direction', StudentPayment::DIRECTION_PAYMENT)
                ->sum('amount');
            $openOut = (float) (clone $openingQuery)
                ->where('direction', StudentPayment::DIRECTION_REFUND)
                ->sum('amount');

            $openingBalance = round($openIn - $openOut, 2);
        }

        // 2. Period movements (chronological for accurate running balance)
        $statuses = $includeDrafts
            ? [StudentPayment::STATUS_POSTED, StudentPayment::STATUS_DRAFT]
            : [StudentPayment::STATUS_POSTED];

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'receivedBy:id,name',
                'postingBatch:id,batch_number,batch_date',
            ])
            ->where('branch_id', $branchId)
            ->whereIn('status', $statuses)
            ->whereIn('direction', [StudentPayment::DIRECTION_PAYMENT, StudentPayment::DIRECTION_REFUND])
            ->when($hasFrom, fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($hasTo, fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($paymentMethod !== null && $paymentMethod !== '', fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($receivedBy !== null, fn ($q) => $q->where('received_by', $receivedBy))
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $running = $openingBalance;
        $rows = [];
        $totals = [
            'opening_balance' => $openingBalance,
            'total_inflow' => 0.0,
            'total_outflow' => 0.0,
            'net_movement' => 0.0,
            'closing_balance' => $openingBalance,
            'posted_count' => 0,
            'draft_count' => 0,
            'draft_net_total' => 0.0,
            'closed_batches_count' => 0,
        ];

        $byMethod = [];
        $byCollector = [];

        foreach ($payments as $p) {
            $isRefund = $p->direction === StudentPayment::DIRECTION_REFUND;
            $isPosted = $p->status === StudentPayment::STATUS_POSTED;
            $amount = round((float) $p->amount, 2);
            $inflow = $isRefund ? 0.0 : $amount;
            $outflow = $isRefund ? $amount : 0.0;

            if ($isPosted) {
                $running = round($running + $inflow - $outflow, 2);
                $totals['total_inflow'] = round($totals['total_inflow'] + $inflow, 2);
                $totals['total_outflow'] = round($totals['total_outflow'] + $outflow, 2);
                $totals['posted_count']++;

                $m = $p->payment_method ?: 'other';
                if (!isset($byMethod[$m])) {
                    $byMethod[$m] = ['method' => $m, 'count' => 0, 'inflow' => 0.0, 'outflow' => 0.0, 'net' => 0.0];
                }
                $byMethod[$m]['count']++;
                $byMethod[$m]['inflow'] = round($byMethod[$m]['inflow'] + $inflow, 2);
                $byMethod[$m]['outflow'] = round($byMethod[$m]['outflow'] + $outflow, 2);
                $byMethod[$m]['net'] = round($byMethod[$m]['inflow'] - $byMethod[$m]['outflow'], 2);

                $cid = (int) ($p->received_by ?? 0);
                if (!isset($byCollector[$cid])) {
                    $byCollector[$cid] = [
                        'collector_id' => $p->received_by,
                        'collector_name' => $p->receivedBy?->name ?? 'غير محدد',
                        'count' => 0,
                        'inflow' => 0.0,
                        'outflow' => 0.0,
                        'net' => 0.0,
                    ];
                }
                $byCollector[$cid]['count']++;
                $byCollector[$cid]['inflow'] = round($byCollector[$cid]['inflow'] + $inflow, 2);
                $byCollector[$cid]['outflow'] = round($byCollector[$cid]['outflow'] + $outflow, 2);
                $byCollector[$cid]['net'] = round($byCollector[$cid]['inflow'] - $byCollector[$cid]['outflow'], 2);
            } else {
                $totals['draft_count']++;
                $totals['draft_net_total'] = round($totals['draft_net_total'] + $inflow - $outflow, 2);
            }

            $rows[] = [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'payment_date' => $p->payment_date?->toDateString(),
                'student_id' => $p->student_id,
                'student_name' => $p->student?->user?->name ?? '—',
                'direction' => $p->direction,
                'status' => $p->status,
                'payment_method' => $p->payment_method,
                'reference_no' => $p->reference_no,
                'posting_batch_number' => $p->postingBatch?->batch_number,
                'collector_name' => $p->receivedBy?->name ?? 'غير محدد',
                'inflow' => $inflow,
                'outflow' => $outflow,
                'running_balance' => $isPosted ? $running : null,
                'notes' => $p->notes,
            ];
        }

        $totals['net_movement'] = round($totals['total_inflow'] - $totals['total_outflow'], 2);
        $totals['closing_balance'] = $running;

        // 3. Closed posting batches in the period
        $batches = FinancePostingBatch::withoutGlobalScope('branch_isolation')
            ->with(['cashier:id,name', 'postedBy:id,name'])
            ->where('branch_id', $branchId)
            ->when($hasFrom, fn ($q) => $q->whereDate('batch_date', '>=', $fromDate))
            ->when($hasTo, fn ($q) => $q->whereDate('batch_date', '<=', $toDate))
            ->when($receivedBy !== null, fn ($q) => $q->where('cashier_id', $receivedBy))
            ->orderByDesc('batch_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (FinancePostingBatch $b) => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'batch_date' => $b->batch_date?->toDateString(),
                'status' => $b->status,
                'cashier_name' => $b->cashier?->name ?? 'الجميع',
                'posted_by_name' => $b->postedBy?->name ?? '—',
                'payments_count' => (int) $b->payments_count,
                'total_cash' => round((float) $b->total_cash, 2),
                'total_bank_transfer' => round((float) $b->total_bank_transfer, 2),
                'total_pos_card' => round((float) $b->total_pos_card, 2),
                'total_refunds' => round((float) $b->total_refunds, 2),
                'net_total' => round((float) $b->net_total, 2),
            ])
            ->values()
            ->all();

        $totals['closed_batches_count'] = count($batches);

        usort($byCollector, fn ($a, $b) => $b['net'] <=> $a['net']);

        return [
            'rows' => $rows,
            'totals' => $totals,
            'by_method' => array_values($byMethod),
            'by_collector' => array_values($byCollector),
            'batches' => $batches,
        ];
    }

    public function getByPaidReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $paidStatus = null,
        ?float $minPaid = null,
        ?float $maxPaid = null,
        string $sortDir = 'desc'
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->get();

        $studentIds = $invoices->pluck('student_id')->unique()->values()->all();

        $paymentMeta = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->whereIn('student_id', $studentIds)
            ->when($academicYearId !== null, function ($q) use ($academicYearId) {
                $q->where(function ($sub) use ($academicYearId) {
                    $sub->where('academic_year_id', $academicYearId)
                        ->orWhereNull('academic_year_id');
                });
            })
            ->selectRaw('student_id, COUNT(*) as payments_count, MAX(payment_date) as last_payment_date')
            ->groupBy('student_id')
            ->get()
            ->keyBy('student_id');

        $grouped = $invoices->groupBy('student_id');
        $students = [];
        $totals = [
            'students_count' => 0,
            'full_count' => 0,
            'partial_count' => 0,
            'none_count' => 0,
            'total_billed' => 0.0,
            'total_paid' => 0.0,
            'total_remaining' => 0.0,
            'collection_rate' => 0.0,
        ];

        foreach ($grouped as $studentId => $studentInvoices) {
            $billed = round((float) $studentInvoices->sum('net_total'), 2);
            $paid = round((float) $studentInvoices->sum('paid_total'), 2);
            $remaining = round((float) $studentInvoices->sum('remaining_balance'), 2);

            $status = match (true) {
                $billed > 0 && $remaining <= 0.009 => 'full',
                $paid > 0 && $remaining > 0.009 => 'partial',
                default => 'none',
            };

            if ($paidStatus !== null && $paidStatus !== '' && $paidStatus !== 'all' && $status !== $paidStatus) {
                continue;
            }
            if ($minPaid !== null && $paid < $minPaid) {
                continue;
            }
            if ($maxPaid !== null && $paid > $maxPaid) {
                continue;
            }

            $student = $studentInvoices->first()?->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;
            $meta = $paymentMeta->get($studentId);
            $paidPercent = $billed > 0 ? round(($paid / $billed) * 100, 1) : 0.0;

            $students[] = [
                'student_id' => (int) $studentId,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'invoices_count' => $studentInvoices->count(),
                'total_billed' => $billed,
                'total_paid' => $paid,
                'total_remaining' => $remaining,
                'paid_percent' => $paidPercent,
                'payment_status' => $status,
                'payments_count' => (int) ($meta?->payments_count ?? 0),
                'last_payment_date' => $meta?->last_payment_date ? substr((string) $meta->last_payment_date, 0, 10) : null,
            ];

            $totals['students_count']++;
            $totals["{$status}_count"]++;
            $totals['total_billed'] = round($totals['total_billed'] + $billed, 2);
            $totals['total_paid'] = round($totals['total_paid'] + $paid, 2);
            $totals['total_remaining'] = round($totals['total_remaining'] + $remaining, 2);
        }

        $totals['collection_rate'] = $totals['total_billed'] > 0
            ? round(($totals['total_paid'] / $totals['total_billed']) * 100, 1)
            : 0.0;

        $isAsc = strtolower($sortDir) === 'asc';
        usort($students, function ($a, $b) use ($isAsc) {
            if ($a['total_paid'] !== $b['total_paid']) {
                return $isAsc
                    ? ($a['total_paid'] <=> $b['total_paid'])
                    : ($b['total_paid'] <=> $a['total_paid']);
            }
            return $b['total_billed'] <=> $a['total_billed'];
        });

        return [
            'students' => array_values($students),
            'totals' => $totals,
        ];
    }

    public function getByFeeItemReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $feeTypeId = null,
        ?int $gradeId = null,
        ?int $divisionId = null
    ): array {
        $items = StudentInvoiceItem::with([
            'feeType:id,name,code',
            'invoice' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                ->with([
                    'student.user:id,name,username',
                    'student.currentEnrollment.division.grade:id,name',
                ]),
        ])
            ->whereHas('invoice', function ($q) use ($branchId, $academicYearId, $gradeId, $divisionId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                    ->when($academicYearId !== null, fn ($yq) => $yq->where('academic_year_id', $academicYearId))
                    ->when($gradeId !== null, function ($gq) use ($gradeId) {
                        $gq->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
                    })
                    ->when($divisionId !== null, function ($dq) use ($divisionId) {
                        $dq->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
                    });
            })
            ->when($feeTypeId !== null, fn ($q) => $q->where('fee_type_id', $feeTypeId))
            ->orderByDesc('id')
            ->get();

        $summaryMap = [];
        $details = [];
        $uniqueStudents = [];

        $totals = [
            'fee_types_count' => 0,
            'items_count' => 0,
            'students_count' => 0,
            'gross_total' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'net_total' => 0.0,
        ];

        foreach ($items as $item) {
            $invoice = $item->invoice;
            if (!$invoice) {
                continue;
            }
            $student = $invoice->student;
            $enrollment = $student?->currentEnrollment;

            $gross = round((float) $item->quantity * (float) $item->unit_amount, 2);
            $discount = round((float) $item->discount_amount, 2);
            $tax = round((float) $item->tax_amount, 2);
            $net = round((float) $item->line_total, 2);

            $key = $item->fee_type_id ? ('ft_' . $item->fee_type_id) : ('desc_' . md5((string) $item->description));
            $feeTypeName = $item->feeType?->name ?: ($item->description ?: 'بند مخصص');
            $feeTypeCode = $item->feeType?->code ?: 'CUSTOM';

            if (!isset($summaryMap[$key])) {
                $summaryMap[$key] = [
                    'fee_type_id' => $item->fee_type_id,
                    'fee_type_name' => $feeTypeName,
                    'fee_type_code' => $feeTypeCode,
                    'items_count' => 0,
                    'student_ids' => [],
                    'gross_total' => 0.0,
                    'discount_total' => 0.0,
                    'tax_total' => 0.0,
                    'net_total' => 0.0,
                ];
            }

            $summaryMap[$key]['items_count']++;
            $summaryMap[$key]['student_ids'][$invoice->student_id] = true;
            $summaryMap[$key]['gross_total'] = round($summaryMap[$key]['gross_total'] + $gross, 2);
            $summaryMap[$key]['discount_total'] = round($summaryMap[$key]['discount_total'] + $discount, 2);
            $summaryMap[$key]['tax_total'] = round($summaryMap[$key]['tax_total'] + $tax, 2);
            $summaryMap[$key]['net_total'] = round($summaryMap[$key]['net_total'] + $net, 2);

            $uniqueStudents[$invoice->student_id] = true;
            $totals['items_count']++;
            $totals['gross_total'] = round($totals['gross_total'] + $gross, 2);
            $totals['discount_total'] = round($totals['discount_total'] + $discount, 2);
            $totals['tax_total'] = round($totals['tax_total'] + $tax, 2);
            $totals['net_total'] = round($totals['net_total'] + $net, 2);

            $details[] = [
                'id' => $item->id,
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'issue_date' => $invoice->issue_date?->toDateString(),
                'invoice_status' => $invoice->status,
                'student_id' => $invoice->student_id,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'fee_type_id' => $item->fee_type_id,
                'fee_type_name' => $feeTypeName,
                'description' => $item->description,
                'quantity' => round((float) $item->quantity, 2),
                'unit_amount' => round((float) $item->unit_amount, 2),
                'gross_amount' => $gross,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'line_total' => $net,
            ];
        }

        $summary = [];
        foreach ($summaryMap as $row) {
            $row['students_count'] = count($row['student_ids']);
            unset($row['student_ids']);
            $row['share_percent'] = $totals['net_total'] > 0
                ? round(($row['net_total'] / $totals['net_total']) * 100, 1)
                : 0.0;
            $summary[] = $row;
        }

        usort($summary, fn ($a, $b) => $b['net_total'] <=> $a['net_total']);

        $totals['fee_types_count'] = count($summary);
        $totals['students_count'] = count($uniqueStudents);

        return [
            'summary' => $summary,
            'details' => $details,
            'totals' => $totals,
        ];
    }

    public function getDetailedTuitionReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $invoiceStatus = null
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
                'installmentPlan:id,name',
                'items.feeType:id,name,code,sort_order',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->orderBy('installment_number'),
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($invoiceStatus !== null && $invoiceStatus !== '' && $invoiceStatus !== 'all', fn ($q) => $q->where('status', $invoiceStatus))
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->orderBy('id')
            ->get();

        // Discover dynamic fee-type columns used across matching invoices
        $feeColumnsMap = [];
        foreach ($invoices as $inv) {
            foreach ($inv->items as $item) {
                $colKey = $item->fee_type_id ? ('ft_' . $item->fee_type_id) : 'ft_custom';
                if (!isset($feeColumnsMap[$colKey])) {
                    $feeColumnsMap[$colKey] = [
                        'key' => $colKey,
                        'name' => $item->feeType?->name ?: 'رسوم أخرى',
                        'code' => $item->feeType?->code ?: 'OTHER',
                        'sort_order' => (int) ($item->feeType?->sort_order ?? 999),
                    ];
                }
            }
        }

        $feeColumns = array_values($feeColumnsMap);
        usort($feeColumns, function ($a, $b) {
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }
            return strcmp($a['name'], $b['name']);
        });

        $feeTotals = [];
        foreach ($feeColumns as $col) {
            $feeTotals[$col['key']] = 0.0;
        }

        $rows = [];
        $totals = [
            'invoices_count' => 0,
            'students_count' => 0,
            'subtotal' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'carry_forward_amount' => 0.0,
            'net_total' => 0.0,
            'paid_total' => 0.0,
            'remaining_balance' => 0.0,
            'fee_totals' => $feeTotals,
        ];

        $uniqueStudents = [];

        foreach ($invoices as $inv) {
            $student = $inv->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;

            $breakdown = [];
            foreach ($feeColumns as $col) {
                $breakdown[$col['key']] = 0.0;
            }

            foreach ($inv->items as $item) {
                $colKey = $item->fee_type_id ? ('ft_' . $item->fee_type_id) : 'ft_custom';
                $gross = round((float) $item->quantity * (float) $item->unit_amount, 2);
                $breakdown[$colKey] = round(($breakdown[$colKey] ?? 0.0) + $gross, 2);
                $totals['fee_totals'][$colKey] = round(($totals['fee_totals'][$colKey] ?? 0.0) + $gross, 2);
            }

            $subtotal = round((float) $inv->subtotal, 2);
            $discount = round((float) $inv->discount_total, 2);
            $tax = round((float) $inv->tax_total, 2);
            $carry = round((float) $inv->carry_forward_amount, 2);
            $net = round((float) $inv->net_total, 2);
            $paid = round((float) $inv->paid_total, 2);
            $remaining = round((float) $inv->remaining_balance, 2);

            $rows[] = [
                'invoice_id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'issue_date' => $inv->issue_date?->toDateString(),
                'status' => $inv->status,
                'student_id' => $inv->student_id,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'installment_plan_name' => $inv->installmentPlan?->name ?? 'دفعة واحدة',
                'installments_count' => $inv->installments->count(),
                'fee_breakdown' => $breakdown,
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'tax_total' => $tax,
                'carry_forward_amount' => $carry,
                'net_total' => $net,
                'paid_total' => $paid,
                'remaining_balance' => $remaining,
            ];

            $uniqueStudents[$inv->student_id] = true;
            $totals['invoices_count']++;
            $totals['subtotal'] = round($totals['subtotal'] + $subtotal, 2);
            $totals['discount_total'] = round($totals['discount_total'] + $discount, 2);
            $totals['tax_total'] = round($totals['tax_total'] + $tax, 2);
            $totals['carry_forward_amount'] = round($totals['carry_forward_amount'] + $carry, 2);
            $totals['net_total'] = round($totals['net_total'] + $net, 2);
            $totals['paid_total'] = round($totals['paid_total'] + $paid, 2);
            $totals['remaining_balance'] = round($totals['remaining_balance'] + $remaining, 2);
        }

        $totals['students_count'] = count($uniqueStudents);

        return [
            'fee_columns' => $feeColumns,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    public function getRemainingFeesReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?float $minRemaining = null,
        bool $overdueOnly = false,
        string $sortDir = 'desc'
    ): array {
        $today = Carbon::today();

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->where('remaining_amount', '>', 0)
                    ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
                    ->orderBy('due_date'),
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->where('remaining_balance', '>', 0)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->get();

        $grouped = $invoices->groupBy('student_id');
        $students = [];
        $totals = [
            'students_count' => 0,
            'total_billed' => 0.0,
            'total_paid' => 0.0,
            'total_remaining' => 0.0,
            'total_overdue' => 0.0,
            'upcoming_amount' => 0.0,
            'blocked_count' => 0,
        ];

        foreach ($grouped as $studentId => $studentInvoices) {
            $billed = round((float) $studentInvoices->sum('net_total'), 2);
            $paid = round((float) $studentInvoices->sum('paid_total'), 2);
            $remaining = round((float) $studentInvoices->sum('remaining_balance'), 2);

            if ($remaining <= 0.009) {
                continue;
            }
            if ($minRemaining !== null && $remaining < $minRemaining) {
                continue;
            }

            $overdue = 0.0;
            $unpaidInstallments = 0;
            $maxDaysOverdue = 0;
            $nextDueDate = null;

            foreach ($studentInvoices as $inv) {
                foreach ($inv->installments as $inst) {
                    $unpaidInstallments++;
                    if (!$inst->due_date) {
                        continue;
                    }
                    $dueStr = $inst->due_date->toDateString();
                    if ($nextDueDate === null || $dueStr < $nextDueDate) {
                        $nextDueDate = $dueStr;
                    }
                    if ($inst->due_date->lt($today)) {
                        $overdue = round($overdue + (float) $inst->remaining_amount, 2);
                        $days = max(1, (int) $inst->due_date->diffInDays($today));
                        $maxDaysOverdue = max($maxDaysOverdue, $days);
                    }
                }
            }

            if ($overdueOnly && $overdue <= 0) {
                continue;
            }

            $student = $studentInvoices->first()?->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;
            $isBlocked = (bool) ($enrollment?->is_result_blocked ?? false);
            $upcoming = max(0.0, round($remaining - $overdue, 2));
            $remainingPercent = $billed > 0 ? round(($remaining / $billed) * 100, 1) : 0.0;

            $students[] = [
                'student_id' => (int) $studentId,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'invoices_count' => $studentInvoices->count(),
                'total_billed' => $billed,
                'total_paid' => $paid,
                'total_remaining' => $remaining,
                'remaining_percent' => $remainingPercent,
                'overdue_amount' => $overdue,
                'upcoming_amount' => $upcoming,
                'unpaid_installments_count' => $unpaidInstallments,
                'next_due_date' => $nextDueDate,
                'max_days_overdue' => $maxDaysOverdue,
                'is_result_blocked' => $isBlocked,
            ];

            $totals['students_count']++;
            $totals['total_billed'] = round($totals['total_billed'] + $billed, 2);
            $totals['total_paid'] = round($totals['total_paid'] + $paid, 2);
            $totals['total_remaining'] = round($totals['total_remaining'] + $remaining, 2);
            $totals['total_overdue'] = round($totals['total_overdue'] + $overdue, 2);
            $totals['upcoming_amount'] = round($totals['upcoming_amount'] + $upcoming, 2);
            if ($isBlocked) {
                $totals['blocked_count']++;
            }
        }

        $isAsc = strtolower($sortDir) === 'asc';
        usort($students, function ($a, $b) use ($isAsc) {
            if ($a['total_remaining'] !== $b['total_remaining']) {
                return $isAsc
                    ? ($a['total_remaining'] <=> $b['total_remaining'])
                    : ($b['total_remaining'] <=> $a['total_remaining']);
            }
            return $b['overdue_amount'] <=> $a['overdue_amount'];
        });

        return [
            'students' => array_values($students),
            'totals' => $totals,
        ];
    }

    public function getRemainingInstallmentsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?int $installmentNumber = null,
        ?string $dueFrom = null,
        ?string $dueTo = null,
        bool $overdueOnly = false
    ): array {
        $today = Carbon::today();

        $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->with([
                'invoice' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->select('id', 'invoice_number', 'academic_year_id', 'status'),
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
            ])
            ->where('branch_id', $branchId)
            ->where('remaining_amount', '>', 0)
            ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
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
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->when($installmentNumber !== null, fn ($q) => $q->where('installment_number', $installmentNumber))
            ->when($dueFrom !== null && $dueFrom !== '', fn ($q) => $q->whereDate('due_date', '>=', $dueFrom))
            ->when($dueTo !== null && $dueTo !== '', fn ($q) => $q->whereDate('due_date', '<=', $dueTo))
            ->when($overdueOnly, fn ($q) => $q->whereDate('due_date', '<', $today->toDateString()))
            ->orderBy('due_date')
            ->orderBy('student_id')
            ->orderBy('installment_number')
            ->get();

        $availableNumbers = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('remaining_amount', '>', 0)
            ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
            ->whereHas('invoice', function ($q) use ($academicYearId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                if ($academicYearId !== null) {
                    $q->where('academic_year_id', $academicYearId);
                }
            })
            ->distinct()
            ->orderBy('installment_number')
            ->pluck('installment_number')
            ->map(fn ($n) => (int) $n)
            ->values()
            ->all();

        $rows = [];
        $uniqueStudents = [];
        $totals = [
            'installments_count' => 0,
            'students_count' => 0,
            'total_amount' => 0.0,
            'total_paid' => 0.0,
            'total_remaining' => 0.0,
            'total_overdue' => 0.0,
            'overdue_count' => 0,
        ];

        foreach ($installments as $inst) {
            $student = $inst->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;
            $amount = round((float) $inst->amount, 2);
            $paid = round((float) $inst->paid_amount, 2);
            $remaining = round((float) $inst->remaining_amount, 2);
            $isOverdue = $inst->due_date !== null && $inst->due_date->lt($today);
            $daysOverdue = $isOverdue ? max(1, (int) $inst->due_date->diffInDays($today)) : 0;

            $rows[] = [
                'id' => $inst->id,
                'invoice_id' => $inst->invoice_id,
                'invoice_number' => $inst->invoice?->invoice_number ?? '—',
                'student_id' => $inst->student_id,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'installment_number' => (int) $inst->installment_number,
                'title' => $inst->title ?: ('القسط #' . $inst->installment_number),
                'due_date' => $inst->due_date?->toDateString(),
                'amount' => $amount,
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $inst->status,
                'is_overdue' => $isOverdue,
                'days_overdue' => $daysOverdue,
                'is_result_blocked' => (bool) ($enrollment?->is_result_blocked ?? false),
            ];

            $uniqueStudents[$inst->student_id] = true;
            $totals['installments_count']++;
            $totals['total_amount'] = round($totals['total_amount'] + $amount, 2);
            $totals['total_paid'] = round($totals['total_paid'] + $paid, 2);
            $totals['total_remaining'] = round($totals['total_remaining'] + $remaining, 2);
            if ($isOverdue) {
                $totals['total_overdue'] = round($totals['total_overdue'] + $remaining, 2);
                $totals['overdue_count']++;
            }
        }

        $totals['students_count'] = count($uniqueStudents);

        return [
            'rows' => $rows,
            'installment_numbers' => $availableNumbers,
            'totals' => $totals,
        ];
    }

    public function getRemainingByParentReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?float $minRemaining = null,
        bool $overdueOnly = false,
        string $sortDir = 'desc'
    ): array {
        $today = Carbon::today();

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->where('remaining_amount', '>', 0)
                    ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
                    ->orderBy('due_date'),
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->where('remaining_balance', '>', 0)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->get();

        $groups = [];

        foreach ($invoices->groupBy('student_id') as $studentId => $studentInvoices) {
            $billed = round((float) $studentInvoices->sum('net_total'), 2);
            $paid = round((float) $studentInvoices->sum('paid_total'), 2);
            $remaining = round((float) $studentInvoices->sum('remaining_balance'), 2);
            if ($remaining <= 0.009) {
                continue;
            }

            $student = $studentInvoices->first()?->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;
            $isBlocked = (bool) ($enrollment?->is_result_blocked ?? false);

            $overdue = 0.0;
            $unpaidInstallments = 0;
            $maxDaysOverdue = 0;
            $nextDueDate = null;

            foreach ($studentInvoices as $inv) {
                foreach ($inv->installments as $inst) {
                    $unpaidInstallments++;
                    if (!$inst->due_date) {
                        continue;
                    }
                    $dueStr = $inst->due_date->toDateString();
                    if ($nextDueDate === null || $dueStr < $nextDueDate) {
                        $nextDueDate = $dueStr;
                    }
                    if ($inst->due_date->lt($today)) {
                        $overdue = round($overdue + (float) $inst->remaining_amount, 2);
                        $days = max(1, (int) $inst->due_date->diffInDays($today));
                        $maxDaysOverdue = max($maxDaysOverdue, $days);
                    }
                }
            }

            $groupKey = $parent ? ('p_' . $parent->id) : ('u_' . $studentId);
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'group_key' => $groupKey,
                    'parent_id' => $parent?->id,
                    'parent_name' => $parent?->name ?? 'بدون ولي أمر مرتبط',
                    'parent_phone' => $parent?->phone ?? '',
                    'is_unlinked' => $parent === null,
                    'children' => [],
                    'invoices_count' => 0,
                    'total_billed' => 0.0,
                    'total_paid' => 0.0,
                    'total_remaining' => 0.0,
                    'overdue_amount' => 0.0,
                    'upcoming_amount' => 0.0,
                    'unpaid_installments_count' => 0,
                    'next_due_date' => null,
                    'max_days_overdue' => 0,
                    'blocked_children_count' => 0,
                ];
            }

            $groups[$groupKey]['children'][] = [
                'student_id' => (int) $studentId,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'remaining' => $remaining,
                'overdue' => $overdue,
                'is_result_blocked' => $isBlocked,
            ];
            $groups[$groupKey]['invoices_count'] += $studentInvoices->count();
            $groups[$groupKey]['total_billed'] = round($groups[$groupKey]['total_billed'] + $billed, 2);
            $groups[$groupKey]['total_paid'] = round($groups[$groupKey]['total_paid'] + $paid, 2);
            $groups[$groupKey]['total_remaining'] = round($groups[$groupKey]['total_remaining'] + $remaining, 2);
            $groups[$groupKey]['overdue_amount'] = round($groups[$groupKey]['overdue_amount'] + $overdue, 2);
            $groups[$groupKey]['unpaid_installments_count'] += $unpaidInstallments;
            $groups[$groupKey]['max_days_overdue'] = max($groups[$groupKey]['max_days_overdue'], $maxDaysOverdue);
            if ($nextDueDate !== null && ($groups[$groupKey]['next_due_date'] === null || $nextDueDate < $groups[$groupKey]['next_due_date'])) {
                $groups[$groupKey]['next_due_date'] = $nextDueDate;
            }
            if ($isBlocked) {
                $groups[$groupKey]['blocked_children_count']++;
            }
        }

        $parents = [];
        $totals = [
            'parents_count' => 0,
            'children_count' => 0,
            'total_billed' => 0.0,
            'total_paid' => 0.0,
            'total_remaining' => 0.0,
            'total_overdue' => 0.0,
            'upcoming_amount' => 0.0,
            'blocked_children_count' => 0,
        ];

        foreach ($groups as $g) {
            if ($minRemaining !== null && $g['total_remaining'] < $minRemaining) {
                continue;
            }
            if ($overdueOnly && $g['overdue_amount'] <= 0) {
                continue;
            }

            $g['children_count'] = count($g['children']);
            $g['upcoming_amount'] = max(0.0, round($g['total_remaining'] - $g['overdue_amount'], 2));
            $g['remaining_percent'] = $g['total_billed'] > 0
                ? round(($g['total_remaining'] / $g['total_billed']) * 100, 1)
                : 0.0;

            $parents[] = $g;

            $totals['parents_count']++;
            $totals['children_count'] += $g['children_count'];
            $totals['total_billed'] = round($totals['total_billed'] + $g['total_billed'], 2);
            $totals['total_paid'] = round($totals['total_paid'] + $g['total_paid'], 2);
            $totals['total_remaining'] = round($totals['total_remaining'] + $g['total_remaining'], 2);
            $totals['total_overdue'] = round($totals['total_overdue'] + $g['overdue_amount'], 2);
            $totals['upcoming_amount'] = round($totals['upcoming_amount'] + $g['upcoming_amount'], 2);
            $totals['blocked_children_count'] += $g['blocked_children_count'];
        }

        $isAsc = strtolower($sortDir) === 'asc';
        usort($parents, function ($a, $b) use ($isAsc) {
            if ($a['total_remaining'] !== $b['total_remaining']) {
                return $isAsc
                    ? ($a['total_remaining'] <=> $b['total_remaining'])
                    : ($b['total_remaining'] <=> $a['total_remaining']);
            }
            return $b['overdue_amount'] <=> $a['overdue_amount'];
        });

        return [
            'parents' => array_values($parents),
            'totals' => $totals,
        ];
    }

    public function getRemainingByParentInstallmentsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        bool $overdueOnly = false,
        string $sortDir = 'desc'
    ): array {
        $today = Carbon::today();

        $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->with([
                'invoice' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->select('id', 'invoice_number', 'academic_year_id', 'status'),
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade:id,name',
            ])
            ->where('branch_id', $branchId)
            ->where('remaining_amount', '>', 0)
            ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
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
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
            })
            ->when($overdueOnly, fn ($q) => $q->whereDate('due_date', '<', $today->toDateString()))
            ->orderBy('installment_number')
            ->orderBy('due_date')
            ->get();

        $numbersSet = [];
        foreach ($installments as $inst) {
            $numbersSet[(int) $inst->installment_number] = true;
        }
        $numbers = array_keys($numbersSet);
        sort($numbers);

        $installmentColumns = array_map(fn (int $n) => [
            'number' => $n,
            'key' => 'inst_' . $n,
            'label' => 'القسط ' . $n,
        ], $numbers);

        $installmentTotals = [];
        foreach ($installmentColumns as $col) {
            $installmentTotals[$col['key']] = 0.0;
        }

        $groups = [];
        $uniqueChildren = [];

        foreach ($installments as $inst) {
            $student = $inst->student;
            $parent = $student?->parents?->first();
            $enrollment = $student?->currentEnrollment;
            $studentId = (int) $inst->student_id;
            $groupKey = $parent ? ('p_' . $parent->id) : ('u_' . $studentId);

            if (!isset($groups[$groupKey])) {
                $breakdown = [];
                foreach ($installmentColumns as $col) {
                    $breakdown[$col['key']] = 0.0;
                }
                $groups[$groupKey] = [
                    'group_key' => $groupKey,
                    'parent_id' => $parent?->id,
                    'parent_name' => $parent?->name ?? 'بدون ولي أمر مرتبط',
                    'parent_phone' => $parent?->phone ?? '',
                    'is_unlinked' => $parent === null,
                    'children_map' => [],
                    'installment_breakdown' => $breakdown,
                    'total_amount' => 0.0,
                    'total_paid' => 0.0,
                    'total_remaining' => 0.0,
                    'overdue_amount' => 0.0,
                    'upcoming_amount' => 0.0,
                    'unpaid_installments_count' => 0,
                    'next_due_date' => null,
                    'max_days_overdue' => 0,
                ];
            }

            $amount = round((float) $inst->amount, 2);
            $paid = round((float) $inst->paid_amount, 2);
            $remaining = round((float) $inst->remaining_amount, 2);
            $colKey = 'inst_' . (int) $inst->installment_number;
            $isOverdue = $inst->due_date !== null && $inst->due_date->lt($today);
            $daysOverdue = $isOverdue ? max(1, (int) $inst->due_date->diffInDays($today)) : 0;

            $groups[$groupKey]['installment_breakdown'][$colKey] = round(($groups[$groupKey]['installment_breakdown'][$colKey] ?? 0.0) + $remaining, 2);
            $installmentTotals[$colKey] = round(($installmentTotals[$colKey] ?? 0.0) + $remaining, 2);

            $groups[$groupKey]['total_amount'] = round($groups[$groupKey]['total_amount'] + $amount, 2);
            $groups[$groupKey]['total_paid'] = round($groups[$groupKey]['total_paid'] + $paid, 2);
            $groups[$groupKey]['total_remaining'] = round($groups[$groupKey]['total_remaining'] + $remaining, 2);
            $groups[$groupKey]['unpaid_installments_count']++;

            if ($isOverdue) {
                $groups[$groupKey]['overdue_amount'] = round($groups[$groupKey]['overdue_amount'] + $remaining, 2);
                $groups[$groupKey]['max_days_overdue'] = max($groups[$groupKey]['max_days_overdue'], $daysOverdue);
            }

            if ($inst->due_date !== null) {
                $dueStr = $inst->due_date->toDateString();
                if ($groups[$groupKey]['next_due_date'] === null || $dueStr < $groups[$groupKey]['next_due_date']) {
                    $groups[$groupKey]['next_due_date'] = $dueStr;
                }
            }

            if (!isset($groups[$groupKey]['children_map'][$studentId])) {
                $groups[$groupKey]['children_map'][$studentId] = [
                    'student_id' => $studentId,
                    'student_name' => $student?->user?->name ?? '—',
                    'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                    'remaining' => 0.0,
                ];
            }
            $groups[$groupKey]['children_map'][$studentId]['remaining'] = round(
                $groups[$groupKey]['children_map'][$studentId]['remaining'] + $remaining,
                2
            );
            $uniqueChildren[$studentId] = true;
        }

        $parents = [];
        $totals = [
            'parents_count' => 0,
            'children_count' => count($uniqueChildren),
            'installments_count' => 0,
            'total_amount' => 0.0,
            'total_paid' => 0.0,
            'total_remaining' => 0.0,
            'total_overdue' => 0.0,
            'upcoming_amount' => 0.0,
            'installment_totals' => $installmentTotals,
        ];

        foreach ($groups as $g) {
            $g['children'] = array_values($g['children_map']);
            $g['children_count'] = count($g['children']);
            unset($g['children_map']);
            $g['upcoming_amount'] = max(0.0, round($g['total_remaining'] - $g['overdue_amount'], 2));

            $parents[] = $g;

            $totals['parents_count']++;
            $totals['installments_count'] += $g['unpaid_installments_count'];
            $totals['total_amount'] = round($totals['total_amount'] + $g['total_amount'], 2);
            $totals['total_paid'] = round($totals['total_paid'] + $g['total_paid'], 2);
            $totals['total_remaining'] = round($totals['total_remaining'] + $g['total_remaining'], 2);
            $totals['total_overdue'] = round($totals['total_overdue'] + $g['overdue_amount'], 2);
            $totals['upcoming_amount'] = round($totals['upcoming_amount'] + $g['upcoming_amount'], 2);
        }

        $isAsc = strtolower($sortDir) === 'asc';
        usort($parents, function ($a, $b) use ($isAsc) {
            if ($a['total_remaining'] !== $b['total_remaining']) {
                return $isAsc
                    ? ($a['total_remaining'] <=> $b['total_remaining'])
                    : ($b['total_remaining'] <=> $a['total_remaining']);
            }
            return $b['overdue_amount'] <=> $a['overdue_amount'];
        });

        return [
            'installment_columns' => $installmentColumns,
            'parents' => array_values($parents),
            'totals' => $totals,
        ];
    }

    public function getStudentsWithoutFeeItemsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $feeTypeId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        bool $transportOnly = false
    ): array {
        $enrollments = Enrollment::with([
            'student.user:id,name,username,phone',
            'student.parents:id,name,phone',
            'division.grade:id,name',
        ])
            ->where('status', 'active')
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereHas('division', function ($q) use ($branchId, $gradeId, $divisionId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId);
                if ($gradeId !== null) {
                    $q->where('grade_id', $gradeId);
                }
                if ($divisionId !== null) {
                    $q->where('id', $divisionId);
                }
            })
            ->when($transportOnly, function ($q) {
                $q->whereHas('student', fn ($sq) => $sq->where('transport_subscription', true));
            })
            ->get();

        $studentIds = $enrollments->pluck('student_id')->unique()->values()->all();

        // Active (non-cancelled) invoices for those students in the selected year
        $invoicesByStudent = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['items:id,invoice_id,fee_type_id'])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereIn('student_id', $studentIds)
            ->get()
            ->groupBy('student_id');

        $targetFeeTypeName = $feeTypeId !== null
            ? (FeeType::withoutGlobalScope('branch_isolation')->where('id', $feeTypeId)->value('name') ?: 'البند المحدد')
            : 'أي بند رسوم';

        $rows = [];
        $totals = [
            'students_count' => 0,
            'no_invoice_count' => 0,
            'missing_item_count' => 0,
            'total_enrolled' => $enrollments->unique('student_id')->count(),
            'target_fee_type_name' => $targetFeeTypeName,
        ];

        $seen = [];
        foreach ($enrollments as $enrollment) {
            $studentId = (int) $enrollment->student_id;
            if (isset($seen[$studentId])) {
                continue;
            }
            $seen[$studentId] = true;

            $student = $enrollment->student;
            $studentInvoices = $invoicesByStudent->get($studentId) ?? collect();
            $hasInvoice = $studentInvoices->isNotEmpty();

            if ($feeTypeId === null) {
                // Looking for students without ANY active fee items (no invoice OR invoice with 0 items)
                $totalItems = $studentInvoices->sum(fn ($inv) => $inv->items->count());
                if ($totalItems > 0) {
                    continue;
                }
                $reason = $hasInvoice ? 'missing_fee_type' : 'no_invoice';
            } else {
                // Looking for students missing a specific fee_type_id
                $hasFeeType = $studentInvoices->contains(function ($inv) use ($feeTypeId) {
                    return $inv->items->contains('fee_type_id', $feeTypeId);
                });
                if ($hasFeeType) {
                    continue;
                }
                $reason = $hasInvoice ? 'missing_fee_type' : 'no_invoice';
            }

            $parent = $student?->parents?->first();

            $rows[] = [
                'student_id' => $studentId,
                'student_name' => $student?->user?->name ?? '—',
                'username' => $student?->user?->username ?? '—',
                'phone' => $student?->user?->phone ?? '',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment->division?->grade?->name ?? '—',
                'division_name' => $enrollment->division?->name ?? '—',
                'transport_subscription' => (bool) ($student?->transport_subscription ?? false),
                'has_invoice' => $hasInvoice,
                'invoices_count' => $studentInvoices->count(),
                'invoice_number' => $studentInvoices->first()?->invoice_number,
                'missing_reason' => $reason,
            ];

            $totals['students_count']++;
            if ($reason === 'no_invoice') {
                $totals['no_invoice_count']++;
            } else {
                $totals['missing_item_count']++;
            }
        }

        usort($rows, function ($a, $b) {
            if ($a['grade_name'] !== $b['grade_name']) {
                return strcmp($a['grade_name'], $b['grade_name']);
            }
            return strcmp($a['student_name'], $b['student_name']);
        });

        return [
            'rows' => array_values($rows),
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
