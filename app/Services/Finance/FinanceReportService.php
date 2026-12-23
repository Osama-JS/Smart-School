<?php

namespace App\Services\Finance;

use App\Models\AcademicYear;
use App\Models\BankTransferSubmission;
use App\Models\Branch;
use App\Models\DiscountPlan;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\FinancePostingBatch;
use App\Models\FinanceRevenueBudget;
use App\Models\FinanceSponsor;
use App\Models\FinanceSponsorPayment;
use App\Models\FinanceSponsorStudent;
use App\Models\FinanceTransferVoucher;
use App\Models\Section;
use App\Models\Student;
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

    public function getExecutiveBranchesComparison(?int $academicYearId = null, ?string $academicYearName = null): array
    {
        $resolvedYearName = trim((string) ($academicYearName ?? ''));
        if ($resolvedYearName === '' && $academicYearId !== null) {
            $resolvedYearName = (string) (AcademicYear::withoutGlobalScope('branch_isolation')
                ->whereKey($academicYearId)
                ->value('name') ?? '');
        }

        $branches = Branch::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $rows = [];
        $grandTotals = [
            'total_billed' => 0.0,
            'total_discounts' => 0.0,
            'total_collected' => 0.0,
            'total_remaining' => 0.0,
            'total_overdue' => 0.0,
            'blocked_students_count' => 0,
            'pending_transfers_count' => 0,
            'pending_discounts_count' => 0,
            'collection_rate' => 0.0,
        ];

        foreach ($branches as $branch) {
            $branchYearId = null;
            $branchYearName = 'جميع الأعوام';

            if ($resolvedYearName !== '') {
                $matchedYear = AcademicYear::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branch->id)
                    ->where('name', $resolvedYearName)
                    ->first(['id', 'name']);

                if ($matchedYear) {
                    $branchYearId = (int) $matchedYear->id;
                    $branchYearName = $matchedYear->name;
                } else {
                    // Fallback to this branch's active year? No — keep explicit unmatched indicator with zeros only when requested year missing
                    $rows[] = [
                        'branch_id' => $branch->id,
                        'branch_name' => $branch->name,
                        'academic_year_id' => null,
                        'academic_year_name' => 'غير مطابقة',
                        'year_matched' => false,
                        'total_billed' => 0.0,
                        'total_discounts' => 0.0,
                        'total_collected' => 0.0,
                        'total_remaining' => 0.0,
                        'total_overdue' => 0.0,
                        'collection_rate' => 0.0,
                        'blocked_students_count' => 0,
                        'pending_transfers_count' => 0,
                        'pending_discounts_count' => 0,
                    ];
                    continue;
                }
            }

            $stats = $this->getBranchDashboardStats($branch->id, $branchYearId);
            $totalDiscounts = round((float) ($stats['total_discounts'] ?? 0), 2);
            $rows[] = [
                'branch_id' => $branch->id,
                'branch_name' => $branch->name,
                'academic_year_id' => $branchYearId,
                'academic_year_name' => $branchYearName,
                'year_matched' => true,
                'total_billed' => $stats['total_billed'],
                'total_discounts' => $totalDiscounts,
                'total_collected' => $stats['total_collected'],
                'total_remaining' => $stats['total_remaining'],
                'total_overdue' => $stats['total_overdue'],
                'collection_rate' => $stats['collection_rate'],
                'blocked_students_count' => $stats['blocked_students_count'],
                'pending_transfers_count' => $stats['pending_transfers_count'],
                'pending_discounts_count' => $stats['pending_discounts_count'],
            ];

            $grandTotals['total_billed'] = round($grandTotals['total_billed'] + $stats['total_billed'], 2);
            $grandTotals['total_discounts'] = round($grandTotals['total_discounts'] + $totalDiscounts, 2);
            $grandTotals['total_collected'] = round($grandTotals['total_collected'] + $stats['total_collected'], 2);
            $grandTotals['total_remaining'] = round($grandTotals['total_remaining'] + $stats['total_remaining'], 2);
            $grandTotals['total_overdue'] = round($grandTotals['total_overdue'] + $stats['total_overdue'], 2);
            $grandTotals['blocked_students_count'] += (int) $stats['blocked_students_count'];
            $grandTotals['pending_transfers_count'] += (int) $stats['pending_transfers_count'];
            $grandTotals['pending_discounts_count'] += (int) $stats['pending_discounts_count'];
        }

        $grandTotals['collection_rate'] = $grandTotals['total_billed'] > 0
            ? round(($grandTotals['total_collected'] / $grandTotals['total_billed']) * 100, 2)
            : 0.0;

        return [
            'academic_year_name' => $resolvedYearName !== '' ? $resolvedYearName : null,
            'branches' => $rows,
            'grand_totals' => $grandTotals,
        ];
    }

    public function getGeneralFinancialReport(
        int $branchId,
        ?int $academicYearId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'enrollment.division.grade:id,name',
                'items.feeType:id,name',
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get();

        $totalSubtotal = 0.0;
        $totalDiscount = 0.0;
        $totalTax = 0.0;
        $totalNet = 0.0;
        $totalPaid = 0.0;
        $totalRemaining = 0.0;
        $studentIds = [];
        $byGradeMap = [];
        $byFeeItemMap = [];

        foreach ($invoices as $inv) {
            $subtotal = round((float) $inv->subtotal, 2);
            $discount = round((float) $inv->discount_total, 2);
            $tax = round((float) $inv->tax_total, 2);
            $net = round((float) $inv->net_total, 2);
            $paid = round((float) $inv->paid_total, 2);
            $rem = round((float) $inv->remaining_balance, 2);

            $totalSubtotal = round($totalSubtotal + $subtotal, 2);
            $totalDiscount = round($totalDiscount + $discount, 2);
            $totalTax = round($totalTax + $tax, 2);
            $totalNet = round($totalNet + $net, 2);
            $totalPaid = round($totalPaid + $paid, 2);
            $totalRemaining = round($totalRemaining + $rem, 2);
            $studentIds[$inv->student_id] = true;

            $gradeName = $inv->enrollment?->division?->grade?->name ?? 'غير محدد';
            if (!isset($byGradeMap[$gradeName])) {
                $byGradeMap[$gradeName] = [
                    'grade_name' => $gradeName,
                    'invoices_count' => 0,
                    'total_net' => 0.0,
                    'total_discount' => 0.0,
                    'total_paid' => 0.0,
                    'total_remaining' => 0.0,
                    'collection_rate' => 0.0,
                ];
            }
            $byGradeMap[$gradeName]['invoices_count']++;
            $byGradeMap[$gradeName]['total_net'] = round($byGradeMap[$gradeName]['total_net'] + $net, 2);
            $byGradeMap[$gradeName]['total_discount'] = round($byGradeMap[$gradeName]['total_discount'] + $discount, 2);
            $byGradeMap[$gradeName]['total_paid'] = round($byGradeMap[$gradeName]['total_paid'] + $paid, 2);
            $byGradeMap[$gradeName]['total_remaining'] = round($byGradeMap[$gradeName]['total_remaining'] + $rem, 2);

            foreach ($inv->items as $item) {
                $itemKey = $item->fee_type_id ? 'ft_' . $item->fee_type_id : 'desc_' . trim((string) $item->description);
                $itemName = $item->feeType?->name ?? (trim((string) $item->description) ?: 'بند رسوم');
                if (!isset($byFeeItemMap[$itemKey])) {
                    $byFeeItemMap[$itemKey] = [
                        'fee_type_name' => $itemName,
                        'items_count' => 0,
                        'total_amount' => 0.0,
                        'share_percent' => 0.0,
                    ];
                }
                $byFeeItemMap[$itemKey]['items_count']++;
                $byFeeItemMap[$itemKey]['total_amount'] = round($byFeeItemMap[$itemKey]['total_amount'] + (float) $item->line_total, 2);
            }
        }

        $byGrade = array_values(array_map(function (array $row) {
            $row['collection_rate'] = $row['total_net'] > 0
                ? round(min(100, ($row['total_paid'] / $row['total_net']) * 100), 1)
                : 0.0;

            return $row;
        }, $byGradeMap));
        usort($byGrade, fn ($a, $b) => $b['total_net'] <=> $a['total_net']);

        $feeItemsGrand = array_sum(array_column($byFeeItemMap, 'total_amount'));
        $byFeeItem = array_values(array_map(function (array $row) use ($feeItemsGrand) {
            $row['share_percent'] = $feeItemsGrand > 0
                ? round(($row['total_amount'] / $feeItemsGrand) * 100, 1)
                : 0.0;

            return $row;
        }, $byFeeItemMap));
        usort($byFeeItem, fn ($a, $b) => $b['total_amount'] <=> $a['total_amount']);

        $approvedDiscountsAgg = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentDiscount::STATUS_APPROVED)
            ->when($academicYearId !== null, fn ($q) => $q->whereHas(
                'invoice',
                fn ($iq) => $iq->withoutGlobalScope('branch_isolation')
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ))
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(calculated_amount), 0) as total')
            ->first();

        $paymentsQuery = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->when($fromDate, fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('payment_date', '<=', $toDate));

        $receipts = (clone $paymentsQuery)
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->get(['amount', 'payment_method']);

        $refundsTotal = round((float) (clone $paymentsQuery)
            ->where('direction', StudentPayment::DIRECTION_REFUND)
            ->sum('amount'), 2);

        $periodReceiptsTotal = round((float) $receipts->sum('amount'), 2);
        $methodMap = [];
        foreach ($receipts as $p) {
            $m = $p->payment_method ?: 'other';
            if (!isset($methodMap[$m])) {
                $methodMap[$m] = [
                    'payment_method' => $m,
                    'count' => 0,
                    'total' => 0.0,
                    'share_percent' => 0.0,
                ];
            }
            $methodMap[$m]['count']++;
            $methodMap[$m]['total'] = round($methodMap[$m]['total'] + (float) $p->amount, 2);
        }

        $byMethod = array_values(array_map(function (array $row) use ($periodReceiptsTotal) {
            $row['share_percent'] = $periodReceiptsTotal > 0
                ? round(($row['total'] / $periodReceiptsTotal) * 100, 1)
                : 0.0;

            return $row;
        }, $methodMap));
        usort($byMethod, fn ($a, $b) => $b['total'] <=> $a['total']);

        $overdueAgg = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<', Carbon::today()->toDateString())
            ->whereHas('invoice', function ($q) use ($academicYearId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                if ($academicYearId !== null) {
                    $q->where('academic_year_id', $academicYearId);
                }
            })
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(remaining_amount), 0) as total')
            ->first();

        $sponsorAgg = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->selectRaw('COUNT(DISTINCT sponsor_id) as sponsors_count, COALESCE(SUM(sponsored_amount), 0) as sponsored_total')
            ->first();

        $sponsorPaid = round((float) FinanceSponsorPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', FinanceSponsorPayment::STATUS_POSTED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->sum('amount'), 2);

        $sponsoredTotal = round((float) ($sponsorAgg->sponsored_total ?? 0), 2);

        return [
            'summary' => [
                'invoices_count' => $invoices->count(),
                'students_count' => count($studentIds),
                'total_subtotal' => $totalSubtotal,
                'total_discount' => $totalDiscount,
                'total_tax' => $totalTax,
                'total_net' => $totalNet,
                'total_paid' => $totalPaid,
                'total_remaining' => $totalRemaining,
                'collection_rate' => $totalNet > 0 ? round(min(100, ($totalPaid / $totalNet) * 100), 1) : 0.0,
                'approved_discounts_count' => (int) ($approvedDiscountsAgg->cnt ?? 0),
                'approved_discounts_total' => round((float) ($approvedDiscountsAgg->total ?? 0), 2),
                'period_receipts_count' => $receipts->count(),
                'period_receipts_total' => $periodReceiptsTotal,
                'period_refunds_total' => $refundsTotal,
                'period_net_collected' => round($periodReceiptsTotal - $refundsTotal, 2),
                'overdue_installments_count' => (int) ($overdueAgg->cnt ?? 0),
                'overdue_amount' => round((float) ($overdueAgg->total ?? 0), 2),
                'sponsors_count' => (int) ($sponsorAgg->sponsors_count ?? 0),
                'sponsored_total' => $sponsoredTotal,
                'sponsors_paid' => $sponsorPaid,
                'sponsors_remaining' => max(0, round($sponsoredTotal - $sponsorPaid, 2)),
            ],
            'by_grade' => $byGrade,
            'by_method' => $byMethod,
            'by_fee_item' => $byFeeItem,
        ];
    }

    public function getRevenueBudgetReport(int $branchId, ?int $academicYearId = null): array
    {
        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->select('id', 'name', 'code')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $budgets = FinanceRevenueBudget::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get()
            ->keyBy(fn (FinanceRevenueBudget $b) => $b->fee_type_id ?? 'general');

        $rowsMap = [];
        foreach ($feeTypes as $ft) {
            $budgetRow = $budgets->get($ft->id);
            $rowsMap[$ft->id] = [
                'fee_type_id' => $ft->id,
                'fee_type_name' => $ft->name,
                'fee_type_code' => $ft->code ?? '',
                'target_amount' => $budgetRow ? round((float) $budgetRow->target_amount, 2) : 0.0,
                'billed_amount' => 0.0,
                'collected_amount' => 0.0,
                'variance_vs_target' => 0.0,
                'achievement_rate' => 0.0,
                'notes' => $budgetRow?->notes ?? '',
            ];
        }

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['items:id,invoice_id,fee_type_id,line_total', 'items.feeType:id,name,code'])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get(['id', 'paid_total', 'subtotal', 'net_total']);

        foreach ($invoices as $inv) {
            $itemsTotal = (float) $inv->items->sum('line_total');
            $paidTotal = max(0.0, (float) $inv->paid_total);

            foreach ($inv->items as $item) {
                $key = $item->fee_type_id ?: 'general';
                if (!isset($rowsMap[$key])) {
                    $budgetRow = $budgets->get($key);
                    $rowsMap[$key] = [
                        'fee_type_id' => $item->fee_type_id,
                        'fee_type_name' => $item->feeType?->name ?? 'بنود عامة أخرى',
                        'fee_type_code' => $item->feeType?->code ?? '',
                        'target_amount' => $budgetRow ? round((float) $budgetRow->target_amount, 2) : 0.0,
                        'billed_amount' => 0.0,
                        'collected_amount' => 0.0,
                        'variance_vs_target' => 0.0,
                        'achievement_rate' => 0.0,
                        'notes' => $budgetRow?->notes ?? '',
                    ];
                }

                $lineTotal = round((float) $item->line_total, 2);
                $ratio = $itemsTotal > 0 ? ($lineTotal / $itemsTotal) : 0.0;
                $allocatedPaid = min($lineTotal, round($paidTotal * $ratio, 2));

                $rowsMap[$key]['billed_amount'] = round($rowsMap[$key]['billed_amount'] + $lineTotal, 2);
                $rowsMap[$key]['collected_amount'] = round($rowsMap[$key]['collected_amount'] + $allocatedPaid, 2);
            }
        }

        $rows = [];
        $targetTotal = 0.0;
        $billedTotal = 0.0;
        $collectedTotal = 0.0;

        foreach ($rowsMap as $row) {
            $target = round((float) $row['target_amount'], 2);
            $billed = round((float) $row['billed_amount'], 2);
            $collected = round((float) $row['collected_amount'], 2);
            $variance = round($collected - $target, 2);
            $rate = $target > 0
                ? round(($collected / $target) * 100, 1)
                : ($billed > 0 ? round(($collected / $billed) * 100, 1) : 0.0);

            $row['variance_vs_target'] = $variance;
            $row['achievement_rate'] = $rate;
            $rows[] = $row;

            $targetTotal = round($targetTotal + $target, 2);
            $billedTotal = round($billedTotal + $billed, 2);
            $collectedTotal = round($collectedTotal + $collected, 2);
        }

        return [
            'rows' => $rows,
            'totals' => [
                'target_total' => $targetTotal,
                'billed_total' => $billedTotal,
                'collected_total' => $collectedTotal,
                'variance_total' => round($collectedTotal - $targetTotal, 2),
                'achievement_rate' => $targetTotal > 0
                    ? round(($collectedTotal / $targetTotal) * 100, 1)
                    : ($billedTotal > 0 ? round(($collectedTotal / $billedTotal) * 100, 1) : 0.0),
            ],
        ];
    }

    public function getCashFlowBudgetReport(int $branchId, ?int $academicYearId = null): array
    {
        $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
            ->whereHas('invoice', function ($q) use ($academicYearId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                if ($academicYearId !== null) {
                    $q->where('academic_year_id', $academicYearId);
                }
            })
            ->whereNotNull('due_date')
            ->get(['due_date', 'amount']);

        $monthMap = [];
        foreach ($installments as $inst) {
            $ym = $inst->due_date->format('Y-m');
            if (!isset($monthMap[$ym])) {
                $monthMap[$ym] = [
                    'month' => $ym,
                    'expected_amount' => 0.0,
                    'installments_count' => 0,
                    'receipts_amount' => 0.0,
                    'receipts_count' => 0,
                    'refunds_amount' => 0.0,
                ];
            }
            $monthMap[$ym]['expected_amount'] = round($monthMap[$ym]['expected_amount'] + (float) $inst->amount, 2);
            $monthMap[$ym]['installments_count']++;
        }

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereNotNull('payment_date')
            ->get(['payment_date', 'direction', 'amount']);

        foreach ($payments as $p) {
            $ym = $p->payment_date->format('Y-m');
            if (!isset($monthMap[$ym])) {
                $monthMap[$ym] = [
                    'month' => $ym,
                    'expected_amount' => 0.0,
                    'installments_count' => 0,
                    'receipts_amount' => 0.0,
                    'receipts_count' => 0,
                    'refunds_amount' => 0.0,
                ];
            }
            if ($p->direction === StudentPayment::DIRECTION_REFUND) {
                $monthMap[$ym]['refunds_amount'] = round($monthMap[$ym]['refunds_amount'] + (float) $p->amount, 2);
            } elseif ($p->direction === StudentPayment::DIRECTION_PAYMENT) {
                $monthMap[$ym]['receipts_amount'] = round($monthMap[$ym]['receipts_amount'] + (float) $p->amount, 2);
                $monthMap[$ym]['receipts_count']++;
            }
        }

        ksort($monthMap);

        $months = [];
        $cumExpected = 0.0;
        $cumActual = 0.0;
        $totalExpected = 0.0;
        $totalReceipts = 0.0;
        $totalRefunds = 0.0;
        $totalActualNet = 0.0;

        foreach ($monthMap as $row) {
            $expected = round((float) $row['expected_amount'], 2);
            $receipts = round((float) $row['receipts_amount'], 2);
            $refunds = round((float) $row['refunds_amount'], 2);
            $actualNet = round($receipts - $refunds, 2);
            $variance = round($actualNet - $expected, 2);
            $rate = $expected > 0 ? round(($actualNet / $expected) * 100, 1) : ($actualNet > 0 ? 100.0 : 0.0);

            $cumExpected = round($cumExpected + $expected, 2);
            $cumActual = round($cumActual + $actualNet, 2);
            $cumVariance = round($cumActual - $cumExpected, 2);

            $months[] = [
                'month' => $row['month'],
                'installments_count' => $row['installments_count'],
                'expected_amount' => $expected,
                'receipts_count' => $row['receipts_count'],
                'receipts_amount' => $receipts,
                'refunds_amount' => $refunds,
                'actual_net' => $actualNet,
                'variance' => $variance,
                'achievement_rate' => $rate,
                'cumulative_expected' => $cumExpected,
                'cumulative_actual' => $cumActual,
                'cumulative_variance' => $cumVariance,
            ];

            $totalExpected = round($totalExpected + $expected, 2);
            $totalReceipts = round($totalReceipts + $receipts, 2);
            $totalRefunds = round($totalRefunds + $refunds, 2);
            $totalActualNet = round($totalActualNet + $actualNet, 2);
        }

        return [
            'months' => $months,
            'totals' => [
                'expected_total' => $totalExpected,
                'receipts_total' => $totalReceipts,
                'refunds_total' => $totalRefunds,
                'actual_net_total' => $totalActualNet,
                'variance_total' => round($totalActualNet - $totalExpected, 2),
                'achievement_rate' => $totalExpected > 0 ? round(($totalActualNet / $totalExpected) * 100, 1) : 0.0,
            ],
        ];
    }

    public function getDiscountsAndSponsorsBudgetReport(int $branchId, ?int $academicYearId = null): array
    {
        $activeDiscountPlan = DiscountPlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderByDesc('is_default')
            ->first();

        $invoiceAgg = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->selectRaw('COALESCE(SUM(subtotal), 0) as total_subtotal, COALESCE(SUM(net_total), 0) as total_net')
            ->first();

        $totalSubtotal = round((float) ($invoiceAgg->total_subtotal ?? 0), 2);
        $totalNet = round((float) ($invoiceAgg->total_net ?? 0), 2);

        $approvedDiscounts = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->with('discountRule:id,name')
            ->where('branch_id', $branchId)
            ->where('status', StudentDiscount::STATUS_APPROVED)
            ->when($academicYearId !== null, fn ($q) => $q->whereHas(
                'invoice',
                fn ($iq) => $iq->withoutGlobalScope('branch_isolation')
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ))
            ->get(['id', 'discount_rule_id', 'title', 'calculated_amount']);

        $ruleMap = [];
        $discountsTotal = 0.0;
        foreach ($approvedDiscounts as $d) {
            $key = $d->discount_rule_id ? 'rule_' . $d->discount_rule_id : 'custom_' . trim((string) $d->title);
            $name = $d->discountRule?->name ?? (trim((string) $d->title) ?: 'خصم مخصص');
            if (!isset($ruleMap[$key])) {
                $ruleMap[$key] = [
                    'rule_name' => $name,
                    'is_rule' => (bool) $d->discount_rule_id,
                    'discounts_count' => 0,
                    'total_amount' => 0.0,
                    'share_percent' => 0.0,
                ];
            }
            $amt = round((float) $d->calculated_amount, 2);
            $ruleMap[$key]['discounts_count']++;
            $ruleMap[$key]['total_amount'] = round($ruleMap[$key]['total_amount'] + $amt, 2);
            $discountsTotal = round($discountsTotal + $amt, 2);
        }

        $discountsByRule = array_values(array_map(function (array $row) use ($discountsTotal) {
            $row['share_percent'] = $discountsTotal > 0
                ? round(($row['total_amount'] / $discountsTotal) * 100, 1)
                : 0.0;

            return $row;
        }, $ruleMap));
        usort($discountsByRule, fn ($a, $b) => $b['total_amount'] <=> $a['total_amount']);

        $sponsors = FinanceSponsor::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'sponsor_type', 'annual_budget_cap', 'is_active']);

        $sponsorshipAgg = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->groupBy('sponsor_id')
            ->selectRaw('sponsor_id, COUNT(DISTINCT student_id) as students_count, COALESCE(SUM(sponsored_amount), 0) as total_sponsored')
            ->get()
            ->keyBy('sponsor_id');

        $sponsorPaymentAgg = FinanceSponsorPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', FinanceSponsorPayment::STATUS_POSTED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->groupBy('sponsor_id')
            ->selectRaw('sponsor_id, COALESCE(SUM(amount), 0) as total_paid')
            ->get()
            ->keyBy('sponsor_id');

        $sponsorsRows = [];
        $sponsorsCapTotal = 0.0;
        $sponsorsSponsoredTotal = 0.0;
        $sponsorsPaidTotal = 0.0;

        foreach ($sponsors as $sp) {
            $cap = $sp->annual_budget_cap !== null && (float) $sp->annual_budget_cap > 0
                ? round((float) $sp->annual_budget_cap, 2)
                : null;
            $sponsored = round((float) ($sponsorshipAgg[$sp->id]->total_sponsored ?? 0), 2);
            $paid = round((float) ($sponsorPaymentAgg[$sp->id]->total_paid ?? 0), 2);
            $remaining = max(0, round($sponsored - $paid, 2));
            $budgetRemaining = $cap !== null ? max(0, round($cap - $sponsored, 2)) : null;
            $utilization = $cap !== null ? round(min(999, ($sponsored / $cap) * 100), 1) : null;

            $sponsorsRows[] = [
                'sponsor_id' => $sp->id,
                'name' => $sp->name,
                'code' => $sp->code,
                'sponsor_type' => $sp->sponsor_type,
                'is_active' => (bool) $sp->is_active,
                'students_count' => (int) ($sponsorshipAgg[$sp->id]->students_count ?? 0),
                'annual_budget_cap' => $cap,
                'sponsored_amount' => $sponsored,
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'budget_remaining' => $budgetRemaining,
                'utilization_percent' => $utilization,
            ];

            if ($cap !== null) {
                $sponsorsCapTotal = round($sponsorsCapTotal + $cap, 2);
            }
            $sponsorsSponsoredTotal = round($sponsorsSponsoredTotal + $sponsored, 2);
            $sponsorsPaidTotal = round($sponsorsPaidTotal + $paid, 2);
        }

        $planBudgetCap = $activeDiscountPlan && $activeDiscountPlan->budget_cap !== null && (float) $activeDiscountPlan->budget_cap > 0
            ? round((float) $activeDiscountPlan->budget_cap, 2)
            : null;
        $discountPercentOfGross = $totalSubtotal > 0 ? round(($discountsTotal / $totalSubtotal) * 100, 1) : 0.0;

        return [
            'summary' => [
                'total_subtotal' => $totalSubtotal,
                'total_net' => $totalNet,
                'discounts_count' => $approvedDiscounts->count(),
                'discounts_total' => $discountsTotal,
                'discount_percent_of_gross' => $discountPercentOfGross,
                'discount_plan_name' => $activeDiscountPlan?->name,
                'discount_plan_budget_cap' => $planBudgetCap,
                'discount_plan_max_percent' => $activeDiscountPlan?->max_total_discount_percent !== null
                    ? (float) $activeDiscountPlan->max_total_discount_percent
                    : null,
                'discount_plan_utilization' => $planBudgetCap !== null
                    ? round(min(999, ($discountsTotal / $planBudgetCap) * 100), 1)
                    : null,
                'sponsors_cap_total' => $sponsorsCapTotal,
                'sponsors_sponsored_total' => $sponsorsSponsoredTotal,
                'sponsors_paid_total' => $sponsorsPaidTotal,
                'sponsors_remaining_total' => max(0, round($sponsorsSponsoredTotal - $sponsorsPaidTotal, 2)),
            ],
            'discounts_by_rule' => $discountsByRule,
            'sponsors' => $sponsorsRows,
        ];
    }

    public function getBatchStudentStatementsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        bool $withBalanceOnly = false
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'enrollment:id,student_id,division_id,is_result_blocked',
                'enrollment.division:id,name,grade_id',
                'enrollment.division.grade:id,name',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->orderBy('installment_number'),
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, fn ($q) => $q->whereHas(
                'enrollment.division',
                fn ($dq) => $dq->where('grade_id', $gradeId)
            ))
            ->when($divisionId !== null, fn ($q) => $q->whereHas(
                'enrollment',
                fn ($eq) => $eq->where('division_id', $divisionId)
            ))
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($invoices as $inv) {
            $sid = (int) $inv->student_id;
            $parent = $inv->student?->parents?->first();

            if (!isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'student_id' => $sid,
                    'student_name' => $inv->student?->user?->name ?? ('طالب #' . $sid),
                    'username' => $inv->student?->user?->username ?? '—',
                    'grade_name' => $inv->enrollment?->division?->grade?->name ?? '—',
                    'division_name' => $inv->enrollment?->division?->name ?? '—',
                    'parent_name' => $parent?->name ?? '—',
                    'parent_phone' => $parent?->phone ?? '',
                    'is_result_blocked' => (bool) ($inv->enrollment?->is_result_blocked ?? false),
                    'invoices_count' => 0,
                    'invoice_numbers' => [],
                    'total_net' => 0.0,
                    'total_discount' => 0.0,
                    'total_paid' => 0.0,
                    'total_remaining' => 0.0,
                    'installments' => [],
                ];
            }

            $grouped[$sid]['invoices_count']++;
            $grouped[$sid]['invoice_numbers'][] = $inv->invoice_number;
            $grouped[$sid]['total_net'] = round($grouped[$sid]['total_net'] + (float) $inv->net_total, 2);
            $grouped[$sid]['total_discount'] = round($grouped[$sid]['total_discount'] + (float) $inv->discount_total, 2);
            $grouped[$sid]['total_paid'] = round($grouped[$sid]['total_paid'] + (float) $inv->paid_total, 2);
            $grouped[$sid]['total_remaining'] = round($grouped[$sid]['total_remaining'] + (float) $inv->remaining_balance, 2);

            foreach ($inv->installments as $inst) {
                $grouped[$sid]['installments'][] = [
                    'invoice_number' => $inv->invoice_number,
                    'installment_number' => $inst->installment_number,
                    'title' => $inst->title,
                    'due_date' => $inst->due_date?->toDateString() ?? '—',
                    'amount' => round((float) $inst->amount, 2),
                    'paid_amount' => round((float) $inst->paid_amount, 2),
                    'remaining_amount' => round((float) $inst->remaining_amount, 2),
                    'status' => $inst->status,
                ];
            }
        }

        $rows = array_values($grouped);
        if ($withBalanceOnly) {
            $rows = array_values(array_filter($rows, fn (array $r) => $r['total_remaining'] > 0));
        }

        usort($rows, fn (array $a, array $b) => strcmp(
            $a['grade_name'] . '|' . $a['division_name'] . '|' . $a['student_name'],
            $b['grade_name'] . '|' . $b['division_name'] . '|' . $b['student_name']
        ));

        $totalNet = round(array_sum(array_column($rows, 'total_net')), 2);
        $totalPaid = round(array_sum(array_column($rows, 'total_paid')), 2);
        $totalRemaining = round(array_sum(array_column($rows, 'total_remaining')), 2);

        return [
            'students' => $rows,
            'totals' => [
                'students_count' => count($rows),
                'total_net' => $totalNet,
                'total_paid' => $totalPaid,
                'total_remaining' => $totalRemaining,
            ],
        ];
    }

    public function getStudentCreditBalancesReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null
    ): array {
        $latestEntryIds = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->groupBy('student_id')
            ->selectRaw('MAX(id) as max_id')
            ->pluck('max_id');

        if ($latestEntryIds->isEmpty()) {
            return [
                'students' => [],
                'totals' => [
                    'students_count' => 0,
                    'total_credit_balance' => 0.0,
                ],
            ];
        }

        $creditEntries = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->whereIn('id', $latestEntryIds)
            ->where('running_balance', '<', 0)
            ->get(['student_id', 'running_balance', 'entry_date', 'description'])
            ->keyBy('student_id');

        if ($creditEntries->isEmpty()) {
            return [
                'students' => [],
                'totals' => [
                    'students_count' => 0,
                    'total_credit_balance' => 0.0,
                ],
            ];
        }

        $students = Student::with([
            'user:id,name,username,branch_id',
            'parents:id,name,phone',
            'currentEnrollment.division.grade:id,name',
        ])
            ->whereIn('id', $creditEntries->keys()->all())
            ->whereHas('user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId))
            ->when($gradeId !== null, fn ($q) => $q->whereHas(
                'currentEnrollment.division',
                fn ($dq) => $dq->where('grade_id', $gradeId)
            ))
            ->when($divisionId !== null, fn ($q) => $q->whereHas(
                'currentEnrollment',
                fn ($eq) => $eq->where('division_id', $divisionId)
            ))
            ->get();

        $rows = [];
        $totalCredit = 0.0;
        foreach ($students as $student) {
            $entry = $creditEntries->get($student->id);
            if (!$entry) {
                continue;
            }
            $creditAmount = round(abs((float) $entry->running_balance), 2);
            $parent = $student->parents->first();

            $rows[] = [
                'student_id' => $student->id,
                'student_name' => $student->user?->name ?? ('طالب #' . $student->id),
                'username' => $student->user?->username ?? '—',
                'grade_name' => $student->currentEnrollment?->division?->grade?->name ?? '—',
                'division_name' => $student->currentEnrollment?->division?->name ?? '—',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'running_balance' => round((float) $entry->running_balance, 2),
                'credit_amount' => $creditAmount,
                'last_entry_date' => $entry->entry_date?->toDateString() ?? '—',
                'last_description' => $entry->description ?? '—',
            ];
            $totalCredit = round($totalCredit + $creditAmount, 2);
        }

        usort($rows, fn (array $a, array $b) => $b['credit_amount'] <=> $a['credit_amount']);

        return [
            'students' => $rows,
            'totals' => [
                'students_count' => count($rows),
                'total_credit_balance' => $totalCredit,
            ],
        ];
    }

    public function getCollectorCustodyStatementReport(
        int $branchId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $collectorId = null
    ): array {
        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'receivedBy:id,name'])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentPayment::STATUS_VOIDED)
            ->when($fromDate, fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($collectorId !== null, fn ($q) => $q->where('received_by', $collectorId))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $collectorsMap = [];
        $vouchers = [];

        $grandCash = 0.0;
        $grandNonCash = 0.0;
        $grandReceipts = 0.0;
        $grandRefunds = 0.0;
        $grandPosted = 0.0;
        $grandOpen = 0.0;

        foreach ($payments as $p) {
            $cid = (int) ($p->received_by ?? 0);
            $cname = $p->receivedBy?->name ?? 'غير محدد';

            if (!isset($collectorsMap[$cid])) {
                $collectorsMap[$cid] = [
                    'collector_id' => $cid ?: null,
                    'collector_name' => $cname,
                    'vouchers_count' => 0,
                    'cash_receipts' => 0.0,
                    'non_cash_receipts' => 0.0,
                    'total_receipts' => 0.0,
                    'total_refunds' => 0.0,
                    'net_total' => 0.0,
                    'posted_amount' => 0.0,
                    'open_custody_amount' => 0.0,
                ];
            }

            $amount = round((float) $p->amount, 2);
            $isRefund = $p->direction === StudentPayment::DIRECTION_REFUND;
            $isCash = $p->payment_method === StudentPayment::METHOD_CASH;
            $isPosted = $p->posting_batch_id !== null;
            $signed = $isRefund ? -$amount : $amount;

            $collectorsMap[$cid]['vouchers_count']++;

            if ($isRefund) {
                $collectorsMap[$cid]['total_refunds'] = round($collectorsMap[$cid]['total_refunds'] + $amount, 2);
                $grandRefunds = round($grandRefunds + $amount, 2);
            } elseif ($p->direction === StudentPayment::DIRECTION_PAYMENT) {
                $collectorsMap[$cid]['total_receipts'] = round($collectorsMap[$cid]['total_receipts'] + $amount, 2);
                $grandReceipts = round($grandReceipts + $amount, 2);
                if ($isCash) {
                    $collectorsMap[$cid]['cash_receipts'] = round($collectorsMap[$cid]['cash_receipts'] + $amount, 2);
                    $grandCash = round($grandCash + $amount, 2);
                } else {
                    $collectorsMap[$cid]['non_cash_receipts'] = round($collectorsMap[$cid]['non_cash_receipts'] + $amount, 2);
                    $grandNonCash = round($grandNonCash + $amount, 2);
                }
            }

            $collectorsMap[$cid]['net_total'] = round($collectorsMap[$cid]['total_receipts'] - $collectorsMap[$cid]['total_refunds'], 2);

            if ($isPosted) {
                $collectorsMap[$cid]['posted_amount'] = round($collectorsMap[$cid]['posted_amount'] + $signed, 2);
                $grandPosted = round($grandPosted + $signed, 2);
            } else {
                $collectorsMap[$cid]['open_custody_amount'] = round($collectorsMap[$cid]['open_custody_amount'] + $signed, 2);
                $grandOpen = round($grandOpen + $signed, 2);
            }

            $vouchers[] = [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'payment_date' => $p->payment_date?->toDateString() ?? '—',
                'student_name' => $p->student?->user?->name ?? '—',
                'collector_name' => $cname,
                'direction' => $p->direction,
                'payment_method' => $p->payment_method,
                'amount' => $amount,
                'status' => $p->status,
                'is_posted' => $isPosted,
                'reference_no' => $p->reference_no ?? '',
            ];
        }

        $collectors = array_values($collectorsMap);
        usort($collectors, fn (array $a, array $b) => $b['net_total'] <=> $a['net_total']);

        return [
            'collectors' => $collectors,
            'vouchers' => $vouchers,
            'totals' => [
                'collectors_count' => count($collectors),
                'vouchers_count' => count($vouchers),
                'cash_receipts' => $grandCash,
                'non_cash_receipts' => $grandNonCash,
                'total_receipts' => $grandReceipts,
                'total_refunds' => $grandRefunds,
                'net_total' => round($grandReceipts - $grandRefunds, 2),
                'posted_amount' => $grandPosted,
                'open_custody_amount' => $grandOpen,
            ],
        ];
    }

    public function getBankReconciliationStatementReport(
        int $branchId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $bankName = null,
        ?string $paymentMethod = null
    ): array {
        $bankMethods = [
            StudentPayment::METHOD_BANK_TRANSFER,
            StudentPayment::METHOD_CHEQUE,
            StudentPayment::METHOD_POS_CARD,
            StudentPayment::METHOD_ONLINE,
        ];

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'receivedBy:id,name'])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentPayment::STATUS_VOIDED)
            ->whereIn('payment_method', $bankMethods)
            ->when($paymentMethod && in_array($paymentMethod, $bankMethods, true), fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($bankName !== null && trim($bankName) !== '', fn ($q) => $q->where('bank_name', trim($bankName)))
            ->when($fromDate, fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $banksMap = [];
        $transactions = [];
        $grandInflow = 0.0;
        $grandOutflow = 0.0;

        foreach ($payments as $p) {
            $bName = trim((string) ($p->bank_name ?? '')) ?: 'غير محدد';
            if (!isset($banksMap[$bName])) {
                $banksMap[$bName] = [
                    'bank_name' => $bName,
                    'transactions_count' => 0,
                    'inflow_total' => 0.0,
                    'outflow_total' => 0.0,
                    'net_total' => 0.0,
                ];
            }

            $amount = round((float) $p->amount, 2);
            $isRefund = $p->direction === StudentPayment::DIRECTION_REFUND;
            $banksMap[$bName]['transactions_count']++;

            if ($isRefund) {
                $banksMap[$bName]['outflow_total'] = round($banksMap[$bName]['outflow_total'] + $amount, 2);
                $grandOutflow = round($grandOutflow + $amount, 2);
            } else {
                $banksMap[$bName]['inflow_total'] = round($banksMap[$bName]['inflow_total'] + $amount, 2);
                $grandInflow = round($grandInflow + $amount, 2);
            }

            $banksMap[$bName]['net_total'] = round($banksMap[$bName]['inflow_total'] - $banksMap[$bName]['outflow_total'], 2);

            $transactions[] = [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'payment_date' => $p->payment_date?->toDateString() ?? '—',
                'student_name' => $p->student?->user?->name ?? '—',
                'bank_name' => $bName,
                'payment_method' => $p->payment_method,
                'reference_no' => $p->reference_no ?? '—',
                'direction' => $p->direction,
                'amount' => $amount,
                'is_posted' => $p->posting_batch_id !== null,
                'collector_name' => $p->receivedBy?->name ?? '—',
            ];
        }

        $banks = array_values($banksMap);
        usort($banks, fn (array $a, array $b) => $b['net_total'] <=> $a['net_total']);

        return [
            'banks' => $banks,
            'transactions' => $transactions,
            'totals' => [
                'banks_count' => count($banks),
                'transactions_count' => count($transactions),
                'inflow_total' => $grandInflow,
                'outflow_total' => $grandOutflow,
                'net_total' => round($grandInflow - $grandOutflow, 2),
            ],
        ];
    }

    public function getStudentFeeItemStatement(
        int $branchId,
        int $studentId,
        ?int $academicYearId = null
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['items.feeType:id,name,code'])
            ->where('branch_id', $branchId)
            ->where('student_id', $studentId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get(['id', 'paid_total', 'net_total']);

        $itemsMap = [];
        $billedTotal = 0.0;
        $paidTotal = 0.0;

        foreach ($invoices as $inv) {
            $invItemsSum = (float) $inv->items->sum('line_total');
            $invPaid = max(0.0, (float) $inv->paid_total);

            foreach ($inv->items as $item) {
                $key = $item->fee_type_id ? 'ft_' . $item->fee_type_id : 'desc_' . trim((string) $item->description);
                $name = $item->feeType?->name ?? (trim((string) $item->description) ?: 'بند رسوم');

                if (!isset($itemsMap[$key])) {
                    $itemsMap[$key] = [
                        'fee_type_name' => $name,
                        'billed_amount' => 0.0,
                        'paid_amount' => 0.0,
                        'remaining_amount' => 0.0,
                        'collection_rate' => 0.0,
                    ];
                }

                $lineTotal = round((float) $item->line_total, 2);
                $ratio = $invItemsSum > 0 ? ($lineTotal / $invItemsSum) : 0.0;
                $allocatedPaid = min($lineTotal, round($invPaid * $ratio, 2));

                $itemsMap[$key]['billed_amount'] = round($itemsMap[$key]['billed_amount'] + $lineTotal, 2);
                $itemsMap[$key]['paid_amount'] = round($itemsMap[$key]['paid_amount'] + $allocatedPaid, 2);
                $billedTotal = round($billedTotal + $lineTotal, 2);
                $paidTotal = round($paidTotal + $allocatedPaid, 2);
            }
        }

        $items = array_values(array_map(function (array $row) {
            $rem = max(0, round($row['billed_amount'] - $row['paid_amount'], 2));
            $row['remaining_amount'] = $rem;
            $row['collection_rate'] = $row['billed_amount'] > 0
                ? round(min(100, ($row['paid_amount'] / $row['billed_amount']) * 100), 1)
                : 0.0;

            return $row;
        }, $itemsMap));

        usort($items, fn (array $a, array $b) => $b['billed_amount'] <=> $a['billed_amount']);

        return [
            'items' => $items,
            'totals' => [
                'billed_total' => $billedTotal,
                'paid_total' => $paidTotal,
                'remaining_total' => max(0, round($billedTotal - $paidTotal, 2)),
            ],
        ];
    }

    public function getDiscountsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $status = null,
        ?int $discountRuleId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $discounts = \App\Models\StudentDiscount::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'invoice:id,invoice_number,academic_year_id,enrollment_id,net_total,status',
                'invoice.enrollment.division.grade:id,name',
                'discountRule:id,name,code,rule_kind',
                'requestedBy:id,name',
                'approvedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId !== null, function ($q) use ($academicYearId) {
                $q->whereHas('invoice', fn ($iq) => $iq->withoutGlobalScope('branch_isolation')->where('academic_year_id', $academicYearId));
            })
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('invoice.enrollment.division', fn ($dq) => $dq->withoutGlobalScope('branch_isolation')->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('invoice.enrollment', fn ($eq) => $eq->withoutGlobalScope('branch_isolation')->where('division_id', $divisionId));
            })
            ->when($status !== null && in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->when($discountRuleId !== null, fn ($q) => $q->where('discount_rule_id', $discountRuleId))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereRaw('DATE(COALESCE(approved_at, created_at)) >= ?', [$fromDate]))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereRaw('DATE(COALESCE(approved_at, created_at)) <= ?', [$toDate]))
            ->orderByDesc('id')
            ->get();

        $approvedAmount = 0.0;
        $pendingAmount = 0.0;
        $rejectedAmount = 0.0;
        $approvedCount = 0;
        $pendingCount = 0;
        $rejectedCount = 0;
        $approvedStudentIds = [];
        $byRuleMap = [];

        $rows = $discounts->map(function ($d) use (
            &$approvedAmount,
            &$pendingAmount,
            &$rejectedAmount,
            &$approvedCount,
            &$pendingCount,
            &$rejectedCount,
            &$approvedStudentIds,
            &$byRuleMap
        ) {
            $amount = round((float) $d->calculated_amount, 2);
            $ruleLabel = $d->discountRule?->name ?: ($d->title ?: 'خصم يدوي');

            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $approvedCount++;
                $approvedAmount = round($approvedAmount + $amount, 2);
                $approvedStudentIds[$d->student_id] = true;
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                $pendingCount++;
                $pendingAmount = round($pendingAmount + $amount, 2);
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_REJECTED) {
                $rejectedCount++;
                $rejectedAmount = round($rejectedAmount + $amount, 2);
            }

            if (!isset($byRuleMap[$ruleLabel])) {
                $byRuleMap[$ruleLabel] = [
                    'rule_name' => $ruleLabel,
                    'count' => 0,
                    'approved_count' => 0,
                    'approved_amount' => 0.0,
                    'pending_amount' => 0.0,
                ];
            }
            $byRuleMap[$ruleLabel]['count']++;
            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $byRuleMap[$ruleLabel]['approved_count']++;
                $byRuleMap[$ruleLabel]['approved_amount'] = round($byRuleMap[$ruleLabel]['approved_amount'] + $amount, 2);
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                $byRuleMap[$ruleLabel]['pending_amount'] = round($byRuleMap[$ruleLabel]['pending_amount'] + $amount, 2);
            }

            return [
                'id' => $d->id,
                'student_id' => $d->student_id,
                'student_name' => $d->student?->user?->name ?? ('طالب #' . $d->student_id),
                'username' => $d->student?->user?->username ?? '—',
                'grade_name' => $d->invoice?->enrollment?->division?->grade?->name ?? '—',
                'division_name' => $d->invoice?->enrollment?->division?->name ?? '—',
                'invoice_id' => $d->invoice_id,
                'invoice_number' => $d->invoice?->invoice_number ?? '—',
                'invoice_net_total' => round((float) ($d->invoice?->net_total ?? 0), 2),
                'rule_name' => $ruleLabel,
                'title' => $d->title,
                'type' => $d->type,
                'value' => round((float) $d->value, 2),
                'calculated_amount' => $amount,
                'status' => $d->status,
                'requested_by_name' => $d->requestedBy?->name ?? '—',
                'approved_by_name' => $d->approvedBy?->name ?? '—',
                'reason' => $d->reason ?? '',
                'rejection_reason' => $d->rejection_reason ?? '',
                'date' => ($d->approved_at ?? $d->created_at)?->toDateString() ?? '—',
                'approved_at' => $d->approved_at?->format('Y-m-d H:i') ?? null,
            ];
        })->values()->all();

        $byRule = collect($byRuleMap)
            ->map(function ($r) use ($approvedAmount) {
                $r['share_percent'] = $approvedAmount > 0
                    ? round(($r['approved_amount'] / $approvedAmount) * 100, 1)
                    : 0.0;
                return $r;
            })
            ->sortByDesc('approved_amount')
            ->values()
            ->all();

        $studentsCount = count($approvedStudentIds);

        return [
            'totals' => [
                'total_count' => count($rows),
                'approved_count' => $approvedCount,
                'pending_count' => $pendingCount,
                'rejected_count' => $rejectedCount,
                'approved_amount' => $approvedAmount,
                'pending_amount' => $pendingAmount,
                'rejected_amount' => $rejectedAmount,
                'students_count' => $studentsCount,
                'avg_approved_amount' => $approvedCount > 0 ? round($approvedAmount / $approvedCount, 2) : 0.0,
            ],
            'by_rule' => $byRule,
            'rows' => $rows,
        ];
    }

    private function queryFilteredDiscounts(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $status = null,
        ?int $discountRuleId = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $type = null
    ) {
        return \App\Models\StudentDiscount::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'invoice:id,invoice_number,academic_year_id,enrollment_id,subtotal,discount_total,net_total,status',
                'invoice.enrollment.division.grade:id,name',
                'invoice.items.feeType:id,name,is_discountable',
                'discountRule:id,name,code,type,value,max_amount,applicable_fee_type_ids,rule_kind',
                'requestedBy:id,name',
                'approvedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($type !== null && in_array($type, ['fixed', 'percentage'], true), fn ($q) => $q->where('type', $type))
            ->when($academicYearId !== null, function ($q) use ($academicYearId) {
                $q->whereHas('invoice', fn ($iq) => $iq->withoutGlobalScope('branch_isolation')->where('academic_year_id', $academicYearId));
            })
            ->when($gradeId !== null, function ($q) use ($gradeId) {
                $q->whereHas('invoice.enrollment.division', fn ($dq) => $dq->withoutGlobalScope('branch_isolation')->where('grade_id', $gradeId));
            })
            ->when($divisionId !== null, function ($q) use ($divisionId) {
                $q->whereHas('invoice.enrollment', fn ($eq) => $eq->withoutGlobalScope('branch_isolation')->where('division_id', $divisionId));
            })
            ->when($status !== null && in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->when($discountRuleId !== null, fn ($q) => $q->where('discount_rule_id', $discountRuleId))
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereRaw('DATE(COALESCE(approved_at, created_at)) >= ?', [$fromDate]))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereRaw('DATE(COALESCE(approved_at, created_at)) <= ?', [$toDate]))
            ->orderByDesc('id')
            ->get();
    }

    private function computeDiscountableBase(\App\Models\StudentDiscount $d): float
    {
        $invoice = $d->invoice;
        if (!$invoice) {
            return 0.0;
        }

        $items = $invoice->items ?? collect();
        if ($items->isEmpty()) {
            return round((float) $invoice->subtotal, 2);
        }

        $applicableIds = $d->discountRule?->applicable_fee_type_ids;
        if (is_array($applicableIds) && !empty($applicableIds)) {
            $idSet = array_map('intval', $applicableIds);
            $sum = (float) $items
                ->filter(fn ($it) => $it->fee_type_id !== null && in_array((int) $it->fee_type_id, $idSet, true))
                ->sum(fn ($it) => (float) $it->line_total);
            return round($sum, 2);
        }

        $sum = (float) $items
            ->filter(fn ($it) => $it->feeType === null || $it->feeType->is_discountable !== false)
            ->sum(fn ($it) => (float) $it->line_total);

        return $sum > 0 ? round($sum, 2) : round((float) $invoice->subtotal, 2);
    }

    public function getDiscountsSummaryReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $status = null,
        ?int $discountRuleId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $discounts = $this->queryFilteredDiscounts(
            $branchId,
            $academicYearId,
            $gradeId,
            $divisionId,
            $status,
            $discountRuleId,
            $fromDate,
            $toDate
        );

        $byGradeMap = [];
        $byStudentMap = [];
        $seenInvoices = [];

        $fixedTotal = 0.0;
        $percentageTotal = 0.0;
        $grossTotal = 0.0;

        foreach ($discounts as $d) {
            $amount = round((float) $d->calculated_amount, 2);
            $isFixed = $d->type === 'fixed';
            $gradeName = $d->invoice?->enrollment?->division?->grade?->name ?? 'غير محدد';
            $divisionName = $d->invoice?->enrollment?->division?->name ?? '—';
            $invId = $d->invoice_id;
            $invSubtotal = round((float) ($d->invoice?->subtotal ?? 0), 2);

            if ($isFixed) {
                $fixedTotal = round($fixedTotal + $amount, 2);
            } else {
                $percentageTotal = round($percentageTotal + $amount, 2);
            }

            if ($invId && !isset($seenInvoices[$invId])) {
                $seenInvoices[$invId] = true;
                $grossTotal = round($grossTotal + $invSubtotal, 2);
            }

            if (!isset($byGradeMap[$gradeName])) {
                $byGradeMap[$gradeName] = [
                    'grade_name' => $gradeName,
                    'student_ids' => [],
                    'discounts_count' => 0,
                    'fixed_total' => 0.0,
                    'percentage_total' => 0.0,
                    'total_discounts' => 0.0,
                ];
            }
            $byGradeMap[$gradeName]['student_ids'][$d->student_id] = true;
            $byGradeMap[$gradeName]['discounts_count']++;
            if ($isFixed) {
                $byGradeMap[$gradeName]['fixed_total'] = round($byGradeMap[$gradeName]['fixed_total'] + $amount, 2);
            } else {
                $byGradeMap[$gradeName]['percentage_total'] = round($byGradeMap[$gradeName]['percentage_total'] + $amount, 2);
            }
            $byGradeMap[$gradeName]['total_discounts'] = round($byGradeMap[$gradeName]['total_discounts'] + $amount, 2);

            if (!isset($byStudentMap[$d->student_id])) {
                $byStudentMap[$d->student_id] = [
                    'student_id' => $d->student_id,
                    'student_name' => $d->student?->user?->name ?? ('طالب #' . $d->student_id),
                    'username' => $d->student?->user?->username ?? '—',
                    'grade_name' => $gradeName,
                    'division_name' => $divisionName,
                    'invoice_ids' => [],
                    'gross_total' => 0.0,
                    'fixed_total' => 0.0,
                    'percentage_total' => 0.0,
                    'total_discounts' => 0.0,
                    'discounts_count' => 0,
                ];
            }
            if ($invId && !isset($byStudentMap[$d->student_id]['invoice_ids'][$invId])) {
                $byStudentMap[$d->student_id]['invoice_ids'][$invId] = true;
                $byStudentMap[$d->student_id]['gross_total'] = round($byStudentMap[$d->student_id]['gross_total'] + $invSubtotal, 2);
            }
            $byStudentMap[$d->student_id]['discounts_count']++;
            if ($isFixed) {
                $byStudentMap[$d->student_id]['fixed_total'] = round($byStudentMap[$d->student_id]['fixed_total'] + $amount, 2);
            } else {
                $byStudentMap[$d->student_id]['percentage_total'] = round($byStudentMap[$d->student_id]['percentage_total'] + $amount, 2);
            }
            $byStudentMap[$d->student_id]['total_discounts'] = round($byStudentMap[$d->student_id]['total_discounts'] + $amount, 2);
        }

        $totalDiscounts = round($fixedTotal + $percentageTotal, 2);

        $byGrade = collect($byGradeMap)
            ->map(fn ($g) => [
                'grade_name' => $g['grade_name'],
                'students_count' => count($g['student_ids']),
                'discounts_count' => $g['discounts_count'],
                'fixed_total' => $g['fixed_total'],
                'percentage_total' => $g['percentage_total'],
                'total_discounts' => $g['total_discounts'],
            ])
            ->sortByDesc('total_discounts')
            ->values()
            ->all();

        $students = collect($byStudentMap)
            ->map(function ($s) {
                $net = max(0.0, round($s['gross_total'] - $s['total_discounts'], 2));
                $effPct = $s['gross_total'] > 0 ? round(($s['total_discounts'] / $s['gross_total']) * 100, 1) : 0.0;
                return [
                    'student_id' => $s['student_id'],
                    'student_name' => $s['student_name'],
                    'username' => $s['username'],
                    'grade_name' => $s['grade_name'],
                    'division_name' => $s['division_name'],
                    'gross_total' => $s['gross_total'],
                    'fixed_total' => $s['fixed_total'],
                    'percentage_total' => $s['percentage_total'],
                    'total_discounts' => $s['total_discounts'],
                    'effective_percent' => $effPct,
                    'net_total' => $net,
                    'discounts_count' => $s['discounts_count'],
                ];
            })
            ->sortByDesc('total_discounts')
            ->values()
            ->all();

        return [
            'totals' => [
                'students_count' => count($students),
                'discounts_count' => $discounts->count(),
                'gross_total' => $grossTotal,
                'fixed_total' => $fixedTotal,
                'percentage_total' => $percentageTotal,
                'total_discounts' => $totalDiscounts,
                'net_total' => max(0.0, round($grossTotal - $totalDiscounts, 2)),
                'effective_percent' => $grossTotal > 0 ? round(($totalDiscounts / $grossTotal) * 100, 1) : 0.0,
            ],
            'by_grade' => $byGrade,
            'students' => $students,
        ];
    }

    public function getFixedDiscountsDetailedReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $status = null,
        ?int $discountRuleId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $discounts = $this->queryFilteredDiscounts(
            $branchId,
            $academicYearId,
            $gradeId,
            $divisionId,
            $status,
            $discountRuleId,
            $fromDate,
            $toDate,
            'fixed'
        );

        $approvedCount = 0;
        $pendingCount = 0;
        $rejectedCount = 0;
        $approvedAmount = 0.0;
        $pendingAmount = 0.0;
        $studentIds = [];

        $rows = $discounts->map(function ($d) use (
            &$approvedCount,
            &$pendingCount,
            &$rejectedCount,
            &$approvedAmount,
            &$pendingAmount,
            &$studentIds
        ) {
            $amount = round((float) $d->calculated_amount, 2);
            $invSubtotal = round((float) ($d->invoice?->subtotal ?? 0), 2);
            $effPct = $invSubtotal > 0 ? round(($amount / $invSubtotal) * 100, 1) : 0.0;
            $studentIds[$d->student_id] = true;

            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $approvedCount++;
                $approvedAmount = round($approvedAmount + $amount, 2);
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                $pendingCount++;
                $pendingAmount = round($pendingAmount + $amount, 2);
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_REJECTED) {
                $rejectedCount++;
            }

            return [
                'id' => $d->id,
                'student_id' => $d->student_id,
                'student_name' => $d->student?->user?->name ?? ('طالب #' . $d->student_id),
                'username' => $d->student?->user?->username ?? '—',
                'grade_name' => $d->invoice?->enrollment?->division?->grade?->name ?? '—',
                'division_name' => $d->invoice?->enrollment?->division?->name ?? '—',
                'invoice_number' => $d->invoice?->invoice_number ?? '—',
                'invoice_subtotal' => $invSubtotal,
                'rule_name' => $d->discountRule?->name ?: ($d->title ?: 'مبلغ مقطوع يدوي'),
                'title' => $d->title,
                'fixed_amount' => $amount,
                'effective_percent' => $effPct,
                'status' => $d->status,
                'requested_by_name' => $d->requestedBy?->name ?? '—',
                'approved_by_name' => $d->approvedBy?->name ?? '—',
                'reason' => $d->reason ?? '',
                'rejection_reason' => $d->rejection_reason ?? '',
                'date' => ($d->approved_at ?? $d->created_at)?->toDateString() ?? '—',
            ];
        })->values()->all();

        return [
            'totals' => [
                'total_count' => count($rows),
                'approved_count' => $approvedCount,
                'pending_count' => $pendingCount,
                'rejected_count' => $rejectedCount,
                'approved_amount' => $approvedAmount,
                'pending_amount' => $pendingAmount,
                'students_count' => count($studentIds),
                'avg_amount' => $approvedCount > 0 ? round($approvedAmount / $approvedCount, 2) : 0.0,
            ],
            'rows' => $rows,
        ];
    }

    public function getPercentageDiscountsDetailedReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $status = null,
        ?int $discountRuleId = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?float $percentFilter = null
    ): array {
        $allPercentage = $this->queryFilteredDiscounts(
            $branchId,
            $academicYearId,
            $gradeId,
            $divisionId,
            $status,
            $discountRuleId,
            $fromDate,
            $toDate,
            'percentage'
        );

        $availablePercents = $allPercentage
            ->map(fn ($d) => round((float) $d->value, 2))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $discounts = $percentFilter !== null
            ? $allPercentage->filter(fn ($d) => abs((float) $d->value - $percentFilter) < 0.01)->values()
            : $allPercentage;

        $tiersMap = [];
        $approvedCount = 0;
        $pendingCount = 0;
        $approvedAmount = 0.0;
        $studentIds = [];
        $percentSum = 0.0;

        $rows = $discounts->map(function ($d) use (
            &$tiersMap,
            &$approvedCount,
            &$pendingCount,
            &$approvedAmount,
            &$studentIds,
            &$percentSum
        ) {
            $pctVal = round((float) $d->value, 2);
            $amount = round((float) $d->calculated_amount, 2);
            $base = $this->computeDiscountableBase($d);
            $cap = $d->discountRule?->max_amount !== null ? round((float) $d->discountRule->max_amount, 2) : null;
            $studentIds[$d->student_id] = true;
            $percentSum += $pctVal;

            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $approvedCount++;
                $approvedAmount = round($approvedAmount + $amount, 2);
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                $pendingCount++;
            }

            $key = (string) $pctVal;
            if (!isset($tiersMap[$key])) {
                $tiersMap[$key] = [
                    'percent' => $pctVal,
                    'count' => 0,
                    'approved_count' => 0,
                    'approved_amount' => 0.0,
                    'student_ids' => [],
                ];
            }
            $tiersMap[$key]['count']++;
            $tiersMap[$key]['student_ids'][$d->student_id] = true;
            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $tiersMap[$key]['approved_count']++;
                $tiersMap[$key]['approved_amount'] = round($tiersMap[$key]['approved_amount'] + $amount, 2);
            }

            return [
                'id' => $d->id,
                'student_id' => $d->student_id,
                'student_name' => $d->student?->user?->name ?? ('طالب #' . $d->student_id),
                'username' => $d->student?->user?->username ?? '—',
                'grade_name' => $d->invoice?->enrollment?->division?->grade?->name ?? '—',
                'division_name' => $d->invoice?->enrollment?->division?->name ?? '—',
                'invoice_number' => $d->invoice?->invoice_number ?? '—',
                'base_amount' => $base,
                'percent' => $pctVal,
                'calculated_amount' => $amount,
                'max_cap' => $cap,
                'invoice_net_total' => round((float) ($d->invoice?->net_total ?? 0), 2),
                'rule_name' => $d->discountRule?->name ?: ($d->title ?: 'خصم نسبي'),
                'title' => $d->title,
                'status' => $d->status,
                'approved_by_name' => $d->approvedBy?->name ?? '—',
                'reason' => $d->reason ?? '',
                'date' => ($d->approved_at ?? $d->created_at)?->toDateString() ?? '—',
            ];
        })->values()->all();

        $tiers = collect($tiersMap)
            ->map(fn ($t) => [
                'percent' => $t['percent'],
                'count' => $t['count'],
                'approved_count' => $t['approved_count'],
                'approved_amount' => $t['approved_amount'],
                'students_count' => count($t['student_ids']),
                'share_percent' => $approvedAmount > 0 ? round(($t['approved_amount'] / $approvedAmount) * 100, 1) : 0.0,
            ])
            ->sortBy('percent')
            ->values()
            ->all();

        return [
            'totals' => [
                'total_count' => count($rows),
                'approved_count' => $approvedCount,
                'pending_count' => $pendingCount,
                'approved_amount' => $approvedAmount,
                'students_count' => count($studentIds),
                'avg_percent' => count($rows) > 0 ? round($percentSum / count($rows), 1) : 0.0,
            ],
            'tiers' => $tiers,
            'available_percents' => $availablePercents,
            'rows' => $rows,
        ];
    }

    public function getPercentageDiscountVariancesReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $status = null,
        ?int $discountRuleId = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        bool $onlyVariances = true
    ): array {
        $discounts = $this->queryFilteredDiscounts(
            $branchId,
            $academicYearId,
            $gradeId,
            $divisionId,
            $status,
            $discountRuleId,
            $fromDate,
            $toDate,
            'percentage'
        );

        $checkedCount = 0;
        $variancesCount = 0;
        $overCount = 0;
        $underCount = 0;
        $capCount = 0;
        $rateMismatchCount = 0;
        $totalExpected = 0.0;
        $totalActual = 0.0;
        $absVarianceTotal = 0.0;
        $rows = [];

        foreach ($discounts as $d) {
            $checkedCount++;
            $base = $this->computeDiscountableBase($d);
            $appliedRate = round((float) $d->value, 2);
            $rawExpected = round($base * ($appliedRate / 100.0), 2);
            $cap = $d->discountRule?->max_amount !== null ? round((float) $d->discountRule->max_amount, 2) : null;
            $cappedExpected = $cap !== null ? min($rawExpected, $cap) : $rawExpected;
            $actual = round((float) $d->calculated_amount, 2);
            $variance = round($actual - $rawExpected, 2);

            $ruleRate = ($d->discountRule && $d->discountRule->type === 'percentage')
                ? round((float) $d->discountRule->value, 2)
                : null;
            $rateMismatch = $ruleRate !== null && abs($appliedRate - $ruleRate) >= 0.01;
            $hasAmountVariance = abs($variance) >= 0.01;
            $hasVariance = $hasAmountVariance || $rateMismatch;

            if ($rateMismatch && !$hasAmountVariance) {
                $varianceType = 'rate_mismatch';
                $varianceLabel = 'اختلاف النسبة عن القاعدة القياسية';
            } elseif ($cap !== null && $rawExpected > $cap && abs($actual - $cappedExpected) < 0.01) {
                $varianceType = 'cap_applied';
                $varianceLabel = 'مقيّد بسقف القاعدة';
                $capCount++;
            } elseif ($hasAmountVariance) {
                if ($rateMismatch) {
                    $varianceType = 'rate_and_amount';
                    $varianceLabel = 'اختلاف نسبة وفارق مبلغ';
                } elseif ($actual > $rawExpected) {
                    $varianceType = 'over_discounted';
                    $varianceLabel = 'خصم أعلى من المتوقع (تغيّر وعاء الفاتورة/يدوي)';
                } else {
                    $varianceType = 'under_discounted';
                    $varianceLabel = 'خصم أقل من المتوقع (تغيّر وعاء الفاتورة/تقريب)';
                }
            } else {
                $varianceType = 'none';
                $varianceLabel = 'مطابق';
            }

            if ($rateMismatch) {
                $rateMismatchCount++;
            }
            if ($hasVariance) {
                $variancesCount++;
                if ($variance > 0) {
                    $overCount++;
                } elseif ($variance < 0) {
                    $underCount++;
                }
            }

            $totalExpected = round($totalExpected + $rawExpected, 2);
            $totalActual = round($totalActual + $actual, 2);
            $absVarianceTotal = round($absVarianceTotal + abs($variance), 2);

            if ($onlyVariances && !$hasVariance) {
                continue;
            }

            $rows[] = [
                'id' => $d->id,
                'student_id' => $d->student_id,
                'student_name' => $d->student?->user?->name ?? ('طالب #' . $d->student_id),
                'username' => $d->student?->user?->username ?? '—',
                'grade_name' => $d->invoice?->enrollment?->division?->grade?->name ?? '—',
                'division_name' => $d->invoice?->enrollment?->division?->name ?? '—',
                'invoice_number' => $d->invoice?->invoice_number ?? '—',
                'rule_name' => $d->discountRule?->name ?: ($d->title ?: 'خصم نسبي'),
                'base_amount' => $base,
                'applied_rate' => $appliedRate,
                'rule_rate' => $ruleRate,
                'max_cap' => $cap,
                'expected_amount' => $rawExpected,
                'actual_amount' => $actual,
                'variance_amount' => $variance,
                'variance_type' => $varianceType,
                'variance_label' => $varianceLabel,
                'has_variance' => $hasVariance,
                'status' => $d->status,
                'approved_by_name' => $d->approvedBy?->name ?? '—',
                'date' => ($d->approved_at ?? $d->created_at)?->toDateString() ?? '—',
            ];
        }

        return [
            'totals' => [
                'checked_count' => $checkedCount,
                'variances_count' => $variancesCount,
                'over_count' => $overCount,
                'under_count' => $underCount,
                'cap_count' => $capCount,
                'rate_mismatch_count' => $rateMismatchCount,
                'total_expected' => $totalExpected,
                'total_actual' => $totalActual,
                'net_variance' => round($totalActual - $totalExpected, 2),
                'abs_variance_total' => $absVarianceTotal,
            ],
            'rows' => $rows,
        ];
    }

    public function getDiscountsDigestSummaryReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $invoicesQuery = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, fn ($q) => $q->whereHas('enrollment.division', fn ($dq) => $dq->withoutGlobalScope('branch_isolation')->where('grade_id', $gradeId)))
            ->when($divisionId !== null, fn ($q) => $q->whereHas('enrollment', fn ($eq) => $eq->withoutGlobalScope('branch_isolation')->where('division_id', $divisionId)));

        $branchGrossTotal = round((float) (clone $invoicesQuery)->sum('subtotal'), 2);
        $billedStudentsCount = (int) (clone $invoicesQuery)->distinct('student_id')->count('student_id');

        $discounts = $this->queryFilteredDiscounts(
            $branchId,
            $academicYearId,
            $gradeId,
            $divisionId,
            null,
            null,
            $fromDate,
            $toDate
        );

        $kindLabels = [
            'sibling' => 'خصم الإخوة',
            'merit' => 'التفوق الدراسي',
            'staff_child' => 'أبناء الموظفين',
            'early_payment' => 'السداد المبكر',
            'manual' => 'خصم يدوي / خاص',
        ];

        $byKindMap = [];
        $byStatusTypeMap = [
            'approved' => ['status' => 'approved', 'fixed_count' => 0, 'fixed_amount' => 0.0, 'percentage_count' => 0, 'percentage_amount' => 0.0, 'total_count' => 0, 'total_amount' => 0.0],
            'pending' => ['status' => 'pending', 'fixed_count' => 0, 'fixed_amount' => 0.0, 'percentage_count' => 0, 'percentage_amount' => 0.0, 'total_count' => 0, 'total_amount' => 0.0],
            'rejected' => ['status' => 'rejected', 'fixed_count' => 0, 'fixed_amount' => 0.0, 'percentage_count' => 0, 'percentage_amount' => 0.0, 'total_count' => 0, 'total_amount' => 0.0],
        ];
        $approvedStudentIds = [];
        $approvedTotal = 0.0;
        $pendingTotal = 0.0;
        $rejectedTotal = 0.0;

        foreach ($discounts as $d) {
            $amount = round((float) $d->calculated_amount, 2);
            $isFixed = $d->type === 'fixed';
            $kindKey = $d->discountRule?->rule_kind ?: 'manual';
            if (!isset($kindLabels[$kindKey])) {
                $kindKey = 'manual';
            }

            if (!isset($byKindMap[$kindKey])) {
                $byKindMap[$kindKey] = [
                    'kind_key' => $kindKey,
                    'kind_label' => $kindLabels[$kindKey],
                    'student_ids' => [],
                    'discounts_count' => 0,
                    'fixed_amount' => 0.0,
                    'percentage_amount' => 0.0,
                    'approved_amount' => 0.0,
                    'pending_amount' => 0.0,
                    'rejected_amount' => 0.0,
                ];
            }

            $byKindMap[$kindKey]['discounts_count']++;
            $byKindMap[$kindKey]['student_ids'][$d->student_id] = true;

            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $approvedTotal = round($approvedTotal + $amount, 2);
                $approvedStudentIds[$d->student_id] = true;
                $byKindMap[$kindKey]['approved_amount'] = round($byKindMap[$kindKey]['approved_amount'] + $amount, 2);
                if ($isFixed) {
                    $byKindMap[$kindKey]['fixed_amount'] = round($byKindMap[$kindKey]['fixed_amount'] + $amount, 2);
                } else {
                    $byKindMap[$kindKey]['percentage_amount'] = round($byKindMap[$kindKey]['percentage_amount'] + $amount, 2);
                }
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                $pendingTotal = round($pendingTotal + $amount, 2);
                $byKindMap[$kindKey]['pending_amount'] = round($byKindMap[$kindKey]['pending_amount'] + $amount, 2);
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_REJECTED) {
                $rejectedTotal = round($rejectedTotal + $amount, 2);
                $byKindMap[$kindKey]['rejected_amount'] = round($byKindMap[$kindKey]['rejected_amount'] + $amount, 2);
            }

            $stKey = isset($byStatusTypeMap[$d->status]) ? $d->status : 'pending';
            $byStatusTypeMap[$stKey]['total_count']++;
            $byStatusTypeMap[$stKey]['total_amount'] = round($byStatusTypeMap[$stKey]['total_amount'] + $amount, 2);
            if ($isFixed) {
                $byStatusTypeMap[$stKey]['fixed_count']++;
                $byStatusTypeMap[$stKey]['fixed_amount'] = round($byStatusTypeMap[$stKey]['fixed_amount'] + $amount, 2);
            } else {
                $byStatusTypeMap[$stKey]['percentage_count']++;
                $byStatusTypeMap[$stKey]['percentage_amount'] = round($byStatusTypeMap[$stKey]['percentage_amount'] + $amount, 2);
            }
        }

        $byKind = collect($byKindMap)
            ->map(fn ($k) => [
                'kind_key' => $k['kind_key'],
                'kind_label' => $k['kind_label'],
                'students_count' => count($k['student_ids']),
                'discounts_count' => $k['discounts_count'],
                'fixed_amount' => $k['fixed_amount'],
                'percentage_amount' => $k['percentage_amount'],
                'approved_amount' => $k['approved_amount'],
                'pending_amount' => $k['pending_amount'],
                'rejected_amount' => $k['rejected_amount'],
                'share_percent' => $approvedTotal > 0 ? round(($k['approved_amount'] / $approvedTotal) * 100, 1) : 0.0,
            ])
            ->sortByDesc('approved_amount')
            ->values()
            ->all();

        $discountedCount = count($approvedStudentIds);

        return [
            'totals' => [
                'branch_gross_total' => $branchGrossTotal,
                'billed_students_count' => $billedStudentsCount,
                'discounted_students_count' => $discountedCount,
                'coverage_percent' => $billedStudentsCount > 0 ? round(($discountedCount / $billedStudentsCount) * 100, 1) : 0.0,
                'approved_total' => $approvedTotal,
                'pending_total' => $pendingTotal,
                'rejected_total' => $rejectedTotal,
                'discount_of_gross_percent' => $branchGrossTotal > 0 ? round(($approvedTotal / $branchGrossTotal) * 100, 1) : 0.0,
                'total_count' => $discounts->count(),
            ],
            'by_kind' => $byKind,
            'by_status_type' => array_values($byStatusTypeMap),
        ];
    }

    public function getDiscountsDigestDetailedReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['enrollment.division.grade:id,name'])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, fn ($q) => $q->whereHas('enrollment.division', fn ($dq) => $dq->withoutGlobalScope('branch_isolation')->where('grade_id', $gradeId)))
            ->when($divisionId !== null, fn ($q) => $q->whereHas('enrollment', fn ($eq) => $eq->withoutGlobalScope('branch_isolation')->where('division_id', $divisionId)))
            ->get();

        $byDivisionMap = [];
        $allBilledStudents = [];
        $totalGross = 0.0;

        foreach ($invoices as $inv) {
            $gName = $inv->enrollment?->division?->grade?->name ?? 'غير محدد';
            $dName = $inv->enrollment?->division?->name ?? '—';
            $key = $gName . '||' . $dName;
            $sub = round((float) $inv->subtotal, 2);
            $totalGross = round($totalGross + $sub, 2);
            $allBilledStudents[$inv->student_id] = true;

            if (!isset($byDivisionMap[$key])) {
                $byDivisionMap[$key] = [
                    'grade_name' => $gName,
                    'division_name' => $dName,
                    'billed_student_ids' => [],
                    'discounted_student_ids' => [],
                    'gross_billed' => 0.0,
                    'fixed_approved' => 0.0,
                    'percentage_approved' => 0.0,
                    'approved_total' => 0.0,
                    'pending_total' => 0.0,
                ];
            }
            $byDivisionMap[$key]['billed_student_ids'][$inv->student_id] = true;
            $byDivisionMap[$key]['gross_billed'] = round($byDivisionMap[$key]['gross_billed'] + $sub, 2);
        }

        $discounts = $this->queryFilteredDiscounts(
            $branchId,
            $academicYearId,
            $gradeId,
            $divisionId,
            null,
            null,
            $fromDate,
            $toDate
        );

        $byRuleGradeMap = [];
        $allDiscountedStudents = [];
        $totalFixedApproved = 0.0;
        $totalPctApproved = 0.0;
        $totalPending = 0.0;

        foreach ($discounts as $d) {
            $gName = $d->invoice?->enrollment?->division?->grade?->name ?? 'غير محدد';
            $dName = $d->invoice?->enrollment?->division?->name ?? '—';
            $divKey = $gName . '||' . $dName;
            $ruleLabel = $d->discountRule?->name ?: ($d->title ?: 'خصم يدوي');
            $rgKey = $ruleLabel . '||' . $gName;
            $amount = round((float) $d->calculated_amount, 2);
            $isFixed = $d->type === 'fixed';

            if (!isset($byDivisionMap[$divKey])) {
                $byDivisionMap[$divKey] = [
                    'grade_name' => $gName,
                    'division_name' => $dName,
                    'billed_student_ids' => [],
                    'discounted_student_ids' => [],
                    'gross_billed' => 0.0,
                    'fixed_approved' => 0.0,
                    'percentage_approved' => 0.0,
                    'approved_total' => 0.0,
                    'pending_total' => 0.0,
                ];
            }

            if (!isset($byRuleGradeMap[$rgKey])) {
                $byRuleGradeMap[$rgKey] = [
                    'rule_name' => $ruleLabel,
                    'grade_name' => $gName,
                    'student_ids' => [],
                    'discounts_count' => 0,
                    'approved_amount' => 0.0,
                    'pending_amount' => 0.0,
                ];
            }
            $byRuleGradeMap[$rgKey]['student_ids'][$d->student_id] = true;
            $byRuleGradeMap[$rgKey]['discounts_count']++;

            if ($d->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                $allDiscountedStudents[$d->student_id] = true;
                $byDivisionMap[$divKey]['discounted_student_ids'][$d->student_id] = true;
                $byDivisionMap[$divKey]['approved_total'] = round($byDivisionMap[$divKey]['approved_total'] + $amount, 2);
                $byRuleGradeMap[$rgKey]['approved_amount'] = round($byRuleGradeMap[$rgKey]['approved_amount'] + $amount, 2);
                if ($isFixed) {
                    $byDivisionMap[$divKey]['fixed_approved'] = round($byDivisionMap[$divKey]['fixed_approved'] + $amount, 2);
                    $totalFixedApproved = round($totalFixedApproved + $amount, 2);
                } else {
                    $byDivisionMap[$divKey]['percentage_approved'] = round($byDivisionMap[$divKey]['percentage_approved'] + $amount, 2);
                    $totalPctApproved = round($totalPctApproved + $amount, 2);
                }
            } elseif ($d->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                $byDivisionMap[$divKey]['pending_total'] = round($byDivisionMap[$divKey]['pending_total'] + $amount, 2);
                $byRuleGradeMap[$rgKey]['pending_amount'] = round($byRuleGradeMap[$rgKey]['pending_amount'] + $amount, 2);
                $totalPending = round($totalPending + $amount, 2);
            }
        }

        $byDivision = collect($byDivisionMap)
            ->map(function ($row) {
                $billed = count($row['billed_student_ids']);
                $disc = count($row['discounted_student_ids']);
                $net = max(0.0, round($row['gross_billed'] - $row['approved_total'], 2));
                return [
                    'grade_name' => $row['grade_name'],
                    'division_name' => $row['division_name'],
                    'billed_students_count' => $billed,
                    'discounted_students_count' => $disc,
                    'coverage_percent' => $billed > 0 ? round(($disc / $billed) * 100, 1) : 0.0,
                    'gross_billed' => $row['gross_billed'],
                    'fixed_approved' => $row['fixed_approved'],
                    'percentage_approved' => $row['percentage_approved'],
                    'approved_total' => $row['approved_total'],
                    'pending_total' => $row['pending_total'],
                    'net_after_discounts' => $net,
                    'effective_percent' => $row['gross_billed'] > 0 ? round(($row['approved_total'] / $row['gross_billed']) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('approved_total')
            ->values()
            ->all();

        $byRuleGrade = collect($byRuleGradeMap)
            ->map(fn ($r) => [
                'rule_name' => $r['rule_name'],
                'grade_name' => $r['grade_name'],
                'students_count' => count($r['student_ids']),
                'discounts_count' => $r['discounts_count'],
                'approved_amount' => $r['approved_amount'],
                'pending_amount' => $r['pending_amount'],
            ])
            ->sortByDesc('approved_amount')
            ->values()
            ->all();

        $totalApproved = round($totalFixedApproved + $totalPctApproved, 2);
        $billedCount = count($allBilledStudents);
        $discCount = count($allDiscountedStudents);

        return [
            'totals' => [
                'divisions_count' => count($byDivision),
                'billed_students_count' => $billedCount,
                'discounted_students_count' => $discCount,
                'coverage_percent' => $billedCount > 0 ? round(($discCount / $billedCount) * 100, 1) : 0.0,
                'gross_billed' => $totalGross,
                'fixed_approved' => $totalFixedApproved,
                'percentage_approved' => $totalPctApproved,
                'approved_total' => $totalApproved,
                'pending_total' => $totalPending,
                'net_after_discounts' => max(0.0, round($totalGross - $totalApproved, 2)),
                'effective_percent' => $totalGross > 0 ? round(($totalApproved / $totalGross) * 100, 1) : 0.0,
            ],
            'by_division' => $byDivision,
            'by_rule_grade' => $byRuleGrade,
        ];
    }

    public function getStudentsWithoutDiscountsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        bool $excludePending = false
    ): array {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'enrollment.division.grade:id,name',
            ])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($gradeId !== null, fn ($q) => $q->whereHas('enrollment.division', fn ($dq) => $dq->withoutGlobalScope('branch_isolation')->where('grade_id', $gradeId)))
            ->when($divisionId !== null, fn ($q) => $q->whereHas('enrollment', fn ($eq) => $eq->withoutGlobalScope('branch_isolation')->where('division_id', $divisionId)))
            ->get();

        $invoiceIds = $invoices->pluck('id')->all();
        $approvedStudentIds = [];
        $pendingStudentIds = [];

        if (!empty($invoiceIds)) {
            $discRows = \App\Models\StudentDiscount::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereIn('invoice_id', $invoiceIds)
                ->whereIn('status', [\App\Models\StudentDiscount::STATUS_APPROVED, \App\Models\StudentDiscount::STATUS_PENDING])
                ->select('student_id', 'status')
                ->get();

            foreach ($discRows as $dr) {
                if ($dr->status === \App\Models\StudentDiscount::STATUS_APPROVED) {
                    $approvedStudentIds[$dr->student_id] = true;
                } elseif ($dr->status === \App\Models\StudentDiscount::STATUS_PENDING) {
                    $pendingStudentIds[$dr->student_id] = true;
                }
            }
        }

        $grouped = [];
        $allBilledIds = [];
        $pendingOnlyCount = 0;

        foreach ($invoices as $inv) {
            $sid = $inv->student_id;
            $allBilledIds[$sid] = true;

            if (isset($approvedStudentIds[$sid])) {
                continue;
            }
            $hasPending = isset($pendingStudentIds[$sid]);
            if ($excludePending && $hasPending) {
                continue;
            }

            if (!isset($grouped[$sid])) {
                $parent = $inv->student?->parents?->first();
                if ($hasPending) {
                    $pendingOnlyCount++;
                }
                $grouped[$sid] = [
                    'student_id' => $sid,
                    'student_name' => $inv->student?->user?->name ?? ('طالب #' . $sid),
                    'username' => $inv->student?->user?->username ?? '—',
                    'grade_name' => $inv->enrollment?->division?->grade?->name ?? '—',
                    'division_name' => $inv->enrollment?->division?->name ?? '—',
                    'parent_name' => $parent?->name ?? '—',
                    'parent_phone' => $parent?->phone ?? '',
                    'invoices_count' => 0,
                    'invoice_numbers' => [],
                    'gross_total' => 0.0,
                    'paid_total' => 0.0,
                    'remaining_balance' => 0.0,
                    'has_pending_discount' => $hasPending,
                ];
            }

            $grouped[$sid]['invoices_count']++;
            $grouped[$sid]['invoice_numbers'][] = $inv->invoice_number;
            $grouped[$sid]['gross_total'] = round($grouped[$sid]['gross_total'] + (float) $inv->subtotal, 2);
            $grouped[$sid]['paid_total'] = round($grouped[$sid]['paid_total'] + (float) $inv->paid_total, 2);
            $grouped[$sid]['remaining_balance'] = round($grouped[$sid]['remaining_balance'] + (float) $inv->remaining_balance, 2);
        }

        $rows = collect($grouped)
            ->map(function ($r) {
                $r['invoice_numbers'] = implode(', ', $r['invoice_numbers']);
                return $r;
            })
            ->sortByDesc('remaining_balance')
            ->values()
            ->all();

        $totalBilledStudents = count($allBilledIds);
        $withoutCount = count($rows);

        return [
            'totals' => [
                'total_billed_students' => $totalBilledStudents,
                'without_discounts_count' => $withoutCount,
                'without_discounts_percent' => $totalBilledStudents > 0 ? round(($withoutCount / $totalBilledStudents) * 100, 1) : 0.0,
                'pending_only_count' => $pendingOnlyCount,
                'gross_total' => round((float) collect($rows)->sum('gross_total'), 2),
                'paid_total' => round((float) collect($rows)->sum('paid_total'), 2),
                'remaining_total' => round((float) collect($rows)->sum('remaining_balance'), 2),
            ],
            'rows' => $rows,
        ];
    }

    public function getVoidedAndRefundsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $recordType = null,
        ?string $paymentMethod = null,
        ?int $receivedBy = null
    ): array {
        $type = in_array($recordType, ['voided', 'refund'], true) ? $recordType : 'all';

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'parentUser:id,name',
                'receivedBy:id,name',
                'voidedBy:id,name',
                'academicYear:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($fromDate, fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($receivedBy !== null, fn ($q) => $q->where('received_by', $receivedBy))
            ->when($type === 'voided', fn ($q) => $q->where('status', StudentPayment::STATUS_VOIDED))
            ->when($type === 'refund', fn ($q) => $q->where('direction', StudentPayment::DIRECTION_REFUND))
            ->when($type === 'all', function ($q) {
                $q->where(function ($sub) {
                    $sub->where('status', StudentPayment::STATUS_VOIDED)
                        ->orWhere('direction', StudentPayment::DIRECTION_REFUND);
                });
            })
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $voidedCount = 0;
        $voidedAmount = 0.0;
        $refundCount = 0;
        $refundAmount = 0.0;
        $voidedRefundCount = 0;
        $rows = [];

        foreach ($payments as $p) {
            $amount = round((float) $p->amount, 2);
            $isVoided = $p->status === StudentPayment::STATUS_VOIDED;
            $isRefund = $p->direction === StudentPayment::DIRECTION_REFUND;

            if ($isVoided) {
                $voidedCount++;
                $voidedAmount = round($voidedAmount + $amount, 2);
            }
            if ($isRefund && !$isVoided) {
                $refundCount++;
                $refundAmount = round($refundAmount + $amount, 2);
            }
            if ($isRefund && $isVoided) {
                $voidedRefundCount++;
            }

            $rows[] = [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'student_id' => $p->student_id,
                'student_name' => $p->student?->user?->name ?? '—',
                'student_number' => $p->student?->user?->username ?? '—',
                'parent_name' => $p->parentUser?->name ?? '—',
                'academic_year_name' => $p->academicYear?->name ?? '—',
                'direction' => $p->direction,
                'status' => $p->status,
                'amount' => $amount,
                'payment_method' => $p->payment_method,
                'payment_date' => $p->payment_date?->toDateString() ?? '—',
                'received_by_name' => $p->receivedBy?->name ?? '—',
                'voided_by_name' => $p->voidedBy?->name ?? '—',
                'voided_at' => $p->voided_at?->format('Y-m-d H:i') ?? '—',
                'void_reason' => $p->void_reason ?? '',
                'notes' => $p->notes ?? '',
            ];
        }

        return [
            'summary' => [
                'total_count' => count($rows),
                'voided_count' => $voidedCount,
                'voided_amount' => $voidedAmount,
                'refund_count' => $refundCount,
                'refund_amount' => $refundAmount,
                'voided_refund_count' => $voidedRefundCount,
                'total_impact_amount' => round($voidedAmount + $refundAmount, 2),
            ],
            'rows' => $rows,
        ];
    }

    public function getTransferVouchersReport(
        int $branchId,
        ?int $academicYearId = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?string $transferType = null,
        ?string $status = null,
        ?string $reviewStatus = null
    ): array {
        $type = in_array($transferType, [FinanceTransferVoucher::TYPE_REMAINING_FEES, FinanceTransferVoucher::TYPE_PAID_AMOUNT], true)
            ? $transferType
            : null;
        $st = in_array($status, [FinanceTransferVoucher::STATUS_POSTED, FinanceTransferVoucher::STATUS_REVERSED], true)
            ? $status
            : null;
        $rev = in_array($reviewStatus, [
            FinanceTransferVoucher::REVIEW_UNREVIEWED,
            FinanceTransferVoucher::REVIEW_REVIEWED,
            FinanceTransferVoucher::REVIEW_FLAGGED,
        ], true) ? $reviewStatus : null;

        $vouchers = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
            ->with([
                'sourceStudent.user:id,name,username',
                'targetStudent.user:id,name,username',
                'sourceInvoice:id,invoice_number',
                'targetInvoice:id,invoice_number',
                'sourceAcademicYear:id,name',
                'targetAcademicYear:id,name',
                'creator:id,name',
                'reviewedBy:id,name',
                'reversedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId !== null, function ($q) use ($academicYearId) {
                $q->where(function ($sub) use ($academicYearId) {
                    $sub->where('source_academic_year_id', $academicYearId)
                        ->orWhere('target_academic_year_id', $academicYearId);
                });
            })
            ->when($fromDate, fn ($q) => $q->whereDate('transfer_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('transfer_date', '<=', $toDate))
            ->when($type, fn ($q) => $q->where('transfer_type', $type))
            ->when($st, fn ($q) => $q->where('status', $st))
            ->when($rev, fn ($q) => $q->where('review_status', $rev))
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->get();

        $postedCount = 0;
        $reversedCount = 0;
        $remainingFeesCount = 0;
        $remainingFeesAmount = 0.0;
        $paidAmountCount = 0;
        $paidAmountTotal = 0.0;
        $unreviewedCount = 0;
        $flaggedCount = 0;
        $rows = [];

        foreach ($vouchers as $v) {
            $amount = round((float) $v->amount, 2);
            $isPosted = $v->status === FinanceTransferVoucher::STATUS_POSTED;

            if ($isPosted) {
                $postedCount++;
            } else {
                $reversedCount++;
            }

            if ($v->transfer_type === FinanceTransferVoucher::TYPE_REMAINING_FEES) {
                $remainingFeesCount++;
                if ($isPosted) {
                    $remainingFeesAmount = round($remainingFeesAmount + $amount, 2);
                }
            } else {
                $paidAmountCount++;
                if ($isPosted) {
                    $paidAmountTotal = round($paidAmountTotal + $amount, 2);
                }
            }

            if ($v->review_status === FinanceTransferVoucher::REVIEW_UNREVIEWED) {
                $unreviewedCount++;
            } elseif ($v->review_status === FinanceTransferVoucher::REVIEW_FLAGGED) {
                $flaggedCount++;
            }

            $rows[] = [
                'id' => $v->id,
                'voucher_number' => $v->voucher_number,
                'transfer_type' => $v->transfer_type,
                'transfer_date' => $v->transfer_date?->toDateString() ?? '—',
                'amount' => $amount,
                'status' => $v->status,
                'review_status' => $v->review_status,
                'source_student_id' => $v->source_student_id,
                'source_student_name' => $v->sourceStudent?->user?->name ?? '—',
                'source_student_number' => $v->sourceStudent?->user?->username ?? '—',
                'source_invoice_number' => $v->sourceInvoice?->invoice_number ?? '—',
                'source_academic_year_name' => $v->sourceAcademicYear?->name ?? '—',
                'target_student_id' => $v->target_student_id,
                'target_student_name' => $v->targetStudent?->user?->name ?? '—',
                'target_student_number' => $v->targetStudent?->user?->username ?? '—',
                'target_invoice_number' => $v->targetInvoice?->invoice_number ?? '—',
                'target_academic_year_name' => $v->targetAcademicYear?->name ?? '—',
                'reason' => $v->reason ?? '',
                'notes' => $v->notes ?? '',
                'created_by_name' => $v->creator?->name ?? '—',
                'reviewed_by_name' => $v->reviewedBy?->name ?? '—',
                'reversed_by_name' => $v->reversedBy?->name ?? '—',
                'reversed_at' => $v->reversed_at?->format('Y-m-d H:i') ?? '—',
                'reversal_reason' => $v->reversal_reason ?? '',
            ];
        }

        return [
            'summary' => [
                'total_count' => count($rows),
                'posted_count' => $postedCount,
                'reversed_count' => $reversedCount,
                'remaining_fees_count' => $remainingFeesCount,
                'remaining_fees_amount' => $remainingFeesAmount,
                'paid_amount_count' => $paidAmountCount,
                'paid_amount_total' => $paidAmountTotal,
                'total_posted_amount' => round($remainingFeesAmount + $paidAmountTotal, 2),
                'unreviewed_count' => $unreviewedCount,
                'flagged_count' => $flaggedCount,
            ],
            'rows' => $rows,
        ];
    }

    public function getFinancialHoldsReport(
        int $branchId,
        ?int $academicYearId = null,
        ?int $gradeId = null,
        ?int $divisionId = null,
        ?string $holdStatus = null
    ): array {
        $filterStatus = in_array($holdStatus, ['blocked', 'active_override', 'expired_override'], true)
            ? $holdStatus
            : null;

        $enrollments = Enrollment::query()
            ->with([
                'student.user:id,name,username',
                'student.parents:id,name,phone',
                'division:id,name,grade_id,branch_id',
                'division.grade:id,name',
                'academicYear:id,name',
                'financialBlockOverrideBy:id,name',
            ])
            ->where('status', 'active')
            ->whereHas('division', function ($q) use ($branchId, $gradeId) {
                $q->where('branch_id', $branchId);
                if ($gradeId !== null) {
                    $q->where('grade_id', $gradeId);
                }
            })
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($divisionId !== null, fn ($q) => $q->where('division_id', $divisionId))
            ->where(function ($q) {
                $q->where('is_result_blocked', true)
                    ->orWhere('financial_block_override', true);
            })
            ->orderByDesc('is_result_blocked')
            ->orderByDesc('id')
            ->get();

        $studentIds = $enrollments->pluck('student_id')->filter()->unique()->values()->all();

        $overdueByStudent = [];
        $remainingByStudent = [];

        if (!empty($studentIds)) {
            $overdueByStudent = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereIn('student_id', $studentIds)
                ->where('status', StudentInstallment::STATUS_OVERDUE)
                ->where('remaining_amount', '>', 0)
                ->whereHas('invoice', function ($q) use ($academicYearId) {
                    $q->withoutGlobalScope('branch_isolation')
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                    if ($academicYearId !== null) {
                        $q->where('academic_year_id', $academicYearId);
                    }
                })
                ->selectRaw('student_id, SUM(remaining_amount) as total_overdue')
                ->groupBy('student_id')
                ->pluck('total_overdue', 'student_id')
                ->map(fn ($v) => round((float) $v, 2))
                ->all();

            $remainingByStudent = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
                ->selectRaw('student_id, SUM(remaining_balance) as total_remaining')
                ->groupBy('student_id')
                ->pluck('total_remaining', 'student_id')
                ->map(fn ($v) => round((float) $v, 2))
                ->all();
        }

        $blockedCount = 0;
        $activeOverrideCount = 0;
        $expiredOverrideCount = 0;
        $totalOverdueAmount = 0.0;
        $totalRemainingBalance = 0.0;
        $rows = [];

        foreach ($enrollments as $enrollment) {
            $hasActiveOverride = $enrollment->hasActiveFinancialOverride();

            if ($enrollment->is_result_blocked) {
                $status = 'blocked';
            } elseif ($enrollment->financial_block_override && $hasActiveOverride) {
                $status = 'active_override';
            } else {
                $status = 'expired_override';
            }

            if ($filterStatus !== null && $status !== $filterStatus) {
                continue;
            }

            $sid = (int) $enrollment->student_id;
            $overdueAmt = (float) ($overdueByStudent[$sid] ?? 0.0);
            $remainingAmt = (float) ($remainingByStudent[$sid] ?? 0.0);

            if ($status === 'blocked') {
                $blockedCount++;
            } elseif ($status === 'active_override') {
                $activeOverrideCount++;
            } else {
                $expiredOverrideCount++;
            }

            $totalOverdueAmount = round($totalOverdueAmount + $overdueAmt, 2);
            $totalRemainingBalance = round($totalRemainingBalance + $remainingAmt, 2);

            $parent = $enrollment->student?->parents?->first();

            $rows[] = [
                'enrollment_id' => $enrollment->id,
                'student_id' => $sid,
                'student_name' => $enrollment->student?->user?->name ?? '—',
                'student_number' => $enrollment->student?->user?->username ?? '—',
                'parent_name' => $parent?->name ?? '—',
                'parent_phone' => $parent?->phone ?? '',
                'grade_name' => $enrollment->division?->grade?->name ?? '—',
                'division_name' => $enrollment->division?->name ?? '—',
                'academic_year_name' => $enrollment->academicYear?->name ?? '—',
                'hold_status' => $status,
                'is_result_blocked' => (bool) $enrollment->is_result_blocked,
                'financial_block_override' => (bool) $enrollment->financial_block_override,
                'override_until' => $enrollment->financial_block_override_until?->toDateString() ?? '—',
                'override_reason' => $enrollment->financial_block_override_reason ?? '',
                'override_by_name' => $enrollment->financialBlockOverrideBy?->name ?? '—',
                'overdue_amount' => $overdueAmt,
                'remaining_balance' => $remainingAmt,
            ];
        }

        usort($rows, function ($a, $b) {
            $order = ['blocked' => 0, 'expired_override' => 1, 'active_override' => 2];
            $oa = $order[$a['hold_status']] ?? 9;
            $ob = $order[$b['hold_status']] ?? 9;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }
            return $b['overdue_amount'] <=> $a['overdue_amount'];
        });

        return [
            'summary' => [
                'total_count' => count($rows),
                'blocked_count' => $blockedCount,
                'active_override_count' => $activeOverrideCount,
                'expired_override_count' => $expiredOverrideCount,
                'total_overdue_amount' => $totalOverdueAmount,
                'total_remaining_balance' => $totalRemainingBalance,
            ],
            'rows' => array_values($rows),
        ];
    }
}
