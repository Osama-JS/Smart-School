<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationApprovalRule extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'name',
        'description',
        'branch_id',
        'priority',
        'conditions',
        'is_fallback',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'conditions' => 'array',
        'priority' => 'integer',
        'is_fallback' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(NotificationApprovalRuleStep::class, 'approval_rule_id')
            ->orderBy('step_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForBranch(Builder $query, ?int $branchId): Builder
    {
        return $query->where(function (Builder $q) use ($branchId) {
            $q->whereNull('branch_id');
            if ($branchId !== null) {
                $q->orWhere('branch_id', $branchId);
            }
        });
    }
}
