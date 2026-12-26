<?php

namespace Tests\Feature\Notifications;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Notification;
use App\Models\NotificationApprovalDelegation;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\Notifications\CampaignDeliveryService;
use App\Services\Notifications\CampaignWorkflowService;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignLifecycleAndDelegationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $systemAdmin;
    private User $manager;
    private User $supervisor;
    private User $teacher;
    private User $delegate;
    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع دورة الحياة', 'is_active' => true]);
        $year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(),
            'is_active' => true,
        ]);
        $section = Section::create(['name' => 'ابتدائي', 'branch_id' => $this->branch->id]);
        $grade = Grade::create(['name' => 'الأول', 'section_id' => $section->id, 'branch_id' => $this->branch->id]);

        $this->systemAdmin = $this->makeUser('مدير النظام');
        $this->manager = $this->makeUser('مدير الفرع');
        $this->supervisor = $this->makeUser('موجه');
        $this->teacher = $this->makeUser('معلم');
        $this->delegate = $this->makeUser('إداري');
        $this->parent = $this->makeUser('ولي أمر');
        $studentUser = $this->makeUser('طالب');

        $division = Division::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $year->id,
            'grade_id' => $grade->id,
            'name' => 'أ',
            'max_students' => 30,
            'homeroom_teacher_id' => $this->teacher->id,
        ]);
        $student = Student::create(['user_id' => $studentUser->id]);
        Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $year->id,
            'status' => 'active',
        ]);
        DB::table('parent_student')->insert([
            'parent_id' => $this->parent->id,
            'student_id' => $student->id,
            'relationship_type' => 'أب',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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

    public function test_creator_and_branch_admin_can_cancel_campaign_while_unauthorized_user_gets_403(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);

        $campaign = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'title' => 'إشعار قابل للإلغاء',
            'message' => 'نص تجريبي للإلغاء',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);
        $campaign = $workflow->submit($campaign, $this->teacher);

        $this->actingAs($this->parent)
            ->post(route('admin.notifications.campaigns.cancel', $campaign), ['reason' => 'غير مصرح'])
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->post(route('admin.notifications.campaigns.cancel', $campaign), ['reason' => 'تم إلغاء الاجتماع'])
            ->assertRedirect();

        $this->assertSame(NotificationCampaign::STATUS_CANCELLED, $campaign->fresh()->status);

        // Branch admin can cancel another pending campaign in same branch
        $campaign2 = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'title' => 'إشعار يلغيه مدير الفرع',
            'message' => 'نص تجريبي',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);
        $campaign2 = $workflow->submit($campaign2, $this->teacher);

        $this->actingAs($this->manager)
            ->post(route('admin.notifications.campaigns.cancel', $campaign2), ['reason' => 'إلغاء إداري'])
            ->assertRedirect();

        $this->assertSame(NotificationCampaign::STATUS_CANCELLED, $campaign2->fresh()->status);
    }

    public function test_recall_requires_permission_and_reason_and_hides_published_notification(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);
        $delivery = app(CampaignDeliveryService::class);

        $campaign = $workflow->createDraft($this->manager, [
            'branch_id' => $this->branch->id,
            'title' => 'إشعار مرسل للسحب',
            'message' => 'محتوى يحتاج تصحيح',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->parent->id]],
            'channels' => ['in_app' => true],
        ]);
        $campaign = $workflow->submit($campaign, $this->manager);
        $delivery->prepareAndDispatch($campaign);

        $this->assertSame(1, Notification::notRecalled()->where('campaign_id', $campaign->id)->count());

        // Teacher lacks recall permission
        $this->actingAs($this->teacher)
            ->post(route('admin.notifications.campaigns.recall', $campaign), ['reason' => 'محاولة غير مصرحة'])
            ->assertForbidden();

        // Missing reason fails validation
        $this->actingAs($this->manager)
            ->post(route('admin.notifications.campaigns.recall', $campaign), [])
            ->assertSessionHasErrors('reason');

        // Authorized recall with reason hides notification
        $this->actingAs($this->manager)
            ->post(route('admin.notifications.campaigns.recall', $campaign), ['reason' => 'بيانات غير دقيقة'])
            ->assertRedirect();

        $this->assertSame(NotificationCampaign::STATUS_RECALLED, $campaign->fresh()->status);
        $this->assertSame(0, Notification::notRecalled()->where('campaign_id', $campaign->id)->count());
    }

    public function test_approver_can_edit_content_via_http_and_logs_audit_diff(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);

        $campaign = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'title' => 'العنوان الأصلي',
            'message' => 'النص الأصلي قبل المراجعة',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);
        $campaign = $workflow->submit($campaign, $this->teacher);
        $step1 = $campaign->approvalSteps()->where('step_order', 1)->firstOrFail();

        $this->actingAs($this->supervisor)
            ->post(route('admin.notifications.approvals.edit-content', $step1), [
                'title' => 'العنوان بعد التنقيح',
                'message' => 'النص المنقح من الموجه',
            ])
            ->assertRedirect();

        $campaign->refresh();
        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $campaign->status);
        $this->assertSame('العنوان بعد التنقيح', $campaign->title);
        $this->assertSame('النص المنقح من الموجه', $campaign->message);
        $this->assertTrue(
            $campaign->auditLogs()->where('action', NotificationAuditLog::ACTION_CONTENT_EDITED_BY_APPROVER)->exists()
        );
    }

    public function test_store_and_revoke_delegation_http_endpoints_and_guards(): void
    {
        $payload = [
            'delegate_id' => $this->delegate->id,
            'starts_at' => now()->subHour()->toDateTimeString(),
            'ends_at' => now()->addDays(2)->toDateTimeString(),
            'reason' => 'إجازة رسمية',
        ];

        // User without DELEGATE_APPROVAL permission
        $this->actingAs($this->teacher)
            ->post(route('admin.notifications.approvals.delegations.store'), $payload)
            ->assertForbidden();

        // Self-delegation blocked
        $this->actingAs($this->manager)
            ->post(route('admin.notifications.approvals.delegations.store'), array_merge($payload, [
                'delegate_id' => $this->manager->id,
            ]))
            ->assertSessionHasErrors('delegate_id');

        // Valid delegation creation
        $this->actingAs($this->manager)
            ->post(route('admin.notifications.approvals.delegations.store'), $payload)
            ->assertRedirect();

        $delegation = NotificationApprovalDelegation::where('delegator_id', $this->manager->id)
            ->where('delegate_id', $this->delegate->id)
            ->firstOrFail();
        $this->assertTrue((bool) $delegation->is_active);

        // Unrelated user cannot revoke
        $this->actingAs($this->teacher)
            ->post(route('admin.notifications.approvals.delegations.revoke', $delegation))
            ->assertForbidden();

        // Delegator can revoke
        $this->actingAs($this->manager)
            ->post(route('admin.notifications.approvals.delegations.revoke', $delegation))
            ->assertRedirect();

        $this->assertFalse((bool) $delegation->fresh()->is_active);

        // System admin can revoke another manager's delegation
        $delegation2 = NotificationApprovalDelegation::create([
            'branch_id' => $this->branch->id,
            'delegator_id' => $this->manager->id,
            'delegate_id' => $this->delegate->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);

        $this->actingAs($this->systemAdmin)
            ->post(route('admin.notifications.approvals.delegations.revoke', $delegation2))
            ->assertRedirect();

        $this->assertFalse((bool) $delegation2->fresh()->is_active);
    }
}
