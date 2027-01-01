<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradingPolicy extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'branch_id',
        'weekly_oral_max',
        'weekly_homework_max',
        'monthly_behavior_max',
        'monthly_exam_max',
        'weeks_per_month',
        'semester_aggregate_max',
        'final_exam_max',
    ];

    protected $casts = [
        'weekly_oral_max'        => 'float',
        'weekly_homework_max'    => 'float',
        'monthly_behavior_max'   => 'float',
        'monthly_exam_max'       => 'float',
        'weeks_per_month'        => 'integer',
        'semester_aggregate_max' => 'float',
        'final_exam_max'         => 'float',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Resolve the unified grading policy for a branch (falls back to global policy, then safe defaults).
     */
    public static function forBranch(?int $branchId = null): self
    {
        if ($branchId) {
            $branchPolicy = static::where('branch_id', $branchId)->first();
            if ($branchPolicy) {
                return $branchPolicy;
            }
        }

        $globalPolicy = static::whereNull('branch_id')->first();
        if ($globalPolicy) {
            return $globalPolicy;
        }

        return new static([
            'branch_id'              => $branchId,
            'weekly_oral_max'        => 5.0,
            'weekly_homework_max'    => 5.0,
            'monthly_behavior_max'   => 10.0,
            'monthly_exam_max'       => 50.0,
            'weeks_per_month'        => 4,
            'semester_aggregate_max' => 20.0,
            'final_exam_max'         => 80.0,
        ]);
    }

    /**
     * Compute the unified total max score for a single month.
     */
    public function monthlyTotalMax(?int $weeksCount = null): float
    {
        $weeks = $weeksCount && $weeksCount > 0 ? $weeksCount : ($this->weeks_per_month ?: 4);
        $total = ($weeks * ($this->weekly_oral_max + $this->weekly_homework_max))
            + $this->monthly_behavior_max
            + $this->monthly_exam_max;

        return $total > 0 ? (float) $total : 100.0;
    }

    /**
     * Compute the unified total max score for a full semester.
     */
    public function semesterTotalMax(): float
    {
        return (float) ($this->semester_aggregate_max + $this->final_exam_max);
    }
}
