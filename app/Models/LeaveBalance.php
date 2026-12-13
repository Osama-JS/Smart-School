<?php

namespace App\Models;

use App\Services\HR\LeavePolicyService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class LeaveBalance extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = ['employee_id', 'academic_year_id', 'leave_type_id', 'total_days'];
    protected $appends = ['used_days'];

    protected ?int $precomputedUsedDays = null;

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function setPrecomputedUsedDays(int $days): self
    {
        $this->precomputedUsedDays = max(0, $days);

        return $this;
    }

    public function getUsedDaysAttribute(): int
    {
        if ($this->precomputedUsedDays !== null) {
            return $this->precomputedUsedDays;
        }

        $leaves = Leave::where('employee_id', $this->employee_id)
            ->where('academic_year_id', $this->academic_year_id)
            ->where('leave_type_id', $this->leave_type_id)
            ->where('status', 'approved')
            ->get();

        if ($leaves->isEmpty()) {
            return 0;
        }

        $policyService = app(LeavePolicyService::class);
        $employee = $this->relationLoaded('employee') ? $this->employee : $this->employee()->with(['user', 'shifts'])->first();
        $academicYear = $this->relationLoaded('academicYear') ? $this->academicYear : $this->academicYear()->first();
        $branchId = $employee?->user?->branch_id;

        return (int) $leaves->sum(function (Leave $leave) use ($policyService, $employee, $academicYear, $branchId) {
            if ($leave->paid_days !== null) {
                return (int) $leave->paid_days;
            }
            if ($leave->counted_days !== null) {
                return (int) $leave->counted_days;
            }

            return $policyService->calculateEffectiveDays(
                Carbon::parse($leave->start_date),
                Carbon::parse($leave->end_date),
                $employee,
                $academicYear,
                $branchId
            )['effective_days'];
        });
    }
}
