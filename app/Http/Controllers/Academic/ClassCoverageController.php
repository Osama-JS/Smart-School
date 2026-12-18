<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\ClassCoverage;
use App\Models\MasterTimetable;
use App\Models\DailyPeriod;
use App\Models\Semester;
use App\Models\User;
use App\Models\Subject;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class ClassCoverageController extends Controller
{
    public function __construct(private SupervisionScopeService $scopeService)
    {
    }

    private function applyCoverageScope($query, User $user)
    {
        $allowedDivisionIds = $this->scopeService->getAllowedDivisionIds($user);
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);

        return $query
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('absent_teacher_id', $allowedTeacherIds));
    }

    /** لوحة سجلات التغطية */
    public function reportIndex(Request $request)
    {
        $user     = auth()->user();
        $branchId = $user->branch_id;

        $query = ClassCoverage::with([
            'absentTeacher:id,name',
            'substituteTeacher:id,name',
            'period:id,period_name,start_time,end_time',
            'division.grade.section',
            'subject:id,name',
            'semester:id,name',
            'recordedBy:id,name',
        ])->where('branch_id', $branchId);
        $this->applyCoverageScope($query, $user);

        // Filters
        if ($request->filled('date')) {
            $query->whereDate('coverage_date', $request->date);
        }
        if ($request->filled('absent_teacher_id')) {
            $query->where('absent_teacher_id', $request->absent_teacher_id);
        }
        if ($request->filled('substitute_teacher_id')) {
            $query->where('substitute_teacher_id', $request->substitute_teacher_id);
        }

        $coverages = $query->orderBy('coverage_date', 'desc')->get();

        // Stats
        $today     = Carbon::today();
        $weekStart = Carbon::now()->startOfWeek(Carbon::SATURDAY);
        $monthStart = Carbon::now()->startOfMonth();

        $statsBase = ClassCoverage::where('branch_id', $branchId);
        $this->applyCoverageScope($statsBase, $user);

        $stats = [
            'today'       => (clone $statsBase)->whereDate('coverage_date', $today)->count(),
            'this_week'   => (clone $statsBase)->whereBetween('coverage_date', [$weekStart, Carbon::now()])->count(),
            'this_month'  => (clone $statsBase)->whereBetween('coverage_date', [$monthStart, Carbon::now()])->count(),
            'total'       => (clone $statsBase)->count(),
        ];

        // Lists for filters
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);
        $teachers = User::where('branch_id', $branchId)
            ->whereHas('role', fn($q) => $q->whereIn('name', ['معلم', 'معلم أول', 'موجه', 'موجه تربوي', 'مشرف تربوي']))
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('id', $allowedTeacherIds))
            ->get(['id', 'name']);

        return Inertia::render('Academic/Coverage/ReportIndex', [
            'coverages' => $coverages,
            'stats'     => $stats,
            'teachers'  => $teachers,
            'filters'   => $request->only('date', 'absent_teacher_id', 'substitute_teacher_id'),
        ]);
    }

    public function reportPdf(Request $request)
    {
        $user     = auth()->user();
        $branchId = $user->branch_id;

        $query = ClassCoverage::with([
            'absentTeacher:id,name',
            'substituteTeacher:id,name',
            'period:id,period_name,start_time,end_time',
            'division.grade.section',
            'subject:id,name',
            'semester:id,name',
            'recordedBy:id,name',
        ])->where('branch_id', $branchId);
        $this->applyCoverageScope($query, $user);

        // Filters
        if ($request->filled('date')) {
            $query->whereDate('coverage_date', $request->date);
        }
        if ($request->filled('absent_teacher_id')) {
            $query->where('absent_teacher_id', $request->absent_teacher_id);
        }
        if ($request->filled('substitute_teacher_id')) {
            $query->where('substitute_teacher_id', $request->substitute_teacher_id);
        }

        $coverages = $query->orderBy('coverage_date', 'desc')->get();

        // Stats
        $today     = Carbon::today();
        $weekStart = Carbon::now()->startOfWeek(Carbon::SATURDAY);
        $monthStart = Carbon::now()->startOfMonth();

        $statsBase = ClassCoverage::where('branch_id', $branchId);
        $this->applyCoverageScope($statsBase, $user);

        $stats = [
            'today'       => (clone $statsBase)->whereDate('coverage_date', $today)->count(),
            'this_week'   => (clone $statsBase)->whereBetween('coverage_date', [$weekStart, Carbon::now()])->count(),
            'this_month'  => (clone $statsBase)->whereBetween('coverage_date', [$monthStart, Carbon::now()])->count(),
            'total'       => (clone $statsBase)->count(),
        ];

        $printSettings = json_decode($request->input('printSettings', '{}'), true);
        $paperSize = $printSettings['paperSize'] ?? 'A4';
        $brandColor = $printSettings['brandColor'] ?? '#63a22f';
        $orientation = $printSettings['orientation'] ?? 'portrait';
        $marginSetting = $printSettings['margins'] ?? 'normal';
        
        $margins = match ($marginSetting) {
            'none' => [0, 0, 0, 0],
            '1cm' => [10, 10, 10, 10],
            '2cm' => [20, 20, 20, 20],
            default => [15, 15, 15, 15],
        };

        if ($orientation === 'landscape') {
            $paperSize = \Spatie\LaravelPdf\Enums\Format::tryFrom(strtolower($paperSize)) ?? \Spatie\LaravelPdf\Enums\Format::A4;
            $margins = [$margins[0], $margins[1], $margins[2], $margins[3]];
        }

        $data = [
            'coverages' => $coverages,
            'stats' => $stats,
            'printSettings' => $printSettings,
            'brandColor' => $brandColor,
            'watermark' => $printSettings['watermark'] ?? 'none',
        ];

        $footerHtml = '
            <div style="width: 100%; padding: 0 40px 10px 40px; margin: 0; font-family: tahoma, arial, sans-serif; direction: rtl; box-sizing: border-box;">
                <div style="border-top: 1px solid #e2e8f0; padding-top: 8px; display: flex; justify-content: space-between; align-items: center; width: 100%; font-size: 9px; color: #64748b;">
                    <div style="width: 33%; text-align: right;">
                        <strong style="color: ' . $brandColor . ';">نظام الإدارة الذكية</strong> (Smart School)
                    </div>
                    <div style="width: 33%; text-align: center; color: #94a3b8;">
                        طُبع بتاريخ: ' . now()->format('Y-m-d H:i') . '
                    </div>
                    <div style="width: 33%; text-align: left;">
                        <span style="background-color: #f1f5f9; padding: 4px 10px; border-radius: 12px; font-weight: bold; color: #475569; display: inline-block;">
                            صفحة <span class="pageNumber"></span> / <span class="totalPages"></span>
                        </span>
                    </div>
                </div>
            </div>
        ';

        $pdf = Pdf::view('pdf.academic.coverage-report', $data)
            ->format($paperSize)
            ->margins($margins[0], $margins[1], $margins[2] + 12, $margins[3])
            ->footerHtml($footerHtml);

        if ($orientation === 'landscape') {
            $pdf->landscape();
        }

        return $pdf->withBrowsershot(function ($browsershot) {
                $browsershot->setChromePath('C:\Program Files (x86)\Google\Chrome\Application\chrome.exe')
                           ->noSandbox()
                           ->showBackground()
                           ->waitUntilNetworkIdle()
                           ->delay(2000);
            })
            ->download('coverage_report.pdf');
    }

    public function index(Request $request)
    {
        $user     = auth()->user();
        $branchId = $user->branch_id;

        $query = ClassCoverage::with([
            'absentTeacher:id,name',
            'substituteTeacher:id,name',
            'period:id,period_name,start_time,end_time',
            'division.grade.section',
            'subject:id,name',
            'semester:id,name',
            'recordedBy:id,name',
        ])->where('branch_id', $branchId);
        $this->applyCoverageScope($query, $user);

        // Filters
        if ($request->filled('date')) {
            $query->whereDate('coverage_date', $request->date);
        }
        if ($request->filled('absent_teacher_id')) {
            $query->where('absent_teacher_id', $request->absent_teacher_id);
        }
        if ($request->filled('substitute_teacher_id')) {
            $query->where('substitute_teacher_id', $request->substitute_teacher_id);
        }

        $coverages = $query->latest('coverage_date')->paginate(15)->withQueryString();

        // Stats
        $today     = Carbon::today();
        $weekStart = Carbon::now()->startOfWeek(Carbon::SATURDAY);
        $monthStart = Carbon::now()->startOfMonth();

        $statsBase = ClassCoverage::where('branch_id', $branchId);
        $this->applyCoverageScope($statsBase, $user);

        $stats = [
            'today'       => (clone $statsBase)->whereDate('coverage_date', $today)->count(),
            'this_week'   => (clone $statsBase)->whereBetween('coverage_date', [$weekStart, Carbon::now()])->count(),
            'this_month'  => (clone $statsBase)->whereBetween('coverage_date', [$monthStart, Carbon::now()])->count(),
            'total'       => (clone $statsBase)->count(),
        ];

        // Lists for filters
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);
        $teachers = User::where('branch_id', $branchId)
            ->whereHas('role', fn($q) => $q->whereIn('name', ['معلم', 'معلم أول', 'موجه', 'موجه تربوي', 'مشرف تربوي']))
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('id', $allowedTeacherIds))
            ->get(['id', 'name']);

        return Inertia::render('Academic/Coverage/Index', [
            'coverages' => $coverages,
            'stats'     => $stats,
            'teachers'  => $teachers,
            'filters'   => (object) $request->only(['date', 'absent_teacher_id', 'substitute_teacher_id']),
        ]);
    }

    /** شاشة إنشاء التغطية */
    public function create()
    {
        $user = auth()->user();
        $branchId = $user->branch_id;
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);
        $allowedSubjectIds = $this->scopeService->getAllowedSubjectIds($user);

        $teachers = User::where('branch_id', $branchId)
            ->whereHas('role', fn($q) => $q->whereIn('name', ['معلم', 'معلم أول', 'موجه', 'موجه تربوي', 'مشرف تربوي']))
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('id', $allowedTeacherIds))
            ->get(['id', 'name']);

        $subjects = Subject::where(fn ($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'))
            ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('id', $allowedSubjectIds))
            ->get(['id', 'name']);

        // Active semester for this branch
        $activeSemester = Semester::with('academicYear')
            ->whereHas('academicYear', fn($q) => $q->where('branch_id', $branchId)->where('is_active', true))
            ->where('is_active', true)
            ->first();

        // All semesters for manual selection
        $allSemesters = Semester::whereHas('academicYear', fn($q) => $q->where('branch_id', $branchId))
            ->get()
            ->map(fn($s) => ['id' => $s->id, 'label' => $s->name]);

        return Inertia::render('Academic/Coverage/Create', [
            'teachers'       => $teachers,
            'subjects'       => $subjects,
            'activeSemester' => $activeSemester,
            'allSemesters'   => $allSemesters,
        ]);
    }

    /**
     * API — جلب حصص المعلم الغائب في تاريخ معين
     * يُستدعى من الواجهة الأمامية عند اختيار المعلم والتاريخ
     */
    public function getTeacherPeriods(Request $request)
    {
        $request->validate([
            'teacher_id'  => 'required|exists:users,id',
            'date'        => 'required|date',
            'semester_id' => 'required|exists:semesters,id',
        ]);

        $authUser = auth()->user();
        if ($authUser) {
            $this->scopeService->assertCanAccessTeacher($authUser, (int) $request->teacher_id);
        }
        $allowedDivisionIds = $authUser ? $this->scopeService->getAllowedDivisionIds($authUser) : null;

        $dayOfWeek = Carbon::parse($request->date)->format('l'); // e.g. 'Sunday'

        // Fetch the teacher's scheduled slots for that day
        $slots = MasterTimetable::with([
            'period:id,period_name,start_time,end_time',
            'division.grade.section',
            'subject:id,name,icon',
        ])
            ->where('semester_id', $request->semester_id)
            ->where('teacher_id', $request->teacher_id)
            ->where('day_of_week', $dayOfWeek)
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->get();

        // Check if a coverage already exists for each slot on that date
        $existingCoverages = ClassCoverage::where('absent_teacher_id', $request->teacher_id)
            ->whereDate('coverage_date', $request->date)
            ->pluck('period_id')
            ->toArray();

        // Calculate busy teachers for these periods
        $busyTeachers = [];
        $periodIds = $slots->pluck('period_id')->unique();
        if ($periodIds->isNotEmpty()) {
            $busyTimetables = MasterTimetable::where('semester_id', $request->semester_id)
                ->whereIn('period_id', $periodIds)
                ->where('day_of_week', $dayOfWeek)
                ->get(['period_id', 'teacher_id']);

            foreach ($busyTimetables as $bt) {
                $busyTeachers[$bt->period_id][] = $bt->teacher_id;
            }
            
            // Also include teachers who are assigned as substitutes on that day for these periods
            $substitutes = ClassCoverage::where('coverage_date', $request->date)
                ->whereIn('period_id', $periodIds)
                ->whereNotNull('substitute_teacher_id')
                ->get(['period_id', 'substitute_teacher_id']);
                
            foreach ($substitutes as $sub) {
                $busyTeachers[$sub->period_id][] = $sub->substitute_teacher_id;
            }
        }

        return response()->json([
            'day'               => $dayOfWeek,
            'slots'             => $slots,
            'existingCoverages' => $existingCoverages,
            'busyTeachers'      => $busyTeachers,
        ]);
    }

    /** حفظ التغطيات (دفعة واحدة) */
    public function store(Request $request)
    {
        $request->validate([
            'coverage_date'     => 'required|date',
            'absent_teacher_id' => 'required|exists:users,id',
            'semester_id'       => 'required|exists:semesters,id',
            'coverages'         => 'required|array|min:1',
            'coverages.*.period_id'              => 'required|exists:daily_periods,id',
            'coverages.*.division_id'            => 'required|exists:divisions,id',
            'coverages.*.substitute_teacher_id'  => 'nullable|exists:users,id',
            'coverages.*.subject_id'             => 'nullable|exists:subjects,id',
            'coverages.*.coverage_type'          => 'nullable|in:substitution,free,merged',
            'coverages.*.notes'                  => 'nullable|string|max:500',
        ]);

        $user       = auth()->user();
        $branchId   = $user->branch_id;
        $recordedBy = $user->id;
        $created    = 0;

        $this->scopeService->assertCanAccessTeacher($user, (int) $request->absent_teacher_id);

        foreach ($request->coverages as $coverage) {
            // Skip entries without a substitute (not mandatory)
            if (empty($coverage['substitute_teacher_id'])) {
                continue;
            }
            $this->scopeService->assertCanAccessDivision($user, (int) $coverage['division_id']);

            // Conflict check: does the substitute already have a real class at this period on this day?
            $conflict = false;
            if (($coverage['coverage_type'] ?? 'substitution') !== 'merged') {
                $dayOfWeek = Carbon::parse($request->coverage_date)->format('l');
                
                $originalConflict = MasterTimetable::where('semester_id', $request->semester_id)
                    ->where('teacher_id', $coverage['substitute_teacher_id'])
                    ->where('period_id', $coverage['period_id'])
                    ->where('day_of_week', $dayOfWeek)
                    ->exists();

                $substituteConflict = ClassCoverage::where('coverage_date', $request->coverage_date)
                    ->where('period_id', $coverage['period_id'])
                    ->where('substitute_teacher_id', $coverage['substitute_teacher_id'])
                    ->exists();

                $conflict = $originalConflict || $substituteConflict;
            }

            if ($conflict) {
                return back()->with('error',
                    'تعارض: المعلم البديل لديه حصة أصلية أو تغطية أخرى في نفس التوقيت. يرجى اختيار معلم آخر، أو استخدام خيار "دمج فصلين".'
                );
            }

            // Also check if another coverage already exists for this slot
            $duplicate = ClassCoverage::where('coverage_date', $request->coverage_date)
                ->where('period_id', $coverage['period_id'])
                ->where('absent_teacher_id', $request->absent_teacher_id)
                ->exists();

            if ($duplicate) {
                continue; // skip silently
            }

            $record = ClassCoverage::create([
                'coverage_date'          => $request->coverage_date,
                'period_id'              => $coverage['period_id'],
                'division_id'            => $coverage['division_id'],
                'semester_id'            => $request->semester_id,
                'subject_id'             => $coverage['subject_id'] ?? null,
                'branch_id'              => $branchId,
                'absent_teacher_id'      => $request->absent_teacher_id,
                'substitute_teacher_id'  => $coverage['substitute_teacher_id'],
                'recorded_by'            => $recordedBy,
                'coverage_type'          => $coverage['coverage_type'] ?? 'substitution',
                'notes'                  => $coverage['notes'] ?? null,
                'substitute_notified'    => false, // will be true when notification service ready
            ]);

            // Placeholder — notify substitute teacher
            // $record->notifySubstitute();

            $created++;
        }

        if ($created === 0) {
            return back()->with('warning', 'لم يتم تسجيل أي تغطية. تأكد من اختيار معلم بديل لحصة واحدة على الأقل.');
        }

        return redirect()->route('academic.coverage.index')
            ->with('success', "تم تسجيل {$created} تغطية بنجاح.");
    }

    /** حذف سجل تغطية */
    public function destroy(ClassCoverage $coverage)
    {
        $user = auth()->user();
        $branchId = $user->branch_id;
        if ($coverage->branch_id !== $branchId) {
            abort(403);
        }
        if ($coverage->division_id) {
            $this->scopeService->assertCanAccessDivision($user, (int) $coverage->division_id);
        }

        $coverage->delete();
        return back()->with('success', 'تم حذف سجل التغطية بنجاح.');
    }
}
