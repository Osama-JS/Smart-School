<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Department;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DepartmentController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
        public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:عرض الأقسام', only: ['index', 'show']),
            new \Illuminate\Routing\Controllers\Middleware('permission:إضافة قسم', only: ['create', 'store']),
            new \Illuminate\Routing\Controllers\Middleware('permission:تعديل قسم', only: ['edit', 'update', 'transferEmployees']),
            new \Illuminate\Routing\Controllers\Middleware('permission:حذف قسم', only: ['destroy']),
        ];
    }
    public function index(Request $request)
    {
        $query = Department::with('parent')->withCount(['employees', 'children']);

        // Live Search
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        // Filter by Type (Main or Sub)
        if ($request->filled('type')) {
            if ($request->type === 'main') {
                $query->whereNull('parent_id');
            } elseif ($request->type === 'sub') {
                $query->whereNotNull('parent_id');
            }
        }

        // Filter by Parent Department
        if ($request->filled('parent_filter_id')) {
            $query->where('parent_id', $request->parent_filter_id);
        }

        // Filter by Staff Density Range
        if ($request->filled('staff_range')) {
            if ($request->staff_range === 'empty') {
                $query->has('employees', '=', 0);
            } elseif ($request->staff_range === 'low') {
                $query->has('employees', '>=', 1)->has('employees', '<=', 2);
            } elseif ($request->staff_range === 'medium') {
                $query->has('employees', '>=', 3)->has('employees', '<=', 9);
            } elseif ($request->staff_range === 'high') {
                $query->has('employees', '>=', 10);
            }
        }

        // Sorting
        if ($request->filled('sort_by')) {
            if ($request->sort_by === 'name_asc') {
                $query->orderBy('name', 'asc');
            } elseif ($request->sort_by === 'name_desc') {
                $query->orderBy('name', 'desc');
            } elseif ($request->sort_by === 'employees_desc') {
                $query->orderBy('employees_count', 'desc');
            } elseif ($request->sort_by === 'employees_asc') {
                $query->orderBy('employees_count', 'asc');
            }
        } else {
            $query->orderBy('parent_id')->orderBy('name');
        }

        $departments = $query->paginate(12)->withQueryString()->through(function ($dept) {
            return [
                'id'              => $dept->id,
                'name'            => $dept->name,
                'parent_id'       => $dept->parent_id,
                'parent_name'     => $dept->parent ? $dept->parent->name : null,
                'branch_id'       => $dept->branch_id,
                'employees_count' => $dept->employees_count,
                'children_count'  => $dept->children_count,
            ];
        });

        // Build tree for tree-view (remains full hierarchical layout representation)
        $allDepts = Department::with('children')->whereNull('parent_id')->get();
        $tree = $this->buildTree($allDepts);

        $parentOptions = Department::select('id', 'name')->orderBy('name')->get();

        $stats = [
            'total'           => Department::count(),
            'main'            => Department::whereNull('parent_id')->count(),
            'sub'             => Department::whereNotNull('parent_id')->count(),
            'total_employees' => \App\Models\Employee::count(),
        ];

        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $branches = $isAdmin ? \App\Models\Branch::select('id', 'name')->get() : [];

        return Inertia::render('HR/Departments/Index', [
            'departments'   => $departments,
            'tree'          => $tree,
            'parentOptions' => $parentOptions,
            'stats'         => $stats,
            'filters'       => $request->only(['search', 'type', 'parent_filter_id', 'staff_range', 'sort_by']),
            'branches'      => $branches,
            'isAdmin'       => $isAdmin,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'parent_id' => 'nullable|exists:departments,id',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin) {
            $validated['branch_id'] = $user->branch_id;
        } elseif (empty($validated['branch_id']) && !empty($validated['parent_id'])) {
            $parent = Department::find($validated['parent_id']);
            $validated['branch_id'] = $parent ? $parent->branch_id : null;
        }

        Department::create($validated);

        return redirect()->route('hr.departments')->with('success', 'تم إضافة القسم بنجاح');
    }

    public function update(Request $request, Department $department)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'parent_id' => 'nullable|exists:departments,id',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && $department->branch_id !== $user->branch_id) {
            abort(403, 'غير مصرح لك');
        }

        if (!$isAdmin) {
            $validated['branch_id'] = $user->branch_id;
        } elseif (empty($validated['branch_id'])) {
            if (!empty($validated['parent_id'])) {
                $parent = Department::find($validated['parent_id']);
                $validated['branch_id'] = $parent ? $parent->branch_id : null;
            } else {
                $validated['branch_id'] = $department->branch_id ?? null;
            }
        }

        $department->update($validated);

        return redirect()->route('hr.departments')->with('success', 'تم تعديل القسم بنجاح');
    }

    public function transferEmployees(Request $request, Department $department)
    {
        $validated = $request->validate([
            'target_department_id' => 'required|integer|exists:departments,id',
        ]);

        if ((int) $validated['target_department_id'] === $department->id) {
            return redirect()->back()->with('error', 'لا يمكن نقل الموظفين إلى نفس القسم.');
        }

        $target = Department::findOrFail($validated['target_department_id']);

        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && ($department->branch_id !== $user->branch_id || $target->branch_id !== $user->branch_id)) {
            return redirect()->back()->with('error', 'غير مصرح لك بنقل الموظفين خارج فرعك.');
        }

        $count = $department->employees()->count();
        if ($count === 0) {
            return redirect()->back()->with('error', 'لا يوجد موظفون في هذا القسم لنقلهم.');
        }

        $department->employees()->update(['department_id' => $target->id]);

        return redirect()->route('hr.departments')->with('success', "تم نقل {$count} موظف إلى قسم ({$target->name}) بنجاح.");
    }

    public function destroy(Request $request, Department $department)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && $department->branch_id !== $user->branch_id) {
            return redirect()->back()->with('error', 'غير مصرح لك بحذف هذا القسم.');
        }

        $request->validate([
            'transfer_to_department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $employeesCount = $department->employees()->count();
        $childrenCount = $department->children()->count();

        if ($request->filled('transfer_to_department_id')) {
            $targetId = (int) $request->input('transfer_to_department_id');
            if ($targetId === $department->id) {
                return redirect()->back()->with('error', 'لا يمكن النقل إلى نفس القسم المراد حذفه.');
            }

            $target = Department::findOrFail($targetId);

            if (!$isAdmin && $target->branch_id !== $user->branch_id) {
                return redirect()->back()->with('error', 'غير مصرح لك بالنقل إلى قسم في فرع آخر.');
            }

            try {
                DB::transaction(function () use ($department, $target) {
                    $department->employees()->update(['department_id' => $target->id]);
                    $department->children()->update(['parent_id' => $target->id]);
                    $department->delete();
                });

                return redirect()->route('hr.departments')->with('success', "تم نقل البيانات المرتبطة إلى قسم ({$target->name}) وحذف القسم بنجاح.");
            } catch (QueryException $e) {
                return redirect()->back()->with('error', 'تعذر حذف القسم لوجود سجلات أخرى مرتبطة به في النظام.');
            }
        }

        if ($employeesCount > 0) {
            return redirect()->back()->with('error', 'لا يمكن حذف القسم لوجود موظفين مرتبطين به. يرجى نقلهم أولاً أو اختيار قسم بديل للنقل.');
        }

        if ($childrenCount > 0) {
            return redirect()->back()->with('error', 'لا يمكن حذف القسم لوجود أقسام فرعية تابعة له. يرجى نقلها أولاً أو اختيار قسم بديل للنقل.');
        }

        try {
            $department->delete();
        } catch (QueryException $e) {
            return redirect()->back()->with('error', 'تعذر حذف القسم لوجود سجلات أخرى مرتبطة به في النظام.');
        }

        return redirect()->route('hr.departments')->with('success', 'تم حذف القسم بنجاح');
    }

    private function buildTree($departments)
    {
        return $departments->map(function ($dept) {
            return [
                'id'       => $dept->id,
                'name'     => $dept->name,
                'children' => $this->buildTree($dept->children),
            ];
        })->values()->toArray();
    }
}
