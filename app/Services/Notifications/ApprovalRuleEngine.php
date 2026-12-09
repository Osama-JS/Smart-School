<?php

namespace App\Services\Notifications;

use App\Models\NotificationApprovalDelegation;
use App\Models\NotificationApprovalRule;
use App\Models\NotificationApprovalRuleStep;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationCampaign;
use App\Models\NotificationSenderPolicy;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Support\NotificationPermissions as NP;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ApprovalRuleEngine
{
    private const CROSS_BRANCH_ROLES = [
        'مدير النظام',
        'رئيس مجلس الإدارة',
        'رئيس مجلس الأدارة',
        'مدير عام',
        'المدير التنفيذي',
    ];

    /**
     * تقييم قواعد الاعتماد لحملة إشعار وتحديد السلسلة المطلوبة
     *
     * @return array{requires_approval: bool, reason: string, matched_rule: ?NotificationApprovalRule, steps: array<int, array<string, mixed>>}
     */
    public function evaluate(NotificationCampaign $campaign, User $sender, ?NotificationSenderPolicy $policy = null): array
    {
        $policy = $policy ?? NotificationSenderPolicy::forUser($sender);

        // 1. الإرسال الطارئ يتجاوز الاعتماد المسبق مع تسجيل مراجعة لاحقة
        if ($campaign->is_emergency && $sender->hasPermission(NP::SEND_EMERGENCY) && trim((string) $campaign->emergency_reason) !== '') {
            return [
                'requires_approval' => false,
                'reason' => 'إرسال طارئ (مع مراجعة لاحقة)',
                'matched_rule' => null,
                'steps' => [],
            ];
        }

        // 2. القالب المعتمد مسبقاً يتجاوز الاعتماد إذا لم يتم تغيير المحتوى المقفل
        if ($campaign->template_id) {
            $template = NotificationTemplate::active()->find($campaign->template_id);
            if ($template && $template->is_pre_approved) {
                $contentUnchanged = !$template->lock_content
                    || ($campaign->title === $template->title && $campaign->message === $template->message);

                if ($contentUnchanged) {
                    return [
                        'requires_approval' => false,
                        'reason' => 'قالب معتمد مسبقاً',
                        'matched_rule' => null,
                        'steps' => [],
                    ];
                }
            }
        }

        // 3. سياسة دور لا يتطلب اعتماداً أبداً (مع التحقق من سقف المستلمين)
        $withinDirectLimit = $policy?->max_recipients_without_approval === null
            || $campaign->estimated_recipients <= $policy->max_recipients_without_approval;

        if ($policy && $policy->requires_approval === NotificationSenderPolicy::APPROVAL_NEVER && $sender->hasPermission(NP::SEND_DIRECT) && $withinDirectLimit) {
            return [
                'requires_approval' => false,
                'reason' => 'إرسال مباشر وفق سياسة الدور',
                'matched_rule' => null,
                'steps' => [],
            ];
        }

        $policyForcesApproval = ($policy?->requires_approval === NotificationSenderPolicy::APPROVAL_ALWAYS)
            || ($policy?->max_recipients_without_approval !== null && $campaign->estimated_recipients > $policy->max_recipients_without_approval);

        // 4. تقييم القواعد النشطة مرتبة بالأولوية
        $rules = NotificationApprovalRule::active()
            ->forBranch($campaign->branch_id !== null ? (int) $campaign->branch_id : null)
            ->with('steps')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $standardRules = $rules->where('is_fallback', false);
        $fallbackRule = $rules->firstWhere('is_fallback', true);

        foreach ($standardRules as $rule) {
            if (!$this->matchesRule($rule, $campaign, $sender)) {
                continue;
            }

            if ($rule->steps->isEmpty()) {
                if (!$policyForcesApproval) {
                    return [
                        'requires_approval' => false,
                        'reason' => $rule->name,
                        'matched_rule' => $rule,
                        'steps' => [],
                    ];
                }
                continue;
            }

            return [
                'requires_approval' => true,
                'reason' => $rule->name,
                'matched_rule' => $rule,
                'steps' => $this->formatRuleSteps($rule),
            ];
        }

        // 5. Fallback
        if (!$policyForcesApproval && $sender->hasPermission(NP::SEND_DIRECT)) {
            return [
                'requires_approval' => false,
                'reason' => 'صلاحية الإرسال المباشر',
                'matched_rule' => null,
                'steps' => [],
            ];
        }

        if ($fallbackRule && $fallbackRule->steps->isNotEmpty()) {
            return [
                'requires_approval' => true,
                'reason' => $fallbackRule->name,
                'matched_rule' => $fallbackRule,
                'steps' => $this->formatRuleSteps($fallbackRule),
            ];
        }

        return [
            'requires_approval' => true,
            'reason' => 'اعتماد مدير الفرع الافتراضي',
            'matched_rule' => null,
            'steps' => [[
                'step_order' => 1,
                'title' => 'اعتماد مدير الفرع',
                'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                'approver_value' => 'مدير الفرع',
                'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                'sla_hours' => 24,
            ]],
        ];
    }

    public function matchesRule(NotificationApprovalRule $rule, NotificationCampaign $campaign, User $sender): bool
    {
        $cond = $rule->conditions ?? [];
        if (empty($cond)) {
            return true;
        }

        if (isset($cond['source']) && $campaign->source !== $cond['source']) {
            return false;
        }

        if (!empty($cond['auto_type_keys']) && !in_array($campaign->auto_type_key, (array) $cond['auto_type_keys'], true)) {
            return false;
        }

        $senderRoleName = $sender->role?->name;

        if (!empty($cond['sender_roles']) && !in_array($senderRoleName, (array) $cond['sender_roles'], true)) {
            return false;
        }

        if (!empty($cond['exclude_sender_roles']) && in_array($senderRoleName, (array) $cond['exclude_sender_roles'], true)) {
            return false;
        }

        if (!empty($cond['target_types']) && !in_array($campaign->target_type, (array) $cond['target_types'], true)) {
            return false;
        }

        if (!empty($cond['target_roles']) && !in_array($campaign->target_role, (array) $cond['target_roles'], true)) {
            return false;
        }

        if (isset($cond['min_recipients']) && (int) $campaign->estimated_recipients < (int) $cond['min_recipients']) {
            return false;
        }

        if (!empty($cond['types']) && !in_array($campaign->type, (array) $cond['types'], true)) {
            return false;
        }

        if (!empty($cond['channels'])) {
            $enabledChannels = array_keys(array_filter((array) ($campaign->channels ?? []), fn ($v) => (bool) $v));
            $intersect = array_intersect($enabledChannels, (array) $cond['channels']);
            if (empty($intersect)) {
                return false;
            }
        }

        if (array_key_exists('multi_branch', $cond)) {
            $branchIds = (array) ($campaign->target_payload['branch_ids'] ?? []);
            $isMulti = ($campaign->target_type === 'multi_branch') || (count($branchIds) > 1);
            if ($isMulti !== (bool) $cond['multi_branch']) {
                return false;
            }
        }

        if (array_key_exists('outside_working_hours', $cond)) {
            $now = now();
            $outside = $now->isFriday() || $now->isSaturday() || $now->hour < 7 || $now->hour >= 15;
            if ($outside !== (bool) $cond['outside_working_hours']) {
                return false;
            }
        }

        if (array_key_exists('sender_has_direct_permission', $cond)) {
            if ($sender->hasPermission(NP::SEND_DIRECT) !== (bool) $cond['sender_has_direct_permission']) {
                return false;
            }
        }

        return true;
    }

    /**
     * المعتمدون الأساسيون لمرحلة اعتماد (مع استبعاد المنشئ لضمان فصل المهام)
     */
    public function resolvePrimaryApprovers(NotificationApprovalStep $step, NotificationCampaign $campaign): Collection
    {
        $query = User::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->where('id', '!=', $campaign->created_by);

        $type = $step->approver_type;
        $value = $step->approver_value;

        if ($type === NotificationApprovalRuleStep::TYPE_ROLE) {
            $query->whereHas('role', function (Builder $rq) use ($value) {
                $rq->where('name', $value);
            });
            if (!in_array($value, self::CROSS_BRANCH_ROLES, true) && $campaign->branch_id !== null) {
                $query->where('branch_id', $campaign->branch_id);
            }
            return $query->get();
        }

        if ($type === NotificationApprovalRuleStep::TYPE_PERMISSION) {
            $query->where(function (Builder $q) use ($value) {
                $q->whereHas('role.permissions', function (Builder $pq) use ($value) {
                    $pq->where('name', $value);
                });
                if ($value === NP::FINAL_APPROVE) {
                    $q->orWhereHas('role', function (Builder $rq) {
                        $rq->whereIn('name', ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام']);
                    });
                }
            });
            if ($value !== NP::FINAL_APPROVE && $campaign->branch_id !== null) {
                $query->where('branch_id', $campaign->branch_id);
            }
            return $query->get();
        }

        if ($type === NotificationApprovalRuleStep::TYPE_USER) {
            $userId = (int) $value;
            if ($userId <= 0 || $userId === (int) $campaign->created_by) {
                return collect();
            }
            return $query->where('id', $userId)->get();
        }

        if ($type === NotificationApprovalRuleStep::TYPE_DIRECT_MANAGER) {
            $managerUserIds = $campaign->creator?->employee?->getAllManagerUserIds() ?? [];
            $managerUserIds = array_values(array_filter(
                $managerUserIds,
                fn (int $uid) => $uid !== (int) $campaign->created_by
            ));
            if (empty($managerUserIds)) {
                return collect();
            }
            return $query->whereIn('id', $managerUserIds)->get();
        }

        return collect();
    }

    /**
     * المعتمدون المؤهلون شاملة المفوضين النشطين
     */
    public function resolveEligibleApprovers(NotificationApprovalStep $step, NotificationCampaign $campaign): Collection
    {
        $primary = $this->resolvePrimaryApprovers($step, $campaign);
        $primaryIds = $primary->pluck('id')->all();

        if (empty($primaryIds)) {
            return $primary;
        }

        $delegateIds = NotificationApprovalDelegation::currentlyActive()
            ->whereIn('delegator_id', $primaryIds)
            ->pluck('delegate_id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === (int) $campaign->created_by)
            ->unique()
            ->values()
            ->all();

        if (empty($delegateIds)) {
            return $primary;
        }

        $delegates = User::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->whereIn('id', $delegateIds)
            ->get();

        return $primary->merge($delegates)->unique('id')->values();
    }

    /**
     * التحقق من أحقية مستخدم في اتخاذ قرار على مرحلة اعتماد
     *
     * @return array{allowed: bool, on_behalf_of: ?int, executive_override: bool, reason: ?string}
     */
    public function canUserActOnStep(User $actor, NotificationApprovalStep $step, NotificationCampaign $campaign): array
    {
        if ((int) $actor->id === (int) $campaign->created_by) {
            return [
                'allowed' => false,
                'on_behalf_of' => null,
                'executive_override' => false,
                'reason' => 'لا يجوز لمنشئ الإشعار اعتماده بنفسه (فصل المهام).',
            ];
        }

        $primary = $this->resolvePrimaryApprovers($step, $campaign);
        if ($primary->contains('id', $actor->id)) {
            return [
                'allowed' => true,
                'on_behalf_of' => null,
                'executive_override' => false,
                'reason' => null,
            ];
        }

        $primaryIds = $primary->pluck('id')->all();
        if (!empty($primaryIds)) {
            $delegation = NotificationApprovalDelegation::currentlyActive()
                ->where('delegate_id', $actor->id)
                ->whereIn('delegator_id', $primaryIds)
                ->first();

            if ($delegation) {
                return [
                    'allowed' => true,
                    'on_behalf_of' => (int) $delegation->delegator_id,
                    'executive_override' => false,
                    'reason' => null,
                ];
            }
        }

        if ($actor->isChairman()) {
            return [
                'allowed' => true,
                'on_behalf_of' => null,
                'executive_override' => true,
                'reason' => null,
            ];
        }

        return [
            'allowed' => false,
            'on_behalf_of' => null,
            'executive_override' => false,
            'reason' => 'غير مصرح لك باتخاذ قرار على هذه المرحلة من الاعتماد.',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formatRuleSteps(NotificationApprovalRule $rule): array
    {
        return $rule->steps->map(fn (NotificationApprovalRuleStep $s) => [
            'step_order' => (int) $s->step_order,
            'title' => $s->title,
            'approver_type' => $s->approver_type,
            'approver_value' => $s->approver_value,
            'decision_mode' => $s->decision_mode,
            'sla_hours' => $s->sla_hours,
        ])->values()->all();
    }
}
