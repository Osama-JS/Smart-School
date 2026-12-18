<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\ClassroomVisit;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\EvaluationCriterion;
use App\Models\Grade;
use App\Models\LessonPreparation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Models\User;
use App\Services\SupervisionScopeService;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WebSupervisionScopingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Semester $semester;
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
            'name'       => 'الخامس الأساسي',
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
            'name'             => 'أ',
        ]);

        $this->arabic = Subject::create(['branch_id' => $this->branch->id, 'name' => 'اللغة العربية']);
        $this->math = Subject::create(['branch_id' => $this->branch->id, 'name' => 'الرياضيات']);
    }

    private function createUserWithRole(string $roleName, string $name = '', array $extraPermissions = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        if (!empty($extraPermissions)) {
            $permIds = collect($extraPermissions)
                ->map(fn ($p) => Permission::firstOrCreate(['name' => $p], ['module' => 'test'])->id)
                ->all();
            $role->permissions()->syncWithoutDetaching($permIds);
        }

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

    private function createStudentInDivision(Division $division, string $name): Student
    {
        $user = $this->createUserWithRole('طالب', $name);
        $student = Student::create(['user_id' => $user->id]);
        Enrollment::create([
            'student_id'       => $student->id,
            'division_id'      => $division->id,
            'academic_year_id' => $this->year->id,
            'status'           => 'active',
        ]);

        return $student;
    }

    public function test_evaluations_support_multi_supervisor_and_hide_filter_for_admin_supervisor(): void
    {
        $adminSupA = $this->createUserWithRole('مشرف إداري', 'المشرف أ', ['تقييم المعلمين', 'استعراض التقييمات']);
        $adminSupB = $this->createUserWithRole('مشرف إداري', 'المشرف ب', ['تقييم المعلمين', 'استعراض التقييمات']);

        $teacherShared = $this->createUserWithRole('معلم', 'معلم مشترك');
        $teacherOther = $this->createUserWithRole('معلم', 'معلم آخر');

        $empShared = Employee::create([
            'user_id'    => $teacherShared->id,
            'manager_id' => $adminSupA->id,
        ]);
        $empShared->managers()->sync([$adminSupA->id, $adminSupB->id]);

        $empOther = Employee::create([
            'user_id'    => $teacherOther->id,
            'manager_id' => $adminSupA->id,
        ]);
        $empOther->managers()->sync([$adminSupA->id]);

        $criterion = EvaluationCriterion::create([
            'branch_id' => $this->branch->id,
            'name'      => 'الالتزام بالحضور',
            'target'    => 'teacher',
            'is_active' => true,
        ]);

        $this->actingAs($adminSupB)
            ->get(route('academic.evaluations.teachers.entry'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hideSupervisorFilter', true)
                ->has('rows', 1)
                ->where('rows.0.teacher_id', $teacherShared->id)
            );

        $this->actingAs($adminSupB)
            ->post(route('academic.evaluations.teachers.store'), [
                'period_key' => date('Y-m'),
                'evaluations' => [
                    [
                        'teacher_id' => $teacherOther->id,
                        'scores'     => [$criterion->id => 4],
                    ],
                ],
            ])
            ->assertStatus(403);
    }

    public function test_mentor_only_sees_assigned_subject_preparations_and_plans_even_for_shared_teacher(): void
    {
        $mathMentor = $this->createUserWithRole('موجه', 'موجه رياضيات', ['استعراض التحضيرات', 'مراجعة التحضيرات', 'عرض الخطط الدراسية', 'اعتماد الخطط الدراسية', 'عرض الزيارات الصفية']);
        $headGuidance = $this->createUserWithRole('رئيس قسم التوجيه', 'رئيس التوجيه', ['استعراض التحضيرات', 'مراجعة التحضيرات', 'عرض الخطط الدراسية', 'عرض الزيارات الصفية']);

        $mathMentor->assignedSubjects()->sync([$this->math->id]);

        $sharedTeacher = $this->createUserWithRole('معلم', 'معلم عربي ورياضيات');
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->math->id,
            'teacher_id'  => $sharedTeacher->id,
        ]);
        DivisionSubjectTeacher::create([
            'division_id' => $this->divisionBasic->id,
            'semester_id' => $this->semester->id,
            'subject_id'  => $this->arabic->id,
            'teacher_id'  => $sharedTeacher->id,
        ]);

        $mathPrep = LessonPreparation::create([
            'teacher_id'       => $sharedTeacher->id,
            'branch_id'        => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'semester_id'      => $this->semester->id,
            'subject_id'       => $this->math->id,
            'grade_id'         => $this->gradeBasic->id,
            'division_id'      => $this->divisionBasic->id,
            'lesson_title'     => 'تحضير رياضيات',
            'preparation_date' => now()->toDateString(),
            'status'           => 'published',
        ]);
        $arabicPrep = LessonPreparation::create([
            'teacher_id'       => $sharedTeacher->id,
            'branch_id'        => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'semester_id'      => $this->semester->id,
            'subject_id'       => $this->arabic->id,
            'grade_id'         => $this->gradeBasic->id,
            'division_id'      => $this->divisionBasic->id,
            'lesson_title'     => 'تحضير عربي',
            'preparation_date' => now()->toDateString(),
            'status'           => 'published',
        ]);

        $mathPlan = StudyPlan::create([
            'teacher_id'   => $sharedTeacher->id,
            'grade_id'     => $this->gradeBasic->id,
            'subject_id'   => $this->math->id,
            'division_ids' => [$this->divisionBasic->id],
            'title'        => 'خطة رياضيات',
            'status'       => 'pending',
        ]);
        $arabicPlan = StudyPlan::create([
            'teacher_id'   => $sharedTeacher->id,
            'grade_id'     => $this->gradeBasic->id,
            'subject_id'   => $this->arabic->id,
            'division_ids' => [$this->divisionBasic->id],
            'title'        => 'خطة عربي',
            'status'       => 'pending',
        ]);

        // Mentor sees only Math prep and cannot review Arabic prep
        $this->actingAs($mathMentor)
            ->get(route('academic.lesson-preparations'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('preparations.data', 1)
                ->where('preparations.data.0.id', $mathPrep->id)
            );

        $this->actingAs($mathMentor)
            ->post(route('academic.lesson-preparations.review', $arabicPrep->id), [
                'status' => 'approved',
            ])
            ->assertStatus(403);

        // Mentor sees only Math study plan and receives 403 on Arabic study plan
        $this->actingAs($mathMentor)
            ->get(route('academic.study-plans.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('studyPlans.data', 1)
                ->where('studyPlans.data.0.id', $mathPlan->id)
            );

        $this->actingAs($mathMentor)
            ->get(route('academic.study-plans.show', $arabicPlan->id))
            ->assertStatus(403);

        // Head of guidance sees both preps branch-wide
        $this->actingAs($headGuidance)
            ->get(route('academic.lesson-preparations'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('preparations.data', 2)
            );
    }

    public function test_vice_principals_are_isolated_across_students_and_edits(): void
    {
        $vpBasic = $this->createUserWithRole('وكيل', 'وكيل الأساسي', ['عرض الطلاب', 'تعديل طالب', 'حذف طالب']);
        $vpBasic->assignedSections()->sync([$this->basicSection->id]);

        $studentBasic = $this->createStudentInDivision($this->divisionBasic, 'طالب أساسي');
        $studentSecondary = $this->createStudentInDivision($this->divisionSecondary, 'طالب ثانوي');

        $this->actingAs($vpBasic)
            ->get(route('academic.students'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('supervisionScope.is_restricted', true)
                ->has('students.data', 1)
                ->where('students.data.0.id', $studentBasic->id)
            );

        $this->actingAs($vpBasic)
            ->get(route('academic.students.edit', $studentSecondary->id))
            ->assertStatus(403);

        $this->actingAs($vpBasic)
            ->delete(route('academic.students.destroy', $studentSecondary->id))
            ->assertStatus(403);
    }
}
