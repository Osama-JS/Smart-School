<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\ResultPeriod;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\SemesterResult;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GradesAndResultsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(Branch $branch, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name' => 'مدير النظام'], ['is_system_role' => true, 'access_type' => 'both']);
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'academic']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => 'Academic Admin',
            'username' => 'aca_' . uniqid(),
            'email' => 'aca_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function makeBasicStructure(Branch $branch): array
    {
        $year = AcademicYear::create([
            'branch_id' => $branch->id,
            'name' => '2026-2027',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(),
            'is_active' => true,
        ]);
        $semester = Semester::create([
            'academic_year_id' => $year->id,
            'name' => 'الفصل الأول',
            'term_number' => 1,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->toDateString(),
            'is_active' => true,
        ]);
        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create(['grade_id' => $grade->id, 'name' => 'أ']);
        $subject = Subject::create(['branch_id' => $branch->id, 'name' => 'رياضيات']);

        $studentRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $stuUser = User::create([
            'branch_id' => $branch->id,
            'role_id' => $studentRole->id,
            'name' => 'طالب اختبار',
            'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $student = Student::create(['user_id' => $stuUser->id]);
        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $year->id,
            'is_active' => true,
        ]);

        return compact('year', 'semester', 'section', 'grade', 'division', 'subject', 'student', 'enrollment');
    }

    public function test_result_period_and_monthly_grades_submission(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeAdmin($branch, ['إدارة الدرجات', 'إدخال الدرجات', 'عرض درجات الطلاب']);
        $s = $this->makeBasicStructure($branch);

        // Unauthorized role blocked
        $studentRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $stuUser = User::create([
            'branch_id' => $branch->id, 'role_id' => $studentRole->id,
            'name' => 'Unauthorized', 'username' => 'unauth_' . uniqid(),
            'email' => 'unauth_' . uniqid() . '@example.com', 'password' => Hash::make('password'), 'is_active' => true,
        ]);
        $this->actingAs($stuUser)->get(route('academic.result-periods.index'))->assertForbidden();

        // Create result period
        $this->actingAs($admin)
            ->post(route('academic.result-periods.store'), [
                'semester_id' => $s['semester']->id,
                'month_name' => 'محرم',
                'period_type' => 'monthly',
                'fill_start_date' => now()->subDays(5)->toDateString(),
                'fill_end_date' => now()->addDays(15)->toDateString(),
            ])
            ->assertRedirect();

        $period = ResultPeriod::where('month_name', 'محرم')->firstOrFail();

        $this->actingAs($admin)->get(route('academic.monthly-grades.index'))->assertOk();

        // Submit monthly grades
        $this->actingAs($admin)
            ->post(route('academic.monthly-grades.submit-month', [
                'division' => $s['division']->id,
                'subject_id' => $s['subject']->id,
                'period' => $period->id,
            ]), [
                'grades' => [
                    [
                        'enrollment_id' => $s['enrollment']->id,
                        'behavior' => 10,
                        'monthly_exam' => 18,
                        'note' => 'أداء ممتاز',
                    ],
                ],
            ])
            ->assertRedirect();
    }

    public function test_semester_results_store_and_lock(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeAdmin($branch, ['إدارة الدرجات', 'إدخال الدرجات', 'عرض نتائج الطلاب']);
        $s = $this->makeBasicStructure($branch);

        $this->actingAs($admin)->get(route('academic.semester-results.index'))->assertOk();

        $this->actingAs($admin)
            ->post(route('academic.semester-results.store'), [
                'semester_id' => $s['semester']->id,
                'subject_id' => $s['subject']->id,
                'grades' => [
                    [
                        'enrollment_id' => $s['enrollment']->id,
                        'monthly_aggregate' => 45,
                        'final_exam_score' => 48,
                        'notes' => 'متميز',
                    ],
                ],
            ])
            ->assertRedirect();

        $result = SemesterResult::where('semester_id', $s['semester']->id)
            ->where('subject_id', $s['subject']->id)
            ->where('enrollment_id', $s['enrollment']->id)
            ->firstOrFail();

        $this->actingAs($admin)
            ->post(route('academic.semester-results.lock'), [
                'semester_id' => $s['semester']->id,
                'subject_id' => $s['subject']->id,
            ])
            ->assertRedirect();

        $this->assertEquals('locked', $result->fresh()->status);
        $this->assertEquals($admin->id, $result->fresh()->finalized_by);
        $this->assertNotNull($result->fresh()->finalized_at);
    }
}
