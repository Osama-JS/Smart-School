<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceTransferVoucher extends Model
{
    use BelongsToBranch, LogsActivity;

    public const TYPE_REMAINING_FEES = 'remaining_fees';
    public const TYPE_PAID_AMOUNT = 'paid_amount';

    public const STATUS_POSTED = 'posted';
    public const STATUS_REVERSED = 'reversed';

    public const REVIEW_UNREVIEWED = 'unreviewed';
    public const REVIEW_REVIEWED = 'reviewed';
    public const REVIEW_FLAGGED = 'flagged';

    protected $fillable = [
        'branch_id',
        'voucher_number',
        'transfer_type',
        'transfer_date',
        'amount',
        'status',
        'source_student_id',
        'source_invoice_id',
        'source_academic_year_id',
        'target_student_id',
        'target_invoice_id',
        'target_academic_year_id',
        'reason',
        'notes',
        'meta',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'created_by',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transfer_date' => 'date',
        'meta' => 'array',
        'reviewed_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    public function sourceStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'source_student_id');
    }

    public function targetStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'target_student_id');
    }

    public function sourceInvoice(): BelongsTo
    {
        return $this->belongsTo(StudentInvoice::class, 'source_invoice_id');
    }

    public function targetInvoice(): BelongsTo
    {
        return $this->belongsTo(StudentInvoice::class, 'target_invoice_id');
    }

    public function sourceAcademicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'source_academic_year_id');
    }

    public function targetAcademicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'target_academic_year_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
