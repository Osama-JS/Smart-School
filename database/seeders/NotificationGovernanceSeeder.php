<?php

namespace Database\Seeders;

use App\Models\NotificationApprovalRule;
use App\Models\NotificationApprovalRuleStep;
use App\Models\NotificationSenderPolicy;
use App\Models\Role;
use Illuminate\Database\Seeder;

class NotificationGovernanceSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedSenderPolicies();
        $this->seedApprovalRules();
    }

    private function seedSenderPolicies(): void
    {
        $policiesByRole = [
            'مدير النظام' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions', 'multi_branch'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_ALL_BRANCHES,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_NEVER,
            ],
            'رئيس مجلس الإدارة' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions', 'multi_branch'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_ALL_BRANCHES,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_NEVER,
            ],
            'رئيس مجلس الأدارة' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions', 'multi_branch'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_ALL_BRANCHES,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_NEVER,
            ],
            'مدير عام' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions', 'multi_branch'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_ALL_BRANCHES,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_NEVER,
            ],
            'المدير التنفيذي' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions', 'multi_branch'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_ALL_BRANCHES,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_NEVER,
            ],
            'مدير الفرع' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_BRANCH,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_BY_RULES,
            ],
            'مدير فرع' => [
                'allowed_target_types' => ['all', 'role', 'users', 'divisions'],
                'allowed_target_roles' => null,
                'audience_scope' => NotificationSenderPolicy::SCOPE_BRANCH,
                'allowed_channels' => ['in_app', 'firebase', 'email', 'whatsapp'],
                'allowed_types' => ['general', 'important', 'warning'],
                'max_recipients_without_approval' => null,
                'daily_quota' => null,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_BY_RULES,
            ],
            'موجه' => [
                'allowed_target_types' => ['all', 'role', 'users'],
                'allowed_target_roles' => ['معلم', 'إداري', 'اداري'],
                'audience_scope' => NotificationSenderPolicy::SCOPE_OWN_SUBORDINATES,
                'allowed_channels' => ['in_app', 'firebase'],
                'allowed_types' => ['general', 'important'],
                'max_recipients_without_approval' => 0,
                'daily_quota' => 15,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_ALWAYS,
            ],
            'إداري' => [
                'allowed_target_types' => ['role', 'users', 'divisions'],
                'allowed_target_roles' => ['معلم', 'طالب', 'ولي أمر'],
                'audience_scope' => NotificationSenderPolicy::SCOPE_BRANCH,
                'allowed_channels' => ['in_app', 'firebase'],
                'allowed_types' => ['general', 'important'],
                'max_recipients_without_approval' => 0,
                'daily_quota' => 15,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_ALWAYS,
            ],
            'اداري' => [
                'allowed_target_types' => ['role', 'users', 'divisions'],
                'allowed_target_roles' => ['معلم', 'طالب', 'ولي أمر'],
                'audience_scope' => NotificationSenderPolicy::SCOPE_BRANCH,
                'allowed_channels' => ['in_app', 'firebase'],
                'allowed_types' => ['general', 'important'],
                'max_recipients_without_approval' => 0,
                'daily_quota' => 15,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_ALWAYS,
            ],
            'معلم' => [
                'allowed_target_types' => ['own_class_parents', 'divisions', 'users'],
                'allowed_target_roles' => ['ولي أمر'],
                'audience_scope' => NotificationSenderPolicy::SCOPE_OWN_CLASSES,
                'allowed_channels' => ['in_app', 'firebase'],
                'allowed_types' => ['general'],
                'max_recipients_without_approval' => 0,
                'daily_quota' => 10,
                'requires_approval' => NotificationSenderPolicy::APPROVAL_ALWAYS,
            ],
        ];

        foreach ($policiesByRole as $roleName => $attrs) {
            $role = Role::where('name', $roleName)->first();
            if (!$role) {
                continue;
            }

            NotificationSenderPolicy::updateOrCreate(
                ['role_id' => $role->id],
                array_merge($attrs, ['is_active' => true])
            );
        }
    }

    private function seedApprovalRules(): void
    {
        $rules = [
            [
                'name' => 'إشعارات متعددة الفروع — اعتماد القيادة التنفيذية',
                'description' => 'أي إشعار يستهدف أكثر من فرع يتطلب اعتماد رئيس مجلس الإدارة.',
                'priority' => 10,
                'is_fallback' => false,
                'conditions' => ['multi_branch' => true],
                'steps' => [
                    [
                        'step_order' => 1,
                        'title' => 'اعتماد رئيس مجلس الإدارة',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'رئيس مجلس الإدارة',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 24,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'مدير النظام',
                    ],
                ],
            ],
            [
                'name' => 'مراسلة المعلم لأولياء أمور فصوله (سلسلة من مستويين)',
                'description' => 'تتطلب رسائل المعلم لأولياء أمور طلاب فصوله اعتماد الموجه ثم مدير الفرع.',
                'priority' => 20,
                'is_fallback' => false,
                'conditions' => [
                    'sender_roles' => ['معلم'],
                    'target_types' => ['own_class_parents', 'divisions', 'users'],
                ],
                'steps' => [
                    [
                        'step_order' => 1,
                        'title' => 'مراجعة واعتماد الموجه',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'موجه',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 12,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'مدير الفرع',
                    ],
                    [
                        'step_order' => 2,
                        'title' => 'اعتماد مدير الفرع',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'مدير الفرع',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 24,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
            [
                'name' => 'إشعارات الموجه للتابعين تحت إدارته — اعتماد مدير الفرع',
                'description' => 'أي إشعار يرسله الموجه للمعلمين والموظفين التابعين له مباشرة يتطلب اعتماد مدير الفرع.',
                'priority' => 25,
                'is_fallback' => false,
                'conditions' => [
                    'sender_roles' => ['موجه'],
                ],
                'steps' => [
                    [
                        'step_order' => 1,
                        'title' => 'اعتماد مدير الفرع',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'مدير الفرع',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 24,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
            [
                'name' => 'الإشعارات التلقائية الحساسة (تعهدات / مخالفات / استدعاءات)',
                'description' => 'تطبق عند تفعيل خيار الاعتماد لهذه الأنواع في إعدادات الإشعارات التلقائية.',
                'priority' => 30,
                'is_fallback' => false,
                'conditions' => [
                    'source' => 'automatic',
                    'auto_type_keys' => ['student_pledge', 'employee_violation', 'parent_summon'],
                ],
                'steps' => [
                    [
                        'step_order' => 1,
                        'title' => 'مراجعة الموجه / المشرف المختص',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'موجه',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 6,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'مدير الفرع',
                    ],
                    [
                        'step_order' => 2,
                        'title' => 'اعتماد مدير الفرع',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'مدير الفرع',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 12,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
            [
                'name' => 'إشعار هام أو تحذيري من غير الإدارة العليا',
                'description' => 'سلسلة من مستويين (موجه ثم مدير الفرع) للإشعارات الهامة والتحذيرية.',
                'priority' => 40,
                'is_fallback' => false,
                'conditions' => [
                    'exclude_sender_roles' => ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام', 'المدير التنفيذي', 'مدير الفرع', 'مدير فرع'],
                    'types' => ['important', 'warning'],
                ],
                'steps' => [
                    [
                        'step_order' => 1,
                        'title' => 'اعتماد الموجه',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'موجه',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 12,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'مدير الفرع',
                    ],
                    [
                        'step_order' => 2,
                        'title' => 'اعتماد مدير الفرع',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'مدير الفرع',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 24,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
            [
                'name' => 'إرسال مباشر للمخولين داخل الفرع',
                'description' => 'يُعتمد تلقائياً لمن يملك صلاحية الإرسال المباشر ضمن فرعه.',
                'priority' => 50,
                'is_fallback' => false,
                'conditions' => [
                    'sender_has_direct_permission' => true,
                    'multi_branch' => false,
                ],
                'steps' => [],
            ],
            [
                'name' => 'القاعدة الاحتياطية — اعتماد مدير الفرع',
                'description' => 'تُطبق على أي إشعار لا تنطبق عليه قاعدة أعلى ويتطلب اعتماداً.',
                'priority' => 999,
                'is_fallback' => true,
                'conditions' => [],
                'steps' => [
                    [
                        'step_order' => 1,
                        'title' => 'اعتماد مدير الفرع',
                        'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value' => 'مدير الفرع',
                        'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours' => 24,
                        'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
        ];

        foreach ($rules as $ruleData) {
            $steps = $ruleData['steps'];
            unset($ruleData['steps']);

            $rule = NotificationApprovalRule::updateOrCreate(
                ['name' => $ruleData['name'], 'branch_id' => null],
                array_merge($ruleData, ['is_active' => true])
            );

            $stepOrders = [];
            foreach ($steps as $stepData) {
                $stepOrders[] = $stepData['step_order'];
                NotificationApprovalRuleStep::updateOrCreate(
                    ['approval_rule_id' => $rule->id, 'step_order' => $stepData['step_order']],
                    $stepData
                );
            }

            if (empty($stepOrders)) {
                $rule->steps()->delete();
            } else {
                $rule->steps()->whereNotIn('step_order', $stepOrders)->delete();
            }
        }
    }
}
