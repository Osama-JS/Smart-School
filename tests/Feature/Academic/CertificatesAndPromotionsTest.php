<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CertificatesAndPromotionsTest extends TestCase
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
            'name' => 'Admin',
            'username' => 'adm_' . uniqid(),
            'email' => 'adm_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_certificates_index_and_division_batch_print_routes(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeAdmin($branch, ['إدارة الشهادات', 'عرض نتائج الطلاب']);

        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create(['grade_id' => $grade->id, 'name' => 'أ']);

        $this->actingAs($admin)->get(route('academic.certificates.index'))->assertOk();
        $this->actingAs($admin)->get(route('academic.certificates.batch', $division->id))->assertOk();

        // Unauthorized student denied
        $stuRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $stuUser = User::create([
            'branch_id' => $branch->id, 'role_id' => $stuRole->id,
            'name' => 'Student', 'username' => 'st_' . uniqid(),
            'email' => 'st_' . uniqid() . '@example.com', 'password' => Hash::make('password'), 'is_active' => true,
        ]);
        $this->actingAs($stuUser)->get(route('academic.certificates.index'))->assertForbidden();
    }

    public function test_bulk_student_promotion_creates_target_enrollment(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeAdmin($branch, ['إدارة الطلاب', 'إدارة التسجيلات', 'ترحيل الطلاب']);

        $sourceYear = AcademicYear::create([
            'branch_id' => $branch->id,
            'name' => '2025-2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
            'is_active' => false,
        ]);
        $targetYear = AcademicYear::create([
            'branch_id' => $branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade1 = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $grade2 = Grade::create(['section_id' => $section->id, 'name' => 'الثاني']);
        $div1 = Division::create(['grade_id' => $grade1->id, 'name' => 'أ']);
        $div2 = Division::create(['grade_id' => $grade2->id, 'name' => 'أ']);

        $stuRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $stuUser = User::create([
            'branch_id' => $branch->id, 'role_id' => $stuRole->id,
            'name' => 'طالب للترفيع', 'username' => 'promo_' . uniqid(),
            'email' => 'promo_' . uniqid() . '@example.com', 'password' => Hash::make('password'), 'is_active' => true,
        ]);
        $student = Student::create(['user_id' => $stuUser->id]);
        $sourceEnrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $div1->id,
            'academic_year_id' => $sourceYear->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->get(route('academic.promotions'))->assertOk();

        $this->actingAs($admin)
            ->postJson(route('academic.promotions.students'), [
                'source_year_id' => $sourceYear->id,
                'division_id' => $div1->id,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->post(route('academic.promotions.promote'), [
                'source_year_id' => $sourceYear->id,
                'target_year_id' => $targetYear->id,
                'target_division_id' => $div2->id,
                'enrollment_ids' => [$sourceEnrollment->id],
                'auto_generate_invoices' => false,
                'include_carry_forward' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'academic_year_id' => $targetYear->id,
            'division_id' => $div2->id,
        ]);
    }
}
