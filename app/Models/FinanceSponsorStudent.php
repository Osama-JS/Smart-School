<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceSponsorStudent extends Model
{
    use BelongsToBranch, LogsActivity;

    public const COVERAGE_PERCENTAGE = 'percentage';
    public const COVERAGE_FIXED = 'fixed';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'branch_id',
        'sponsor_id',
        'student_id',
        'academic_year_id',
        'invoice_id',
        'student_discount_id',
        'applicable_fee_type_ids',
        'coverage_type',
        'coverage_value',
        'sponsored_amount',
        'paid_amount',
        'remaining_amount',
        'status',
        'start_date',
        'notes',
        'created_by',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'applicable_fee_type_ids' => 'array',
        'coverage_value' => 'decimal:2',
        'sponsored_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'start_date' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(FinanceSponsor::class, 'sponsor_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentInvoice::class, 'invoice_id');
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(StudentDiscount::class, 'student_discount_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
