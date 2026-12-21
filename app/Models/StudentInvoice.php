<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentInvoice extends Model
{
    use BelongsToBranch, LogsActivity;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID = 'paid';
    public const STATUS_OVERDUE = 'overdue';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'branch_id',
        'student_id',
        'enrollment_id',
        'academic_year_id',
        'installment_plan_id',
        'billing_batch_id',
        'invoice_number',
        'issue_date',
        'subtotal',
        'discount_total',
        'tax_total',
        'carry_forward_amount',
        'net_total',
        'paid_total',
        'remaining_balance',
        'status',
        'is_tax_exempt',
        'notes',
        'created_by',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'carry_forward_amount' => 'decimal:2',
        'net_total' => 'decimal:2',
        'paid_total' => 'decimal:2',
        'remaining_balance' => 'decimal:2',
        'is_tax_exempt' => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class);
    }

    public function billingBatch(): BelongsTo
    {
        return $this->belongsTo(FinanceBillingBatch::class, 'billing_batch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StudentInvoiceItem::class, 'invoice_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(StudentInstallment::class, 'invoice_id')->orderBy('installment_number');
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(StudentDiscount::class, 'invoice_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'invoice_id');
    }

    public function bankTransferSubmissions(): HasMany
    {
        return $this->hasMany(BankTransferSubmission::class, 'invoice_id');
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
