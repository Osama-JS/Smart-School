<?php

namespace Tests\Feature\HR;

use App\Models\AchievementType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAchievement;
use App\Models\EmployeeViolation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\ViolationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ViolationsAndAchievementsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => $roleName === 'مدير النظام', 'access_type' => 'both']
        );
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'hr']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'usr_' . uniqid(),
            'email' => 'usr_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_violation_lifecycle_and_employee_signing(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);

        $admin = $this->makeUser($branch, 'مسؤول شؤون موظفين', [
            'إدارة أنواع المخالفات',
            'إدارة المخالفات',
        ]);
        $empUser = $this->makeUser($branch, 'معلم', ['عرض مخالفاتي']);
        Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id]);

        // 1. Create violation type
        $this->actingAs($admin)
            ->post(route('hr.violation-types.store'), [
                'name' => 'تأخر عن الحصة',
                'first_time_action' => 'تنبيه شفهي',
                'second_time_action' => 'لفت نظر خطي',
                'is_active' => true,
            ])
            ->assertRedirect();

        $type = ViolationType::where('name', 'تأخر عن الحصة')->firstOrFail();

        // 2. Record violation
        $this->actingAs($admin)
            ->post(route('hr.employee-violations.store'), [
                'user_id' => $empUser->id,
                'violation_type_id' => $type->id,
                'violation_date' => now()->toDateString(),
                'details' => 'تأخر 15 دقيقة عن الحصة الأولى',
                'action_taken' => 'تنبيه شفهي',
            ])
            ->assertRedirect();

        $violation = EmployeeViolation::where('user_id', $empUser->id)->firstOrFail();
        $this->assertEquals('قيد المتابعة', $violation->status);

        // 3. Check repetition endpoint
        $this->actingAs($admin)
            ->getJson(route('hr.employee-violations.check-repetition', [
                'user_id' => $empUser->id,
                'violation_type_id' => $type->id,
            ]))
            ->assertOk();

        // 4. Update status
        $this->actingAs($admin)
            ->put(route('hr.employee-violations.update-status', $violation->id), [
                'status' => 'تم تنفيذ الإجراء',
            ])
            ->assertRedirect();
        $this->assertEquals('تم تنفيذ الإجراء', $violation->fresh()->status);

        // 5. Employee signs violation
        $this->actingAs($empUser)
            ->post(route('hr.my-violations.sign', $violation->id), [
                'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            ])
            ->assertRedirect();
    }

    public function test_achievement_lifecycle_certificate_and_employee_signing(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);

        $admin = $this->makeUser($branch, 'مسؤول تميز', [
            'عرض أنواع الإنجازات',
            'عرض الإنجازات',
        ]);
        $empUser = $this->makeUser($branch, 'معلم');
        Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id]);

        // 1. Create achievement type
        $this->actingAs($admin)
            ->post(route('hr.achievement-types.store'), [
                'name' => 'المعلم المتميز',
                'points' => 50,
                'reward' => 'شهادة شكر',
                'is_active' => true,
            ])
            ->assertRedirect();

        $type = AchievementType::where('name', 'المعلم المتميز')->firstOrFail();

        // 2. Record achievement
        $this->actingAs($admin)
            ->post(route('hr.employee-achievements.store'), [
                'user_id' => $empUser->id,
                'achievement_type_id' => $type->id,
                'achievement_date' => now()->toDateString(),
                'details' => 'تميز واضح في نتائج الطلاب',
            ])
            ->assertRedirect();

        $achievement = EmployeeAchievement::where('user_id', $empUser->id)->firstOrFail();

        // 3. Employee views own achievements & signs
        $this->actingAs($empUser)->get(route('hr.my-achievements'))->assertOk();
        $this->actingAs($empUser)
            ->post(route('hr.my-achievements.sign', $achievement->id), [
                'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            ])
            ->assertRedirect();

        // 4. Certificate page loads
        $this->actingAs($admin)
            ->get(route('hr.employee-achievements.certificate', $achievement->id))
            ->assertOk();
    }
}
