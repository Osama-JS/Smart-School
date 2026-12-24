<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportStop;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Transport\TransportTripService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TransportTripAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private User $actor;
    private TransportRoute $route;
    private TransportStop $stop1;
    private TransportStop $stop2;
    private TransportVehicle $busA1;
    private TransportVehicle $busA2;
    private TransportVehicle $busB;
    private TransportStaff $driverA1;
    private TransportStaff $driverA2;
    private TransportStaff $driverB;
    private TransportStaff $attendantA1;
    private TransportStaff $attendantA2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);

        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->actor = $this->makeUser('مشرف نقل', $this->branchA);

        $this->busA1 = TransportVehicle::create([
            'branch_id' => $this->branchA->id, 'bus_number' => 'A-01', 'plate_number' => 'PA-01', 'capacity' => 30, 'status' => TransportVehicle::STATUS_ACTIVE,
        ]);
        $this->busA2 = TransportVehicle::create([
            'branch_id' => $this->branchA->id, 'bus_number' => 'A-02', 'plate_number' => 'PA-02', 'capacity' => 25, 'status' => TransportVehicle::STATUS_ACTIVE,
        ]);
        $this->busB = TransportVehicle::create([
            'branch_id' => $this->branchB->id, 'bus_number' => 'B-01', 'plate_number' => 'PB-01', 'capacity' => 30, 'status' => TransportVehicle::STATUS_ACTIVE,
        ]);

        $this->driverA1 = $this->makeStaff($this->branchA, TransportStaff::ROLE_DRIVER);
        $this->driverA2 = $this->makeStaff($this->branchA, TransportStaff::ROLE_DRIVER);
        $this->driverB = $this->makeStaff($this->branchB, TransportStaff::ROLE_DRIVER);
        $this->attendantA1 = $this->makeStaff($this->branchA, TransportStaff::ROLE_ATTENDANT);
        $this->attendantA2 = $this->makeStaff($this->branchA, TransportStaff::ROLE_ATTENDANT);

        $this->route = TransportRoute::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'name' => 'مسار التجربة',
            'code' => 'R-T1',
            'route_type' => TransportRoute::TYPE_BOTH,
            'vehicle_id' => $this->busA1->id,
            'driver_id' => $this->driverA1->id,
            'attendant_id' => $this->attendantA1->id,
            'is_active' => true,
        ]);

        $this->stop1 = TransportStop::create(['route_id' => $this->route->id, 'name' => 'محطة 1', 'sort_order' => 1, 'is_active' => true]);
        $this->stop2 = TransportStop::create(['route_id' => $this->route->id, 'name' => 'محطة 2', 'sort_order' => 2, 'is_active' => true]);
    }

    private function makeUser(string $roleName, Branch $branch): User
    {
        return User::create([
            'branch_id' => $branch->id,
            'role_id' => Role::firstOrCreate(['name' => $roleName])->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function makeStaff(Branch $branch, string $roleType): TransportStaff
    {
        $roleName = $roleType === TransportStaff::ROLE_DRIVER ? 'سائق' : 'مشرف حافلة';
        $emp = Employee::create(['user_id' => $this->makeUser($roleName, $branch)->id, 'hire_date' => '2026-09-01']);

        return TransportStaff::create([
            'branch_id' => $branch->id,
            'employee_id' => $emp->id,
            'role_type' => $roleType,
            'license_number' => $roleType === TransportStaff::ROLE_DRIVER ? 'LIC-' . uniqid() : null,
            'license_expiry_date' => $roleType === TransportStaff::ROLE_DRIVER ? '2027-12-31' : null,
            'is_active' => true,
        ]);
    }

    private function makeStudent(Branch $branch): Student
    {
        return Student::create(['user_id' => $this->makeUser('طالب', $branch)->id, 'transport_subscription' => true]);
    }

    public function test_blocks_attendance_and_completion_on_scheduled_trip_and_unregistered_student(): void
    {
        $svc = app(TransportTripService::class);
        $stuIn = $this->makeStudent($this->branchA);
        $stuOut = $this->makeStudent($this->branchA);

        StudentTransportSubscription::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'student_id' => $stuIn->id,
            'route_id' => $this->route->id,
            'pickup_stop_id' => $this->stop1->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            'status' => StudentTransportSubscription::STATUS_ACTIVE,
        ]);

        $trips = $svc->generateDailyTrips($this->branchA->id, $this->yearA->id, '2026-10-10', TransportTrip::PERIOD_MORNING, $this->actor->id);
        $trip = $trips->first();
        $this->assertSame(TransportTrip::STATUS_SCHEDULED, $trip->status);

        // Attendance on scheduled trip rejected
        try {
            $svc->recordAttendance($trip, $stuIn->id, TransportTripAttendance::STATUS_BOARDED, $this->actor->id);
            $this->fail('Expected ValidationException when recording attendance on scheduled trip.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('trip', $e->errors());
        }

        // Complete on scheduled trip rejected
        try {
            $svc->completeTrip($trip, true);
            $this->fail('Expected ValidationException when completing scheduled trip.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('trip', $e->errors());
        }

        // Start trip then reject unregistered student
        $trip = $svc->startTrip($trip);
        try {
            $svc->recordAttendance($trip, $stuOut->id, TransportTripAttendance::STATUS_BOARDED, $this->actor->id);
            $this->fail('Expected ValidationException for unregistered student.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('student_id', $e->errors());
        }
    }

    public function test_generate_honors_subscription_dates_and_skips_completed_trips(): void
    {
        $svc = app(TransportTripService::class);
        $stuActive = $this->makeStudent($this->branchA);
        $stuFuture = $this->makeStudent($this->branchA);
        $stuExpired = $this->makeStudent($this->branchA);

        StudentTransportSubscription::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'student_id' => $stuActive->id, 'route_id' => $this->route->id, 'pickup_stop_id' => $this->stop1->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP, 'status' => StudentTransportSubscription::STATUS_ACTIVE,
            'start_date' => '2026-10-01', 'end_date' => '2026-10-31',
        ]);
        StudentTransportSubscription::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'student_id' => $stuFuture->id, 'route_id' => $this->route->id, 'pickup_stop_id' => $this->stop2->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP, 'status' => StudentTransportSubscription::STATUS_ACTIVE,
            'start_date' => '2026-11-01',
        ]);
        StudentTransportSubscription::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'student_id' => $stuExpired->id, 'route_id' => $this->route->id, 'pickup_stop_id' => $this->stop2->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP, 'status' => StudentTransportSubscription::STATUS_ACTIVE,
            'end_date' => '2026-10-05',
        ]);

        $trip = $svc->generateDailyTrips($this->branchA->id, $this->yearA->id, '2026-10-10', TransportTrip::PERIOD_MORNING, $this->actor->id)->first();
        $ids = $trip->attendances()->pluck('student_id')->all();
        $this->assertSame([$stuActive->id], $ids);

        // Complete trip and add a late valid subscription; regenerating must NOT mutate the completed trip
        $trip = $svc->startTrip($trip);
        $trip = $svc->completeTrip($trip, true);

        $stuLate = $this->makeStudent($this->branchA);
        StudentTransportSubscription::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'student_id' => $stuLate->id, 'route_id' => $this->route->id, 'pickup_stop_id' => $this->stop2->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP, 'status' => StudentTransportSubscription::STATUS_ACTIVE,
        ]);

        $regen = $svc->generateDailyTrips($this->branchA->id, $this->yearA->id, '2026-10-10', TransportTrip::PERIOD_MORNING, $this->actor->id);
        $this->assertCount(0, $regen);
        $this->assertSame([$stuActive->id], $trip->fresh()->attendances()->pluck('student_id')->all());
    }

    public function test_drop_all_boarded_and_reassign_resources_rules(): void
    {
        $svc = app(TransportTripService::class);
        $s1 = $this->makeStudent($this->branchA);
        $s2 = $this->makeStudent($this->branchA);
        $s3 = $this->makeStudent($this->branchA);

        foreach ([$s1, $s2, $s3] as $s) {
            StudentTransportSubscription::create([
                'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
                'student_id' => $s->id, 'route_id' => $this->route->id, 'pickup_stop_id' => $this->stop1->id,
                'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP, 'status' => StudentTransportSubscription::STATUS_ACTIVE,
            ]);
        }

        $trip = $svc->generateDailyTrips($this->branchA->id, $this->yearA->id, '2026-10-11', TransportTrip::PERIOD_MORNING, $this->actor->id)->first();

        // Cross-branch reassignment rejected
        try {
            $svc->reassignResources($trip, ['vehicle_id' => $this->busB->id]);
            $this->fail('Expected ValidationException for cross-branch vehicle.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('vehicle_id', $e->errors());
        }

        try {
            $svc->reassignResources($trip, ['driver_id' => $this->driverB->id]);
            $this->fail('Expected ValidationException for cross-branch driver.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('driver_id', $e->errors());
        }

        // Valid reassignment affects trip only, NOT route
        $trip = $svc->reassignResources($trip, [
            'vehicle_id' => $this->busA2->id,
            'driver_id' => $this->driverA2->id,
            'attendant_id' => $this->attendantA2->id,
            'notes' => 'تبديل مؤقت',
        ]);
        $this->assertSame($this->busA2->id, $trip->vehicle_id);
        $this->assertSame($this->driverA2->id, $trip->driver_id);
        $this->assertSame($this->attendantA2->id, $trip->attendant_id);
        $this->assertSame($this->busA1->id, $this->route->fresh()->vehicle_id);

        // Start, board 2, mark 1 absent, then bulk drop-off
        $trip = $svc->startTrip($trip);
        $svc->recordAttendance($trip, $s1->id, TransportTripAttendance::STATUS_BOARDED, $this->actor->id);
        $svc->recordAttendance($trip, $s2->id, TransportTripAttendance::STATUS_BOARDED, $this->actor->id);
        $svc->recordAttendance($trip, $s3->id, TransportTripAttendance::STATUS_ABSENT, $this->actor->id);

        $dropped = $svc->dropAllBoarded($trip, $this->actor->id);
        $this->assertSame(2, $dropped);
        $this->assertSame(2, $trip->attendances()->where('status', TransportTripAttendance::STATUS_DROPPED_OFF)->count());
        $this->assertSame(1, $trip->attendances()->where('status', TransportTripAttendance::STATUS_ABSENT)->count());

        // Complete trip then reject reassignment on completed trip
        $trip = $svc->completeTrip($trip, true);
        try {
            $svc->reassignResources($trip, ['vehicle_id' => $this->busA1->id]);
            $this->fail('Expected ValidationException when reassigning completed trip.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('trip', $e->errors());
        }
    }
}
