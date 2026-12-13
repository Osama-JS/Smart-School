<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Services\HR\LeavePolicyService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LeaveController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:عرض الإجازات والعطلات', only: ['index', 'show']),
            new \Illuminate\Routing\Controllers\Middleware('permission:إضافة إجازة أو عطلة', only: ['create', 'store']),
            new \Illuminate\Routing\Controllers\Middleware('permission:تعديل إجازة أو عطلة', only: ['edit', 'update']),
            new \Illuminate\Routing\Controllers\Middleware('permission:حذف إجازة أو عطلة', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user && $user->role && in_array($user->role->name, ['مدير النظام', 'Admin']);

        $query = Leave::with(['employee.user', 'employee.jobGrade', 'leaveType', 'employeeRequest.manager']);

        if (! $isAdmin) {
            $query->whereHas('employee.user', function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        if ($request->filled('leave_type_id')) {
            $query->where('leave_type_id', $request->leave_type_id);
        }

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->academic_year_id);
        }

        $leaves = $query->latest()->get();

        // Fallback batched lookup only for legacy leaves created before employee_request_id existed
        $legacyEmployeeIds = $leaves
            ->filter(fn ($l) => ! $l->employee_request_id)
            ->pluck('employee_id')
            ->unique()
            ->values();

        $legacyRequestsByEmp = $legacyEmployeeIds->isNotEmpty()
            ? EmployeeRequest::where('type', 'leave')
                ->where('status', 'approved')
                ->whereIn('employee_id', $legacyEmployeeIds)
                ->with('manager')
                ->latest()
                ->get()
                ->groupBy('employee_id')
            : collect();

        $leaves = $leaves->map(function (Leave $leave) use ($legacyRequestsByEmp) {
            if ($leave->employeeRequest) {
                $leave->related_request = $leave->employeeRequest;
            } else {
                $empReqs = $legacyRequestsByEmp->get($leave->employee_id, collect());
                $leaveStart = Carbon::parse($leave->start_date)->startOfDay();
                $leave->related_request = $empReqs->first(function ($req) use ($leaveStart) {
                    if (empty($req->details['start_date'])) {
                        return false;
                    }

                    return Carbon::parse($req->details['start_date'])->startOfDay()->equalTo($leaveStart);
                });
            }

            return $leave;
        });

        $leaveTypes = LeaveType::query()
            ->when(! $isAdmin && $user->branch_id, fn ($q) => $q->forBranchOrGlobal((int) $user->branch_id))
            ->active()
            ->get();

        $employeesQuery = Employee::query();
        if (! $isAdmin) {
            $employeesQuery->whereHas('user', function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id);
            });
        }
        $employees = $employeesQuery->with('user:id,name')->get()->map(function ($emp) {
            $parts = explode(' ', $emp->user->name ?? '', 2);

            return [
                'id'         => $emp->id,
                'first_name' => $parts[0] ?? 'مجهول',
                'last_name'  => $parts[1] ?? '',
            ];
        });

        $academicYears = AcademicYear::with('semesters')->get();

        return Inertia::render('HR/Leaves/Index', [
            'leaves'        => $leaves,
            'employees'     => $employees,
            'academicYears' => $academicYears,
            'leaveTypes'    => $leaveTypes,
            'isAdmin'       => $isAdmin,
            'filters'       => $request->only(['status', 'employee_id', 'leave_type_id', 'academic_year_id']),
        ]);
    }

    public function store(Request $request, LeavePolicyService $policyService)
    {
        $validated = $request->validate([
            'employee_id'      => 'required|exists:employees,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'semester_id'      => 'nullable|exists:semesters,id',
            'leave_type_id'    => 'required|exists:leave_types,id',
            'start_date'       => 'required|date',
            'end_date'         => 'required|date|after_or_equal:start_date',
            'status'           => 'required|in:pending,approved,rejected',
            'reason'           => 'nullable|string',
            'overflow_mode'    => 'nullable|in:within_balance,split_unpaid,exception,no_balance_required',
        ]);

        $employee = Employee::with(['user', 'shifts'])->findOrFail($validated['employee_id']);
        $academicYear = AcademicYear::findOrFail($validated['academic_year_id']);

        $eval = $policyService->evaluateLeaveRequest(
            $employee,
            [
                'leave_type_id' => $validated['leave_type_id'],
                'start_date'    => $validated['start_date'],
                'end_date'      => $validated['end_date'],
                'overflow_mode' => $validated['overflow_mode'] ?? 'within_balance',
            ],
            isApprovalStage: true,
            explicitAcademicYear: $academicYear
        );

        if (! $eval['ok']) {
            $field = str_replace('details.', '', $eval['field'] ?? 'end_date');

            return back()->withErrors([$field => $eval['error']]);
        }

        $normalized = $eval['normalized_details'];
        $payload = array_merge($validated, [
            'start_date' => $normalized['start_date'],
            'end_date'   => $normalized['end_date'],
        ]);

        if ($policyService->hasExtendedLeaveColumns()) {
            $payload = array_merge($payload, [
                'counted_days' => $normalized['counted_days'],
                'paid_days'    => $normalized['paid_days'],
                'unpaid_days'  => $normalized['unpaid_days'],
                'is_paid'      => $normalized['is_paid'],
                'is_exception' => $normalized['is_exception'],
            ]);
        }

        Leave::create($payload);

        if ($validated['status'] === 'approved') {
            $this->updateAttendanceForLeave($employee->id, $eval['working_dates']);
        }

        return redirect()->back()->with('success', 'تمت إضافة إجازة الموظف بنجاح.');
    }

    public function update(Request $request, Leave $leave, LeavePolicyService $policyService)
    {
        if ($leave->status === 'approved') {
            return back()->with('error', 'لا يمكن تعديل إجازة تم اعتمادها مسبقاً.');
        }

        $validated = $request->validate([
            'employee_id'      => 'required|exists:employees,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'semester_id'      => 'nullable|exists:semesters,id',
            'leave_type_id'    => 'required|exists:leave_types,id',
            'start_date'       => 'required|date',
            'end_date'         => 'required|date|after_or_equal:start_date',
            'status'           => 'required|in:pending,approved,rejected',
            'reason'           => 'nullable|string',
            'overflow_mode'    => 'nullable|in:within_balance,split_unpaid,exception,no_balance_required',
        ]);

        $employee = Employee::with(['user', 'shifts'])->findOrFail($validated['employee_id']);
        $academicYear = AcademicYear::findOrFail($validated['academic_year_id']);

        $eval = $policyService->evaluateLeaveRequest(
            $employee,
            [
                'leave_type_id' => $validated['leave_type_id'],
                'start_date'    => $validated['start_date'],
                'end_date'      => $validated['end_date'],
                'overflow_mode' => $validated['overflow_mode'] ?? 'within_balance',
            ],
            ignoreRequestId: $leave->employee_request_id,
            ignoreLeaveId: $leave->id,
            isApprovalStage: true,
            explicitAcademicYear: $academicYear
        );

        if (! $eval['ok']) {
            $field = str_replace('details.', '', $eval['field'] ?? 'end_date');

            return back()->withErrors([$field => $eval['error']]);
        }

        $normalized = $eval['normalized_details'];
        $payload = array_merge($validated, [
            'start_date' => $normalized['start_date'],
            'end_date'   => $normalized['end_date'],
        ]);

        if ($policyService->hasExtendedLeaveColumns()) {
            $payload = array_merge($payload, [
                'counted_days' => $normalized['counted_days'],
                'paid_days'    => $normalized['paid_days'],
                'unpaid_days'  => $normalized['unpaid_days'],
                'is_paid'      => $normalized['is_paid'],
                'is_exception' => $normalized['is_exception'],
            ]);
        }

        $leave->update($payload);

        if ($validated['status'] === 'approved') {
            $this->updateAttendanceForLeave($employee->id, $eval['working_dates']);
        }

        return redirect()->back()->with('success', 'تم تحديث إجازة الموظف بنجاح.');
    }

    public function destroy(Leave $leave)
    {
        if ($leave->status === 'approved') {
            return back()->with('error', 'لا يمكن حذف إجازة تم اعتمادها مسبقاً.');
        }

        $leave->delete();

        return redirect()->back()->with('success', 'تم حذف إجازة الموظف بنجاح.');
    }

    /**
     * تحديث سجلات الحضور لفترة الإجازة المعتمدة (أيام العمل الفعلية فقط).
     *
     * @param  string[]  $workingDates
     */
    private function updateAttendanceForLeave(int $employeeId, array $workingDates): void
    {
        if (empty($workingDates)) {
            return;
        }

        Attendance::where('employee_id', $employeeId)
            ->whereIn('date', $workingDates)
            ->whereIn('status', ['absent', 'excused'])
            ->update(['status' => 'leave']);
    }
}
