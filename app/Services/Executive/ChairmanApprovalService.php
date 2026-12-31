<?php

namespace App\Services\Executive;

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\EmployeeRequestStep;
use App\Models\Leave;
use App\Models\Report;
use App\Models\StudentDiscount;
use App\Models\StudyPlan;
use App\Models\User;
use App\Services\Finance\StudentBillingService;
use App\Services\HR\LeavePolicyService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ChairmanApprovalService
{
    /**
     * Execute a Chairman approval/rejection decision atomically inside a transaction.
     *
     * @return array{ok: bool, error: ?string, target_user_id: ?int, notif_title: string, notif_msg: string}
     */
    public function decide(
        User $chairman,
        string $itemType,
        int $itemId,
        string $decision,
        ?string $notes = null
    ): array {
        $isApprove = $decision === 'approve';

        return DB::transaction(function () use ($chairman, $itemType, $itemId, $isApprove, $notes) {
            return match ($itemType) {
                'request'    => $this->decideEmployeeRequest($chairman, $itemId, $isApprove, $notes),
                'leave'      => $this->decideLeave($chairman, $itemId, $isApprove, $notes),
                'appraisal'  => $this->decideAppraisal($chairman, $itemId, $isApprove, $notes),
                'study_plan'       => $this->decideStudyPlan($chairman, $itemId, $isApprove, $notes),
                'report'           => $this->decideReport($chairman, $itemId, $isApprove, $notes),
                'student_discount' => $this->decideStudentDiscount($chairman, $itemId, $isApprove, $notes),
            };
        });
    }

    private function decideEmployeeRequest(User $chairman, int $itemId, bool $isApprove, ?string $notes): array
    {
        $item = EmployeeRequest::with([
            'employee.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
        ])->lockForUpdate()->findOrFail($itemId);

        if ($item->status !== 'pending') {
            return $this->fail('تم البتّ في هذا الطلب مسبقاً ولا يمكن تعديل قراره.');
        }

        $oldStatus = $item->status;
        $newStatus = $isApprove ? 'approved' : 'rejected';

        $item->update([
            'status'        => $newStatus,
            'current_stage' => EmployeeRequest::STAGE_COMPLETED,
            'manager_id'    => $chairman->id,
            'manager_notes' => $notes ?: ($isApprove ? 'تم الاعتماد من رئيس مجلس الإدارة' : 'تم الرفض من رئيس مجلس الإدارة'),
            'reviewed_at'   => now(),
        ]);

        EmployeeRequestStep::create([
            'employee_request_id' => $item->id,
            'stage'               => 'executive_override',
            'actor_id'            => $chairman->id,
            'decision'            => $newStatus,
            'notes'               => $notes ?: ($isApprove ? 'تم الاعتماد من رئيس مجلس الإدارة' : 'تم الرفض من رئيس مجلس الإدارة'),
            'decided_at'          => now(),
        ]);

        if ($isApprove && $item->type === 'leave') {
            $this->applyLeaveRequestEffects($item);
        }

        $this->logDecision(
            $chairman,
            $item->branch_id ?? $item->employee?->user?->branch_id,
            'employee_requests',
            $item->type_label ?? $item->type ?? 'طلب إداري',
            $item->id,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        );

        return $this->ok(
            $item->employee?->user_id,
            $isApprove ? 'اعتماد طلبك الإداري' : 'رفض طلبك الإداري',
            ($isApprove ? 'تم اعتماد' : 'تم رفض') . ' ' . ($item->type_label ?? 'طلبك') . ' من قِبل رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '')
        );
    }

    private function decideLeave(User $chairman, int $itemId, bool $isApprove, ?string $notes): array
    {
        $item = Leave::with([
            'employee.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
        ])->lockForUpdate()->findOrFail($itemId);

        if ($item->status !== 'pending') {
            return $this->fail('تم البتّ في طلب الإجازة هذا مسبقاً ولا يمكن تعديل قراره.');
        }

        $oldStatus = $item->status;
        $newStatus = $isApprove ? 'approved' : 'rejected';

        $item->update([
            'status' => $newStatus,
        ]);

        if ($isApprove && $item->start_date && $item->end_date) {
            $employee = $item->employee ?? Employee::with([
                'user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
                'shifts',
            ])->find($item->employee_id);
            $workingDates = null;
            if ($employee) {
                $policyService = app(LeavePolicyService::class);
                $dayStats = $policyService->calculateEffectiveDays(
                    $item->start_date,
                    $item->end_date,
                    $employee,
                    $item->academicYear,
                    $employee->user?->branch_id
                );
                $workingDates = $dayStats['working_dates'];

                if ($policyService->hasExtendedLeaveColumns() && $item->counted_days === null) {
                    $item->update(['counted_days' => $dayStats['effective_days']]);
                }
            }

            $this->updateAttendanceForLeave(
                $item->employee_id,
                $item->start_date->format('Y-m-d'),
                $item->end_date->format('Y-m-d'),
                $workingDates
            );
        }

        $this->logDecision(
            $chairman,
            $item->employee?->user?->branch_id,
            'leaves',
            'طلب إجازة',
            $item->id,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        );

        return $this->ok(
            $item->employee?->user_id,
            $isApprove ? 'اعتماد طلب الإجازة' : 'رفض طلب الإجازة',
            ($isApprove ? 'تم اعتماد طلب إجازتك' : 'تم رفض طلب إجازتك') . ' من قِبل رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '')
        );
    }

    private function decideAppraisal(User $chairman, int $itemId, bool $isApprove, ?string $notes): array
    {
        $item = EmployeeAppraisal::with([
            'employee.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
        ])->lockForUpdate()->findOrFail($itemId);

        if (in_array($item->status, ['pending_manager', 'pending_self'], true)) {
            return $this->fail('لا يمكن اعتماد أو البتّ في هذا التقييم قبل إتمام تقييم المدير المباشر.');
        }

        if ($item->status !== 'pending_hr') {
            return $this->fail('تم البتّ في هذا التقييم مسبقاً.');
        }

        $oldStatus = $item->status;
        $newStatus = $isApprove ? 'completed' : 'returned';

        if ($isApprove) {
            $item->update([
                'status'      => $newStatus,
                'hr_id'       => $chairman->id,
                'hr_comments' => $notes ?: 'تم الاعتماد النهائي من رئيس مجلس الإدارة',
                'final_score' => $item->final_score ?? $item->manager_score,
            ]);
        } else {
            $item->update([
                'status'        => $newStatus,
                'return_reason' => $notes ?: 'أُعيد للمراجعة بقرار من رئيس مجلس الإدارة',
                'returned_at'   => now(),
            ]);
        }

        $this->logDecision(
            $chairman,
            $item->employee?->user?->branch_id,
            'employee_appraisals',
            'تقييم أداء',
            $item->id,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        );

        return $this->ok(
            $item->employee?->user_id,
            $isApprove ? 'اعتماد تقييم الأداء النهائي' : 'إعادة تقييم الأداء للمراجعة',
            ($isApprove ? 'تم اعتماد تقييمك الوظيفي نهائياً' : 'تمت إعادة تقييمك الوظيفي للمراجعة') . ' من رئيس مجلس الإدارة.'
        );
    }

    private function decideStudyPlan(User $chairman, int $itemId, bool $isApprove, ?string $notes): array
    {
        $item = StudyPlan::with([
            'teacher' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->select('id', 'branch_id'),
        ])->lockForUpdate()->findOrFail($itemId);

        if ($item->status !== 'pending') {
            return $this->fail('تم البتّ في هذه الخطة الدراسية مسبقاً.');
        }

        $oldStatus = $item->status;
        $newStatus = $isApprove ? 'approved' : 'rejected';

        $item->update([
            'status'         => $newStatus,
            'admin_feedback' => $notes ?: ($isApprove ? 'معتمدة من رئيس مجلس الإدارة' : 'مرفوضة للمراجعة من رئيس مجلس الإدارة'),
        ]);

        $this->logDecision(
            $chairman,
            $item->teacher?->branch_id,
            'study_plans',
            'خطة دراسية',
            $item->id,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        );

        return $this->ok(
            $item->teacher_id,
            $isApprove ? 'اعتماد الخطة الدراسية' : 'ملاحظات على الخطة الدراسية',
            ($isApprove ? 'تم اعتماد خطتك الدراسية' : 'تم رفض خطتك الدراسية للمراجعة') . ' من رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '')
        );
    }

    private function decideReport(User $chairman, int $itemId, bool $isApprove, ?string $notes): array
    {
        $item = Report::with([
            'submitter' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->select('id', 'branch_id'),
        ])->lockForUpdate()->findOrFail($itemId);

        if (! in_array($item->status, ['pending', 'submitted'], true)) {
            return $this->fail('تم البتّ في هذا التقرير مسبقاً.');
        }

        $oldStatus = $item->status;
        $newStatus = $isApprove ? 'approved' : 'rejected';

        $item->update([
            'status'        => $newStatus,
            'reviewer_id'   => $chairman->id,
            'manager_notes' => $notes ?: ($isApprove ? 'معتمد من رئيس مجلس الإدارة' : 'مرفوض من رئيس مجلس الإدارة'),
        ]);

        $this->logDecision(
            $chairman,
            $item->branch_id ?? $item->submitter?->branch_id,
            'reports',
            'تقرير رسمي',
            $item->id,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        );

        return $this->ok(
            $item->submitter_id,
            $isApprove ? 'اعتماد التقرير المرفوع' : 'إعادة/رفض التقرير المرفوع',
            ($isApprove ? 'تم اعتماد التقرير المرفوع' : 'تم رفض التقرير المرفوع') . ' من رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '')
        );
    }

    private function decideStudentDiscount(User $chairman, int $itemId, bool $isApprove, ?string $notes): array
    {
        $item = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
                'invoice' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            ])
            ->lockForUpdate()
            ->findOrFail($itemId);

        if ($item->status !== StudentDiscount::STATUS_PENDING) {
            return $this->fail('تم البتّ في طلب الخصم هذا مسبقاً.');
        }

        $billingService = app(StudentBillingService::class);
        $oldStatus = $item->status;
        $newStatus = $isApprove ? StudentDiscount::STATUS_APPROVED : StudentDiscount::STATUS_REJECTED;

        if ($isApprove) {
            $billingService->approveDiscount($item, $chairman->id);
        } else {
            $billingService->rejectDiscount(
                $item,
                $chairman->id,
                $notes ?: 'تم الرفض بقرار من رئيس مجلس الإدارة'
            );
        }

        $this->logDecision(
            $chairman,
            $item->branch_id,
            'student_discounts',
            $item->title,
            $item->id,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        );

        $studentName = $item->student?->user?->name ?? 'الطالب';
        $invoiceNumber = $item->invoice?->invoice_number ?? '—';

        return $this->ok(
            $item->requested_by,
            $isApprove ? 'اعتماد طلب خصم مالي' : 'رفض طلب خصم مالي',
            ($isApprove ? 'تم اعتماد' : 'تم رفض') . " طلب الخصم ({$item->title}) للطالب {$studentName} (فاتورة {$invoiceNumber}) من قِبل رئيس مجلس الإدارة."
                . ($notes ? " ملاحظة: {$notes}" : '')
        );
    }

    private function logDecision(
        User $chairman,
        ?int $branchId,
        string $tableName,
        string $itemLabel,
        int $itemId,
        bool $isApprove,
        string $oldStatus,
        string $newStatus,
        ?string $notes
    ): void {
        ActivityLog::withoutEvents(function () use (
            $chairman,
            $branchId,
            $tableName,
            $itemLabel,
            $itemId,
            $isApprove,
            $oldStatus,
            $newStatus,
            $notes
        ) {
            ActivityLog::create([
                'user_id'    => $chairman->id,
                'branch_id'  => $branchId,
                'action'     => 'قرار رئيس مجلس الإدارة (' . ($isApprove ? 'اعتماد' : 'رفض/إعادة') . "): {$itemLabel} #{$itemId}",
                'table_name' => $tableName,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'item_id'    => $itemId,
                    'item_label' => $itemLabel,
                    'status'     => $newStatus,
                    'decision'   => $isApprove ? 'approve' : 'reject',
                    'notes'      => $notes,
                ],
            ]);
        });
    }

    /**
     * Create the Leave record and update Attendance when Chairman approves a leave EmployeeRequest
     * (Chairman has override authority over leave balance limits).
     */
    private function applyLeaveRequestEffects(EmployeeRequest $employeeRequest): void
    {
        $details = $employeeRequest->details ?? [];
        if (empty($details['start_date']) || empty($details['end_date'])) {
            return;
        }

        $employee = $employeeRequest->employee ?? Employee::with([
            'user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            'shifts',
        ])->find($employeeRequest->employee_id);
        if (! $employee) {
            return;
        }

        $policyService = app(LeavePolicyService::class);
        $eval = $policyService->evaluateLeaveRequest(
            $employee,
            $details,
            ignoreRequestId: $employeeRequest->id,
            isApprovalStage: true,
            isExecutiveOverride: true
        );

        if ($eval['ok']) {
            $employeeRequest->update(['details' => $eval['normalized_details']]);
            $policyService->createApprovedLeaveAndSyncAttendance(
                $employee,
                $eval['academic_year'],
                $eval['normalized_details'],
                $employeeRequest->employee_notes ?: 'طلب إجازة معتمد بقرار رئيس مجلس الإدارة',
                $employeeRequest->id,
                $eval['working_dates']
            );

            return;
        }

        $startDate = Carbon::parse($details['start_date'])->format('Y-m-d');
        $endDate = Carbon::parse($details['end_date'])->format('Y-m-d');

        $alreadyExists = Leave::where('employee_id', $employeeRequest->employee_id)
            ->whereDate('start_date', $startDate)
            ->whereDate('end_date', $endDate)
            ->where('status', 'approved')
            ->exists();

        if (! $alreadyExists) {
            $academicYear = AcademicYear::where('is_active', true)
                ->where('branch_id', $employeeRequest->branch_id)
                ->first();

            Leave::create([
                'employee_id'      => $employeeRequest->employee_id,
                'leave_type_id'    => $details['leave_type_id'] ?? null,
                'academic_year_id' => $academicYear?->id,
                'start_date'       => $startDate,
                'end_date'         => $endDate,
                'reason'           => $employeeRequest->employee_notes ?: 'طلب إجازة معتمد بقرار رئيس مجلس الإدارة',
                'status'           => 'approved',
            ]);
        }

        $this->updateAttendanceForLeave($employeeRequest->employee_id, $startDate, $endDate);
    }

    /**
     * @param  string[]|null  $workingDates
     */
    private function updateAttendanceForLeave(int $employeeId, string $startDate, string $endDate, ?array $workingDates = null): void
    {
        if (is_array($workingDates)) {
            if (empty($workingDates)) {
                return;
            }
            Attendance::withoutGlobalScope('branch_isolation')
                ->where('employee_id', $employeeId)
                ->whereIn('date', $workingDates)
                ->whereIn('status', ['absent', 'excused'])
                ->update(['status' => 'leave']);

            return;
        }

        $start = Carbon::parse($startDate)->format('Y-m-d');
        $end = Carbon::parse($endDate)->format('Y-m-d');

        Attendance::withoutGlobalScope('branch_isolation')
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$start, $end])
            ->whereIn('status', ['absent', 'excused'])
            ->update(['status' => 'leave']);
    }

    private function ok(?int $targetUserId, string $title, string $msg): array
    {
        return [
            'ok'             => true,
            'error'          => null,
            'target_user_id' => $targetUserId,
            'notif_title'    => $title,
            'notif_msg'      => $msg,
        ];
    }

    private function fail(string $error): array
    {
        return [
            'ok'             => false,
            'error'          => $error,
            'target_user_id' => null,
            'notif_title'    => '',
            'notif_msg'      => '',
        ];
    }
}
