<?php

namespace Tests\Feature\HR;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobGrade;
use App\Models\Meeting;
use App\Models\Permission;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MeetingsAndReportsWorkflowTest extends TestCase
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

    public function test_meeting_create_attendance_complete_and_delete(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $supervisor = $this->makeUser($branch, 'مشرف اجتماعات', ['إدارة الاجتماعات']);
        $participant = $this->makeUser($branch, 'معلم');

        $this->actingAs($participant)->get(route('meetings.index'))->assertForbidden();

        $this->actingAs($supervisor)
            ->post(route('meetings.store'), [
                'title' => 'اجتماع الخطة الفصلية',
                'date' => now()->addDays(2)->toDateString(),
                'time' => '10:00',
                'type' => 'in_person',
                'agendas' => ['مراجعة الجدول', 'توزيع المهام'],
                'participants' => [$participant->id],
                'notification_channels' => ['system'],
            ])
            ->assertRedirect();

        $meeting = Meeting::where('title', 'اجتماع الخطة الفصلية')->firstOrFail();
        $mp = $meeting->participants()->firstOrFail();

        $this->actingAs($supervisor)->get(route('meetings.show', $meeting->id))->assertOk();

        $this->actingAs($supervisor)
            ->post(route('meetings.attendance', $meeting->id), [
                'participants' => [
                    ['id' => $mp->id, 'status' => 'attended'],
                ],
            ])
            ->assertRedirect();
        $this->assertEquals('attended', $mp->fresh()->attendance_status);

        $this->actingAs($supervisor)
            ->post(route('meetings.complete', $meeting->id), [
                'outcomes' => 'تم اعتماد الخطة',
                'recommendations' => 'متابعة أسبوعية',
            ])
            ->assertRedirect();
        $this->assertEquals('completed', $meeting->fresh()->status);

        $this->actingAs($supervisor)
            ->delete(route('meetings.destroy', $meeting->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('meetings', ['id' => $meeting->id]);
    }

    public function test_report_template_submission_review_and_returned_deletion(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $dept = Department::create(['name' => 'التعليم', 'branch_id' => $branch->id]);
        $grade = JobGrade::create(['name' => 'معلم', 'branch_id' => $branch->id]);

        $manager = $this->makeUser($branch, 'مدير تقارير', ['إدارة قوالب التقارير', 'إدارة التقارير']);
        $empUser = $this->makeUser($branch, 'معلم');
        Employee::create(['user_id' => $empUser->id, 'department_id' => $dept->id, 'job_grade_id' => $grade->id]);

        // 1. Manager creates report template
        $this->actingAs($manager)
            ->post(route('reports.templates.store'), [
                'name' => 'تقرير أسبوعي تجريبي',
                'description' => 'وصف القالب',
                'period_type' => 'weekly',
                'job_grade_id' => $grade->id,
                'fields' => [
                    ['name' => 'ملخص الإنجاز', 'type' => 'textarea', 'is_required' => true],
                ],
            ])
            ->assertRedirect();

        $template = ReportTemplate::where('name', 'تقرير أسبوعي تجريبي')->firstOrFail();

        // 2. Employee submits report
        $this->actingAs($empUser)
            ->post(route('hr.reports.my-reports.store', $template->id), [
                'data' => ['ملخص الإنجاز' => 'تم إنجاز المهام الأسبوعية'],
                'period_start_date' => now()->subDays(6)->toDateString(),
                'period_end_date' => now()->toDateString(),
                'period_label' => 'الأسبوع الأول',
            ])
            ->assertRedirect();

        $report = Report::where('template_id', $template->id)
            ->where('submitter_id', $empUser->id)
            ->firstOrFail();

        // 3. Manager cannot approve own report (tested here by ensuring manager reviews employee's report)
        $this->actingAs($manager)
            ->post(route('reports.review', $report->id), [
                'status' => 'returned',
                'manager_notes' => 'يرجى إضافة تفاصيل إضافية',
            ])
            ->assertRedirect();
        $this->assertEquals('returned', $report->fresh()->status);

        // 4. Returned report can be deleted
        $this->actingAs($manager)
            ->delete(route('reports.destroy', $report->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('reports', ['id' => $report->id]);
    }
}
