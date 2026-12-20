<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\DailyPeriod;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\MasterTimetable;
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

class SupervisionScopeServiceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Semester $semester;
    private SupervisionScopeService $scopeService;

    private Section $basicSection;
    private Section $secondarySection;
    private Grade $gradeBasic;
    private Grade $gradeSecondary;
    private Division $divisionBasic;
    private Division $divisionSecondary;
    private Subject $arabic;
    private Subject $math;

    protected function setUp(): void
    {
        parent::setUp();

        SupervisionScopeService::resetCache();
        $this->seed(MasterPermissionsSeeder::class);
        $this->scopeService = app(SupervisionScopeService::class);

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

        $this->gradeBasic = Grade::create([
            'branch_id'  => $this->branch->id,
            'section_id' => $this->basicSection->id,
            'name'       => 'السادس الأساسي',
        ]);
        $this->gradeSecondary = Grade::create([
            'branch_id'  => $this->branch->id,
            'section_id' => $this->secondarySection->id,
            'name'       => 'الأول الثانوي',
        ]);

        $this->divisionBasic = Division::create([
            'branch_id'        => $this->branch->id,
            'grade_id'         => $this->gradeBasic->id,
            'academic_year_id' => $this->year->id,
            'name'             => 'أ',
        ]);
        $this->divisionSecondary = Division::create([
            'branch_id'        => $this->branch->id,
            'grade_id'         => $this->gradeSecondary->id,
            'academic_year_id' => $this->year->id,
            'name'             => 'ب',
        ]);

        $this->arabic = Subject::create(['branch_id' => $this->branch->id, 'name' => 'اللغة العربية']);
        $this->math = Subject::create(['branch_id' => $this->branch->id, 'name' => 'الرياضيات']);
    }

    private function createUserWithRole(string $roleName, string $name = ''): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id'   => $role->id,
            'name'      => $name !== '' ? $name : $roleName . ' ' . uniqid(),
            'username'  => 'u_' . uniqid(),
            'email'     => 'u_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_vice_principals_are_isolated_by_section_including_shared_teacher(): void
    {
        $vpBasic = $this->createUserWithRole('وكيل', 'وكيل الأساسي');
        $vpSecondary = $this->createUserWithRole('وكيل', 'وكيل الثانوية');
        $vpGeneral = $this->createUserWithRole('وكيل', 'وكيل عام');

        $vpBasic->assignedSections()->sync([$this->basicSection->id]);
        $vpSecondary->assignedSections()->sync([$this->secondarySection->id]);

        $teacherBasic = $this->createUserWithRole('معلم', 'معلم أساسي');
        $teacherSecondary = $this->createUserWithRole('معلم', 'معلم ثانوي');
        $teacherShared = $this->createUserWithRole('معلم', 'معلم مشترك');

        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $teacherBasic->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionSecondary->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $teacherSecondary->id,
        ]);

        $period = DailyPeriod::create([
            'period_name' => 'الحصة الأولى',
            'start_time'  => '08:00:00',
            'end_time'    => '08:45:00',
        ]);
        MasterTimetable::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'period_id'   => $period->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $teacherShared->id,
            'day_of_week' => 'Sunday',
        ]);
        MasterTimetable::create([
            'division_id' => $this->divisionSecondary->id,
            'semester_id' => $this->semester->id,
            'period_id'   => $period->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $teacherShared->id,
            'day_of_week' => 'Monday',
        ]);

        $this->assertSame([$this->gradeBasic->id], $this->scopeService->getAllowedGradeIds($vpBasic));
        $this->assertSame([$this->divisionBasic->id], $this->scopeService->getAllowedDivisionIds($vpBasic));
        $this->assertEqualsCanonicalizing(
            [$teacherBasic->id, $teacherShared->id],
            $this->scopeService->getAllowedTeacherUserIds($vpBasic)
        );
        $this->assertFalse($this->scopeService->canAccessTeacher($vpBasic, $teacherSecondary->id));
        $this->assertTrue($this->scopeService->canAccessDivision($vpBasic, $this->divisionBasic->id));
        $this->assertFalse($this->scopeService->canAccessDivision($vpBasic, $this->divisionSecondary->id));

        $this->assertSame([$this->gradeSecondary->id], $this->scopeService->getAllowedGradeIds($vpSecondary));
        $this->assertSame([$this->divisionSecondary->id], $this->scopeService->getAllowedDivisionIds($vpSecondary));
        $this->assertEqualsCanonicalizing(
            [$teacherSecondary->id, $teacherShared->id],
            $this->scopeService->getAllowedTeacherUserIds($vpSecondary)
        );
        $this->assertFalse($this->scopeService->canAccessTeacher($vpSecondary, $teacherBasic->id));

        $this->assertNull($this->scopeService->getAllowedSectionIds($vpGeneral));
        $this->assertNull($this->scopeService->getAllowedTeacherUserIds($vpGeneral));
    }

    public function test_admin_supervisors_are_isolated_while_general_supervisor_is_unrestricted(): void
    {
        $sup1User = $this->createUserWithRole('مشرف إداري', 'مشرف إداري 1');
        $sup1Emp = Employee::create(['user_id' => $sup1User->id]);

        $sup2User = $this->createUserWithRole('مشرف إداري', 'مشرف إداري 2');
        $sup2Emp = Employee::create(['user_id' => $sup2User->id]);

        $supUnassigned = $this->createUserWithRole('مشرف إداري', 'مشرف بلا إسناد');
        Employee::create(['user_id' => $supUnassigned->id]);

        $supBySection = $this->createUserWithRole('مشرف إداري', 'مشرف بمرحلة');
        Employee::create(['user_id' => $supBySection->id]);
        $supBySection->assignedSections()->sync([$this->secondarySection->id]);

        $generalSup = $this->createUserWithRole('مشرف عام', 'المشرف العام');

        $t1 = $this->createUserWithRole('معلم', 'معلم 1');
        $t1Emp = Employee::create(['user_id' => $t1->id]);
        $t1Emp->syncManagers([$sup1Emp->id], $sup1Emp->id);

        $t2 = $this->createUserWithRole('معلم', 'معلم 2');
        $t2Emp = Employee::create(['user_id' => $t2->id]);
        $t2Emp->syncManagers([$sup2Emp->id], $sup2Emp->id);

        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionSecondary->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $t2->id,
        ]);

        $this->assertSame([$t1->id], $this->scopeService->getAllowedTeacherUserIds($sup1User));
        $this->assertFalse($this->scopeService->canAccessTeacher($sup1User, $t2->id));

        $this->assertSame([$t2->id], $this->scopeService->getAllowedTeacherUserIds($sup2User));
        $this->assertFalse($this->scopeService->canAccessTeacher($sup2User, $t1->id));

        $this->assertSame([], $this->scopeService->getAllowedTeacherUserIds($supUnassigned));
        $this->assertTrue($this->scopeService->describeScopeSummary($supUnassigned)['is_unassigned']);

        $this->assertSame([$t2->id], $this->scopeService->getAllowedTeacherUserIds($supBySection));

        $this->assertNull($this->scopeService->getAllowedTeacherUserIds($generalSup));
        $this->assertTrue($this->scopeService->canAccessTeacher($generalSup, $t1->id));
        $this->assertTrue($this->scopeService->canAccessTeacher($generalSup, $t2->id));
    }

    public function test_academic_mentors_are_isolated_by_subjects_while_head_of_guidance_sees_all(): void
    {
        $arabicMentor = $this->createUserWithRole('موجه', 'موجه عربي');
        $mathMentor = $this->createUserWithRole('موجه', 'موجه رياضيات');
        $headOfGuidance = $this->createUserWithRole('رئيس قسم التوجيه', 'رئيس التوجيه');

        $arabicMentor->assignedSubjects()->sync([$this->arabic->id]);
        $mathMentor->assignedSubjects()->sync([$this->math->id]);

        $arabicOnlyTeacher = $this->createUserWithRole('معلم', 'معلم عربي');
        $mathOnlyTeacher = $this->createUserWithRole('معلم', 'معلم رياضيات');
        $multiSubjectTeacher = $this->createUserWithRole('معلم', 'معلم متعدد المواد');

        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $arabicOnlyTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionSecondary->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $mathOnlyTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $multiSubjectTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $multiSubjectTeacher->id,
        ]);

        $this->assertSame([$this->arabic->id], $this->scopeService->getAllowedSubjectIds($arabicMentor));
        $this->assertEqualsCanonicalizing(
            [$arabicOnlyTeacher->id, $multiSubjectTeacher->id],
            $this->scopeService->getAllowedTeacherUserIds($arabicMentor)
        );
        $this->assertFalse($this->scopeService->canAccessTeacher($arabicMentor, $mathOnlyTeacher->id));
        $this->assertTrue($this->scopeService->canAccessSubject($arabicMentor, $this->arabic->id));
        $this->assertFalse($this->scopeService->canAccessSubject($arabicMentor, $this->math->id));

        $this->assertSame([$this->math->id], $this->scopeService->getAllowedSubjectIds($mathMentor));
        $this->assertEqualsCanonicalizing(
            [$mathOnlyTeacher->id, $multiSubjectTeacher->id],
            $this->scopeService->getAllowedTeacherUserIds($mathMentor)
        );
        $this->assertFalse($this->scopeService->canAccessTeacher($mathMentor, $arabicOnlyTeacher->id));

        $this->assertNull($this->scopeService->getAllowedSubjectIds($headOfGuidance));
        $this->assertNull($this->scopeService->getAllowedTeacherUserIds($headOfGuidance));
    }

    public function test_custom_dynamic_role_and_subject_section_intersection_and_grade_scoping(): void
    {
        // Custom role with grades + subjects intersection
        $customRole = Role::create([
            'name'               => 'منسق صفوف عليا ومواد علمية',
            'supervision_mode'   => 'scoped',
            'scope_category'     => 'custom',
            'scope_dimensions'   => ['sections', 'grades', 'subjects'],
            'empty_scope_policy' => 'strict_empty',
        ]);

        $coordinator = User::create([
            'branch_id' => $this->branch->id,
            'role_id'   => $customRole->id,
            'name'      => 'منسق الرياضيات الأساسي',
            'username'  => 'coord_' . uniqid(),
            'email'     => 'coord_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);

        // Strict empty before assigning anything
        $this->assertSame([], $this->scopeService->getAllowedTeacherUserIds($coordinator));
        $this->assertSame([], $this->scopeService->getAllowedDivisionIds($coordinator));
        $this->assertSame([], $this->scopeService->getAllowedGradeIds($coordinator));

        $mathBasicTeacher = $this->createUserWithRole('معلم', 'معلم رياضيات أساسي');
        $mathSecondaryTeacher = $this->createUserWithRole('معلم', 'معلم رياضيات ثانوي');
        $arabicBasicTeacher = $this->createUserWithRole('معلم', 'معلم عربي أساسي');

        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $mathBasicTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionSecondary->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $mathSecondaryTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $arabicBasicTeacher->id,
        ]);

        // Assign math + basic grade ONLY -> must intersect!
        $coordinator->assignedSubjects()->sync([$this->math->id]);
        $coordinator->assignedGrades()->sync([$this->gradeBasic->id]);
        $this->scopeService->flushUserMemo($coordinator->id);

        $this->assertSame([$this->math->id], $this->scopeService->getAllowedSubjectIds($coordinator));
        $this->assertSame([$this->gradeBasic->id], $this->scopeService->getAllowedGradeIds($coordinator));
        $this->assertSame([$this->divisionBasic->id], $this->scopeService->getAllowedDivisionIds($coordinator));
        $this->assertSame([$mathBasicTeacher->id], $this->scopeService->getAllowedTeacherUserIds($coordinator));
        $this->assertFalse($this->scopeService->canAccessTeacher($coordinator, $mathSecondaryTeacher->id));
        $this->assertFalse($this->scopeService->canAccessTeacher($coordinator, $arabicBasicTeacher->id));

        // Unassigned mentor must NOT see all branch divisions!
        $emptyMentor = $this->createUserWithRole('موجه', 'موجه بلا إسناد');
        $this->assertSame([], $this->scopeService->getAllowedDivisionIds($emptyMentor));
    }
}
