<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceSponsorLedgerEntry extends Model
{
    use BelongsToBranch;

    public const TYPE_SPONSORSHIP = 'sponsorship';
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_VOID = 'void';

    protected $fillable = [
        'branch_id',
        'sponsor_id',
        'academic_year_id',
        'student_id',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
