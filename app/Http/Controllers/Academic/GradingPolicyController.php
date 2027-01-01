<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\GradingPolicy;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GradingPolicyController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:إدارة الدرجات', only: ['index', 'save']),
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $branchId = $isAdmin
            ? ($request->filled('branch_id') ? (int) $request->branch_id : null)
            : $user?->branch_id;

        $policy = GradingPolicy::forBranch($branchId);
        $branches = $isAdmin ? Branch::select('id', 'name')->get() : [];

        return Inertia::render('Academic/GradingPolicy/Index', [
            'policy'   => $policy,
            'branches' => $branches,
            'isAdmin'  => $isAdmin,
            'filters'  => ['branch_id' => $branchId],
        ]);
    }

    public function save(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        $validated = $request->validate([
            'branch_id'              => 'nullable|exists:branches,id',
            'weekly_oral_max'        => 'required|numeric|min:0|max:100',
            'weekly_homework_max'    => 'required|numeric|min:0|max:100',
            'monthly_behavior_max'   => 'required|numeric|min:0|max:100',
            'monthly_exam_max'       => 'required|numeric|min:0|max:200',
            'weeks_per_month'        => 'required|integer|min:1|max:6',
            'semester_aggregate_max' => 'required|numeric|min:0|max:200',
            'final_exam_max'         => 'required|numeric|min:0|max:200',
        ]);

        $targetBranchId = $isAdmin ? ($validated['branch_id'] ?? null) : $user?->branch_id;

        GradingPolicy::updateOrCreate(
            ['branch_id' => $targetBranchId],
            [
                'weekly_oral_max'        => $validated['weekly_oral_max'],
                'weekly_homework_max'    => $validated['weekly_homework_max'],
                'monthly_behavior_max'   => $validated['monthly_behavior_max'],
                'monthly_exam_max'       => $validated['monthly_exam_max'],
                'weeks_per_month'        => $validated['weeks_per_month'],
                'semester_aggregate_max' => $validated['semester_aggregate_max'],
                'final_exam_max'         => $validated['final_exam_max'],
            ]
        );

        return redirect()->back()->with('success', 'تم حفظ سياسة الدرجات الموحدة لجميع المواد بنجاح.');
    }
}
