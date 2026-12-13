<?php

namespace Tests\Feature\Executive;

use App\Jobs\Executive\SendChairmanCircularPushJob;
use App\Models\ActivityLog;
use App\Models\AppraisalCycle;
use App\Models\AppraisalTemplate;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\Leave;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ChairmanDashboardGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

        $this->branchA = Branch::create(['name' => 'فرع البنين', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'فرع البنات', 'is_active' => true]);
    }

    private function createUserWithRole(string $roleName, ?int $branchId = null, array $extra = []): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create(array_merge([
            'branch_id' => $branchId,
            'role_id'   => $role->id,
            'name'      => $roleName . ' اختبار',
            'username'  => 'user_' . uniqid(),
            'email'     => 'u_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ], $extra));
    }

    public function test_guests_are_redirected_and_non_chairman_roles_are_forbidden(): void
    {
        $this->get(route('executive.dashboard'))->assertRedirect(route('login'));

        foreach (['طالب', 'معلم', 'مدير الفرع', 'مدير النظام'] as $roleName) {
            $user = $this->createUserWithRole($roleName, $this->branchA->id);

            $this->actingAs($user)->get(route('executive.dashboard'))->assertForbidden();
            $this->actingAs($user)->get(route('executive.approvals'))->assertForbidden();
            $this->actingAs($user)->post(route('executive.approvals.decide'), [])->assertForbidden();
            $this->actingAs($user)->post(route('executive.announcements.store'), [])->assertForbidden();
        }
    }

    public function test_chairman_and_explicitly_permitted_executive_role_can_access_dashboard(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);

        $this->actingAs($chairman)->get(route('executive.dashboard'))->assertOk();
        $this->actingAs($chairman)->get(route('executive.approvals'))->assertOk();

        $deputyRole = Role::create([
            'name'           => 'نائب رئيس مجلس الإدارة',
            'is_system_role' => false,
            'access_type'    => 'dashboard',
        ]);
        $perm = Permission::where('name', 'إدارة لوحة القيادة التنفيذية')->firstOrFail();
        $deputyRole->permissions()->attach($perm->id);

        $deputy = User::create([
            'branch_id' => null,
            'role_id'   => $deputyRole->id,
            'name'      => 'نائب رئيس المجلس',
            'username'  => 'deputy_' . uniqid(),
            'email'     => 'deputy_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->actingAs($deputy)->get(route('executive.dashboard'))->assertOk();
    }

    public function test_branch_switch_does_not_persist_branch_id_to_database_and_logs_activity(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);

        $this->actingAs($chairman)
            ->post(route('executive.switch-branch'), [
                'branch_id' => $this->branchA->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('chairman_active_branch_id', $this->branchA->id);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'    => $chairman->id,
            'branch_id'  => $this->branchA->id,
            'table_name' => 'branches',
        ]);

        $this->actingAs($chairman)
            ->patch(route('profile.update'), [
                'name'  => 'رئيس المجلس المحدّث',
                'email' => $chairman->email,
            ])
            ->assertRedirect(route('profile.edit'));

        $chairman->refresh();
        $this->assertSame('رئيس المجلس المحدّث', $chairman->name);
        $this->assertNull($chairman->branch_id);
    }

    public function test_chairman_leave_request_approval_creates_leave_updates_attendance_logs_activity_and_blocks_duplicate(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacher = $this->createUserWithRole('معلم', $this->branchA->id);
        $employee = Employee::create(['user_id' => $teacher->id]);

        $date = now()->toDateString();
        $attendance = Attendance::create([
            'employee_id' => $employee->id,
            'branch_id'   => $this->branchA->id,
            'date'        => $date,
            'status'      => 'absent',
        ]);

        $employeeRequest = EmployeeRequest::create([
            'employee_id' => $employee->id,
            'branch_id'   => $this->branchA->id,
            'type'        => 'leave',
            'status'      => 'pending',
            'details'     => [
                'start_date' => $date,
                'end_date'   => $date,
            ],
            'employee_notes' => 'ظرف طارئ',
        ]);

        // Chairman has override authority even without LeaveBalance
        $this->actingAs($chairman)
            ->post(route('executive.approvals.decide'), [
                'item_type' => 'request',
                'item_id'   => $employeeRequest->id,
                'decision'  => 'approve',
                'notes'     => 'موافق باستثناء رئيس المجلس',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $employeeRequest->fresh()->status);
        $this->assertDatabaseHas('leaves', [
            'employee_id' => $employee->id,
            'status'      => 'approved',
        ]);
        $this->assertSame('leave', $attendance->fresh()->status);

        $log = ActivityLog::where('user_id', $chairman->id)
            ->where('table_name', 'employee_requests')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame('pending', $log->old_values['status'] ?? null);
        $this->assertSame('approved', $log->new_values['status'] ?? null);

        // Duplicate decision must be rejected
        $this->actingAs($chairman)
            ->post(route('executive.approvals.decide'), [
                'item_type' => 'request',
                'item_id'   => $employeeRequest->id,
                'decision'  => 'reject',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('approved', $employeeRequest->fresh()->status);
    }

    public function test_chairman_cannot_approve_appraisal_before_manager_evaluation(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacher = $this->createUserWithRole('معلم', $this->branchA->id);
        $employee = Employee::create(['user_id' => $teacher->id]);

        $cycle = AppraisalCycle::create([
            'branch_id'  => $this->branchA->id,
            'title'      => 'دورة تقييم 2026',
            'type'       => 'annual',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date'   => now()->addMonth()->toDateString(),
            'status'     => 'active',
        ]);

        $template = AppraisalTemplate::create([
            'branch_id' => $this->branchA->id,
            'title'     => 'نموذج تقييم المعلمين',
            'is_active' => true,
        ]);

        $pendingManager = EmployeeAppraisal::create([
            'employee_id' => $employee->id,
            'cycle_id'    => $cycle->id,
            'template_id' => $template->id,
            'status'      => 'pending_manager',
            'self_score'  => 95,
        ]);

        $pendingHr = EmployeeAppraisal::create([
            'employee_id'   => $employee->id,
            'cycle_id'      => $cycle->id,
            'template_id'   => $template->id,
            'status'        => 'pending_hr',
            'self_score'    => 95,
            'manager_score' => 82,
        ]);

        $this->actingAs($chairman)
            ->post(route('executive.approvals.decide'), [
                'item_type' => 'appraisal',
                'item_id'   => $pendingManager->id,
                'decision'  => 'approve',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $pendingManager->refresh();
        $this->assertSame('pending_manager', $pendingManager->status);
        $this->assertNull($pendingManager->final_score);

        $this->actingAs($chairman)
            ->post(route('executive.approvals.decide'), [
                'item_type' => 'appraisal',
                'item_id'   => $pendingHr->id,
                'decision'  => 'approve',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pendingHr->refresh();
        $this->assertSame('completed', $pendingHr->status);
        $this->assertEquals(82.0, (float) $pendingHr->final_score);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'    => $chairman->id,
            'branch_id'  => $this->branchA->id,
            'table_name' => 'employee_appraisals',
        ]);
    }

    public function test_chairman_announcement_validates_branch_queues_push_and_logs_activity(): void
    {
        Queue::fake();

        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $this->createUserWithRole('معلم', $this->branchA->id, [
            'fcm_token' => 'test_fcm_token_branch_a',
        ]);

        $this->actingAs($chairman)
            ->post(route('executive.announcements.store'), [
                'title'     => 'تعميم غير صالح',
                'message'   => 'نص التعميم',
                'audience'  => 'teachers',
                'branch_id' => 999999,
            ])
            ->assertSessionHasErrors('branch_id');

        $this->actingAs($chairman)
            ->post(route('executive.announcements.store'), [
                'title'     => 'تعميم بدء الاختبارات',
                'message'   => 'يرجى الالتزام بالخطة الزمنية للاختبارات.',
                'audience'  => 'teachers',
                'branch_id' => $this->branchA->id,
                'send_push' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(SendChairmanCircularPushJob::class);

        $this->assertDatabaseHas('notifications', [
            'sender_id' => $chairman->id,
            'branch_id' => $this->branchA->id,
            'type'      => 'chairman_directive',
            'title'     => 'تعميم بدء الاختبارات',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id'    => $chairman->id,
            'branch_id'  => $this->branchA->id,
            'table_name' => 'notifications',
        ]);
    }

    public function test_chairman_bulk_decision_processes_valid_items_and_skips_ineligible(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacher = $this->createUserWithRole('معلم', $this->branchA->id);
        $employee = Employee::create(['user_id' => $teacher->id]);

        $req1 = EmployeeRequest::create([
            'employee_id'    => $employee->id,
            'branch_id'      => $this->branchA->id,
            'type'           => 'certificate',
            'status'         => 'pending',
            'employee_notes' => 'طلب تعريف بالراتب 1',
        ]);

        $req2 = EmployeeRequest::create([
            'employee_id'    => $employee->id,
            'branch_id'      => $this->branchA->id,
            'type'           => 'certificate',
            'status'         => 'pending',
            'employee_notes' => 'طلب تعريف بالراتب 2',
        ]);

        $cycle = AppraisalCycle::create([
            'branch_id'  => $this->branchA->id,
            'title'      => 'دورة جماعية',
            'type'       => 'annual',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date'   => now()->addMonth()->toDateString(),
            'status'     => 'active',
        ]);

        $template = AppraisalTemplate::create([
            'branch_id' => $this->branchA->id,
            'title'     => 'نموذج تقييم',
            'is_active' => true,
        ]);

        $pendingManagerAppraisal = EmployeeAppraisal::create([
            'employee_id' => $employee->id,
            'cycle_id'    => $cycle->id,
            'template_id' => $template->id,
            'status'      => 'pending_manager',
            'self_score'  => 90,
        ]);

        $this->actingAs($chairman)
            ->post(route('executive.approvals.bulk-decide'), [
                'items' => [
                    ['item_type' => 'request', 'item_id' => $req1->id],
                    ['item_type' => 'request', 'item_id' => $req2->id],
                    ['item_type' => 'appraisal', 'item_id' => $pendingManagerAppraisal->id],
                ],
                'decision' => 'approve',
                'notes'    => 'اعتماد جماعي',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $req1->fresh()->status);
        $this->assertSame('approved', $req2->fresh()->status);
        $this->assertSame('pending_manager', $pendingManagerAppraisal->fresh()->status);

        $this->assertSame(
            2,
            ActivityLog::where('user_id', $chairman->id)
                ->where('table_name', 'employee_requests')
                ->count()
        );
    }
}
