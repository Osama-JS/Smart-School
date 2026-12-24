<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\Employee;
use App\Models\JobGrade;
use App\Models\TransportRoute;
use App\Models\TransportStaff;
use App\Models\TransportVehicle;
use App\Support\TransportPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransportVehicleController extends Controller
{
    use ResolvesTransportBranch;

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $allVehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->with([
                'driver.employee.user:id,name,phone,role_id',
                'driver.employee.jobGrade:id,name',
                'driver.employee.user.role:id,name',
                'driver.employee.user.role.permissions:id,name',
                'routes' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->select('id', 'name', 'code', 'is_active', 'vehicle_id')
                    ->withCount('activeSubscriptions'),
            ])
            ->withCount('routes')
            ->where('branch_id', $branchId)
            ->orderBy('bus_number')
            ->get()
            ->map(function (TransportVehicle $v) {
                $activeRoutes = $v->routes->where('is_active', true);
                $maxOccupied = (int) ($activeRoutes->max('active_subscriptions_count') ?? 0);

                $v->setAttribute('occupied_seats', $maxOccupied);
                $v->setAttribute('active_routes_count', $activeRoutes->count());
                $driverUser = $v->driver?->employee?->user;
                $driverHasMobileAccess = (bool) ($driverUser?->is_active ?? false)
                    && (($v->driver?->is_active ?? false) || ($driverUser?->hasPermission(TransportPermissions::MANAGE_TRIPS) ?? false));
                $v->setAttribute('driver_has_trips_permission', $driverHasMobileAccess);

                return $v;
            });

        $activeVehicles = $allVehicles->where('status', TransportVehicle::STATUS_ACTIVE);
        $stats = [
            'total' => $allVehicles->count(),
            'active' => $activeVehicles->count(),
            'total_capacity' => (int) $activeVehicles->sum('capacity'),
            'occupied_seats' => (int) $activeVehicles->sum('occupied_seats'),
            'docs_alert_count' => $allVehicles->filter(
                fn (TransportVehicle $v) => in_array($v->documents_alert_status, [
                    TransportVehicle::DOC_EXPIRED,
                    TransportVehicle::DOC_EXPIRING_SOON,
                ], true)
            )->count(),
        ];

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'status' => (string) $request->input('status', ''),
            'docs_status' => (string) $request->input('docs_status', ''),
            'job_grade_id' => (string) $request->input('job_grade_id', ''),
        ];

        $filteredVehicles = $allVehicles->filter(function (TransportVehicle $v) use ($filters) {
            if ($filters['status'] !== '' && $v->status !== $filters['status']) {
                return false;
            }
            if ($filters['docs_status'] !== '' && $v->documents_alert_status !== $filters['docs_status']) {
                return false;
            }
            if ($filters['job_grade_id'] !== '' && (string) ($v->driver?->employee?->job_grade_id ?? '') !== $filters['job_grade_id']) {
                return false;
            }
            if ($filters['search'] !== '') {
                $q = mb_strtolower($filters['search']);
                $haystack = implode(' ', array_filter([
                    $v->bus_number,
                    $v->school_bus_number,
                    $v->plate_number,
                    $v->card_number,
                    $v->model,
                    $v->driver?->employee?->user?->name,
                    $v->driver?->employee?->jobGrade?->name,
                ]));
                if (!str_contains(mb_strtolower($haystack), $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        $existingDriversByEmp = TransportStaff::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('role_type', TransportStaff::ROLE_DRIVER)
            ->get()
            ->keyBy('employee_id');

        $activeBusByDriverId = $activeVehicles
            ->whereNotNull('driver_id')
            ->mapWithKeys(fn (TransportVehicle $v) => [
                $v->driver_id => [
                    'vehicle_id' => $v->id,
                    'bus_number' => $v->bus_number,
                ],
            ]);

        $employees = Employee::with(['user:id,name,phone,branch_id,role_id,is_active', 'user.role:id,name', 'jobGrade:id,name'])
            ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId)->where('is_active', true))
            ->get()
            ->map(function ($e) use ($existingDriversByEmp, $activeBusByDriverId) {
                $existing = $existingDriversByEmp->get($e->id);
                return [
                    'id' => $e->id,
                    'name' => $e->user?->name ?? "موظف #{$e->id}",
                    'phone' => $e->user?->phone,
                    'job_title' => $e->job_title,
                    'job_grade_id' => $e->job_grade_id,
                    'job_grade_name' => $e->jobGrade?->name,
                    'role_name' => $e->user?->role?->name,
                    'driver_license_number' => $existing?->license_number ?? '',
                    'driver_license_expiry_date' => $existing?->license_expiry_date?->format('Y-m-d') ?? '',
                    'driver_emergency_phone' => $existing?->emergency_phone ?? ($e->user?->phone ?? ''),
                    'assigned_active_bus' => $existing ? $activeBusByDriverId->get($existing->id) : null,
                ];
            })
            ->sortBy('name')
            ->values();

        $jobGrades = JobGrade::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderBy('level')
            ->orderBy('name')
            ->get(['id', 'name', 'level']);

        return Inertia::render('Transport/Vehicles/Index', [
            'vehicles' => $filteredVehicles,
            'stats' => $stats,
            'filters' => $filters,
            'employees' => $employees,
            'jobGrades' => $jobGrades,
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $validated = $request->validate([
            'bus_number' => [
                'required', 'string', 'max:50',
                Rule::unique('transport_vehicles', 'bus_number')->where('branch_id', $branchId),
            ],
            'school_bus_number' => [
                'nullable', 'string', 'max:50',
                Rule::unique('transport_vehicles', 'school_bus_number')->where('branch_id', $branchId),
            ],
            'plate_number' => [
                'required', 'string', 'max:50',
                Rule::unique('transport_vehicles', 'plate_number')->where('branch_id', $branchId),
            ],
            'card_number' => [
                'nullable', 'string', 'max:80',
                Rule::unique('transport_vehicles', 'card_number')->where('branch_id', $branchId),
            ],
            'card_issue_place' => ['nullable', 'string', 'max:120'],
            'card_issue_date' => ['nullable', 'date'],
            'card_expiry_date' => array_filter([
                'nullable',
                'date',
                $request->filled('card_issue_date') ? 'after_or_equal:card_issue_date' : null,
            ]),
            'model' => ['nullable', 'string', 'max:120'],
            'manufacture_year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'status' => ['required', Rule::in([TransportVehicle::STATUS_ACTIVE, TransportVehicle::STATUS_INACTIVE])],
            'license_expiry_date' => ['nullable', 'date'],
            'insurance_expiry_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'driver_employee_id' => ['required', 'exists:employees,id'],
            'driver_job_grade_id' => ['nullable', 'exists:job_grades,id'],
            'driver_license_number' => ['required', 'string', 'max:80'],
            'driver_license_expiry_date' => ['required', 'date'],
            'driver_emergency_phone' => ['nullable', 'string', 'max:50'],
        ], [
            'school_bus_number.unique' => 'الرقم المدرسي للحافلة مستخدم لحافلة أخرى في هذا الفرع.',
            'card_number.unique' => 'رقم الكرت مستخدم لحافلة أخرى في هذا الفرع.',
            'driver_employee_id.required' => 'تعيين سائق للحافلة إلزامي.',
            'driver_license_number.required' => 'رقم رخصة القيادة إلزامي للسائق.',
            'driver_license_expiry_date.required' => 'تاريخ انتهاء رخصة القيادة إلزامي للسائق.',
        ]);

        if (!empty($validated['driver_job_grade_id'])) {
            $gradeValid = JobGrade::withoutGlobalScope('branch_isolation')
                ->where('id', (int) $validated['driver_job_grade_id'])
                ->where('branch_id', $branchId)
                ->exists();
            if (!$gradeValid) {
                return back()->withErrors(['driver_job_grade_id' => 'الدرجة الوظيفية المختارة لا تنتمي إلى هذا الفرع.']);
            }
        }

        $employee = Employee::with('user:id,branch_id,is_active')->findOrFail($validated['driver_employee_id']);
        if ((int) ($employee->user?->branch_id ?? 0) !== $branchId) {
            return back()->withErrors(['driver_employee_id' => 'السائق المختار لا ينتمي إلى هذا الفرع.']);
        }
        if (!$employee->user?->is_active) {
            return back()->withErrors(['driver_employee_id' => 'حساب السائق المختار غير نشط.']);
        }

        if ($validated['status'] === TransportVehicle::STATUS_ACTIVE) {
            $conflict = $this->findActiveBusConflict($branchId, (int) $validated['driver_employee_id']);
            if ($conflict) {
                return back()->withErrors([
                    'driver_employee_id' => "هذا السائق معيّن بالفعل على حافلة نشطة أخرى ({$conflict->bus_number}).",
                ]);
            }
        }

        DB::transaction(function () use ($validated, $branchId, $employee, $request) {
            if ($request->exists('driver_job_grade_id')) {
                $employee->update([
                    'job_grade_id' => $validated['driver_job_grade_id'] ? (int) $validated['driver_job_grade_id'] : null,
                ]);
            }

            $driverStaff = TransportStaff::withoutGlobalScope('branch_isolation')->updateOrCreate(
                [
                    'branch_id' => $branchId,
                    'employee_id' => $validated['driver_employee_id'],
                    'role_type' => TransportStaff::ROLE_DRIVER,
                ],
                [
                    'license_number' => $validated['driver_license_number'],
                    'license_expiry_date' => $validated['driver_license_expiry_date'],
                    'emergency_phone' => $validated['driver_emergency_phone'] ?? null,
                    'is_active' => true,
                    'created_by' => auth()->id(),
                ]
            );

            $vehicleData = Arr::except($validated, [
                'driver_employee_id',
                'driver_job_grade_id',
                'driver_license_number',
                'driver_license_expiry_date',
                'driver_emergency_phone',
            ]);

            TransportVehicle::create([
                ...$vehicleData,
                'branch_id' => $branchId,
                'driver_id' => $driverStaff->id,
                'created_by' => auth()->id(),
            ]);
        });

        return back()->with('success', 'تم إضافة الحافلة وتعيين سائقها بنجاح.');
    }

    public function update(Request $request, TransportVehicle $vehicle)
    {
        $this->authorizeTransportBranch($vehicle->branch_id);

        $validated = $request->validate([
            'bus_number' => [
                'required', 'string', 'max:50',
                Rule::unique('transport_vehicles', 'bus_number')->where('branch_id', $vehicle->branch_id)->ignore($vehicle->id),
            ],
            'school_bus_number' => [
                'nullable', 'string', 'max:50',
                Rule::unique('transport_vehicles', 'school_bus_number')->where('branch_id', $vehicle->branch_id)->ignore($vehicle->id),
            ],
            'plate_number' => [
                'required', 'string', 'max:50',
                Rule::unique('transport_vehicles', 'plate_number')->where('branch_id', $vehicle->branch_id)->ignore($vehicle->id),
            ],
            'card_number' => [
                'nullable', 'string', 'max:80',
                Rule::unique('transport_vehicles', 'card_number')->where('branch_id', $vehicle->branch_id)->ignore($vehicle->id),
            ],
            'card_issue_place' => ['nullable', 'string', 'max:120'],
            'card_issue_date' => ['nullable', 'date'],
            'card_expiry_date' => array_filter([
                'nullable',
                'date',
                $request->filled('card_issue_date') ? 'after_or_equal:card_issue_date' : null,
            ]),
            'model' => ['nullable', 'string', 'max:120'],
            'manufacture_year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'status' => ['required', Rule::in([TransportVehicle::STATUS_ACTIVE, TransportVehicle::STATUS_INACTIVE])],
            'license_expiry_date' => ['nullable', 'date'],
            'insurance_expiry_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'driver_employee_id' => ['required', 'exists:employees,id'],
            'driver_job_grade_id' => ['nullable', 'exists:job_grades,id'],
            'driver_license_number' => ['required', 'string', 'max:80'],
            'driver_license_expiry_date' => ['required', 'date'],
            'driver_emergency_phone' => ['nullable', 'string', 'max:50'],
        ], [
            'school_bus_number.unique' => 'الرقم المدرسي للحافلة مستخدم لحافلة أخرى في هذا الفرع.',
            'card_number.unique' => 'رقم الكرت مستخدم لحافلة أخرى في هذا الفرع.',
            'driver_employee_id.required' => 'تعيين سائق للحافلة إلزامي.',
            'driver_license_number.required' => 'رقم رخصة القيادة إلزامي للسائق.',
            'driver_license_expiry_date.required' => 'تاريخ انتهاء رخصة القيادة إلزامي للسائق.',
        ]);

        if (!empty($validated['driver_job_grade_id'])) {
            $gradeValid = JobGrade::withoutGlobalScope('branch_isolation')
                ->where('id', (int) $validated['driver_job_grade_id'])
                ->where('branch_id', $vehicle->branch_id)
                ->exists();
            if (!$gradeValid) {
                return back()->withErrors(['driver_job_grade_id' => 'الدرجة الوظيفية المختارة لا تنتمي إلى هذا الفرع.']);
            }
        }

        // Prevent shrinking capacity below active subscribers on linked routes
        $maxActiveSubscribers = (int) ($vehicle->routes()
            ->withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->withCount('activeSubscriptions')
            ->get()
            ->max('active_subscriptions_count') ?? 0);

        if ((int) $validated['capacity'] < $maxActiveSubscribers) {
            return back()->withErrors([
                'capacity' => "لا يمكن تقليص السعة إلى أقل من عدد الطلاب المشتركين حالياً ({$maxActiveSubscribers}).",
            ]);
        }

        $employee = Employee::with('user:id,branch_id,is_active')->findOrFail($validated['driver_employee_id']);
        if ((int) ($employee->user?->branch_id ?? 0) !== $vehicle->branch_id) {
            return back()->withErrors(['driver_employee_id' => 'السائق المختار لا ينتمي إلى هذا الفرع.']);
        }
        if (!$employee->user?->is_active) {
            return back()->withErrors(['driver_employee_id' => 'حساب السائق المختار غير نشط.']);
        }

        if ($validated['status'] === TransportVehicle::STATUS_ACTIVE) {
            $conflict = $this->findActiveBusConflict($vehicle->branch_id, (int) $validated['driver_employee_id'], $vehicle->id);
            if ($conflict) {
                return back()->withErrors([
                    'driver_employee_id' => "هذا السائق معيّن بالفعل على حافلة نشطة أخرى ({$conflict->bus_number}).",
                ]);
            }
        }

        $oldDriverId = $vehicle->driver_id;
        $syncedRoutesCount = 0;

        DB::transaction(function () use ($validated, $vehicle, $employee, $request, $oldDriverId, &$syncedRoutesCount) {
            if ($request->exists('driver_job_grade_id')) {
                $employee->update([
                    'job_grade_id' => $validated['driver_job_grade_id'] ? (int) $validated['driver_job_grade_id'] : null,
                ]);
            }

            $driverStaff = TransportStaff::withoutGlobalScope('branch_isolation')->updateOrCreate(
                [
                    'branch_id' => $vehicle->branch_id,
                    'employee_id' => $validated['driver_employee_id'],
                    'role_type' => TransportStaff::ROLE_DRIVER,
                ],
                [
                    'license_number' => $validated['driver_license_number'],
                    'license_expiry_date' => $validated['driver_license_expiry_date'],
                    'emergency_phone' => $validated['driver_emergency_phone'] ?? null,
                    'is_active' => true,
                    'created_by' => auth()->id(),
                ]
            );

            $vehicleData = Arr::except($validated, [
                'driver_employee_id',
                'driver_job_grade_id',
                'driver_license_number',
                'driver_license_expiry_date',
                'driver_emergency_phone',
            ]);

            $vehicle->update([
                ...$vehicleData,
                'driver_id' => $driverStaff->id,
            ]);

            if ($oldDriverId !== $driverStaff->id) {
                $syncedRoutesCount = TransportRoute::withoutGlobalScope('branch_isolation')
                    ->where('vehicle_id', $vehicle->id)
                    ->where('is_active', true)
                    ->update(['driver_id' => $driverStaff->id]);
            }
        });

        if ($validated['status'] === TransportVehicle::STATUS_INACTIVE) {
            $activeRoutesCount = $vehicle->routes()->withoutGlobalScope('branch_isolation')->where('is_active', true)->count();
            if ($activeRoutesCount > 0) {
                return back()->with('warning', "تم إيقاف الحافلة، تنبيه: لا تزال مرتبطة بـ ({$activeRoutesCount}) مسار نشط؛ يُنصح بتعيين حافلة بديلة.");
            }
        }

        $msg = 'تم تحديث بيانات الحافلة والسائق بنجاح.';
        if ($syncedRoutesCount > 0) {
            $msg .= " وتم تحديث السائق تلقائياً في ({$syncedRoutesCount}) مسار نشط.";
        }

        return back()->with('success', $msg);
    }

    public function destroy(TransportVehicle $vehicle)
    {
        $this->authorizeTransportBranch($vehicle->branch_id);

        if ($vehicle->routes()->exists() || $vehicle->trips()->exists()) {
            return back()->with('error', 'لا يمكن حذف الحافلة لوجود مسارات أو رحلات مرتبطة بها.');
        }

        $vehicle->delete();

        return back()->with('success', 'تم حذف الحافلة بنجاح.');
    }

    private function findActiveBusConflict(int $branchId, int $employeeId, ?int $ignoreVehicleId = null): ?TransportVehicle
    {
        return TransportVehicle::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', TransportVehicle::STATUS_ACTIVE)
            ->when($ignoreVehicleId, fn ($q) => $q->where('id', '!=', $ignoreVehicleId))
            ->whereHas('driver', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('employee_id', $employeeId))
            ->first(['id', 'bus_number']);
    }
}
