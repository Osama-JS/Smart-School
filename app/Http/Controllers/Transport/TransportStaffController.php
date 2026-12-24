<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\Employee;
use App\Models\TransportStaff;
use App\Support\TransportPermissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransportStaffController extends Controller
{
    use ResolvesTransportBranch;

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $allAttendants = TransportStaff::withoutGlobalScope('branch_isolation')
            ->with([
                'employee.user:id,name,phone,email,branch_id,role_id,is_active',
                'employee.user.role:id,name',
                'employee.user.role.permissions:id,name',
                'attendantRoutes:id,name,code,route_type,is_active,vehicle_id,attendant_id',
                'attendantRoutes.vehicle:id,bus_number',
            ])
            ->withCount(['attendantRoutes', 'attendantTrips'])
            ->where('branch_id', $branchId)
            ->where('role_type', TransportStaff::ROLE_ATTENDANT)
            ->orderByDesc('id')
            ->get()
            ->map(function (TransportStaff $item) {
                $user = $item->employee?->user;
                $hasMobileAccess = (bool) ($user?->is_active ?? false)
                    && ($item->is_active || ($user?->hasPermission(TransportPermissions::MANAGE_TRIPS) ?? false));
                $item->setAttribute('has_trips_permission', $hasMobileAccess);
                return $item;
            });

        $stats = [
            'total' => $allAttendants->count(),
            'active' => $allAttendants->where('is_active', true)->count(),
            'assigned_to_routes' => $allAttendants->filter(fn ($a) => ($a->attendant_routes_count ?? 0) > 0)->count(),
            'missing_mobile_permission' => $allAttendants->filter(fn ($a) => !$a->has_trips_permission)->count(),
        ];

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'status' => (string) $request->input('status', ''),
            'assignment' => (string) $request->input('assignment', ''),
            'mobile_access' => (string) $request->input('mobile_access', ''),
        ];

        $filtered = $allAttendants->filter(function (TransportStaff $item) use ($filters) {
            if ($filters['status'] === 'active' && !$item->is_active) {
                return false;
            }
            if ($filters['status'] === 'inactive' && $item->is_active) {
                return false;
            }
            if ($filters['assignment'] === 'assigned' && ($item->attendant_routes_count ?? 0) === 0) {
                return false;
            }
            if ($filters['assignment'] === 'unassigned' && ($item->attendant_routes_count ?? 0) > 0) {
                return false;
            }
            if ($filters['mobile_access'] === 'has_permission' && !$item->has_trips_permission) {
                return false;
            }
            if ($filters['mobile_access'] === 'missing_permission' && $item->has_trips_permission) {
                return false;
            }
            if ($filters['search'] !== '') {
                $q = mb_strtolower($filters['search']);
                $haystack = implode(' ', array_filter([
                    $item->employee?->user?->name,
                    $item->employee?->user?->phone,
                    $item->emergency_phone,
                ]));
                if (!str_contains(mb_strtolower($haystack), $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        $attendantEmployeeIds = $allAttendants->pluck('employee_id')->all();

        $employees = Employee::with([
            'user:id,name,phone,branch_id,role_id,is_active',
            'user.role:id,name',
            'user.role.permissions:id,name',
        ])
            ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId)->where('is_active', true))
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->user?->name ?? "موظف #{$e->id}",
                'phone' => $e->user?->phone,
                'job_title' => $e->job_title,
                'role_name' => $e->user?->role?->name,
                'is_already_attendant' => in_array($e->id, $attendantEmployeeIds, true),
                'has_trips_permission' => (bool) ($e->user?->is_active ?? false),
            ])
            ->sortBy('name')
            ->values();

        return Inertia::render('Transport/Staff/Index', [
            'staff' => $filtered,
            'stats' => $stats,
            'filters' => $filters,
            'employees' => $employees,
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $validated = $request->validate([
            'employee_id' => [
                'required',
                'exists:employees,id',
                Rule::unique('transport_staff', 'employee_id')
                    ->where('branch_id', $branchId)
                    ->where('role_type', TransportStaff::ROLE_ATTENDANT),
            ],
            'emergency_phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'employee_id.unique' => 'هذا الموظف مسجل بالفعل كمشرف حافلة في هذا الفرع.',
        ]);

        $employee = Employee::with('user:id,branch_id,is_active')->findOrFail($validated['employee_id']);
        if ((int) ($employee->user?->branch_id ?? 0) !== $branchId) {
            return back()->withErrors(['employee_id' => 'الموظف المختار لا ينتمي إلى هذا الفرع.']);
        }
        if (!$employee->user?->is_active) {
            return back()->withErrors(['employee_id' => 'حساب الموظف غير نشط ولا يمكن تعيينه كمشرف حافلة.']);
        }

        TransportStaff::create([
            'branch_id' => $branchId,
            'employee_id' => $validated['employee_id'],
            'role_type' => TransportStaff::ROLE_ATTENDANT,
            'emergency_phone' => $validated['emergency_phone'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'تم إضافة مشرف الحافلة بنجاح.');
    }

    public function update(Request $request, TransportStaff $staff)
    {
        $this->authorizeTransportBranch($staff->branch_id);
        abort_unless($staff->role_type === TransportStaff::ROLE_ATTENDANT, 404);

        $validated = $request->validate([
            'emergency_phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $staff->update($validated);

        if (isset($validated['is_active']) && !$validated['is_active']) {
            $activeRoutesCount = $staff->attendantRoutes()->where('is_active', true)->count();
            if ($activeRoutesCount > 0) {
                return back()->with('warning', "تم تعطيل المشرف، تنبيه: لا يزال مرتبطاً بـ ({$activeRoutesCount}) مسار نشط؛ يُنصح بتعيين بديل.");
            }
        }

        return back()->with('success', 'تم تحديث بيانات مشرف الحافلة بنجاح.');
    }

    public function destroy(TransportStaff $staff)
    {
        $this->authorizeTransportBranch($staff->branch_id);
        abort_unless($staff->role_type === TransportStaff::ROLE_ATTENDANT, 404);

        if (
            $staff->driverRoutes()->exists()
            || $staff->attendantRoutes()->exists()
            || $staff->driverTrips()->exists()
            || $staff->attendantTrips()->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذا السجل لوجود مسارات أو رحلات تاريخية مرتبطة به. يمكنك تعطيله بدلاً من الحذف للحفاظ على السجل.');
        }

        $staff->delete();

        return back()->with('success', 'تم حذف سجل مشرف الحافلة بنجاح.');
    }
}
