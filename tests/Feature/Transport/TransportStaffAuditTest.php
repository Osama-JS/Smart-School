<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportStaffAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private User $supervisorA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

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

        $this->supervisorA = $this->makeUser('مشرف نقل', $this->branchA);
    }

    private function makeUser(string $roleName, Branch $branch, bool $active = true): User
    {
        return User::create([
            'branch_id' => $branch->id,
            'role_id' => Role::where('name', $roleName)->firstOrFail()->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => $active,
        ]);
    }

    private function makeEmployee(Branch $branch, string $roleName = 'مشرف حافلة', bool $active = true): Employee
    {
        return Employee::create([
            'user_id' => $this->makeUser($roleName, $branch, $active)->id,
            'hire_date' => '2026-09-01',
        ]);
    }

    public function test_staff_store_creates_attendant_only_and_rejects_cross_branch_or_inactive(): void
    {
        $empA = $this->makeEmployee($this->branchA, 'مشرف حافلة');
        $empB = $this->makeEmployee($this->branchB, 'مشرف حافلة');
        $empInactive = $this->makeEmployee($this->branchA, 'مشرف حافلة', false);

        $this->actingAs($this->supervisorA);

        $this->post(route('transport.staff.store'), [
            'employee_id' => $empB->id,
        ])->assertSessionHasErrors('employee_id');

        $this->post(route('transport.staff.store'), [
            'employee_id' => $empInactive->id,
        ])->assertSessionHasErrors('employee_id');

        // Even if role_type='driver' is sent, controller forces attendant
        $this->post(route('transport.staff.store'), [
            'employee_id' => $empA->id,
            'role_type' => TransportStaff::ROLE_DRIVER,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('transport_staff', [
            'employee_id' => $empA->id,
            'role_type' => TransportStaff::ROLE_ATTENDANT,
        ]);
    }

    public function test_vehicle_requires_driver_and_links_transport_staff(): void
    {
        $driverEmpA = $this->makeEmployee($this->branchA, 'سائق');
        $driverEmpB = $this->makeEmployee($this->branchB, 'سائق');

        $this->actingAs($this->supervisorA);

        // Missing driver fields rejected
        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'BUS-REQ-1',
            'plate_number' => 'PLT-REQ-1',
            'capacity' => 30,
            'status' => 'active',
        ])->assertSessionHasErrors(['driver_employee_id', 'driver_license_number', 'driver_license_expiry_date']);

        // Cross-branch driver rejected
        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'BUS-REQ-2',
            'plate_number' => 'PLT-REQ-2',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $driverEmpB->id,
            'driver_license_number' => 'LIC-B',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasErrors('driver_employee_id');

        // Valid vehicle + driver creates linked TransportStaff(driver)
        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'BUS-OK-1',
            'plate_number' => 'PLT-OK-1',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $driverEmpA->id,
            'driver_license_number' => 'LIC-OK',
            'driver_license_expiry_date' => '2027-12-31',
            'driver_emergency_phone' => '0500000009',
        ])->assertSessionHasNoErrors();

        $driverStaff = TransportStaff::where('employee_id', $driverEmpA->id)
            ->where('role_type', TransportStaff::ROLE_DRIVER)
            ->firstOrFail();

        $vehicle = TransportVehicle::where('bus_number', 'BUS-OK-1')->firstOrFail();
        $this->assertSame($driverStaff->id, $vehicle->driver_id);
    }

    public function test_delete_blocked_when_linked_to_historical_trip(): void
    {
        $emp = $this->makeEmployee($this->branchA, 'مشرف حافلة');
        $staff = TransportStaff::create([
            'branch_id' => $this->branchA->id,
            'employee_id' => $emp->id,
            'role_type' => TransportStaff::ROLE_ATTENDANT,
            'is_active' => true,
        ]);

        $route = TransportRoute::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'name' => 'مسار تاريخي',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        TransportTrip::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'route_id' => $route->id,
            'attendant_id' => $staff->id,
            'trip_date' => '2026-10-01',
            'period' => TransportTrip::PERIOD_MORNING,
            'status' => TransportTrip::STATUS_COMPLETED,
        ]);

        $this->actingAs($this->supervisorA);
        $this->delete(route('transport.staff.destroy', $staff->id))->assertSessionHas('error');
        $this->assertDatabaseHas('transport_staff', ['id' => $staff->id]);
    }

    public function test_license_status_accessor_values(): void
    {
        $base = ['branch_id' => $this->branchA->id, 'role_type' => TransportStaff::ROLE_DRIVER];
        $this->assertSame(TransportStaff::LICENSE_EXPIRED, (new TransportStaff([...$base, 'license_expiry_date' => Carbon::today()->subDay()]))->license_status);
        $this->assertSame(TransportStaff::LICENSE_EXPIRING_SOON, (new TransportStaff([...$base, 'license_expiry_date' => Carbon::today()->addDays(15)]))->license_status);
        $this->assertSame(TransportStaff::LICENSE_VALID, (new TransportStaff([...$base, 'license_expiry_date' => Carbon::today()->addDays(60)]))->license_status);
        $this->assertSame(TransportStaff::LICENSE_MISSING, (new TransportStaff([...$base, 'license_expiry_date' => null]))->license_status);
    }

    public function test_destroy_returns_404_for_driver_record(): void
    {
        $driverEmp = $this->makeEmployee($this->branchA, 'سائق');
        $driverStaff = TransportStaff::create([
            'branch_id' => $this->branchA->id,
            'employee_id' => $driverEmp->id,
            'role_type' => TransportStaff::ROLE_DRIVER,
            'license_number' => 'LIC-DRV',
            'license_expiry_date' => '2027-12-31',
            'is_active' => true,
        ]);

        $this->actingAs($this->supervisorA)
            ->delete(route('transport.staff.destroy', $driverStaff->id))
            ->assertNotFound();

        $this->assertDatabaseHas('transport_staff', ['id' => $driverStaff->id]);
    }

    public function test_route_blocks_overlapping_attendant_periods_but_allows_morning_plus_evening(): void
    {
        $attEmp = $this->makeEmployee($this->branchA, 'مشرف حافلة');
        $attStaff = TransportStaff::create([
            'branch_id' => $this->branchA->id,
            'employee_id' => $attEmp->id,
            'role_type' => TransportStaff::ROLE_ATTENDANT,
            'is_active' => true,
        ]);

        $this->actingAs($this->supervisorA);

        $this->post(route('transport.routes.store'), [
            'name' => 'مسار صباحي 1',
            'attendant_id' => $attStaff->id,
            'route_type' => TransportRoute::TYPE_MORNING,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        // Evening allowed (non-overlapping)
        $this->post(route('transport.routes.store'), [
            'name' => 'مسار مسائي 1',
            'attendant_id' => $attStaff->id,
            'route_type' => TransportRoute::TYPE_EVENING,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        // Second morning blocked
        $this->post(route('transport.routes.store'), [
            'name' => 'مسار صباحي 2',
            'attendant_id' => $attStaff->id,
            'route_type' => TransportRoute::TYPE_MORNING,
            'is_active' => true,
        ])->assertSessionHasErrors('attendant_id');

        // Both blocked
        $this->post(route('transport.routes.store'), [
            'name' => 'مسار مزدوج',
            'attendant_id' => $attStaff->id,
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ])->assertSessionHasErrors('attendant_id');
    }
}
