<?php

namespace Tests\Feature\Transport;

use App\Http\Controllers\Transport\TransportMonitoringController;
use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create(['name' => 'فرع المتابعة أ', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'فرع المتابعة ب', 'is_active' => true]);
        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id, 'name' => '2026-2027',
            'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            'working_days' => ['Sunday'], 'is_active' => true,
        ]);

        $this->supervisor = $this->makeUser('مشرف نقل', $this->branchA);
        $this->actingAs($this->supervisor);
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

    private function makeDriver(Branch $branch): TransportStaff
    {
        $emp = Employee::create(['user_id' => $this->makeUser('سائق', $branch)->id, 'hire_date' => '2026-09-01']);

        return TransportStaff::create([
            'branch_id' => $branch->id, 'employee_id' => $emp->id, 'role_type' => TransportStaff::ROLE_DRIVER,
            'license_number' => 'DL-' . uniqid(), 'license_expiry_date' => Carbon::today()->addMonths(6), 'is_active' => true,
        ]);
    }

    public function test_computes_movements_and_fleet_status_with_branch_isolation(): void
    {
        $today = Carbon::today()->toDateString();
        $drv1 = $this->makeDriver($this->branchA);
        $drv2 = $this->makeDriver($this->branchA);

        $busOnRoad = TransportVehicle::create([
            'branch_id' => $this->branchA->id, 'driver_id' => $drv1->id, 'bus_number' => 'M-01',
            'plate_number' => 'PM-01', 'capacity' => 2, 'status' => 'active',
            'card_expiry_date' => Carbon::today()->subDays(2), // expired
        ]);
        $busNoTrip = TransportVehicle::create([
            'branch_id' => $this->branchA->id, 'driver_id' => $drv2->id, 'bus_number' => 'M-02',
            'plate_number' => 'PM-02', 'capacity' => 20, 'status' => 'active',
            'card_expiry_date' => Carbon::today()->addMonths(6),
        ]);
        $busInactive = TransportVehicle::create([
            'branch_id' => $this->branchA->id, 'bus_number' => 'M-03',
            'plate_number' => 'PM-03', 'capacity' => 20, 'status' => 'inactive',
        ]);
        TransportVehicle::create([
            'branch_id' => $this->branchB->id, 'bus_number' => 'B-ONLY',
            'plate_number' => 'PB-01', 'capacity' => 20, 'status' => 'active',
        ]);

        $route1 = TransportRoute::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'name' => 'مسار 1', 'route_type' => 'both', 'vehicle_id' => $busOnRoad->id, 'driver_id' => $drv1->id, 'is_active' => true,
        ]);

        $s1 = Student::create(['user_id' => $this->makeUser('طالب', $this->branchA)->id, 'transport_subscription' => true]);
        $s2 = Student::create(['user_id' => $this->makeUser('طالب', $this->branchA)->id, 'transport_subscription' => true]);

        foreach ([$s1, $s2] as $s) {
            StudentTransportSubscription::create([
                'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
                'student_id' => $s->id, 'route_id' => $route1->id, 'direction' => 'round_trip', 'status' => 'active',
            ]);
        }

        $trip = TransportTrip::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'route_id' => $route1->id, 'vehicle_id' => $busOnRoad->id, 'driver_id' => $drv1->id,
            'trip_date' => $today, 'period' => 'morning', 'status' => 'in_progress', 'started_at' => now()->subMinutes(15),
        ]);
        TransportTripAttendance::create(['trip_id' => $trip->id, 'student_id' => $s1->id, 'status' => 'boarded']);

        $ctrl = app(TransportMonitoringController::class);
        $response = $ctrl->index(Request::create('/transport/monitoring', 'GET', [
            'branch_id' => $this->branchA->id, 'date' => $today, 'tab' => 'fleet_status',
        ]));

        $props = (function () {
            return $this->props;
        })->call($response);

        $this->assertSame('fleet_status', $props['tab']);
        $this->assertSame(1, $props['movementsStats']['on_road']);
        $this->assertSame(1, $props['movementsStats']['currently_boarded']);
        $this->assertSame(1, $props['movementsStats']['no_trip']);

        $fleet = collect($props['fleet'])->keyBy('bus_number');
        $this->assertFalse($fleet->has('B-ONLY'));
        $this->assertSame('on_trip', $fleet['M-01']['operational_status']);
        $this->assertSame('full', $fleet['M-01']['occupancy_status']);
        $this->assertSame('unassigned', $fleet['M-02']['operational_status']);
        $this->assertSame('inactive', $fleet['M-03']['operational_status']);
    }
}
