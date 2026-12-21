<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeType extends Model
{
    use BelongsToBranch, LogsActivity;

    public const CATEGORY_TUITION = 'tuition';
    public const CATEGORY_REGISTRATION = 'registration';
    public const CATEGORY_BOOKS = 'books';
    public const CATEGORY_TRANSPORT = 'transport';
    public const CATEGORY_UNIFORM = 'uniform';
    public const CATEGORY_ACTIVITY = 'activity';
    public const CATEGORY_OTHER = 'other';

    public const FREQ_ANNUAL = 'annual';
    public const FREQ_SEMESTER = 'semester';
    public const FREQ_MONTHLY = 'monthly';
    public const FREQ_ONE_TIME = 'one_time';

    public const SCOPE_ALL = 'all';
    public const SCOPE_NEW_ONLY = 'new_only';
    public const SCOPE_RETURNING_ONLY = 'returning_only';
    public const SCOPE_TRANSPORT_ONLY = 'transport_only';

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'category',
        'billing_frequency',
        'student_scope',
        'is_taxable',
        'is_mandatory',
        'is_discountable',
        'is_refundable',
        'is_active',
        'sort_order',
        'description',
    ];

    protected $casts = [
        'is_taxable' => 'boolean',
        'is_mandatory' => 'boolean',
        'is_discountable' => 'boolean',
        'is_refundable' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(StudentInvoiceItem::class);
    }

    public function feePlanItems(): HasMany
    {
        return $this->hasMany(FeePlanItem::class);
    }
}
