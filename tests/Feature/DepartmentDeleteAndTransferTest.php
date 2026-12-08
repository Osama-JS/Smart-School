<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DepartmentDeleteAndTransferTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdminUser(?Branch $branch = null): User
    {
        $branch ??= Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $role = Role::create(['name' => 'مدير النظام', 'is_system_role' => true, 'access_type' => 'web']);

        $permissions = ['إدارة الأقسام', 'عرض الأقسام', 'تعديل قسم', 'حذف قسم'];
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'hr']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => 'Admin User',
            'username' => 'admin_test_' . uniqid(),
            'email' => 'admin_' . uniqid() . '@gmail.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_empty_department_can_be_deleted(): void
    {
        $admin = $this->makeAdminUser();
        $dept = Department::create(['name' => 'قسم فارغ', 'branch_id' => $admin->branch_id]);

        $response = $this->actingAs($admin)->delete(route('hr.departments.destroy', $dept->id));

        $response->assertRedirect(route('hr.departments'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('departments', ['id' => $dept->id]);
    }

    public function test_deleting_department_with_employees_without_transfer_target_returns_error(): void
    {
        $admin = $this->makeAdminUser();
        $dept = Department::create(['name' => 'قسم به موظف', 'branch_id' => $admin->branch_id]);
        Employee::create(['user_id' => $admin->id, 'department_id' => $dept->id]);

        $response = $this->actingAs($admin)->delete(route('hr.departments.destroy', $dept->id));

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('departments', ['id' => $dept->id]);
    }

    public function test_deleting_department_with_transfer_target_moves_employees_and_children_and_deletes(): void
    {
        $admin = $this->makeAdminUser();
        $source = Department::create(['name' => 'القسم القديم', 'branch_id' => $admin->branch_id]);
        $target = Department::create(['name' => 'القسم البديل', 'branch_id' => $admin->branch_id]);
        $child = Department::create(['name' => 'قسم فرعي', 'parent_id' => $source->id, 'branch_id' => $admin->branch_id]);
        $emp = Employee::create(['user_id' => $admin->id, 'department_id' => $source->id]);

        $response = $this->actingAs($admin)->delete(route('hr.departments.destroy', $source->id), [
            'transfer_to_department_id' => $target->id,
        ]);

        $response->assertRedirect(route('hr.departments'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('departments', ['id' => $source->id]);
        $this->assertSame($target->id, $emp->fresh()->department_id);
        $this->assertSame($target->id, $child->fresh()->parent_id);
    }

    public function test_standalone_transfer_employees_moves_all_employees_to_target_department(): void
    {
        $admin = $this->makeAdminUser();
        $source = Department::create(['name' => 'قسم أ', 'branch_id' => $admin->branch_id]);
        $target = Department::create(['name' => 'قسم ب', 'branch_id' => $admin->branch_id]);
        $emp = Employee::create(['user_id' => $admin->id, 'department_id' => $source->id]);

        $response = $this->actingAs($admin)->post(route('hr.departments.transfer-employees', $source->id), [
            'target_department_id' => $target->id,
        ]);

        $response->assertRedirect(route('hr.departments'));
        $response->assertSessionHas('success');
        $this->assertSame($target->id, $emp->fresh()->department_id);
        $this->assertDatabaseHas('departments', ['id' => $source->id]);
    }
}
