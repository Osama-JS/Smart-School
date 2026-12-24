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
use App\Services\Transport\TransportSubscriptionService;
use App\Services\Transport\TransportTripService;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\MobileAppPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileTransportApiTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private User $driverUserA;
    private User $otherDriverUserA;
    private User $driverUserB;
    private User $studentUser;
    private Student $student;
    private User $otherStudentUser;
    private Student $otherStudent;
    private User $parentUser;
    private TransportTrip $tripA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(MobileAppPermissionsSeeder::class);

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

        $this->driverUserA = $this->makeUser('سائق', $this->branchA);
        $driverEmpA = Employee::create(['user_id' => $this->driverUserA->id, 'hire_date' => '2026-09-01']);
        $driverStaffA = TransportStaff::create([
            'branch_id' => $this->branchA->id,
            'employee_id' => $driverEmpA->id,
            'role_type' => TransportStaff::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->otherDriverUserA = $this->makeUser('سائق', $this->branchA);
        Employee::create(['user_id' => $this->otherDriverUserA->id, 'hire_date' => '2026-09-01']);

        $this->driverUserB = $this->makeUser('سائق', $this->branchB);
        Employee::create(['user_id' => $this->driverUserB->id, 'hire_date' => '2026-09-01']);

        $this->studentUser = $this->makeUser('طالب', $this->branchA);
        $this->student = Student::create(['user_id' => $this->studentUser->id, 'transport_subscription' => false]);

        $this->otherStudentUser = $this->makeUser('طالب', $this->branchA);
        $this->otherStudent = Student::create(['user_id' => $this->otherStudentUser->id, 'transport_subscription' => false]);

        $this->parentUser = $this->makeUser('ولي أمر', $this->branchA);
        $this->parentUser->children()->attach($this->student->id, ['relationship_type' => 'father']);

        $vehicle = TransportVehicle::create([
            'branch_id' => $this->branchA->id,
            'bus_number' => 'BUS-A1',
            'plate_number' => 'PLT-A1',
            'capacity' => 25,
            'status' => TransportVehicle::STATUS_ACTIVE,
        ]);

        $route = TransportRoute::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driverStaffA->id,
            'name' => 'مسار أ',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        $stop = TransportStop::create([
            'route_id' => $route->id,
            'name' => 'محطة 1',
            'sort_order' => 1,
        ]);

        app(TransportSubscriptionService::class)->createSubscription([
            'student_id' => $this->student->id,
            'route_id' => $route->id,
            'pickup_stop_id' => $stop->id,
            'dropoff_stop_id' => $stop->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
        ], $this->driverUserA->id);

        $trips = app(TransportTripService::class)->generateDailyTrips(
            $this->branchA->id,
            $this->yearA->id,
            '2026-10-01',
            TransportTrip::PERIOD_MORNING,
            $this->driverUserA->id
        );

        $this->tripA = $trips->firstOrFail();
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

    public function test_assigned_driver_can_manage_trip_and_qr_lifecycle(): void
    {
        Sanctum::actingAs($this->driverUserA);

        $this->getJson('/api/mobile/features/transport/trips?date=2026-10-01')
            ->assertOk()
            ->assertJsonCount(1, 'trips');

        $this->getJson("/api/mobile/features/transport/trips/{$this->tripA->id}")
            ->assertOk()
            ->assertJsonPath('trip.id', $this->tripA->id);

        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/start")
            ->assertOk()
            ->assertJsonPath('trip.status', TransportTrip::STATUS_IN_PROGRESS);

        // First scan -> boarded
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/scan-qr", [
            'qr_code' => "TRANSPORT:STU:{$this->student->id}",
        ])->assertOk()->assertJsonPath('attendance.status', 'boarded');

        // Completing while boarded must fail with 422
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/complete", [
            'confirm_bus_cleared' => true,
        ])->assertStatus(422);

        // Second scan -> dropped_off
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/scan-qr", [
            'qr_code' => "TRANSPORT:STU:{$this->student->id}",
        ])->assertOk()->assertJsonPath('attendance.status', 'dropped_off');

        // Now complete succeeds
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/complete", [
            'confirm_bus_cleared' => true,
        ])->assertOk()
            ->assertJsonPath('trip.status', TransportTrip::STATUS_COMPLETED)
            ->assertJsonPath('trip.all_students_cleared', true);
    }

    public function test_unassigned_and_cross_branch_drivers_are_forbidden(): void
    {
        Sanctum::actingAs($this->otherDriverUserA);
        $this->getJson("/api/mobile/features/transport/trips/{$this->tripA->id}")->assertForbidden();
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/start")->assertForbidden();

        Sanctum::actingAs($this->driverUserB);
        $this->getJson("/api/mobile/features/transport/trips/{$this->tripA->id}")->assertForbidden();
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/start")->assertForbidden();
    }

    public function test_student_and_parent_transport_access_is_scoped(): void
    {
        Sanctum::actingAs($this->studentUser);
        $this->getJson('/api/mobile/features/student/transport')
            ->assertOk()
            ->assertJsonPath('student_id', $this->student->id)
            ->assertJsonPath('has_active_subscription', true);

        Sanctum::actingAs($this->parentUser);
        $this->getJson("/api/mobile/features/parent/children/{$this->student->id}/transport")
            ->assertOk()
            ->assertJsonPath('student_id', $this->student->id)
            ->assertJsonPath('has_active_subscription', true);

        $this->getJson("/api/mobile/features/parent/children/{$this->otherStudent->id}/transport")
            ->assertForbidden();
    }

    public function test_teacher_assigned_as_active_attendant_gets_mobile_access_only_for_assigned_trip(): void
    {
        // Teacher role has NO MANAGE_TRIPS permission
        $teacherRole = Role::firstOrCreate(['name' => 'معلم']);
        $teacherUser = User::create([
            'branch_id' => $this->branchA->id,
            'role_id' => $teacherRole->id,
            'name' => 'معلم مشرف باص',
            'username' => 't_' . uniqid(),
            'email' => 't_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $teacherEmp = Employee::create(['user_id' => $teacherUser->id, 'hire_date' => '2026-09-01']);

        // Unassigned teacher must be forbidden
        Sanctum::actingAs($teacherUser);
        $this->getJson('/api/mobile/features/transport/trips?date=2026-10-01')->assertForbidden();

        // Register teacher as active attendant and assign to tripA
        $attendant = TransportStaff::create([
            'branch_id' => $this->branchA->id,
            'employee_id' => $teacherEmp->id,
            'role_type' => TransportStaff::ROLE_ATTENDANT,
            'is_active' => true,
        ]);
        $this->tripA->update(['attendant_id' => $attendant->id]);

        // Now teacher can list, view, and start their assigned trip
        $this->getJson('/api/mobile/features/transport/trips?date=2026-10-01')
            ->assertOk()
            ->assertJsonCount(1, 'trips');

        $this->getJson("/api/mobile/features/transport/trips/{$this->tripA->id}")->assertOk();
        $this->postJson("/api/mobile/features/transport/trips/{$this->tripA->id}/start")->assertOk();

        // Deactivating the attendant record revokes mobile access immediately
        $attendant->update(['is_active' => false]);
        $this->getJson('/api/mobile/features/transport/trips?date=2026-10-01')->assertForbidden();
        $this->getJson("/api/mobile/features/transport/trips/{$this->tripA->id}")->assertForbidden();
    }
}
