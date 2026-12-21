<?php

namespace App\Services\Finance;

use App\Models\StudentLedgerEntry;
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
