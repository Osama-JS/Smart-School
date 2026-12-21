<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceFeeAdjustmentBatch extends Model
{
    use BelongsToBranch, LogsActivity;

    public const DIR_INCREASE = 'increase';
    public const DIR_DECREASE = 'decrease';

    public const TYPE_PERCENTAGE = 'percentage';
    public const TYPE_FIXED = 'fixed';

    public const SCOPE_STRUCTURES = 'structures';
    public const SCOPE_INVOICES = 'invoices';
    public const SCOPE_BOTH = 'both';

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'batch_number',
        'direction',
        'adjustment_type',
        'value',
        'rounding_step',
        'target_scope',
        'section_id',
        'grade_id',
        'fee_type_id',
        'effective_date',
        'decision_ref',
        'reason',
        'affected_structures_count',
        'affected_invoices_count',
        'total_before',
        'total_after',
        'total_delta',
        'status',
        'created_by',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'rounding_step' => 'integer',
        'effective_date' => 'date',
        'total_before' => 'decimal:2',
        'total_after' => 'decimal:2',
        'total_delta' => 'decimal:2',
        'reversed_at' => 'datetime',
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

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FinanceFeeAdjustmentItem::class, 'batch_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
