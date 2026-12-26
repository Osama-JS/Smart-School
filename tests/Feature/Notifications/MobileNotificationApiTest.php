<?php

namespace Tests\Feature\Notifications;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Notification;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Models\UserNotificationRead;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $teacher;
    private User $supervisor;
    private User $manager;
    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع الجوال', 'is_active' => true]);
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

    private function createSubmittedTeacherCampaign(string $title = 'حملة جوال'): NotificationCampaign
    {
        Sanctum::actingAs($this->teacher);

        $res = $this->postJson('/api/mobile/notifications/campaigns', [
            'title' => $title,
            'message' => 'رسالة مرسلة عبر تطبيق الجوال.',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
            'submit_now' => true,
        ]);

        $res->assertStatus(201)->assertJsonPath('status', true);

        return NotificationCampaign::findOrFail($res->json('data.id'));
    }

    public function test_mobile_approvals_count_list_show_approve_reject_return_and_bulk_approve(): void
    {
        Queue::fake();

        $cApprove = $this->createSubmittedTeacherCampaign('حملة للاعتماد');
        $cReturn = $this->createSubmittedTeacherCampaign('حملة للإرجاع');
        $cReject = $this->createSubmittedTeacherCampaign('حملة للرفض');
        $cBulk1 = $this->createSubmittedTeacherCampaign('حملة جماعية 1');
        $cBulk2 = $this->createSubmittedTeacherCampaign('حملة جماعية 2');

        $stepApprove = $cApprove->approvalSteps()->where('step_order', 1)->firstOrFail();
        $stepReturn = $cReturn->approvalSteps()->where('step_order', 1)->firstOrFail();
        $stepReject = $cReject->approvalSteps()->where('step_order', 1)->firstOrFail();
        $stepBulk1 = $cBulk1->approvalSteps()->where('step_order', 1)->firstOrFail();
        $stepBulk2 = $cBulk2->approvalSteps()->where('step_order', 1)->firstOrFail();

        // Creator cannot self-approve
        Sanctum::actingAs($this->teacher);
        $this->postJson("/api/mobile/notifications/approvals/{$stepApprove->id}/approve")
            ->assertStatus(403)
            ->assertJsonPath('status', false);

        // Supervisor count, list, show
        Sanctum::actingAs($this->supervisor);
        $this->getJson('/api/mobile/notifications/approvals/count')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('pending_count', 5);

        $this->getJson('/api/mobile/notifications/approvals')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonStructure(['status', 'data']);

        $this->getJson("/api/mobile/notifications/approvals/{$stepApprove->id}")
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.id', $stepApprove->id);

        // Approve step 1 -> advances to step 2
        $this->postJson("/api/mobile/notifications/approvals/{$stepApprove->id}/approve", ['comment' => 'موافق'])
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertSame(2, $cApprove->fresh()->current_step);
        $this->assertSame(NotificationCampaign::STATUS_PENDING_APPROVAL, $cApprove->fresh()->status);

        // Return requires comment
        $this->postJson("/api/mobile/notifications/approvals/{$stepReturn->id}/return", [])
            ->assertStatus(422);
        $this->postJson("/api/mobile/notifications/approvals/{$stepReturn->id}/return", ['comment' => 'يرجى التعديل'])
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertSame(NotificationCampaign::STATUS_RETURNED, $cReturn->fresh()->status);

        // Reject requires reason
        $this->postJson("/api/mobile/notifications/approvals/{$stepReject->id}/reject", [])
            ->assertStatus(422);
        $this->postJson("/api/mobile/notifications/approvals/{$stepReject->id}/reject", ['reason' => 'محتوى مكرر'])
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertSame(NotificationCampaign::STATUS_REJECTED, $cReject->fresh()->status);

        // Bulk approve
        $this->postJson('/api/mobile/notifications/approvals/bulk-approve', [
            'step_ids' => [$stepBulk1->id, $stepBulk2->id],
            'comment' => 'اعتماد جماعي',
        ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('approved_count', 2);

        $this->assertSame(NotificationApprovalStep::STATUS_APPROVED, $stepBulk1->fresh()->status);
        $this->assertSame(NotificationApprovalStep::STATUS_APPROVED, $stepBulk2->fresh()->status);
    }

    public function test_mobile_campaigns_preview_store_and_my_campaigns(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->teacher);

        $preview = $this->postJson('/api/mobile/notifications/campaigns/preview', [
            'title' => 'معاينة حملة',
            'message' => 'نص تجريبي للمعاينة',
            'type' => 'general',
            'target_type' => 'own_class_parents',
            'channels' => ['in_app' => true],
        ]);

        $preview->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'estimated_recipients',
                    'allowed',
                    'errors',
                    'requires_approval',
                    'rule_name',
                    'steps',
                ],
            ]);

        $campaign = $this->createSubmittedTeacherCampaign('حملة مع عدادات تسليم');

        NotificationDelivery::create([
            'campaign_id' => $campaign->id,
            'user_id' => $this->parent->id,
            'channel' => 'in_app',
            'status' => NotificationDelivery::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now(),
        ]);

        $list = $this->getJson('/api/mobile/notifications/campaigns');
        $list->assertOk()->assertJsonPath('status', true);

        $items = collect($list->json('data.data'));
        $found = $items->firstWhere('id', $campaign->id);
        $this->assertNotNull($found);
        $this->assertSame(1, (int) $found['deliveries_sent_count']);
        $this->assertSame(0, (int) $found['deliveries_failed_count']);
        $this->assertSame(0, (int) $found['deliveries_pending_count']);
    }

    public function test_mobile_user_notifications_read_read_all_and_fcm_token(): void
    {
        $n1 = Notification::create([
            'user_id' => $this->parent->id,
            'sender_id' => $this->manager->id,
            'branch_id' => $this->branch->id,
            'title' => 'إشعار عام',
            'message' => 'تفاصيل عامة',
            'type' => 'general',
            'target_type' => 'users',
            'target_users' => [$this->parent->id],
            'is_read' => false,
        ]);

        $n2 = Notification::create([
            'user_id' => $this->parent->id,
            'sender_id' => $this->manager->id,
            'branch_id' => $this->branch->id,
            'title' => 'إشعار هام',
            'message' => 'تفاصيل هامة',
            'type' => 'important',
            'target_type' => 'users',
            'target_users' => [$this->parent->id],
            'is_read' => false,
        ]);

        Sanctum::actingAs($this->parent);

        $this->getJson('/api/mobile/features/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'notifications');

        $filtered = $this->getJson('/api/mobile/features/notifications/all?type=important&status=unread');
        $filtered->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.total', 2)
            ->assertJsonPath('stats.unread', 2)
            ->assertJsonPath('stats.important', 1);
        $this->assertCount(1, $filtered->json('data.data'));

        // Mark one as read
        $this->postJson("/api/mobile/features/notifications/{$n1->id}/read")
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertTrue(
            UserNotificationRead::where('user_id', $this->parent->id)
                ->where('notification_id', $n1->id)
                ->exists()
        );
        $this->getJson('/api/mobile/features/notifications')->assertOk()->assertJsonPath('unread_count', 1);

        // Mark all as read
        $this->postJson('/api/mobile/features/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->getJson('/api/mobile/features/notifications')->assertOk()->assertJsonPath('unread_count', 0);

        // Missing FCM token returns 422
        $this->postJson('/api/mobile/features/notifications/fcm-token', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Valid FCM token saves via all three registered endpoints
        $this->postJson('/api/mobile/features/notifications/fcm-token', ['fcm_token' => 'mobile-token-001'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame('mobile-token-001', $this->parent->fresh()->fcm_token);

        $this->postJson('/api/mobile/features/user/device-token', ['token' => 'mobile-token-002'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame('mobile-token-002', $this->parent->fresh()->fcm_token);

        $this->postJson('/api/mobile/user/device-token', ['token' => 'mobile-token-003'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame('mobile-token-003', $this->parent->fresh()->fcm_token);
    }
}
