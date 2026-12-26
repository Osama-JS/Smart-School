<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\ParentSummon;
use App\Models\ParentVisit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\StudentAchievementType;
use App\Models\StudentPledge;
use App\Models\StudentViolation;
use App\Models\StudentViolationType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentDisciplineAndAchievementsTest extends TestCase
{
    use RefreshDatabase;

    private function setupStudentContext(): array
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $year = AcademicYear::create([
            'branch_id' => $branch->id, 'name' => '2026-2027',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(), 'is_active' => true,
        ]);
        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create(['grade_id' => $grade->id, 'name' => 'أ']);

        $adminRole = Role::firstOrCreate(['name' => 'مدير النظام'], ['is_system_role' => true, 'access_type' => 'both']);
        foreach ([
            'إدارة انضباط الطلاب', 'عرض سجلات الانضباط', 'إضافة مخالفة سلوكية',
            'إدارة إنجازات الطلاب', 'إضافة إنجاز لطالب', 'إعدادات التلعيب والشارات',
        ] as $p) {
            $perm = Permission::firstOrCreate(['name' => $p], ['module' => 'academic']);
            $adminRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $admin = User::create([
            'branch_id' => $branch->id, 'role_id' => $adminRole->id,
            'name' => 'Admin', 'username' => 'disc_' . uniqid(),
            'email' => 'disc_' . uniqid() . '@example.com', 'password' => Hash::make('password'), 'is_active' => true,
        ]);

        $stuRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $stuUser = User::create([
            'branch_id' => $branch->id, 'role_id' => $stuRole->id,
            'name' => 'طالب', 'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.com', 'password' => Hash::make('password'), 'is_active' => true,
        ]);
        $student = Student::create(['user_id' => $stuUser->id]);
        Enrollment::create([
            'student_id' => $student->id, 'division_id' => $division->id,
            'academic_year_id' => $year->id, 'is_active' => true,
        ]);

        return compact('branch', 'year', 'admin', 'student', 'stuUser');
    }

    public function test_student_violation_pledge_summon_and_parent_visit_workflows(): void
    {
        $ctx = $this->setupStudentContext();
        $this->actingAs($ctx['admin']);

        $vType = StudentViolationType::create([
            'branch_id' => $ctx['branch']->id,
            'name' => 'إزعاج داخل الفصل',
            'first_time_action' => 'تنبيه شفهي',
            'is_active' => true,
        ]);

        // Violation store + check repetition + analytics
        $this->post(route('academic.student-violations.store'), [
            'student_id' => $ctx['student']->id,
            'violation_type_id' => $vType->id,
            'violation_date' => now()->toDateString(),
            'details' => 'تكرار مقاطعة الدرس',
            'action_taken' => 'تنبيه شفهي',
        ])->assertRedirect();

        $violation = StudentViolation::where('student_id', $ctx['student']->id)->firstOrFail();

        $this->getJson(route('academic.student-violations.check-repetition', [
            'student_id' => $ctx['student']->id,
            'violation_type_id' => $vType->id,
        ]))->assertOk();

        $this->get(route('academic.student-violations.analytics'))->assertOk();

        // Student pledge store + report
        $this->post(route('academic.student-pledges.store'), [
            'student_id' => $ctx['student']->id,
            'student_violation_id' => $violation->id,
            'pledge_text' => 'أتعهد بعدم تكرار المخالفة',
            'date' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertTrue(StudentPledge::where('student_id', $ctx['student']->id)->exists());
        $this->get(route('academic.student-pledges.report'))->assertOk();

        // Parent summon store + report
        $this->post(route('academic.parent-summons.store'), [
            'student_id' => $ctx['student']->id,
            'student_violation_id' => $violation->id,
            'summon_date' => now()->addDays(2)->toDateString(),
            'reason' => 'مناقشة سلوك الطالب',
        ])->assertRedirect();

        $this->assertTrue(ParentSummon::where('student_id', $ctx['student']->id)->exists());
        $this->get(route('academic.parent-summons.report'))->assertOk();

        // Parent visit store + report
        $this->post(route('academic.parent-visits.store'), [
            'student_id' => $ctx['student']->id,
            'visitor_name' => 'والد الطالب',
            'visitor_relation' => 'أب',
            'visit_date' => now()->toDateString(),
            'purpose_category' => 'سلوكي',
            'purpose' => 'متابعة الالتزام',
            'status' => 'مكتملة',
        ])->assertRedirect();

        $this->assertTrue(ParentVisit::where('student_id', $ctx['student']->id)->exists());
        $this->get(route('academic.parent-visits.report'))->assertOk();
    }

    public function test_student_achievement_certificate_and_gamification_settings(): void
    {
        $ctx = $this->setupStudentContext();
        $this->actingAs($ctx['admin']);

        $aType = StudentAchievementType::create([
            'branch_id' => $ctx['branch']->id,
            'name' => 'التميز العلمي',
            'points' => 30,
            'category' => 'academic',
            'is_active' => true,
        ]);

        $this->post(route('academic.achievements.store'), [
            'student_id' => $ctx['student']->id,
            'student_achievement_type_id' => $aType->id,
            'description' => 'حصول على الدرجة الكاملة',
            'points' => 30,
            'date_awarded' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertTrue(StudentAchievement::where('student_id', $ctx['student']->id)->exists());
        $this->get(route('academic.achievements.certificate', $ctx['student']->id))->assertOk();

        // Gamification tiers & badges
        $this->get(route('academic.gamification.index'))->assertOk();

        $this->post(route('academic.gamification.tiers.store'), [
            'name' => 'المستوى الذهبي',
            'min_points' => 100,
            'icon' => 'trophy',
            'color_class' => 'bg-amber-500 text-white',
        ])->assertRedirect();

        $this->post(route('academic.gamification.badges.store'), [
            'name' => 'نجم العلوم',
            'description' => 'تميز متواصل في العلوم',
            'category_target' => 'academic',
            'required_count' => 3,
            'icon' => 'star',
            'color_class' => 'bg-emerald-500 text-white',
        ])->assertRedirect();

        $this->assertDatabaseHas('gamification_tiers', ['name' => 'المستوى الذهبي']);
        $this->assertDatabaseHas('gamification_badges', ['name' => 'نجم العلوم']);
    }
}
