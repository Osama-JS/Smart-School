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
}
