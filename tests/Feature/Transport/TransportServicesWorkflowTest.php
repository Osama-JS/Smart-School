<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Models\TransportZone;
use App\Models\User;
use App\Services\Transport\TransportSubscriptionService;
use App\Services\Transport\TransportTripService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TransportServicesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $actor;
    private TransportZone $zone;
    private TransportVehicle $vehicle;
    private TransportRoute $routeA;
    private TransportRoute $routeB;
    private TransportStop $stopA1;
    private TransportStop $stopB1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['name' => 'فرع الاختبار', 'is_active' => true]);
        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $role = Role::firstOrCreate(['name' => 'مشرف نقل']);
        $this->actor = User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => 'مشرف النقل',
            'username' => 'sup_' . uniqid(),
            'email' => 'sup_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->zone = TransportZone::create([
            'branch_id' => $this->branch->id,
            'name' => 'المنطقة الشمالية',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ]);

        $this->vehicle = TransportVehicle::create([
            'branch_id' => $this->branch->id,
            'bus_number' => 'BUS-01',
            'plate_number' => 'PLT-01',
            'capacity' => 1,
            'status' => TransportVehicle::STATUS_ACTIVE,
        ]);

        $this->routeA = TransportRoute::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'transport_zone_id' => $this->zone->id,
            'vehicle_id' => $this->vehicle->id,
            'name' => 'مسار أ',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        $this->routeB = TransportRoute::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'transport_zone_id' => $this->zone->id,
            'name' => 'مسار ب',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        $this->stopA1 = TransportStop::create(['route_id' => $this->routeA->id, 'name' => 'محطة أ1', 'sort_order' => 1]);
        $this->stopB1 = TransportStop::create(['route_id' => $this->routeB->id, 'name' => 'محطة ب1', 'sort_order' => 1]);
    }

    private function makeStudent(): Student
    {
        $role = Role::firstOrCreate(['name' => 'طالب']);
        $user = User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => 'طالب ' . uniqid(),
            'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        return Student::create(['user_id' => $user->id, 'transport_subscription' => false]);
    }

    public function test_subscription_service_enforces_capacity_duplicates_and_syncs_flag(): void
    {
        $service = app(TransportSubscriptionService::class);
        $student1 = $this->makeStudent();
        $student2 = $this->makeStudent();

        $sub1 = $service->createSubscription([
            'student_id' => $student1->id,
            'route_id' => $this->routeA->id,
            'pickup_stop_id' => $this->stopA1->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
        ], $this->actor->id);

        $this->assertTrue((bool) $student1->fresh()->transport_subscription);
        $this->assertSame('2000.00', $sub1->agreed_fee);

        // Duplicate active subscription for same year rejected
        try {
            $service->createSubscription([
                'student_id' => $student1->id,
                'route_id' => $this->routeB->id,
            ], $this->actor->id);
            $this->fail('Expected ValidationException for duplicate active subscription.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Capacity overflow on routeA (capacity=1) rejected
        try {
            $service->createSubscription([
                'student_id' => $student2->id,
                'route_id' => $this->routeA->id,
            ], $this->actor->id);
            $this->fail('Expected ValidationException for route capacity overflow.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Transfer to routeB frees capacity on routeA
        $service->transferRoute($sub1, $this->routeB->id, $this->stopB1->id, $this->stopB1->id, '5');
        $this->assertSame($this->routeB->id, $sub1->fresh()->route_id);

        // Suspend and cancel sync flag back to false
        $service->suspendSubscription($sub1, 'إجازة مؤقتة');
        $this->assertFalse((bool) $student1->fresh()->transport_subscription);

        $service->cancelSubscription($sub1, $this->actor->id, 'إلغاء نهائي');
        $this->assertSame(StudentTransportSubscription::STATUS_CANCELLED, $sub1->fresh()->status);
        $this->assertFalse((bool) $student1->fresh()->transport_subscription);
    }

    public function test_trip_service_generates_scans_qr_and_enforces_bus_clearance(): void
    {
        $subService = app(TransportSubscriptionService::class);
        $tripService = app(TransportTripService::class);

        $studentPickupOnly = $this->makeStudent();
        $subService->createSubscription([
            'student_id' => $studentPickupOnly->id,
            'route_id' => $this->routeB->id,
            'pickup_stop_id' => $this->stopB1->id,
            'direction' => StudentTransportSubscription::DIRECTION_PICKUP_ONLY,
        ], $this->actor->id);

        $trips = $tripService->generateDailyTrips($this->branch->id, $this->year->id, '2026-10-01', null, $this->actor->id);
        $morningTrip = $trips->first(fn (TransportTrip $t) => $t->route_id === $this->routeB->id && $t->period === TransportTrip::PERIOD_MORNING);
        $eveningTrip = $trips->first(fn (TransportTrip $t) => $t->route_id === $this->routeB->id && $t->period === TransportTrip::PERIOD_EVENING);

        $this->assertNotNull($morningTrip);
        $this->assertNotNull($eveningTrip);
        $this->assertCount(1, $morningTrip->attendances);
        $this->assertCount(0, $eveningTrip->attendances);

        $tripService->startTrip($morningTrip);
        $this->assertSame(TransportTrip::STATUS_IN_PROGRESS, $morningTrip->fresh()->status);

        // First QR scan -> boarded
        $att = $tripService->recordQrScan($morningTrip, "TRANSPORT:STU:{$studentPickupOnly->id}", $this->actor->id);
        $this->assertSame(TransportTripAttendance::STATUS_BOARDED, $att->status);

        // Completing while boarded MUST fail
        try {
            $tripService->completeTrip($morningTrip, true);
            $this->fail('Expected ValidationException when completing trip with boarded student.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Second QR scan -> dropped_off
        $att = $tripService->recordQrScan($morningTrip, "TRANSPORT:STU:{$studentPickupOnly->id}", $this->actor->id);
        $this->assertSame(TransportTripAttendance::STATUS_DROPPED_OFF, $att->status);

        // Now completion succeeds
        $completed = $tripService->completeTrip($morningTrip, true);
        $this->assertSame(TransportTrip::STATUS_COMPLETED, $completed->status);
        $this->assertTrue($completed->all_students_cleared);
    }
}
