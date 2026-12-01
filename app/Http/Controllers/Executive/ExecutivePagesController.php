<?php

namespace App\Http\Controllers\Executive;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\Leave;
use App\Models\MonthlyGrade;
use App\Models\Notification;
use App\Models\Report;
use App\Models\Role;
use App\Models\SemesterResult;
use App\Models\StudyPlan;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;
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

        $branches = Branch::select('id', 'name', 'is_active')->orderBy('name')->get();

        // 1) Employee Requests
        $employeeRequests = EmployeeRequest::with(['employee.user', 'branch'])
            ->where('status', 'pending')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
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
        $leaves = Leave::with(['employee.user.branch', 'leaveType'])
            ->where('status', 'pending')
            ->when($branchId, fn ($q) => $q->whereHas('employee.user', fn ($uq) => $uq->where('branch_id', $branchId)))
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

        // 3) Employee Appraisals
        $appraisals = EmployeeAppraisal::with(['employee.user.branch', 'cycle', 'template'])
            ->whereIn('status', ['pending_manager', 'pending_hr'])
            ->when($branchId, fn ($q) => $q->whereHas('employee.user', fn ($uq) => $uq->where('branch_id', $branchId)))
            ->latest()
            ->take(100)
            ->get()
            ->map(fn ($a) => [
                'id'          => $a->id,
                'item_type'   => 'appraisal',
                'title'       => ($a->cycle?->name ?? 'تقييم أداء') . ($a->template ? ' — ' . $a->template->name : ''),
                'person_name' => $a->employee?->user?->name ?? '—',
                'branch_id'   => $a->employee?->user?->branch_id,
                'branch_name' => $a->employee?->user?->branch?->name ?? 'غير محدد',
                'summary'     => 'الحالة: ' . ($a->status === 'pending_hr' ? 'بانتظار الاعتماد النهائي' : 'بانتظار تقييم المدير')
                    . ($a->final_score !== null ? " • الدرجة: {$a->final_score}" : ($a->manager_score !== null ? " • تقييم المدير: {$a->manager_score}" : '')),
                'created_at'  => $a->created_at?->format('Y-m-d H:i'),
                'human_time'  => $a->created_at?->diffForHumans(),
            ]);

        // 4) Study Plans
        $studyPlans = StudyPlan::with(['teacher.branch', 'grade', 'subject'])
            ->where('status', 'pending')
            ->when($branchId, fn ($q) => $q->whereHas('teacher', fn ($uq) => $uq->where('branch_id', $branchId)))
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
        $reports = Report::with(['template', 'submitter.branch', 'branch'])
            ->whereIn('status', ['pending', 'submitted'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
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

        return Inertia::render('Executive/Approvals', [
            'branches'        => $branches,
            'selectedBranch'  => $branchId ? (string) $branchId : 'all',
            'items' => [
                'requests'    => $employeeRequests,
                'leaves'      => $leaves,
                'appraisals'  => $appraisals,
                'study_plans' => $studyPlans,
                'reports'     => $reports,
            ],
            'counts' => [
                'requests'    => $employeeRequests->count(),
                'leaves'      => $leaves->count(),
                'appraisals'  => $appraisals->count(),
                'study_plans' => $studyPlans->count(),
                'reports'     => $reports->count(),
                'total'       => $employeeRequests->count() + $leaves->count() + $appraisals->count() + $studyPlans->count() + $reports->count(),
            ],
        ]);
    }

    public function decideApproval(Request $request, NotificationService $notificationService)
    {
        $validated = $request->validate([
            'item_type' => ['required', 'in:request,leave,appraisal,study_plan,report'],
            'item_id'   => ['required', 'integer'],
            'decision'  => ['required', 'in:approve,reject'],
            'notes'     => ['nullable', 'string', 'max:1000'],
        ]);

        $chairman = auth()->user();
        $isApprove = $validated['decision'] === 'approve';
        $notes = $validated['notes'] ?? null;
        $targetUserId = null;
        $notifTitle = '';
        $notifMsg = '';

        switch ($validated['item_type']) {
            case 'request':
                $item = EmployeeRequest::with('employee')->findOrFail($validated['item_id']);
                $item->update([
                    'status'        => $isApprove ? 'approved' : 'rejected',
                    'manager_id'    => $chairman->id,
                    'manager_notes' => $notes ?: ($isApprove ? 'تم الاعتماد من رئيس مجلس الإدارة' : 'تم الرفض من رئيس مجلس الإدارة'),
                    'reviewed_at'   => now(),
                ]);
                $targetUserId = $item->employee?->user_id;
                $notifTitle = $isApprove ? 'اعتماد طلبك الإداري' : 'رفض طلبك الإداري';
                $notifMsg = ($isApprove ? 'تم اعتماد' : 'تم رفض') . ' ' . ($item->type_label ?? 'طلبك') . ' من قِبل رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '');
                break;

            case 'leave':
                $item = Leave::with('employee')->findOrFail($validated['item_id']);
                $item->update([
                    'status' => $isApprove ? 'approved' : 'rejected',
                ]);
                $targetUserId = $item->employee?->user_id;
                $notifTitle = $isApprove ? 'اعتماد طلب الإجازة' : 'رفض طلب الإجازة';
                $notifMsg = ($isApprove ? 'تم اعتماد طلب إجازتك' : 'تم رفض طلب إجازتك') . ' من قِبل رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '');
                break;

            case 'appraisal':
                $item = EmployeeAppraisal::with('employee')->findOrFail($validated['item_id']);
                if ($isApprove) {
                    $item->update([
                        'status'      => 'completed',
                        'hr_id'       => $chairman->id,
                        'hr_comments' => $notes ?: 'تم الاعتماد النهائي من رئيس مجلس الإدارة',
                        'final_score' => $item->final_score ?? $item->manager_score ?? $item->self_score,
                    ]);
                } else {
                    $item->update([
                        'status'        => 'returned',
                        'return_reason' => $notes ?: 'أُعيد للمراجعة بقرار من رئيس مجلس الإدارة',
                        'returned_at'   => now(),
                    ]);
                }
                $targetUserId = $item->employee?->user_id;
                $notifTitle = $isApprove ? 'اعتماد تقييم الأداء النهائي' : 'إعادة تقييم الأداء للمراجعة';
                $notifMsg = ($isApprove ? 'تم اعتماد تقييمك الوظيفي نهائياً' : 'تمت إعادة تقييمك الوظيفي للمراجعة') . ' من رئيس مجلس الإدارة.';
                break;

            case 'study_plan':
                $item = StudyPlan::findOrFail($validated['item_id']);
                $item->update([
                    'status'         => $isApprove ? 'approved' : 'rejected',
                    'admin_feedback' => $notes ?: ($isApprove ? 'معتمدة من رئيس مجلس الإدارة' : 'مرفوضة للمراجعة من رئيس مجلس الإدارة'),
                ]);
                $targetUserId = $item->teacher_id;
                $notifTitle = $isApprove ? 'اعتماد الخطة الدراسية' : 'ملاحظات على الخطة الدراسية';
                $notifMsg = ($isApprove ? 'تم اعتماد خطتك الدراسية' : 'تم رفض خطتك الدراسية للمراجعة') . ' من رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '');
                break;

            case 'report':
                $item = Report::findOrFail($validated['item_id']);
                $item->update([
                    'status'        => $isApprove ? 'approved' : 'rejected',
                    'reviewer_id'   => $chairman->id,
                    'manager_notes' => $notes ?: ($isApprove ? 'معتمد من رئيس مجلس الإدارة' : 'مرفوض من رئيس مجلس الإدارة'),
                ]);
                $targetUserId = $item->submitter_id;
                $notifTitle = $isApprove ? 'اعتماد التقرير المرفوع' : 'إعادة/رفض التقرير المرفوع';
                $notifMsg = ($isApprove ? 'تم اعتماد التقرير المرفوع' : 'تم رفض التقرير المرفوع') . ' من رئيس مجلس الإدارة.' . ($notes ? " ملاحظة: {$notes}" : '');
                break;
        }

        if ($targetUserId) {
            try {
                $notificationService->sendInternalNotification(
                    $targetUserId,
                    $notifTitle,
                    $notifMsg,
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

    // =========================================================================
    // 2. مقارنة الأداء الأكاديمي والنتائج بين الفروع (/executive/academic-comparison)
    // =========================================================================
    public function academicComparison(Request $request)
    {
        $termFilter = in_array($request->query('term'), ['all', '1', '2'], true)
            ? $request->query('term')
            : 'all';

        $data = $this->buildAcademicComparisonData($termFilter);

        return Inertia::render('Executive/AcademicComparison', $data);
    }

    public function exportAcademicComparisonPdf(Request $request)
    {
        set_time_limit(180);
        ini_set('memory_limit', '512M');

        $termFilter = in_array($request->query('term'), ['all', '1', '2'], true)
            ? $request->query('term')
            : 'all';

        $data = $this->buildAcademicComparisonData($termFilter);
        $data['generatedAt'] = now()->format('Y-m-d H:i');
        $data['generatedBy'] = auth()->user()?->name ?? 'رئيس مجلس الإدارة';

        $fileName = 'executive-academic-comparison-' . now()->format('Y-m-d') . '.pdf';
        $tempPath = storage_path('app/temp-' . uniqid('exec-acad-', true) . '.pdf');

        Pdf::view('pdf.executive.academic-comparison', $data)
            ->format('A4')
            ->landscape()
            ->margins(10, 10, 12, 10)
            ->save($tempPath);

        return response()->download($tempPath, $fileName)->deleteFileAfterSend(true);
    }

    protected function buildAcademicComparisonData(string $termFilter): array
    {
        $branches = Branch::orderBy('name')->get(['id', 'name', 'is_active']);

        $semResultsQuery = SemesterResult::with(['semester', 'subject', 'enrollment.division.grade'])
            ->when($termFilter !== 'all', function ($q) use ($termFilter) {
                $q->whereHas('semester', fn ($sq) => $sq->where('term_number', (int) $termFilter));
            });

        $semesterResults = $semResultsQuery->get();

        $monthlyQuery = MonthlyGrade::with(['semester', 'subject', 'enrollment.division'])
            ->where('is_submitted', true)
            ->when($termFilter !== 'all', function ($q) use ($termFilter) {
                $q->whereHas('semester', fn ($sq) => $sq->where('term_number', (int) $termFilter));
            });

        $monthlyGrades = $monthlyQuery->get();

        // Pre-compute monthly averages by branch
        $monthlyByBranch = [];
        foreach ($monthlyGrades as $mg) {
            $bId = $mg->enrollment?->division?->branch_id;
            if (! $bId) {
                continue;
            }
            $scores = $mg->scores ?? [];
            $total = isset($scores['grand_total']) ? (float) $scores['grand_total'] : (float) array_sum(array_filter($scores, 'is_numeric'));
            $monthlyByBranch[$bId][] = $total;
        }

        // Branch academic comparison
        $branchComparison = $branches->map(function ($branch) use ($semesterResults, $monthlyByBranch) {
            $bResults = $semesterResults->where('branch_id', $branch->id);
            $count = $bResults->count();
            $uniqueEnrollments = $bResults->pluck('enrollment_id')->unique()->count();
            $semAvg = $count > 0 ? round((float) $bResults->avg('semester_total'), 1) : 0;
            $passCount = $bResults->filter(fn ($r) => (float) $r->semester_total >= 50)->count();
            $failCount = $count - $passCount;
            $excellenceCount = $bResults->filter(fn ($r) => (float) $r->semester_total >= 90)->count();
            $passRate = $count > 0 ? round(($passCount / $count) * 100, 1) : 0;
            $excellenceRate = $count > 0 ? round(($excellenceCount / $count) * 100, 1) : 0;

            $mScores = $monthlyByBranch[$branch->id] ?? [];
            $monthlyAvg = count($mScores) > 0 ? round(array_sum($mScores) / count($mScores), 1) : 0;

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

        // Grade comparison across all branches
        $gradeGroups = $semesterResults->groupBy(fn ($r) => $r->enrollment?->division?->grade?->name ?? 'غير محدد');
        $gradeComparison = $gradeGroups->map(function ($rows, $gradeName) {
            $cnt = $rows->count();
            $pass = $rows->filter(fn ($r) => (float) $r->semester_total >= 50)->count();

            return [
                'grade_name' => $gradeName,
                'records'    => $cnt,
                'avg_score'  => $cnt > 0 ? round((float) $rows->avg('semester_total'), 1) : 0,
                'pass_rate'  => $cnt > 0 ? round(($pass / $cnt) * 100, 1) : 0,
            ];
        })->sortByDesc('avg_score')->values();

        // Subject ranking (highest & lowest)
        $subjectGroups = $semesterResults->groupBy(fn ($r) => $r->subject?->name ?? 'مادة غير محددة');
        $subjectRanking = $subjectGroups->map(function ($rows, $subjectName) {
            $cnt = $rows->count();
            $pass = $rows->filter(fn ($r) => (float) $r->semester_total >= 50)->count();

            return [
                'subject_name' => $subjectName,
                'records'      => $cnt,
                'avg_score'    => $cnt > 0 ? round((float) $rows->avg('semester_total'), 1) : 0,
                'pass_rate'    => $cnt > 0 ? round(($pass / $cnt) * 100, 1) : 0,
            ];
        })->values();

        $topSubjects = $subjectRanking->sortByDesc('avg_score')->take(6)->values();
        $lowestSubjects = $subjectRanking->sortBy('avg_score')->take(6)->values();

        $totalRecords = $semesterResults->count();
        $totalPass = $semesterResults->filter(fn ($r) => (float) $r->semester_total >= 50)->count();
        $totalFail = $totalRecords - $totalPass;
        $allMonthlyScores = collect($monthlyByBranch)->flatten();

        $topBranch = $branchComparison->where('records_count', '>', 0)->sortByDesc('semester_avg')->first();

        return [
            'term' => $termFilter,
            'summary' => [
                'total_records'    => $totalRecords,
                'total_students'   => $semesterResults->pluck('enrollment_id')->unique()->count(),
                'overall_avg'      => $totalRecords > 0 ? round((float) $semesterResults->avg('semester_total'), 1) : 0,
                'monthly_avg'      => $allMonthlyScores->isNotEmpty() ? round((float) $allMonthlyScores->avg(), 1) : 0,
                'overall_pass_rate'=> $totalRecords > 0 ? round(($totalPass / $totalRecords) * 100, 1) : 0,
                'overall_fail_rate'=> $totalRecords > 0 ? round(($totalFail / $totalRecords) * 100, 1) : 0,
                'top_branch_name'  => $topBranch['branch_name'] ?? '—',
                'top_branch_avg'   => $topBranch['semester_avg'] ?? 0,
            ],
            'branchComparison' => $branchComparison,
            'gradeComparison'  => $gradeComparison,
            'topSubjects'      => $topSubjects,
            'lowestSubjects'   => $lowestSubjects,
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
            'branch_id' => ['nullable'],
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
            $roleIds = Role::whereIn('name', ['مدير الفرع', 'مدير فرع', 'وكيل', 'مدير تنفيذي'])->pluck('id');
            $usersQuery->whereIn('role_id', $roleIds);
            $audienceLabel = 'مدراء الفروع والقيادات';
        } elseif ($validated['audience'] === 'teachers') {
            $roleIds = Role::where('name', 'معلم')->pluck('id');
            $usersQuery->whereIn('role_id', $roleIds);
            $audienceLabel = 'جميع المعلمين';
        } elseif ($validated['audience'] === 'all_employees') {
            $excludedIds = Role::whereIn('name', ['طالب', 'ولي أمر', 'ولي امر'])->pluck('id');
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
            foreach ($recipients as $recipient) {
                if (! empty($recipient->fcm_token)) {
                    try {
                        $notificationService->sendFirebaseNotification(
                            $recipient->fcm_token,
                            'تعميم إداري: ' . $validated['title'],
                            mb_substr($validated['message'], 0, 180)
                        );
                    } catch (\Throwable) {
                        // Continue sending to other recipients
                    }
                }
            }
        }

        $count = count($recipientIds);

        return redirect()->back()->with('success', "تم إصدار وإرسال التعميم الإداري بنجاح إلى ({$count}) مستلم.");
    }
}
