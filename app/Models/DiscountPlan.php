<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscountPlan extends Model
{
    use BelongsToBranch, LogsActivity;

    public const STACK_HIGHEST_ONLY = 'highest_only';
    public const STACK_ADDITIVE = 'additive';
    public const STACK_COMPOUNDED = 'compounded';

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'section_id',
        'grade_id',
        'name',
        'code',
        'stacking_policy',
        'max_total_discount_percent',
        'max_total_discount_amount',
        'budget_cap',
        'is_default',
        'is_active',
        'description',
    ];

    protected $casts = [
        'max_total_discount_percent' => 'decimal:2',
        'max_total_discount_amount' => 'decimal:2',
        'budget_cap' => 'decimal:2',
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

    public function planRules(): HasMany
    {
        return $this->hasMany(DiscountPlanRule::class)->orderBy('sort_order')->orderBy('id');
    }
}
