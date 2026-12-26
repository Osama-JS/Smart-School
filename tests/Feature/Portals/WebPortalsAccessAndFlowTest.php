<?php

namespace Tests\Feature\Portals;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Student;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WebPortalsAccessAndFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, string $roleName, string $name = 'User'): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => false, 'access_type' => 'both']
        );

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $name,
            'username' => 'wp_' . uniqid(),
            'email' => 'wp_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_student_web_portal_pages_and_personal_tasks_crud(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $studentUser = $this->makeUser($branch, 'طالب', 'طالب الويب');
        Student::create(['user_id' => $studentUser->id]);

        $this->actingAs($studentUser);

        foreach ([
            'student.dashboard',
            'student.timetable',
            'student.attendance',
            'student.grades',
            'student.study-plans',
            'student.records',
            'student.tasks',
            'student.discipline',
            'student.achievements',
            'student.library',
            'student.finance',
            'student.transport',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }

        // Personal Task CRUD
        $this->post(route('student.tasks.store'), [
            'title' => 'مراجعة الرياضيات',
            'description' => 'حل التمارين 1-5',
            'due_date' => now()->addDays(2)->toDateString(),
            'priority' => 'high',
        ])->assertRedirect();

        $task = Task::where('title', 'مراجعة الرياضيات')->firstOrFail();

        $this->put(route('student.tasks.update-status', $task->id), [
            'status' => 'completed',
        ])->assertRedirect();
        $this->assertEquals('completed', $task->fresh()->status);

        $this->delete(route('student.tasks.destroy', $task->id))->assertRedirect();
        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_parent_web_portal_pages_and_role_restriction(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $studentUser = $this->makeUser($branch, 'طالب', 'الابن');
        $student = Student::create(['user_id' => $studentUser->id]);

        $parent = $this->makeUser($branch, 'ولي أمر', 'ولي الأمر');
        $parent->children()->attach($student->id);

        $this->actingAs($parent);

        foreach ([
            'parent.dashboard',
            'parent.timetable',
            'parent.attendance',
            'parent.exam-schedule',
            'parent.tasks',
            'parent.discipline',
            'parent.grades',
            'parent.achievements',
            'parent.library',
            'parent.finance',
            'parent.transport',
            'parent.clinic',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }

        // Teacher cannot access Student or Parent portals
        $teacher = $this->makeUser($branch, 'معلم', 'معلم');
        $this->actingAs($teacher)->get(route('parent.dashboard'))->assertForbidden();
        $this->actingAs($teacher)->get(route('student.dashboard'))->assertForbidden();
    }

    public function test_teacher_web_portal_class_attendances_page(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $teacher = $this->makeUser($branch, 'معلم', 'معلم الويب');

        $this->actingAs($teacher)
            ->get(route('teacher.class-attendances.index'))
            ->assertOk();
    }
}
