<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscountRule extends Model
{
    use BelongsToBranch, LogsActivity;

    public const TYPE_PERCENTAGE = 'percentage';
    public const TYPE_FIXED = 'fixed';

    public const KIND_MANUAL = 'manual';
    public const KIND_SIBLING = 'sibling';
    public const KIND_STAFF_CHILD = 'staff_child';
    public const KIND_MERIT = 'merit';
    public const KIND_EARLY_PAYMENT = 'early_payment';

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'type',
        'value',
        'rule_kind',
        'sibling_min_count',
        'sibling_tiers',
        'max_amount',
        'applicable_fee_type_ids',
        'valid_from',
        'valid_until',
        'requires_approval',
        'is_stackable',
        'auto_apply',
        'priority',
        'is_active',
        'description',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'sibling_min_count' => 'integer',
        'sibling_tiers' => 'array',
        'max_amount' => 'decimal:2',
        'applicable_fee_type_ids' => 'array',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'requires_approval' => 'boolean',
        'is_stackable' => 'boolean',
        'auto_apply' => 'boolean',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    public function studentDiscounts(): HasMany
    {
        return $this->hasMany(StudentDiscount::class);
    }

    public function discountPlanRules(): HasMany
    {
        return $this->hasMany(DiscountPlanRule::class);
    }

    public function isValidOnDate(?string $date = null): bool
    {
        $target = $date ? date('Y-m-d', strtotime($date)) : now()->toDateString();

        if ($this->valid_from !== null && $target < $this->valid_from->toDateString()) {
            return false;
        }

        if ($this->valid_until !== null && $target > $this->valid_until->toDateString()) {
            return false;
        }

        return true;
    }

    public function resolveSiblingTierValue(int $rank): ?float
    {
        $tiers = $this->sibling_tiers;
        if (is_array($tiers) && !empty($tiers)) {
            $normalized = [];
            foreach ($tiers as $tier) {
                $tierRank = isset($tier['rank']) ? (int) $tier['rank'] : 0;
                $tierValue = isset($tier['value']) ? (float) $tier['value'] : 0.0;
                if ($tierRank > 0 && $tierValue >= 0) {
                    $normalized[] = ['rank' => $tierRank, 'value' => $tierValue];
                }
            }

            usort($normalized, fn ($a, $b) => $a['rank'] <=> $b['rank']);

            $matched = null;
            foreach ($normalized as $tier) {
                if ($tier['rank'] <= $rank) {
                    $matched = $tier['value'];
                }
            }

            return $matched !== null && $matched > 0 ? $matched : null;
        }

        $minCount = (int) ($this->sibling_min_count ?? 2);

        return $rank >= $minCount ? (float) $this->value : null;
    }
}
