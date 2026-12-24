<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Student;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\TransportZone;
use App\Models\User;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportWebHttpTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private AcademicYear $yearB;
    private User $supervisorA;
    private User $plainUserA;
    private User $studentUser;
    private User $parentUser;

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

        $this->yearB = AcademicYear::create([
            'branch_id' => $this->branchB->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->supervisorA = $this->makeUser('مشرف نقل', $this->branchA);
        $this->plainUserA = $this->makeUser('معلم', $this->branchA);

        $this->studentUser = $this->makeUser('طالب', $this->branchA);
        $student = Student::create(['user_id' => $this->studentUser->id, 'transport_subscription' => false]);

        $this->parentUser = $this->makeUser('ولي أمر', $this->branchA);
        $this->parentUser->children()->attach($student->id, ['relationship_type' => 'father']);
    }

    private function makeUser(string $roleName, Branch $branch): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_guests_redirected_and_unauthorized_users_forbidden(): void
    {
        $this->get(route('transport.dashboard'))->assertRedirect(route('login'));

        $this->actingAs($this->plainUserA);
        foreach ([
            'transport.dashboard',
            'transport.zones.index',
            'transport.vehicles.index',
            'transport.routes.index',
            'transport.subscriptions.index',
            'transport.trips.index',
            'transport.reports.index',
        ] as $routeName) {
            $this->get(route($routeName))->assertForbidden();
        }
    }

    public function test_supervisor_can_create_resources_and_export_csv_reports(): void
    {
        $this->actingAs($this->supervisorA);

        $this->post(route('transport.zones.store'), [
            'name' => 'حي السلام',
            'code' => 'Z-1',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ])->assertRedirect();

        $driverUser = $this->makeUser('سائق', $this->branchA);
        $driverEmp = Employee::create(['user_id' => $driverUser->id, 'hire_date' => '2026-09-01']);

        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'BUS-10',
            'plate_number' => 'ABC-10',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $driverEmp->id,
            'driver_license_number' => 'LIC-10',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertRedirect();

        $zone = TransportZone::where('name', 'حي السلام')->firstOrFail();
        $vehicle = TransportVehicle::where('bus_number', 'BUS-10')->firstOrFail();

        $this->post(route('transport.routes.store'), [
            'name' => 'مسار السلام',
            'transport_zone_id' => $zone->id,
            'vehicle_id' => $vehicle->id,
            'route_type' => 'both',
            'is_active' => true,
        ])->assertRedirect();

        $routeModel = TransportRoute::where('name', 'مسار السلام')->firstOrFail();

        $this->post(route('transport.routes.stops.store', $routeModel->id), [
            'name' => 'محطة 1',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertRedirect();

        $this->post(route('transport.trips.generate'), [
            'date' => '2026-10-05',
            'period' => 'morning',
        ])->assertRedirect();

        foreach ([
            route('transport.reports.roster.csv'),
            route('transport.reports.occupancy.csv'),
            route('transport.reports.trip-attendance.csv'),
        ] as $url) {
            $res = $this->get($url)->assertOk();
            $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        }
    }

    public function test_supervisor_cannot_modify_other_branch_resources(): void
    {
        $zoneB = TransportZone::create([
            'branch_id' => $this->branchB->id,
            'name' => 'منطقة ب',
            'round_trip_fee' => 1800,
            'one_way_fee' => 1000,
            'is_active' => true,
        ]);

        $vehicleB = TransportVehicle::create([
            'branch_id' => $this->branchB->id,
            'bus_number' => 'BUS-B1',
            'plate_number' => 'BBB-1',
            'capacity' => 25,
            'status' => 'active',
        ]);

        $routeB = TransportRoute::create([
            'branch_id' => $this->branchB->id,
            'academic_year_id' => $this->yearB->id,
            'name' => 'مسار ب',
            'route_type' => 'both',
            'is_active' => true,
        ]);

        $this->actingAs($this->supervisorA);

        $this->put(route('transport.zones.update', $zoneB->id), [
            'name' => 'تعديل غير مصرح',
            'round_trip_fee' => 100,
            'one_way_fee' => 50,
        ])->assertStatus(404);

        $this->delete(route('transport.vehicles.destroy', $vehicleB->id))->assertStatus(404);
        $this->delete(route('transport.routes.destroy', $routeB->id))->assertStatus(404);
    }

    public function test_student_and_parent_can_access_portal_pages(): void
    {
        $this->actingAs($this->studentUser)
            ->get(route('student.transport'))
            ->assertOk();

        $this->actingAs($this->parentUser)
            ->get(route('parent.transport'))
            ->assertOk();
    }
}
