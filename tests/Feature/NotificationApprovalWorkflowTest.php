<?php

namespace Tests\Feature;

use App\Jobs\Notifications\DispatchCampaignJob;
use App\Jobs\Notifications\SendChannelBatchJob;
use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\EmployeeViolation;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Notification;
use App\Models\NotificationApprovalDelegation;
use App\Models\NotificationApprovalRule;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\AutomaticNotificationService;
use App\Services\Notifications\CampaignDeliveryService;
use App\Services\Notifications\CampaignWorkflowService;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NotificationApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $teacher;
    private User $supervisor;
    private User $manager;
    private User $delegate;
    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(),
            'is_active' => true,
        ]);
        $section = Section::create(['name' => 'ابتدائي', 'branch_id' => $this->branch->id]);
        $grade = Grade::create(['name' => 'الأول', 'section_id' => $section->id, 'branch_id' => $this->branch->id]);

        $this->teacher = $this->makeUser('معلم');
        $this->supervisor = $this->makeUser('موجه');
        $this->manager = $this->makeUser('مدير الفرع');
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

    public function test_multi_level_approval_chain_anti_self_approval_and_delegation(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);

        $campaign = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'title' => 'إشعار اجتماع',
            'message' => 'ندعوكم لاجتماع أولياء الأمور.',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true, 'firebase' => false],
        ]);
        $submitted = $workflow->submit($campaign, $this->teacher);

        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $submitted->status);
        $steps = $submitted->approvalSteps()->orderBy('step_order')->get();
        $this->assertCount(2, $steps);

        // منع الاعتماد الذاتي
        $this->expectException(AuthorizationException::class);
        try {
            $workflow->approveStep($steps[0], $this->teacher);
        } catch (AuthorizationException $e) {
            // متابعة اختبار التفويض بعد التأكد من المنع
            $workflow->approveStep($steps[0], $this->supervisor, 'موافق');
            $step2 = NotificationApprovalStep::findOrFail($steps[1]->id);
            $this->assertSame(NotificationApprovalStep::STATUS_PENDING, $step2->status);

            // تفويض نشط
            NotificationApprovalDelegation::create([
                'branch_id' => $this->branch->id,
                'delegator_id' => $this->manager->id,
                'delegate_id' => $this->delegate->id,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addHour(),
                'is_active' => true,
            ]);

            $approved = $workflow->approveStep($step2, $this->delegate, 'معتمد بالإنابة');
            $this->assertSame(NotificationCampaign::STATUS_APPROVED, $approved->status);
            $this->assertSame((int) $this->manager->id, (int) $step2->fresh()->on_behalf_of);

            throw $e;
        }
    }

    public function test_creator_edit_invalidates_pending_approval_and_approver_edit_logs_diff(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);

        $c1 = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'title' => 'عنوان أولي',
            'message' => 'نص أولي',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);
        $c1 = $workflow->submit($c1, $this->teacher);
        $c1 = $workflow->updateCampaign($c1, $this->teacher, ['message' => 'نص معدل']);

        $this->assertSame(NotificationCampaign::STATUS_DRAFT, $c1->status);
        $this->assertTrue($c1->auditLogs()->where('action', NotificationAuditLog::ACTION_APPROVAL_INVALIDATED)->exists());

        $c2 = $workflow->submit($c1, $this->teacher);
        $c2 = $workflow->updateCampaign($c2, $this->supervisor, ['message' => 'نص منقح من الموجه']);

        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $c2->status);
        $this->assertTrue($c2->auditLogs()->where('action', NotificationAuditLog::ACTION_CONTENT_EDITED_BY_APPROVER)->exists());
    }

    public function test_return_reject_emergency_and_pre_approved_template_rules(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);

        // Emergency bypass requires reason & skips approval
        $emergency = $workflow->createDraft($this->manager, [
            'branch_id' => $this->branch->id,
            'title' => 'تنبيه طارئ',
            'message' => 'إخلاء تجريبي',
            'type' => 'warning',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->parent->id]],
            'channels' => ['in_app' => true],
            'is_emergency' => true,
            'emergency_reason' => 'حالة طارئة',
        ]);
        $emergency = $workflow->submit($emergency, $this->manager);
        $this->assertSame(NotificationCampaign::STATUS_APPROVED, $emergency->status);
        $this->assertTrue($emergency->auditLogs()->where('action', NotificationAuditLog::ACTION_EMERGENCY_SENT)->exists());

        // Pre-approved template bypasses approval when content matches
        $template = NotificationTemplate::create([
            'branch_id' => $this->branch->id,
            'name' => 'قالب معتمد',
            'title' => 'عنوان ثابت',
            'message' => 'رسالة ثابتة',
            'type' => 'general',
            'is_pre_approved' => true,
            'lock_content' => true,
            'is_active' => true,
        ]);

        $fromTpl = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'template_id' => $template->id,
            'title' => 'عنوان ثابت',
            'message' => 'رسالة ثابتة',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);
        $fromTpl = $workflow->submit($fromTpl, $this->teacher);
        $this->assertSame(NotificationCampaign::STATUS_APPROVED, $fromTpl->status);

        // Return requires non-empty comment
        $c = $workflow->createDraft($this->teacher, [
            'branch_id' => $this->branch->id,
            'title' => 'رسالة للمراجعة',
            'message' => 'نص',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);
        $c = $workflow->submit($c, $this->teacher);
        $step1 = $c->approvalSteps()->where('step_order', 1)->firstOrFail();

        $this->expectException(ValidationException::class);
        $workflow->returnStep($step1, $this->supervisor, '   ');
    }

    public function test_delivery_recall_scheduled_dispatch_and_sla_escalation(): void
    {
        Queue::fake();
        $workflow = app(CampaignWorkflowService::class);
        $delivery = app(CampaignDeliveryService::class);

        $c = $workflow->createDraft($this->manager, [
            'branch_id' => $this->branch->id,
            'title' => 'إشعار تسليم',
            'message' => 'محتوى',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->parent->id]],
            'channels' => ['in_app' => true, 'whatsapp' => true],
        ]);
        $c = $workflow->submit($c, $this->manager);
        $delivery->prepareAndDispatch($c);
        Queue::assertPushed(SendChannelBatchJob::class);

        $delivery->processChannelBatch($c->id, 'whatsapp', [$this->parent->id]);
        $this->assertSame(NotificationCampaign::STATUS_SENT, $c->fresh()->status);

        $published = Notification::where('campaign_id', $c->id)->firstOrFail();
        $workflow->recall($c, $this->manager, 'تصحيح بيانات');
        $this->assertFalse(Notification::notRecalled()->whereKey($published->id)->exists());

        $sched = NotificationCampaign::create([
            'branch_id' => $this->branch->id,
            'created_by' => $this->manager->id,
            'title' => 'مجدول',
            'message' => 'نص',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->parent->id]],
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_SCHEDULED,
            'scheduled_at' => now()->subMinute(),
        ]);
        Artisan::call('notifications:dispatch-scheduled');
        Queue::assertPushed(DispatchCampaignJob::class, fn ($j) => $j->campaignId === (int) $sched->id);

        $rule = NotificationApprovalRule::whereHas('steps', fn ($q) => $q->where('timeout_action', 'escalate'))->first();
        $overdueCamp = NotificationCampaign::create([
            'branch_id' => $this->branch->id,
            'created_by' => $this->teacher->id,
            'title' => 'متأخر SLA',
            'message' => 'نص',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_PENDING_APPROVAL,
            'approval_rule_id' => $rule?->id,
            'current_step' => 1,
        ]);
        $overdueStep = NotificationApprovalStep::create([
            'campaign_id' => $overdueCamp->id,
            'step_order' => 1,
            'approver_type' => 'role',
            'approver_value' => 'موجه',
            'decision_mode' => 'any',
            'status' => NotificationApprovalStep::STATUS_PENDING,
            'due_at' => now()->subHour(),
        ]);
        Artisan::call('notifications:escalate-overdue');
        $this->assertSame(NotificationApprovalStep::STATUS_ESCALATED, $overdueStep->fresh()->status);
    }

    public function test_optional_automatic_notification_approval_routing(): void
    {
        Queue::fake();
        Setting::set('auto_notify_employee_violation_enabled', '1', 'boolean');
        Setting::set('auto_notify_employee_violation_channels', json_encode(['in_app']), 'json');
        Setting::set('auto_notify_employee_violation_requires_approval', '1', 'boolean');

        $violation = new EmployeeViolation([
            'user_id' => $this->teacher->id,
            'violation_date' => now()->toDateString(),
        ]);
        $violation->setRelation('user', $this->teacher);

        $this->actingAs($this->supervisor);
        app(AutomaticNotificationService::class)->notifyEmployeeViolation($violation);

        $campaign = NotificationCampaign::where('source', NotificationCampaign::SOURCE_AUTOMATIC)
            ->where('auto_type_key', 'employee_violation')
            ->first();

        $this->assertNotNull($campaign);
        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $campaign->status);
    }
}
