<?php

namespace Tests\Feature;

use App\Models\AppraisalCycle;
use App\Models\AppraisalKpi;
use App\Models\AppraisalTemplate;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\NotificationApprovalRule;
use App\Models\NotificationApprovalRuleStep;
use App\Models\NotificationCampaign;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\ApprovalRuleEngine;
use App\Services\Notifications\AudienceResolver;
use App\Services\Notifications\CampaignWorkflowService;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MultiDirectManagerTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $this->department = Department::create(['name' => 'الشؤون الأكاديمية', 'branch_id' => $this->branch->id]);
    }

    private function createEmployeeWithRole(string $roleName): Employee
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
        ]);
    }

    public function test_employee_sync_managers_assigns_multiple_and_blocks_self(): void
    {
        $mgr1 = $this->createEmployeeWithRole('موجه');
        $mgr2 = $this->createEmployeeWithRole('موجه');
        $emp = $this->createEmployeeWithRole('معلم');

        $emp->syncManagers([$mgr1->id, $mgr2->id, $mgr1->id, $emp->id], $mgr2->id);
        $emp->refresh();

        $this->assertSame($mgr2->id, $emp->manager_id);
        $this->assertSame([$mgr1->id, $mgr2->id], $emp->getAllManagerEmployeeIds());
        $this->assertTrue($emp->isManagedBy($mgr1->id));
        $this->assertTrue($emp->isManagedBy($mgr2->id));
        $this->assertFalse($emp->isManagedBy($emp->id));
    }

    public function test_subordinate_appears_to_all_assigned_managers_in_notifications_and_direct_manager_approvals(): void
    {
        $mgr1 = $this->createEmployeeWithRole('موجه');
        $mgr2 = $this->createEmployeeWithRole('موجه');
        $mgr3 = $this->createEmployeeWithRole('موجه');
        $teacher = $this->createEmployeeWithRole('معلم');

        $teacher->syncManagers([$mgr1->id, $mgr2->id], $mgr1->id);

        $resolver = app(AudienceResolver::class);
        $this->assertSame([$teacher->user_id], $resolver->resolveUserIds($mgr1->user, 'all'));
        $this->assertSame([$teacher->user_id], $resolver->resolveUserIds($mgr2->user, 'all'));
        $this->assertSame([], $resolver->resolveUserIds($mgr3->user, 'all'));

        $staff = $this->createEmployeeWithRole('إداري');
        $staff->syncManagers([$mgr1->id, $mgr2->id], $mgr1->id);

        $rule = NotificationApprovalRule::create([
            'name' => 'اختبار المدير المباشر المتعدد',
            'priority' => 5,
            'conditions' => ['sender_roles' => ['إداري']],
            'is_fallback' => false,
            'is_active' => true,
        ]);
        NotificationApprovalRuleStep::create([
            'approval_rule_id' => $rule->id,
            'step_order' => 1,
            'title' => 'موافقة أحد المدراء المباشرين',
            'approver_type' => NotificationApprovalRuleStep::TYPE_DIRECT_MANAGER,
            'approver_value' => null,
            'decision_mode' => NotificationApprovalRuleStep::MODE_ANY,
            'sla_hours' => 12,
            'timeout_action' => NotificationApprovalRuleStep::TIMEOUT_NONE,
        ]);

        $workflow = app(CampaignWorkflowService::class);
        $campaign = $workflow->submit(
            $workflow->createDraft($staff->user, [
                'title' => 'رسالة للاعتماد',
                'message' => 'نص تجريبي',
                'type' => 'general',
                'target_type' => 'users',
                'target_payload' => ['user_ids' => [$mgr1->user_id]],
                'channels' => ['in_app' => true],
            ]),
            $staff->user
        );

        $step = $campaign->approvalSteps->first();
        $approverIds = app(ApprovalRuleEngine::class)
            ->resolvePrimaryApprovers($step, $campaign)
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        $expected = [$mgr1->user_id, $mgr2->user_id];
        sort($expected);
        $this->assertSame($expected, $approverIds);
    }

    public function test_appraisal_includes_all_direct_managers_with_even_weights(): void
    {
        $mgr1 = $this->createEmployeeWithRole('إداري');
        $mgr2 = $this->createEmployeeWithRole('إداري');
        $staff = $this->createEmployeeWithRole('إداري');
        $staff->syncManagers([$mgr1->id, $mgr2->id], $mgr1->id);

        $cycle = AppraisalCycle::create([
            'title' => 'دورة سنوية',
            'start_date' => now()->subDays(5),
            'end_date' => now()->addDays(25),
            'status' => 'active',
            'requires_self_appraisal' => false,
        ]);

        $template = AppraisalTemplate::create([
            'title' => 'قالب إداري',
            'is_active' => true,
        ]);

        $kpi = AppraisalKpi::create([
            'template_id' => $template->id,
            'name' => 'الانضباط',
            'weight' => 100,
        ]);

        $appraisal = EmployeeAppraisal::create([
            'employee_id' => $staff->id,
            'cycle_id' => $cycle->id,
            'template_id' => $template->id,
            'manager_id' => $staff->manager_id,
            'status' => 'pending_manager',
        ]);
        $score = $appraisal->scores()->create(['kpi_id' => $kpi->id]);
        $appraisal->assignInitialEvaluators();

        $evals = $appraisal->evaluators()->where('role_type', 'manager')->orderBy('id')->get();
        $this->assertCount(2, $evals);
        $this->assertSame([50, 50], $evals->pluck('weight')->map(fn ($w) => (int) $w)->all());

        $appraisal->submitEvaluatorAssessment($mgr1->user, [['id' => $score->id, 'manager_score' => 5, 'manager_note' => 'ممتاز']], null, null);
        $appraisal->submitEvaluatorAssessment($mgr2->user, [['id' => $score->id, 'manager_score' => 3, 'manager_note' => 'جيد']], null, null);
        $appraisal->refresh();

        $this->assertSame('pending_hr', $appraisal->status);
        $this->assertEquals(80.0, (float) $appraisal->final_score);
    }
}
