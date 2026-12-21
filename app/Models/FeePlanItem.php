<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeePlanItem extends Model
{
    protected $fillable = [
        'fee_plan_id',
        'fee_type_id',
        'amount',
        'tax_rate_override',
        'is_optional',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'tax_rate_override' => 'decimal:2',
        'is_optional' => 'boolean',
    ];

    public function feePlan(): BelongsTo
    {
        return $this->belongsTo(FeePlan::class, 'fee_plan_id');
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class, 'fee_type_id');
    }
}
