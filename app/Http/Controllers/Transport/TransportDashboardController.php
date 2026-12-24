<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TransportDashboardController extends Controller
{
    use ResolvesTransportBranch;

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);
        $today = Carbon::today()->toDateString();
        $expiryCutoff = Carbon::today()->addDays(30)->toDateString();

        $vehiclesQuery = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId);

        $totalVehicles = (clone $vehiclesQuery)->count();
        $activeVehicles = (clone $vehiclesQuery)->where('status', TransportVehicle::STATUS_ACTIVE)->count();
        $totalCapacity = (int) (clone $vehiclesQuery)->where('status', TransportVehicle::STATUS_ACTIVE)->sum('capacity');

        $routesCount = TransportRoute::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('is_active', true)
            ->count();

        $activeSubscriptions = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->count();

        $occupancyPercent = $totalCapacity > 0
            ? round(($activeSubscriptions / $totalCapacity) * 100, 1)
            : 0.0;

        $todayTripsQuery = TransportTrip::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->whereDate('trip_date', $today);

        $todayTripsSummary = [
            'total' => (clone $todayTripsQuery)->count(),
            'scheduled' => (clone $todayTripsQuery)->where('status', TransportTrip::STATUS_SCHEDULED)->count(),
            'in_progress' => (clone $todayTripsQuery)->where('status', TransportTrip::STATUS_IN_PROGRESS)->count(),
            'completed' => (clone $todayTripsQuery)->where('status', TransportTrip::STATUS_COMPLETED)->count(),
        ];

        $expiringVehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where(function ($q) use ($expiryCutoff) {
                $q->where(function ($sq) use ($expiryCutoff) {
                    $sq->whereNotNull('license_expiry_date')->whereDate('license_expiry_date', '<=', $expiryCutoff);
                })->orWhere(function ($sq) use ($expiryCutoff) {
                    $sq->whereNotNull('insurance_expiry_date')->whereDate('insurance_expiry_date', '<=', $expiryCutoff);
                })->orWhere(function ($sq) use ($expiryCutoff) {
                    $sq->whereNotNull('card_expiry_date')->whereDate('card_expiry_date', '<=', $expiryCutoff);
                });
            })
            ->select('id', 'bus_number', 'plate_number', 'card_expiry_date', 'license_expiry_date', 'insurance_expiry_date')
            ->orderBy('card_expiry_date')
            ->orderBy('license_expiry_date')
            ->limit(10)
            ->get();

        $expiringDrivers = TransportStaff::withoutGlobalScope('branch_isolation')
            ->with('employee.user:id,name')
            ->where('branch_id', $branchId)
            ->where('role_type', TransportStaff::ROLE_DRIVER)
            ->whereNotNull('license_expiry_date')
            ->whereDate('license_expiry_date', '<=', $expiryCutoff)
            ->orderBy('license_expiry_date')
            ->limit(10)
            ->get();

        $recentTrips = TransportTrip::withoutGlobalScope('branch_isolation')
            ->with([
                'route:id,name,code',
                'vehicle:id,bus_number,plate_number',
                'driver.employee.user:id,name',
            ])
            ->withCount([
                'attendances',
                'attendances as boarded_count' => fn ($q) => $q->where('status', 'boarded'),
                'attendances as dropped_count' => fn ($q) => $q->where('status', 'dropped_off'),
            ])
            ->where('branch_id', $branchId)
            ->orderByDesc('trip_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return Inertia::render('Transport/Dashboard', [
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
            'kpis' => [
                'totalVehicles' => $totalVehicles,
                'activeVehicles' => $activeVehicles,
                'routesCount' => $routesCount,
                'activeSubscriptions' => $activeSubscriptions,
                'totalCapacity' => $totalCapacity,
                'occupancyPercent' => $occupancyPercent,
            ],
            'todayTripsSummary' => $todayTripsSummary,
            'expiringVehicles' => $expiringVehicles,
            'expiringDrivers' => $expiringDrivers,
            'recentTrips' => $recentTrips,
        ]);
    }
}
