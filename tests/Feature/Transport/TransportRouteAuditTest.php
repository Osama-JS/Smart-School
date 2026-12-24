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
use App\Models\TransportVehicle;
use App\Models\User;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportRouteAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $supervisor;
    private TransportVehicle $bigBus;
    private TransportVehicle $smallBus;
    private TransportStaff $driver;
    private TransportStaff $attendant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع المسارات', 'is_active' => true]);
        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->supervisor = $this->makeUser('مشرف نقل');
        $drvEmp = Employee::create(['user_id' => $this->makeUser('سائق')->id, 'hire_date' => '2026-09-01']);
        $attEmp = Employee::create(['user_id' => $this->makeUser('مشرف حافلة')->id, 'hire_date' => '2026-09-01']);

        $this->driver = TransportStaff::create([
            'branch_id' => $this->branch->id, 'employee_id' => $drvEmp->id, 'role_type' => TransportStaff::ROLE_DRIVER,
            'license_number' => 'LD-1', 'license_expiry_date' => '2027-12-31', 'is_active' => true,
        ]);
        $this->attendant = TransportStaff::create([
            'branch_id' => $this->branch->id, 'employee_id' => $attEmp->id, 'role_type' => TransportStaff::ROLE_ATTENDANT, 'is_active' => true,
        ]);

        $this->bigBus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'BIG-1', 'plate_number' => 'P-BIG', 'capacity' => 30, 'status' => 'active',
        ]);
        $this->smallBus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'SML-1', 'plate_number' => 'P-SML', 'capacity' => 1, 'status' => 'active',
        ]);
    }

    private function makeUser(string $roleName): User
    {
        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => Role::where('name', $roleName)->firstOrFail()->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_blocks_resource_period_conflicts_for_vehicle_driver_and_attendant(): void
    {
        $this->actingAs($this->supervisor);

        $this->post(route('transport.routes.store'), [
            'name' => 'صباحي 1',
            'route_type' => TransportRoute::TYPE_MORNING,
            'vehicle_id' => $this->bigBus->id,
            'driver_id' => $this->driver->id,
            'attendant_id' => $this->attendant->id,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        // Evening route with same resources allowed
        $this->post(route('transport.routes.store'), [
            'name' => 'مسائي 1',
            'route_type' => TransportRoute::TYPE_EVENING,
            'vehicle_id' => $this->bigBus->id,
            'driver_id' => $this->driver->id,
            'attendant_id' => $this->attendant->id,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        // Conflicting morning routes blocked per resource
        $this->post(route('transport.routes.store'), [
            'name' => 'تعارض حافلة',
            'route_type' => TransportRoute::TYPE_MORNING,
            'vehicle_id' => $this->bigBus->id,
        ])->assertSessionHasErrors('vehicle_id');

        $this->post(route('transport.routes.store'), [
            'name' => 'تعارض سائق',
            'route_type' => TransportRoute::TYPE_MORNING,
            'driver_id' => $this->driver->id,
        ])->assertSessionHasErrors('driver_id');

        $this->post(route('transport.routes.store'), [
            'name' => 'تعارض مشرف',
            'route_type' => TransportRoute::TYPE_MORNING,
            'attendant_id' => $this->attendant->id,
        ])->assertSessionHasErrors('attendant_id');
    }

    public function test_blocks_vehicle_switch_below_active_subscribers_and_delete_with_trips(): void
    {
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->year->id,
            'vehicle_id' => $this->bigBus->id, 'name' => 'مسار مزدحم', 'route_type' => 'both', 'is_active' => true,
        ]);

        for ($i = 0; $i < 2; $i++) {
            $stu = Student::create(['user_id' => $this->makeUser('طالب')->id, 'transport_subscription' => true]);
            StudentTransportSubscription::create([
                'branch_id' => $this->branch->id, 'academic_year_id' => $this->year->id,
                'student_id' => $stu->id, 'route_id' => $route->id, 'status' => 'active',
            ]);
        }

        TransportTrip::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->year->id,
            'route_id' => $route->id, 'trip_date' => '2026-10-01', 'period' => 'morning', 'status' => 'completed',
        ]);

        $this->actingAs($this->supervisor);

        $this->put(route('transport.routes.update', $route->id), [
            'name' => 'مسار مزدحم',
            'route_type' => 'both',
            'vehicle_id' => $this->smallBus->id,
            'is_active' => true,
        ])->assertSessionHasErrors('vehicle_id');

        $this->delete(route('transport.routes.destroy', $route->id))->assertSessionHas('error');
        $this->assertDatabaseHas('transport_routes', ['id' => $route->id]);
    }

    public function test_stop_uniqueness_time_order_and_move_reorder(): void
    {
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->year->id,
            'name' => 'مسار المحطات', 'route_type' => 'both', 'is_active' => true,
        ]);

        $this->actingAs($this->supervisor);

        $this->post(route('transport.routes.stops.store', $route->id), [
            'name' => 'محطة أ', 'morning_time' => '06:30', 'evening_time' => '13:30',
        ])->assertSessionHasNoErrors();

        $this->post(route('transport.routes.stops.store', $route->id), [
            'name' => 'محطة أ', 'morning_time' => '14:00', 'evening_time' => '13:00',
        ])->assertSessionHasErrors(['name', 'evening_time']);

        $this->post(route('transport.routes.stops.store', $route->id), [
            'name' => 'محطة ب', 'morning_time' => '06:45', 'evening_time' => '13:45',
        ])->assertSessionHasNoErrors();

        $stopB = TransportStop::where('route_id', $route->id)->where('name', 'محطة ب')->firstOrFail();
        $this->post(route('transport.routes.stops.move', [$route->id, $stopB->id]), ['direction' => 'up'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['محطة ب', 'محطة أ'], $route->fresh()->stops->pluck('name')->all());
    }
}
