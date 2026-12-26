<?php

namespace Tests\Feature\HR;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceWorkflowTest extends TestCase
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

    public function test_attendance_routes_require_permission(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $hrAdmin = $this->makeUser($branch, 'مشرف دوام', ['إدارة الحضور والانصراف']);
        $teacher = $this->makeUser($branch, 'معلم');

        $this->actingAs($hrAdmin)->get(route('hr.attendance'))->assertOk();
        $this->actingAs($hrAdmin)->get(route('hr.attendance.report'))->assertOk();
        $this->actingAs($hrAdmin)->get(route('hr.reports.teacher-absences'))->assertOk();

        $this->actingAs($teacher)->get(route('hr.attendance'))->assertForbidden();
    }

    public function test_manual_attendance_store_and_update(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(),
            'is_active' => true,
            'branch_id' => $branch->id,
        ]);

        $dept = Department::create(['name' => 'الإدارة', 'branch_id' => $branch->id]);
        $hrAdmin = $this->makeUser($branch, 'مشرف دوام', ['إدارة الحضور والانصراف']);
        $empUser = $this->makeUser($branch, 'معلم');
        $employee = Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id]);
        $shift = Shift::create([
            'branch_id' => $branch->id,
            'name' => 'الدوام الصباحي',
            'start_time' => '07:00',
            'end_time' => '13:30',
            'grace_period_minutes' => 15,
            'is_active' => true,
        ]);

        $today = now()->toDateString();

        $this->actingAs($hrAdmin)
            ->post(route('hr.attendance.store'), [
                'employee_id' => $employee->id,
                'branch_id' => $branch->id,
                'shift_id' => $shift->id,
                'date' => $today,
                'check_in' => '07:20',
                'check_out' => '13:30',
                'status' => 'late',
                'late_minutes' => 5,
            ])
            ->assertRedirect();

        $attendance = Attendance::where('employee_id', $employee->id)->whereDate('date', $today)->firstOrFail();
        $this->assertEquals('late', $attendance->status);

        $this->actingAs($hrAdmin)
            ->put(route('hr.attendance.update', $attendance->id), [
                'check_in' => '07:00',
                'check_out' => '13:30',
                'status' => 'present',
                'late_minutes' => 0,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'status' => 'present',
            'late_minutes' => 0,
        ]);
    }
}
