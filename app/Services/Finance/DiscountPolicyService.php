<?php

namespace App\Services\Finance;

use App\Models\DiscountPlan;
use App\Models\DiscountRule;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use Illuminate\Support\Facades\DB;

class DiscountPolicyService
{
    public function resolveActivePlan(
        int $branchId,
        int $academicYearId,
        ?int $planId = null,
        ?int $gradeId = null,
        ?int $sectionId = null
    ): ?DiscountPlan {
        if ($planId !== null) {
            return DiscountPlan::withoutGlobalScope('branch_isolation')
                ->with('planRules.discountRule')
                ->where('branch_id', $branchId)
                ->find($planId);
        }

        $plans = DiscountPlan::withoutGlobalScope('branch_isolation')
            ->with('planRules.discountRule')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        if ($plans->isEmpty()) {
            return null;
        }

        if ($gradeId !== null) {
            $gradeMatch = $plans->firstWhere('grade_id', $gradeId);
            if ($gradeMatch) {
                return $gradeMatch;
            }
        }

        if ($sectionId !== null) {
            $sectionMatch = $plans->first(fn (DiscountPlan $p) => $p->section_id == $sectionId && $p->grade_id === null);
            if ($sectionMatch) {
                return $sectionMatch;
            }
        }

        return $plans->first(fn (DiscountPlan $p) => $p->grade_id === null && $p->section_id === null && $p->is_default)
            ?? $plans->first(fn (DiscountPlan $p) => $p->grade_id === null && $p->section_id === null);
    }

    public function resolveStudentSiblingRank(Student $student, int $academicYearId): int
    {
        $parentIds = DB::table('parent_student')
            ->where('student_id', $student->id)
            ->pluck('parent_id')
            ->all();

        if (empty($parentIds)) {
            return 1;
        }

        $siblingStudentIds = DB::table('parent_student')
            ->whereIn('parent_id', $parentIds)
            ->pluck('student_id')
            ->unique()
            ->values()
            ->all();

        $activeSiblings = Enrollment::whereIn('student_id', $siblingStudentIds)
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'active')
            ->distinct()
            ->orderBy('student_id')
            ->pluck('student_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $idx = array_search((int) $student->id, $activeSiblings, true);

        return $idx === false ? 1 : ($idx + 1);
    }

    public function computeApplicableBase(array $items, ?array $applicableFeeTypeIds = null): float
    {
        $filterIds = is_array($applicableFeeTypeIds) && !empty($applicableFeeTypeIds)
            ? array_map('intval', $applicableFeeTypeIds)
            : null;

        $sum = 0.0;
        foreach ($items as $item) {
            $lineBase = (float) ($item['line_base'] ?? $item['amount'] ?? 0);
            if ($lineBase <= 0) {
                continue;
            }

            if ($filterIds !== null) {
                $ftId = isset($item['fee_type_id']) ? (int) $item['fee_type_id'] : 0;
                if ($ftId > 0 && in_array($ftId, $filterIds, true)) {
                    $sum += $lineBase;
                }
            } else {
                $isDiscountable = array_key_exists('is_discountable', $item) ? (bool) $item['is_discountable'] : true;
                if ($isDiscountable) {
                    $sum += $lineBase;
                }
            }
        }

        return round(max(0.0, $sum), 2);
    }

    public function computeSingleAmount(string $type, float $value, float $baseAmount, ?float $maxAmount = null): float
    {
        if ($baseAmount <= 0 || $value <= 0) {
            return 0.0;
        }

        $calculated = $type === DiscountRule::TYPE_PERCENTAGE
            ? round($baseAmount * ($value / 100.0), 2)
            : round($value, 2);

        if ($maxAmount !== null && $maxAmount > 0 && $calculated > $maxAmount) {
            $calculated = round($maxAmount, 2);
        }

        return max(0.0, min($calculated, $baseAmount));
    }

