<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallmentPlanItem extends Model
{
    protected $fillable = [
        'installment_plan_id',
        'installment_number',
        'title',
        'percentage',
        'due_date',
        'due_day_offset',
    ];

    protected $casts = [
        'installment_number' => 'integer',
        'percentage' => 'decimal:2',
        'due_date' => 'date',
        'due_day_offset' => 'integer',
    ];

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class);
    }
}
