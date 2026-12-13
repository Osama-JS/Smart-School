<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Services\HR\LeavePolicyService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LeaveTypeController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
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

    public function index(Request $request, LeavePolicyService $policyService)
    {
        $user = $request->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $branchId = $user->branch_id ?? session('branch_id');

        if ($isSystemAdmin && $request->has('branch_id')) {
            $branchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
        }

        if ($branchId) {
            $policyService->ensureDefaultUnpaidLeaveType((int) $branchId);
        }

        $query = LeaveType::query()->with('branch');
        if ($branchId) {
            $query->forBranchOrGlobal((int) $branchId);
        }

        $types = $query->latest()->get();

        return Inertia::render('HR/Leaves/Types', [
            'leaveTypes'      => $types,
            'isSystemAdmin'   => $isSystemAdmin,
            'branches'        => $isSystemAdmin ? \App\Models\Branch::where('is_active', true)->select('id', 'name')->get() : [],
            'filters'         => $request->only(['branch_id']),
            'currentBranchId' => $branchId,
        ]);
    }

    public function store(Request $request, LeavePolicyService $policyService)
    {
        $user = $request->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        $requiresBalance = $request->has('requires_balance') ? $request->boolean('requires_balance') : true;

        $request->validate([
            'name'                 => 'required|string|max:255',
            'default_days'         => $requiresBalance ? 'required|integer|min:0' : 'nullable|integer|min:0',
            'branch_id'            => $isSystemAdmin ? 'nullable|exists:branches,id' : 'nullable',
            'is_paid'              => 'nullable|boolean',
            'requires_balance'     => 'nullable|boolean',
            'max_days_per_request' => 'nullable|integer|min:1|max:365',
            'allow_exception'      => 'nullable|boolean',
            'requires_attachment'  => 'nullable|boolean',
            'is_active'            => 'nullable|boolean',
        ]);

        $branchId = $user->branch_id ?? session('branch_id');
        if ($isSystemAdmin && $request->has('branch_id')) {
            $branchId = $request->filled('branch_id') ? (int) $request->branch_id : null;
        }

        $payload = [
            'branch_id'    => $branchId,
            'name'         => $request->name,
            'default_days' => $requiresBalance ? (int) $request->default_days : 0,
        ];

        if ($policyService->hasExtendedLeaveTypeColumns()) {
            $payload = array_merge($payload, [
                'is_paid'              => $request->has('is_paid') ? $request->boolean('is_paid') : true,
                'requires_balance'     => $requiresBalance,
                'max_days_per_request' => ! $requiresBalance && $request->filled('max_days_per_request')
                    ? (int) $request->max_days_per_request
                    : null,
                'allow_exception'      => $requiresBalance ? ($request->has('allow_exception') ? $request->boolean('allow_exception') : false) : false,
                'requires_attachment'  => $request->has('requires_attachment') ? $request->boolean('requires_attachment') : false,
                'is_active'            => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);
        }

        LeaveType::create($payload);

        return back()->with('success', 'تم إضافة نوع الإجازة بنجاح.');
    }

    public function update(Request $request, LeaveType $leave_type, LeavePolicyService $policyService)
    {
        $user = $request->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $userBranchId = $user->branch_id ?? session('branch_id');

        if (! $isSystemAdmin && $leave_type->branch_id && (int) $leave_type->branch_id !== (int) $userBranchId) {
            abort(403);
        }

        $requiresBalance = $request->has('requires_balance') ? $request->boolean('requires_balance') : (bool) ($leave_type->requires_balance ?? true);

        $request->validate([
            'name'                 => 'required|string|max:255',
            'default_days'         => $requiresBalance ? 'required|integer|min:0' : 'nullable|integer|min:0',
            'branch_id'            => $isSystemAdmin ? 'nullable|exists:branches,id' : 'nullable',
            'is_paid'              => 'nullable|boolean',
            'requires_balance'     => 'nullable|boolean',
            'max_days_per_request' => 'nullable|integer|min:1|max:365',
            'allow_exception'      => 'nullable|boolean',
            'requires_attachment'  => 'nullable|boolean',
            'is_active'            => 'nullable|boolean',
        ]);

        $payload = [
            'name'         => $request->name,
            'default_days' => $requiresBalance ? (int) $request->default_days : 0,
        ];

        if ($isSystemAdmin && $request->has('branch_id')) {
            $payload['branch_id'] = $request->filled('branch_id') ? (int) $request->branch_id : null;
        }

        if ($policyService->hasExtendedLeaveTypeColumns()) {
            $payload = array_merge($payload, [
                'is_paid'              => $request->has('is_paid') ? $request->boolean('is_paid') : (bool) $leave_type->is_paid,
                'requires_balance'     => $requiresBalance,
                'max_days_per_request' => ! $requiresBalance && $request->filled('max_days_per_request')
                    ? (int) $request->max_days_per_request
                    : null,
                'allow_exception'      => $requiresBalance ? ($request->has('allow_exception') ? $request->boolean('allow_exception') : (bool) $leave_type->allow_exception) : false,
                'requires_attachment'  => $request->has('requires_attachment') ? $request->boolean('requires_attachment') : (bool) $leave_type->requires_attachment,
                'is_active'            => $request->has('is_active') ? $request->boolean('is_active') : (bool) $leave_type->is_active,
            ]);
        }

        $leave_type->update($payload);

        return back()->with('success', 'تم تعديل نوع الإجازة بنجاح.');
    }

    public function destroy(Request $request, LeaveType $leave_type)
    {
        $user = $request->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $userBranchId = $user->branch_id ?? session('branch_id');

        if (! $isSystemAdmin && $leave_type->branch_id && (int) $leave_type->branch_id !== (int) $userBranchId) {
            abort(403);
        }

        $hasLeaves = \App\Models\Leave::where('leave_type_id', $leave_type->id)->exists();
        $hasBalances = \App\Models\LeaveBalance::where('leave_type_id', $leave_type->id)->exists();

        if ($hasLeaves || $hasBalances) {
            return back()->with('error', 'لا يمكن حذف هذا النوع من الإجازات لارتباطه بسجلات إجازات أو أرصدة لموظفين.');
        }

        $leave_type->delete();

        return back()->with('success', 'تم حذف نوع الإجازة بنجاح.');
    }
}
