<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountPlanRule extends Model
{
    protected $fillable = [
        'discount_plan_id',
        'discount_rule_id',
        'override_value',
        'override_max_amount',
        'sort_order',
    ];

    protected $casts = [
        'override_value' => 'decimal:2',
        'override_max_amount' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function discountPlan(): BelongsTo
    {
        return $this->belongsTo(DiscountPlan::class);
    }

    public function discountRule(): BelongsTo
    {
        return $this->belongsTo(DiscountRule::class);
    }
}
