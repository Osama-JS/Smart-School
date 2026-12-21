<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceBillingBatch extends Model
{
    use BelongsToBranch, LogsActivity;

    public const MODE_ANNUAL = 'annual';
    public const MODE_SUPPLEMENTARY = 'supplementary';

    public const SUPP_APPEND = 'append_existing';
    public const SUPP_SEPARATE = 'separate_invoice';

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PARTIALLY_REVERSED = 'partially_reversed';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'batch_number',
        'mode',
        'supplementary_mode',
        'section_id',
        'grade_id',
        'division_id',
        'fee_plan_id',
        'installment_plan_id',
        'fee_type_id',
        'issue_date',
        'proration_percent',
        'target_count',
        'created_count',
        'updated_count',
        'skipped_count',
        'total_amount',
        'status',
        'notify_parents',
        'notified_at',
        'scope_summary',
        'notes',
        'created_by',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'proration_percent' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'notify_parents' => 'boolean',
        'notified_at' => 'datetime',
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

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function feePlan(): BelongsTo
    {
        return $this->belongsTo(FeePlan::class);
    }

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(StudentInvoice::class, 'billing_batch_id');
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
