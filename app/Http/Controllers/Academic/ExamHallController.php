<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ExamHall;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExamHallController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:إدارة الجداول الدراسية|إدارة الدرجات|إدارة النظام', only: ['index', 'store', 'update', 'destroy']),
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        $query = ExamHall::with('branch:id,name')->withCount('seatAssignments');

        if (!$isAdmin && $user?->branch_id) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                  ->orWhere('code', 'like', "%{$s}%")
                  ->orWhere('building', 'like', "%{$s}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('gender_scope')) {
            $query->where('gender_scope', $request->gender_scope);
        }

        if ($request->filled('mixed')) {
            $query->where('allow_mixed_grades', $request->mixed === '1');
        }

        $statsQuery = clone $query;
        $stats = [
            'total_halls'     => (clone $statsQuery)->count(),
            'active_halls'    => (clone $statsQuery)->where('is_active', true)->count(),
            'mixed_halls'     => (clone $statsQuery)->where('allow_mixed_grades', true)->count(),
            'total_capacity'  => (int) (clone $statsQuery)->sum('capacity'),
            'total_effective' => (int) (clone $statsQuery)->sum('effective_capacity'),
        ];

        $halls = $query->orderBy('building')
            ->orderBy('floor')
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $branches = $isAdmin ? Branch::select('id', 'name')->get() : [];

        return Inertia::render('Academic/ExamHalls/Index', [
            'halls'    => $halls,
            'stats'    => $stats,
            'branches' => $branches,
            'isAdmin'  => $isAdmin,
            'filters'  => $request->only(['search', 'status', 'gender_scope', 'mixed', 'branch_id']),
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        $validated = $request->validate([
            'branch_id'          => $isAdmin ? 'required|exists:branches,id' : 'nullable',
            'name'               => 'required|string|max:255',
            'code'               => 'nullable|string|max:40',
            'building'           => 'nullable|string|max:100',
            'floor'              => 'nullable|string|max:50',
            'capacity'           => 'required|integer|min:1|max:500',
            'effective_capacity' => 'nullable|integer|min:1|max:500|lte:capacity',
            'gender_scope'       => 'required|in:all,male,female',
            'allow_mixed_grades' => 'boolean',
            'is_active'          => 'boolean',
            'notes'              => 'nullable|string|max:1000',
        ]);

        if (!$isAdmin) {
            $validated['branch_id'] = $user?->branch_id;
        }
        $validated['effective_capacity'] = $validated['effective_capacity'] ?: $validated['capacity'];
        $validated['allow_mixed_grades'] = $request->boolean('allow_mixed_grades', true);
        $validated['is_active'] = $request->boolean('is_active', true);

        ExamHall::create($validated);

        return redirect()->back()->with('success', 'تم إضافة قاعة الاختبار بنجاح.');
    }

    public function update(Request $request, ExamHall $examHall)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && $examHall->branch_id !== $user?->branch_id) {
            abort(403);
        }

        $validated = $request->validate([
            'branch_id'          => $isAdmin ? 'required|exists:branches,id' : 'nullable',
            'name'               => 'required|string|max:255',
            'code'               => 'nullable|string|max:40',
            'building'           => 'nullable|string|max:100',
            'floor'              => 'nullable|string|max:50',
            'capacity'           => 'required|integer|min:1|max:500',
            'effective_capacity' => 'nullable|integer|min:1|max:500|lte:capacity',
            'gender_scope'       => 'required|in:all,male,female',
            'allow_mixed_grades' => 'boolean',
            'is_active'          => 'boolean',
            'notes'              => 'nullable|string|max:1000',
        ]);

        if (!$isAdmin) {
            $validated['branch_id'] = $user?->branch_id;
        }
        $validated['effective_capacity'] = $validated['effective_capacity'] ?: $validated['capacity'];
        $validated['allow_mixed_grades'] = $request->boolean('allow_mixed_grades', $examHall->allow_mixed_grades);
        $validated['is_active'] = $request->boolean('is_active', $examHall->is_active);

        $examHall->update($validated);

        return redirect()->back()->with('success', 'تم تحديث بيانات القاعة بنجاح.');
    }

    public function destroy(ExamHall $examHall)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && $examHall->branch_id !== $user?->branch_id) {
            abort(403);
        }

        if ($examHall->seatAssignments()->exists() || $examHall->itemAllocations()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف القاعة لارتباطها بجداول اختبارات أو أرقام جلوس. يمكنك تعطيلها بدلاً من الحذف.');
        }

        $examHall->delete();

        return redirect()->back()->with('success', 'تم حذف القاعة بنجاح.');
    }
}
