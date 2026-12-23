<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentLedgerEntry extends Model
{
    use BelongsToBranch;

    public const TYPE_INVOICE = 'invoice';
    public const TYPE_DISCOUNT = 'discount';
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_REFUND = 'refund';
    public const TYPE_CREDIT_NOTE = 'credit_note';
    public const TYPE_VOID = 'void';
    public const TYPE_CARRY_FORWARD = 'carry_forward';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_FEE_TRANSFER = 'fee_transfer';
    public const TYPE_PAYMENT_TRANSFER = 'payment_transfer';

    protected $fillable = [
        'branch_id',
        'student_id',
        'academic_year_id',
        'entry_date',
        'entry_type',
        'reference_type',
        'reference_id',
        'debit',
        'credit',
        'running_balance',
        'description',
        'created_by',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
        'running_balance' => 'decimal:2',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
