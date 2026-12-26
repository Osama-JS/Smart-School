<?php

namespace Tests\Feature\Clinic;

use App\Models\Branch;
use App\Models\ClinicVisit;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\AutomaticNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClinicSecurityAndFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeClinicUser(Branch $branch, string $roleName = 'ممرض'): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => $roleName === 'مدير النظام', 'access_type' => 'web']
        );
        $perm = Permission::firstOrCreate(['name' => 'إدارة العيادة'], ['module' => 'clinic']);
        $role->permissions()->syncWithoutDetaching([$perm->id]);

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => 'Nurse ' . uniqid(),
            'username' => 'nurse_' . uniqid(),
            'email' => 'nurse_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function makeStudent(Branch $branch, string $name = 'طالب تجريبي'): Student
    {
        $studentRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $user = User::create([
            'branch_id' => $branch->id,
            'role_id' => $studentRole->id,
            'name' => $name,
            'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        return Student::create(['user_id' => $user->id]);
    }

    public function test_branch_isolation_across_clinic_endpoints(): void
    {
        $branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);

        $nurseA = $this->makeClinicUser($branchA);
        $studentA = $this->makeStudent($branchA, 'أحمد الفرع الأول');
        $studentB = $this->makeStudent($branchB, 'أحمد الفرع الثاني');

        ClinicVisit::create([
            'branch_id' => $branchA->id,
            'student_id' => $studentA->id,
            'user_id' => $nurseA->id,
            'visited_at' => now(),
            'symptoms' => 'صداع',
            'action_taken' => 'راحة',
            'status' => 'returned_to_class',
        ]);

        ClinicVisit::create([
            'branch_id' => $branchB->id,
            'student_id' => $studentB->id,
            'user_id' => $nurseA->id,
            'visited_at' => now(),
            'symptoms' => 'حرارة',
            'action_taken' => 'مغادرة',
            'status' => 'sent_home',
        ]);

        // Index only sees branch A
        $this->actingAs($nurseA)
            ->get(route('clinic.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('todayVisitsCount', 1)
                ->where('monthSentHomeCount', 0)
                ->has('recentVisits', 1)
            );

        // Search only sees branch A students
        $this->actingAs($nurseA)
            ->getJson(route('clinic.search-students', ['query' => 'أحمد']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['name' => 'أحمد الفرع الأول'])
            ->assertJsonMissing(['name' => 'أحمد الفرع الثاني']);

        // Medical record of branch B student blocked with 403
        $this->actingAs($nurseA)
            ->get(route('clinic.records.show', $studentB->id))
            ->assertForbidden();

        // Recording visit for branch B student blocked with 403
        $this->actingAs($nurseA)
            ->post(route('clinic.visits.store'), [
                'student_id' => $studentB->id,
                'symptoms' => 'دوخة',
                'action_taken' => 'فحص',
                'status' => 'returned_to_class',
            ])
            ->assertForbidden();
    }

    public function test_search_students_does_not_accept_all_wildcard_dump(): void
    {
        $branch = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $nurse = $this->makeClinicUser($branch);
        $this->makeStudent($branch, 'محمد علي');

        $this->actingAs($nurse)
            ->getJson(route('clinic.search-students', ['query' => 'all']))
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_dashboard_stats_count_beyond_recent_ten_visits(): void
    {
        $branch = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $nurse = $this->makeClinicUser($branch);
        $student = $this->makeStudent($branch, 'سالم');

        // 1 oldest emergency visit
        ClinicVisit::create([
            'branch_id' => $branch->id,
            'student_id' => $student->id,
            'user_id' => $nurse->id,
            'visited_at' => now()->subHours(15),
            'symptoms' => 'حساسية شديدة',
            'action_taken' => 'إسعاف',
            'status' => 'emergency',
        ]);

        // 11 newer normal visits so the emergency falls out of latest(10)
        for ($i = 1; $i <= 11; $i++) {
            ClinicVisit::create([
                'branch_id' => $branch->id,
                'student_id' => $student->id,
                'user_id' => $nurse->id,
                'visited_at' => now()->subMinutes($i),
                'symptoms' => 'صداع بسيط',
                'action_taken' => 'راحة',
                'status' => 'returned_to_class',
            ]);
        }

        $this->actingAs($nurse)
            ->get(route('clinic.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('recentVisits', 10)
                ->where('monthEmergenciesCount', 1)
                ->where('monthSentHomeCount', 0)
            );
    }

    public function test_notify_clinic_visit_dispatches_parent_notification_by_status(): void
    {
        $branch = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $nurse = $this->makeClinicUser($branch);
        $student = $this->makeStudent($branch, 'خالد');

        $parentRole = Role::firstOrCreate(['name' => 'ولي أمر'], ['is_system_role' => false, 'access_type' => 'both']);
        $parent = User::create([
            'branch_id' => $branch->id,
            'role_id' => $parentRole->id,
            'name' => 'ولي أمر خالد',
            'username' => 'parent_' . uniqid(),
            'email' => 'parent_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $student->parents()->attach($parent->id);

        $visit = ClinicVisit::create([
            'branch_id' => $branch->id,
            'student_id' => $student->id,
            'user_id' => $nurse->id,
            'visited_at' => now(),
            'symptoms' => 'إغماء',
            'action_taken' => 'تحويل للطوارئ',
            'status' => 'emergency',
        ]);

        app(AutomaticNotificationService::class)->notifyClinicVisit($visit);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $parent->id,
            'title' => 'تنبيه طارئ من العيادة المدرسية',
            'type' => 'warning',
        ]);
    }

    public function test_clinic_controller_has_no_hardcoded_windows_chrome_path(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Clinic/ClinicController.php'));
        $this->assertStringNotContainsString('C:\Program Files (x86)\Google\Chrome', $source);
        $this->assertStringNotContainsString('withBrowsershot', $source);
    }

    public function test_visit_crud_and_cross_branch_protection(): void
    {
        $branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);

        $nurseA = $this->makeClinicUser($branchA);
        $nurseB = $this->makeClinicUser($branchB);
        $studentA = $this->makeStudent($branchA, 'طالب أ');

        $visit = ClinicVisit::create([
            'branch_id' => $branchA->id,
            'student_id' => $studentA->id,
            'user_id' => $nurseA->id,
            'visited_at' => now(),
            'symptoms' => 'ألم خفيف',
            'action_taken' => 'راحة',
            'status' => 'returned_to_class',
        ]);

        // Same branch show (JSON), edit, update, destroy
        $this->actingAs($nurseA)
            ->getJson(route('clinic.visits.show', $visit->id))
            ->assertOk()
            ->assertJsonPath('visit.id', $visit->id);

        $this->actingAs($nurseA)
            ->get(route('clinic.visits.edit', $visit->id))
            ->assertOk();

        // Cross-branch blocked
        $this->actingAs($nurseB)
            ->get(route('clinic.visits.edit', $visit->id))
            ->assertForbidden();

        $this->actingAs($nurseB)
            ->put(route('clinic.visits.update', $visit->id), [
                'symptoms' => 'تعديل غير مصرح',
                'action_taken' => 'لا شيء',
                'status' => 'returned_to_class',
            ])
            ->assertForbidden();

        $this->actingAs($nurseB)
            ->delete(route('clinic.visits.destroy', $visit->id))
            ->assertForbidden();

        // Update by same branch succeeds
        $this->actingAs($nurseA)
            ->put(route('clinic.visits.update', $visit->id), [
                'symptoms' => 'ارتفاع حرارة',
                'action_taken' => 'إبلاغ ولي الأمر',
                'status' => 'sent_home',
            ])
            ->assertRedirect(route('clinic.index'));

        $this->assertDatabaseHas('clinic_visits', [
            'id' => $visit->id,
            'symptoms' => 'ارتفاع حرارة',
            'status' => 'sent_home',
        ]);

        // Delete by same branch succeeds
        $this->actingAs($nurseA)
            ->delete(route('clinic.visits.destroy', $visit->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('clinic_visits', ['id' => $visit->id]);
    }

    public function test_parent_web_portal_clinic_access_and_authorization(): void
    {
        $branch = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $studentA = $this->makeStudent($branch, 'الابن الأول');
        $studentOther = $this->makeStudent($branch, 'طالب آخر');

        $parentRole = Role::firstOrCreate(['name' => 'ولي أمر'], ['is_system_role' => false, 'access_type' => 'both']);
        $parent = User::create([
            'branch_id' => $branch->id,
            'role_id' => $parentRole->id,
            'name' => 'ولي الأمر',
            'username' => 'p_' . uniqid(),
            'email' => 'p_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $studentA->parents()->attach($parent->id);

        $this->actingAs($parent)
            ->get(route('parent.clinic'))
            ->assertOk();

        // Parent can update own child's medical record
        $this->actingAs($parent)
            ->post(route('parent.clinic.medical-record.update'), [
                'student_id' => $studentA->id,
                'blood_type' => 'O+',
                'height' => 145,
                'weight' => 38,
                'allergies' => 'الفول السوداني',
                'consent_given' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('student_medical_records', [
            'student_id' => $studentA->id,
            'blood_type' => 'O+',
            'allergies' => 'الفول السوداني',
        ]);

        // Parent cannot update another student's medical record
        $this->actingAs($parent)
            ->post(route('parent.clinic.medical-record.update'), [
                'student_id' => $studentOther->id,
                'blood_type' => 'A+',
            ])
            ->assertForbidden();
    }

    public function test_clinic_pdf_view_maps_enum_statuses_and_has_no_cdn(): void
    {
        $source = file_get_contents(resource_path('views/pdf/clinic/visits-report.blade.php'));
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $source);
        $this->assertStringContainsString('returned_to_class', $source);
        $this->assertStringContainsString('sent_home', $source);
        $this->assertStringContainsString('emergency', $source);
    }
}
