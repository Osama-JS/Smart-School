<?php

namespace Tests\Feature\Transport;

use App\Http\Controllers\Transport\TransportReportController;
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
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportReportAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $yearActive;
    private AcademicYear $yearOld;
    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['name' => 'فرع التقارير', 'is_active' => true]);
        $this->yearOld = AcademicYear::create([
            'branch_id' => $this->branch->id, 'name' => '2025-2026',
            'start_date' => '2025-09-01', 'end_date' => '2026-06-30',
            'working_days' => ['Sunday'], 'is_active' => false,
        ]);
        $this->yearActive = AcademicYear::create([
            'branch_id' => $this->branch->id, 'name' => '2026-2027',
            'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            'working_days' => ['Sunday'], 'is_active' => true,
        ]);

        $this->supervisor = $this->makeUser('مشرف نقل', 'مشرف تقارير');
        $this->actingAs($this->supervisor);
    }

    private function makeUser(string $roleName, string $name): User
    {
        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => Role::firstOrCreate(['name' => $roleName])->id,
            'name' => $name,
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function captureStream($response): string
    {
        ob_start();
        $response->sendContent();
        return (string) ob_get_clean();
    }

    public function test_csv_sanitizes_formulas_localizes_labels_and_scopes_academic_year(): void
    {
        $bus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'B-10', 'plate_number' => 'P-10',
            'capacity' => 30, 'status' => 'active',
        ]);
        $routeActive = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'name' => 'مسار نشط', 'route_type' => 'both', 'vehicle_id' => $bus->id, 'is_active' => true,
        ]);
        $routeOld = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearOld->id,
            'name' => 'مسار قديم', 'route_type' => 'both', 'vehicle_id' => $bus->id, 'is_active' => true,
        ]);
        $stop1 = TransportStop::create(['route_id' => $routeActive->id, 'name' => 'محطة 1', 'sort_order' => 1, 'is_active' => true]);

        $stuFormula = Student::create(['user_id' => $this->makeUser('طالب', '=CMD|calc')->id, 'transport_subscription' => true]);
        $stuOld = Student::create(['user_id' => $this->makeUser('طالب', 'طالب قديم')->id, 'transport_subscription' => true]);

        StudentTransportSubscription::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'student_id' => $stuFormula->id, 'route_id' => $routeActive->id, 'pickup_stop_id' => $stop1->id,
            'direction' => 'round_trip', 'status' => 'active',
        ]);
        StudentTransportSubscription::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearOld->id,
            'student_id' => $stuOld->id, 'route_id' => $routeOld->id,
            'direction' => 'pickup_only', 'status' => 'active',
        ]);

        $ctrl = app(TransportReportController::class);
        $csv = $this->captureStream($ctrl->exportRosterCsv(Request::create('/transport/reports/roster/csv', 'GET', [
            'branch_id' => $this->branch->id,
        ])));

        $this->assertStringContainsString("'=CMD|calc", $csv);
        $this->assertStringContainsString('ذهاب وعودة', $csv);
        $this->assertStringNotContainsString('round_trip', $csv);
        $this->assertStringNotContainsString('طالب قديم', $csv);

        // Trip attendance localization & formula sanitization
        $trip = TransportTrip::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'route_id' => $routeActive->id, 'vehicle_id' => $bus->id,
            'trip_date' => Carbon::today()->toDateString(), 'period' => 'morning', 'status' => 'in_progress',
        ]);
        TransportTripAttendance::create([
            'trip_id' => $trip->id, 'student_id' => $stuFormula->id, 'stop_id' => $stop1->id,
            'status' => 'boarded', 'notes' => '+SUM(A1:A2)',
        ]);

        $attCsv = $this->captureStream($ctrl->exportTripAttendanceCsv(Request::create('/transport/reports/trip-attendance/csv', 'GET', [
            'branch_id' => $this->branch->id,
            'route_id' => $routeActive->id,
            'period' => 'morning',
        ])));

        $this->assertStringContainsString('صعد الحافلة', $attCsv);
        $this->assertStringNotContainsString(',boarded,', $attCsv);
        $this->assertStringContainsString("'+SUM(A1:A2)", $attCsv);
    }

    public function test_documents_csv_filters_expired_and_expiring_soon(): void
    {
        TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'EXP-1', 'plate_number' => 'P1',
            'capacity' => 25, 'status' => 'active',
            'card_expiry_date' => Carbon::today()->subDays(5),
        ]);
        TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'SOON-1', 'plate_number' => 'P2',
            'capacity' => 25, 'status' => 'active',
            'license_expiry_date' => Carbon::today()->addDays(10),
        ]);
        TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'OK-1', 'plate_number' => 'P3',
            'capacity' => 25, 'status' => 'active',
            'card_expiry_date' => Carbon::today()->addDays(120),
            'license_expiry_date' => Carbon::today()->addDays(120),
            'insurance_expiry_date' => Carbon::today()->addDays(120),
        ]);

        $ctrl = app(TransportReportController::class);
        $csv = $this->captureStream($ctrl->exportDocumentsCsv(Request::create('/transport/reports/documents/csv', 'GET', [
            'branch_id' => $this->branch->id,
            'status' => 'issues',
        ])));

        $this->assertStringContainsString('EXP-1', $csv);
        $this->assertStringContainsString('SOON-1', $csv);
        $this->assertStringNotContainsString('OK-1', $csv);
        $this->assertStringContainsString('منتهية', $csv);
        $this->assertStringContainsString('قريبة الانتهاء', $csv);
    }

    public function test_vehicles_fees_and_grade_reports_export_clean_csv(): void
    {
        $section = \App\Models\Section::create(['branch_id' => $this->branch->id, 'name' => 'ابتدائي']);
        $grade = \App\Models\Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'الصف الأول']);
        $div = \App\Models\Division::create([
            'branch_id' => $this->branch->id, 'grade_id' => $grade->id,
            'academic_year_id' => $this->yearActive->id, 'name' => 'أ', 'max_students' => 30,
        ]);

        $bus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'V-50', 'school_bus_number' => '505',
            'plate_number' => 'PV-50', 'capacity' => 25, 'status' => 'active',
        ]);
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'name' => 'مسار النخيل', 'route_type' => 'both', 'vehicle_id' => $bus->id, 'is_active' => true,
        ]);
        $stu = Student::create(['user_id' => $this->makeUser('طالب', 'سالم علي')->id, 'transport_subscription' => true]);
        $enr = \App\Models\Enrollment::create([
            'student_id' => $stu->id, 'division_id' => $div->id,
            'academic_year_id' => $this->yearActive->id, 'status' => 'active',
        ]);
        StudentTransportSubscription::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'student_id' => $stu->id, 'enrollment_id' => $enr->id, 'route_id' => $route->id,
            'direction' => 'round_trip', 'agreed_fee' => 2500, 'status' => 'active',
        ]);

        $ctrl = app(TransportReportController::class);

        $vehCsv = $this->captureStream($ctrl->exportVehiclesCsv(Request::create('/x', 'GET', ['branch_id' => $this->branch->id])));
        $this->assertStringContainsString('V-50', $vehCsv);
        $this->assertStringContainsString('نشطة', $vehCsv);

        $feesCsv = $this->captureStream($ctrl->exportSubscribersFeesCsv(Request::create('/x', 'GET', ['branch_id' => $this->branch->id])));
        $this->assertStringContainsString('2500.00', $feesCsv);
        $this->assertStringContainsString('الإجمالي', $feesCsv);

        $gradeCsv = $this->captureStream($ctrl->exportSubscribersByGradeCsv(Request::create('/x', 'GET', [
            'branch_id' => $this->branch->id, 'grade_id' => $grade->id,
        ])));
        $this->assertStringContainsString('سالم علي', $gradeCsv);
        $this->assertStringContainsString('الصف الأول', $gradeCsv);
    }

    public function test_detailed_subscribers_report_includes_parent_stops_and_filters(): void
    {
        $bus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'DT-1', 'plate_number' => 'PDT-1',
            'capacity' => 30, 'status' => 'active',
        ]);
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'name' => 'مسار تفصيلي', 'route_type' => 'both', 'vehicle_id' => $bus->id, 'is_active' => true,
        ]);
        $stop1 = TransportStop::create(['route_id' => $route->id, 'name' => 'محطة الفجر', 'sort_order' => 1, 'morning_time' => '06:45:00', 'evening_time' => '13:30:00', 'is_active' => true]);

        $parent = $this->makeUser('ولي أمر', 'والد سالم');
        $parent->update(['phone' => '0559998877']);
        $stu = Student::create(['user_id' => $this->makeUser('طالب', 'سالم التفصيلي')->id, 'transport_subscription' => true]);
        $stu->parents()->attach($parent->id, ['relationship_type' => 'father']);

        StudentTransportSubscription::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'student_id' => $stu->id, 'route_id' => $route->id,
            'pickup_stop_id' => $stop1->id, 'dropoff_stop_id' => $stop1->id,
            'direction' => 'round_trip', 'seat_number' => '4', 'agreed_fee' => 1800,
            'status' => 'active', 'notes' => '=HYPERLINK("bad")',
        ]);

        $ctrl = app(TransportReportController::class);
        $csv = $this->captureStream($ctrl->exportSubscribersDetailedCsv(Request::create('/x', 'GET', [
            'branch_id' => $this->branch->id, 'vehicle_id' => $bus->id, 'direction' => 'round_trip',
        ])));

        $this->assertStringContainsString('والد سالم', $csv);
        $this->assertStringContainsString('0559998877', $csv);
        $this->assertStringContainsString('06:45', $csv);
        $this->assertStringContainsString('1800.00', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_unassigned_fees_and_attendance_departure_reports(): void
    {
        $bus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'UA-1', 'plate_number' => 'PUA-1',
            'capacity' => 30, 'status' => 'active',
        ]);
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'name' => 'مسار اختبار', 'route_type' => 'both', 'vehicle_id' => $bus->id, 'is_active' => true,
        ]);

        $stuAssigned = Student::create(['user_id' => $this->makeUser('طالب', 'موزع على باص')->id, 'transport_subscription' => true]);
        $stuUnassignedFlag = Student::create(['user_id' => $this->makeUser('طالب', 'غير موزع بعلامة')->id, 'transport_subscription' => true]);

        StudentTransportSubscription::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'student_id' => $stuAssigned->id, 'route_id' => $route->id, 'direction' => 'round_trip', 'status' => 'active',
        ]);

        $ctrl = app(TransportReportController::class);
        $uaCsv = $this->captureStream($ctrl->exportUnassignedFeesCsv(Request::create('/x', 'GET', [
            'branch_id' => $this->branch->id,
        ])));

        $this->assertStringContainsString('غير موزع بعلامة', $uaCsv);
        $this->assertStringNotContainsString('موزع على باص', $uaCsv);

        $trip = TransportTrip::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'route_id' => $route->id, 'vehicle_id' => $bus->id,
            'trip_date' => Carbon::today()->toDateString(), 'period' => 'morning', 'status' => 'completed',
        ]);
        TransportTripAttendance::create(['trip_id' => $trip->id, 'student_id' => $stuAssigned->id, 'status' => 'dropped_off']);

        $attCsv = $this->captureStream($ctrl->exportTripAttendanceCsv(Request::create('/x', 'GET', [
            'branch_id' => $this->branch->id, 'status' => 'dropped_off',
        ])));
        $this->assertStringContainsString('UA-1', $attCsv);
        $this->assertStringContainsString('نزل بأمان', $attCsv);
    }

    public function test_bus_placards_and_non_subscribers_cards_views_render(): void
    {
        $bus = TransportVehicle::create([
            'branch_id' => $this->branch->id, 'bus_number' => 'PL-9', 'school_bus_number' => '909',
            'plate_number' => 'PPL-9', 'capacity' => 30, 'status' => 'active',
        ]);
        $route = TransportRoute::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'name' => 'مسار اللوحة', 'route_type' => 'both', 'vehicle_id' => $bus->id, 'is_active' => true,
        ]);
        TransportStop::create(['route_id' => $route->id, 'name' => 'محطة اللوحة 1', 'sort_order' => 1, 'is_active' => true]);

        $stuSub = Student::create(['user_id' => $this->makeUser('طالب', 'أحمد الراكب')->id, 'transport_subscription' => true]);
        $stuNon = Student::create(['user_id' => $this->makeUser('طالب', 'خالد المستقل')->id, 'transport_subscription' => false]);
        StudentTransportSubscription::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->yearActive->id,
            'student_id' => $stuSub->id, 'route_id' => $route->id, 'direction' => 'round_trip', 'status' => 'active',
        ]);

        $ctrl = app(TransportReportController::class);
        $placRef = new \ReflectionMethod($ctrl, 'getBusPlacards');
        $placRef->setAccessible(true);
        $placards = $placRef->invoke($ctrl, $this->branch->id, $this->yearActive->id, 0, $bus->id);
        $this->assertCount(1, $placards);
        $this->assertStringContainsString('PL-9', view('pdf.transport.bus-placards', ['routes' => $placards])->render());

        $nonRef = new \ReflectionMethod($ctrl, 'getNonSubscribers');
        $nonRef->setAccessible(true);
        $nonSubs = $nonRef->invoke($ctrl, $this->branch->id, $this->yearActive->id, 0, 0, 0);
        $nonHtml = view('pdf.transport.non-subscribers-cards', ['students' => $nonSubs])->render();
        $this->assertStringContainsString('خالد المستقل', $nonHtml);
        $this->assertStringNotContainsString('أحمد الراكب', $nonHtml);
    }
}
