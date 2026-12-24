<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Services\Transport\TransportTripService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransportTripController extends Controller
{
    use ResolvesTransportBranch;

    public function __construct(
        private readonly TransportTripService $tripService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $tripDate = $request->input('date', Carbon::today()->toDateString());
        $search = trim((string) $request->input('search', ''));

        $baseDateQuery = TransportTrip::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($tripDate, fn ($q) => $q->whereDate('trip_date', $tripDate));

        $inProgressTripIds = (clone $baseDateQuery)
            ->where('status', TransportTrip::STATUS_IN_PROGRESS)
            ->pluck('id');

        $stats = [
            'total' => (clone $baseDateQuery)->count(),
            'scheduled' => (clone $baseDateQuery)->where('status', TransportTrip::STATUS_SCHEDULED)->count(),
            'in_progress' => $inProgressTripIds->count(),
            'completed' => (clone $baseDateQuery)->where('status', TransportTrip::STATUS_COMPLETED)->count(),
            'currently_boarded' => $inProgressTripIds->isEmpty()
                ? 0
                : TransportTripAttendance::whereIn('trip_id', $inProgressTripIds)
                    ->where('status', TransportTripAttendance::STATUS_BOARDED)
                    ->count(),
        ];

        $trips = (clone $baseDateQuery)
            ->with([
                'route:id,name,code',
                'vehicle:id,bus_number,school_bus_number,plate_number,capacity',
                'driver.employee.user:id,name,phone',
                'attendant.employee.user:id,name,phone',
            ])
            ->withCount([
                'attendances',
                'attendances as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'attendances as boarded_count' => fn ($q) => $q->where('status', 'boarded'),
                'attendances as dropped_count' => fn ($q) => $q->where('status', 'dropped_off'),
                'attendances as absent_count' => fn ($q) => $q->where('status', 'absent'),
            ])
            ->when($request->filled('period'), fn ($q) => $q->where('period', $request->input('period')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->whereHas('route', function ($rq) use ($search) {
                        $rq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })->orWhereHas('vehicle', function ($vq) use ($search) {
                        $vq->where('bus_number', 'like', "%{$search}%")
                            ->orWhere('school_bus_number', 'like', "%{$search}%")
                            ->orWhere('plate_number', 'like', "%{$search}%");
                    });
                });
            })
            ->orderBy('period')
            ->orderBy('route_id')
            ->get();

        return Inertia::render('Transport/Trips/Index', [
            'trips' => $trips,
            'stats' => $stats,
            'filters' => [
                'date' => $tripDate,
                'period' => $request->input('period', ''),
                'status' => $request->input('status', ''),
                'search' => $search,
            ],
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function show(TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $trip->load([
            'route:id,name,code,route_type',
            'vehicle:id,bus_number,school_bus_number,plate_number,capacity',
            'driver.employee.user:id,name,phone',
            'attendant.employee.user:id,name,phone',
            'attendances' => fn ($q) => $q->with([
                'student.user:id,name,phone',
                'stop:id,name,sort_order,morning_time,evening_time',
                'recorder:id,name',
            ]),
        ]);

        $trip->setRelation(
            'attendances',
            $trip->attendances
                ->sortBy(fn ($a) => [$a->stop?->sort_order ?? PHP_INT_MAX, $a->id])
                ->values()
        );

        $vehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $trip->branch_id)
            ->where('status', TransportVehicle::STATUS_ACTIVE)
            ->orderBy('bus_number')
            ->get(['id', 'bus_number', 'school_bus_number', 'plate_number', 'capacity', 'driver_id']);

        $drivers = TransportStaff::withoutGlobalScope('branch_isolation')
            ->with('employee.user:id,name,phone')
            ->where('branch_id', $trip->branch_id)
            ->where('role_type', TransportStaff::ROLE_DRIVER)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $attendants = TransportStaff::withoutGlobalScope('branch_isolation')
            ->with('employee.user:id,name,phone')
            ->where('branch_id', $trip->branch_id)
            ->where('role_type', TransportStaff::ROLE_ATTENDANT)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return Inertia::render('Transport/Trips/Show', [
            'trip' => $trip,
            'vehicles' => $vehicles,
            'drivers' => $drivers,
            'attendants' => $attendants,
        ]);
    }

    public function generate(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        if (!$academicYearId) {
            return back()->withErrors(['academic_year_id' => 'لا توجد سنة دراسية نشطة لهذا الفرع.']);
        }

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'period' => ['nullable', Rule::in([TransportTrip::PERIOD_MORNING, TransportTrip::PERIOD_EVENING])],
        ]);

        $trips = $this->tripService->generateDailyTrips(
            $branchId,
            $academicYearId,
            $validated['date'],
            $validated['period'] ?? null,
            (int) auth()->id()
        );

        return back()->with('success', "تم تجهيز ({$trips->count()}) رحلة ليوم {$validated['date']}.");
    }

    public function start(TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $this->tripService->startTrip($trip);

        return back()->with('success', 'تم بدء الرحلة بنجاح.');
    }

    public function recordAttendance(Request $request, TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'status' => ['required', Rule::in(['pending', 'boarded', 'dropped_off', 'absent'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->tripService->recordAttendance(
            $trip,
            (int) $validated['student_id'],
            $validated['status'],
            (int) auth()->id(),
            $validated['notes'] ?? null
        );

        return back()->with('success', 'تم تحديث حالة الطالب بنجاح.');
    }

    public function scanQr(Request $request, TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $validated = $request->validate([
            'qr_code' => ['required', 'string', 'max:100'],
        ]);

        $attendance = $this->tripService->recordQrScan($trip, $validated['qr_code'], (int) auth()->id());

        $label = $attendance->status === 'boarded' ? 'صعود' : 'نزول';

        return back()->with('success', "تم تسجيل ({$label}) الطالب بنجاح عبر QR.");
    }

    public function complete(Request $request, TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $confirmCleared = $request->boolean('confirm_bus_cleared', true);
        $this->tripService->completeTrip($trip, $confirmCleared);

        return back()->with('success', 'تم إغلاق الرحلة وتأكيد خلو الحافلة من الطلاب.');
    }

    public function dropAllBoarded(TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $count = $this->tripService->dropAllBoarded($trip, (int) auth()->id());

        return back()->with('success', "تم تسجيل نزول ({$count}) طالب بنجاح.");
    }

    public function reassign(Request $request, TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $validated = $request->validate([
            'vehicle_id' => ['nullable', 'exists:transport_vehicles,id'],
            'driver_id' => ['nullable', 'exists:transport_staff,id'],
            'attendant_id' => ['nullable', 'exists:transport_staff,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->tripService->reassignResources($trip, $validated);

        return back()->with('success', 'تم تحديث موارد هذه الرحلة بنجاح.');
    }

    public function cancel(Request $request, TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->tripService->cancelTrip($trip, $validated['notes'] ?? null);

        return back()->with('success', 'تم إلغاء الرحلة بنجاح.');
    }
}
