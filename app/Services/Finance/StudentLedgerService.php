<?php

namespace App\Services\Finance;

use App\Models\Student;
use App\Models\StudentLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StudentLedgerService
{
    public function getCurrentBalance(int $studentId, ?int $branchId = null): float
    {
        $query = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('student_id', $studentId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('id');

        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $balance = $query->value('running_balance');

        return $balance !== null ? round((float) $balance, 2) : 0.0;
    }

    public function recordEntry(array $data): StudentLedgerEntry
    {
        return DB::transaction(function () use ($data) {
            $studentId = (int) $data['student_id'];
            $branchId = (int) $data['branch_id'];
            $debit = round((float) ($data['debit'] ?? 0), 2);
            $credit = round((float) ($data['credit'] ?? 0), 2);

            $previousBalance = $this->getCurrentBalance($studentId, $branchId);
            $runningBalance = round($previousBalance + $debit - $credit, 2);

            return StudentLedgerEntry::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'student_id' => $studentId,
                'academic_year_id' => $data['academic_year_id'] ?? null,
                'entry_date' => $data['entry_date'] ?? now()->toDateString(),
                'entry_type' => $data['entry_type'],
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => $runningBalance,
                'description' => $data['description'],
                'created_by' => $data['created_by'] ?? null,
            ]);
        });
    }

    public function getStudentStatement(
        int $studentId,
        ?int $academicYearId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $baseQuery = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('student_id', $studentId)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId));

        $openingBalance = 0.0;
        if ($fromDate !== null && $fromDate !== '') {
            $openingEntry = (clone $baseQuery)
                ->whereDate('entry_date', '<', $fromDate)
                ->orderByDesc('entry_date')
                ->orderByDesc('id')
                ->first();
            $openingBalance = $openingEntry ? round((float) $openingEntry->running_balance, 2) : 0.0;
        }

        $entriesQuery = (clone $baseQuery)
            ->when($fromDate !== null && $fromDate !== '', fn ($q) => $q->whereDate('entry_date', '>=', $fromDate))
            ->when($toDate !== null && $toDate !== '', fn ($q) => $q->whereDate('entry_date', '<=', $toDate))
            ->orderBy('entry_date')
            ->orderBy('id');

        $entries = $entriesQuery->get();

        $totalDebit = round((float) $entries->sum('debit'), 2);
        $totalCredit = round((float) $entries->sum('credit'), 2);
        $closingBalance = $entries->isNotEmpty()
            ? round((float) $entries->last()->running_balance, 2)
            : $openingBalance;

        return [
            'opening_balance' => $openingBalance,
            'entries' => $entries,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'closing_balance' => $closingBalance,
        ];
    }

    public function getParentUnifiedStatement(
        int $parentUserId,
        ?int $branchId = null,
        ?int $academicYearId = null,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        $parent = User::withoutGlobalScope('branch_isolation')
            ->select('id', 'name', 'username', 'phone', 'branch_id')
            ->findOrFail($parentUserId);

        $children = $parent->children()
            ->with([
                'user:id,name,username,branch_id',
                'currentEnrollment.division.grade:id,name',
            ])
            ->when($branchId !== null, function ($q) use ($branchId) {
                $q->whereHas('user', fn ($uq) => $uq->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId));
            })
            ->get();

        $childrenIds = $children->pluck('id')->all();

        $emptyResult = [
            'parent' => [
                'id' => $parent->id,
                'name' => $parent->name,
                'username' => $parent->username,
                'phone' => $parent->phone ?? '',
            ],
            'children' => [],
            'opening_balance' => 0.0,
            'total_debit' => 0.0,
            'total_credit' => 0.0,
            'closing_balance' => 0.0,
            'entries' => [],
        ];

        if (empty($childrenIds)) {
            return $emptyResult;
        }

        $baseQuery = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->whereIn('student_id', $childrenIds)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId));

        $hasFrom = $fromDate !== null && $fromDate !== '';
        $hasTo = $toDate !== null && $toDate !== '';

        $allChildrenMap = [];
        foreach ($children as $child) {
            $enrollment = $child->currentEnrollment;
            $allChildrenMap[$child->id] = [
                'student_id' => $child->id,
                'student_name' => $child->user?->name ?? ('طالب #' . $child->id),
                'username' => $child->user?->username ?? '—',
                'relationship_type' => $child->pivot?->relationship_type ?? '',
                'grade_name' => $enrollment?->division?->grade?->name ?? '—',
                'division_name' => $enrollment?->division?->name ?? '—',
                'is_result_blocked' => (bool) ($enrollment?->is_result_blocked ?? false),
                'opening_balance' => 0.0,
                'total_debit' => 0.0,
                'total_credit' => 0.0,
                'closing_balance' => 0.0,
                'entries_count' => 0,
            ];
        }

        // Opening balances before $fromDate (grouped per child)
        $openingBalance = 0.0;
        if ($hasFrom) {
            $openingRows = (clone $baseQuery)
                ->whereDate('entry_date', '<', $fromDate)
                ->selectRaw('student_id, COALESCE(SUM(debit), 0) as sum_debit, COALESCE(SUM(credit), 0) as sum_credit')
                ->groupBy('student_id')
                ->get();

            foreach ($openingRows as $row) {
                $childOpening = round((float) $row->sum_debit - (float) $row->sum_credit, 2);
                if (isset($allChildrenMap[$row->student_id])) {
                    $allChildrenMap[$row->student_id]['opening_balance'] = $childOpening;
                    $allChildrenMap[$row->student_id]['closing_balance'] = $childOpening;
                }
                $openingBalance = round($openingBalance + $childOpening, 2);
            }
        }

        // Period entries sorted chronologically
        $entries = (clone $baseQuery)
            ->when($hasFrom, fn ($q) => $q->whereDate('entry_date', '>=', $fromDate))
            ->when($hasTo, fn ($q) => $q->whereDate('entry_date', '<=', $toDate))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $running = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $mappedEntries = [];

        foreach ($entries as $entry) {
            $debit = round((float) $entry->debit, 2);
            $credit = round((float) $entry->credit, 2);
            $running = round($running + $debit - $credit, 2);
            $totalDebit = round($totalDebit + $debit, 2);
            $totalCredit = round($totalCredit + $credit, 2);

            $childInfo = $allChildrenMap[$entry->student_id] ?? null;
            if ($childInfo !== null) {
                $allChildrenMap[$entry->student_id]['total_debit'] = round($allChildrenMap[$entry->student_id]['total_debit'] + $debit, 2);
                $allChildrenMap[$entry->student_id]['total_credit'] = round($allChildrenMap[$entry->student_id]['total_credit'] + $credit, 2);
                $allChildrenMap[$entry->student_id]['closing_balance'] = round($allChildrenMap[$entry->student_id]['closing_balance'] + $debit - $credit, 2);
                $allChildrenMap[$entry->student_id]['entries_count']++;
            }

            $mappedEntries[] = [
                'id' => $entry->id,
                'student_id' => $entry->student_id,
                'student_name' => $childInfo['student_name'] ?? '—',
                'grade_name' => $childInfo['grade_name'] ?? '—',
                'entry_date' => $entry->entry_date?->toDateString(),
                'entry_type' => $entry->entry_type,
                'description' => $entry->description,
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => $running,
            ];
        }

        return [
            'parent' => $emptyResult['parent'],
            'children' => array_values($allChildrenMap),
            'opening_balance' => $openingBalance,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'closing_balance' => $running,
            'entries' => $mappedEntries,
        ];
    }

    public function recalculateRunningBalances(int $studentId, int $branchId): void
    {
        $run = function () use ($studentId, $branchId) {
            $entries = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
                ->where('student_id', $studentId)
                ->where('branch_id', $branchId)
                ->orderBy('entry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $running = 0.0;
            foreach ($entries as $entry) {
                $running = round($running + (float) $entry->debit - (float) $entry->credit, 2);
                if (round((float) $entry->running_balance, 2) !== $running) {
                    $entry->update(['running_balance' => $running]);
                }
            }
        };

        if (DB::transactionLevel() > 0) {
            $run();
        } else {
            DB::transaction($run);
        }
    }
}
