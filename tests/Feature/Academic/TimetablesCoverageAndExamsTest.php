<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\ClassCoverage;
use App\Models\DailyPeriod;
use App\Models\Division;
use App\Models\ExamSchedule;
use App\Models\Grade;
use App\Models\MasterTimetable;
use App\Models\Permission;
use App\Models\ResultPeriod;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TimetablesCoverageAndExamsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => $roleName === 'مدير النظام', 'access_type' => 'both']
        );
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'academic']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'tce_' . uniqid(),
            'email' => 'tce_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_timetable_assign_and_unassign_period(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeUser($branch, 'مدير النظام', ['إدارة الجداول الدراسية']);
        $teacher = $this->makeUser($branch, 'معلم');

        $year = AcademicYear::create([
            'branch_id' => $branch->id, 'name' => '2026-2027',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(), 'is_active' => true,
        ]);
        $semester = Semester::create([
            'academic_year_id' => $year->id, 'name' => 'الفصل الأول', 'term_number' => 1,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->toDateString(), 'is_active' => true,
        ]);
        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create(['grade_id' => $grade->id, 'name' => 'أ']);
        $subject = Subject::create(['branch_id' => $branch->id, 'name' => 'علوم']);
        $period = DailyPeriod::create([
            'branch_id' => $branch->id,
            'name' => 'الحصة الأولى',
            'start_time' => '07:30',
            'end_time' => '08:15',
            'period_number' => 1,
        ]);

        $this->actingAs($admin)->get(route('academic.timetable'))->assertOk();

        $payload = [
            'semester_id' => $semester->id,
            'division_id' => $division->id,
            'period_id' => $period->id,
            'day_of_week' => 'Sunday',
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
        ];

        $this->actingAs($admin)->post(route('academic.timetable.assign'), $payload)->assertRedirect();
        $this->assertDatabaseHas('master_timetable', [
            'semester_id' => $semester->id,
            'division_id' => $division->id,
            'period_id' => $period->id,
            'day_of_week' => 'Sunday',
            'teacher_id' => $teacher->id,
        ]);

        $this->actingAs($admin)->post(route('academic.timetable.unassign'), [
            'semester_id' => $semester->id,
            'division_id' => $division->id,
            'period_id' => $period->id,
            'day_of_week' => 'Sunday',
        ])->assertRedirect();

        $this->assertEquals(0, MasterTimetable::where('division_id', $division->id)->count());
    }

    public function test_class_coverage_store_and_destroy(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeUser($branch, 'مدير النظام', ['إدارة حصص الاحتياط', 'إدارة الجداول الدراسية']);
        $absentTeacher = $this->makeUser($branch, 'معلم');
        $subTeacher = $this->makeUser($branch, 'معلم');

        $year = AcademicYear::create([
            'branch_id' => $branch->id, 'name' => '2026-2027',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(), 'is_active' => true,
        ]);
        $semester = Semester::create([
            'academic_year_id' => $year->id, 'name' => 'الفصل الأول', 'term_number' => 1,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->toDateString(), 'is_active' => true,
        ]);
        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create(['grade_id' => $grade->id, 'name' => 'أ']);
        $subject = Subject::create(['branch_id' => $branch->id, 'name' => 'لغتي']);
        $period = DailyPeriod::create([
            'branch_id' => $branch->id,
            'name' => 'الحصة الثانية',
            'start_time' => '08:15',
            'end_time' => '09:00',
            'period_number' => 2,
        ]);

        $this->actingAs($admin)->get(route('academic.coverage.index'))->assertOk();

        $this->actingAs($admin)->post(route('academic.coverage.store'), [
            'coverage_date' => now()->toDateString(),
            'absent_teacher_id' => $absentTeacher->id,
            'semester_id' => $semester->id,
            'coverages' => [
                [
                    'period_id' => $period->id,
                    'division_id' => $division->id,
                    'substitute_teacher_id' => $subTeacher->id,
                    'subject_id' => $subject->id,
                    'coverage_type' => 'substitution',
                    'notes' => 'تغطية الحصة الثانية',
                ],
            ],
        ])->assertRedirect();

        $coverage = ClassCoverage::where('absent_teacher_id', $absentTeacher->id)->firstOrFail();

        $this->actingAs($admin)->delete(route('academic.coverage.destroy', $coverage->id))->assertRedirect();
        $this->assertDatabaseMissing('class_coverages', ['id' => $coverage->id]);
    }

    public function test_exam_schedule_create_draft_and_show(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeUser($branch, 'مدير النظام', ['إدارة جداول الاختبارات']);

        $year = AcademicYear::create([
            'branch_id' => $branch->id, 'name' => '2026-2027',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(), 'is_active' => true,
        ]);
        $semester = Semester::create([
            'academic_year_id' => $year->id, 'name' => 'الفصل الأول', 'term_number' => 1,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->toDateString(), 'is_active' => true,
        ]);
        $period = ResultPeriod::create([
            'branch_id' => $branch->id,
            'semester_id' => $semester->id,
            'month_name' => 'الاختبارات النهائية',
            'period_type' => 'exam',
            'fill_start_date' => now()->toDateString(),
            'fill_end_date' => now()->addDays(14)->toDateString(),
        ]);

        $this->actingAs($admin)->get(route('academic.exam-schedules.index'))->assertOk();

        $this->actingAs($admin)->post(route('academic.exam-schedules.store'), [
            'period_id' => $period->id,
            'title' => 'جدول اختبارات نهاية الفصل الأول',
            'details' => 'تفاصيل الجدول',
        ])->assertRedirect();

        $schedule = ExamSchedule::where('title', 'جدول اختبارات نهاية الفصل الأول')->firstOrFail();
        $this->assertEquals('draft', $schedule->status);

        $this->actingAs($admin)->get(route('academic.exam-schedules.show', $schedule->id))->assertOk();
    }
}
