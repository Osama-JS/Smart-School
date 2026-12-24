<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use App\Support\TransportPermissions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TransportMonitoringController extends Controller
{
    use ResolvesTransportBranch;

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $tripDate = $request->input('date', Carbon::today()->toDateString());
        $tab = in_array($request->input('tab'), ['movements', 'fleet_status'], true)
            ? $request->input('tab')
            : 'movements';

        $filters = [
            'date' => $tripDate,
            'period' => (string) $request->input('period', ''),
            'movement_status' => (string) $request->input('movement_status', ''),
            'search' => trim((string) $request->input('search', '')),
            'fleet_search' => trim((string) $request->input('fleet_search', '')),
            'operational_status' => (string) $request->input('operational_status', ''),
            'docs_status' => (string) $request->input('docs_status', ''),
            'occupancy_status' => (string) $request->input('occupancy_status', ''),
        ];

        $vehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->with([
                'driver.employee.user:id,name,phone,role_id',
                'driver.employee.user.role:id,name',
                'driver.employee.user.role.permissions:id,name',
                'driver.employee.jobGrade:id,name',
                'routes' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->where('is_active', true)
                    ->select('id', 'name', 'code', 'is_active', 'vehicle_id', 'route_type')
                    ->withCount('activeSubscriptions'),
            ])
            ->where('branch_id', $branchId)
            ->orderBy('bus_number')
            ->get();

        $trips = TransportTrip::withoutGlobalScope('branch_isolation')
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
            ->where('branch_id', $branchId)
            ->whereDate('trip_date', $tripDate)
            ->get();

        $statusPriority = [
            TransportTrip::STATUS_IN_PROGRESS => 1,
            TransportTrip::STATUS_SCHEDULED => 2,
            TransportTrip::STATUS_COMPLETED => 3,
            TransportTrip::STATUS_CANCELLED => 4,
        ];

        $sortedTrips = $trips->sortBy(fn (TransportTrip $t) => [
            $statusPriority[$t->status] ?? 9,
            $t->period === TransportTrip::PERIOD_MORNING ? 1 : 2,
            $t->id,
        ])->values();

        $activeTripVehicleIds = $sortedTrips
            ->where('status', TransportTrip::STATUS_IN_PROGRESS)
            ->pluck('vehicle_id')
            ->filter()
            ->unique()
            ->all();

        $anyTripVehicleIds = $sortedTrips
            ->pluck('vehicle_id')
            ->filter()
            ->unique()
            ->all();

        // Also check today's in-progress trips when viewing another date for fleet operational status
        $todayInProgressVehicleIds = $tripDate === Carbon::today()->toDateString()
            ? $activeTripVehicleIds
            : TransportTrip::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereDate('trip_date', Carbon::today()->toDateString())
                ->where('status', TransportTrip::STATUS_IN_PROGRESS)
                ->pluck('vehicle_id')
                ->filter()
                ->unique()
                ->all();

        $onTripVehicleIds = array_values(array_unique(array_merge($activeTripVehicleIds, $todayInProgressVehicleIds)));

        // ── Tab 1: Movements ──
        $allMovements = collect();

        foreach ($sortedTrips as $trip) {
            $durationMinutes = null;
            if ($trip->started_at) {
                $end = $trip->completed_at ?? ($trip->status === TransportTrip::STATUS_IN_PROGRESS ? now() : null);
                if ($end) {
                    $durationMinutes = max(0, (int) $trip->started_at->diffInMinutes($end));
                }
            }

            $allMovements->push([
                'row_key' => 'trip-' . $trip->id,
                'trip_id' => $trip->id,
                'vehicle_id' => $trip->vehicle_id,
                'bus_number' => $trip->vehicle?->bus_number ?? '—',
                'school_bus_number' => $trip->vehicle?->school_bus_number,
                'plate_number' => $trip->vehicle?->plate_number ?? '—',
                'capacity' => (int) ($trip->vehicle?->capacity ?? 0),
                'route_id' => $trip->route_id,
                'route_name' => $trip->route?->name ?? '—',
                'route_code' => $trip->route?->code,
                'period' => $trip->period,
                'trip_date' => optional($trip->trip_date)->format('Y-m-d'),
                'driver_name' => $trip->driver?->employee?->user?->name ?? '—',
                'attendant_name' => $trip->attendant?->employee?->user?->name ?? '—',
                'movement_status' => $trip->status,
                'started_at' => $trip->started_at?->format('H:i'),
                'completed_at' => $trip->completed_at?->format('H:i'),
                'duration_minutes' => $durationMinutes,
                'all_students_cleared' => (bool) $trip->all_students_cleared,
                'attendances_count' => (int) $trip->attendances_count,
                'pending_count' => (int) $trip->pending_count,
                'boarded_count' => (int) $trip->boarded_count,
                'dropped_count' => (int) $trip->dropped_count,
                'absent_count' => (int) $trip->absent_count,
            ]);
        }

        // Active vehicles with NO trip on the selected date
        $vehiclesWithoutTrip = $vehicles
            ->where('status', TransportVehicle::STATUS_ACTIVE)
            ->reject(fn (TransportVehicle $v) => in_array($v->id, $anyTripVehicleIds, true));

        foreach ($vehiclesWithoutTrip as $v) {
            $allMovements->push([
                'row_key' => 'bus-' . $v->id,
                'trip_id' => null,
                'vehicle_id' => $v->id,
                'bus_number' => $v->bus_number,
                'school_bus_number' => $v->school_bus_number,
                'plate_number' => $v->plate_number,
                'capacity' => (int) $v->capacity,
                'route_id' => $v->routes->first()?->id,
                'route_name' => $v->routes->pluck('name')->implode('، ') ?: 'غير مرتبطة بمسار',
                'route_code' => null,
                'period' => null,
                'trip_date' => $tripDate,
                'driver_name' => $v->driver?->employee?->user?->name ?? '—',
                'attendant_name' => '—',
                'movement_status' => 'no_trip',
                'started_at' => null,
                'completed_at' => null,
                'duration_minutes' => null,
                'all_students_cleared' => false,
                'attendances_count' => 0,
                'pending_count' => 0,
                'boarded_count' => 0,
                'dropped_count' => 0,
                'absent_count' => 0,
            ]);
        }

        $movementsStats = [
            'on_road' => $sortedTrips->where('status', TransportTrip::STATUS_IN_PROGRESS)->count(),
            'currently_boarded' => (int) $sortedTrips
                ->where('status', TransportTrip::STATUS_IN_PROGRESS)
                ->sum('boarded_count'),
            'completed' => $sortedTrips->where('status', TransportTrip::STATUS_COMPLETED)->count(),
            'scheduled' => $sortedTrips->where('status', TransportTrip::STATUS_SCHEDULED)->count(),
            'no_trip' => $vehiclesWithoutTrip->count(),
        ];

        $filteredMovements = $allMovements->filter(function (array $row) use ($filters) {
            if ($filters['period'] !== '' && $row['period'] !== $filters['period']) {
                return false;
            }
            if ($filters['movement_status'] !== '' && $row['movement_status'] !== $filters['movement_status']) {
                return false;
            }
            if ($filters['search'] !== '') {
                $q = mb_strtolower($filters['search']);
                $haystack = implode(' ', array_filter([
                    $row['bus_number'],
                    $row['school_bus_number'],
                    $row['plate_number'],
                    $row['route_name'],
                    $row['route_code'],
                    $row['driver_name'],
                    $row['attendant_name'],
                ]));
                if (!str_contains(mb_strtolower($haystack), $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        // ── Tab 2: Fleet Status ──
        $allFleet = $vehicles->map(function (TransportVehicle $v) use ($onTripVehicleIds) {
            $activeRoutes = $v->routes;
            $occupied = (int) ($activeRoutes->max('active_subscriptions_count') ?? 0);
            $capacity = (int) $v->capacity;
            $occupancyPct = $capacity > 0 ? round(($occupied / $capacity) * 100, 1) : 0;

            $occupancyStatus = $occupancyPct >= 100
                ? 'full'
                : ($occupancyPct >= 90 ? 'near_full' : 'available');

            $isOnTrip = in_array($v->id, $onTripVehicleIds, true);
            if ($isOnTrip) {
                $operationalStatus = 'on_trip';
            } elseif ($v->status !== TransportVehicle::STATUS_ACTIVE) {
                $operationalStatus = 'inactive';
            } elseif ($activeRoutes->isEmpty()) {
                $operationalStatus = 'unassigned';
            } else {
                $operationalStatus = 'ready';
            }

            $driverUser = $v->driver?->employee?->user;
            $driverHasTripsPerm = (bool) ($driverUser?->is_active ?? false)
                && (($v->driver?->is_active ?? false) || ($driverUser?->hasPermission(TransportPermissions::MANAGE_TRIPS) ?? false));
            $docsAlert = $v->documents_alert_status;
            $needsAttention = in_array($docsAlert, [TransportVehicle::DOC_EXPIRED, TransportVehicle::DOC_EXPIRING_SOON], true)
                || !$v->driver
                || ($v->driver && !$driverHasTripsPerm);

            return [
                'id' => $v->id,
                'bus_number' => $v->bus_number,
                'school_bus_number' => $v->school_bus_number,
                'plate_number' => $v->plate_number,
                'model' => $v->model,
                'manufacture_year' => $v->manufacture_year,
                'capacity' => $capacity,
                'occupied_seats' => $occupied,
                'occupancy_pct' => $occupancyPct,
                'occupancy_status' => $occupancyStatus,
                'status' => $v->status,
                'operational_status' => $operationalStatus,
                'card_status' => $v->card_status,
                'card_expiry_date' => $v->card_expiry_date?->format('Y-m-d'),
                'license_status' => $v->license_status,
                'license_expiry_date' => $v->license_expiry_date?->format('Y-m-d'),
                'insurance_status' => $v->insurance_status,
                'insurance_expiry_date' => $v->insurance_expiry_date?->format('Y-m-d'),
                'documents_alert_status' => $docsAlert,
                'driver' => $v->driver ? [
                    'id' => $v->driver->id,
                    'name' => $v->driver->employee?->user?->name ?? '—',
                    'phone' => $v->driver->emergency_phone ?: $v->driver->employee?->user?->phone,
                    'job_grade_name' => $v->driver->employee?->jobGrade?->name,
                    'license_status' => $v->driver->license_status,
                    'license_expiry_date' => $v->driver->license_expiry_date?->format('Y-m-d'),
                    'has_trips_permission' => $driverHasTripsPerm,
                ] : null,
                'routes' => $activeRoutes->map(fn ($r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'code' => $r->code,
                    'active_subscriptions_count' => (int) $r->active_subscriptions_count,
                ])->values()->all(),
                'needs_attention' => $needsAttention,
            ];
        })->values();

        $fleetStats = [
            'total' => $allFleet->count(),
            'ready' => $allFleet->where('operational_status', 'ready')->count(),
            'on_trip' => $allFleet->where('operational_status', 'on_trip')->count(),
            'inactive' => $allFleet->where('operational_status', 'inactive')->count(),
            'needs_attention' => $allFleet->where('needs_attention', true)->count(),
        ];

        $filteredFleet = $allFleet->filter(function (array $v) use ($filters) {
            if ($filters['operational_status'] !== '' && $v['operational_status'] !== $filters['operational_status']) {
                return false;
            }
            if ($filters['docs_status'] !== '' && $v['documents_alert_status'] !== $filters['docs_status']) {
                return false;
            }
            if ($filters['occupancy_status'] !== '' && $v['occupancy_status'] !== $filters['occupancy_status']) {
                return false;
            }
            if ($filters['fleet_search'] !== '') {
                $q = mb_strtolower($filters['fleet_search']);
                $haystack = implode(' ', array_filter([
                    $v['bus_number'],
                    $v['school_bus_number'],
                    $v['plate_number'],
                    $v['model'],
                    $v['driver']['name'] ?? '',
                    $v['driver']['job_grade_name'] ?? '',
                    collect($v['routes'])->pluck('name')->implode(' '),
                ]));
                if (!str_contains(mb_strtolower($haystack), $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        return Inertia::render('Transport/Monitoring/Index', [
            'tab' => $tab,
            'movements' => $filteredMovements,
            'movementsStats' => $movementsStats,
            'fleet' => $filteredFleet,
            'fleetStats' => $fleetStats,
            'filters' => $filters,
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }
}
