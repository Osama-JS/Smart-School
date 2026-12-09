<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\NotificationCampaign;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\AudienceResolver;
use App\Services\Notifications\CampaignDeliveryService;
use App\Services\Notifications\CampaignWorkflowService;
use App\Services\Notifications\SenderPolicyGuard;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationGovernancePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branchA = Branch::create(['name' => 'الفرع الأول', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'الفرع الثاني', 'is_active' => true]);
    }

    private function createUserWithRole(string $roleName, ?Branch $branch = null): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create([
            'branch_id' => $branch?->id ?? $this->branchA->id,
            'role_id' => $role->id,
            'name' => $roleName . ' اختبار',
            'username' => 'user_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_debug_notifications_route_is_removed(): void
    {
        $this->get('/debug-notifications')->assertNotFound();
    }

    public function test_student_and_parent_are_forbidden_from_all_admin_notification_routes(): void
    {
        foreach (['طالب', 'ولي أمر'] as $roleName) {
            $user = $this->createUserWithRole($roleName);

            $this->actingAs($user)->get(route('admin.notifications.send'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notifications.global-monitor'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notifications.settings'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notifications.campaigns.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notifications.approvals.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notifications.policies.index'))->assertForbidden();

            Sanctum::actingAs($user);
            $this->getJson('/api/mobile/notifications/approvals')->assertForbidden();
            $this->getJson('/api/mobile/notifications/campaigns')->assertForbidden();
        }
    }

    public function test_branch_manager_permission_boundaries(): void
    {
        $manager = $this->createUserWithRole('مدير الفرع', $this->branchA);
        $gate = Gate::forUser($manager);

        $this->assertTrue($gate->allows('sendDirect', Notification::class));
        $this->assertTrue($gate->allows('approve', Notification::class));
        $this->assertTrue($gate->allows('viewMonitor', Notification::class));
        $this->assertTrue($gate->allows('targetAudience', [Notification::class, 'all', null, false]));

        $this->assertFalse($gate->allows('manageSettings', Notification::class));
        $this->assertFalse($gate->allows('managePolicies', Notification::class));
        $this->assertFalse($gate->allows('finalApprove', Notification::class));
        $this->assertFalse($gate->allows('targetAudience', [Notification::class, 'all', null, true]));
    }

    public function test_cross_branch_idor_is_blocked_by_notification_policy(): void
    {
        $managerA = $this->createUserWithRole('مدير الفرع', $this->branchA);
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', $this->branchA);
        $senderB = $this->createUserWithRole('مدير الفرع', $this->branchB);

        $notifBranchB = Notification::create([
            'branch_id' => $this->branchB->id,
            'sender_id' => $senderB->id,
            'title' => 'إشعار الفرع الثاني',
            'message' => 'رسالة داخلية',
            'type' => 'general',
            'target_type' => 'all',
            'is_read' => false,
        ]);

        $gateManagerA = Gate::forUser($managerA);
        $this->assertFalse($gateManagerA->allows('viewDetails', $notifBranchB));
        $this->assertFalse($gateManagerA->allows('resend', $notifBranchB));
        $this->assertFalse($gateManagerA->allows('recall', $notifBranchB));

        $gateChairman = Gate::forUser($chairman);
        $this->assertTrue($gateChairman->allows('viewDetails', $notifBranchB));
        $this->assertTrue($gateChairman->allows('resend', $notifBranchB));
        $this->assertTrue($gateChairman->allows('recall', $notifBranchB));
    }

    public function test_teacher_policy_guard_restricts_channel_type_and_audience(): void
    {
        $teacher = $this->createUserWithRole('معلم', $this->branchA);
        $guard = app(SenderPolicyGuard::class);

        $badEmail = $guard->validate($teacher, [
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['email' => true],
        ], 5);
        $this->assertFalse($badEmail['allowed']);

        $badWarning = $guard->validate($teacher, [
            'type' => 'warning',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ], 5);
        $this->assertFalse($badWarning['allowed']);

        $badAll = $guard->validate($teacher, [
            'type' => 'general',
            'target_type' => 'all',
            'channels' => ['in_app' => true],
        ], 5);
        $this->assertFalse($badAll['allowed']);

        $allowed = $guard->validate($teacher, [
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true, 'firebase' => true],
        ], 5);
        $this->assertTrue($allowed['allowed']);
    }

    public function test_supervisor_own_subordinates_scope_and_branch_manager_approval(): void
    {
        $dept = Department::create([
            'name' => 'الشؤون الأكاديمية',
            'branch_id' => $this->branchA->id,
        ]);

        $supervisorUser = $this->createUserWithRole('موجه', $this->branchA);
        $supervisorEmp = Employee::create([
            'user_id' => $supervisorUser->id,
            'department_id' => $dept->id,
        ]);

        $managedTeacher = $this->createUserWithRole('معلم', $this->branchA);
        Employee::create([
            'user_id' => $managedTeacher->id,
            'department_id' => $dept->id,
            'manager_id' => $supervisorEmp->id,
        ]);

        $otherTeacher = $this->createUserWithRole('معلم', $this->branchA);
        Employee::create([
            'user_id' => $otherTeacher->id,
            'department_id' => $dept->id,
            'manager_id' => null,
        ]);

        $resolver = app(AudienceResolver::class);
        $this->assertSame([$managedTeacher->id], $resolver->resolveUserIds($supervisorUser, 'all'));
        $this->assertSame([$managedTeacher->id], $resolver->resolveUserIds($supervisorUser, 'role', [], 'معلم'));
        $this->assertSame(
            [$managedTeacher->id],
            $resolver->resolveUserIds($supervisorUser, 'users', ['user_ids' => [$managedTeacher->id, $otherTeacher->id]])
        );

        $guard = app(SenderPolicyGuard::class);
        $badDivisions = $guard->validate($supervisorUser, [
            'type' => 'general',
            'target_type' => 'divisions',
            'channels' => ['in_app' => true],
        ], 1);
        $this->assertFalse($badDivisions['allowed']);

        $workflow = app(CampaignWorkflowService::class);
        $campaign = $workflow->createDraft($supervisorUser, [
            'title' => 'توجيه للمعلمين التابعين',
            'message' => 'رسالة إشرافية مباشرة',
            'type' => 'general',
            'target_type' => 'all',
            'channels' => ['in_app' => true],
        ]);
        $submitted = $workflow->submit($campaign, $supervisorUser);

        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $submitted->status);
        $this->assertCount(1, $submitted->approvalSteps);
        $this->assertSame('مدير الفرع', $submitted->approvalSteps->first()->approver_value);

        $branchManager = $this->createUserWithRole('مدير الفرع', $this->branchA);
        $approved = $workflow->approveStep($submitted->approvalSteps->first(), $branchManager, 'معتمد');
        app(CampaignDeliveryService::class)->prepareAndDispatch($approved);

        $publishedNotif = Notification::withoutGlobalScopes()->where('campaign_id', $approved->id)->firstOrFail();
        $this->assertSame('users', $publishedNotif->target_type);
        $this->assertNull($publishedNotif->target_role);
        $this->assertSame([$managedTeacher->id], $publishedNotif->target_users);
    }
}
