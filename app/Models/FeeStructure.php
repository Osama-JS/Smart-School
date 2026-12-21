<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeStructure extends Model
{
    use BelongsToBranch, LogsActivity;

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'fee_type_id',
        'section_id',
        'grade_id',
        'amount',
        'tax_rate_override',
        'applies_only_to_transport_subscribers',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'tax_rate_override' => 'decimal:2',
        'applies_only_to_transport_subscribers' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(StudentInvoiceItem::class);
    }
}
