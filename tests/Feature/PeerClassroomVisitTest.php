<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassroomVisit;
use App\Models\Division;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PeerClassroomVisitTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        Storage::fake('public');

        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $section = Section::create(['name' => 'القسم الثانوي', 'branch_id' => $branch->id]);
        $grade = Grade::create(['name' => 'الأول الثانوي', 'section_id' => $section->id, 'branch_id' => $branch->id]);
        $division = Division::create(['name' => 'أ', 'grade_id' => $grade->id, 'branch_id' => $branch->id]);

        $adminRole = Role::create(['name' => 'مدير النظام', 'is_system_role' => true, 'access_type' => 'web']);
        foreach ([
            'إدارة الزيارات الصفية',
            'عرض الزيارات الصفية',
            'إضافة زيارة صفية',
            'تعديل زيارة صفية',
            'حذف زيارة صفية',
            'اعتماد زيارة صفية',
        ] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'academic']);
            $adminRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $teacherRole = Role::create(['name' => 'معلم', 'is_system_role' => false, 'access_type' => 'web']);
        $teacherPerm = Permission::firstOrCreate(['name' => 'عرض زياراتي الصفية'], ['module' => 'teacher']);
        $teacherRole->permissions()->syncWithoutDetaching([$teacherPerm->id]);

        $supervisor = User::create([
            'branch_id' => $branch->id,
            'role_id' => $adminRole->id,
            'name' => 'الموجه التربوي',
            'username' => 'sup_' . uniqid(),
            'email' => 'sup_' . uniqid() . '@gmail.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $hostTeacher = User::create([
            'branch_id' => $branch->id,
            'role_id' => $teacherRole->id,
            'name' => 'المعلم المستضاف',
            'username' => 'host_' . uniqid(),
            'email' => 'host_' . uniqid() . '@gmail.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $visitingTeacher = User::create([
            'branch_id' => $branch->id,
            'role_id' => $teacherRole->id,
            'name' => 'المعلم الزائر',
            'username' => 'visitor_' . uniqid(),
            'email' => 'visitor_' . uniqid() . '@gmail.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        return compact('branch', 'grade', 'division', 'supervisor', 'hostTeacher', 'visitingTeacher');
    }

    public function test_peer_visit_can_be_created_with_distinct_host_and_visiting_teachers(): void
    {
        $ctx = $this->seedContext();
        $fakeSignature = 'data:image/png;base64,' . base64_encode('fake-png');

        $response = $this->actingAs($ctx['supervisor'])->post(route('academic.classroom-visits.store'), [
            'teacher_id' => $ctx['hostTeacher']->id,
            'visiting_teacher_id' => $ctx['visitingTeacher']->id,
            'grade_id' => $ctx['grade']->id,
            'division_id' => $ctx['division']->id,
            'visit_date' => '2026-12-08',
            'visit_type' => 'تبادلية',
            'discussed_points' => 'تبادل الخبرات التدريسية',
            'supervisor_signature' => $fakeSignature,
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('classroom_visits', [
            'teacher_id' => $ctx['hostTeacher']->id,
            'visiting_teacher_id' => $ctx['visitingTeacher']->id,
            'visit_type' => 'تبادلية',
        ]);
    }

    public function test_peer_visit_requires_visiting_teacher_different_from_host_teacher(): void
    {
        $ctx = $this->seedContext();

        $missing = $this->actingAs($ctx['supervisor'])->post(route('academic.classroom-visits.store'), [
            'teacher_id' => $ctx['hostTeacher']->id,
            'grade_id' => $ctx['grade']->id,
            'division_id' => $ctx['division']->id,
            'visit_date' => '2026-12-08',
            'visit_type' => 'تبادلية',
        ]);
        $missing->assertSessionHasErrors('visiting_teacher_id');

        $same = $this->actingAs($ctx['supervisor'])->post(route('academic.classroom-visits.store'), [
            'teacher_id' => $ctx['hostTeacher']->id,
            'visiting_teacher_id' => $ctx['hostTeacher']->id,
            'grade_id' => $ctx['grade']->id,
            'division_id' => $ctx['division']->id,
            'visit_date' => '2026-12-08',
            'visit_type' => 'تبادلية',
        ]);
        $same->assertSessionHasErrors('visiting_teacher_id');
    }

    public function test_peer_visit_requires_host_visiting_teacher_and_supervisor_signatures_before_approval(): void
    {
        $ctx = $this->seedContext();
        $fakeSignature = 'data:image/png;base64,' . base64_encode('fake-png');

        $visit = ClassroomVisit::create([
            'branch_id' => $ctx['branch']->id,
            'supervisor_id' => $ctx['supervisor']->id,
            'teacher_id' => $ctx['hostTeacher']->id,
            'visiting_teacher_id' => $ctx['visitingTeacher']->id,
            'grade_id' => $ctx['grade']->id,
            'division_id' => $ctx['division']->id,
            'visit_date' => '2026-12-08',
            'visit_type' => 'تبادلية',
        ]);

        // 1. Both host and visiting teachers see the visit
        $this->actingAs($ctx['hostTeacher'])->get(route('teacher.my-classroom-visits'))->assertOk();
        $this->actingAs($ctx['visitingTeacher'])->get(route('teacher.my-classroom-visits'))->assertOk();

        // 2. Host teacher signs via teacher portal
        $this->actingAs($ctx['hostTeacher'])->post(route('teacher.my-classroom-visits.sign', $visit->id), [
            'teacher_signature' => $fakeSignature,
        ])->assertSessionHas('success');
        $this->assertNotNull($visit->fresh()->teacher_signature);

        // 3. Approval fails before visiting teacher signs
        $this->actingAs($ctx['supervisor'])->post(route('academic.classroom-visits.approve', $visit->id), [
            'score' => 95,
        ])->assertSessionHas('error');
        $this->assertFalse($visit->fresh()->is_approved);

        // 4. Visiting teacher signs via teacher portal
        $this->actingAs($ctx['visitingTeacher'])->post(route('teacher.my-classroom-visits.sign', $visit->id), [
            'teacher_signature' => $fakeSignature,
        ])->assertSessionHas('success');
        $this->assertNotNull($visit->fresh()->visiting_teacher_signature);

        // 5. Approval fails before supervisor signs
        $this->actingAs($ctx['supervisor'])->post(route('academic.classroom-visits.approve', $visit->id), [
            'score' => 95,
        ])->assertSessionHas('error');
        $this->assertFalse($visit->fresh()->is_approved);

        // 6. Add supervisor signature and approve
        $visit->update(['supervisor_signature' => 'signatures/visits_supervisor_test.png']);

        $this->actingAs($ctx['supervisor'])->post(route('academic.classroom-visits.approve', $visit->id), [
            'score' => 95,
        ])->assertSessionHas('success');

        $visit->refresh();
        $this->assertTrue($visit->is_approved);
        $this->assertSame(95.0, (float) $visit->score);
    }

    public function test_classroom_visits_index_supports_peer_summary_tab_and_aggregation(): void
    {
        $ctx = $this->seedContext();

        ClassroomVisit::create([
            'branch_id' => $ctx['branch']->id,
            'supervisor_id' => $ctx['supervisor']->id,
            'teacher_id' => $ctx['hostTeacher']->id,
            'visiting_teacher_id' => $ctx['visitingTeacher']->id,
            'grade_id' => $ctx['grade']->id,
            'division_id' => $ctx['division']->id,
            'visit_date' => '2026-12-08',
            'visit_type' => 'تبادلية',
        ]);

        ClassroomVisit::create([
            'branch_id' => $ctx['branch']->id,
            'supervisor_id' => $ctx['supervisor']->id,
            'teacher_id' => $ctx['hostTeacher']->id,
            'visiting_teacher_id' => $ctx['visitingTeacher']->id,
            'grade_id' => $ctx['grade']->id,
            'division_id' => $ctx['division']->id,
            'visit_date' => '2026-12-09',
            'visit_type' => 'تبادلية',
        ]);

        $response = $this->actingAs($ctx['supervisor'])->get(route('academic.classroom-visits', ['tab' => 'peer_summary']));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Academic/ClassroomVisits/Index')
            ->where('activeTab', 'peer_summary')
            ->has('peerVisitSummary', 1)
            ->where('peerVisitSummary.0.visits_count', 2)
            ->where('peerVisitSummary.0.teacher_id', $ctx['hostTeacher']->id)
            ->where('peerVisitSummary.0.visiting_teacher_id', $ctx['visitingTeacher']->id)
        );
    }
}
