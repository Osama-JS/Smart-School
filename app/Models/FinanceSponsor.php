<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceSponsor extends Model
{
    use BelongsToBranch, LogsActivity;

    public const TYPE_CHARITY = 'charity';
    public const TYPE_COMPANY = 'company';
    public const TYPE_GOVERNMENT = 'government';
    public const TYPE_INDIVIDUAL = 'individual';

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'sponsor_type',
        'contact_person',
        'phone',
        'email',
        'address',
        'annual_budget_cap',
        'is_active',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'annual_budget_cap' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function sponsorships(): HasMany
    {
        return $this->hasMany(FinanceSponsorStudent::class, 'sponsor_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinanceSponsorPayment::class, 'sponsor_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(FinanceSponsorLedgerEntry::class, 'sponsor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
