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
use App\Models\TransportVehicle;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportVehicleAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $supervisor;
    private Employee $driverEmp1;
    private Employee $driverEmp2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع الاختبار', 'is_active' => true]);
        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->supervisor = $this->makeUser('مشرف نقل');
        $this->driverEmp1 = Employee::create(['user_id' => $this->makeUser('سائق')->id, 'hire_date' => '2026-09-01']);
        $this->driverEmp2 = Employee::create(['user_id' => $this->makeUser('سائق')->id, 'hire_date' => '2026-09-01']);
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

    public function test_unique_school_bus_number_and_card_number_per_branch(): void
    {
        $this->actingAs($this->supervisor);

        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'B-1',
            'school_bus_number' => 'SB-100',
            'plate_number' => 'P-1',
            'card_number' => 'CARD-100',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp1->id,
            'driver_license_number' => 'L-1',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasNoErrors();

        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'B-2',
            'school_bus_number' => 'SB-100',
            'plate_number' => 'P-2',
            'card_number' => 'CARD-100',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp2->id,
            'driver_license_number' => 'L-2',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasErrors(['school_bus_number', 'card_number']);
    }

    public function test_blocks_same_driver_on_two_active_buses_and_syncs_routes_on_driver_change(): void
    {
        $this->actingAs($this->supervisor);

        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'B-1',
            'plate_number' => 'P-1',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp1->id,
            'driver_license_number' => 'L-1',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasNoErrors();

        // Blocked on second active bus
        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'B-2',
            'plate_number' => 'P-2',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp1->id,
            'driver_license_number' => 'L-1',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasErrors('driver_employee_id');

        $vehicle1 = TransportVehicle::where('bus_number', 'B-1')->firstOrFail();
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'vehicle_id' => $vehicle1->id,
            'driver_id' => $vehicle1->driver_id,
            'name' => 'مسار 1',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        // Change vehicle driver -> active route auto-syncs
        $this->put(route('transport.vehicles.update', $vehicle1->id), [
            'bus_number' => 'B-1',
            'plate_number' => 'P-1',
            'capacity' => 30,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp2->id,
            'driver_license_number' => 'L-2',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasNoErrors();

        $newDriver = TransportStaff::where('employee_id', $this->driverEmp2->id)
            ->where('role_type', TransportStaff::ROLE_DRIVER)
            ->firstOrFail();

        $this->assertSame($newDriver->id, $vehicle1->fresh()->driver_id);
        $this->assertSame($newDriver->id, $route->fresh()->driver_id);
    }

    public function test_blocks_capacity_shrink_below_active_subscribers(): void
    {
        $this->actingAs($this->supervisor);

        $this->post(route('transport.vehicles.store'), [
            'bus_number' => 'B-CAP',
            'plate_number' => 'P-CAP',
            'capacity' => 5,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp1->id,
            'driver_license_number' => 'L-1',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasNoErrors();

        $vehicle = TransportVehicle::where('bus_number', 'B-CAP')->firstOrFail();
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $vehicle->driver_id,
            'name' => 'مسار سعة',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        for ($i = 0; $i < 2; $i++) {
            $stu = Student::create(['user_id' => $this->makeUser('طالب')->id, 'transport_subscription' => true]);
            StudentTransportSubscription::create([
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'student_id' => $stu->id,
                'route_id' => $route->id,
                'status' => StudentTransportSubscription::STATUS_ACTIVE,
            ]);
        }

        $this->put(route('transport.vehicles.update', $vehicle->id), [
            'bus_number' => 'B-CAP',
            'plate_number' => 'P-CAP',
            'capacity' => 1,
            'status' => 'active',
            'driver_employee_id' => $this->driverEmp1->id,
            'driver_license_number' => 'L-1',
            'driver_license_expiry_date' => '2027-12-31',
        ])->assertSessionHasErrors('capacity');
    }

    public function test_document_status_accessors(): void
    {
        $v = new TransportVehicle([
            'card_expiry_date' => Carbon::today()->subDay(),
            'license_expiry_date' => Carbon::today()->addDays(10),
            'insurance_expiry_date' => Carbon::today()->addDays(90),
        ]);

        $this->assertSame(TransportVehicle::DOC_EXPIRED, $v->card_status);
        $this->assertSame(TransportVehicle::DOC_EXPIRING_SOON, $v->license_status);
        $this->assertSame(TransportVehicle::DOC_VALID, $v->insurance_status);
        $this->assertSame(TransportVehicle::DOC_EXPIRED, $v->documents_alert_status);
    }
}
