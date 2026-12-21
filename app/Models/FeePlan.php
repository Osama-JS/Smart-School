<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeePlan extends Model
{
    use BelongsToBranch, LogsActivity;

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'section_id',
        'grade_id',
        'default_installment_plan_id',
        'name',
        'code',
        'description',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function defaultInstallmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'default_installment_plan_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeePlanItem::class, 'fee_plan_id');
    }
}
