<?php

namespace Tests\Feature\HR;

use App\Models\AchievementType;
use App\Models\AppraisalCycle;
use App\Models\AppraisalTemplate;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAchievement;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\EmployeeViolation;
use App\Models\JobGrade;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Permission;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\ViolationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileHrApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeBranch(array $overrides = []): Branch
    {
        return Branch::create(array_merge([
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'radius_meters' => 500,
        ], $overrides));
    }

    private function makeUser(Branch $branch, string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => $roleName === 'مدير النظام', 'access_type' => 'both']
        );
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'hr']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'mob_' . uniqid(),
            'email' => 'mob_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_mobile_geolocation_attendance_flow_and_duplicate_guard(): void
    {
        $this->travelTo(now()->setTime(7, 5, 0));

        $branch = $this->makeBranch();
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);

        $nonEmpUser = $this->makeUser($branch, 'ولي أمر');
        Sanctum::actingAs($nonEmpUser);
        $this->getJson('/api/attendance/today-shifts')->assertForbidden();

        $empUser = $this->makeUser($branch, 'معلم', ['مراجعة الحضور والانصراف']);
        $employee = Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id]);
        $shift = Shift::create([
            'branch_id' => $branch->id,
            'name' => 'الصباحية',
            'start_time' => '07:00',
            'end_time' => '14:00',
            'grace_period_minutes' => 15,
            'is_active' => true,
        ]);

        DB::table('branch_employee_shift')->insert([
            'branch_id' => $branch->id,
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'working_days' => json_encode([0, 1, 2, 3, 4, 5, 6]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($empUser);

        $this->getJson('/api/attendance/today-shifts')
            ->assertOk()
            ->assertJsonPath('success', true);

        // Outside geofence rejected
        $this->postJson('/api/attendance/check-in', [
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'latitude' => 21.3891,
            'longitude' => 39.8579,
        ])->assertStatus(422);

        // Inside geofence succeeds
        $this->postJson('/api/attendance/check-in', [
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ])->assertOk()->assertJsonPath('success', true);

        // Duplicate active check-in rejected
        $this->postJson('/api/attendance/check-in', [
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ])->assertStatus(422);

        // Check-out succeeds
        $this->postJson('/api/attendance/check-out', [
            'employee_id' => $employee->id,
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertNotNull(
            Attendance::where('employee_id', $employee->id)->whereDate('date', today())->value('check_out')
        );

        // Attendance review endpoint
        $this->getJson('/api/mobile/features/attendance-review')->assertOk();
    }

    public function test_mobile_employee_requests_and_leave_balances(): void
    {
        $branch = $this->makeBranch();
        $dept = Department::create(['name' => 'الإدارة', 'branch_id' => $branch->id]);
        $empUser = $this->makeUser($branch, 'موظف', [
            'عرض الطلبات الإدارية',
            'إضافة طلب إداري',
            'عرض أرصدة الإجازات',
        ]);
        $employee = Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id]);

        $leaveType = LeaveType::create([
            'name' => 'إجازة اضطرارية',
            'days_per_year' => 5,
            'is_paid' => true,
        ]);
        LeaveBalance::updateOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => (int) now()->year],
            ['total_days' => 5, 'used_days' => 1]
        );

        Sanctum::actingAs($empUser);

        $requestType = array_key_first(EmployeeRequest::TYPES) ?: 'leave';

        $this->postJson('/api/mobile/features/requests', [
            'type' => $requestType,
            'details' => ['reason' => 'ظرف عائلي'],
            'employee_notes' => 'طلب عبر تطبيق الجوال',
            'employee_signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
        ])->assertStatus(201);

        $this->getJson('/api/mobile/features/requests')->assertOk();
        $this->getJson('/api/mobile/features/my-leave-balances')->assertOk();
    }

    public function test_mobile_appraisals_flow_self_manager_and_hr(): void
    {
        $branch = $this->makeBranch();
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);
        $grade = JobGrade::create(['name' => 'معلم', 'branch_id' => $branch->id]);

        $hrAdmin = $this->makeUser($branch, 'مدير موارد بشرية', ['إدارة التقييمات الإدارية']);
        $managerUser = $this->makeUser($branch, 'مشرف');
        $empUser = $this->makeUser($branch, 'معلم');

        $manager = Employee::create(['user_id' => $managerUser->id, 'department_id' => $dept->id, 'job_grade_id' => $grade->id]);
        $employee = Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id, 'job_grade_id' => $grade->id, 'manager_id' => $manager->id]);

        $template = AppraisalTemplate::create(['title' => 'قالب جوال', 'job_grade_id' => $grade->id, 'is_active' => true]);
        $kpi = $template->kpis()->create(['name' => 'الانضباط', 'weight' => 100, 'max_score' => 5, 'sort_order' => 1]);
        $cycle = AppraisalCycle::create([
            'title' => 'دورة جوال',
            'type' => 'annual',
            'requires_self_appraisal' => true,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
            'status' => 'active',
        ]);

        $appraisal = EmployeeAppraisal::create([
            'cycle_id' => $cycle->id,
            'employee_id' => $employee->id,
            'template_id' => $template->id,
            'manager_id' => $manager->id,
            'status' => 'pending_self',
        ]);
        $score = $appraisal->scores()->create([
            'kpi_id' => $kpi->id,
            'kpi_name' => $kpi->name,
            'weight' => $kpi->weight,
            'max_score' => 5,
        ]);

        Sanctum::actingAs($empUser);
        $this->getJson('/api/mobile/features/appraisals')->assertOk();
        $this->getJson("/api/mobile/features/appraisals/{$appraisal->id}")->assertOk();
        $this->postJson("/api/mobile/features/appraisals/{$appraisal->id}/submit-self", [
            'scores' => [['id' => $score->id, 'self_score' => 4, 'self_note' => 'جيد']],
            'self_comments' => 'ملاحظة ذاتية',
        ])->assertOk();

        $this->assertEquals('pending_manager', $appraisal->fresh()->status);

        Sanctum::actingAs($managerUser);
        $this->postJson("/api/mobile/features/appraisals/{$appraisal->id}/submit-manager", [
            'scores' => [['id' => $score->id, 'manager_score' => 5, 'manager_note' => 'ممتاز']],
            'manager_comments' => 'تقييم المدير',
        ])->assertOk();

        Sanctum::actingAs($hrAdmin);
        $this->postJson("/api/mobile/features/appraisals/{$appraisal->id}/approve-hr")->assertOk();
        $this->assertEquals('approved', $appraisal->fresh()->status);
    }

    public function test_mobile_meetings_reports_infractions_and_achievements(): void
    {
        $branch = $this->makeBranch();
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);
        $grade = JobGrade::create(['name' => 'معلم', 'branch_id' => $branch->id]);

        $manager = $this->makeUser($branch, 'مدير', ['إدارة التقارير', 'إدارة الاجتماعات']);
        $empUser = $this->makeUser($branch, 'معلم', ['عرض مخالفاتي', 'عرض إنجازاتي']);
        Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id, 'job_grade_id' => $grade->id]);

        // Meetings
        $meeting = Meeting::create([
            'branch_id' => $branch->id,
            'supervisor_id' => $manager->id,
            'title' => 'اجتماع جوال',
            'date' => now()->toDateString(),
            'time' => '09:00',
            'type' => 'in_person',
            'agendas' => ['بند 1'],
            'status' => 'scheduled',
        ]);
        MeetingParticipant::create([
            'meeting_id' => $meeting->id,
            'user_id' => $empUser->id,
            'attendance_status' => 'pending',
        ]);

        Sanctum::actingAs($empUser);
        $this->getJson('/api/mobile/features/meetings')->assertOk();
        $this->postJson("/api/mobile/features/meetings/{$meeting->id}/attendance", ['status' => 'attended'])->assertOk();

        Sanctum::actingAs($manager);
        $this->postJson("/api/mobile/features/meetings/{$meeting->id}/complete", [
            'outcomes' => 'نتائج الاجتماع',
            'recommendations' => 'توصيات الاجتماع',
        ])->assertOk();
        $this->assertEquals('completed', $meeting->fresh()->status);

        // Reports
        $template = ReportTemplate::create([
            'branch_id' => $branch->id,
            'job_grade_id' => $grade->id,
            'name' => 'قالب تقرير جوال',
            'period_type' => 'daily',
        ]);
        $template->fields()->create([
            'name' => 'الإنجاز',
            'type' => 'text',
            'is_required' => true,
            'sort_order' => 1,
        ]);

        Sanctum::actingAs($empUser);
        $this->getJson('/api/mobile/features/my-reports/templates')->assertOk();
        $this->postJson("/api/mobile/features/my-reports/submit/{$template->id}", [
            'data' => ['الإنجاز' => 'مكتمل'],
            'period_start_date' => now()->toDateString(),
            'period_end_date' => now()->toDateString(),
            'period_label' => 'اليوم',
        ])->assertOk();
        $this->getJson('/api/mobile/features/my-reports')->assertOk();

        $report = Report::where('template_id', $template->id)->where('submitter_id', $empUser->id)->firstOrFail();

        Sanctum::actingAs($manager);
        $this->getJson('/api/mobile/features/admin-reports')->assertOk();
        $this->postJson("/api/mobile/features/admin-reports/{$report->id}/review", [
            'status' => 'reviewed',
            'review_notes' => 'تمت المراجعة',
        ])->assertOk();
        $this->assertEquals('reviewed', $report->fresh()->status);

        // Infractions & Achievements
        $vType = ViolationType::create(['name' => 'تأخر', 'first_time_action' => 'تنبيه', 'is_active' => true]);
        $violation = EmployeeViolation::create([
            'branch_id' => $branch->id,
            'user_id' => $empUser->id,
            'recorded_by' => $manager->id,
            'violation_type_id' => $vType->id,
            'violation_date' => now()->toDateString(),
            'details' => 'تأخر صباحي',
            'action_taken' => 'تنبيه',
            'status' => 'قيد المتابعة',
        ]);

        $aType = AchievementType::create(['name' => 'مبادرة', 'points' => 20, 'is_active' => true]);
        $achievement = EmployeeAchievement::create([
            'branch_id' => $branch->id,
            'user_id' => $empUser->id,
            'recorded_by' => $manager->id,
            'achievement_type_id' => $aType->id,
            'achievement_date' => now()->toDateString(),
            'details' => 'مبادرة مميزة',
            'points' => 20,
        ]);

        Sanctum::actingAs($empUser);
        $this->getJson('/api/mobile/features/infractions')->assertOk();
        $this->postJson("/api/mobile/features/infractions/{$violation->id}/sign", [
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
        ])->assertOk();

        $this->getJson('/api/mobile/features/achievements')->assertOk();
        $this->postJson("/api/mobile/features/achievements/{$achievement->id}/sign", [
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
        ])->assertOk();
    }
}
