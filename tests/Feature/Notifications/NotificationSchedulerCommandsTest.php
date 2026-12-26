<?php

namespace Tests\Feature\Notifications;

use App\Jobs\Notifications\DispatchCampaignJob;
use App\Models\Branch;
use App\Models\NotificationApprovalRule;
use App\Models\NotificationApprovalRuleStep;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationSchedulerCommandsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $teacher;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع المجدول', 'is_active' => true]);
        $this->teacher = $this->makeUser('معلم');
        $this->manager = $this->makeUser('مدير الفرع');
    }

    private function makeUser(string $roleName): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'phone' => '050000' . random_int(1000, 9999),
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function makeRuleWithSteps(array $stepsData): NotificationApprovalRule
    {
        $rule = NotificationApprovalRule::create([
            'name' => 'قاعدة اختبار ' . uniqid(),
            'branch_id' => $this->branch->id,
            'priority' => 99,
            'conditions' => [],
            'is_fallback' => false,
            'is_active' => true,
            'created_by' => $this->manager->id,
        ]);

        foreach ($stepsData as $step) {
            NotificationApprovalRuleStep::create(array_merge([
                'approval_rule_id' => $rule->id,
                'step_order' => 1,
                'title' => 'مراجعة',
                'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
                'approver_value' => 'موجه',
                'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
                'sla_hours' => 12,
                'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
            ], $step));
        }

        return $rule;
    }

    private function makePendingCampaign(NotificationApprovalRule $rule, array $overrides = []): NotificationCampaign
    {
        return NotificationCampaign::create(array_merge([
            'branch_id' => $this->branch->id,
            'created_by' => $this->teacher->id,
            'source' => NotificationCampaign::SOURCE_MANUAL,
            'title' => 'حملة اعتماد ' . uniqid(),
            'message' => 'نص تجريبي لاختبار التصعيد.',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_PENDING_APPROVAL,
            'approval_rule_id' => $rule->id,
            'current_step' => 1,
        ], $overrides));
    }

    public function test_dispatch_scheduled_command_dispatches_only_due_scheduled_campaigns(): void
    {
        Queue::fake();

        $due = NotificationCampaign::create([
            'branch_id' => $this->branch->id,
            'created_by' => $this->manager->id,
            'title' => 'مجدول مستحق',
            'message' => 'نص',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->teacher->id]],
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_SCHEDULED,
            'scheduled_at' => now()->subMinutes(5),
        ]);

        $future = NotificationCampaign::create([
            'branch_id' => $this->branch->id,
            'created_by' => $this->manager->id,
            'title' => 'مجدول مستقبلي',
            'message' => 'نص',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->teacher->id]],
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_SCHEDULED,
            'scheduled_at' => now()->addHour(),
        ]);

        $draftPast = NotificationCampaign::create([
            'branch_id' => $this->branch->id,
            'created_by' => $this->manager->id,
            'title' => 'مسودة بوقت ماضٍ',
            'message' => 'نص',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->teacher->id]],
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_DRAFT,
            'scheduled_at' => now()->subMinutes(10),
        ]);

        $exitCode = Artisan::call('notifications:dispatch-scheduled');

        $this->assertSame(0, $exitCode);
        Queue::assertPushed(DispatchCampaignJob::class, 1);
        Queue::assertPushed(DispatchCampaignJob::class, fn (DispatchCampaignJob $job) => $job->campaignId === (int) $due->id);
        Queue::assertNotPushed(DispatchCampaignJob::class, fn (DispatchCampaignJob $job) => $job->campaignId === (int) $future->id);
        Queue::assertNotPushed(DispatchCampaignJob::class, fn (DispatchCampaignJob $job) => $job->campaignId === (int) $draftPast->id);
    }

    public function test_escalate_overdue_command_escalates_step_and_creates_replacement_step(): void
    {
        $rule = $this->makeRuleWithSteps([[
            'step_order' => 1,
            'title' => 'اعتماد الموجه',
            'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
            'escalate_to_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'escalate_to_value' => 'مدير الفرع',
            'sla_hours' => 12,
        ]]);

        $campaign = $this->makePendingCampaign($rule);
        $overdueStep = NotificationApprovalStep::create([
            'campaign_id' => $campaign->id,
            'step_order' => 1,
            'title' => 'اعتماد الموجه',
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'موجه',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_PENDING,
            'due_at' => now()->subHours(2),
            'escalated_at' => null,
        ]);

        $exitCode = Artisan::call('notifications:escalate-overdue');
        $this->assertSame(0, $exitCode);

        $overdueStep->refresh();
        $this->assertSame(NotificationApprovalStep::STATUS_ESCALATED, $overdueStep->status);
        $this->assertNotNull($overdueStep->escalated_at);

        $replacement = NotificationApprovalStep::where('campaign_id', $campaign->id)
            ->where('id', '!=', $overdueStep->id)
            ->firstOrFail();

        $this->assertSame(NotificationApprovalStep::STATUS_PENDING, $replacement->status);
        $this->assertStringContainsString('[مصعّد]', (string) $replacement->title);
        $this->assertSame('مدير الفرع', $replacement->approver_value);
        $this->assertNotNull($replacement->escalated_at);

        $this->assertTrue(
            $campaign->auditLogs()->where('action', NotificationAuditLog::ACTION_ESCALATED)->exists()
        );

        // Re-running immediately must not double-escalate
        Artisan::call('notifications:escalate-overdue');
        $this->assertSame(2, NotificationApprovalStep::where('campaign_id', $campaign->id)->count());
    }

    public function test_escalate_overdue_command_auto_approves_to_next_step_and_final_approval(): void
    {
        Queue::fake();

        $twoStepRule = $this->makeRuleWithSteps([
            [
                'step_order' => 1,
                'title' => 'الخطوة الأولى',
                'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_AUTO_APPROVE,
                'sla_hours' => 6,
            ],
            [
                'step_order' => 2,
                'title' => 'الخطوة الثانية',
                'approver_value' => 'مدير الفرع',
                'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_AUTO_APPROVE,
                'sla_hours' => 6,
            ],
        ]);

        // Case A: Overdue step 1 advances to step 2
        $campA = $this->makePendingCampaign($twoStepRule);
        $stepA1 = NotificationApprovalStep::create([
            'campaign_id' => $campA->id,
            'step_order' => 1,
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'موجه',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_PENDING,
            'due_at' => now()->subHour(),
        ]);
        $stepA2 = NotificationApprovalStep::create([
            'campaign_id' => $campA->id,
            'step_order' => 2,
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'مدير الفرع',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_WAITING,
        ]);

        Artisan::call('notifications:escalate-overdue');

        $this->assertSame(NotificationApprovalStep::STATUS_APPROVED, $stepA1->fresh()->status);
        $this->assertSame(NotificationApprovalStep::STATUS_PENDING, $stepA2->fresh()->status);
        $this->assertSame(2, $campA->fresh()->current_step);
        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $campA->fresh()->status);
        $this->assertTrue(
            $campA->auditLogs()->where('action', NotificationAuditLog::ACTION_AUTO_APPROVED)->exists()
        );

        // Case B: Overdue final step approves campaign and dispatches job
        $campB = $this->makePendingCampaign($twoStepRule, ['current_step' => 2]);
        $stepB2 = NotificationApprovalStep::create([
            'campaign_id' => $campB->id,
            'step_order' => 2,
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'مدير الفرع',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_PENDING,
            'due_at' => now()->subHour(),
        ]);

        Artisan::call('notifications:escalate-overdue');

        $campB->refresh();
        $this->assertSame(NotificationApprovalStep::STATUS_APPROVED, $stepB2->fresh()->status);
        $this->assertSame(NotificationCampaign::STATUS_APPROVED, $campB->status);
        $this->assertNotNull($campB->approved_at);
        Queue::assertPushed(DispatchCampaignJob::class, fn (DispatchCampaignJob $job) => $job->campaignId === (int) $campB->id);
    }

    public function test_escalate_overdue_command_auto_rejects_and_skips_waiting_steps(): void
    {
        $rule = $this->makeRuleWithSteps([
            [
                'step_order' => 1,
                'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_AUTO_REJECT,
            ],
            [
                'step_order' => 2,
                'approver_value' => 'مدير الفرع',
                'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_ESCALATE,
            ],
        ]);

        $campaign = $this->makePendingCampaign($rule);
        $step1 = NotificationApprovalStep::create([
            'campaign_id' => $campaign->id,
            'step_order' => 1,
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'موجه',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_PENDING,
            'due_at' => now()->subHour(),
        ]);
        $step2 = NotificationApprovalStep::create([
            'campaign_id' => $campaign->id,
            'step_order' => 2,
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'مدير الفرع',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_WAITING,
        ]);

        Artisan::call('notifications:escalate-overdue');

        $this->assertSame(NotificationApprovalStep::STATUS_REJECTED, $step1->fresh()->status);
        $this->assertSame(NotificationApprovalStep::STATUS_SKIPPED, $step2->fresh()->status);
        $this->assertSame(NotificationCampaign::STATUS_REJECTED, $campaign->fresh()->status);
        $this->assertTrue(
            $campaign->auditLogs()->where('action', NotificationAuditLog::ACTION_REJECTED)->exists()
        );
    }

    public function test_escalate_overdue_command_none_action_marks_escalated_at_without_changing_status(): void
    {
        $rule = $this->makeRuleWithSteps([[
            'step_order' => 1,
            'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_NONE,
        ]]);

        $campaign = $this->makePendingCampaign($rule);
        $step = NotificationApprovalStep::create([
            'campaign_id' => $campaign->id,
            'step_order' => 1,
            'approver_type' => NotificationApprovalRuleStep::TYPE_ROLE,
            'approver_value' => 'موجه',
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'status' => NotificationApprovalStep::STATUS_PENDING,
            'due_at' => now()->subHour(),
            'escalated_at' => null,
        ]);

        Artisan::call('notifications:escalate-overdue');

        $step->refresh();
        $this->assertSame(NotificationApprovalStep::STATUS_PENDING, $step->status);
        $this->assertNotNull($step->escalated_at);
        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $campaign->fresh()->status);
    }
}
