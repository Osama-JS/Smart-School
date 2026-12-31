<?php

namespace Tests\Feature\Executive;

use App\Jobs\Executive\SendChairmanCircularPushJob;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\AppraisalCycle;
use App\Models\AppraisalTemplate;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\ClinicVisit;
use App\Models\Division;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Leave;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Models\StudentTransportSubscription;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\Executive\ExecutiveCache;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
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

    private function createActiveStudentInBranch(Branch $branch): Student
    {
        $academicYear = AcademicYear::firstOrCreate(
            ['branch_id' => $branch->id, 'name' => '2026-2027'],
            [
                'start_date' => now()->subMonths(2)->toDateString(),
                'end_date'   => now()->addMonths(8)->toDateString(),
                'is_active'  => true,
            ]
        );
        $section = Section::firstOrCreate(['branch_id' => $branch->id, 'name' => 'المرحلة الابتدائية']);
        $grade = Grade::firstOrCreate(['branch_id' => $branch->id, 'section_id' => $section->id, 'name' => 'الصف الأول']);
        $division = Division::firstOrCreate(
            ['branch_id' => $branch->id, 'grade_id' => $grade->id, 'name' => 'أ'],
            ['academic_year_id' => $academicYear->id]
        );

        $studentUser = $this->createUserWithRole('طالب', $branch->id);
        $student = Student::create(['user_id' => $studentUser->id]);
        Enrollment::create([
            'student_id'       => $student->id,
            'division_id'      => $division->id,
            'academic_year_id' => $academicYear->id,
            'status'           => 'active',
        ]);

        return $student;
    }

    public function test_executive_dashboard_and_branch_details_return_accurate_cross_branch_data_in_all_mode_and_after_branch_switch(): void
    {
        ExecutiveCache::forgetDashboard();

        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $managerA = $this->createUserWithRole('مدير الفرع', $this->branchA->id, ['name' => 'مدير فرع البنين']);
        $managerB = $this->createUserWithRole('مدير الفرع', $this->branchB->id, ['name' => 'مدير فرع البنات']);

        $this->createUserWithRole('معلم', $this->branchA->id);
        $this->createUserWithRole('معلم', $this->branchB->id);

        $this->createActiveStudentInBranch($this->branchA);
        $this->createActiveStudentInBranch($this->branchB);

        ActivityLog::create([
            'user_id'    => $managerB->id,
            'branch_id'  => $this->branchB->id,
            'action'     => 'نشاط اختباري في فرع البنات',
            'table_name' => 'branches',
        ]);

        // In 'all' mode (branch_id = null), Chairman must see both branches accurately
        $this->actingAs($chairman)
            ->get(route('executive.dashboard', ['refresh' => 1]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($managerA, $managerB) {
                $page->where('kpis.students_total', 2)
                    ->where('kpis.managers_total', 2)
                    ->has('branchesMatrix', 2);

                $matrix = collect($page->toArray()['props']['branchesMatrix'])->keyBy('id');
                $this->assertSame($managerA->name, $matrix[$this->branchA->id]['manager_name']);
                $this->assertSame($managerB->name, $matrix[$this->branchB->id]['manager_name']);
                $this->assertSame(1, $matrix[$this->branchA->id]['students_count']);
                $this->assertSame(1, $matrix[$this->branchB->id]['students_count']);

                $alerts = collect($page->toArray()['props']['alerts']);
                $this->assertFalse($alerts->contains(fn ($a) => str_starts_with($a['id'], 'no-manager-')));
            });

        $this->actingAs($chairman)
            ->get(route('executive.branches.show', $this->branchB->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branch.manager.id', $managerB->id)
                ->where('stats.students_count', 1)
                ->where('stats.teachers_count', 1)
                ->has('recentActivities', 1)
            );

        // After switching Chairman to branch A, executive dashboard & branch B details must remain cross-branch accurate
        $this->actingAs($chairman)
            ->post(route('executive.switch-branch'), ['branch_id' => $this->branchA->id])
            ->assertRedirect();

        $this->actingAs($chairman)
            ->get(route('executive.dashboard', ['refresh' => 1]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($managerA, $managerB) {
                $page->where('kpis.students_total', 2)
                    ->where('kpis.managers_total', 2);

                $matrix = collect($page->toArray()['props']['branchesMatrix'])->keyBy('id');
                $this->assertSame($managerA->name, $matrix[$this->branchA->id]['manager_name']);
                $this->assertSame($managerB->name, $matrix[$this->branchB->id]['manager_name']);
            });

        $this->actingAs($chairman)
            ->get(route('executive.branches.show', $this->branchB->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branch.manager.id', $managerB->id)
                ->where('stats.students_count', 1)
                ->where('stats.teachers_count', 1)
            );
    }

    public function test_dashboard_pending_approvals_total_matches_approvals_center_across_all_six_types(): void
    {
        ExecutiveCache::forgetDashboard();

        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacherA = $this->createUserWithRole('معلم', $this->branchA->id);
        $employeeA = Employee::create(['user_id' => $teacherA->id]);

        $studentB = $this->createActiveStudentInBranch($this->branchB);
        $academicYearB = AcademicYear::where('branch_id', $this->branchB->id)->firstOrFail();

        // 1) Employee Request (branch A)
        EmployeeRequest::create([
            'employee_id'    => $employeeA->id,
            'branch_id'      => $this->branchA->id,
            'type'           => 'certificate',
            'status'         => 'pending',
            'employee_notes' => 'طلب تعريف',
        ]);

        // 2) Leave (branch A)
        Leave::create([
            'employee_id' => $employeeA->id,
            'start_date'  => now()->toDateString(),
            'end_date'    => now()->toDateString(),
            'status'      => 'pending',
        ]);

        // 3) Appraisal pending_hr (branch A)
        $cycle = AppraisalCycle::create([
            'branch_id'  => $this->branchA->id,
            'title'      => 'دورة اختبارية',
            'type'       => 'annual',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date'   => now()->addMonth()->toDateString(),
            'status'     => 'active',
        ]);
        $template = AppraisalTemplate::create([
            'branch_id' => $this->branchA->id,
            'title'     => 'قالب تقييم',
            'is_active' => true,
        ]);
        EmployeeAppraisal::create([
            'employee_id'   => $employeeA->id,
            'cycle_id'      => $cycle->id,
            'template_id'   => $template->id,
            'status'        => 'pending_hr',
            'manager_score' => 88,
        ]);

        // 4) Study Plan (branch A)
        $sectionA = Section::create(['branch_id' => $this->branchA->id, 'name' => 'ابتدائي']);
        $gradeA = Grade::create(['branch_id' => $this->branchA->id, 'section_id' => $sectionA->id, 'name' => 'أول']);
        $subjectA = Subject::create(['branch_id' => $this->branchA->id, 'name' => 'رياضيات']);
        StudyPlan::create([
            'teacher_id' => $teacherA->id,
            'grade_id'   => $gradeA->id,
            'subject_id' => $subjectA->id,
            'title'      => 'خطة دراسية',
            'status'     => 'pending',
        ]);

        // 5) Report (branch B)
        $reportTemplate = ReportTemplate::create([
            'branch_id'   => $this->branchB->id,
            'name'        => 'تقرير دوري',
            'period_type' => 'monthly',
        ]);
        $teacherB = $this->createUserWithRole('معلم', $this->branchB->id);
        Report::create([
            'branch_id'          => $this->branchB->id,
            'report_template_id' => $reportTemplate->id,
            'submitter_id'       => $teacherB->id,
            'status'             => 'pending',
            'data'               => [],
        ]);

        // 6) Student Discount (branch B)
        $enrollmentB = Enrollment::where('student_id', $studentB->id)->firstOrFail();
        $invoiceB = StudentInvoice::create([
            'branch_id'         => $this->branchB->id,
            'student_id'        => $studentB->id,
            'enrollment_id'     => $enrollmentB->id,
            'academic_year_id'  => $academicYearB->id,
            'invoice_number'    => 'INV-EXEC-001',
            'issue_date'        => now()->toDateString(),
            'subtotal'          => 1000,
            'discount_total'    => 0,
            'tax_total'         => 0,
            'net_total'         => 1000,
            'paid_total'        => 0,
            'remaining_balance' => 1000,
            'status'            => 'unpaid',
            'created_by'        => $chairman->id,
        ]);
        StudentDiscount::create([
            'branch_id'         => $this->branchB->id,
            'student_id'        => $studentB->id,
            'invoice_id'        => $invoiceB->id,
            'title'             => 'خصم أخوة',
            'type'              => 'fixed',
            'value'             => 100,
            'calculated_amount' => 100,
            'status'            => StudentDiscount::STATUS_PENDING,
            'requested_by'      => $teacherB->id,
        ]);

        $dashboardTotal = null;
        $approvalsTotal = null;

        $this->actingAs($chairman)
            ->get(route('executive.dashboard', ['refresh' => 1]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$dashboardTotal) {
                $kpis = $page->toArray()['props']['kpis'];
                $this->assertSame(1, $kpis['pending_reports']);
                $this->assertSame(1, $kpis['pending_discounts']);
                $this->assertSame(6, $kpis['pending_approvals_total']);
                $dashboardTotal = $kpis['pending_approvals_total'];
            });

        $this->actingAs($chairman)
            ->get(route('executive.approvals'))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$approvalsTotal, $teacherA) {
                $props = $page->toArray()['props'];
                $approvalsTotal = $props['counts']['total'];
                $this->assertSame(6, $approvalsTotal);
                $this->assertSame('requests', $props['activeTab']);
                $this->assertSame(1, $props['paginator']['total']);
                $this->assertSame($teacherA->name, $props['paginator']['data'][0]['person_name']);
            });

        $this->actingAs($chairman)
            ->get(route('executive.approvals', ['tab' => 'reports']))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($teacherB) {
                $props = $page->toArray()['props'];
                $this->assertSame('reports', $props['activeTab']);
                $this->assertSame(1, $props['paginator']['total']);
                $this->assertSame($teacherB->name, $props['paginator']['data'][0]['person_name']);
            });

        $this->assertSame($approvalsTotal, $dashboardTotal);
    }

    public function test_chairman_announcement_dispatches_push_for_multi_device_tokens_and_cross_branch_recipients(): void
    {
        Queue::fake();

        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $this->createUserWithRole('معلم', $this->branchA->id, [
            'fcm_token' => 'legacy_token_branch_a',
        ]);
        $teacherB = $this->createUserWithRole('معلم', $this->branchB->id, [
            'fcm_token' => null,
        ]);

        UserDeviceToken::registerForUser($teacherB->id, 'device_token_b_1', ['platform' => 'android']);
        UserDeviceToken::registerForUser($teacherB->id, 'device_token_b_2', ['platform' => 'ios']);

        // Switch chairman to branch A to ensure branch scope never filters out branch B recipients
        $this->actingAs($chairman)
            ->post(route('executive.switch-branch'), ['branch_id' => $this->branchA->id])
            ->assertRedirect();

        $this->actingAs($chairman)
            ->post(route('executive.announcements.store'), [
                'title'     => 'تعميم لجميع الفروع',
                'message'   => 'يرجى الاطلاع والتنفيذ الفوري.',
                'audience'  => 'teachers',
                'branch_id' => 'all',
                'send_push' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(SendChairmanCircularPushJob::class, function (SendChairmanCircularPushJob $job) {
            return in_array('legacy_token_branch_a', $job->tokens, true)
                && in_array('device_token_b_1', $job->tokens, true)
                && in_array('device_token_b_2', $job->tokens, true)
                && count($job->tokens) === 3;
        });
    }

    public function test_granular_executive_permissions_for_view_export_and_delegated_manage(): void
    {
        // 1) View-only role
        $viewerRole = Role::create([
            'name'           => 'مراقب تنفيذي',
            'is_system_role' => false,
            'access_type'    => 'dashboard',
        ]);
        $viewPerm = Permission::where('name', 'عرض لوحة القيادة التنفيذية')->firstOrFail();
        $viewerRole->permissions()->attach($viewPerm->id);

        $viewer = User::create([
            'branch_id' => $this->branchA->id,
            'role_id'   => $viewerRole->id,
            'name'      => 'مراقب تنفيذي',
            'username'  => 'exec_viewer_' . uniqid(),
            'email'     => 'exec_viewer_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->actingAs($viewer)->get(route('executive.dashboard'))->assertOk();
        $this->actingAs($viewer)->get(route('executive.branches.show', $this->branchA->id))->assertOk();
        $this->actingAs($viewer)->get(route('executive.academic-comparison'))->assertOk();

        $this->actingAs($viewer)->get(route('executive.approvals'))->assertForbidden();
        $this->actingAs($viewer)->post(route('executive.approvals.decide'), [])->assertForbidden();
        $this->actingAs($viewer)->get(route('executive.announcements'))->assertForbidden();
        $this->actingAs($viewer)->post(route('executive.announcements.store'), [])->assertForbidden();
        $this->actingAs($viewer)->post(route('executive.switch-branch'), ['branch_id' => $this->branchA->id])->assertForbidden();
        $this->actingAs($viewer)->get(route('executive.report.pdf'))->assertForbidden();
        $this->actingAs($viewer)->get(route('executive.academic-comparison.pdf'))->assertForbidden();

        // 2) Export-only role
        $exporterRole = Role::create([
            'name'           => 'مصدّر تقارير تنفيذية',
            'is_system_role' => false,
            'access_type'    => 'dashboard',
        ]);
        $exportPerm = Permission::where('name', 'تصدير تقارير لوحة القيادة')->firstOrFail();
        $exporterRole->permissions()->attach($exportPerm->id);

        $exporter = User::create([
            'branch_id' => $this->branchA->id,
            'role_id'   => $exporterRole->id,
            'name'      => 'مصدّر تقارير',
            'username'  => 'exec_exporter_' . uniqid(),
            'email'     => 'exec_exporter_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->assertTrue($exporter->canExportExecutive());
        $this->assertFalse($exporter->canManageExecutive());
        $this->actingAs($exporter)->get(route('executive.approvals'))->assertForbidden();
        $this->actingAs($exporter)->post(route('executive.switch-branch'), ['branch_id' => $this->branchA->id])->assertForbidden();

        // 3) Delegated manage role can switch branch & ApplyChairmanBranchContext applies branch_id in memory
        $deputyRole = Role::create([
            'name'           => 'نائب تنفيذي مفوّض',
            'is_system_role' => false,
            'access_type'    => 'dashboard',
        ]);
        $managePerm = Permission::where('name', 'إدارة لوحة القيادة التنفيذية')->firstOrFail();
        $deputyRole->permissions()->attach($managePerm->id);

        $deputy = User::create([
            'branch_id' => null,
            'role_id'   => $deputyRole->id,
            'name'      => 'نائب تنفيذي',
            'username'  => 'exec_deputy_' . uniqid(),
            'email'     => 'exec_deputy_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->actingAs($deputy)
            ->post(route('executive.switch-branch'), ['branch_id' => $this->branchB->id])
            ->assertRedirect()
            ->assertSessionHas('chairman_active_branch_id', $this->branchB->id);

        $this->actingAs($deputy)
            ->get(route('executive.dashboard'))
            ->assertOk();
        $this->assertSame($this->branchB->id, (int) $deputy->branch_id);
        $this->assertNull($deputy->fresh()->branch_id);
    }

    public function test_chairman_leave_approval_updates_attendance_across_branches_when_chairman_has_null_branch(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacherB = $this->createUserWithRole('معلم', $this->branchB->id);
        $employeeB = Employee::create(['user_id' => $teacherB->id]);

        $date = now()->toDateString();
        $attendanceB = Attendance::create([
            'employee_id' => $employeeB->id,
            'branch_id'   => $this->branchB->id,
            'date'        => $date,
            'status'      => 'absent',
        ]);

        $leaveB = Leave::create([
            'employee_id' => $employeeB->id,
            'start_date'  => $date,
            'end_date'    => $date,
            'status'      => 'pending',
            'reason'      => 'إجازة عارضة',
        ]);

        // Approve while Chairman has branch_id = null
        $this->actingAs($chairman)
            ->post(route('executive.approvals.decide'), [
                'item_type' => 'leave',
                'item_id'   => $leaveB->id,
                'decision'  => 'approve',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $leaveB->fresh()->status);
        $this->assertSame('leave', $attendanceB->fresh()->status);

        // Repeat test while Chairman is switched to branch A and approves a leave in branch B
        $nextDate = now()->addDay()->toDateString();
        $attendanceB2 = Attendance::create([
            'employee_id' => $employeeB->id,
            'branch_id'   => $this->branchB->id,
            'date'        => $nextDate,
            'status'      => 'absent',
        ]);
        $leaveB2 = Leave::create([
            'employee_id' => $employeeB->id,
            'start_date'  => $nextDate,
            'end_date'    => $nextDate,
            'status'      => 'pending',
            'reason'      => 'إجازة ثانية',
        ]);

        $this->actingAs($chairman)
            ->post(route('executive.switch-branch'), ['branch_id' => $this->branchA->id])
            ->assertRedirect();

        $this->actingAs($chairman)
            ->post(route('executive.approvals.decide'), [
                'item_type' => 'leave',
                'item_id'   => $leaveB2->id,
                'decision'  => 'approve',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $leaveB2->fresh()->status);
        $this->assertSame('leave', $attendanceB2->fresh()->status);
    }

    public function test_approvals_center_supports_server_side_pagination_beyond_one_page(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacher = $this->createUserWithRole('معلم', $this->branchA->id);
        $employee = Employee::create(['user_id' => $teacher->id]);

        for ($i = 1; $i <= 18; $i++) {
            EmployeeRequest::create([
                'employee_id'    => $employee->id,
                'branch_id'      => $this->branchA->id,
                'type'           => 'certificate',
                'status'         => 'pending',
                'employee_notes' => "طلب رقم {$i}",
            ]);
        }

        $this->actingAs($chairman)
            ->get(route('executive.approvals', ['tab' => 'requests', 'page' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.requests', 18)
                ->where('paginator.total', 18)
                ->where('paginator.per_page', 15)
                ->where('paginator.current_page', 1)
                ->where('paginator.last_page', 2)
                ->has('paginator.data', 15)
            );

        $this->actingAs($chairman)
            ->get(route('executive.approvals', ['tab' => 'requests', 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('paginator.current_page', 2)
                ->has('paginator.data', 3)
            );
    }

    public function test_approval_details_endpoint_returns_rich_details_for_all_six_types_and_enforces_access(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacher = $this->createUserWithRole('معلم', $this->branchA->id);
        $employee = Employee::create(['user_id' => $teacher->id]);
        $student = $this->createActiveStudentInBranch($this->branchB);
        $academicYearB = AcademicYear::where('branch_id', $this->branchB->id)->firstOrFail();

        $req = EmployeeRequest::create([
            'employee_id'    => $employee->id,
            'branch_id'      => $this->branchA->id,
            'type'           => 'loan',
            'status'         => 'pending',
            'details'        => ['amount' => 2500, 'reason' => 'ظرف صحي', 'attachment_path' => 'requests/doc.pdf'],
            'employee_notes' => 'تفاصيل السلفة',
        ]);

        $leave = Leave::create([
            'employee_id'  => $employee->id,
            'start_date'   => now()->toDateString(),
            'end_date'     => now()->addDays(2)->toDateString(),
            'counted_days' => 3,
            'status'       => 'pending',
            'reason'       => 'إجازة عائلية',
        ]);

        $cycle = AppraisalCycle::create([
            'branch_id'  => $this->branchA->id,
            'title'      => 'دورة تفاصيل',
            'type'       => 'annual',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date'   => now()->addMonth()->toDateString(),
            'status'     => 'active',
        ]);
        $template = AppraisalTemplate::create([
            'branch_id' => $this->branchA->id,
            'title'     => 'قالب تفاصيل',
            'is_active' => true,
        ]);
        $appraisal = EmployeeAppraisal::create([
            'employee_id'   => $employee->id,
            'cycle_id'      => $cycle->id,
            'template_id'   => $template->id,
            'status'        => 'pending_hr',
            'self_score'    => 90,
            'manager_score' => 84,
            'strengths'     => 'التزام عالٍ',
        ]);

        $section = Section::create(['branch_id' => $this->branchA->id, 'name' => 'ثانوي']);
        $grade = Grade::create(['branch_id' => $this->branchA->id, 'section_id' => $section->id, 'name' => 'أول ثانوي']);
        $subject = Subject::create(['branch_id' => $this->branchA->id, 'name' => 'فيزياء']);
        $plan = StudyPlan::create([
            'teacher_id'      => $teacher->id,
            'grade_id'        => $grade->id,
            'subject_id'      => $subject->id,
            'title'           => 'خطة الفيزياء',
            'attachment_path' => 'study-plans/plan.pdf',
            'status'          => 'pending',
        ]);

        $repTemplate = ReportTemplate::create([
            'branch_id'   => $this->branchA->id,
            'name'        => 'تقرير شهري',
            'period_type' => 'monthly',
        ]);
        $report = Report::create([
            'branch_id'          => $this->branchA->id,
            'report_template_id' => $repTemplate->id,
            'submitter_id'       => $teacher->id,
            'status'             => 'pending',
            'data'               => ['ملاحظة' => 'تم الإنجاز'],
        ]);

        $enrollmentB = Enrollment::where('student_id', $student->id)->firstOrFail();
        $invoiceB = StudentInvoice::create([
            'branch_id'         => $this->branchB->id,
            'student_id'        => $student->id,
            'enrollment_id'     => $enrollmentB->id,
            'academic_year_id'  => $academicYearB->id,
            'invoice_number'    => 'INV-DET-001',
            'issue_date'        => now()->toDateString(),
            'subtotal'          => 5000,
            'discount_total'    => 0,
            'tax_total'         => 0,
            'net_total'         => 5000,
            'paid_total'        => 1000,
            'remaining_balance' => 4000,
            'status'            => 'partial',
            'created_by'        => $chairman->id,
        ]);
        $discount = StudentDiscount::create([
            'branch_id'         => $this->branchB->id,
            'student_id'        => $student->id,
            'invoice_id'        => $invoiceB->id,
            'title'             => 'خصم تفوق',
            'type'              => 'percentage',
            'value'             => 10,
            'calculated_amount' => 500,
            'reason'            => 'المركز الأول',
            'status'            => StudentDiscount::STATUS_PENDING,
            'requested_by'      => $teacher->id,
        ]);

        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'request', 'itemId' => $req->id]))
            ->assertOk()
            ->assertJsonPath('item_type', 'request')
            ->assertJsonPath('notes', 'تفاصيل السلفة')
            ->assertJsonCount(1, 'attachments');

        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'leave', 'itemId' => $leave->id]))
            ->assertOk()
            ->assertJsonPath('item_type', 'leave')
            ->assertJsonPath('notes', 'إجازة عائلية');

        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'appraisal', 'itemId' => $appraisal->id]))
            ->assertOk()
            ->assertJsonPath('item_type', 'appraisal')
            ->assertJsonPath('sections.narrative.0.value', 'التزام عالٍ');

        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'study_plan', 'itemId' => $plan->id]))
            ->assertOk()
            ->assertJsonPath('item_type', 'study_plan')
            ->assertJsonPath('title', 'خطة الفيزياء');

        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'report', 'itemId' => $report->id]))
            ->assertOk()
            ->assertJsonPath('item_type', 'report')
            ->assertJsonPath('sections.report_fields.0.value', 'تم الإنجاز');

        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'student_discount', 'itemId' => $discount->id]))
            ->assertOk()
            ->assertJsonPath('item_type', 'student_discount')
            ->assertJsonPath('notes', 'المركز الأول');

        // Invalid item type -> 404
        $this->actingAs($chairman)
            ->getJson(route('executive.approvals.details', ['itemType' => 'unknown', 'itemId' => 1]))
            ->assertNotFound();

        // View-only executive role -> 403
        $viewerRole = Role::create([
            'name'           => 'مراقب تفاصيل',
            'is_system_role' => false,
            'access_type'    => 'dashboard',
        ]);
        $viewPerm = Permission::where('name', 'عرض لوحة القيادة التنفيذية')->firstOrFail();
        $viewerRole->permissions()->attach($viewPerm->id);
        $viewer = User::create([
            'branch_id' => $this->branchA->id,
            'role_id'   => $viewerRole->id,
            'name'      => 'مراقب',
            'username'  => 'vw_' . uniqid(),
            'email'     => 'vw_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->actingAs($viewer)
            ->getJson(route('executive.approvals.details', ['itemType' => 'request', 'itemId' => $req->id]))
            ->assertForbidden();
    }

    public function test_approvals_history_tab_filters_by_branch_type_decision_and_date(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $teacherA = $this->createUserWithRole('معلم', $this->branchA->id);
        $empA = Employee::create(['user_id' => $teacherA->id]);
        $teacherB = $this->createUserWithRole('معلم', $this->branchB->id);
        $empB = Employee::create(['user_id' => $teacherB->id]);

        $reqA = EmployeeRequest::create([
            'employee_id'    => $empA->id,
            'branch_id'      => $this->branchA->id,
            'type'           => 'certificate',
            'status'         => 'pending',
            'employee_notes' => 'إفادة راتب',
        ]);
        $leaveB = Leave::create([
            'employee_id' => $empB->id,
            'start_date'  => now()->toDateString(),
            'end_date'    => now()->toDateString(),
            'status'      => 'pending',
            'reason'      => 'إجازة غير مبررة',
        ]);

        $this->actingAs($chairman)->post(route('executive.approvals.decide'), [
            'item_type' => 'request',
            'item_id'   => $reqA->id,
            'decision'  => 'approve',
            'notes'     => 'معتمد للتنفيذ',
        ])->assertRedirect();

        $this->actingAs($chairman)->post(route('executive.approvals.decide'), [
            'item_type' => 'leave',
            'item_id'   => $leaveB->id,
            'decision'  => 'reject',
            'notes'     => 'مرفوض لظروف العمل',
        ])->assertRedirect();

        $today = now()->toDateString();

        // All history
        $this->actingAs($chairman)
            ->get(route('executive.approvals', ['tab' => 'history']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'history')
                ->where('counts.history', 2)
                ->where('paginator.total', 2)
            );

        // Filter by branch + type + decision + date
        $this->actingAs($chairman)
            ->get(route('executive.approvals', [
                'tab'              => 'history',
                'branch_id'        => $this->branchB->id,
                'history_type'     => 'leaves',
                'history_decision' => 'reject',
                'date_from'        => $today,
                'date_to'          => $today,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('paginator.total', 1)
                ->where('paginator.data.0.item_type', 'leave')
                ->where('paginator.data.0.item_id', $leaveB->id)
                ->where('paginator.data.0.decision', 'reject')
            );

        // Date range outside today returns 0
        $this->actingAs($chairman)
            ->get(route('executive.approvals', [
                'tab'       => 'history',
                'date_from' => now()->addDays(5)->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('paginator.total', 0)
            );
    }

    public function test_executive_dashboard_includes_transport_and_clinic_metrics_and_alerts(): void
    {
        ExecutiveCache::forgetDashboard();

        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $studentA = $this->createActiveStudentInBranch($this->branchA);
        $yearA = AcademicYear::where('branch_id', $this->branchA->id)->firstOrFail();
        $enrollmentA = Enrollment::where('student_id', $studentA->id)->firstOrFail();

        $driverUser = $this->createUserWithRole('معلم', $this->branchA->id);
        $driverEmp = Employee::create(['user_id' => $driverUser->id]);

        $vehicle = TransportVehicle::create([
            'branch_id'             => $this->branchA->id,
            'bus_number'            => 'BUS-101',
            'plate_number'          => 'PLT-101',
            'capacity'              => 40,
            'status'                => TransportVehicle::STATUS_ACTIVE,
            'insurance_expiry_date' => now()->subDays(5)->toDateString(),
        ]);

        $driver = TransportStaff::create([
            'branch_id'           => $this->branchA->id,
            'employee_id'         => $driverEmp->id,
            'role_type'           => TransportStaff::ROLE_DRIVER,
            'license_expiry_date' => now()->subDays(2)->toDateString(),
            'is_active'           => true,
        ]);

        $route = TransportRoute::create([
            'branch_id'        => $this->branchA->id,
            'academic_year_id' => $yearA->id,
            'vehicle_id'       => $vehicle->id,
            'driver_id'        => $driver->id,
            'name'             => 'مسار الشمال',
            'route_type'       => 'both',
            'is_active'        => true,
        ]);

        StudentTransportSubscription::create([
            'branch_id'        => $this->branchA->id,
            'academic_year_id' => $yearA->id,
            'student_id'       => $studentA->id,
            'enrollment_id'    => $enrollmentA->id,
            'route_id'         => $route->id,
            'direction'        => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            'status'           => StudentTransportSubscription::STATUS_ACTIVE,
        ]);

        TransportTrip::create([
            'branch_id'        => $this->branchA->id,
            'academic_year_id' => $yearA->id,
            'route_id'         => $route->id,
            'vehicle_id'       => $vehicle->id,
            'driver_id'        => $driver->id,
            'trip_date'        => now()->toDateString(),
            'period'           => TransportTrip::PERIOD_MORNING,
            'status'           => TransportTrip::STATUS_IN_PROGRESS,
        ]);

        ClinicVisit::create([
            'branch_id'    => $this->branchA->id,
            'student_id'   => $studentA->id,
            'user_id'      => $driverUser->id,
            'visited_at'   => now(),
            'symptoms'     => 'ارتفاع حرارة شديد',
            'action_taken' => 'إسعاف وإبلاغ ولي الأمر',
            'status'       => 'emergency',
        ]);

        ClinicVisit::create([
            'branch_id'    => $this->branchA->id,
            'student_id'   => $studentA->id,
            'user_id'      => $driverUser->id,
            'visited_at'   => now(),
            'symptoms'     => 'صداع خفيف',
            'action_taken' => 'راحة وعودة للصف',
            'status'       => 'returned_to_class',
        ]);

        $this->actingAs($chairman)
            ->get(route('executive.dashboard', ['refresh' => 1]))
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $props = $page->toArray()['props'];
                $this->assertSame(1, $props['transport_summary']['active_vehicles']);
                $this->assertSame(40, $props['transport_summary']['total_capacity']);
                $this->assertSame(1, $props['transport_summary']['subscribers']);
                $this->assertEquals(2.5, (float) $props['transport_summary']['occupancy_rate']);
                $this->assertSame(1, $props['transport_summary']['today_trips']);
                $this->assertSame(2, $props['transport_summary']['expired_docs']);

                $this->assertSame(2, $props['clinic_summary']['visits_total']);
                $this->assertSame(1, $props['clinic_summary']['emergencies_total']);
                $this->assertSame(1, $props['kpis']['clinic_emergencies_total']);

                $matrix = collect($props['branchesMatrix'])->keyBy('id');
                $this->assertSame(2, $matrix[$this->branchA->id]['transport_expired_docs']);
                $this->assertSame(1, $matrix[$this->branchA->id]['clinic_emergencies_count']);

                $alerts = collect($props['alerts']);
                $this->assertTrue($alerts->contains(fn ($a) => $a['id'] === "transport-expired-docs-{$this->branchA->id}"));
                $this->assertTrue($alerts->contains(fn ($a) => $a['id'] === "clinic-emergencies-{$this->branchA->id}"));
            });
    }

    public function test_branch_details_includes_finance_transport_clinic_and_paginated_searchable_employees(): void
    {
        $chairman = $this->createUserWithRole('رئيس مجلس الإدارة', null);
        $studentA = $this->createActiveStudentInBranch($this->branchA);
        $yearA = AcademicYear::where('branch_id', $this->branchA->id)->firstOrFail();
        $enrollmentA = Enrollment::where('student_id', $studentA->id)->firstOrFail();

        for ($i = 1; $i <= 22; $i++) {
            $u = $this->createUserWithRole('معلم', $this->branchA->id, ['name' => "موظف رقم {$i}"]);
            Employee::create(['user_id' => $u->id]);
        }
        $specialUser = $this->createUserWithRole('معلم', $this->branchA->id, ['name' => 'موظف مميز للبحث']);
        Employee::create(['user_id' => $specialUser->id]);

        StudentInvoice::create([
            'branch_id'         => $this->branchA->id,
            'student_id'        => $studentA->id,
            'enrollment_id'     => $enrollmentA->id,
            'academic_year_id'  => $yearA->id,
            'invoice_number'    => 'INV-BD-001',
            'issue_date'        => now()->toDateString(),
            'subtotal'          => 2000,
            'discount_total'    => 0,
            'tax_total'         => 0,
            'net_total'         => 2000,
            'paid_total'        => 500,
            'remaining_balance' => 1500,
            'status'            => 'partial',
            'created_by'        => $chairman->id,
        ]);

        $vehicle = TransportVehicle::create([
            'branch_id'    => $this->branchA->id,
            'bus_number'   => 'BUS-BD-1',
            'plate_number' => 'PLT-BD-1',
            'capacity'     => 25,
            'status'       => TransportVehicle::STATUS_ACTIVE,
        ]);
        $route = TransportRoute::create([
            'branch_id'        => $this->branchA->id,
            'academic_year_id' => $yearA->id,
            'vehicle_id'       => $vehicle->id,
            'name'             => 'مسار فرع أ',
            'route_type'       => 'both',
            'is_active'        => true,
        ]);
        StudentTransportSubscription::create([
            'branch_id'        => $this->branchA->id,
            'academic_year_id' => $yearA->id,
            'student_id'       => $studentA->id,
            'enrollment_id'    => $enrollmentA->id,
            'route_id'         => $route->id,
            'direction'        => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            'status'           => StudentTransportSubscription::STATUS_ACTIVE,
        ]);

        ClinicVisit::create([
            'branch_id'    => $this->branchA->id,
            'student_id'   => $studentA->id,
            'user_id'      => $specialUser->id,
            'visited_at'   => now(),
            'symptoms'     => 'حالة طارئة',
            'action_taken' => 'نقل للمستشفى',
            'status'       => 'emergency',
        ]);

        // Page 1 + Finance/Transport/Clinic summaries
        $this->actingAs($chairman)
            ->get(route('executive.branches.show', ['branch' => $this->branchA->id, 'emp_page' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('finance.total_billed', 2000)
                ->where('finance.total_collected', 500)
                ->where('finance.total_remaining', 1500)
                ->where('transport.active_vehicles', 1)
                ->where('transport.subscribers', 1)
                ->where('clinic.month_emergencies', 1)
                ->where('employees.total', 23)
                ->where('employees.last_page', 2)
                ->has('employees.data', 20)
            );

        // Page 2
        $this->actingAs($chairman)
            ->get(route('executive.branches.show', ['branch' => $this->branchA->id, 'emp_page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('employees.current_page', 2)
                ->has('employees.data', 3)
            );

        // Search
        $this->actingAs($chairman)
            ->get(route('executive.branches.show', ['branch' => $this->branchA->id, 'emp_search' => 'مميز']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('employees.total', 1)
                ->where('employees.data.0.name', 'موظف مميز للبحث')
            );
    }

    public function test_executive_cache_auto_invalidates_on_domain_model_changes(): void
    {
        $teacher = $this->createUserWithRole('معلم', $this->branchA->id);
        $employee = Employee::create(['user_id' => $teacher->id]);

        $dashKey = ExecutiveCache::dashboardKey('month');
        Cache::put($dashKey, ['sentinel' => true], 300);
        $this->assertTrue(Cache::has($dashKey));

        EmployeeRequest::create([
            'employee_id'    => $employee->id,
            'branch_id'      => $this->branchA->id,
            'type'           => 'certificate',
            'status'         => 'pending',
            'employee_notes' => 'اختبار إبطال الكاش',
        ]);
        $this->assertFalse(Cache::has($dashKey));

        $acadKeyBefore = ExecutiveCache::academicComparisonKey('active', 'all');
        Cache::put($acadKeyBefore, ['sentinel' => true], 300);
        $this->assertTrue(Cache::has($acadKeyBefore));

        ExecutiveCache::forgetAcademicComparison();
        $acadKeyAfter = ExecutiveCache::academicComparisonKey('active', 'all');
        $this->assertNotSame($acadKeyBefore, $acadKeyAfter);
        $this->assertFalse(Cache::has($acadKeyAfter));
    }
}
