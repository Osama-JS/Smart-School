<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceFeeAdjustmentItem extends Model
{
    public const TYPE_STRUCTURE = 'fee_structure';
    public const TYPE_PLAN_ITEM = 'fee_plan_item';
    public const TYPE_INVOICE = 'student_invoice';

    protected $fillable = [
        'batch_id',
        'item_type',
        'reference_id',
        'label',
        'old_amount',
        'new_amount',
        'delta_amount',
        'invoice_item_id',
        'student_discount_id',
    ];

    protected $casts = [
        'old_amount' => 'decimal:2',
        'new_amount' => 'decimal:2',
        'delta_amount' => 'decimal:2',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(FinanceFeeAdjustmentBatch::class, 'batch_id');
    }
}
