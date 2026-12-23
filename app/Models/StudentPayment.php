<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StudentPayment extends Model
{
    use BelongsToBranch, LogsActivity;

    public const DIRECTION_PAYMENT = 'payment';
    public const DIRECTION_REFUND = 'refund';
    public const DIRECTION_CREDIT_NOTE = 'credit_note';

    public const METHOD_CASH = 'cash';
    public const METHOD_BANK_TRANSFER = 'bank_transfer';
    public const METHOD_POS_CARD = 'pos_card';
    public const METHOD_CHEQUE = 'cheque';
    public const METHOD_ONLINE = 'online';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';
    public const STATUS_VOIDED = 'voided';

    public const REVIEW_UNREVIEWED = 'unreviewed';
    public const REVIEW_REVIEWED = 'reviewed';
    public const REVIEW_FLAGGED = 'flagged';

    protected $fillable = [
        'branch_id',
        'student_id',
        'parent_user_id',
        'academic_year_id',
        'receipt_number',
        'direction',
        'amount',
        'payment_method',
        'payment_date',
        'reference_no',
        'bank_name',
        'attachment_path',
        'notes',
        'status',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'void_reason',
        'received_by',
        'posted_by',
        'posted_at',
        'posting_batch_id',
        'voided_by',
        'voided_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'posted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function parentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_id');
    }

    public function bankTransferSubmission(): HasOne
    {
        return $this->hasOne(BankTransferSubmission::class, 'student_payment_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function postingBatch(): BelongsTo
    {
        return $this->belongsTo(FinancePostingBatch::class, 'posting_batch_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function dateLogs(): HasMany
    {
        return $this->hasMany(FinanceVoucherDateLog::class, 'payment_id')->orderByDesc('id');
    }
}
