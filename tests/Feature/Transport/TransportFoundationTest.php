<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportStop;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Models\TransportZone;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TransportFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private AcademicYear $yearB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create(['name' => 'الفرع الأول', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'الفرع الثاني', 'is_active' => true]);

        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->yearB = AcademicYear::create([
            'branch_id' => $this->branchB->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(string $roleName, Branch $branch): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' اختبار',
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function createEmployee(Branch $branch, string $roleName = 'إداري'): Employee
    {
        $user = $this->createUserWithRole($roleName, $branch);

        return Employee::create([
            'user_id' => $user->id,
            'hire_date' => '2026-09-01',
        ]);
    }

    private function createStudentWithEnrollment(Branch $branch, AcademicYear $year): array
    {
        $user = $this->createUserWithRole('طالب', $branch);
        $student = Student::create(['user_id' => $user->id, 'transport_subscription' => true]);

        $section = Section::create(['branch_id' => $branch->id, 'name' => 'أساسي ' . uniqid()]);
        $grade = Grade::create(['branch_id' => $branch->id, 'section_id' => $section->id, 'name' => 'أول ' . uniqid()]);
        $division = Division::create([
            'branch_id' => $branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $year->id,
            'name' => 'أ',
        ]);

        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        return [$student, $enrollment];
    }

    private function seedBranchTransportGraph(Branch $branch, AcademicYear $year, string $suffix): array
    {
        $creator = $this->createUserWithRole('مشرف نقل', $branch);
        $driverEmp = $this->createEmployee($branch, 'سائق');
        $attendantEmp = $this->createEmployee($branch, 'مشرف حافلة');
        [$student, $enrollment] = $this->createStudentWithEnrollment($branch, $year);

        $zone = TransportZone::create([
            'branch_id' => $branch->id,
            'name' => "المنطقة {$suffix}",
            'code' => "Z-{$suffix}",
            'round_trip_fee' => '2500.50',
            'one_way_fee' => '1500.25',
            'is_active' => 1,
            'created_by' => $creator->id,
        ]);

        $vehicle = TransportVehicle::create([
            'branch_id' => $branch->id,
            'bus_number' => "BUS-{$suffix}",
            'plate_number' => "ABC-{$suffix}",
            'model' => 'Toyota Coaster',
            'manufacture_year' => '2024',
            'capacity' => '30',
            'status' => TransportVehicle::STATUS_ACTIVE,
            'license_expiry_date' => '2027-08-15',
            'insurance_expiry_date' => '2027-09-20',
            'created_by' => $creator->id,
        ]);

        $driver = TransportStaff::create([
            'branch_id' => $branch->id,
            'employee_id' => $driverEmp->id,
            'role_type' => TransportStaff::ROLE_DRIVER,
            'license_number' => "LIC-{$suffix}",
            'license_expiry_date' => '2028-01-10',
            'emergency_phone' => '0500000001',
            'is_active' => true,
            'created_by' => $creator->id,
        ]);

        $attendant = TransportStaff::create([
            'branch_id' => $branch->id,
            'employee_id' => $attendantEmp->id,
            'role_type' => TransportStaff::ROLE_ATTENDANT,
            'emergency_phone' => '0500000002',
            'is_active' => true,
            'created_by' => $creator->id,
        ]);

        $route = TransportRoute::create([
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'transport_zone_id' => $zone->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'attendant_id' => $attendant->id,
            'name' => "مسار {$suffix}",
            'code' => "R-{$suffix}",
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
            'created_by' => $creator->id,
        ]);

        $stop2 = TransportStop::create([
            'route_id' => $route->id,
            'name' => "محطة 2 - {$suffix}",
            'address' => 'حي الورود',
            'sort_order' => 2,
            'morning_time' => '06:50:00',
            'evening_time' => '13:45:00',
            'is_active' => true,
        ]);

        $stop1 = TransportStop::create([
            'route_id' => $route->id,
            'name' => "محطة 1 - {$suffix}",
            'address' => 'حي الياسمين',
            'sort_order' => 1,
            'morning_time' => '06:30:00',
            'evening_time' => '14:00:00',
            'is_active' => true,
        ]);

        $cancelledSubscription = StudentTransportSubscription::create([
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'route_id' => $route->id,
            'pickup_stop_id' => $stop1->id,
            'dropoff_stop_id' => $stop2->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            'status' => StudentTransportSubscription::STATUS_CANCELLED,
            'cancelled_by' => $creator->id,
            'cancelled_at' => '2026-09-05 10:00:00',
            'cancel_reason' => 'تغيير المسار',
            'created_by' => $creator->id,
        ]);

        $activeSubscription = StudentTransportSubscription::create([
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'route_id' => $route->id,
            'pickup_stop_id' => $stop1->id,
            'dropoff_stop_id' => $stop2->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            'seat_number' => '12',
            'start_date' => '2026-09-06',
            'end_date' => '2027-06-30',
            'agreed_fee' => '2500.50',
            'status' => StudentTransportSubscription::STATUS_ACTIVE,
            'created_by' => $creator->id,
        ]);

        $trip = TransportTrip::create([
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'route_id' => $route->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'attendant_id' => $attendant->id,
            'trip_date' => '2026-09-10',
            'period' => TransportTrip::PERIOD_MORNING,
            'status' => TransportTrip::STATUS_COMPLETED,
            'started_at' => '2026-09-10 06:25:00',
            'completed_at' => '2026-09-10 07:15:00',
            'all_students_cleared' => 1,
            'created_by' => $creator->id,
        ]);

        $attendance = TransportTripAttendance::create([
            'trip_id' => $trip->id,
            'student_id' => $student->id,
            'subscription_id' => $activeSubscription->id,
            'stop_id' => $stop1->id,
            'status' => TransportTripAttendance::STATUS_DROPPED_OFF,
            'boarded_at' => '2026-09-10 06:32:00',
            'dropped_at' => '2026-09-10 07:10:00',
            'recorded_by' => $attendantEmp->user_id,
        ]);

        return compact(
            'creator',
            'driverEmp',
            'attendantEmp',
            'student',
            'enrollment',
            'zone',
            'vehicle',
            'driver',
            'attendant',
            'route',
            'stop1',
            'stop2',
            'cancelledSubscription',
            'activeSubscription',
            'trip',
            'attendance',
        );
    }

    public function test_all_transport_tables_exist(): void
    {
        $tables = [
            'transport_zones',
            'transport_vehicles',
            'transport_staff',
            'transport_routes',
            'transport_stops',
            'student_transport_subscriptions',
            'transport_trips',
            'transport_trip_attendances',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_full_transport_relational_graph_and_casts(): void
    {
        $data = $this->seedBranchTransportGraph($this->branchA, $this->yearA, 'A1');

        $zone = $data['zone']->fresh();
        $vehicle = $data['vehicle']->fresh();
        $driver = $data['driver']->fresh();
        $attendant = $data['attendant']->fresh();
        $route = $data['route']->fresh();
        $student = $data['student']->fresh();
        $activeSub = $data['activeSubscription']->fresh();
        $cancelledSub = $data['cancelledSubscription']->fresh();
        $trip = $data['trip']->fresh();
        $attendance = $data['attendance']->fresh();

        // Zone casts & relations
        $this->assertSame('2500.50', $zone->round_trip_fee);
        $this->assertSame('1500.25', $zone->one_way_fee);
        $this->assertTrue($zone->is_active);
        $this->assertSame($data['creator']->id, $zone->creator->id);
        $this->assertCount(1, $zone->routes);

        // Vehicle casts & relations
        $this->assertSame(2024, $vehicle->manufacture_year);
        $this->assertSame(30, $vehicle->capacity);
        $this->assertInstanceOf(Carbon::class, $vehicle->license_expiry_date);
        $this->assertInstanceOf(Carbon::class, $vehicle->insurance_expiry_date);
        $this->assertCount(1, $vehicle->routes);
        $this->assertCount(1, $vehicle->trips);

        // Staff casts & relations
        $this->assertInstanceOf(Carbon::class, $driver->license_expiry_date);
        $this->assertTrue($driver->is_active);
        $this->assertSame($data['driverEmp']->id, $driver->employee->id);
        $this->assertCount(1, $driver->driverRoutes);
        $this->assertCount(1, $attendant->attendantRoutes);

        // Route relations & stops ordering
        $this->assertSame($this->yearA->id, $route->academicYear->id);
        $this->assertSame($zone->id, $route->zone->id);
        $this->assertSame($vehicle->id, $route->vehicle->id);
        $this->assertSame($driver->id, $route->driver->id);
        $this->assertSame($attendant->id, $route->attendant->id);
        $this->assertSame(
            [$data['stop1']->id, $data['stop2']->id],
            $route->stops->pluck('id')->all()
        );
        $this->assertCount(2, $route->subscriptions);
        $this->assertCount(1, $route->activeSubscriptions);
        $this->assertCount(1, $route->trips);

        // Stop relations
        $stop1 = $data['stop1']->fresh();
        $this->assertTrue($stop1->is_active);
        $this->assertSame(1, $stop1->sort_order);
        $this->assertSame($route->id, $stop1->route->id);
        $this->assertCount(2, $stop1->pickupSubscriptions);
        $this->assertCount(2, $data['stop2']->dropoffSubscriptions);

        // Subscription casts & relations + Student relations
        $this->assertInstanceOf(Carbon::class, $activeSub->start_date);
        $this->assertInstanceOf(Carbon::class, $activeSub->end_date);
        $this->assertSame('2500.50', $activeSub->agreed_fee);
        $this->assertInstanceOf(Carbon::class, $cancelledSub->cancelled_at);
        $this->assertSame($data['creator']->id, $cancelledSub->canceller->id);
        $this->assertSame($student->id, $activeSub->student->id);
        $this->assertSame($data['enrollment']->id, $activeSub->enrollment->id);
        $this->assertSame($route->id, $activeSub->route->id);
        $this->assertSame($stop1->id, $activeSub->pickupStop->id);
        $this->assertSame($data['stop2']->id, $activeSub->dropoffStop->id);
        $this->assertCount(2, $student->transportSubscriptions);
        $this->assertSame($activeSub->id, $student->activeTransportSubscription->id);

        // Trip & attendance casts & relations
        $this->assertInstanceOf(Carbon::class, $trip->trip_date);
        $this->assertInstanceOf(Carbon::class, $trip->started_at);
        $this->assertInstanceOf(Carbon::class, $trip->completed_at);
        $this->assertTrue($trip->all_students_cleared);
        $this->assertSame($route->id, $trip->route->id);
        $this->assertCount(1, $trip->attendances);

        $this->assertInstanceOf(Carbon::class, $attendance->boarded_at);
        $this->assertInstanceOf(Carbon::class, $attendance->dropped_at);
        $this->assertSame($trip->id, $attendance->trip->id);
        $this->assertSame($student->id, $attendance->student->id);
        $this->assertSame($activeSub->id, $attendance->subscription->id);
        $this->assertSame($stop1->id, $attendance->stop->id);
        $this->assertSame($data['attendantEmp']->user_id, $attendance->recorder->id);
    }

    public function test_branch_isolation_scopes_transport_models_for_branch_user(): void
    {
        $graphA = $this->seedBranchTransportGraph($this->branchA, $this->yearA, 'A');
        $graphB = $this->seedBranchTransportGraph($this->branchB, $this->yearB, 'B');

        $branchAUser = $this->createUserWithRole('مشرف نقل', $this->branchA);
        $this->actingAs($branchAUser);

        $this->assertSame([$graphA['vehicle']->id], TransportVehicle::pluck('id')->all());
        $this->assertSame([$graphA['route']->id], TransportRoute::pluck('id')->all());
        $this->assertSame(
            [$graphA['cancelledSubscription']->id, $graphA['activeSubscription']->id],
            StudentTransportSubscription::orderBy('id')->pluck('id')->all()
        );
        $this->assertNotContains($graphB['vehicle']->id, TransportVehicle::pluck('id')->all());
        $this->assertNotContains($graphB['route']->id, TransportRoute::pluck('id')->all());
        $this->assertNotContains($graphB['activeSubscription']->id, StudentTransportSubscription::pluck('id')->all());
    }
}
