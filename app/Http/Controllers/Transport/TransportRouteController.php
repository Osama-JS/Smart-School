<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\AcademicYear;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportStop;
use App\Models\TransportVehicle;
use App\Models\TransportZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransportRouteController extends Controller
{
    use ResolvesTransportBranch;

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $allRoutes = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with([
                'zone:id,name,round_trip_fee,one_way_fee',
                'vehicle:id,bus_number,plate_number,capacity,status,driver_id',
                'driver.employee.user:id,name,phone',
                'attendant.employee.user:id,name,phone',
            ])
            ->withCount([
                'stops',
                'activeSubscriptions' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get();

        $needsAttentionCount = $allRoutes->filter(function (TransportRoute $r) {
            if (!$r->is_active) {
                return false;
            }
            $missingSetup = !$r->vehicle_id || !$r->driver_id || ($r->stops_count ?? 0) === 0;
            $capacity = (int) ($r->vehicle?->capacity ?? 0);
            $isFull = $capacity > 0 && ($r->active_subscriptions_count ?? 0) >= $capacity;

            return $missingSetup || $isFull;
        })->count();

        $stats = [
            'total' => $allRoutes->count(),
            'active' => $allRoutes->where('is_active', true)->count(),
            'total_subscribers' => (int) $allRoutes->sum('active_subscriptions_count'),
            'needs_attention' => $needsAttentionCount,
        ];

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'zone_id' => (string) $request->input('zone_id', ''),
            'route_type' => (string) $request->input('route_type', ''),
            'status' => (string) $request->input('status', ''),
        ];

        $filteredRoutes = $allRoutes->filter(function (TransportRoute $r) use ($filters) {
            if ($filters['zone_id'] !== '' && (string) $r->transport_zone_id !== $filters['zone_id']) {
                return false;
            }
            if ($filters['route_type'] !== '' && $r->route_type !== $filters['route_type']) {
                return false;
            }
            if ($filters['status'] === 'active' && !$r->is_active) {
                return false;
            }
            if ($filters['status'] === 'inactive' && $r->is_active) {
                return false;
            }
            if ($filters['search'] !== '') {
                $q = mb_strtolower($filters['search']);
                $haystack = implode(' ', array_filter([
                    $r->name,
                    $r->code,
                    $r->vehicle?->bus_number,
                    $r->driver?->employee?->user?->name,
                    $r->attendant?->employee?->user?->name,
                ]));
                if (!str_contains(mb_strtolower($haystack), $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        return Inertia::render('Transport/Routes/Index', [
            'routes' => $filteredRoutes,
            'stats' => $stats,
            'filters' => $filters,
            'academicYears' => AcademicYear::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->select('id', 'name', 'is_active')
                ->orderByDesc('id')
                ->get(),
            'academicYearId' => $academicYearId,
            'zones' => TransportZone::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'vehicles' => TransportVehicle::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('status', TransportVehicle::STATUS_ACTIVE)
                ->orderBy('bus_number')
                ->get(),
            'drivers' => TransportStaff::withoutGlobalScope('branch_isolation')
                ->with('employee.user:id,name')
                ->where('branch_id', $branchId)
                ->where('role_type', TransportStaff::ROLE_DRIVER)
                ->where('is_active', true)
                ->get(),
            'attendants' => TransportStaff::withoutGlobalScope('branch_isolation')
                ->with('employee.user:id,name')
                ->where('branch_id', $branchId)
                ->where('role_type', TransportStaff::ROLE_ATTENDANT)
                ->where('is_active', true)
                ->get(),
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function show(TransportRoute $route)
    {
        $this->authorizeTransportBranch($route->branch_id);

        $route->load([
            'academicYear:id,name',
            'zone:id,name,round_trip_fee,one_way_fee',
            'vehicle:id,bus_number,plate_number,capacity,status',
            'driver.employee.user:id,name,phone',
            'attendant.employee.user:id,name,phone',
            'stops',
            'activeSubscriptions.student.user:id,name,phone',
            'activeSubscriptions.pickupStop:id,name,morning_time',
            'activeSubscriptions.dropoffStop:id,name,evening_time',
        ]);

        return Inertia::render('Transport/Routes/Show', [
            'transportRoute' => $route,
        ]);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $request->input('academic_year_id')
            ?: $this->resolveActiveAcademicYearId($branchId, $request);

        if (!$academicYearId) {
            return back()->withErrors(['academic_year_id' => 'يجب وجود سنة دراسية نشطة لهذا الفرع.']);
        }

        $validated = $request->validate([
            'academic_year_id' => [
                'nullable',
                Rule::exists('academic_years', 'id')->where('branch_id', $branchId),
            ],
            'transport_zone_id' => [
                'nullable',
                Rule::exists('transport_zones', 'id')
                    ->where('branch_id', $branchId)
                    ->where('is_active', true),
            ],
            'vehicle_id' => [
                'nullable',
                Rule::exists('transport_vehicles', 'id')
                    ->where('branch_id', $branchId)
                    ->where('status', TransportVehicle::STATUS_ACTIVE),
            ],
            'driver_id' => [
                'nullable',
                Rule::exists('transport_staff', 'id')
                    ->where('branch_id', $branchId)
                    ->where('role_type', TransportStaff::ROLE_DRIVER)
                    ->where('is_active', true),
            ],
            'attendant_id' => [
                'nullable',
                Rule::exists('transport_staff', 'id')
                    ->where('branch_id', $branchId)
                    ->where('role_type', TransportStaff::ROLE_ATTENDANT)
                    ->where('is_active', true),
            ],
            'name' => [
                'required', 'string', 'max:180',
                Rule::unique('transport_routes', 'name')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', (int) $academicYearId),
            ],
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('transport_routes', 'code')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', (int) $academicYearId),
            ],
            'route_type' => ['required', Rule::in([
                TransportRoute::TYPE_MORNING,
                TransportRoute::TYPE_EVENING,
                TransportRoute::TYPE_BOTH,
            ])],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.unique' => 'اسم المسار مستخدم بالفعل في نفس السنة الدراسية.',
            'code.unique' => 'رمز المسار مستخدم بالفعل في نفس السنة الدراسية.',
        ]);

        $finalYearId = (int) ($validated['academic_year_id'] ?? $academicYearId);
        $isActive = $validated['is_active'] ?? true;

        if ($isActive) {
            if ($err = $this->checkAllResourceConflicts($branchId, $finalYearId, $validated)) {
                return back()->withErrors($err);
            }
        }

        TransportRoute::create([
            ...$validated,
            'branch_id' => $branchId,
            'academic_year_id' => $finalYearId,
            'is_active' => $isActive,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'تم إضافة المسار بنجاح.');
    }

    public function update(Request $request, TransportRoute $route)
    {
        $this->authorizeTransportBranch($route->branch_id);

        $validated = $request->validate([
            'transport_zone_id' => [
                'nullable',
                Rule::exists('transport_zones', 'id')
                    ->where('branch_id', $route->branch_id)
                    ->where('is_active', true),
            ],
            'vehicle_id' => [
                'nullable',
                Rule::exists('transport_vehicles', 'id')
                    ->where('branch_id', $route->branch_id)
                    ->where('status', TransportVehicle::STATUS_ACTIVE),
            ],
            'driver_id' => [
                'nullable',
                Rule::exists('transport_staff', 'id')
                    ->where('branch_id', $route->branch_id)
                    ->where('role_type', TransportStaff::ROLE_DRIVER)
                    ->where('is_active', true),
            ],
            'attendant_id' => [
                'nullable',
                Rule::exists('transport_staff', 'id')
                    ->where('branch_id', $route->branch_id)
                    ->where('role_type', TransportStaff::ROLE_ATTENDANT)
                    ->where('is_active', true),
            ],
            'name' => [
                'required', 'string', 'max:180',
                Rule::unique('transport_routes', 'name')
                    ->where('branch_id', $route->branch_id)
                    ->where('academic_year_id', $route->academic_year_id)
                    ->ignore($route->id),
            ],
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('transport_routes', 'code')
                    ->where('branch_id', $route->branch_id)
                    ->where('academic_year_id', $route->academic_year_id)
                    ->ignore($route->id),
            ],
            'route_type' => ['required', Rule::in([
                TransportRoute::TYPE_MORNING,
                TransportRoute::TYPE_EVENING,
                TransportRoute::TYPE_BOTH,
            ])],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.unique' => 'اسم المسار مستخدم بالفعل في نفس السنة الدراسية.',
            'code.unique' => 'رمز المسار مستخدم بالفعل في نفس السنة الدراسية.',
        ]);

        $activeSubsCount = $route->activeSubscriptions()->withoutGlobalScope('branch_isolation')->count();

        // Prevent switching to a vehicle with smaller capacity than active subscribers
        if (!empty($validated['vehicle_id']) && $activeSubsCount > 0) {
            $vehicle = TransportVehicle::withoutGlobalScope('branch_isolation')->find($validated['vehicle_id']);
            if ($vehicle && (int) $vehicle->capacity > 0 && $activeSubsCount > (int) $vehicle->capacity) {
                return back()->withErrors([
                    'vehicle_id' => "سعة الحافلة المختارة ({$vehicle->capacity}) أقل من عدد الطلاب المشتركين حالياً على المسار ({$activeSubsCount}).",
                ]);
            }
        }

        $isActive = $validated['is_active'] ?? $route->is_active;
        if ($isActive) {
            if ($err = $this->checkAllResourceConflicts($route->branch_id, $route->academic_year_id, $validated, $route->id)) {
                return back()->withErrors($err);
            }
        }

        $route->update($validated);

        if (!$isActive && $activeSubsCount > 0) {
            return back()->with('warning', "تم إيقاف المسار، تنبيه: يوجد ({$activeSubsCount}) اشتراك نشط مرتبط به.");
        }

        return back()->with('success', 'تم تحديث بيانات المسار بنجاح.');
    }

    public function destroy(TransportRoute $route)
    {
        $this->authorizeTransportBranch($route->branch_id);

        if (
            $route->subscriptions()->withoutGlobalScope('branch_isolation')->exists()
            || $route->trips()->withoutGlobalScope('branch_isolation')->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف المسار لوجود اشتراكات أو رحلات تاريخية مرتبطة به. يمكنك تعطيله بدلاً من الحذف للحفاظ على السجل.');
        }

        $route->delete();

        return back()->with('success', 'تم حذف المسار بنجاح.');
    }

    public function storeStop(Request $request, TransportRoute $route)
    {
        $this->authorizeTransportBranch($route->branch_id);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:180',
                Rule::unique('transport_stops', 'name')->where('route_id', $route->id),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
            'morning_time' => ['nullable', 'date_format:H:i'],
            'evening_time' => array_filter([
                'nullable',
                'date_format:H:i',
                $request->filled('morning_time') ? 'after:morning_time' : null,
            ]),
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.unique' => 'اسم المحطة موجود بالفعل في هذا المسار.',
            'evening_time.after' => 'الوقت المسائي يجب أن يكون بعد الوقت الصباحي.',
        ]);

        $nextOrder = ((int) $route->stops()->max('sort_order')) + 1;

        $route->stops()->create([
            ...$validated,
            'sort_order' => $validated['sort_order'] ?? $nextOrder,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return back()->with('success', 'تم إضافة المحطة بنجاح.');
    }

    public function updateStop(Request $request, TransportRoute $route, TransportStop $stop)
    {
        $this->authorizeTransportBranch($route->branch_id);
        abort_unless($stop->route_id === $route->id, 404);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:180',
                Rule::unique('transport_stops', 'name')->where('route_id', $route->id)->ignore($stop->id),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:1'],
            'morning_time' => ['nullable', 'date_format:H:i'],
            'evening_time' => array_filter([
                'nullable',
                'date_format:H:i',
                $request->filled('morning_time') ? 'after:morning_time' : null,
            ]),
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.unique' => 'اسم المحطة موجود بالفعل في هذا المسار.',
            'evening_time.after' => 'الوقت المسائي يجب أن يكون بعد الوقت الصباحي.',
        ]);

        $stop->update($validated);

        if (isset($validated['is_active']) && !$validated['is_active']) {
            $activeLinked = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
                ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
                ->where(fn ($q) => $q->where('pickup_stop_id', $stop->id)->orWhere('dropoff_stop_id', $stop->id))
                ->count();

            if ($activeLinked > 0) {
                return back()->with('warning', "تم إيقاف المحطة، تنبيه: لا تزال مرتبطة بـ ({$activeLinked}) اشتراك طالب نشط.");
            }
        }

        return back()->with('success', 'تم تحديث المحطة بنجاح.');
    }

    public function moveStop(Request $request, TransportRoute $route, TransportStop $stop)
    {
        $this->authorizeTransportBranch($route->branch_id);
        abort_unless($stop->route_id === $route->id, 404);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        DB::transaction(function () use ($route, $stop, $validated) {
            $stops = $route->stops()->orderBy('sort_order')->orderBy('id')->get()->values();
            $index = $stops->search(fn (TransportStop $s) => $s->id === $stop->id);
            if ($index === false) {
                return;
            }

            $targetIndex = $validated['direction'] === 'up' ? $index - 1 : $index + 1;
            if ($targetIndex < 0 || $targetIndex >= $stops->count()) {
                return;
            }

            // Swap elements in collection then rewrite sequential 1..N order
            $items = $stops->all();
            $tmp = $items[$index];
            $items[$index] = $items[$targetIndex];
            $items[$targetIndex] = $tmp;

            foreach ($items as $pos => $item) {
                $desired = $pos + 1;
                if ((int) $item->sort_order !== $desired) {
                    $item->update(['sort_order' => $desired]);
                }
            }
        });

        return back()->with('success', 'تم إعادة ترتيب المحطة بنجاح.');
    }

    public function destroyStop(TransportRoute $route, TransportStop $stop)
    {
        $this->authorizeTransportBranch($route->branch_id);
        abort_unless($stop->route_id === $route->id, 404);

        if ($stop->pickupSubscriptions()->exists() || $stop->dropoffSubscriptions()->exists()) {
            return back()->with('error', 'لا يمكن حذف المحطة لوجود اشتراكات طلاب مرتبطة بها.');
        }

        $stop->delete();

        return back()->with('success', 'تم حذف المحطة بنجاح.');
    }

    private function checkAllResourceConflicts(
        int $branchId,
        int $academicYearId,
        array $validated,
        ?int $ignoreRouteId = null
    ): ?array {
        $checks = [
            'vehicle_id' => 'الحافلة معيّنة بالفعل على مسار نشط متعارض في نفس الفترة',
            'driver_id' => 'السائق معيّن بالفعل على مسار نشط متعارض في نفس الفترة',
            'attendant_id' => 'مشرف الحافلة معيّن بالفعل على مسار نشط متعارض في نفس الفترة',
        ];

        foreach ($checks as $column => $message) {
            if (!empty($validated[$column])) {
                $conflict = $this->findResourcePeriodConflict(
                    $branchId,
                    $academicYearId,
                    $column,
                    (int) $validated[$column],
                    $validated['route_type'],
                    $ignoreRouteId
                );
                if ($conflict) {
                    return [$column => "{$message} ({$conflict->name})."];
                }
            }
        }

        return null;
    }

    private function findResourcePeriodConflict(
        int $branchId,
        int $academicYearId,
        string $column,
        int $resourceId,
        string $routeType,
        ?int $ignoreRouteId = null
    ): ?TransportRoute {
        $conflictingTypes = match ($routeType) {
            TransportRoute::TYPE_MORNING => [TransportRoute::TYPE_MORNING, TransportRoute::TYPE_BOTH],
            TransportRoute::TYPE_EVENING => [TransportRoute::TYPE_EVENING, TransportRoute::TYPE_BOTH],
            default => [TransportRoute::TYPE_MORNING, TransportRoute::TYPE_EVENING, TransportRoute::TYPE_BOTH],
        };

        return TransportRoute::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where($column, $resourceId)
            ->where('is_active', true)
            ->whereIn('route_type', $conflictingTypes)
            ->when($ignoreRouteId, fn ($q) => $q->where('id', '!=', $ignoreRouteId))
            ->first(['id', 'name', 'route_type']);
    }
}
