<?php

namespace Tests\Feature\HR;

use App\Models\AppraisalCycle;
use App\Models\AppraisalTemplate;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\JobGrade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmployeeAppraisalWorkflowTest extends TestCase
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

    public function test_appraisal_management_routes_require_permission(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $hrAdmin = $this->makeUser($branch, 'مدير موارد بشرية', ['إدارة التقييمات الإدارية']);
        $teacher = $this->makeUser($branch, 'معلم');

        $this->actingAs($hrAdmin)->get(route('hr.appraisals.templates.index'))->assertOk();
        $this->actingAs($hrAdmin)->get(route('hr.appraisals.cycles.index'))->assertOk();

        $this->actingAs($teacher)->get(route('hr.appraisals.templates.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('hr.appraisals.cycles.index'))->assertForbidden();
    }

    public function test_full_appraisal_lifecycle_self_manager_goals_and_hr_approval(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);
        $grade = JobGrade::create(['name' => 'معلم', 'branch_id' => $branch->id]);

        $hrAdmin = $this->makeUser($branch, 'مدير موارد بشرية', ['إدارة التقييمات الإدارية']);
        $managerUser = $this->makeUser($branch, 'مشرف');
        $employeeUser = $this->makeUser($branch, 'معلم');

        $manager = Employee::create([
            'user_id' => $managerUser->id,
            'department_id' => $dept->id,
            'job_grade_id' => $grade->id,
        ]);
        $employee = Employee::create([
            'user_id' => $employeeUser->id,
            'department_id' => $dept->id,
            'job_grade_id' => $grade->id,
            'manager_id' => $manager->id,
        ]);

        // 1. HR creates template with KPIs
        $this->actingAs($hrAdmin)
            ->post(route('hr.appraisals.templates.store'), [
                'title' => 'قالب تقييم المعلمين',
                'job_grade_id' => $grade->id,
                'description' => 'نموذج اختباري',
                'is_active' => true,
                'kpis' => [
                    ['name' => 'الالتزام بالحضور', 'weight' => 50, 'max_score' => 5],
                    ['name' => 'جودة التدريس', 'weight' => 50, 'max_score' => 5],
                ],
            ])
            ->assertRedirect();

        $template = AppraisalTemplate::where('title', 'قالب تقييم المعلمين')->firstOrFail();
        $this->assertCount(2, $template->kpis);

        // 2. HR creates active cycle
        $this->actingAs($hrAdmin)
            ->post(route('hr.appraisals.cycles.store'), [
                'title' => 'دورة الفصل الأول',
                'type' => 'semi-annual',
                'requires_self_appraisal' => true,
                'start_date' => now()->subDays(5)->toDateString(),
                'end_date' => now()->addDays(25)->toDateString(),
                'status' => 'active',
            ])
            ->assertRedirect();

        $cycle = AppraisalCycle::where('title', 'دورة الفصل الأول')->firstOrFail();

        // 3. Employee starts self appraisal
        $this->actingAs($employeeUser)
            ->post(route('hr.appraisals.store'), ['cycle_id' => $cycle->id])
            ->assertRedirect();

        $appraisal = EmployeeAppraisal::where('cycle_id', $cycle->id)
            ->where('employee_id', $employee->id)
            ->firstOrFail();
        $appraisal->load('scores');
        $this->assertEquals('pending_self', $appraisal->status);
        $this->assertCount(2, $appraisal->scores);

        // 4. Employee submits self evaluation
        $this->actingAs($employeeUser)
            ->post(route('hr.appraisals.submit-self', $appraisal->id), [
                'scores' => $appraisal->scores->map(fn ($s) => [
                    'id' => $s->id,
                    'self_score' => 4,
                    'self_note' => 'أداء جيد',
                ])->all(),
                'self_comments' => 'ملخص التقييم الذاتي',
            ])
            ->assertRedirect();

        $appraisal->refresh();
        $this->assertEquals('pending_manager', $appraisal->status);

        // 5. Manager submits manager evaluation
        $this->actingAs($managerUser)
            ->post(route('hr.appraisals.submit-manager', $appraisal->id), [
                'scores' => $appraisal->scores->map(fn ($s) => [
                    'id' => $s->id,
                    'manager_score' => 4.5,
                    'manager_note' => 'ممتاز',
                ])->all(),
                'manager_comments' => 'أداء متميز',
            ])
            ->assertRedirect();

        // 6. Add, update, and delete a goal on first score
        $firstScore = $appraisal->scores->first();
        $this->actingAs($managerUser)
            ->post(route('hr.appraisals.goals.store', [$appraisal->id, $firstScore->id]), [
                'title' => 'تطوير مهارات التعليم النشط',
                'description' => 'حضور ورشة تدريبية',
            ])
            ->assertRedirect();

        $goal = $firstScore->goals()->firstOrFail();
        $this->actingAs($managerUser)
            ->put(route('hr.appraisals.goals.progress', [$appraisal->id, $goal->id]), [
                'progress' => 100,
            ])
            ->assertRedirect();
        $this->assertEquals('completed', $goal->fresh()->status);

        $this->actingAs($managerUser)
            ->delete(route('hr.appraisals.goals.destroy', [$appraisal->id, $goal->id]))
            ->assertRedirect();
        $this->assertDatabaseMissing('appraisal_goals', ['id' => $goal->id]);

        // 7. HR final approval
        $this->actingAs($hrAdmin)
            ->post(route('hr.appraisals.approve-hr', $appraisal->id))
            ->assertRedirect();

        $this->assertEquals('approved', $appraisal->fresh()->status);
    }
}
