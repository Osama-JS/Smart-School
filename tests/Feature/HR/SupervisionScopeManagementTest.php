<?php

namespace Tests\Feature\HR;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use App\Services\SupervisionScopeService;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupervisionScopeManagementTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Semester $semester;
    private User $branchManager;
    private Section $basicSection;
    private Section $secondarySection;
    private Subject $arabic;
    private Subject $math;

    protected function setUp(): void
    {
        parent::setUp();

        SupervisionScopeService::resetCache();
        $this->seed(MasterPermissionsSeeder::class);

        $this->branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $this->year = AcademicYear::create([
            'branch_id'    => $this->branch->id,
            'name'         => '2026-2027',
            'start_date'   => '2026-09-01',
            'end_date'     => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active'    => true,
        ]);
        $this->semester = Semester::create([
            'academic_year_id' => $this->year->id,
            'name'             => 'الفصل الأول',
            'start_date'       => '2026-09-01',
            'end_date'         => '2027-01-15',
            'is_active'        => true,
        ]);

        $this->basicSection = Section::create(['branch_id' => $this->branch->id, 'name' => 'القسم الأساسي']);
        $this->secondarySection = Section::create(['branch_id' => $this->branch->id, 'name' => 'القسم الثانوي']);
        $this->arabic = Subject::create(['branch_id' => $this->branch->id, 'name' => 'اللغة العربية']);
        $this->math = Subject::create(['branch_id' => $this->branch->id, 'name' => 'الرياضيات']);

        $this->branchManager = $this->createUser('مدير الفرع', 'مدير الفرع');
    }

    private function createUser(string $roleName, string $name = '', ?int $branchId = null): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $branchId ?? $this->branch->id,
            'role_id'   => $role->id,
            'name'      => $name !== '' ? $name : $roleName . ' ' . uniqid(),
            'username'  => 'u_' . uniqid(),
            'email'     => 'u_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_supervision_scope_center_assigns_vp_sections_mentor_subjects_and_admin_supervisor_teachers_without_erasing_mentors(): void
    {
        $vp = $this->createUser('وكيل', 'وكيل الأساسي');
        $mentor = $this->createUser('موجه', 'موجه الرياضيات');
        $mentorEmp = Employee::create(['user_id' => $mentor->id]);

        $adminSup = $this->createUser('مشرف إداري', 'مشرف الدور الأول');
        $adminSupEmp = Employee::create(['user_id' => $adminSup->id]);

        $teacher = $this->createUser('معلم', 'معلم رياضيات');
        $teacherEmp = Employee::create(['user_id' => $teacher->id]);
        // Pre-existing academic mentor as manager
        $teacherEmp->syncManagers([$mentorEmp->id], $mentorEmp->id);

        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $this->basicSection->id, 'name' => 'الخامس']);
        $div = Division::create(['branch_id' => $this->branch->id, 'grade_id' => $grade->id, 'academic_year_id' => $this->year->id, 'name' => 'أ']);
        DivisionSubjectTeacher::create([
            'division_id' => $div->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $teacher->id,
        ]);

        $this->actingAs($this->branchManager)
            ->get(route('hr.supervision-scopes'))
            ->assertStatus(200);

        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.sections', $vp->id), [
                'section_ids' => [$this->basicSection->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_sections', [
            'user_id'    => $vp->id,
            'section_id' => $this->basicSection->id,
        ]);

        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.subjects', $mentor->id), [
                'subject_ids' => [$this->math->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_subjects', [
            'user_id'    => $mentor->id,
            'subject_id' => $this->math->id,
        ]);

        // Assign teacher to admin supervisor in append mode — must preserve mentorEmp!
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.admin-supervisor.teachers', $adminSup->id), [
                'teacher_user_ids' => [$teacher->id],
                'mode'             => 'append',
            ])
            ->assertRedirect();

        $teacherEmp->refresh();
        $this->assertEqualsCanonicalizing(
            [$mentorEmp->id, $adminSupEmp->id],
            $teacherEmp->getAllManagerEmployeeIds()
        );

        // Detach only admin supervisor — must keep mentorEmp!
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.admin-supervisor.teachers', $adminSup->id), [
                'teacher_user_ids' => [$teacher->id],
                'mode'             => 'detach',
            ])
            ->assertRedirect();

        $teacherEmp->refresh();
        $this->assertSame([$mentorEmp->id], $teacherEmp->getAllManagerEmployeeIds());
    }

    public function test_bulk_assign_managers_supports_append_and_replace_modes_via_employee_controller(): void
    {
        $supA = $this->createUser('مشرف إداري', 'مشرف أ');
        $supAEmp = Employee::create(['user_id' => $supA->id]);

        $supB = $this->createUser('موجه', 'موجه ب');
        $supBEmp = Employee::create(['user_id' => $supB->id]);

        $t1 = $this->createUser('معلم', 'معلم 1');
        $t1Emp = Employee::create(['user_id' => $t1->id]);
        $t1Emp->syncManagers([$supBEmp->id], $supBEmp->id);

        // Bulk append supAEmp
        $this->actingAs($this->branchManager)
            ->post(route('hr.employees.bulk-assign'), [
                'employee_ids'        => [$t1Emp->id],
                'manager_ids'         => [$supAEmp->id],
                'manager_assign_mode' => 'append',
            ])
            ->assertRedirect();

        $t1Emp->refresh();
        $this->assertEqualsCanonicalizing([$supBEmp->id, $supAEmp->id], $t1Emp->getAllManagerEmployeeIds());

        // Bulk replace with only supAEmp
        $this->actingAs($this->branchManager)
            ->post(route('hr.employees.bulk-assign'), [
                'employee_ids'        => [$t1Emp->id],
                'manager_ids'         => [$supAEmp->id],
                'manager_assign_mode' => 'replace',
                'primary_manager_id'  => $supAEmp->id,
            ])
            ->assertRedirect();

        $t1Emp->refresh();
        $this->assertSame([$supAEmp->id], $t1Emp->getAllManagerEmployeeIds());
        $this->assertSame($supAEmp->id, (int) $t1Emp->manager_id);
    }

    public function test_branch_manager_cannot_modify_other_branch_user_scope(): void
    {
        $otherBranch = Branch::create(['name' => 'فرع جدة', 'is_active' => true]);
        $otherVp = $this->createUser('وكيل', 'وكيل جدة', $otherBranch->id);
        $otherSec = Section::create(['branch_id' => $otherBranch->id, 'name' => 'قسم جدة']);

        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.sections', $otherVp->id), [
                'section_ids' => [$otherSec->id],
            ])
            ->assertStatus(403);
    }

    public function test_inspect_user_unified_scope_and_auto_assign_wizard_work_end_to_end(): void
    {
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $this->basicSection->id, 'name' => 'الرابع']);
        $div = Division::create(['branch_id' => $this->branch->id, 'grade_id' => $grade->id, 'academic_year_id' => $this->year->id, 'name' => 'أ']);

        $adminSup = $this->createUser('مشرف إداري', 'مشرف الأساسي');
        $adminSup->assignedSections()->sync([$this->basicSection->id]);
        Employee::create(['user_id' => $adminSup->id]);

        // Teacher WITHOUT an Employee record yet
        $teacher = $this->createUser('معلم', 'معلم بلا ملف موظف');
        DivisionSubjectTeacher::create([
            'division_id' => $div->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $teacher->id,
        ]);

        // Preview auto-assign
        $preview = $this->actingAs($this->branchManager)
            ->postJson(route('hr.supervision-scopes.auto-assign.preview'), [
                'semester_id' => $this->semester->id,
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $preview['assignments']);
        $this->assertSame($teacher->id, $preview['assignments'][0]['teacher_user_id']);
        $this->assertSame($adminSup->id, $preview['assignments'][0]['supervisor_user_id']);

        // Apply auto-assign (should auto-create Employee record for teacher!)
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.auto-assign.apply'), [
                'semester_id'  => $this->semester->id,
                'make_primary' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('employees', ['user_id' => $teacher->id]);

        // Unified scope update on custom scoped role + inspect endpoint
        $customRole = Role::create([
            'name'               => 'منسق مرحلة',
            'supervision_mode'   => 'scoped',
            'scope_category'     => 'custom',
            'scope_dimensions'   => ['grades', 'subjects'],
            'empty_scope_policy' => 'strict_empty',
        ]);
        $coord = $this->createUser($customRole->name, 'منسق الرابع');

        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.scope', $coord->id), [
                'grade_ids'   => [$grade->id],
                'subject_ids' => [$this->arabic->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_grades', ['user_id' => $coord->id, 'grade_id' => $grade->id]);
        $this->assertDatabaseHas('user_subjects', ['user_id' => $coord->id, 'subject_id' => $this->arabic->id]);

        $inspect = $this->actingAs($this->branchManager)
            ->getJson(route('hr.supervision-scopes.user.inspect', $coord->id))
            ->assertStatus(200)
            ->json('data');

        $this->assertSame($coord->id, $inspect['user']['id']);
        $this->assertCount(1, $inspect['teachers']);
        $this->assertSame($teacher->id, $inspect['teachers'][0]['id']);
    }

    public function test_head_of_guidance_can_have_direct_subjects_while_keeping_branch_wide_oversight(): void
    {
        $gradeBasic = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $this->basicSection->id, 'name' => 'السادس الأساسي']);
        $gradeSecondary = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $this->secondarySection->id, 'name' => 'الأول الثانوي']);
        $divBasic = Division::create(['branch_id' => $this->branch->id, 'grade_id' => $gradeBasic->id, 'academic_year_id' => $this->year->id, 'name' => 'أ']);
        $divSecondary = Division::create(['branch_id' => $this->branch->id, 'grade_id' => $gradeSecondary->id, 'academic_year_id' => $this->year->id, 'name' => 'أ']);

        $basicArabicTeacher = $this->createUser('معلم', 'معلم عربي أساسي');
        $secondaryArabicTeacher = $this->createUser('معلم', 'معلم عربي ثانوي');

        DivisionSubjectTeacher::create([
            'division_id' => $divBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $basicArabicTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $divSecondary->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $secondaryArabicTeacher->id,
        ]);

        $head = $this->createUser('رئيس قسم التوجيه', 'رئيس قسم التوجيه');

        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.scope', $head->id), [
                'subject_ids' => [$this->arabic->id],
                'grade_ids'   => [$gradeBasic->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_subjects', [
            'user_id'    => $head->id,
            'subject_id' => $this->arabic->id,
        ]);
        $this->assertDatabaseHas('user_grades', [
            'user_id'  => $head->id,
            'grade_id' => $gradeBasic->id,
        ]);

        $scopeService = app(SupervisionScopeService::class);
        $scopeService->flushUserMemo($head->id);

        // Full branch-wide oversight remains unrestricted
        $this->assertNull($scopeService->getAllowedSubjectIds($head));
        $this->assertNull($scopeService->getAllowedTeacherUserIds($head));

        // Direct guidance teachers intersect subject × assigned grade
        $this->assertSame([$basicArabicTeacher->id], $scopeService->getDirectGuidanceTeacherUserIds($head));

        $summary = $scopeService->describeScopeSummary($head);
        $this->assertSame('branch_wide', $summary['mode']);
        $this->assertSame(1, $summary['direct_subjects_count']);
        $this->assertSame(1, $summary['direct_teachers_count']);

        $inspect = $this->actingAs($this->branchManager)
            ->getJson(route('hr.supervision-scopes.user.inspect', $head->id))
            ->assertStatus(200)
            ->json('data');

        $this->assertTrue($inspect['is_unrestricted_all']);
        $this->assertCount(1, $inspect['direct_subjects']);
        $this->assertSame($this->arabic->id, $inspect['direct_subjects'][0]['id']);
        $this->assertCount(1, $inspect['direct_grades']);
        $this->assertSame($gradeBasic->id, $inspect['direct_grades'][0]['id']);
        $this->assertSame([$basicArabicTeacher->id], $inspect['direct_teacher_ids']);
    }

    public function test_general_supervisor_supports_both_branch_wide_and_multi_supervisor_hierarchical_isolation(): void
    {
        $scopeService = app(SupervisionScopeService::class);

        $vp = $this->createUser('وكيل', 'وكيل الأساسي');
        $vpEmp = Employee::create(['user_id' => $vp->id]);

        $adminSup1 = $this->createUser('مشرف إداري', 'مشرف إداري 1');
        $adminSup1Emp = Employee::create(['user_id' => $adminSup1->id]);
        // VP is already the primary manager of Admin Supervisor 1 for HR leave requests
        $adminSup1Emp->syncManagers([$vpEmp->id], $vpEmp->id);

        $adminSup2 = $this->createUser('مشرف إداري', 'مشرف إداري 2');
        $adminSup2Emp = Employee::create(['user_id' => $adminSup2->id]);

        $t1 = $this->createUser('معلم', 'معلم 1');
        $t1Emp = Employee::create(['user_id' => $t1->id]);
        $t1Emp->syncManagers([$adminSup1Emp->id], $adminSup1Emp->id);

        $t2 = $this->createUser('معلم', 'معلم 2');
        $t2Emp = Employee::create(['user_id' => $t2->id]);
        $t2Emp->syncManagers([$adminSup2Emp->id], $adminSup2Emp->id);

        // Case A: Single General Supervisor branch (no team, default branch_fallback) -> unrestricted
        $gsA = $this->createUser('مشرف عام', 'مشرف عام شامل');
        $this->assertNull($scopeService->getAllowedTeacherUserIds($gsA));
        $this->assertTrue($scopeService->isBranchWideSupervisor($gsA));

        // Case B: Multi General Supervisor branch (assigned VP as direct manager + AdminSup1 only)
        $gsB = $this->createUser('مشرف عام', 'مشرف عام الأساسي');
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.general-supervisor.team', $gsB->id), [
                'direct_manager_user_id'    => $vp->id,
                'admin_supervisor_user_ids' => [$adminSup1->id],
                'empty_scope_policy'        => 'strict_empty',
            ])
            ->assertRedirect();

        $gsB->refresh();
        $adminSup1Emp->refresh();
        $scopeService->flushUserMemo($gsB->id);

        $this->assertSame($vpEmp->id, (int) $gsB->employee->manager_id);
        // VP MUST remain primary manager of Admin Supervisor 1 for HR leave requests!
        $this->assertSame($vpEmp->id, (int) $adminSup1Emp->manager_id);
        $this->assertContains($gsB->employee->id, $adminSup1Emp->getAllManagerEmployeeIds());
        $this->assertSame([$t1->id], $scopeService->getAllowedTeacherUserIds($gsB));
        $this->assertFalse($scopeService->canAccessTeacher($gsB, $t2->id));

        $inspect = $this->actingAs($this->branchManager)
            ->getJson(route('hr.supervision-scopes.user.inspect', $gsB->id))
            ->assertStatus(200)
            ->json('data');

        $this->assertSame($vp->id, $inspect['direct_manager']['id']);
        $this->assertCount(1, $inspect['managed_admin_supervisors']);
        $this->assertSame($adminSup1->id, $inspect['managed_admin_supervisors'][0]['id']);
        $this->assertCount(1, $inspect['teachers']);
        $this->assertSame($t1->id, $inspect['teachers'][0]['id']);

        // Case C: strict_empty override with no assigned admin supervisors -> sees 0 teachers
        $gsC = $this->createUser('مشرف عام', 'مشرف عام جديد مقيد');
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.general-supervisor.team', $gsC->id), [
                'admin_supervisor_user_ids' => [],
                'empty_scope_policy'        => 'strict_empty',
            ])
            ->assertRedirect();

        $scopeService->flushUserMemo($gsC->id);
        $this->assertSame([], $scopeService->getAllowedTeacherUserIds($gsC));
    }

    public function test_primary_manager_can_be_set_via_user_scope_and_bulk_for_teachers_without_erasing_supervisors(): void
    {
        $vp = $this->createUser('وكيل', 'وكيل الأساسي');
        $vpEmp = Employee::create(['user_id' => $vp->id]);

        $mentor = $this->createUser('موجه', 'موجه اللغة العربية');
        $adminSup = $this->createUser('مشرف إداري', 'مشرف الدور الأول');
        $adminSupEmp = Employee::create(['user_id' => $adminSup->id]);

        $teacher = $this->createUser('معلم', 'معلم عربي');
        $teacherEmp = Employee::create(['user_id' => $teacher->id]);
        $teacherEmp->syncManagers([$adminSupEmp->id], $adminSupEmp->id);

        // Set VP as primary manager on Mentor via user.scope
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.scope', $mentor->id), [
                'primary_manager_user_id' => $vp->id,
            ])
            ->assertRedirect();

        $mentor->refresh();
        $this->assertSame($vpEmp->id, (int) $mentor->employee->manager_id);

        // Bulk set VP as primary manager on Teacher -> must preserve Admin Supervisor link!
        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.bulk-primary-manager'), [
                'user_ids'                => [$teacher->id],
                'primary_manager_user_id' => $vp->id,
            ])
            ->assertRedirect();

        $teacherEmp->refresh();
        $this->assertSame($vpEmp->id, (int) $teacherEmp->manager_id);
        $this->assertEqualsCanonicalizing(
            [$adminSupEmp->id, $vpEmp->id],
            $teacherEmp->getAllManagerEmployeeIds()
        );
    }

    public function test_admin_supervisor_can_be_scoped_by_grade_and_division_via_user_scope(): void
    {
        $gradeBasic = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $this->basicSection->id, 'name' => 'الرابع الأساسي']);
        $gradeSecondary = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $this->secondarySection->id, 'name' => 'الأول الثانوي']);
        $divBasic = Division::create(['branch_id' => $this->branch->id, 'grade_id' => $gradeBasic->id, 'academic_year_id' => $this->year->id, 'name' => 'أ']);
        $divSecondary = Division::create(['branch_id' => $this->branch->id, 'grade_id' => $gradeSecondary->id, 'academic_year_id' => $this->year->id, 'name' => 'ب']);

        $basicTeacher = $this->createUser('معلم', 'معلم الرابع');
        $secondaryTeacher = $this->createUser('معلم', 'معلم الثانوي');

        DivisionSubjectTeacher::create([
            'division_id' => $divBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $basicTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $divSecondary->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $secondaryTeacher->id,
        ]);

        $vp = $this->createUser('وكيل', 'وكيل الأساسي');
        $vpEmp = Employee::create(['user_id' => $vp->id]);

        $adminSup = $this->createUser('مشرف إداري', 'مشرف الصف الرابع');

        $this->actingAs($this->branchManager)
            ->post(route('hr.supervision-scopes.user.scope', $adminSup->id), [
                'grade_ids'               => [$gradeBasic->id],
                'primary_manager_user_id' => $vp->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_grades', [
            'user_id'  => $adminSup->id,
            'grade_id' => $gradeBasic->id,
        ]);

        $adminSup->refresh();
        $this->assertSame($vpEmp->id, (int) $adminSup->employee->manager_id);

        $scopeService = app(SupervisionScopeService::class);
        $scopeService->flushUserMemo($adminSup->id);

        $this->assertSame([$gradeBasic->id], $scopeService->getAllowedGradeIds($adminSup));
        $this->assertSame([$divBasic->id], $scopeService->getAllowedDivisionIds($adminSup));
        $this->assertSame([$basicTeacher->id], $scopeService->getAllowedTeacherUserIds($adminSup));
        $this->assertFalse($scopeService->canAccessTeacher($adminSup, $secondaryTeacher->id));
    }
}
