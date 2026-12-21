<?php

namespace App\Http\Controllers\Executive;

use App\Http\Controllers\Controller;
use App\Jobs\Executive\SendChairmanCircularPushJob;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\Leave;
use App\Models\Notification;
use App\Models\Report;
use App\Models\Role;
use App\Models\StudentDiscount;
use App\Models\StudyPlan;
use App\Models\User;
use App\Services\Executive\ChairmanApprovalService;
use App\Services\Executive\ExecutiveCache;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class ExecutivePagesController extends Controller
{
    // =========================================================================
    // 1. مركز الاعتمادات والقرارات الموحد (/executive/approvals)
    // =========================================================================
    public function approvals(Request $request)
    {
        $branchId = $request->query('branch_id');
        $branchId = ($branchId && $branchId !== 'all') ? (int) $branchId : null;
        $search = trim((string) $request->query('search', ''));
        $like = $search !== '' ? "%{$search}%" : null;

        $branches = Branch::select('id', 'name', 'is_active')->orderBy('name')->get();

        // 1) Employee Requests
        $employeeRequestsQuery = EmployeeRequest::where('status', 'pending')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($like, function ($q) use ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('type', 'like', $like)
                        ->orWhere('employee_notes', 'like', $like)
                        ->orWhereHas('employee.user', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('branch', fn ($bq) => $bq->where('name', 'like', $like));
                });
            });
        $employeeRequestsCount = (clone $employeeRequestsQuery)->count();
        $employeeRequests = (clone $employeeRequestsQuery)
            ->with(['employee.user', 'branch'])
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($r) => [
                'id'          => $r->id,
                'item_type'   => 'request',
                'title'       => $r->type_label ?? $r->type ?? 'طلب إداري',
                'person_name' => $r->employee?->user?->name ?? '—',
                'branch_id'   => $r->branch_id,
                'branch_name' => $r->branch?->name ?? 'غير محدد',
                'summary'     => $r->employee_notes ?: 'طلب إداري بانتظار المراجعة والاعتماد',
                'created_at'  => $r->created_at?->format('Y-m-d H:i'),
                'human_time'  => $r->created_at?->diffForHumans(),
            ]);

        // 2) Leaves
        $leavesQuery = Leave::where('status', 'pending')
            ->when($branchId, fn ($q) => $q->whereHas('employee.user', fn ($uq) => $uq->where('branch_id', $branchId)))
            ->when($like, function ($q) use ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('reason', 'like', $like)
                        ->orWhereHas('employee.user', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('leaveType', fn ($ltq) => $ltq->where('name', 'like', $like))
                        ->orWhereHas('employee.user.branch', fn ($bq) => $bq->where('name', 'like', $like));
                });
            });
        $leavesCount = (clone $leavesQuery)->count();
        $leaves = (clone $leavesQuery)
            ->with(['employee.user.branch', 'leaveType'])
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($l) => [
                'id'          => $l->id,
                'item_type'   => 'leave',
                'title'       => $l->leaveType?->name ?? 'طلب إجازة',
                'person_name' => $l->employee?->user?->name ?? '—',
                'branch_id'   => $l->employee?->user?->branch_id,
                'branch_name' => $l->employee?->user?->branch?->name ?? 'غير محدد',
                'summary'     => trim(
                    ($l->start_date ? $l->start_date->format('Y-m-d') : '') .
                    ($l->end_date ? ' ← ' . $l->end_date->format('Y-m-d') : '') .
                    ($l->reason ? ' • ' . $l->reason : '')
                ),
                'created_at'  => $l->created_at?->format('Y-m-d H:i'),
                'human_time'  => $l->created_at?->diffForHumans(),
            ]);

        // 3) Employee Appraisals (only manager-evaluated appraisals ready for final approval)
        $appraisalsQuery = EmployeeAppraisal::where('status', 'pending_hr')
            ->when($branchId, fn ($q) => $q->whereHas('employee.user', fn ($uq) => $uq->where('branch_id', $branchId)))
            ->when($like, function ($q) use ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->whereHas('employee.user', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('cycle', fn ($cq) => $cq->where('title', 'like', $like))
                        ->orWhereHas('template', fn ($tq) => $tq->where('title', 'like', $like))
                        ->orWhereHas('employee.user.branch', fn ($bq) => $bq->where('name', 'like', $like));
                });
            });
        $appraisalsCount = (clone $appraisalsQuery)->count();
        $appraisals = (clone $appraisalsQuery)
            ->with(['employee.user.branch', 'cycle', 'template'])
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($a) => [
                'id'          => $a->id,
                'item_type'   => 'appraisal',
                'title'       => ($a->cycle?->title ?? $a->cycle?->name ?? 'تقييم أداء') . ($a->template ? ' — ' . ($a->template->title ?? $a->template->name) : ''),
                'person_name' => $a->employee?->user?->name ?? '—',
                'branch_id'   => $a->employee?->user?->branch_id,
                'branch_name' => $a->employee?->user?->branch?->name ?? 'غير محدد',
                'summary'     => 'الحالة: ' . ($a->status === 'pending_hr' ? 'بانتظار الاعتماد النهائي' : 'بانتظار تقييم المدير')
                    . ($a->final_score !== null ? " • الدرجة: {$a->final_score}" : ($a->manager_score !== null ? " • تقييم المدير: {$a->manager_score}" : '')),
                'created_at'  => $a->created_at?->format('Y-m-d H:i'),
                'human_time'  => $a->created_at?->diffForHumans(),
            ]);

        // 4) Study Plans
        $studyPlansQuery = StudyPlan::where('status', 'pending')
            ->when($branchId, fn ($q) => $q->whereHas('teacher', fn ($uq) => $uq->where('branch_id', $branchId)))
            ->when($like, function ($q) use ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhereHas('teacher', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('subject', fn ($sq) => $sq->where('name', 'like', $like))
                        ->orWhereHas('teacher.branch', fn ($bq) => $bq->where('name', 'like', $like));
                });
            });
        $studyPlansCount = (clone $studyPlansQuery)->count();
        $studyPlans = (clone $studyPlansQuery)
            ->with(['teacher.branch', 'grade', 'subject'])
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($sp) => [
                'id'          => $sp->id,
                'item_type'   => 'study_plan',
                'title'       => $sp->title ?: ('خطة دراسية — ' . ($sp->subject?->name ?? '')),
                'person_name' => $sp->teacher?->name ?? '—',
                'branch_id'   => $sp->teacher?->branch_id,
                'branch_name' => $sp->teacher?->branch?->name ?? 'غير محدد',
                'summary'     => trim(($sp->grade?->name ?? '') . ' • ' . ($sp->subject?->name ?? '') . ($sp->month ? ' • ' . $sp->month : ''), ' •'),
                'created_at'  => $sp->created_at?->format('Y-m-d H:i'),
                'human_time'  => $sp->created_at?->diffForHumans(),
            ]);

        // 5) Reports (including Disciplinary Council & Official Reports)
        $reportsQuery = Report::whereIn('status', ['pending', 'submitted'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($like, function ($q) use ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('period_label', 'like', $like)
                        ->orWhereHas('template', fn ($tq) => $tq->where('name', 'like', $like))
                        ->orWhereHas('submitter', fn ($sq) => $sq->where('name', 'like', $like))
                        ->orWhereHas('branch', fn ($bq) => $bq->where('name', 'like', $like));
                });
            });
        $reportsCount = (clone $reportsQuery)->count();
        $reports = (clone $reportsQuery)
            ->with(['template', 'submitter.branch', 'branch'])
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($rep) => [
                'id'          => $rep->id,
                'item_type'   => 'report',
                'title'       => $rep->template?->name ?? 'تقرير رسمي',
                'person_name' => $rep->submitter?->name ?? '—',
                'branch_id'   => $rep->branch_id ?? $rep->submitter?->branch_id,
                'branch_name' => $rep->branch?->name ?? $rep->submitter?->branch?->name ?? 'غير محدد',
                'summary'     => $rep->period_label ?: 'تقرير مرفوع للاعتماد والمراجعة',
                'created_at'  => $rep->created_at?->format('Y-m-d H:i'),
                'human_time'  => $rep->created_at?->diffForHumans(),
                'view_url'    => route('reports.show', $rep->id),
            ]);

        // 6) Student Discounts (Finance)
        $discountsQuery = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->where('status', StudentDiscount::STATUS_PENDING)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($like, function ($q) use ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('reason', 'like', $like)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('invoice', fn ($iq) => $iq->withoutGlobalScope('branch_isolation')->where('invoice_number', 'like', $like))
                        ->orWhereHas('branch', fn ($bq) => $bq->where('name', 'like', $like));
                });
            });
        $discountsCount = (clone $discountsQuery)->count();
        $discounts = (clone $discountsQuery)
            ->with([
                'student.user:id,name',
                'invoice' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->select('id', 'invoice_number'),
                'branch:id,name',
                'requestedBy:id,name',
            ])
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($d) => [
                'id'          => $d->id,
                'item_type'   => 'student_discount',
                'title'       => $d->title . ' (' . $d->value . ($d->type === 'percentage' ? '%' : '') . ')',
                'person_name' => $d->student?->user?->name ?? '—',
                'branch_id'   => $d->branch_id,
                'branch_name' => $d->branch?->name ?? 'غير محدد',
                'summary'     => trim(
                    'فاتورة: ' . ($d->invoice?->invoice_number ?? '—') .
                    ' • المبلغ: ' . number_format((float) $d->calculated_amount, 2) .
                    ($d->reason ? ' • ' . $d->reason : '')
                ),
                'created_at'  => $d->created_at?->format('Y-m-d H:i'),
                'human_time'  => $d->created_at?->diffForHumans(),
                'view_url'    => route('finance.students.show', $d->student_id),
            ]);

        return Inertia::render('Executive/Approvals', [
            'branches'        => $branches,
            'selectedBranch'  => $branchId ? (string) $branchId : 'all',
            'search'          => $search,
            'items' => [
                'requests'    => $employeeRequests,
                'leaves'      => $leaves,
                'appraisals'  => $appraisals,
                'study_plans' => $studyPlans,
                'reports'     => $reports,
                'discounts'   => $discounts,
            ],
            'counts' => [
                'requests'    => $employeeRequestsCount,
                'leaves'      => $leavesCount,
                'appraisals'  => $appraisalsCount,
                'study_plans' => $studyPlansCount,
                'reports'     => $reportsCount,
                'discounts'   => $discountsCount,
                'total'       => $employeeRequestsCount + $leavesCount + $appraisalsCount + $studyPlansCount + $reportsCount + $discountsCount,
            ],
        ]);
    }

    public function decideApproval(
        Request $request,
        NotificationService $notificationService,
        ChairmanApprovalService $approvalService
    ) {
        $validated = $request->validate([
            'item_type' => ['required', 'in:request,leave,appraisal,study_plan,report,student_discount'],
            'item_id'   => ['required', 'integer'],
            'decision'  => ['required', 'in:approve,reject'],
            'notes'     => ['nullable', 'string', 'max:1000'],
        ]);

        $chairman = auth()->user();
        $isApprove = $validated['decision'] === 'approve';

        $result = $approvalService->decide(
            $chairman,
            $validated['item_type'],
            (int) $validated['item_id'],
            $validated['decision'],
            $validated['notes'] ?? null
        );

        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error']);
        }

        ExecutiveCache::forgetDashboard();

        if ($result['target_user_id']) {
            try {
                $notificationService->sendInternalNotification(
                    $result['target_user_id'],
                    $result['notif_title'],
                    $result['notif_msg'],
                    'executive_decision',
                    $chairman->id
                );
            } catch (\Throwable) {
                // Non-blocking notification
            }
        }

        return redirect()->back()->with(
            'success',
            $isApprove ? 'تم تنفيذ الاعتماد بنجاح وإشعار صاحب الطلب.' : 'تم تسجيل الرفض/الإعادة بنجاح وإشعار صاحب الطلب.'
        );
    }

    public function bulkDecideApproval(
        Request $request,
        NotificationService $notificationService,
        ChairmanApprovalService $approvalService
    ) {
        $validated = $request->validate([
            'items'             => ['required', 'array', 'min:1', 'max:50'],
            'items.*.item_type' => ['required', 'in:request,leave,appraisal,study_plan,report,student_discount'],
            'items.*.item_id'   => ['required', 'integer'],
            'decision'          => ['required', 'in:approve,reject'],
            'notes'             => ['nullable', 'string', 'max:1000'],
        ]);

        $chairman = auth()->user();
        $isApprove = $validated['decision'] === 'approve';
        $notes = $validated['notes'] ?? null;

        $succeeded = 0;
        $skipped = 0;

        foreach ($validated['items'] as $entry) {
            try {
                $result = $approvalService->decide(
                    $chairman,
                    $entry['item_type'],
                    (int) $entry['item_id'],
                    $validated['decision'],
                    $notes
                );
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $skipped++;
                continue;
            }

            if (! $result['ok']) {
                $skipped++;
                continue;
            }

            $succeeded++;

            if ($result['target_user_id']) {
                try {
                    $notificationService->sendInternalNotification(
                        $result['target_user_id'],
                        $result['notif_title'],
                        $result['notif_msg'],
                        'executive_decision',
                        $chairman->id
                    );
                } catch (\Throwable) {
                    // Non-blocking notification
                }
            }
        }

        if ($succeeded === 0) {
            return redirect()->back()->with('error', 'لم يتم تنفيذ القرار على أي عنصر؛ ربما سبق البتّ فيها أو لم تعد مؤهلة.');
        }

        ExecutiveCache::forgetDashboard();

        $actionWord = $isApprove ? 'اعتماد' : 'رفض/إعادة';
        $message = "تم {$actionWord} ({$succeeded}) عنصر بنجاح.";
        if ($skipped > 0) {
            $message .= " تم تخطي ({$skipped}) عنصر غير مؤهل أو سبق البتّ فيه.";
        }

        return redirect()->back()->with('success', $message);
    }

    // =========================================================================
    // 2. مقارنة الأداء الأكاديمي والنتائج بين الفروع (/executive/academic-comparison)
    // =========================================================================
    public function academicComparison(Request $request)
    {
        $termFilter = in_array($request->query('term'), ['all', '1', '2'], true)
            ? $request->query('term')
            : 'all';

        $availableYears = AcademicYear::select('name')
            ->distinct()
            ->orderByDesc('name')
            ->pluck('name')
            ->values();

        $rawYear = (string) $request->query('year', 'active');
        $yearFilter = ($rawYear === 'active' || $rawYear === 'all' || $availableYears->contains($rawYear))
            ? $rawYear
            : 'active';

        $cacheKey = ExecutiveCache::academicComparisonKey($yearFilter, $termFilter);
        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        $data = Cache::remember(
            $cacheKey,
            ExecutiveCache::DASHBOARD_TTL_SECONDS,
            fn () => $this->buildAcademicComparisonData($termFilter, $yearFilter, $availableYears)
        );

        return Inertia::render('Executive/AcademicComparison', $data);
    }

    public function exportAcademicComparisonPdf(Request $request)
    {
        set_time_limit(180);
        ini_set('memory_limit', '512M');

        $termFilter = in_array($request->query('term'), ['all', '1', '2'], true)
            ? $request->query('term')
            : 'all';

        $availableYears = AcademicYear::select('name')
            ->distinct()
            ->orderByDesc('name')
            ->pluck('name')
            ->values();

        $rawYear = (string) $request->query('year', 'active');
        $yearFilter = ($rawYear === 'active' || $rawYear === 'all' || $availableYears->contains($rawYear))
            ? $rawYear
            : 'active';

        $data = Cache::remember(
            ExecutiveCache::academicComparisonKey($yearFilter, $termFilter),
            ExecutiveCache::DASHBOARD_TTL_SECONDS,
            fn () => $this->buildAcademicComparisonData($termFilter, $yearFilter, $availableYears)
        );
        $data['generatedAt'] = now()->format('Y-m-d H:i');
        $data['generatedBy'] = auth()->user()?->name ?? 'رئيس مجلس الإدارة';

        $fileName = 'executive-academic-comparison-' . now()->format('Y-m-d') . '.pdf';
        $tempPath = storage_path('app/temp-' . uniqid('exec-acad-', true) . '.pdf');

        try {
            Pdf::view('pdf.executive.academic-comparison', $data)
                ->format('A4')
                ->landscape()
                ->margins(10, 10, 12, 10)
                ->save($tempPath);
        } catch (\Throwable $e) {
            if (file_exists($tempPath)) {
                @unlink($tempPath);
            }
            throw $e;
        }

        return response()->download($tempPath, $fileName)->deleteFileAfterSend(true);
    }

    protected function buildAcademicComparisonData(string $termFilter, string $yearFilter, $availableYears): array
    {
        $branches = Branch::orderBy('name')->get(['id', 'name', 'is_active']);

        $baseSemQuery = function () use ($yearFilter, $termFilter) {
            return DB::table('semester_results as sr')
                ->join('semesters as sem', 'sem.id', '=', 'sr.semester_id')
                ->join('academic_years as ay', 'ay.id', '=', 'sem.academic_year_id')
                ->when($yearFilter === 'active', fn ($q) => $q->where('ay.is_active', true))
                ->when($yearFilter !== 'active' && $yearFilter !== 'all', fn ($q) => $q->where('ay.name', $yearFilter))
                ->when($termFilter !== 'all', fn ($q) => $q->where('sem.term_number', (int) $termFilter));
        };

        // 1) Overall summary in SQL
        $overallRow = $baseSemQuery()
            ->select(
                DB::raw('COUNT(*) as total_records'),
                DB::raw('COUNT(DISTINCT sr.enrollment_id) as total_students'),
                DB::raw('AVG(sr.semester_total) as overall_avg'),
                DB::raw('SUM(CASE WHEN sr.semester_total >= 50 THEN 1 ELSE 0 END) as total_pass')
            )
            ->first();

        // 2) Branch stats in SQL
        $branchStats = $baseSemQuery()
            ->select(
                'sr.branch_id',
                DB::raw('COUNT(*) as records_count'),
                DB::raw('COUNT(DISTINCT sr.enrollment_id) as unique_enrollments'),
                DB::raw('AVG(sr.semester_total) as avg_score'),
                DB::raw('SUM(CASE WHEN sr.semester_total >= 50 THEN 1 ELSE 0 END) as pass_count'),
                DB::raw('SUM(CASE WHEN sr.semester_total >= 90 THEN 1 ELSE 0 END) as excellence_count')
            )
            ->groupBy('sr.branch_id')
            ->get()
            ->keyBy('branch_id');

        // 3) Grade stats in SQL
        $gradeComparison = $baseSemQuery()
            ->join('enrollments as en', 'en.id', '=', 'sr.enrollment_id')
            ->join('divisions as d', 'd.id', '=', 'en.division_id')
            ->leftJoin('grades as g', 'g.id', '=', 'd.grade_id')
            ->select(
                DB::raw("COALESCE(g.name, 'غير محدد') as grade_name"),
                DB::raw('COUNT(*) as records'),
                DB::raw('AVG(sr.semester_total) as avg_score'),
                DB::raw('SUM(CASE WHEN sr.semester_total >= 50 THEN 1 ELSE 0 END) as pass_cnt')
            )
            ->groupBy('g.id', 'g.name')
            ->orderByDesc('avg_score')
            ->get()
            ->map(function ($row) {
                $cnt = (int) $row->records;
                $pass = (int) $row->pass_cnt;

                return [
                    'grade_name' => $row->grade_name,
                    'records'    => $cnt,
                    'avg_score'  => $cnt > 0 ? round((float) $row->avg_score, 1) : 0,
                    'pass_rate'  => $cnt > 0 ? round(($pass / $cnt) * 100, 1) : 0,
                ];
            })
            ->values();

        // 4) Subject stats in SQL
        $subjectRanking = $baseSemQuery()
            ->leftJoin('subjects as subj', 'subj.id', '=', 'sr.subject_id')
            ->select(
                DB::raw("COALESCE(subj.name, 'مادة غير محددة') as subject_name"),
                DB::raw('COUNT(*) as records'),
                DB::raw('AVG(sr.semester_total) as avg_score'),
                DB::raw('SUM(CASE WHEN sr.semester_total >= 50 THEN 1 ELSE 0 END) as pass_cnt')
            )
            ->groupBy('subj.id', 'subj.name')
            ->get()
            ->map(function ($row) {
                $cnt = (int) $row->records;
                $pass = (int) $row->pass_cnt;

                return [
                    'subject_name' => $row->subject_name,
                    'records'      => $cnt,
                    'avg_score'    => $cnt > 0 ? round((float) $row->avg_score, 1) : 0,
                    'pass_rate'    => $cnt > 0 ? round(($pass / $cnt) * 100, 1) : 0,
                ];
            })
            ->values();

        $topSubjects = $subjectRanking->sortByDesc('avg_score')->take(6)->values();
        $lowestSubjects = $subjectRanking->sortBy('avg_score')->take(6)->values();

        // 5) Stream submitted MonthlyGrades via cursor() with minimal columns
        $monthlyQuery = DB::table('monthly_grades as mg')
            ->join('semesters as sem', 'sem.id', '=', 'mg.semester_id')
            ->join('academic_years as ay', 'ay.id', '=', 'sem.academic_year_id')
            ->join('enrollments as en', 'en.id', '=', 'mg.enrollment_id')
            ->join('divisions as d', 'd.id', '=', 'en.division_id')
            ->leftJoin('result_periods as rp', 'rp.id', '=', 'mg.period_id')
            ->where('mg.is_submitted', true)
            ->when($yearFilter === 'active', fn ($q) => $q->where('ay.is_active', true))
            ->when($yearFilter !== 'active' && $yearFilter !== 'all', fn ($q) => $q->where('ay.name', $yearFilter))
            ->when($termFilter !== 'all', fn ($q) => $q->where('sem.term_number', (int) $termFilter))
            ->select('d.branch_id', 'mg.scores', 'rp.month_name', 'rp.fill_start_date', 'mg.created_at');

        $monthlySums = [];
        $monthlyCounts = [];
        $trendBuckets = [];
        $globalMonthlySum = 0.0;
        $globalMonthlyCount = 0;

        foreach ($monthlyQuery->cursor() as $mg) {
            $bId = (int) ($mg->branch_id ?? 0);
            if ($bId <= 0) {
                continue;
            }
            $scores = is_string($mg->scores)
                ? (json_decode($mg->scores, true) ?? [])
                : (is_array($mg->scores) ? $mg->scores : []);
            $total = isset($scores['grand_total'])
                ? (float) $scores['grand_total']
                : (float) array_sum(array_filter($scores, 'is_numeric'));

            $monthlySums[$bId] = ($monthlySums[$bId] ?? 0.0) + $total;
            $monthlyCounts[$bId] = ($monthlyCounts[$bId] ?? 0) + 1;
            $globalMonthlySum += $total;
            $globalMonthlyCount++;

            $label = $mg->month_name ?: substr((string) $mg->created_at, 0, 7);
            $sortKey = $mg->fill_start_date ?: substr((string) $mg->created_at, 0, 10);
            if ($label !== '') {
                $bucketKey = "{$sortKey}|{$label}";
                if (! isset($trendBuckets[$bucketKey])) {
                    $trendBuckets[$bucketKey] = [
                        'label'    => $label,
                        'sort_key' => $sortKey,
                        'sum'      => 0.0,
                        'count'    => 0,
                    ];
                }
                $trendBuckets[$bucketKey]['sum'] += $total;
                $trendBuckets[$bucketKey]['count']++;
            }
        }

        usort($trendBuckets, fn (array $a, array $b) => strcmp($a['sort_key'], $b['sort_key']));
        $monthlyTrend = array_values(array_map(fn (array $bucket) => [
            'label'     => $bucket['label'],
            'avg_score' => $bucket['count'] > 0 ? round($bucket['sum'] / $bucket['count'], 1) : 0,
            'records'   => $bucket['count'],
        ], $trendBuckets));

        // Branch academic comparison
        $branchComparison = $branches->map(function ($branch) use ($branchStats, $monthlySums, $monthlyCounts) {
            $stat = $branchStats->get($branch->id);
            $count = (int) ($stat->records_count ?? 0);
            $uniqueEnrollments = (int) ($stat->unique_enrollments ?? 0);
            $semAvg = $count > 0 ? round((float) $stat->avg_score, 1) : 0;
            $passCount = (int) ($stat->pass_count ?? 0);
            $failCount = max(0, $count - $passCount);
            $excellenceCount = (int) ($stat->excellence_count ?? 0);
            $passRate = $count > 0 ? round(($passCount / $count) * 100, 1) : 0;
            $excellenceRate = $count > 0 ? round(($excellenceCount / $count) * 100, 1) : 0;

            $mCnt = $monthlyCounts[$branch->id] ?? 0;
            $monthlyAvg = $mCnt > 0 ? round($monthlySums[$branch->id] / $mCnt, 1) : 0;

            return [
                'branch_id'          => $branch->id,
                'branch_name'        => $branch->name,
                'is_active'          => (bool) $branch->is_active,
                'students_evaluated' => $uniqueEnrollments,
                'records_count'      => $count,
                'semester_avg'       => $semAvg,
                'monthly_avg'        => $monthlyAvg,
                'pass_count'         => $passCount,
                'fail_count'         => $failCount,
                'pass_rate'          => $passRate,
                'excellence_count'   => $excellenceCount,
                'excellence_rate'    => $excellenceRate,
            ];
        })->values();

        $totalRecords = (int) ($overallRow->total_records ?? 0);
        $totalStudents = (int) ($overallRow->total_students ?? 0);
        $totalPass = (int) ($overallRow->total_pass ?? 0);
        $totalFail = max(0, $totalRecords - $totalPass);

        $topBranch = $branchComparison->where('records_count', '>', 0)->sortByDesc('semester_avg')->first();

        return [
            'term' => $termFilter,
            'year' => $yearFilter,
            'availableYears' => $availableYears,
            'summary' => [
                'total_records'    => $totalRecords,
                'total_students'   => $totalStudents,
                'overall_avg'      => $totalRecords > 0 ? round((float) $overallRow->overall_avg, 1) : 0,
                'monthly_avg'      => $globalMonthlyCount > 0 ? round($globalMonthlySum / $globalMonthlyCount, 1) : 0,
                'overall_pass_rate'=> $totalRecords > 0 ? round(($totalPass / $totalRecords) * 100, 1) : 0,
                'overall_fail_rate'=> $totalRecords > 0 ? round(($totalFail / $totalRecords) * 100, 1) : 0,
                'top_branch_name'  => $topBranch['branch_name'] ?? '—',
                'top_branch_avg'   => $topBranch['semester_avg'] ?? 0,
            ],
            'branchComparison' => $branchComparison,
            'gradeComparison'  => $gradeComparison,
            'topSubjects'      => $topSubjects,
            'lowestSubjects'   => $lowestSubjects,
            'monthlyTrend'     => $monthlyTrend,
        ];
    }

    // =========================================================================
    // 3. التعميمات والقرارات الإدارية للفروع (/executive/announcements)
    // =========================================================================
    public function announcements(Request $request)
    {
        $branches = Branch::select('id', 'name', 'is_active')->orderBy('name')->get();

        $circulars = Notification::with(['sender:id,name', 'branch:id,name', 'reads.user:id,name'])
            ->where('type', 'chairman_directive')
            ->latest()
            ->take(40)
            ->get()
            ->map(function (Notification $n) {
                $targetIds = is_array($n->target_users) ? array_values(array_unique(array_map('intval', $n->target_users))) : [];
                $totalRecipients = count($targetIds);
                $readUserIds = $n->reads->pluck('user_id')->unique()->values();
                $readCount = $totalRecipients > 0
                    ? $readUserIds->intersect($targetIds)->count()
                    : $readUserIds->count();
                $readRate = $totalRecipients > 0 ? round(($readCount / $totalRecipients) * 100, 1) : 0;

                return [
                    'id'               => $n->id,
                    'title'            => $n->title,
                    'message'          => $n->message,
                    'target_role'      => $n->target_role ?: 'جميع المستهدفين',
                    'branch_name'      => $n->branch?->name ?? 'جميع الفروع',
                    'sender_name'      => $n->sender?->name ?? 'رئيس مجلس الإدارة',
                    'total_recipients' => $totalRecipients,
                    'read_count'       => $readCount,
                    'unread_count'     => max(0, $totalRecipients - $readCount),
                    'read_rate'        => $readRate,
                    'readers'          => $n->reads->take(15)->map(fn ($r) => [
                        'name'    => $r->user?->name ?? 'مستخدم',
                        'read_at' => $r->created_at?->diffForHumans(),
                    ])->values(),
                    'created_at'       => $n->created_at?->format('Y-m-d H:i'),
                    'human_time'       => $n->created_at?->diffForHumans(),
                ];
            });

        $avgReadRate = $circulars->isNotEmpty() ? round((float) $circulars->avg('read_rate'), 1) : 0;

        return Inertia::render('Executive/Announcements', [
            'branches'  => $branches,
            'circulars' => $circulars,
            'stats'     => [
                'total_circulars'  => $circulars->count(),
                'avg_read_rate'    => $avgReadRate,
                'total_recipients' => $circulars->sum('total_recipients'),
                'total_reads'      => $circulars->sum('read_count'),
            ],
        ]);
    }

    public function storeAnnouncement(Request $request, NotificationService $notificationService)
    {
        $validated = $request->validate([
            'title'     => ['required', 'string', 'max:200'],
            'message'   => ['required', 'string', 'max:3000'],
            'audience'  => ['required', 'in:branch_managers,all_employees,teachers,all_users'],
            'branch_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value === null || $value === '' || $value === 'all') {
                        return;
                    }

                    if (! is_numeric($value) || ! Branch::whereKey((int) $value)->exists()) {
                        $fail('الفرع المختار غير موجود في النظام.');
                    }
                },
            ],
            'send_push' => ['nullable', 'boolean'],
        ], [
            'title.required'   => 'يرجى إدخال عنوان التعميم أو القرار.',
            'message.required' => 'يرجى كتابة نص التعميم أو القرار الإداري.',
        ]);

        $branchId = ($validated['branch_id'] ?? 'all') !== 'all' && ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        $usersQuery = User::where('is_active', true);
        if ($branchId) {
            $usersQuery->where('branch_id', $branchId);
        }

        $audienceLabel = 'جميع المستخدمين';
        if ($validated['audience'] === 'branch_managers') {
            $roleIds = Role::leadershipIds();
            $usersQuery->whereIn('role_id', $roleIds);
            $audienceLabel = 'مدراء الفروع والقيادات';
        } elseif ($validated['audience'] === 'teachers') {
            $roleIds = Role::teacherIds();
            $usersQuery->whereIn('role_id', $roleIds);
            $audienceLabel = 'جميع المعلمين';
        } elseif ($validated['audience'] === 'all_employees') {
            $excludedIds = Role::nonStaffIds();
            $usersQuery->whereNotIn('role_id', $excludedIds);
            $audienceLabel = 'جميع الموظفين والمعلمين';
        }

        $recipients = $usersQuery->get(['id', 'fcm_token']);
        $recipientIds = $recipients->pluck('id')->map(fn ($id) => (int) $id)->values()->toArray();

        if (empty($recipientIds)) {
            return redirect()->back()->with('error', 'لا يوجد مستلمون نشطون ضمن النطاق والفئة المختارة.');
        }

        $notificationService->sendBroadcastNotification(
            $validated['title'],
            $validated['message'],
            'chairman_directive',
            auth()->id(),
            $branchId,
            'users',
            $audienceLabel,
            $recipientIds
        );

        if ($request->boolean('send_push', true)) {
            $fcmTokens = $recipients->pluck('fcm_token')->filter()->unique()->values()->all();
            if (! empty($fcmTokens)) {
                $pushTitle = 'تعميم إداري: ' . $validated['title'];
                $pushBody = mb_substr($validated['message'], 0, 180);

                foreach (array_chunk($fcmTokens, 100) as $tokenChunk) {
                    SendChairmanCircularPushJob::dispatch($tokenChunk, $pushTitle, $pushBody);
                }
            }
        }

        $count = count($recipientIds);

        ActivityLog::withoutEvents(function () use ($validated, $branchId, $count, $request) {
            ActivityLog::create([
                'user_id'    => auth()->id(),
                'branch_id'  => $branchId,
                'action'     => "إصدار تعميم إداري من رئيس مجلس الإدارة: {$validated['title']} ({$count} مستلم)",
                'table_name' => 'notifications',
                'old_values' => null,
                'new_values' => [
                    'title'            => $validated['title'],
                    'audience'         => $validated['audience'],
                    'branch_id'        => $branchId,
                    'recipients_count' => $count,
                    'send_push'        => $request->boolean('send_push', true),
                ],
            ]);
        });

        return redirect()->back()->with('success', "تم إصدار وإرسال التعميم الإداري بنجاح إلى ({$count}) مستلم.");
    }
}
