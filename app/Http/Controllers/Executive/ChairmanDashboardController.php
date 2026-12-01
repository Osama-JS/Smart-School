<?php

namespace App\Http\Controllers\Executive;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\ClassroomVisit;
use App\Models\Division;
use App\Models\Employee;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeRequest;
use App\Models\Leave;
use App\Models\LessonPreparation;
use App\Models\News;
use App\Models\Report;
use App\Models\Role;
use App\Models\StudentAchievement;
use App\Models\StudentViolation;
use App\Models\StudyPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class ChairmanDashboardController extends Controller
{
    public function index(Request $request)
    {
        $period = in_array($request->query('period'), ['today', 'week', 'month', 'year'], true)
            ? $request->query('period')
            : 'month';

        $data = $this->buildExecutiveMetrics($period);

        return Inertia::render('Executive/ChairmanDashboard', $data);
    }

    public function switchBranch(Request $request)
    {
        $validated = $request->validate([
            'branch_id'   => ['required'],
            'redirect_to' => ['nullable', 'string', 'max:255'],
        ]);

        $rawBranchId = $validated['branch_id'];

        if ($rawBranchId === 'all' || $rawBranchId === '' || $rawBranchId === null) {
            $request->session()->put('chairman_active_branch_id', 'all');
            $message = 'تم التبديل إلى النظرة الشاملة لجميع الفروع.';
            $target = $this->sanitizeRedirect($validated['redirect_to'] ?? null) ?? route('executive.dashboard');

            return redirect($target)->with('success', $message);
        }

        $branch = Branch::findOrFail((int) $rawBranchId);
        $request->session()->put('chairman_active_branch_id', $branch->id);

        $redirectTo = $this->sanitizeRedirect($validated['redirect_to'] ?? null);
        $message = "تم تفعيل نطاق إدارة فرع: {$branch->name} بصلاحية التعديل والاعتماد الكاملة.";

        if ($redirectTo) {
            return redirect($redirectTo)->with('success', $message);
        }

        return redirect()->back()->with('success', $message);
    }

    public function showBranch(Branch $branch)
    {
        $branch->load('manager');
        $today = Carbon::today();
        $monthStart = Carbon::now()->startOfMonth();

        $studentRoleIds = Role::where('name', 'طالب')->pluck('id');
        $teacherRoleIds = Role::where('name', 'معلم')->pluck('id');

        $branchStudentIds = User::where('branch_id', $branch->id)
            ->whereIn('role_id', $studentRoleIds)
            ->pluck('id');

        $studentsCount = $branchStudentIds->count();
        $teachersCount = User::where('branch_id', $branch->id)
            ->whereIn('role_id', $teacherRoleIds)
            ->count();

        $employeesQuery = Employee::with(['user.role', 'department', 'jobGrade'])
            ->whereHas('user', fn ($q) => $q->where('branch_id', $branch->id));
        $employeesCount = (clone $employeesQuery)->count();
        $employees = (clone $employeesQuery)
            ->latest()
            ->take(50)
            ->get()
            ->map(fn ($emp) => [
                'id'         => $emp->id,
                'name'       => $emp->user?->name ?? '—',
                'phone'      => $emp->user?->phone ?? '—',
                'role'       => $emp->user?->role?->name ?? '—',
                'department' => $emp->department?->name ?? 'غير محدد',
                'job_grade'  => $emp->jobGrade?->name ?? '—',
                'is_active'  => (bool) ($emp->user?->is_active ?? true),
            ]);

        $divisions = Division::with(['grade'])
            ->withCount(['enrollments' => fn ($q) => $q->where('status', 'active')])
            ->where('branch_id', $branch->id)
            ->orderBy('grade_id')
            ->get()
            ->map(fn ($div) => [
                'id'             => $div->id,
                'name'           => $div->name,
                'grade_name'     => $div->grade?->name ?? 'غير محدد',
                'students_count' => $div->enrollments_count ?? 0,
            ]);

        // Today Attendance
        $empAttTotal = Attendance::where('branch_id', $branch->id)->whereDate('date', $today)->count();
        $empAttPresent = Attendance::where('branch_id', $branch->id)->whereDate('date', $today)->whereIn('status', ['present', 'late'])->count();
        $empAttendanceRate = $empAttTotal > 0 ? round(($empAttPresent / $empAttTotal) * 100, 1) : 0;

        $stuAttTotal = $branchStudentIds->isNotEmpty()
            ? AttendanceLog::whereDate('attendance_date', $today)->whereIn('user_id', $branchStudentIds)->count()
            : 0;
        $stuAttPresent = $branchStudentIds->isNotEmpty()
            ? AttendanceLog::whereDate('attendance_date', $today)->whereIn('user_id', $branchStudentIds)->whereIn('status', ['present', 'late'])->count()
            : 0;
        $stuAttendanceRate = $stuAttTotal > 0 ? round(($stuAttPresent / $stuAttTotal) * 100, 1) : 0;

        $pendingRequests = EmployeeRequest::with(['employee.user'])
            ->where('branch_id', $branch->id)
            ->where('status', 'pending')
            ->latest()
            ->take(15)
            ->get()
            ->map(fn ($r) => [
                'id'         => $r->id,
                'user_name'  => $r->employee?->user?->name ?? '—',
                'type'       => $r->type_label ?? $r->type ?? 'طلب إداري',
                'status'     => $r->status,
                'created_at' => $r->created_at?->diffForHumans(),
            ]);

        $pendingLeavesCount = Leave::where('status', 'pending')
            ->whereHas('employee.user', fn ($q) => $q->where('branch_id', $branch->id))
            ->count();

        $recentReports = $this->safeQueryReports($branch->id, 12);

        $classroomVisitsCount = $this->safeCountClassroomVisits($branch->id, $monthStart);
        $violationsCount = $this->safeCountStudentViolations($branch->id, $monthStart);
        $achievementsCount = $this->safeCountStudentAchievements($branch->id, $monthStart);

        $recentActivities = ActivityLog::with('user')
            ->where('branch_id', $branch->id)
            ->latest()
            ->take(15)
            ->get()
            ->map(fn ($log) => [
                'id'     => $log->id,
                'action' => $log->action,
                'user'   => $log->user?->name ?? 'النظام',
                'time'   => $log->created_at?->diffForHumans(),
            ]);

        $activeAcademicYear = AcademicYear::with('activeSemester')
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->first();

        return Inertia::render('Executive/BranchDetails', [
            'branch' => [
                'id'            => $branch->id,
                'name'          => $branch->name,
                'address'       => $branch->address,
                'phone'         => $branch->phone,
                'is_active'     => (bool) $branch->is_active,
                'latitude'      => $branch->latitude,
                'longitude'     => $branch->longitude,
                'radius_meters' => $branch->radius_meters,
                'manager'       => $branch->manager ? [
                    'id'    => $branch->manager->id,
                    'name'  => $branch->manager->name,
                    'phone' => $branch->manager->phone,
                    'email' => $branch->manager->email,
                ] : null,
                'academic_year'   => $activeAcademicYear?->name,
                'active_semester' => $activeAcademicYear?->activeSemester?->name,
            ],
            'stats' => [
                'students_count'           => $studentsCount,
                'teachers_count'           => $teachersCount,
                'employees_count'          => $employeesCount,
                'divisions_count'          => $divisions->count(),
                'employee_attendance_rate' => $empAttendanceRate,
                'student_attendance_rate'  => $stuAttendanceRate,
                'pending_requests_count'   => $pendingRequests->count(),
                'pending_leaves_count'     => $pendingLeavesCount,
                'classroom_visits_month'   => $classroomVisitsCount,
                'violations_month'         => $violationsCount,
                'achievements_month'       => $achievementsCount,
            ],
            'employees'        => $employees,
            'divisions'        => $divisions,
            'pendingRequests'  => $pendingRequests,
            'recentReports'    => $recentReports,
            'recentActivities' => $recentActivities,
        ]);
    }

    public function exportPdf(Request $request)
    {
        set_time_limit(180);
        ini_set('memory_limit', '512M');

        $period = in_array($request->query('period'), ['today', 'week', 'month', 'year'], true)
            ? $request->query('period')
            : 'month';

        $data = $this->buildExecutiveMetrics($period);
        $data['generatedAt'] = now()->format('Y-m-d H:i');
        $data['generatedBy'] = auth()->user()?->name ?? 'رئيس مجلس الإدارة';

        $fileName = 'executive-branches-report-' . now()->format('Y-m-d') . '.pdf';
        $tempPath = storage_path('app/temp-' . uniqid('exec-report-', true) . '.pdf');

        Pdf::view('pdf.executive.branches-summary', $data)
            ->format('A4')
            ->landscape()
            ->margins(10, 10, 12, 10)
            ->save($tempPath);

        return response()->download($tempPath, $fileName)->deleteFileAfterSend(true);
    }

    protected function buildExecutiveMetrics(string $period): array
    {
        $today = Carbon::today();
        $sinceDate = match ($period) {
            'today' => $today->copy(),
            'week'  => $today->copy()->subDays(7),
            'year'  => $today->copy()->startOfYear(),
            default => $today->copy()->startOfMonth(),
        };

        $studentRoleIds = Role::where('name', 'طالب')->pluck('id');
        $teacherRoleIds = Role::where('name', 'معلم')->pluck('id');
        $managerRoleIds = Role::whereIn('name', ['مدير الفرع', 'مدير فرع'])->pluck('id');

        $branches = Branch::with('manager')->orderBy('name')->get();
        $totalBranches = $branches->count();
        $activeBranches = $branches->where('is_active', true)->count();

        $totalStudents = User::whereIn('role_id', $studentRoleIds)->count();
        $totalTeachers = User::whereIn('role_id', $teacherRoleIds)->count();
        $totalEmployees = Employee::count();
        $totalManagers = $managerRoleIds->isNotEmpty() ? User::whereIn('role_id', $managerRoleIds)->count() : 0;
        $totalDivisions = Division::count();

        // Today global attendance
        $empAttTotalAll = Attendance::whereDate('date', $today)->count();
        $empAttPresentAll = Attendance::whereDate('date', $today)->whereIn('status', ['present', 'late'])->count();
        $globalEmpAttRate = $empAttTotalAll > 0 ? round(($empAttPresentAll / $empAttTotalAll) * 100, 1) : 0;

        $allStudentIds = User::whereIn('role_id', $studentRoleIds)->pluck('id');
        $stuAttTotalAll = $allStudentIds->isNotEmpty()
            ? AttendanceLog::whereDate('attendance_date', $today)->whereIn('user_id', $allStudentIds)->count()
            : 0;
        $stuAttPresentAll = $allStudentIds->isNotEmpty()
            ? AttendanceLog::whereDate('attendance_date', $today)->whereIn('user_id', $allStudentIds)->whereIn('status', ['present', 'late'])->count()
            : 0;
        $globalStuAttRate = $stuAttTotalAll > 0 ? round(($stuAttPresentAll / $stuAttTotalAll) * 100, 1) : 0;

        // Pending executive items across all branches
        $pendingRequestsCount = EmployeeRequest::where('status', 'pending')->count();
        $pendingLeavesCount = Leave::where('status', 'pending')->count();
        $pendingAppraisalsCount = EmployeeAppraisal::whereIn('status', ['pending_manager', 'pending_hr', 'pending_self'])->count();
        $pendingStudyPlansCount = StudyPlan::where('status', 'pending')->count();
        $unreviewedPrepsCount = LessonPreparation::where('status', 'published')->whereNull('reviewed_at')->count();

        // Branch-by-branch comparison matrix
        $branchesMatrix = $branches->map(function (Branch $branch) use ($today, $sinceDate, $studentRoleIds, $teacherRoleIds) {
            $bStudentIds = User::where('branch_id', $branch->id)->whereIn('role_id', $studentRoleIds)->pluck('id');
            $studentsCount = $bStudentIds->count();
            $teachersCount = User::where('branch_id', $branch->id)->whereIn('role_id', $teacherRoleIds)->count();
            $employeesCount = Employee::whereHas('user', fn ($q) => $q->where('branch_id', $branch->id))->count();
            $divisionsCount = Division::where('branch_id', $branch->id)->count();

            $empTotal = Attendance::where('branch_id', $branch->id)->whereDate('date', $today)->count();
            $empPresent = Attendance::where('branch_id', $branch->id)->whereDate('date', $today)->whereIn('status', ['present', 'late'])->count();
            $empRate = $empTotal > 0 ? round(($empPresent / $empTotal) * 100, 1) : 0;

            $stuTotal = $bStudentIds->isNotEmpty()
                ? AttendanceLog::whereDate('attendance_date', $today)->whereIn('user_id', $bStudentIds)->count()
                : 0;
            $stuPresent = $bStudentIds->isNotEmpty()
                ? AttendanceLog::whereDate('attendance_date', $today)->whereIn('user_id', $bStudentIds)->whereIn('status', ['present', 'late'])->count()
                : 0;
            $stuRate = $stuTotal > 0 ? round(($stuPresent / $stuTotal) * 100, 1) : 0;

            $pendingReqs = EmployeeRequest::where('branch_id', $branch->id)->where('status', 'pending')->count();
            $pendingLeaves = Leave::where('status', 'pending')
                ->whereHas('employee.user', fn ($q) => $q->where('branch_id', $branch->id))
                ->count();

            $visitsCount = $this->safeCountClassroomVisits($branch->id, $sinceDate);
            $violationsCount = $this->safeCountStudentViolations($branch->id, $sinceDate);
            $achievementsCount = $this->safeCountStudentAchievements($branch->id, $sinceDate);
            $reportsCount = $this->safeCountReports($branch->id, $sinceDate);

            // Health score (0-100)
            $score = $branch->is_active ? 50 : 10;
            if ($empTotal > 0) {
                $score += (int) round(($empRate / 100) * 25);
            } elseif ($employeesCount > 0) {
                $score += 15;
            }
            if ($stuTotal > 0) {
                $score += (int) round(($stuRate / 100) * 25);
            } elseif ($studentsCount > 0) {
                $score += 15;
            }
            $score = max(0, min(100, $score - min(15, ($pendingReqs + $pendingLeaves) * 2)));

            return [
                'id'                       => $branch->id,
                'name'                     => $branch->name,
                'address'                  => $branch->address,
                'phone'                    => $branch->phone,
                'is_active'                => (bool) $branch->is_active,
                'manager_name'             => $branch->manager?->name ?? 'غير معيّن',
                'manager_phone'            => $branch->manager?->phone,
                'students_count'           => $studentsCount,
                'teachers_count'           => $teachersCount,
                'employees_count'          => $employeesCount,
                'divisions_count'          => $divisionsCount,
                'employee_attendance_rate' => $empRate,
                'student_attendance_rate'  => $stuRate,
                'pending_requests'         => $pendingReqs,
                'pending_leaves'           => $pendingLeaves,
                'classroom_visits_count'   => $visitsCount,
                'violations_count'         => $violationsCount,
                'achievements_count'       => $achievementsCount,
                'reports_count'            => $reportsCount,
                'health_score'             => $score,
            ];
        })->values();

        // 7-day attendance trend across all branches
        $daysAr = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
        $attendanceTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $eTot = Attendance::whereDate('date', $d)->count();
            $ePres = Attendance::whereDate('date', $d)->whereIn('status', ['present', 'late'])->count();
            $sTot = $allStudentIds->isNotEmpty()
                ? AttendanceLog::whereDate('attendance_date', $d)->whereIn('user_id', $allStudentIds)->count()
                : 0;
            $sPres = $allStudentIds->isNotEmpty()
                ? AttendanceLog::whereDate('attendance_date', $d)->whereIn('user_id', $allStudentIds)->whereIn('status', ['present', 'late'])->count()
                : 0;

            $attendanceTrend[] = [
                'day'           => $daysAr[$d->dayOfWeek],
                'date'          => $d->format('m/d'),
                'employee_rate' => $eTot > 0 ? round(($ePres / $eTot) * 100, 1) : 0,
                'student_rate'  => $sTot > 0 ? round(($sPres / $sTot) * 100, 1) : 0,
            ];
        }

        // Action Center
        $pendingRequestsList = EmployeeRequest::with(['employee.user', 'branch'])
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($r) => [
                'id'          => $r->id,
                'user_name'   => $r->employee?->user?->name ?? '—',
                'branch_id'   => $r->branch_id,
                'branch_name' => $r->branch?->name ?? 'غير محدد',
                'type'        => $r->type_label ?? $r->type ?? 'طلب إداري',
                'created_at'  => $r->created_at?->diffForHumans(),
            ]);

        $recentReportsList = $this->safeQueryReports(null, 10);

        $pendingAppraisalsList = EmployeeAppraisal::with(['employee.user.branch', 'cycle'])
            ->whereIn('status', ['pending_manager', 'pending_hr', 'pending_self'])
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($a) => [
                'id'            => $a->id,
                'employee_name' => $a->employee?->user?->name ?? '—',
                'branch_id'     => $a->employee?->user?->branch_id,
                'branch_name'   => $a->employee?->user?->branch?->name ?? 'غير محدد',
                'cycle_name'    => $a->cycle?->name ?? 'دورة تقييم',
                'status'        => $a->status,
            ]);

        $recentActivities = ActivityLog::with(['user', 'branch'])
            ->latest()
            ->take(12)
            ->get()
            ->map(fn ($log) => [
                'id'          => $log->id,
                'action'      => $log->action,
                'user'        => $log->user?->name ?? 'النظام',
                'branch_name' => $log->branch?->name ?? 'عام',
                'time'        => $log->created_at?->diffForHumans(),
            ]);

        $latestNews = News::where('is_published', true)
            ->where(function ($q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            })
            ->latest()
            ->take(5)
            ->get(['id', 'title', 'category', 'created_at']);

        return [
            'period' => $period,
            'kpis' => [
                'branches_total'           => $totalBranches,
                'branches_active'          => $activeBranches,
                'branches_inactive'        => max(0, $totalBranches - $activeBranches),
                'students_total'           => $totalStudents,
                'teachers_total'           => $totalTeachers,
                'employees_total'          => $totalEmployees,
                'managers_total'           => $totalManagers,
                'divisions_total'          => $totalDivisions,
                'employee_attendance_rate' => $globalEmpAttRate,
                'student_attendance_rate'  => $globalStuAttRate,
                'pending_requests'         => $pendingRequestsCount,
                'pending_leaves'           => $pendingLeavesCount,
                'pending_appraisals'       => $pendingAppraisalsCount,
                'pending_study_plans'      => $pendingStudyPlansCount,
                'unreviewed_preparations'  => $unreviewedPrepsCount,
                'violations_total'         => $branchesMatrix->sum('violations_count'),
                'achievements_total'       => $branchesMatrix->sum('achievements_count'),
                'classroom_visits_total'   => $branchesMatrix->sum('classroom_visits_count'),
                'reports_total'            => $branchesMatrix->sum('reports_count'),
            ],
            'branchesMatrix'  => $branchesMatrix,
            'attendanceTrend' => $attendanceTrend,
            'actionCenter'    => [
                'pending_requests'   => $pendingRequestsList,
                'recent_reports'     => $recentReportsList,
                'pending_appraisals' => $pendingAppraisalsList,
                'recent_activities'  => $recentActivities,
            ],
            'latestNews' => $latestNews,
        ];
    }

    protected function sanitizeRedirect(?string $path): ?string
    {
        if (! $path || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        return $path;
    }

    protected function safeCountClassroomVisits(int $branchId, Carbon $since): int
    {
        try {
            $query = ClassroomVisit::where('created_at', '>=', $since);
            if (Schema::hasColumn('classroom_visits', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('teacher', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    protected function safeCountStudentViolations(int $branchId, Carbon $since): int
    {
        try {
            $query = StudentViolation::where('created_at', '>=', $since);
            if (Schema::hasColumn('student_violations', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('student.user', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    protected function safeCountStudentAchievements(int $branchId, Carbon $since): int
    {
        try {
            $query = StudentAchievement::where('created_at', '>=', $since);
            if (Schema::hasColumn('student_achievements', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('student.user', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    protected function safeCountReports(int $branchId, Carbon $since): int
    {
        try {
            $query = Report::where('created_at', '>=', $since);
            if (Schema::hasColumn('reports', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('user', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    protected function safeQueryReports(?int $branchId, int $limit)
    {
        try {
            $query = Report::with(['template', 'submitter.branch', 'branch'])->latest()->take($limit);
            if ($branchId !== null) {
                if (Schema::hasColumn('reports', 'branch_id')) {
                    $query->where('branch_id', $branchId);
                } else {
                    $query->whereHas('submitter', fn ($q) => $q->where('branch_id', $branchId));
                }
            }

            return $query->get()->map(fn ($rep) => [
                'id'            => $rep->id,
                'template_name' => $rep->template?->name ?? 'تقرير رسمي',
                'submitter'     => $rep->submitter?->name ?? '—',
                'branch_id'     => $rep->branch_id ?? $rep->submitter?->branch_id,
                'branch_name'   => $rep->branch?->name ?? $rep->submitter?->branch?->name ?? 'غير محدد',
                'status'        => $rep->status ?? 'submitted',
                'created_at'    => $rep->created_at?->diffForHumans(),
            ]);
        } catch (\Throwable) {
            return collect();
        }
    }
}
