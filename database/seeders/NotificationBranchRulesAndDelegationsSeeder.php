<?php

namespace Database\Seeders;

use App\Models\NotificationApprovalRuleStep;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotificationBranchRulesAndDelegationsSeeder extends Seeder
{
    public function run(): void
    {
        $adminUserId = DB::table('users')->where('username', 'admin')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        $excludeUpperRoles = [
            'مدير النظام',
            'رئيس مجلس الإدارة',
            'رئيس مجلس الأدارة',
            'مدير عام',
            'المدير التنفيذي',
            'مدير تنفيذي',
            'مدير الفرع',
            'مدير فرع',
        ];

        $branchRules = [
            [
                'branch_id'   => 1,
                'name'        => 'اعتماد إشعارات أولياء الأمور والطلاب — المركز الرئيس',
                'description' => 'سلسلة اعتماد مخصّصة للمركز الرئيس للإشعارات الهامة والتحذيرية الموجّهة لأولياء الأمور والطلاب.',
                'priority'    => 15,
                'conditions'  => [
                    'exclude_sender_roles' => $excludeUpperRoles,
                    'types'                => ['important', 'warning'],
                    'target_types'         => ['all', 'role', 'divisions'],
                ],
                'steps' => [
                    [
                        'step_order'        => 1,
                        'title'             => 'مراجعة واعتماد الموجه',
                        'approver_type'     => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value'    => 'موجه',
                        'decision_mode'     => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours'         => 12,
                        'timeout_action'    => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type'  => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'مدير الفرع',
                    ],
                    [
                        'step_order'        => 2,
                        'title'             => 'اعتماد مدير الفرع',
                        'approver_type'     => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value'    => 'مدير الفرع',
                        'decision_mode'     => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours'         => 24,
                        'timeout_action'    => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type'  => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
            [
                'branch_id'   => 2,
                'name'        => 'اعتماد الإشعارات الهامة والتحذيرية — فرع الطالبات',
                'description' => 'قاعدة اعتماد مخصّصة لفرع الطالبات تتطلب اعتماد مدير الفرع مع التصعيد للمدير التنفيذي.',
                'priority'    => 15,
                'conditions'  => [
                    'exclude_sender_roles' => $excludeUpperRoles,
                    'types'                => ['important', 'warning'],
                ],
                'steps' => [
                    [
                        'step_order'        => 1,
                        'title'             => 'اعتماد مدير الفرع',
                        'approver_type'     => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value'    => 'مدير الفرع',
                        'decision_mode'     => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours'         => 12,
                        'timeout_action'    => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type'  => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'المدير التنفيذي',
                    ],
                ],
            ],
            [
                'branch_id'   => 3,
                'name'        => 'اعتماد الإشعارات الهامة والتحذيرية — الفرع 2',
                'description' => 'قاعدة اعتماد مخصّصة للفرع 2 تتطلب اعتماد مدير الفرع مع التصعيد لرئيس مجلس الإدارة.',
                'priority'    => 15,
                'conditions'  => [
                    'exclude_sender_roles' => $excludeUpperRoles,
                    'types'                => ['important', 'warning'],
                ],
                'steps' => [
                    [
                        'step_order'        => 1,
                        'title'             => 'اعتماد مدير الفرع',
                        'approver_type'     => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value'    => 'مدير الفرع',
                        'decision_mode'     => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours'         => 12,
                        'timeout_action'    => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type'  => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
            [
                'branch_id'   => 4,
                'name'        => 'اعتماد الإشعارات الهامة والتحذيرية — فرع حزيز',
                'description' => 'قاعدة اعتماد مخصّصة لفرع حزيز تتطلب اعتماد مدير الفرع مع التصعيد لرئيس مجلس الإدارة.',
                'priority'    => 15,
                'conditions'  => [
                    'exclude_sender_roles' => $excludeUpperRoles,
                    'types'                => ['important', 'warning'],
                ],
                'steps' => [
                    [
                        'step_order'        => 1,
                        'title'             => 'اعتماد مدير الفرع',
                        'approver_type'     => NotificationApprovalRuleStep::TYPE_ROLE,
                        'approver_value'    => 'مدير الفرع',
                        'decision_mode'     => NotificationApprovalRuleStep::MODE_ANY,
                        'sla_hours'         => 12,
                        'timeout_action'    => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
                        'escalate_to_type'  => NotificationApprovalRuleStep::TYPE_ROLE,
                        'escalate_to_value' => 'رئيس مجلس الإدارة',
                    ],
                ],
            ],
        ];

        $delegations = [
            [
                'branch_id'    => 1,
                'delegator_id' => 5,
                'delegate_id'  => 1040,
                'reason'       => 'تفويض صلاحية اعتماد الإشعارات أثناء الإجازة أو الانشغال الإداري',
            ],
            [
                'branch_id'    => 2,
                'delegator_id' => 3065,
                'delegate_id'  => 3067,
                'reason'       => 'تفويض اعتماد الإشعارات للمدير التنفيذي في حال تعذر مدير الفرع',
            ],
            [
                'branch_id'    => 3,
                'delegator_id' => 3064,
                'delegate_id'  => 3058,
                'reason'       => 'تفويض بديل للاعتماد عند غياب مدير الفرع',
            ],
            [
                'branch_id'    => 4,
                'delegator_id' => 3066,
                'delegate_id'  => 3058,
                'reason'       => 'تفويض بديل للاعتماد عند غياب مدير الفرع',
            ],
        ];

        $createdRules = 0;
        $createdSteps = 0;
        $createdDelegations = 0;
        $now = now();
        $endsAt = $now->copy()->addDays(30);

        DB::transaction(function () use (
            $branchRules,
            $delegations,
            $adminUserId,
            $now,
            $endsAt,
            &$createdRules,
            &$createdSteps,
            &$createdDelegations
        ) {
            foreach ($branchRules as $rule) {
                $branchExists = DB::table('branches')->where('id', $rule['branch_id'])->exists();
                if (! $branchExists) {
                    $this->command?->warn("Branch [{$rule['branch_id']}] not found; skipping rule: {$rule['name']}");
                    continue;
                }

                $exists = DB::table('notification_approval_rules')
                    ->where('branch_id', $rule['branch_id'])
                    ->where('name', $rule['name'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $ruleId = DB::table('notification_approval_rules')->insertGetId([
                    'name'        => $rule['name'],
                    'description' => $rule['description'],
                    'branch_id'   => $rule['branch_id'],
                    'priority'    => $rule['priority'],
                    'conditions'  => json_encode($rule['conditions'], JSON_UNESCAPED_UNICODE),
                    'is_fallback' => false,
                    'is_active'   => true,
                    'created_by'  => $adminUserId,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
                $createdRules++;

                foreach ($rule['steps'] as $step) {
                    DB::table('notification_approval_rule_steps')->insert([
                        'approval_rule_id'  => $ruleId,
                        'step_order'        => $step['step_order'],
                        'title'             => $step['title'],
                        'approver_type'     => $step['approver_type'],
                        'approver_value'    => $step['approver_value'],
                        'decision_mode'     => $step['decision_mode'],
                        'sla_hours'         => $step['sla_hours'],
                        'timeout_action'    => $step['timeout_action'],
                        'escalate_to_type'  => $step['escalate_to_type'],
                        'escalate_to_value' => $step['escalate_to_value'],
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                    $createdSteps++;
                }
            }

            foreach ($delegations as $d) {
                $branchExists = DB::table('branches')->where('id', $d['branch_id'])->exists();
                $delegatorExists = DB::table('users')->where('id', $d['delegator_id'])->exists();
                $delegateExists = DB::table('users')->where('id', $d['delegate_id'])->exists();

                if (! $branchExists || ! $delegatorExists || ! $delegateExists) {
                    $this->command?->warn("Skipping delegation for branch [{$d['branch_id']}] (delegator={$d['delegator_id']}, delegate={$d['delegate_id']}): missing entity.");
                    continue;
                }

                $exists = DB::table('notification_approval_delegations')
                    ->where('branch_id', $d['branch_id'])
                    ->where('delegator_id', $d['delegator_id'])
                    ->where('delegate_id', $d['delegate_id'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('notification_approval_delegations')->insert([
                    'branch_id'    => $d['branch_id'],
                    'delegator_id' => $d['delegator_id'],
                    'delegate_id'  => $d['delegate_id'],
                    'starts_at'    => $now,
                    'ends_at'      => $endsAt,
                    'reason'       => $d['reason'],
                    'is_active'    => true,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                $createdDelegations++;
            }
        });

        $this->command?->info(sprintf(
            'Created: rules=%d, rule_steps=%d, delegations=%d',
            $createdRules,
            $createdSteps,
            $createdDelegations
        ));
    }
}
