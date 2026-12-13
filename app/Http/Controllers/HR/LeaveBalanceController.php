<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Services\HR\LeavePolicyService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LeaveBalanceController extends Controller
{
    public function index(Request $request, LeavePolicyService $policyService)
    {
        $user = $request->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $branchId = $user->branch_id ?? session('branch_id');

        if ($isSystemAdmin && $request->filled('branch_id')) {
            $branchId = $request->branch_id;
        }

        $academicYearId = $request->get('academic_year_id');
        $academicYears = AcademicYear::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->latest()
            ->get();

        if (! $academicYearId && $academicYears->count() > 0) {
            $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
            $academicYearId = $activeYear?->id;
        }

        $selectedYear = $academicYears->firstWhere('id', (int) $academicYearId);
        if ($selectedYear && $selectedYear->is_active) {
            $policyService->ensureBranchBalancesForYear($selectedYear);
        }

        $balancesQuery = LeaveBalance::with(['employee.user', 'leaveType'])
            ->when($branchId, function ($q) use ($branchId) {
                $q->whereHas('employee.user', function ($sq) use ($branchId) {
                    $sq->where('branch_id', $branchId);
                });
            })
            ->when($academicYearId, function ($q) use ($academicYearId) {
                $q->where('academic_year_id', $academicYearId);
            });

        $balances = $balancesQuery->get();
        $policyService->hydrateUsedDays($balances, $branchId ? (int) $branchId : null);

        $formattedBalances = $balances->map(function (LeaveBalance $b) {
            $used = (int) $b->used_days;
            $total = (int) $b->total_days;

            return [
                'id'               => $b->id,
                'employee_id'      => $b->employee_id,
                'leave_type_id'    => $b->leave_type_id,
                'employee_name'    => $b->employee->user->name ?? '',
                'employee_number'  => $b->employee->national_id ?? '',
                'leave_type_name'  => $b->leaveType->name ?? '',
                'requires_balance' => (bool) ($b->leaveType->requires_balance ?? true),
                'allow_exception'  => (bool) ($b->leaveType->allow_exception ?? false),
                'total_days'       => $total,
                'used_days'        => $used,
                'remaining_days'   => max(0, $total - $used),
                'overdraft_days'   => max(0, $used - $total),
            ];
        });

        $leaveTypes = LeaveType::query()
            ->when($branchId, fn ($q) => $q->forBranchOrGlobal((int) $branchId))
            ->active()
            ->get();

        $employees = Employee::with('user:id,name')->when($branchId, function ($q) use ($branchId) {
            $q->whereHas('user', function ($sq) use ($branchId) {
                $sq->where('branch_id', $branchId);
            });
        })->get()->map(function ($e) {
            return ['id' => $e->id, 'name' => $e->user->name ?? ''];
        });

        return Inertia::render('HR/Leaves/Balances', [
            'balances'              => $formattedBalances,
            'academicYears'         => $academicYears,
            'currentAcademicYearId' => $academicYearId,
            'leaveTypes'            => $leaveTypes,
            'employees'             => $employees,
            'isSystemAdmin'         => $isSystemAdmin,
            'branches'              => $isSystemAdmin ? \App\Models\Branch::where('is_active', true)->select('id', 'name')->get() : [],
            'filters'               => $request->only(['academic_year_id', 'branch_id']),
            'currentBranchId'       => $branchId,
        ]);
    }

    public function store(Request $request, LeavePolicyService $policyService)
    {
        $request->validate([
            'id'               => 'nullable|exists:leave_balances,id',
            'employee_id'      => 'required|exists:employees,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'leave_type_id'    => [
                'required',
                'exists:leave_types,id',
                \Illuminate\Validation\Rule::unique('leave_balances')->where(function ($query) use ($request) {
                    return $query->where('employee_id', $request->employee_id)
                        ->where('academic_year_id', $request->academic_year_id);
                })->ignore($request->id),
            ],
            'total_days'       => 'required|integer|min:0',
        ], [
            'leave_type_id.unique' => 'الموظف يمتلك رصيد مسجل مسبقاً لهذا النوع في هذه السنة الدراسية.',
        ]);

        $leaveType = LeaveType::find($request->leave_type_id);
        if ($leaveType && $policyService->hasExtendedLeaveTypeColumns() && ! $leaveType->requires_balance) {
            return back()->withErrors([
                'leave_type_id' => 'هذا النوع من الإجازات مفتوح بدون سقف رصيد سنوي ولا يحتاج لتعيين رصيد رقمي.',
            ]);
        }

        if ($request->id) {
            $balance = LeaveBalance::findOrFail($request->id);
            $balance->update(['total_days' => $request->total_days]);
        } else {
            LeaveBalance::create([
                'employee_id'      => $request->employee_id,
                'academic_year_id' => $request->academic_year_id,
                'leave_type_id'    => $request->leave_type_id,
                'total_days'       => $request->total_days,
            ]);
        }

        return back()->with('success', 'تم حفظ الرصيد بنجاح.');
    }

    public function generate(Request $request, LeavePolicyService $policyService)
    {
        $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'employee_ids'     => 'nullable|array',
            'employee_ids.*'   => 'exists:employees,id',
            'leave_type_ids'   => 'nullable|array',
            'leave_type_ids.*' => 'exists:leave_types,id',
        ]);

        $user = $request->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $branchId = $user->branch_id ?? session('active_branch_id') ?? session('branch_id');

        if ($isSystemAdmin && $request->filled('branch_id')) {
            $branchId = $request->branch_id;
        }

        $hasExtended = $policyService->hasExtendedLeaveTypeColumns();

        $leaveTypesQuery = LeaveType::query()
            ->when($branchId, fn ($q) => $q->forBranchOrGlobal((int) $branchId))
            ->active();

        $leaveTypeIds = array_values(array_filter((array) $request->input('leave_type_ids', []), fn ($v) => $v !== null && $v !== ''));
        if (! empty($leaveTypeIds)) {
            $leaveTypesQuery->whereIn('id', $leaveTypeIds);
        }
        $leaveTypes = $leaveTypesQuery->get();

        $employeesQuery = Employee::when($branchId, function ($q) use ($branchId) {
            $q->whereHas('user', function ($sq) use ($branchId) {
                $sq->where('branch_id', $branchId);
            });
        });
        $employeeIds = array_values(array_filter((array) $request->input('employee_ids', []), fn ($v) => $v !== null && $v !== ''));
        if (! empty($employeeIds)) {
            $employeesQuery->whereIn('id', $employeeIds);
        }
        $employees = $employeesQuery->get();

        $skippedTypes = [];
        $skippedNoBalanceTypes = [];

        $existingBalances = LeaveBalance::where('academic_year_id', $request->academic_year_id)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereIn('leave_type_id', $leaveTypes->pluck('id'))
            ->get()
            ->map(fn ($b) => $b->employee_id . '_' . $b->leave_type_id)
            ->toArray();

        $inserts = [];
        $now = now();

        foreach ($employees as $employee) {
            foreach ($leaveTypes as $type) {
                if ($hasExtended && ! $type->requires_balance) {
                    if (! in_array($type->name, $skippedNoBalanceTypes, true)) {
                        $skippedNoBalanceTypes[] = $type->name;
                    }
                    continue;
                }

                if ($type->default_days === null) {
                    if (! in_array($type->name, $skippedTypes, true)) {
                        $skippedTypes[] = $type->name;
                    }
                    continue;
                }

                $key = $employee->id . '_' . $type->id;
                if (! in_array($key, $existingBalances, true)) {
                    $inserts[] = [
                        'employee_id'      => $employee->id,
                        'academic_year_id' => $request->academic_year_id,
                        'leave_type_id'    => $type->id,
                        'total_days'       => $type->default_days,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ];
                }
            }
        }

        $count = count($inserts);
        if ($count > 0) {
            foreach (array_chunk($inserts, 500) as $chunk) {
                LeaveBalance::insertOrIgnore($chunk);
            }
        }

        if (count($skippedTypes) > 0) {
            $skippedNames = implode('، ', $skippedTypes);
            if ($count === 0) {
                return back()->with('error', "لم يتم توليد أي أرصدة. يرجى تحديد (الأيام الافتراضية) أولاً لأنواع الإجازات التالية: {$skippedNames}.");
            }

            return back()->with('warning', "تم توليد {$count} رصيد جديد بنجاح، وتم تخطي الأنواع التالية لعدم تحديد أيام افتراضية لها: {$skippedNames}.");
        }

        if ($count === 0) {
            return back()->with('info', 'لم يتم توليد أي أرصدة جديدة. (جميع الموظفين المحددين يمتلكون أرصدة مسبقاً للأنواع المقيدة برصيد).');
        }

        return back()->with('success', "تم توليد {$count} رصيد جديد للموظفين بنجاح.");
    }

    public function destroy(LeaveBalance $leaveBalance)
    {
        if ($leaveBalance->used_days > 0) {
            return back()->with('error', 'لا يمكن حذف الرصيد لأنه تم استخدام جزء منه في إجازات الموظف.');
        }

        $leaveBalance->delete();

        return back()->with('success', 'تم حذف رصيد الإجازة بنجاح.');
    }
}
