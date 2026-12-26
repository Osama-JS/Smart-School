<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Setting;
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
use App\Services\Transport\TransportTripService;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportAutomaticNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $manager;
    private User $parent;
    private Student $studentA;
    private Student $studentB;
    private TransportVehicle $vehicle;
    private TransportRoute $route;
    private TransportStop $stop;
    private TransportTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع النقل الاختباري', 'is_active' => true]);
        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->manager = $this->makeUser('مدير الفرع');
        $this->parent = $this->makeUser('ولي أمر');

        $this->studentA = $this->makeLinkedStudent($this->parent);
        $this->studentB = $this->makeLinkedStudent($this->parent);

        $zone = TransportZone::create([
            'branch_id' => $this->branch->id,
            'name' => 'المنطقة الشرقية',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ]);

        $this->vehicle = TransportVehicle::create([
            'branch_id' => $this->branch->id,
            'bus_number' => 'BUS-101',
            'plate_number' => 'ABC-1234',
            'capacity' => 30,
            'status' => TransportVehicle::STATUS_ACTIVE,
            'license_expiry_date' => now()->addMonths(6)->toDateString(),
            'insurance_expiry_date' => now()->addMonths(6)->toDateString(),
        ]);

        $this->route = TransportRoute::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'transport_zone_id' => $zone->id,
            'vehicle_id' => $this->vehicle->id,
            'name' => 'مسار الشرق',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        $this->stop = TransportStop::create([
            'route_id' => $this->route->id,
            'name' => 'محطة النخيل',
            'sort_order' => 1,
        ]);

        $this->trip = TransportTrip::create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'route_id' => $this->route->id,
            'vehicle_id' => $this->vehicle->id,
            'trip_date' => now()->toDateString(),
            'period' => TransportTrip::PERIOD_MORNING,
            'status' => TransportTrip::STATUS_SCHEDULED,
            'created_by' => $this->manager->id,
        ]);

        foreach ([$this->studentA, $this->studentB] as $student) {
            $sub = StudentTransportSubscription::create([
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'student_id' => $student->id,
                'route_id' => $this->route->id,
                'transport_zone_id' => $zone->id,
                'pickup_stop_id' => $this->stop->id,
                'direction' => StudentTransportSubscription::DIRECTION_ROUND_TRIP,
                'fee_amount' => 2000,
                'status' => StudentTransportSubscription::STATUS_ACTIVE,
            ]);

            TransportTripAttendance::create([
                'trip_id' => $this->trip->id,
                'student_id' => $student->id,
                'subscription_id' => $sub->id,
                'stop_id' => $this->stop->id,
                'status' => TransportTripAttendance::STATUS_PENDING,
            ]);
        }

        // Enable in_app only for deterministic DB assertions
        foreach ([
            'transport_trip_started',
            'transport_student_boarded',
            'transport_student_dropped_off',
            'transport_student_absent',
            'transport_trip_completed',
            'transport_document_expiry',
        ] as $key) {
            Setting::set("auto_notify_{$key}_enabled", '1', 'boolean');
            Setting::set("auto_notify_{$key}_channels", json_encode(['in_app']), 'json');
        }
    }

    private function makeUser(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'phone' => '050000' . random_int(1000, 9999),
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function makeLinkedStudent(User $parent): Student
    {
        $studentUser = $this->makeUser('طالب');
        $student = Student::create(['user_id' => $studentUser->id]);

        DB::table('parent_student')->insert([
            'parent_id' => $parent->id,
            'student_id' => $student->id,
            'relationship_type' => 'أب',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $student;
    }

    public function test_start_trip_and_complete_trip_notify_parents_once_per_parent(): void
    {
        $service = app(TransportTripService::class);

        $trip = $service->startTrip($this->trip);

        $startedCount = Notification::where('user_id', $this->parent->id)
            ->where('title', 'بدء رحلة الحافلة المدرسية')
            ->count();
        $this->assertSame(1, $startedCount);

        $service->completeTrip($trip, true);

        $completedCount = Notification::where('user_id', $this->parent->id)
            ->where('title', 'انتهاء رحلة الحافلة المدرسية')
            ->count();
        $this->assertSame(1, $completedCount);
    }

    public function test_record_attendance_and_qr_scan_notify_parents_without_duplicates(): void
    {
        $service = app(TransportTripService::class);
        $trip = $service->startTrip($this->trip);

        // Manual boarded -> notifies once
        $service->recordAttendance($trip, $this->studentA->id, TransportTripAttendance::STATUS_BOARDED, $this->manager->id);
        $this->assertSame(
            1,
            Notification::where('user_id', $this->parent->id)
                ->where('title', 'صعود الطالب إلى الحافلة المدرسية')
                ->count()
        );

        // Re-saving same status (e.g. adding notes) -> must NOT duplicate
        $service->recordAttendance($trip, $this->studentA->id, TransportTripAttendance::STATUS_BOARDED, $this->manager->id, 'ملاحظة');
        $this->assertSame(
            1,
            Notification::where('user_id', $this->parent->id)
                ->where('title', 'صعود الطالب إلى الحافلة المدرسية')
                ->count()
        );

        // Absent -> notifies once with warning type
        $service->recordAttendance($trip, $this->studentA->id, TransportTripAttendance::STATUS_ABSENT, $this->manager->id);
        $absentNotif = Notification::where('user_id', $this->parent->id)
            ->where('title', 'غياب الطالب عن الحافلة المدرسية')
            ->first();
        $this->assertNotNull($absentNotif);
        $this->assertSame('warning', $absentNotif->type);

        // QR scan studentB: boarded then dropped_off
        $service->recordQrScan($trip, "TRANSPORT:STU:{$this->studentB->id}", $this->manager->id);
        $this->assertSame(
            2,
            Notification::where('user_id', $this->parent->id)
                ->where('title', 'صعود الطالب إلى الحافلة المدرسية')
                ->count()
        );

        $service->recordQrScan($trip, "TRANSPORT:STU:{$this->studentB->id}", $this->manager->id);
        $this->assertSame(
            1,
            Notification::where('user_id', $this->parent->id)
                ->where('title', 'نزول الطالب من الحافلة المدرسية بسلام')
                ->count()
        );
    }

    public function test_drop_all_boarded_notifies_parents_of_dropped_students(): void
    {
        $service = app(TransportTripService::class);
        $trip = $service->startTrip($this->trip);

        $service->recordAttendance($trip, $this->studentA->id, TransportTripAttendance::STATUS_BOARDED, $this->manager->id);
        $service->recordAttendance($trip, $this->studentB->id, TransportTripAttendance::STATUS_BOARDED, $this->manager->id);

        $droppedCount = $service->dropAllBoarded($trip, $this->manager->id);
        $this->assertSame(2, $droppedCount);

        $this->assertSame(
            2,
            Notification::where('user_id', $this->parent->id)
                ->where('title', 'نزول الطالب من الحافلة المدرسية بسلام')
                ->count()
        );
    }

    public function test_disabled_notification_setting_suppresses_transport_notifications(): void
    {
        Setting::set('auto_notify_transport_student_boarded_enabled', '0', 'boolean');

        $service = app(TransportTripService::class);
        $trip = $service->startTrip($this->trip);

        $service->recordAttendance($trip, $this->studentA->id, TransportTripAttendance::STATUS_BOARDED, $this->manager->id);

        $this->assertSame(
            0,
            Notification::where('user_id', $this->parent->id)
                ->where('title', 'صعود الطالب إلى الحافلة المدرسية')
                ->count()
        );
    }

    public function test_check_transport_document_expiries_command_notifies_admins_and_deduplicates_daily(): void
    {
        $cacheKey = "transport_expiry_alert:{$this->branch->id}:" . now()->toDateString();
        Cache::forget($cacheKey);

        // Make vehicle have expired license and expiring insurance
        $this->vehicle->update([
            'license_expiry_date' => now()->subDays(5)->toDateString(),
            'insurance_expiry_date' => now()->addDays(10)->toDateString(),
        ]);

        // Add driver with expired license
        $driverUser = $this->makeUser('معلم');
        $employee = Employee::create([
            'user_id' => $driverUser->id,
            'branch_id' => $this->branch->id,
            'employee_number' => 'DRV-' . uniqid(),
            'hire_date' => now()->subYear()->toDateString(),
        ]);
        TransportStaff::create([
            'branch_id' => $this->branch->id,
            'employee_id' => $employee->id,
            'role_type' => TransportStaff::ROLE_DRIVER,
            'license_number' => 'LIC-999',
            'license_expiry_date' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);

        Artisan::call('transport:check-expiries', ['--branch' => $this->branch->id]);

        $alerts = Notification::where('user_id', $this->manager->id)
            ->where('title', 'تنبيه وثائق وتراخيص أسطول النقل')
            ->get();
        $this->assertCount(1, $alerts);
        $this->assertSame('warning', $alerts->first()->type);

        // Second run same day without --force must NOT send duplicate alert
        Artisan::call('transport:check-expiries', ['--branch' => $this->branch->id]);
        $this->assertSame(
            1,
            Notification::where('user_id', $this->manager->id)
                ->where('title', 'تنبيه وثائق وتراخيص أسطول النقل')
                ->count()
        );

        // Run with --force DOES send again
        Artisan::call('transport:check-expiries', ['--branch' => $this->branch->id, '--force' => true]);
        $this->assertSame(
            2,
            Notification::where('user_id', $this->manager->id)
                ->where('title', 'تنبيه وثائق وتراخيص أسطول النقل')
                ->count()
        );

        Cache::forget($cacheKey);
    }
}
