<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\ResultPeriod;
use App\Models\Semester;
use App\Models\Branch;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;

class ResultPeriodController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:إدارة الدرجات', only: ['index', 'store', 'update', 'destroy']),
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        $query = ResultPeriod::with(['semester.academicYear', 'branch']);

        if (!$isAdmin) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where('month_name', 'like', "%{$search}%");
        }

        if ($request->filled('period_type')) {
            $query->where('period_type', $request->period_type);
        }

        if ($request->filled('semester_id')) {
            $query->where('semester_id', $request->semester_id);
        } elseif ($request->filled('academic_year_id')) {
            $yearId = $request->academic_year_id;
            $query->whereHas('semester', fn ($q) => $q->where('academic_year_id', $yearId));
        }

        if ($request->filled('status')) {
            $today = now()->toDateString();
            if ($request->status === 'open') {
                $query->whereDate('fill_start_date', '<=', $today)
                      ->whereDate('fill_end_date', '>=', $today);
            } elseif ($request->status === 'closed') {
                $query->whereDate('fill_end_date', '<', $today);
            } elseif ($request->status === 'scheduled') {
                $query->whereDate('fill_start_date', '>', $today);
            }
        }

        $periods = $query->orderBy('fill_start_date', 'desc')
            ->paginate(15)
            ->withQueryString();

        $semesters = Semester::with(['academicYear:id,name,branch_id', 'academicYear.branch:id,name'])
            ->when(!$isAdmin && $user?->branch_id, function ($q) use ($user) {
                $q->whereHas('academicYear', fn ($yq) => $yq->where('branch_id', $user->branch_id));
            })
            ->orderBy('start_date', 'desc')
            ->get();
        $academicYears = \App\Models\AcademicYear::with('branch:id,name')
            ->when(!$isAdmin && $user?->branch_id, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->when($isAdmin && $request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->branch_id))
            ->orderBy('start_date', 'desc')
            ->get(['id', 'name', 'branch_id']);
        $branches = $isAdmin ? Branch::select('id', 'name')->get() : [];

        return Inertia::render('Academic/ResultPeriods/Index', [
            'periods'       => $periods,
            'semesters'     => $semesters,
            'academicYears' => $academicYears,
            'branches'      => $branches,
            'isAdmin'       => $isAdmin,
            'filters'       => $request->only(['search', 'period_type', 'academic_year_id', 'semester_id', 'status', 'branch_id']),
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        $rules = [
            'semester_id'     => 'required|exists:semesters,id',
            'month_name'      => 'required|string|max:255',
            'period_type'     => 'required|string|in:monthly,midterm,semester_final,exam',
            'fill_start_date' => 'required|date',
            'fill_end_date'   => 'required|date|after_or_equal:fill_start_date',
            'weeks_dates'     => 'nullable|array|max:6',
        ];

        if ($request->input('period_type') === 'monthly' && is_array($request->input('weeks_dates')) && count($request->input('weeks_dates')) > 0) {
            $rules['weeks_dates'] = 'array|min:1|max:6';
            $rules['weeks_dates.*.start_date'] = 'required|date|after_or_equal:fill_start_date|before_or_equal:fill_end_date';
            $rules['weeks_dates.*.end_date'] = 'required|date|after_or_equal:weeks_dates.*.start_date|before_or_equal:fill_end_date';
        }

        if ($isAdmin) {
            $rules['branch_id'] = 'required|exists:branches,id';
        }

        $validated = $request->validate($rules);

        if (!$isAdmin) {
            $validated['branch_id'] = $user->branch_id;
        }

        $semester = Semester::with('academicYear:id,branch_id')->find($validated['semester_id']);
        if ($semester?->academicYear?->branch_id && (int) $semester->academicYear->branch_id !== (int) $validated['branch_id']) {
            return redirect()->back()
                ->withErrors(['semester_id' => 'الفصل الدراسي المختار لا ينتمي إلى هذا الفرع.'])
                ->withInput();
        }

        ResultPeriod::create($validated);

        return redirect()->back()->with('success', 'تم إنشاء فترة الرصد بنجاح');
    }

    public function update(Request $request, ResultPeriod $resultPeriod)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && $resultPeriod->branch_id !== $user->branch_id) {
            abort(403);
        }

        $rules = [
            'semester_id'     => 'required|exists:semesters,id',
            'month_name'      => 'required|string|max:255',
            'period_type'     => 'required|string|in:monthly,midterm,semester_final,exam',
            'fill_start_date' => 'required|date',
            'fill_end_date'   => 'required|date|after_or_equal:fill_start_date',
            'weeks_dates'     => 'nullable|array|max:6',
        ];

        if ($request->input('period_type') === 'monthly' && is_array($request->input('weeks_dates')) && count($request->input('weeks_dates')) > 0) {
            $rules['weeks_dates'] = 'array|min:1|max:6';
            $rules['weeks_dates.*.start_date'] = 'required|date|after_or_equal:fill_start_date|before_or_equal:fill_end_date';
            $rules['weeks_dates.*.end_date'] = 'required|date|after_or_equal:weeks_dates.*.start_date|before_or_equal:fill_end_date';
        }

        if ($isAdmin) {
            $rules['branch_id'] = 'required|exists:branches,id';
        }

        $validated = $request->validate($rules);

        if (!$isAdmin) {
            $validated['branch_id'] = $user->branch_id;
        }

        $semester = Semester::with('academicYear:id,branch_id')->find($validated['semester_id']);
        if ($semester?->academicYear?->branch_id && (int) $semester->academicYear->branch_id !== (int) $validated['branch_id']) {
            return redirect()->back()
                ->withErrors(['semester_id' => 'الفصل الدراسي المختار لا ينتمي إلى هذا الفرع.'])
                ->withInput();
        }

        $resultPeriod->update($validated);

        return redirect()->back()->with('success', 'تم تعديل فترة الرصد بنجاح');
    }

    public function destroy(ResultPeriod $resultPeriod)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->role && $user->role->name === 'مدير النظام';

        if (!$isAdmin && $resultPeriod->branch_id !== $user->branch_id) {
            abort(403);
        }

        if ($resultPeriod->monthlyGrades()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف هذه الفترة لوجود درجات مرصودة مرتبطة بها');
        }

        if ($resultPeriod->examSchedules()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف هذه الفترة لوجود جداول اختبارات مرتبطة بها');
        }

        $resultPeriod->delete();

        return redirect()->back()->with('success', 'تم حذف فترة الرصد بنجاح');
    }
}
