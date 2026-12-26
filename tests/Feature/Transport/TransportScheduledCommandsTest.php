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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportScheduledCommandsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private TransportRoute $routeA;
    private TransportRoute $routeB;
    private Student $studentA;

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

        $yearB = AcademicYear::create([
            'branch_id' => $this->branchB->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $zoneA = TransportZone::create([
            'branch_id' => $this->branchA->id,
            'name' => 'منطقة أ',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ]);
        $vehicleA = TransportVehicle::create([
            'branch_id' => $this->branchA->id,
            'bus_number' => 'BUS-A1',
            'plate_number' => 'PLT-A1',
            'capacity' => 30,
            'status' => TransportVehicle::STATUS_ACTIVE,
        ]);
        $this->routeA = TransportRoute::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'transport_zone_id' => $zoneA->id,
            'vehicle_id' => $vehicleA->id,
            'name' => 'مسار أ',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);
        $stopA = TransportStop::create(['route_id' => $this->routeA->id, 'name' => 'محطة أ1', 'sort_order' => 1]);

        $role = Role::firstOrCreate(['name' => 'طالب']);
        $studentUser = User::create([
            'branch_id' => $this->branchA->id,
            'role_id' => $role->id,
            'name' => 'طالب أ',
            'username' => 'stu_' . uniqid(),
            'email' => 'stu_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $this->studentA = Student::create(['user_id' => $studentUser->id]);

        StudentTransportSubscription::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'student_id' => $this->studentA->id,
            'route_id' => $this->routeA->id,
            'transport_zone_id' => $zoneA->id,
            'pickup_stop_id' => $stopA->id,
            'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            'fee_amount' => 2000,
            'status' => StudentTransportSubscription::STATUS_ACTIVE,
        ]);

        $zoneB = TransportZone::create([
            'branch_id' => $this->branchB->id,
            'name' => 'منطقة ب',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ]);
        $this->routeB = TransportRoute::create([
            'branch_id' => $this->branchB->id,
            'academic_year_id' => $yearB->id,
            'transport_zone_id' => $zoneB->id,
            'name' => 'مسار ب',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);
    }

    public function test_generate_daily_trips_command_generates_morning_and_evening_trips_on_working_day(): void
    {
        // 2026-12-27 is a Sunday (working day)
        $date = '2026-12-27';

        $exitCode = Artisan::call('transport:generate-daily-trips', [
            '--date' => $date,
            '--branch' => $this->branchA->id,
        ]);

        $this->assertSame(0, $exitCode);

        $trips = TransportTrip::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branchA->id)
            ->whereDate('trip_date', $date)
            ->get();

        $this->assertCount(2, $trips);
        $this->assertEqualsCanonicalizing(
            [TransportTrip::PERIOD_MORNING, TransportTrip::PERIOD_EVENING],
            $trips->pluck('period')->all()
        );

        foreach ($trips as $trip) {
            $this->assertSame(
                1,
                TransportTripAttendance::where('trip_id', $trip->id)
                    ->where('student_id', $this->studentA->id)
                    ->count()
            );
        }
    }

    public function test_generate_daily_trips_command_skips_non_working_days_and_outside_academic_year_unless_forced(): void
    {
        // 2026-12-25 is a Friday (non-working day)
        $friday = '2026-12-25';

        Artisan::call('transport:generate-daily-trips', [
            '--date' => $friday,
            '--branch' => $this->branchA->id,
        ]);

        $this->assertSame(
            0,
            TransportTrip::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $this->branchA->id)
                ->whereDate('trip_date', $friday)
                ->count()
        );

        // Outside academic year (before start_date)
        $beforeYear = '2026-08-20';
        Artisan::call('transport:generate-daily-trips', [
            '--date' => $beforeYear,
            '--branch' => $this->branchA->id,
        ]);

        $this->assertSame(
            0,
            TransportTrip::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $this->branchA->id)
                ->whereDate('trip_date', $beforeYear)
                ->count()
        );

        // --force bypasses weekend and date range checks
        Artisan::call('transport:generate-daily-trips', [
            '--date' => $friday,
            '--branch' => $this->branchA->id,
            '--force' => true,
        ]);

        $this->assertSame(
            2,
            TransportTrip::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $this->branchA->id)
                ->whereDate('trip_date', $friday)
                ->count()
        );
    }

    public function test_generate_daily_trips_command_is_idempotent_and_supports_branch_and_period_filters(): void
    {
        // 2026-12-28 is a Monday
        $date = '2026-12-28';

        Artisan::call('transport:generate-daily-trips', [
            '--date' => $date,
            '--branch' => $this->branchA->id,
            '--period' => TransportTrip::PERIOD_MORNING,
        ]);

        // Re-run with same parameters -> must stay 1 trip, and branchB must remain untouched (0)
        Artisan::call('transport:generate-daily-trips', [
            '--date' => $date,
            '--branch' => $this->branchA->id,
            '--period' => TransportTrip::PERIOD_MORNING,
        ]);

        $this->assertSame(
            1,
            TransportTrip::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $this->branchA->id)
                ->whereDate('trip_date', $date)
                ->count()
        );

        $this->assertSame(
            0,
            TransportTrip::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $this->branchB->id)
                ->whereDate('trip_date', $date)
                ->count()
        );

        // Invalid period returns failure exit code
        $invalidExit = Artisan::call('transport:generate-daily-trips', [
            '--date' => $date,
            '--period' => 'midnight',
        ]);
        $this->assertSame(1, $invalidExit);
    }
}
