<?php

namespace App\Services\Finance;

use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use Carbon\Carbon;

class FinancialHoldService
{
    public function __construct(private readonly FinanceSettingsService $settingsService)
    {
    }

    public function refreshOverdueStatuses(?int $branchId = null, ?int $studentId = null): int
    {
        $today = Carbon::today()->toDateString();

        $affectedInstallments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($studentId !== null, fn ($q) => $q->where('student_id', $studentId))
            ->whereIn('status', [StudentInstallment::STATUS_PENDING, StudentInstallment::STATUS_PARTIAL])
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<', $today)
            ->whereHas('invoice', fn ($q) => $q->withoutGlobalScope('branch_isolation')
                ->where('status', '!=', StudentInvoice::STATUS_CANCELLED))
            ->update(['status' => StudentInstallment::STATUS_OVERDUE]);

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($studentId !== null, fn ($q) => $q->where('student_id', $studentId))
            ->whereNotIn('status', [StudentInvoice::STATUS_CANCELLED, StudentInvoice::STATUS_DRAFT])
            ->with(['installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')])
            ->get();

        foreach ($invoices as $invoice) {
            $newStatus = $this->determineInvoiceStatus($invoice);
            if ($invoice->status !== $newStatus) {
                $invoice->update(['status' => $newStatus]);
            }
        }

        return $affectedInstallments;
    }

    public function evaluateStudentHold(Student $student, ?int $academicYearId = null): array
    {
        $enrollmentQuery = Enrollment::where('student_id', $student->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderByDesc('id');

        $enrollment = (clone $enrollmentQuery)->where('status', 'active')->first()
            ?? $enrollmentQuery->first();

        if (!$enrollment) {
            return [
                'changed' => false,
                'is_blocked' => false,
                'overdue_amount' => 0.0,
                'reason' => 'no_enrollment',
            ];
        }

        $this->refreshOverdueStatuses(null, $student->id);

        $branchId = $enrollment->division?->branch_id
            ?? $student->user?->branch_id;

        if (!$branchId) {
            return [
                'changed' => false,
                'is_blocked' => (bool) $enrollment->is_result_blocked,
                'overdue_amount' => 0.0,
                'reason' => 'no_branch',
            ];
        }

        $setting = $this->settingsService->getForBranch((int) $branchId);
        $wasBlocked = (bool) $enrollment->is_result_blocked;

        if (!$setting->auto_block_enabled) {
            return [
                'changed' => false,
                'is_blocked' => $wasBlocked,
                'overdue_amount' => 0.0,
                'reason' => 'auto_block_disabled',
            ];
        }

        if ($enrollment->hasActiveFinancialOverride()) {
            if ($wasBlocked) {
                $enrollment->update(['is_result_blocked' => false]);
            }

            return [
                'changed' => $wasBlocked,
                'is_blocked' => false,
                'overdue_amount' => 0.0,
                'reason' => 'override_active',
            ];
        }

        $cutoffDate = Carbon::today()->subDays((int) $setting->auto_block_overdue_days)->toDateString();

        $overdueAmount = round((float) StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('student_id', $student->id)
            ->where('branch_id', $branchId)
            ->where('status', StudentInstallment::STATUS_OVERDUE)
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<=', $cutoffDate)
            ->whereHas('invoice', fn ($q) => $q->withoutGlobalScope('branch_isolation')
                ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                ->when($academicYearId !== null, fn ($iq) => $iq->where('academic_year_id', $academicYearId)))
            ->sum('remaining_amount'), 2);

        $minAmount = round((float) $setting->auto_block_min_amount, 2);
        $shouldBlock = $overdueAmount > 0 && $overdueAmount >= $minAmount;

        if ($wasBlocked !== $shouldBlock) {
            $enrollment->update(['is_result_blocked' => $shouldBlock]);
        }

        return [
            'changed' => $wasBlocked !== $shouldBlock,
            'is_blocked' => $shouldBlock,
            'overdue_amount' => $overdueAmount,
            'reason' => $shouldBlock ? 'overdue_threshold_exceeded' : 'clear',
        ];
    }

    public function evaluateBranchHolds(int $branchId, ?int $academicYearId = null): array
    {
        $this->refreshOverdueStatuses($branchId);

        $enrollments = Enrollment::with('student.user')
            ->where('status', 'active')
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereHas('division', fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $evaluated = 0;
        $blocked = 0;
        $unblocked = 0;

        foreach ($enrollments as $enrollment) {
            if (!$enrollment->student) {
                continue;
            }
            $evaluated++;
            $result = $this->evaluateStudentHold($enrollment->student, $academicYearId);
            if ($result['changed']) {
                if ($result['is_blocked']) {
                    $blocked++;
                } else {
                    $unblocked++;
                }
            }
        }

        return [
            'evaluated' => $evaluated,
            'blocked' => $blocked,
            'unblocked' => $unblocked,
        ];
    }

    public function grantOverride(
        Enrollment $enrollment,
        ?int $userId,
        ?string $reason = null,
        ?string $untilDate = null
    ): Enrollment {
        $fresh = Enrollment::findOrFail($enrollment->id);

        $fresh->update([
            'financial_block_override' => true,
            'financial_block_override_until' => $untilDate,
            'financial_block_override_reason' => $reason,
            'financial_block_override_by' => $userId,
            'is_result_blocked' => false,
        ]);

        return $fresh->fresh();
    }

    public function revokeOverride(Enrollment $enrollment): Enrollment
    {
        $fresh = Enrollment::findOrFail($enrollment->id);

        $fresh->update([
            'financial_block_override' => false,
            'financial_block_override_until' => null,
            'financial_block_override_reason' => null,
            'financial_block_override_by' => null,
        ]);

        if ($fresh->student) {
            $this->evaluateStudentHold($fresh->student, $fresh->academic_year_id);
        }

        return $fresh->fresh();
    }

    private function determineInvoiceStatus(StudentInvoice $invoice): string
    {
        $remaining = round((float) $invoice->remaining_balance, 2);
        $paid = round((float) $invoice->paid_total, 2);

        if ($remaining <= 0) {
            return StudentInvoice::STATUS_PAID;
        }

        $hasOverdue = $invoice->installments->contains(
            fn (StudentInstallment $inst) => $inst->status === StudentInstallment::STATUS_OVERDUE && (float) $inst->remaining_amount > 0
        );

        if ($hasOverdue) {
            return StudentInvoice::STATUS_OVERDUE;
        }

        if ($paid > 0) {
            return StudentInvoice::STATUS_PARTIAL;
        }

        return StudentInvoice::STATUS_ISSUED;
    }
}
