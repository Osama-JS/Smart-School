<?php

namespace Tests\Feature\Mobile;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileAcademicApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, string $roleName, array $permissions = []): User
    {
        $role = Role::create([
            'name' => $roleName . '_' . uniqid(),
            'is_system_role' => false,
            'access_type' => 'both',
        ]);
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'academic']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName,
            'username' => 'ma_' . uniqid(),
            'email' => 'ma_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_authorized_supervisor_can_access_academic_mobile_endpoints(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);

        $supervisor = $this->makeUser($branch, 'مشرف أكاديمي', [
            'عرض دفاتر التحضير',
            'إدارة دفاتر التحضير',
            'عرض دفاتر المتابعة',
            'إدارة دفاتر المتابعة',
            'عرض حصص الاحتياط',
            'إدارة حصص الاحتياط',
            'عرض الجداول الدراسية',
            'إدارة الجداول الدراسية',
            'إدخال تقييم الطلاب',
            'إدخال تقييم المعلمين',
            'عرض التقييمات',
        ]);

        Sanctum::actingAs($supervisor);

        foreach ([
            '/api/mobile/features/academic/preparations',
            '/api/mobile/features/academic/followup-books',
            '/api/mobile/features/academic/coverages',
            '/api/mobile/features/academic/coverages/form-data',
            '/api/mobile/features/academic/master-timetable',
            '/api/mobile/features/academic/evaluations/students/form-data',
            '/api/mobile/features/academic/evaluations/teachers/form-data',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertOk();
        }

        // Requires filter query params (division_id, etc.)
        $this->getJson('/api/mobile/features/academic/evaluations/students')->assertStatus(422);
    }

    public function test_unauthorized_student_or_parent_blocked_from_academic_supervision_endpoints(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $student = $this->makeUser($branch, 'طالب');

        Sanctum::actingAs($student);

        foreach ([
            '/api/mobile/features/academic/preparations',
            '/api/mobile/features/academic/followup-books',
            '/api/mobile/features/academic/coverages',
            '/api/mobile/features/academic/master-timetable',
            '/api/mobile/features/academic/evaluations/students',
            '/api/mobile/features/academic/evaluations/teachers/form-data',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertForbidden();
        }
    }
}
