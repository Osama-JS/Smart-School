<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class LeaveType extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'branch_id',
        'name',
        'default_days',
        'is_paid',
        'requires_balance',
        'max_days_per_request',
        'allow_exception',
        'requires_attachment',
        'is_active',
    ];

    protected $casts = [
        'default_days'         => 'integer',
        'max_days_per_request' => 'integer',
        'is_paid'              => 'boolean',
        'requires_balance'     => 'boolean',
        'allow_exception'      => 'boolean',
        'requires_attachment'  => 'boolean',
        'is_active'            => 'boolean',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function balances()
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaves()
    {
        return $this->hasMany(Leave::class);
    }

    public function scopeForBranchOrGlobal(Builder $query, ?int $branchId): Builder
    {
        if (! $branchId) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($branchId) {
            $q->where('branch_id', $branchId)
              ->orWhereNull('branch_id');
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        static $hasActiveColumn = null;
        if ($hasActiveColumn === null) {
            $hasActiveColumn = Schema::hasColumn('leave_types', 'is_active');
        }

        if ($hasActiveColumn) {
            $query->where('is_active', true);
        }

        return $query;
    }
}
