<?php

namespace Tests\Feature\Mobile;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentAndParentAppApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeStudentUser(Branch $branch, string $name = 'طالب'): array
    {
        $role = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $permissions = [
            'الدخول لبوابة الطالب',
            'عرض نتائج الطلاب',
            'عرض درجات الطلاب',
            'عرض حضور وغياب الطالب',
            'عرض الجدول الأسبوعي للطالب',
            'عرض جدول اختبارات الطالب',
            'عرض مهام وواجبات الطالب',
            'الدخول للمكتبة الرقمية للطالب',
            'عرض مخالفات وتعهدات الطالب',
            'عرض إنجازات الطالب',
        ];
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'student_portal']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $user = User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $name,
            'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $student = Student::create(['user_id' => $user->id]);

        $year = AcademicYear::firstOrCreate(
            ['branch_id' => $branch->id, 'is_active' => true],
            ['name' => '2026-2027', 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonths(8)->toDateString()]
        );
        Semester::firstOrCreate(
            ['academic_year_id' => $year->id, 'is_active' => true],
            ['name' => 'الفصل الأول', 'term_number' => 1, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonths(4)->toDateString()]
        );
        $section = Section::firstOrCreate(['branch_id' => $branch->id, 'name' => 'المرحلة الابتدائية']);
        $grade = Grade::firstOrCreate(['section_id' => $section->id, 'name' => 'الصف الأول']);
        $division = Division::firstOrCreate(['grade_id' => $grade->id, 'name' => 'أ']);
        Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $year->id,
            'is_active' => true,
        ]);

        return [$user, $student];
    }

    private function makeParentUser(Branch $branch): User
    {
        $role = Role::firstOrCreate(['name' => 'ولي أمر'], ['is_system_role' => false, 'access_type' => 'both']);
        $permissions = [
            'الدخول لبوابة ولي الأمر',
            'عرض مركز التحكم الشامل لولي الأمر',
            'تبديل الأبناء',
            'متابعة حضور وغياب الأبناء',
            'متابعة درجات ونتائج الأبناء',
            'متابعة الجدول الأسبوعي للأبناء',
            'متابعة جدول اختبارات الأبناء',
            'متابعة مهام وواجبات الأبناء',
            'متابعة الملف الطبي والعيادة للأبناء',
            'متابعة مخالفات وتعهدات الأبناء',
            'متابعة سجل إنجازات الأبناء',
            'متابعة استدعاءات وزيارات أولياء الأمور',
            'الدخول للمكتبة الرقمية لولي الأمر',
        ];
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'parent_portal']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => 'ولي أمر تجريبي',
            'username' => 'par_' . uniqid(),
            'email' => 'par_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_student_app_endpoints_return_ok_for_authorized_student(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        [$studentUser] = $this->makeStudentUser($branch);

        Sanctum::actingAs($studentUser);

        foreach ([
            '/api/mobile/features/student/grades',
            '/api/mobile/features/student/semester-results',
            '/api/mobile/features/student/attendance',
            '/api/mobile/features/student/timetable',
            '/api/mobile/features/student/exam-schedules',
            '/api/mobile/features/student/homework',
            '/api/mobile/features/student/library',
            '/api/mobile/features/student/discipline',
            '/api/mobile/features/student/achievements',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertOk();
        }
    }

    public function test_parent_app_endpoints_for_own_child_and_forbid_other_child(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        [$ownUser, $ownChild] = $this->makeStudentUser($branch, 'الابن');
        [, $otherChild] = $this->makeStudentUser($branch, 'طالب آخر');

        $parent = $this->makeParentUser($branch);
        $parent->children()->attach($ownChild->id);

        Sanctum::actingAs($parent);

        $this->getJson('/api/mobile/features/parent/children')->assertOk();
        $this->getJson('/api/mobile/features/parent/library')->assertOk();

        foreach ([
            "/api/mobile/features/parent/children/{$ownChild->id}/grades",
            "/api/mobile/features/parent/children/{$ownChild->id}/semester-results",
            "/api/mobile/features/parent/children/{$ownChild->id}/attendance",
            "/api/mobile/features/parent/children/{$ownChild->id}/timetable",
            "/api/mobile/features/parent/children/{$ownChild->id}/exam-schedules",
            "/api/mobile/features/parent/children/{$ownChild->id}/homework",
            "/api/mobile/features/parent/children/{$ownChild->id}/medical-record",
            "/api/mobile/features/parent/children/{$ownChild->id}/clinic-visits",
            "/api/mobile/features/parent/children/{$ownChild->id}/discipline",
            "/api/mobile/features/parent/children/{$ownChild->id}/achievements",
            "/api/mobile/features/parent/children/{$ownChild->id}/summons",
            "/api/mobile/features/parent/children/{$ownChild->id}/visits",
            "/api/mobile/features/parent/children/{$ownChild->id}/library",
        ] as $endpoint) {
            $this->getJson($endpoint)->assertOk();
        }

        // Update own child's medical record
        $this->putJson("/api/mobile/features/parent/children/{$ownChild->id}/medical-record", [
            'height' => 145,
            'weight' => 40,
            'blood_type' => 'A+',
            'allergies' => 'لا يوجد',
            'consent_given' => true,
        ])->assertOk();

        // Cross-child access must be blocked with 403
        $this->getJson("/api/mobile/features/parent/children/{$otherChild->id}/medical-record")->assertForbidden();
        $this->putJson("/api/mobile/features/parent/children/{$otherChild->id}/medical-record", [
            'blood_type' => 'O-',
        ])->assertForbidden();
        $this->getJson("/api/mobile/features/parent/children/{$otherChild->id}/grades")->assertForbidden();
        $this->getJson("/api/mobile/features/parent/children/{$otherChild->id}/attendance")->assertForbidden();
    }
}
