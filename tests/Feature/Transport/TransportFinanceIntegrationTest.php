<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportZone;
use App\Models\User;
use App\Services\Finance\StudentBillingService;
use App\Services\Transport\TransportSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportFinanceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_transport_subscription_toggles_transport_fee_structure_eligibility(): void
    {
        $branch = Branch::create(['name' => 'فرع التكامل', 'is_active' => true]);
        $year = AcademicYear::create([
            'branch_id' => $branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['branch_id' => $branch->id, 'section_id' => $section->id, 'name' => 'أول']);
        $division = Division::create([
            'branch_id' => $branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $year->id,
            'name' => 'أ',
        ]);

        $roleSup = Role::firstOrCreate(['name' => 'مشرف نقل']);
        $roleStu = Role::firstOrCreate(['name' => 'طالب']);

        $actor = User::create([
            'branch_id' => $branch->id,
            'role_id' => $roleSup->id,
            'name' => 'مشرف',
            'username' => 'sup_' . uniqid(),
            'email' => 'sup_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $studentUser = User::create([
            'branch_id' => $branch->id,
            'role_id' => $roleStu->id,
            'name' => 'طالب',
            'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $feeType = FeeType::create([
            'branch_id' => $branch->id,
            'name' => 'النقل المدرسي',
            'code' => 'TRANSPORT',
            'category' => FeeType::CATEGORY_TRANSPORT,
            'billing_frequency' => FeeType::FREQ_ANNUAL,
            'student_scope' => FeeType::SCOPE_TRANSPORT_ONLY,
            'is_mandatory' => false,
            'is_active' => true,
        ]);

        $feeStructure = FeeStructure::create([
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'fee_type_id' => $feeType->id,
            'section_id' => $section->id,
            'grade_id' => $grade->id,
            'amount' => 2500.00,
            'applies_only_to_transport_subscribers' => true,
            'is_active' => true,
        ]);

        $zone = TransportZone::create([
            'branch_id' => $branch->id,
            'name' => 'المنطقة الوسطى',
            'round_trip_fee' => 2500,
            'one_way_fee' => 1500,
            'is_active' => true,
        ]);

        $route = TransportRoute::create([
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'transport_zone_id' => $zone->id,
            'name' => 'مسار الوسط',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        $billing = app(StudentBillingService::class);
        $transport = app(TransportSubscriptionService::class);

        // 1. Before subscription -> excluded
        $before = $billing->calculateApplicableStructures($student->fresh(), $enrollment, $branch->id, $year->id);
        $this->assertFalse($before->contains('id', $feeStructure->id));

        // 2. After active subscription -> included
        $sub = $transport->createSubscription([
            'student_id' => $student->id,
            'route_id' => $route->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
        ], $actor->id);
        $afterSub = $billing->calculateApplicableStructures($student->fresh(), $enrollment, $branch->id, $year->id);
        $this->assertTrue($afterSub->contains('id', $feeStructure->id));

        // 3. After suspension -> excluded
        $transport->suspendSubscription($sub, 'إجازة');
        $afterSuspend = $billing->calculateApplicableStructures($student->fresh(), $enrollment, $branch->id, $year->id);
        $this->assertFalse($afterSuspend->contains('id', $feeStructure->id));

        // 4. Reactivate then cancel -> excluded
        $transport->updateSubscription($sub, ['status' => StudentTransportSubscription::STATUS_ACTIVE]);
        $this->assertTrue(
            $billing->calculateApplicableStructures($student->fresh(), $enrollment, $branch->id, $year->id)
                ->contains('id', $feeStructure->id)
        );

        $transport->cancelSubscription($sub, $actor->id, 'إلغاء');
        $afterCancel = $billing->calculateApplicableStructures($student->fresh(), $enrollment, $branch->id, $year->id);
        $this->assertFalse($afterCancel->contains('id', $feeStructure->id));
    }
}