    public function evaluateCandidates(array $candidates, float $totalDiscountableBase, ?DiscountPlan $plan = null): array
    {
        $validCandidates = array_values(array_filter(
            $candidates,
            fn ($c) => (float) ($c['calculated_amount'] ?? 0) > 0
        ));

        if (empty($validCandidates)) {
            return [
                'stacking_policy' => $plan?->stacking_policy ?? DiscountPlan::STACK_HIGHEST_ONLY,
                'applied' => [],
                'total_discount' => 0.0,
                'cap_applied' => false,
                'cap_limit' => null,
            ];
        }

        $policy = $plan?->stacking_policy ?? DiscountPlan::STACK_HIGHEST_ONLY;
        $selected = [];

        if ($policy === DiscountPlan::STACK_HIGHEST_ONLY) {
            usort($validCandidates, fn ($a, $b) => (float) $b['calculated_amount'] <=> (float) $a['calculated_amount']);
            $selected = [$validCandidates[0]];
        } elseif ($policy === DiscountPlan::STACK_ADDITIVE) {
            $stackables = array_values(array_filter($validCandidates, fn ($c) => !empty($c['is_stackable'])));
            $nonStackables = array_values(array_filter($validCandidates, fn ($c) => empty($c['is_stackable'])));

            $stackSum = array_sum(array_column($stackables, 'calculated_amount'));
            $bestNon = null;
            if (!empty($nonStackables)) {
                usort($nonStackables, fn ($a, $b) => (float) $b['calculated_amount'] <=> (float) $a['calculated_amount']);
                $bestNon = $nonStackables[0];
            }

            if ($bestNon !== null && (float) $bestNon['calculated_amount'] > $stackSum) {
                $selected = [$bestNon];
            } else {
                usort($stackables, fn ($a, $b) => ((int) ($a['priority'] ?? 10)) <=> ((int) ($b['priority'] ?? 10)));
                $selected = $stackables;
            }
        } elseif ($policy === DiscountPlan::STACK_COMPOUNDED) {
            $stackables = array_values(array_filter($validCandidates, fn ($c) => !empty($c['is_stackable'])));
            $nonStackables = array_values(array_filter($validCandidates, fn ($c) => empty($c['is_stackable'])));

            $bestNon = null;
            if (!empty($nonStackables)) {
                usort($nonStackables, fn ($a, $b) => (float) $b['calculated_amount'] <=> (float) $a['calculated_amount']);
                $bestNon = $nonStackables[0];
            }

            usort($stackables, fn ($a, $b) => ((int) ($a['priority'] ?? 10)) <=> ((int) ($b['priority'] ?? 10)));

            $compounded = [];
            $remainingBase = $totalDiscountableBase;
            $compoundedSum = 0.0;

            foreach ($stackables as $cand) {
                $candBase = (float) ($cand['applicable_base'] ?? $totalDiscountableBase);
                $baseForCand = max(0.0, min($remainingBase, round($candBase - $compoundedSum, 2)));
                $amt = $this->computeSingleAmount(
                    $cand['type'],
                    (float) $cand['value'],
                    $baseForCand,
                    isset($cand['max_amount']) && $cand['max_amount'] !== null ? (float) $cand['max_amount'] : null
                );

                if ($amt > 0) {
                    $cand['calculated_amount'] = $amt;
                    $compounded[] = $cand;
                    $remainingBase = max(0.0, round($remainingBase - $amt, 2));
                    $compoundedSum = round($compoundedSum + $amt, 2);
                }
            }

            if ($bestNon !== null && (float) $bestNon['calculated_amount'] > $compoundedSum) {
                $selected = [$bestNon];
            } else {
                $selected = $compounded;
            }
        }

        // Enforce student discount cap (never exceed totalDiscountableBase either)
        $capCandidates = [];
        if ($totalDiscountableBase > 0) {
            $capCandidates[] = $totalDiscountableBase;
        }
        if ($plan && $plan->max_total_discount_percent !== null && (float) $plan->max_total_discount_percent > 0) {
            $capCandidates[] = round($totalDiscountableBase * ((float) $plan->max_total_discount_percent / 100.0), 2);
        }
        if ($plan && $plan->max_total_discount_amount !== null && (float) $plan->max_total_discount_amount > 0) {
            $capCandidates[] = round((float) $plan->max_total_discount_amount, 2);
        }

        $capLimit = !empty($capCandidates) ? min($capCandidates) : null;
        $capApplied = false;
        $runningTotal = 0.0;
        $applied = [];

        foreach ($selected as $cand) {
            $amt = round((float) $cand['calculated_amount'], 2);
            if ($capLimit !== null && ($runningTotal + $amt) > $capLimit) {
                $allowed = max(0.0, round($capLimit - $runningTotal, 2));
                $amt = $allowed;
                $capApplied = true;
            }

            if ($amt > 0) {
                $cand['calculated_amount'] = $amt;
                $applied[] = $cand;
                $runningTotal = round($runningTotal + $amt, 2);
            }
        }

        return [
            'stacking_policy' => $policy,
            'applied' => $applied,
            'total_discount' => $runningTotal,
            'cap_applied' => $capApplied,
            'cap_limit' => $capLimit,
        ];
    }

    public function evaluateAutomaticDiscounts(
        Student $student,
        int $branchId,
        int $academicYearId,
        array $items,
        ?int $discountPlanId = null,
        ?string $asOfDate = null,
        ?int $gradeId = null,
        ?int $sectionId = null
    ): array {
        $plan = $this->resolveActivePlan($branchId, $academicYearId, $discountPlanId, $gradeId, $sectionId);
        $totalDiscountableBase = $this->computeApplicableBase($items, null);

        $ruleEntries = [];
        if ($plan && $plan->planRules->isNotEmpty()) {
            foreach ($plan->planRules as $pr) {
                if ($pr->discountRule && $pr->discountRule->is_active) {
                    $ruleEntries[] = [
                        'rule' => $pr->discountRule,
                        'override_value' => $pr->override_value !== null ? (float) $pr->override_value : null,
                        'override_max_amount' => $pr->override_max_amount !== null ? (float) $pr->override_max_amount : null,
                    ];
                }
            }
        } else {
            $fallbackRules = DiscountRule::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->where('auto_apply', true)
                        ->orWhere('rule_kind', DiscountRule::KIND_SIBLING);
                })
                ->orderBy('priority')
                ->orderByDesc('value')
                ->get();

            foreach ($fallbackRules as $r) {
                $ruleEntries[] = [
                    'rule' => $r,
                    'override_value' => null,
                    'override_max_amount' => null,
                ];
            }
        }

        $candidates = [];
        $siblingRank = null;

        foreach ($ruleEntries as $entry) {
            /** @var DiscountRule $rule */
            $rule = $entry['rule'];
            if (!$rule->isValidOnDate($asOfDate)) {
                continue;
            }

            $effectiveValue = $entry['override_value'] ?? (float) $rule->value;
            $effectiveMax = $entry['override_max_amount'] ?? ($rule->max_amount !== null ? (float) $rule->max_amount : null);
            $reason = 'خصم تلقائي وفق السياسة المعتمدة';

            if ($rule->rule_kind === DiscountRule::KIND_SIBLING) {
                $siblingRank = $siblingRank ?? $this->resolveStudentSiblingRank($student, $academicYearId);
                $tierVal = $entry['override_value'] !== null && empty($rule->sibling_tiers)
                    ? ($siblingRank >= ($rule->sibling_min_count ?? 2) ? $entry['override_value'] : null)
                    : $rule->resolveSiblingTierValue($siblingRank);

                if ($tierVal === null || $tierVal <= 0) {
                    continue;
                }
                $effectiveValue = $tierVal;
                $reason = "خصم إخوة تلقائي (ترتيب الأخ: {$siblingRank})";
            } elseif (!$rule->auto_apply) {
                continue;
            }

            $applicableBase = $this->computeApplicableBase($items, $rule->applicable_fee_type_ids);
            if ($applicableBase <= 0) {
                continue;
            }

            $calc = $this->computeSingleAmount($rule->type, $effectiveValue, $applicableBase, $effectiveMax);
            if ($calc <= 0) {
                continue;
            }

            $candidates[] = [
                'discount_rule_id' => $rule->id,
                'title' => $rule->name,
                'rule_kind' => $rule->rule_kind,
                'type' => $rule->type,
                'value' => $effectiveValue,
                'max_amount' => $effectiveMax,
                'applicable_base' => $applicableBase,
                'calculated_amount' => $calc,
                'is_stackable' => (bool) $rule->is_stackable,
                'priority' => (int) $rule->priority,
                'requires_approval' => (bool) $rule->requires_approval,
                'reason' => $reason,
            ];
        }

        $result = $this->evaluateCandidates($candidates, $totalDiscountableBase, $plan);
        $result['plan'] = $plan;
        $result['sibling_rank'] = $siblingRank;

        return $result;
    }

    public function getPlanBudgetUsage(DiscountPlan $plan): array
    {
        $baseQuery = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $plan->branch_id)
            ->whereHas('invoice', function ($q) use ($plan) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('academic_year_id', $plan->academic_year_id)
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
            });

        $approvedUsed = round((float) (clone $baseQuery)->where('status', StudentDiscount::STATUS_APPROVED)->sum('calculated_amount'), 2);
        $pendingAmount = round((float) (clone $baseQuery)->where('status', StudentDiscount::STATUS_PENDING)->sum('calculated_amount'), 2);
        $budgetCap = $plan->budget_cap !== null ? round((float) $plan->budget_cap, 2) : null;
        $remaining = $budgetCap !== null ? max(0.0, round($budgetCap - $approvedUsed, 2)) : null;
        $usagePercent = ($budgetCap !== null && $budgetCap > 0)
            ? round(min(100.0, ($approvedUsed / $budgetCap) * 100.0), 1)
            : null;

        return [
            'budget_cap' => $budgetCap,
            'approved_used' => $approvedUsed,
            'pending_amount' => $pendingAmount,
            'remaining' => $remaining,
            'usage_percent' => $usagePercent,
            'is_exceeded' => $budgetCap !== null && $approvedUsed > $budgetCap,
        ];
    }

    public function simulateDiscountPolicy(int $branchId, int $academicYearId, array $params): array
    {
        $tuitionAmount = max(0.0, round((float) ($params['tuition_amount'] ?? 0), 2));
        $siblingRank = max(1, min(10, (int) ($params['sibling_rank'] ?? 1)));
        $selectedRuleIds = array_map('intval', $params['selected_rule_ids'] ?? []);
        $asOfDate = $params['as_of_date'] ?? now()->toDateString();
        $planId = !empty($params['discount_plan_id']) ? (int) $params['discount_plan_id'] : null;

        $plan = $this->resolveActivePlan($branchId, $academicYearId, $planId);

        $items = [];
        if (!empty($params['fee_type_amounts']) && is_array($params['fee_type_amounts'])) {
            foreach ($params['fee_type_amounts'] as $entry) {
                $amt = round((float) ($entry['amount'] ?? 0), 2);
                if ($amt > 0) {
                    $items[] = [
                        'fee_type_id' => $entry['fee_type_id'] ?? null,
                        'line_base' => $amt,
                        'is_discountable' => array_key_exists('is_discountable', $entry) ? (bool) $entry['is_discountable'] : true,
                    ];
                }
            }
        } else {
            $items[] = [
                'fee_type_id' => null,
                'line_base' => $tuitionAmount,
                'is_discountable' => true,
            ];
        }

        $totalGross = round(array_sum(array_column($items, 'line_base')), 2);
        $totalDiscountableBase = $this->computeApplicableBase($items, null);

        $ruleMap = [];
        if ($plan && $plan->planRules->isNotEmpty()) {
            foreach ($plan->planRules as $pr) {
                if ($pr->discountRule && $pr->discountRule->is_active) {
                    $ruleMap[$pr->discountRule->id] = [
                        'rule' => $pr->discountRule,
                        'override_value' => $pr->override_value !== null ? (float) $pr->override_value : null,
                        'override_max_amount' => $pr->override_max_amount !== null ? (float) $pr->override_max_amount : null,
                    ];
                }
            }
        }

        if (!empty($selectedRuleIds)) {
            $extras = DiscountRule::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereIn('id', $selectedRuleIds)
                ->where('is_active', true)
                ->get();
            foreach ($extras as $er) {
                if (!isset($ruleMap[$er->id])) {
                    $ruleMap[$er->id] = [
                        'rule' => $er,
                        'override_value' => null,
                        'override_max_amount' => null,
                    ];
                }
            }
        }

        if (empty($ruleMap)) {
            $defaults = DiscountRule::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('auto_apply', true)->orWhere('rule_kind', DiscountRule::KIND_SIBLING))
                ->get();
            foreach ($defaults as $dr) {
                $ruleMap[$dr->id] = [
                    'rule' => $dr,
                    'override_value' => null,
                    'override_max_amount' => null,
                ];
            }
        }

        $candidates = [];
        foreach ($ruleMap as $entry) {
            /** @var DiscountRule $rule */
            $rule = $entry['rule'];
            if (!$rule->isValidOnDate($asOfDate)) {
                continue;
            }

            $isExplicit = in_array($rule->id, $selectedRuleIds, true);
            $effectiveValue = $entry['override_value'] ?? (float) $rule->value;
            $effectiveMax = $entry['override_max_amount'] ?? ($rule->max_amount !== null ? (float) $rule->max_amount : null);

            if ($rule->rule_kind === DiscountRule::KIND_SIBLING) {
                $tierVal = $entry['override_value'] !== null && empty($rule->sibling_tiers)
                    ? ($siblingRank >= ($rule->sibling_min_count ?? 2) ? $entry['override_value'] : null)
                    : $rule->resolveSiblingTierValue($siblingRank);
                if ($tierVal === null || $tierVal <= 0) {
                    continue;
                }
                $effectiveValue = $tierVal;
            } elseif (!$rule->auto_apply && !$isExplicit) {
                continue;
            }

            $applicableBase = $this->computeApplicableBase($items, $rule->applicable_fee_type_ids);
            $calc = $this->computeSingleAmount($rule->type, $effectiveValue, $applicableBase, $effectiveMax);
            if ($calc > 0) {
                $candidates[] = [
                    'discount_rule_id' => $rule->id,
                    'title' => $rule->name,
                    'rule_kind' => $rule->rule_kind,
                    'type' => $rule->type,
                    'value' => $effectiveValue,
                    'max_amount' => $effectiveMax,
                    'applicable_base' => $applicableBase,
                    'calculated_amount' => $calc,
                    'is_stackable' => (bool) $rule->is_stackable,
                    'priority' => (int) $rule->priority,
                ];
            }
        }

        $eval = $this->evaluateCandidates($candidates, $totalDiscountableBase, $plan);

        return [
            'plan_name' => $plan?->name ?? 'بدون خطة محددة (افتراضي)',
            'stacking_policy' => $eval['stacking_policy'],
            'gross_total' => $totalGross,
            'discountable_base' => $totalDiscountableBase,
            'candidates' => $candidates,
            'applied' => $eval['applied'],
            'total_discount' => $eval['total_discount'],
            'cap_applied' => $eval['cap_applied'],
            'cap_limit' => $eval['cap_limit'],
            'net_total' => max(0.0, round($totalGross - $eval['total_discount'], 2)),
            'budget_usage' => $plan ? $this->getPlanBudgetUsage($plan) : null,
        ];
    }
}
