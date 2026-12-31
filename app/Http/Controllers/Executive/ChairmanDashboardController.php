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
use App\Models\StudentDiscount;
use App\Models\StudentViolation;
use App\Models\StudyPlan;
use App\Models\User;
use App\Services\Executive\ExecutiveCache;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class ChairmanDashboardController extends Controller
{
    protected array $columnCache = [];
    protected array $tableCache = [];

    public function index(Request $request)
    {
        $period = in_array($request->query('period'), ['today', 'week', 'month', 'year'], true)
            ? $request->query('period')
            : 'month';

        $cacheKey = ExecutiveCache::dashboardKey($period);
        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        $data = Cache::remember(
            $cacheKey,
            ExecutiveCache::DASHBOARD_TTL_SECONDS,
            fn () => $this->buildExecutiveMetrics($period)
        );

        return Inertia::render('Executive/ChairmanDashboard', $data);
    }

    public function switchBranch(Request $request)
    {
        $validated = $request->validate([
            'branch_id'   => ['required'],
            'redirect_to' => ['nullable', 'string', 'max:255'],
        ]);

        $rawBranchId = $validated['branch_id'];
        $previousBranchId = $request->session()->get('chairman_active_branch_id', 'all');

        if ($rawBranchId === 'all' || $rawBranchId === '' || $rawBranchId === null) {
            $request->session()->put('chairman_active_branch_id', 'all');
            $this->logBranchSwitch($previousBranchId, null, 'جميع الفروع');
            $message = 'تم التبديل إلى النظرة الشاملة لجميع الفروع.';
            $target = $this->sanitizeRedirect($validated['redirect_to'] ?? null) ?? route('executive.dashboard');

            return redirect($target)->with('success', $message);
        }

        $branch = Branch::findOrFail((int) $rawBranchId);
        $request->session()->put('chairman_active_branch_id', $branch->id);
        $this->logBranchSwitch($previousBranchId, $branch, $branch->name);

        $redirectTo = $this->sanitizeRedirect($validated['redirect_to'] ?? null);
        $message = "تم تفعيل نطاق إدارة فرع: {$branch->name} بصلاحية التعديل والاعتماد الكاملة.";

        if ($redirectTo) {
            return redirect($redirectTo)->with('success', $message);
        }

        return redirect()->back()->with('success', $message);
    }

    protected function logBranchSwitch(mixed $previousBranchId, ?Branch $branch, string $targetLabel): void
    {
        $userId = auth()->id();
        if (! $userId) {
            return;
        }

        ActivityLog::withoutEvents(function () use ($userId, $previousBranchId, $branch, $targetLabel) {
            ActivityLog::create([
                'user_id'    => $userId,
                'branch_id'  => $branch?->id,
                'action'     => "تبديل نطاق فرع رئيس مجلس الإدارة إلى: {$targetLabel}",
                'table_name' => 'branches',
                'old_values' => ['chairman_active_branch_id' => $previousBranchId],
                'new_values' => ['chairman_active_branch_id' => $branch ? $branch->id : 'all'],
            ]);
        });
    }

    public function showBranch(Request $request, Branch $branch)
    {
        $branch->load(['manager' => fn ($q) => $q->withoutGlobalScope('branch_isolation')]);
        $today = Carbon::today();
        $todayStr = $today->toDateString();
        $monthStart = Carbon::now()->startOfMonth();
        $monthStartStr = $monthStart->toDateString();

        $studentRoleIds = Role::studentIds();
        $teacherRoleIds = Role::teacherIds();

        $studentsCount = $this->activeEnrolledStudentUsersQuery($branch->id)->count();
        $teachersCount = User::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->whereIn('role_id', $teacherRoleIds)
            ->count();

        $baseEmployeesQuery = Employee::with([
            'user' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->with('role'),
            'department' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            'jobGrade' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
        ])
            ->whereHas('user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branch->id)->where('is_active', true));
        $employeesCount = (clone $baseEmployeesQuery)->count();

        $empSearch = trim((string) $request->query('emp_search', ''));
        $employeesFilteredQuery = clone $baseEmployeesQuery;
        if ($empSearch !== '') {
            $like = "%{$empSearch}%";
            $employeesFilteredQuery->where(function ($q) use ($like) {
                $q->whereHas('user', function ($uq) use ($like) {
                    $uq->withoutGlobalScope('branch_isolation')
                        ->where(function ($sub) use ($like) {
                            $sub->where('name', 'like', $like)
                                ->orWhere('phone', 'like', $like)
                                ->orWhereHas('role', fn ($rq) => $rq->where('name', 'like', $like));
                        });
                })
                    ->orWhereHas('department', fn ($dq) => $dq->withoutGlobalScope('branch_isolation')->where('name', 'like', $like))
                    ->orWhereHas('jobGrade', fn ($jq) => $jq->withoutGlobalScope('branch_isolation')->where('name', 'like', $like));
            });
        }

        $employeesPaginator = $employeesFilteredQuery
            ->latest()
            ->paginate(20, ['*'], 'emp_page')
            ->withQueryString()
            ->through(fn ($emp) => [
                'id'         => $emp->id,
                'name'       => $emp->user?->name ?? '—',
                'phone'      => $emp->user?->phone ?? '—',
                'role'       => $emp->user?->role?->name ?? '—',
                'department' => $emp->department?->name ?? 'غير محدد',
                'job_grade'  => $emp->jobGrade?->name ?? '—',
                'is_active'  => (bool) ($emp->user?->is_active ?? true),
            ]);

        $divisions = $this->activeDivisionsQuery($branch->id)
            ->with(['grade'])
            ->withCount(['enrollments' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('grade_id')
            ->get()
            ->map(fn ($div) => [
                'id'             => $div->id,
                'name'           => $div->name,
                'grade_name'     => $div->grade?->name ?? 'غير محدد',
                'students_count' => $div->enrollments_count ?? 0,
            ]);

        // Today Attendance (single aggregated SQL query each, avoiding whereIn on all student IDs)
        $empAttAgg = DB::table('attendances')
            ->where('branch_id', $branch->id)
            ->whereDate('date', $today)
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
            )
            ->first();
        $empAttTotal = (int) ($empAttAgg->total ?? 0);
        $empAttPresent = (int) ($empAttAgg->present_cnt ?? 0);
        $empAttendanceRate = $empAttTotal > 0 ? round(($empAttPresent / $empAttTotal) * 100, 1) : 0;

        $stuAttQuery = DB::table('attendance_logs')
            ->join('users', 'users.id', '=', 'attendance_logs.user_id')
            ->where('users.branch_id', $branch->id)
            ->where('users.is_active', true)
            ->whereIn('users.role_id', $studentRoleIds)
            ->whereDate('attendance_logs.attendance_date', $today);
        $this->applyActiveEnrollmentExists($stuAttQuery);
        $stuAttAgg = $stuAttQuery
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN attendance_logs.status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
            )
            ->first();
        $stuAttTotal = (int) ($stuAttAgg->total ?? 0);
        $stuAttPresent = (int) ($stuAttAgg->present_cnt ?? 0);
        $stuAttendanceRate = $stuAttTotal > 0 ? round(($stuAttPresent / $stuAttTotal) * 100, 1) : 0;

        $pendingRequestsQuery = EmployeeRequest::where('branch_id', $branch->id)
            ->where('status', 'pending');
        $pendingRequestsCount = (clone $pendingRequestsQuery)->count();
        $pendingRequests = (clone $pendingRequestsQuery)
            ->with(['employee.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation')])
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
            ->whereHas('employee.user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branch->id))
            ->count();

        $recentReports = $this->safeQueryReports($branch->id, 12);

        $classroomVisitsCount = $this->safeCountClassroomVisits($branch->id, $monthStart);
        $violationsCount = $this->safeCountStudentViolations($branch->id, $monthStart);
        $achievementsCount = $this->safeCountStudentAchievements($branch->id, $monthStart);

        $recentActivities = ActivityLog::withoutGlobalScope('branch_isolation')
            ->with(['user' => fn ($q) => $q->withoutGlobalScope('branch_isolation')])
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

        // Branch Finance Summary
        $financeSummary = [
            'total_billed'            => 0.0,
            'total_collected'         => 0.0,
            'total_remaining'         => 0.0,
            'total_overdue'           => 0.0,
            'collection_rate'         => 0.0,
            'blocked_students_count'  => 0,
            'pending_transfers_count' => 0,
            'pending_discounts_count' => 0,
        ];
        try {
            $finStats = app(\App\Services\Finance\FinanceReportService::class)
                ->getBranchDashboardStats($branch->id, $activeAcademicYear?->id);
            $financeSummary = [
                'total_billed'            => (float) ($finStats['total_billed'] ?? 0),
                'total_collected'         => (float) ($finStats['total_collected'] ?? 0),
                'total_remaining'         => (float) ($finStats['total_remaining'] ?? 0),
                'total_overdue'           => (float) ($finStats['total_overdue'] ?? 0),
                'collection_rate'         => (float) ($finStats['collection_rate'] ?? 0),
                'blocked_students_count'  => (int) ($finStats['blocked_students_count'] ?? 0),
                'pending_transfers_count' => (int) ($finStats['pending_transfers_count'] ?? 0),
                'pending_discounts_count' => (int) ($finStats['pending_discounts_count'] ?? 0),
            ];
        } catch (\Throwable $e) {
            report($e);
        }

        // Branch Transport Summary
        $transportData = $this->queryTransportMetricsByBranch($todayStr);
        $vRow = $transportData['vehicles']->get($branch->id);
        $activeVehicles = (int) ($vRow->active_count ?? 0);
        $totalCapacity = (int) ($vRow->total_capacity ?? 0);
        $expiredVehicleDocs = (int) ($vRow->expired_docs_count ?? 0);
        $expiredDriverLicenses = (int) ($transportData['drivers_expired'][$branch->id] ?? 0);
        $subscribersCount = (int) ($transportData['subscribers'][$branch->id] ?? 0);
        $tripRow = $transportData['today_trips']->get($branch->id);
        $transportSummary = [
            'active_vehicles'         => $activeVehicles,
            'total_capacity'          => $totalCapacity,
            'subscribers'             => $subscribersCount,
            'occupancy_rate'          => $totalCapacity > 0 ? round(($subscribersCount / $totalCapacity) * 100, 1) : 0.0,
            'today_trips'             => (int) ($tripRow->total ?? 0),
            'today_in_progress'       => (int) ($tripRow->in_progress ?? 0),
            'today_completed'         => (int) ($tripRow->completed ?? 0),
            'expired_vehicle_docs'    => $expiredVehicleDocs,
            'expired_driver_licenses' => $expiredDriverLicenses,
            'expired_docs_total'      => $expiredVehicleDocs + $expiredDriverLicenses,
        ];

        // Branch Clinic Summary
        $clinicMonth = $this->queryClinicMetricsByBranch($monthStartStr, $todayStr)->get($branch->id);
        $clinicToday = $this->queryClinicMetricsByBranch($todayStr, $todayStr)->get($branch->id);
        $clinicSummary = [
            'today_visits'            => (int) ($clinicToday->total ?? 0),
            'month_visits'            => (int) ($clinicMonth->total ?? 0),
            'month_emergencies'       => (int) ($clinicMonth->emergencies ?? 0),
            'month_sent_home'         => (int) ($clinicMonth->sent_home ?? 0),
            'month_returned_to_class' => (int) ($clinicMonth->returned_to_class ?? 0),
        ];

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
                'pending_requests_count'   => $pendingRequestsCount,
                'pending_leaves_count'     => $pendingLeavesCount,
                'classroom_visits_month'   => $classroomVisitsCount,
                'violations_month'         => $violationsCount,
                'achievements_month'       => $achievementsCount,
            ],
            'finance'   => $financeSummary,
            'transport' => $transportSummary,
            'clinic'    => $clinicSummary,
            'employees' => [
                'data'         => $employeesPaginator->items(),
                'current_page' => $employeesPaginator->currentPage(),
                'last_page'    => $employeesPaginator->lastPage(),
                'per_page'     => $employeesPaginator->perPage(),
                'total'        => $employeesPaginator->total(),
                'from'         => $employeesPaginator->firstItem() ?? 0,
                'to'           => $employeesPaginator->lastItem() ?? 0,
            ],
            'empSearch'        => $empSearch,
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

        $data = Cache::remember(
            ExecutiveCache::dashboardKey($period),
            ExecutiveCache::DASHBOARD_TTL_SECONDS,
            fn () => $this->buildExecutiveMetrics($period)
        );
        $data['generatedAt'] = now()->format('Y-m-d H:i');
        $data['generatedBy'] = auth()->user()?->name ?? 'رئيس مجلس الإدارة';

        $fileName = 'executive-branches-report-' . now()->format('Y-m-d') . '.pdf';
        $tempPath = storage_path('app/temp-' . uniqid('exec-report-', true) . '.pdf');

        try {
            Pdf::view('pdf.executive.branches-summary', $data)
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

    protected function buildExecutiveMetrics(string $period): array
    {
        $today = Carbon::today();
        $sinceDate = match ($period) {
            'today' => $today->copy(),
            'week'  => $today->copy()->subDays(7),
            'year'  => $today->copy()->startOfYear(),
            default => $today->copy()->startOfMonth(),
        };

        $studentRoleIds = Role::studentIds();
        $teacherRoleIds = Role::teacherIds();
        $managerRoleIds = Role::branchManagerIds();

        $branches = Branch::with(['manager' => fn ($q) => $q->withoutGlobalScope('branch_isolation')])->orderBy('name')->get();
        $totalBranches = $branches->count();
        $activeBranches = $branches->where('is_active', true)->count();

        // Batch per-branch counts (eliminates N+1 queries)
        $studentsByBranch = $this->activeEnrolledStudentUsersQuery()
            ->select('users.branch_id', DB::raw('COUNT(DISTINCT users.id) as cnt'))
            ->groupBy('users.branch_id')
            ->pluck('cnt', 'branch_id');
        $totalStudents = (int) $studentsByBranch->sum();

        $teachersByBranch = $teacherRoleIds->isNotEmpty()
            ? DB::table('users')
                ->where('is_active', true)
                ->whereIn('role_id', $teacherRoleIds)
                ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('branch_id')
                ->pluck('cnt', 'branch_id')
            : collect();
        $totalTeachers = (int) $teachersByBranch->sum();

        $employeesByBranch = DB::table('employees')
            ->join('users', 'users.id', '=', 'employees.user_id')
            ->where('users.is_active', true)
            ->select('users.branch_id', DB::raw('COUNT(DISTINCT employees.id) as cnt'))
            ->groupBy('users.branch_id')
            ->pluck('cnt', 'branch_id');
        $totalEmployees = (int) $employeesByBranch->sum();

        $totalManagers = $managerRoleIds->isNotEmpty()
            ? User::withoutGlobalScope('branch_isolation')->where('is_active', true)->whereIn('role_id', $managerRoleIds)->count()
            : 0;

        $divisionsByBranch = $this->activeDivisionsQuery()
            ->select('divisions.branch_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('divisions.branch_id')
            ->pluck('cnt', 'branch_id');
        $totalDivisions = (int) $divisionsByBranch->sum();

        // Period-aligned attendance grouped by branch
        $sinceDateStr = $sinceDate->toDateString();
        $todayStr = $today->toDateString();

        $empAttByBranch = DB::table('attendances')
            ->whereDate('date', '>=', $sinceDateStr)
            ->whereDate('date', '<=', $todayStr)
            ->select(
                'branch_id',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
            )
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        $empAttTotalAll = (int) $empAttByBranch->sum('total');
        $empAttPresentAll = (int) $empAttByBranch->sum('present_cnt');
        $globalEmpAttRate = $empAttTotalAll > 0 ? round(($empAttPresentAll / $empAttTotalAll) * 100, 1) : 0;

        $stuAttByBranch = collect();
        if ($studentRoleIds->isNotEmpty()) {
            $stuAttQuery = DB::table('attendance_logs')
                ->join('users', 'users.id', '=', 'attendance_logs.user_id')
                ->where('users.is_active', true)
                ->whereIn('users.role_id', $studentRoleIds)
                ->whereDate('attendance_logs.attendance_date', '>=', $sinceDateStr)
                ->whereDate('attendance_logs.attendance_date', '<=', $todayStr);
            $this->applyActiveEnrollmentExists($stuAttQuery);
            $stuAttByBranch = $stuAttQuery
                ->select(
                    'users.branch_id',
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN attendance_logs.status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
                )
                ->groupBy('users.branch_id')
                ->get()
                ->keyBy('branch_id');
        }

        $stuAttTotalAll = (int) $stuAttByBranch->sum('total');
        $stuAttPresentAll = (int) $stuAttByBranch->sum('present_cnt');
        $globalStuAttRate = $stuAttTotalAll > 0 ? round(($stuAttPresentAll / $stuAttTotalAll) * 100, 1) : 0;

        // Previous-period comparison deltas for attendance KPIs
        $periodDays = $sinceDate->diffInDays($today) + 1;
        $prevEnd = $sinceDate->copy()->subDay();
        $prevStart = $prevEnd->copy()->subDays($periodDays - 1);
        $prevStartStr = $prevStart->toDateString();
        $prevEndStr = $prevEnd->toDateString();

        $prevEmpAgg = DB::table('attendances')
            ->whereDate('date', '>=', $prevStartStr)
            ->whereDate('date', '<=', $prevEndStr)
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
            )
            ->first();
        $prevEmpTotal = (int) ($prevEmpAgg->total ?? 0);
        $prevEmpPresent = (int) ($prevEmpAgg->present_cnt ?? 0);
        $prevEmpRate = $prevEmpTotal > 0 ? round(($prevEmpPresent / $prevEmpTotal) * 100, 1) : 0;
        $empAttendanceDelta = ($empAttTotalAll > 0 && $prevEmpTotal > 0) ? round($globalEmpAttRate - $prevEmpRate, 1) : null;

        $prevStuTotal = 0;
        $prevStuPresent = 0;
        if ($studentRoleIds->isNotEmpty()) {
            $prevStuQuery = DB::table('attendance_logs')
                ->join('users', 'users.id', '=', 'attendance_logs.user_id')
                ->where('users.is_active', true)
                ->whereIn('users.role_id', $studentRoleIds)
                ->whereDate('attendance_logs.attendance_date', '>=', $prevStartStr)
                ->whereDate('attendance_logs.attendance_date', '<=', $prevEndStr);
            $this->applyActiveEnrollmentExists($prevStuQuery);
            $prevStuAgg = $prevStuQuery
                ->select(
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN attendance_logs.status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
                )
                ->first();
            $prevStuTotal = (int) ($prevStuAgg->total ?? 0);
            $prevStuPresent = (int) ($prevStuAgg->present_cnt ?? 0);
        }
        $prevStuRate = $prevStuTotal > 0 ? round(($prevStuPresent / $prevStuTotal) * 100, 1) : 0;
        $stuAttendanceDelta = ($stuAttTotalAll > 0 && $prevStuTotal > 0) ? round($globalStuAttRate - $prevStuRate, 1) : null;

        // Pending executive items grouped by branch
        $pendingReqsByBranch = DB::table('employee_requests')
            ->where('status', 'pending')
            ->select('branch_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('branch_id')
            ->pluck('cnt', 'branch_id');
        $pendingRequestsCount = (int) $pendingReqsByBranch->sum();

        $pendingLeavesByBranch = DB::table('leaves')
            ->join('employees', 'employees.id', '=', 'leaves.employee_id')
            ->join('users', 'users.id', '=', 'employees.user_id')
            ->where('leaves.status', 'pending')
            ->select('users.branch_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('users.branch_id')
            ->pluck('cnt', 'branch_id');
        $pendingLeavesCount = (int) $pendingLeavesByBranch->sum();

        $pendingAppraisalsCount = EmployeeAppraisal::where('status', 'pending_hr')->count();
        $pendingStudyPlansCount = StudyPlan::where('status', 'pending')->count();
        $pendingReportsCount = Report::whereIn('status', ['pending', 'submitted'])->count();
        $pendingDiscountsCount = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->where('status', StudentDiscount::STATUS_PENDING)
            ->count();
        $pendingApprovalsTotal = $pendingRequestsCount
            + $pendingLeavesCount
            + $pendingAppraisalsCount
            + $pendingStudyPlansCount
            + $pendingReportsCount
            + $pendingDiscountsCount;
        $unreviewedPrepsCount = LessonPreparation::where('status', 'published')->whereNull('reviewed_at')->count();

        // Batch period metrics by branch
        $visitsByBranch = $this->safeCountClassroomVisitsByBranch($sinceDate);
        $violationsByBranch = $this->safeCountStudentViolationsByBranch($sinceDate);
        $achievementsByBranch = $this->safeCountStudentAchievementsByBranch($sinceDate);
        $reportsByBranch = $this->safeCountReportsByBranch($sinceDate);
        $transportByBranch = $this->queryTransportMetricsByBranch($todayStr);
        $clinicByBranch = $this->queryClinicMetricsByBranch($sinceDateStr, $todayStr);

        // Branch-by-branch comparison matrix (zero SQL inside loop)
        $branchesMatrix = $branches->map(function (Branch $branch) use (
            $studentsByBranch,
            $teachersByBranch,
            $employeesByBranch,
            $divisionsByBranch,
            $empAttByBranch,
            $stuAttByBranch,
            $pendingReqsByBranch,
            $pendingLeavesByBranch,
            $visitsByBranch,
            $violationsByBranch,
            $achievementsByBranch,
            $reportsByBranch,
            $transportByBranch,
            $clinicByBranch
        ) {
            $studentsCount = (int) ($studentsByBranch[$branch->id] ?? 0);
            $teachersCount = (int) ($teachersByBranch[$branch->id] ?? 0);
            $employeesCount = (int) ($employeesByBranch[$branch->id] ?? 0);
            $divisionsCount = (int) ($divisionsByBranch[$branch->id] ?? 0);

            $empRow = $empAttByBranch->get($branch->id);
            $empTotal = (int) ($empRow->total ?? 0);
            $empPresent = (int) ($empRow->present_cnt ?? 0);
            $empRate = $empTotal > 0 ? round(($empPresent / $empTotal) * 100, 1) : 0;

            $stuRow = $stuAttByBranch->get($branch->id);
            $stuTotal = (int) ($stuRow->total ?? 0);
            $stuPresent = (int) ($stuRow->present_cnt ?? 0);
            $stuRate = $stuTotal > 0 ? round(($stuPresent / $stuTotal) * 100, 1) : 0;

            $pendingReqs = (int) ($pendingReqsByBranch[$branch->id] ?? 0);
            $pendingLeaves = (int) ($pendingLeavesByBranch[$branch->id] ?? 0);

            $visitsCount = (int) ($visitsByBranch[$branch->id] ?? 0);
            $violationsCount = (int) ($violationsByBranch[$branch->id] ?? 0);
            $achievementsCount = (int) ($achievementsByBranch[$branch->id] ?? 0);
            $reportsCount = (int) ($reportsByBranch[$branch->id] ?? 0);

            $vRow = $transportByBranch['vehicles']->get($branch->id);
            $tActiveVehicles = (int) ($vRow->active_count ?? 0);
            $tCapacity = (int) ($vRow->total_capacity ?? 0);
            $tExpiredVehicleDocs = (int) ($vRow->expired_docs_count ?? 0);
            $tExpiredDriverLicenses = (int) ($transportByBranch['drivers_expired'][$branch->id] ?? 0);
            $tSubscribers = (int) ($transportByBranch['subscribers'][$branch->id] ?? 0);
            $tTripRow = $transportByBranch['today_trips']->get($branch->id);
            $tTodayTrips = (int) ($tTripRow->total ?? 0);
            $tTodayInProgress = (int) ($tTripRow->in_progress ?? 0);
            $tTodayCompleted = (int) ($tTripRow->completed ?? 0);
            $tOccupancyRate = $tCapacity > 0 ? round(($tSubscribers / $tCapacity) * 100, 1) : 0.0;
            $tExpiredDocs = $tExpiredVehicleDocs + $tExpiredDriverLicenses;

            $cRow = $clinicByBranch->get($branch->id);
            $cVisitsCount = (int) ($cRow->total ?? 0);
            $cEmergenciesCount = (int) ($cRow->emergencies ?? 0);
            $cSentHomeCount = (int) ($cRow->sent_home ?? 0);

            // Transparent Health Score (0-100):
            // 20 pts: active branch (15) + assigned manager (5)
            // 35 pts: employee attendance rate (0 if no records)
            // 35 pts: student attendance rate (0 if no records)
            // 10 pts: operational responsiveness (minus 2 pts per pending item)
            $statusScore = $branch->is_active ? (15 + ($branch->manager ? 5 : 0)) : 0;
            $empScore = $empTotal > 0 ? (int) round(($empRate / 100) * 35) : 0;
            $stuScore = $stuTotal > 0 ? (int) round(($stuRate / 100) * 35) : 0;
            $pendingTotal = $pendingReqs + $pendingLeaves;
            $opsScore = $branch->is_active ? max(0, 10 - ($pendingTotal * 2)) : 0;

            $score = max(0, min(100, $statusScore + $empScore + $stuScore + $opsScore));
            if (! $branch->is_active) {
                $score = min(25, $score);
            }

            $empLabel = $empTotal > 0 ? "{$empScore}/35 ({$empRate}%)" : '0/35 (لا يوجد رصد)';
            $stuLabel = $stuTotal > 0 ? "{$stuScore}/35 ({$stuRate}%)" : '0/35 (لا يوجد رصد)';
            $healthBreakdown = "التفعيل والمدير: {$statusScore}/20 • حضور الموظفين: {$empLabel} • حضور الطلاب: {$stuLabel} • سرعة الإنجاز: {$opsScore}/10";

            return [
                'id'                        => $branch->id,
                'name'                      => $branch->name,
                'address'                   => $branch->address,
                'phone'                     => $branch->phone,
                'is_active'                 => (bool) $branch->is_active,
                'manager_name'              => $branch->manager?->name ?? 'غير معيّن',
                'manager_phone'             => $branch->manager?->phone,
                'students_count'            => $studentsCount,
                'teachers_count'            => $teachersCount,
                'employees_count'           => $employeesCount,
                'divisions_count'           => $divisionsCount,
                'employee_attendance_rate'  => $empRate,
                'student_attendance_rate'   => $stuRate,
                'has_employee_attendance'   => $empTotal > 0,
                'has_student_attendance'    => $stuTotal > 0,
                'pending_requests'          => $pendingReqs,
                'pending_leaves'            => $pendingLeaves,
                'classroom_visits_count'    => $visitsCount,
                'violations_count'          => $violationsCount,
                'achievements_count'        => $achievementsCount,
                'reports_count'             => $reportsCount,
                'transport_active_vehicles' => $tActiveVehicles,
                'transport_capacity'        => $tCapacity,
                'transport_subscribers'     => $tSubscribers,
                'transport_occupancy_rate'  => $tOccupancyRate,
                'transport_today_trips'     => $tTodayTrips,
                'transport_today_in_progress' => $tTodayInProgress,
                'transport_today_completed' => $tTodayCompleted,
                'transport_expired_docs'    => $tExpiredDocs,
                'clinic_visits_count'       => $cVisitsCount,
                'clinic_emergencies_count'  => $cEmergenciesCount,
                'clinic_sent_home_count'    => $cSentHomeCount,
                'health_score'              => $score,
                'health_breakdown'          => $healthBreakdown,
            ];
        })->values();

        // 7-day attendance trend across all branches (2 grouped queries instead of 28)
        $trendStartStr = $today->copy()->subDays(6)->toDateString();
        $empTrendRows = DB::table('attendances')
            ->whereDate('date', '>=', $trendStartStr)
            ->whereDate('date', '<=', $todayStr)
            ->select(
                DB::raw('DATE(date) as att_date'),
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
            )
            ->groupBy(DB::raw('DATE(date)'))
            ->get()
            ->keyBy('att_date');

        $stuTrendRows = collect();
        if ($studentRoleIds->isNotEmpty()) {
            $stuTrendQuery = DB::table('attendance_logs')
                ->join('users', 'users.id', '=', 'attendance_logs.user_id')
                ->where('users.is_active', true)
                ->whereIn('users.role_id', $studentRoleIds)
                ->whereDate('attendance_logs.attendance_date', '>=', $trendStartStr)
                ->whereDate('attendance_logs.attendance_date', '<=', $todayStr);
            $this->applyActiveEnrollmentExists($stuTrendQuery);
            $stuTrendRows = $stuTrendQuery
                ->select(
                    DB::raw('DATE(attendance_logs.attendance_date) as att_date'),
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN attendance_logs.status IN ('present', 'late') THEN 1 ELSE 0 END) as present_cnt")
                )
                ->groupBy(DB::raw('DATE(attendance_logs.attendance_date)'))
                ->get()
                ->keyBy('att_date');
        }

        $daysAr = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
        $attendanceTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $dKey = $d->toDateString();

            $eRow = $empTrendRows->get($dKey);
            $eTot = (int) ($eRow->total ?? 0);
            $ePres = (int) ($eRow->present_cnt ?? 0);

            $sRow = $stuTrendRows->get($dKey);
            $sTot = (int) ($sRow->total ?? 0);
            $sPres = (int) ($sRow->present_cnt ?? 0);

            $attendanceTrend[] = [
                'day'           => $daysAr[$d->dayOfWeek],
                'date'          => $d->format('m/d'),
                'employee_rate' => $eTot > 0 ? round(($ePres / $eTot) * 100, 1) : 0,
                'student_rate'  => $sTot > 0 ? round(($sPres / $sTot) * 100, 1) : 0,
            ];
        }

        // Action Center
        $pendingRequestsList = EmployeeRequest::with([
            'employee.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            'branch',
        ])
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

        $pendingAppraisalsList = EmployeeAppraisal::with([
            'employee.user' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->with('branch'),
            'cycle' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
        ])
            ->where('status', 'pending_hr')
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

        $recentActivities = ActivityLog::withoutGlobalScope('branch_isolation')
            ->with([
                'user' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
                'branch',
            ])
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

        // Proactive executive alerts
        $overdueThreshold = now()->subDays(3);
        $overdueRequestsCount = DB::table('employee_requests')
            ->where('status', 'pending')
            ->where('created_at', '<=', $overdueThreshold)
            ->count();
        $overdueLeavesCount = DB::table('leaves')
            ->where('status', 'pending')
            ->where('created_at', '<=', $overdueThreshold)
            ->count();
        $overdueTotal = $overdueRequestsCount + $overdueLeavesCount;

        $alerts = [];

        foreach ($branches as $branch) {
            if ($branch->is_active && ! $branch->manager) {
                $alerts[] = [
                    'id'           => "no-manager-{$branch->id}",
                    'severity'     => 'critical',
                    'title'        => "فرع ({$branch->name}) نشط بدون مدير معيّن",
                    'description'  => 'يرجى تعيين مدير للفرع لضمان سير الاعتمادات والإشراف اليومي.',
                    'action_label' => 'تعيين مدير',
                    'action_url'   => route('hr.branches'),
                ];
            }
        }

        foreach ($branchesMatrix as $b) {
            if (! $b['is_active']) {
                continue;
            }

            if ($b['has_student_attendance'] && $b['student_attendance_rate'] < 75) {
                $alerts[] = [
                    'id'           => "low-stu-att-{$b['id']}",
                    'severity'     => 'critical',
                    'title'        => "انخفاض حضور الطلاب في ({$b['name']}): {$b['student_attendance_rate']}%",
                    'description'  => 'نسبة حضور الطلاب أقل من الحد المستهدف (75%) في الفترة المختارة.',
                    'action_label' => 'ملف الفرع',
                    'action_url'   => route('executive.branches.show', $b['id']),
                ];
            }

            if ($b['has_employee_attendance'] && $b['employee_attendance_rate'] < 75) {
                $alerts[] = [
                    'id'           => "low-emp-att-{$b['id']}",
                    'severity'     => 'critical',
                    'title'        => "انخفاض انضباط الموظفين في ({$b['name']}): {$b['employee_attendance_rate']}%",
                    'description'  => 'نسبة حضور الكادر دون المستوى المطلوب (75%) وتستدعي المتابعة.',
                    'action_label' => 'ملف الفرع',
                    'action_url'   => route('executive.branches.show', $b['id']),
                ];
            }

            if (($b['students_count'] > 0 && ! $b['has_student_attendance']) || ($b['employees_count'] > 0 && ! $b['has_employee_attendance'])) {
                $alerts[] = [
                    'id'           => "missing-att-{$b['id']}",
                    'severity'     => 'warning',
                    'title'        => "عدم رصد سجلات حضور في ({$b['name']})",
                    'description'  => 'الفرع نشط ولديه طلاب أو موظفون لكن لا توجد سجلات حضور مسجلة ضمن الفترة.',
                    'action_label' => 'مراجعة الفرع',
                    'action_url'   => route('executive.branches.show', $b['id']),
                ];
            }

            if ($b['transport_expired_docs'] > 0) {
                $alerts[] = [
                    'id'           => "transport-expired-docs-{$b['id']}",
                    'severity'     => $b['transport_expired_docs'] >= 3 ? 'critical' : 'warning',
                    'title'        => "وثائق نقل منتهية الصلاحية في ({$b['name']}): {$b['transport_expired_docs']}",
                    'description'  => 'توجد حافلات أو رخص سائقين منتهية الصلاحية وتستدعي التجديد الفوري.',
                    'action_label' => 'ملف الفرع',
                    'action_url'   => route('executive.branches.show', $b['id']),
                ];
            }

            if ($b['clinic_emergencies_count'] > 0) {
                $alerts[] = [
                    'id'           => "clinic-emergencies-{$b['id']}",
                    'severity'     => $b['clinic_emergencies_count'] >= 3 ? 'critical' : 'warning',
                    'title'        => "حالات عيادة طارئة في ({$b['name']}): {$b['clinic_emergencies_count']}",
                    'description'  => 'تم تسجيل حالات طارئة في العيادة المدرسية خلال الفترة المختارة.',
                    'action_label' => 'ملف الفرع',
                    'action_url'   => route('executive.branches.show', $b['id']),
                ];
            }
        }

        if ($overdueTotal > 0) {
            $alerts[] = [
                'id'           => 'overdue-approvals',
                'severity'     => 'warning',
                'title'        => "طلبات وإجازات معلّقة منذ أكثر من 3 أيام ({$overdueTotal})",
                'description'  => 'توجد معاملات متأخرة بانتظار البتّ من الإدارة التنفيذية.',
                'action_label' => 'مركز الاعتمادات',
                'action_url'   => route('executive.approvals'),
            ];
        }

        if ($unreviewedPrepsCount > 0) {
            $alerts[] = [
                'id'           => 'unreviewed-preps',
                'severity'     => 'info',
                'title'        => "تحضيرات دروس منشورة بانتظار المراجعة ({$unreviewedPrepsCount})",
                'description'  => 'تحضيرات دروس منشورة من المعلمين ولم تُراجع إشرافياً بعد.',
                'action_label' => null,
                'action_url'   => null,
            ];
        }

        $severityWeight = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn (array $a, array $b) => ($severityWeight[$a['severity']] ?? 9) <=> ($severityWeight[$b['severity']] ?? 9));
        $alerts = array_slice($alerts, 0, 10);

        $financeComparison = ['branches' => [], 'grand_totals' => [
            'total_billed' => 0,
            'total_collected' => 0,
            'total_remaining' => 0,
            'total_overdue' => 0,
            'collection_rate' => 0,
            'blocked_students_count' => 0,
        ]];
        try {
            $financeComparison = app(\App\Services\Finance\FinanceReportService::class)->getExecutiveBranchesComparison();
        } catch (\Throwable $e) {
            // Non-blocking fallback if finance tables are unavailable
        }

        $transportActiveVehiclesTotal = (int) $branchesMatrix->sum('transport_active_vehicles');
        $transportCapacityTotal = (int) $branchesMatrix->sum('transport_capacity');
        $transportSubscribersTotal = (int) $branchesMatrix->sum('transport_subscribers');
        $transportOccupancyRateTotal = $transportCapacityTotal > 0
            ? round(($transportSubscribersTotal / $transportCapacityTotal) * 100, 1)
            : 0.0;
        $transportTodayTripsTotal = (int) $branchesMatrix->sum('transport_today_trips');
        $transportTodayInProgressTotal = (int) $branchesMatrix->sum('transport_today_in_progress');
        $transportTodayCompletedTotal = (int) $branchesMatrix->sum('transport_today_completed');
        $transportExpiredDocsTotal = (int) $branchesMatrix->sum('transport_expired_docs');

        $clinicVisitsTotal = (int) $branchesMatrix->sum('clinic_visits_count');
        $clinicEmergenciesTotal = (int) $branchesMatrix->sum('clinic_emergencies_count');
        $clinicSentHomeTotal = (int) $branchesMatrix->sum('clinic_sent_home_count');

        return [
            'period' => $period,
            'cached_at' => now()->format('H:i:s'),
            'finance_comparison' => $financeComparison,
            'transport_summary' => [
                'active_vehicles'   => $transportActiveVehiclesTotal,
                'total_capacity'    => $transportCapacityTotal,
                'subscribers'       => $transportSubscribersTotal,
                'occupancy_rate'    => $transportOccupancyRateTotal,
                'today_trips'       => $transportTodayTripsTotal,
                'today_in_progress' => $transportTodayInProgressTotal,
                'today_completed'   => $transportTodayCompletedTotal,
                'expired_docs'      => $transportExpiredDocsTotal,
            ],
            'clinic_summary' => [
                'visits_total'      => $clinicVisitsTotal,
                'emergencies_total' => $clinicEmergenciesTotal,
                'sent_home_total'   => $clinicSentHomeTotal,
            ],
            'kpis' => [
                'branches_total'            => $totalBranches,
                'branches_active'           => $activeBranches,
                'branches_inactive'         => max(0, $totalBranches - $activeBranches),
                'students_total'            => $totalStudents,
                'teachers_total'            => $totalTeachers,
                'employees_total'           => $totalEmployees,
                'managers_total'            => $totalManagers,
                'divisions_total'           => $totalDivisions,
                'employee_attendance_rate'  => $globalEmpAttRate,
                'student_attendance_rate'   => $globalStuAttRate,
                'employee_attendance_delta' => $empAttendanceDelta,
                'student_attendance_delta'  => $stuAttendanceDelta,
                'has_employee_attendance'   => $empAttTotalAll > 0,
                'has_student_attendance'    => $stuAttTotalAll > 0,
                'pending_requests'          => $pendingRequestsCount,
                'pending_leaves'            => $pendingLeavesCount,
                'pending_appraisals'        => $pendingAppraisalsCount,
                'pending_study_plans'       => $pendingStudyPlansCount,
                'pending_reports'           => $pendingReportsCount,
                'pending_discounts'         => $pendingDiscountsCount,
                'pending_approvals_total'   => $pendingApprovalsTotal,
                'unreviewed_preparations'   => $unreviewedPrepsCount,
                'violations_total'          => $branchesMatrix->sum('violations_count'),
                'achievements_total'        => $branchesMatrix->sum('achievements_count'),
                'classroom_visits_total'    => $branchesMatrix->sum('classroom_visits_count'),
                'reports_total'             => $branchesMatrix->sum('reports_count'),
                'transport_active_vehicles' => $transportActiveVehiclesTotal,
                'transport_capacity'        => $transportCapacityTotal,
                'transport_subscribers'     => $transportSubscribersTotal,
                'transport_occupancy_rate'  => $transportOccupancyRateTotal,
                'transport_today_trips'     => $transportTodayTripsTotal,
                'transport_expired_docs'    => $transportExpiredDocsTotal,
                'clinic_visits_total'       => $clinicVisitsTotal,
                'clinic_emergencies_total'  => $clinicEmergenciesTotal,
                'clinic_sent_home_total'    => $clinicSentHomeTotal,
            ],
            'alerts'          => $alerts,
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

    protected function activeEnrolledStudentUsersQuery(?int $branchId = null)
    {
        $studentRoleIds = Role::studentIds();

        return User::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->whereIn('role_id', $studentRoleIds)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereHas('student.enrollments', function ($eq) {
                $eq->where('status', 'active')
                    ->where(function ($ayQ) {
                        $ayQ->whereHas('academicYear', fn ($ay) => $ay->where('is_active', true))
                            ->orWhereNull('academic_year_id');
                    });
            });
    }

    protected function activeDivisionsQuery(?int $branchId = null)
    {
        return Division::when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where(function ($ayQ) {
                $ayQ->whereHas('academicYear', fn ($ay) => $ay->where('is_active', true))
                    ->orWhereNull('academic_year_id');
            });
    }

    protected function tableHasColumn(string $table, string $column): bool
    {
        $key = "{$table}.{$column}";
        if (! array_key_exists($key, $this->columnCache)) {
            $this->columnCache[$key] = Schema::hasColumn($table, $column);
        }

        return $this->columnCache[$key];
    }

    protected function tableExists(string $table): bool
    {
        if (! array_key_exists($table, $this->tableCache)) {
            $this->tableCache[$table] = Schema::hasTable($table);
        }

        return $this->tableCache[$table];
    }

    protected function queryTransportMetricsByBranch(string $todayStr): array
    {
        $result = [
            'vehicles'        => collect(),
            'drivers_expired' => collect(),
            'subscribers'     => collect(),
            'today_trips'     => collect(),
        ];

        try {
            if ($this->tableExists('transport_vehicles')) {
                $result['vehicles'] = DB::table('transport_vehicles')
                    ->where('status', 'active')
                    ->selectRaw(
                        'branch_id, COUNT(*) as active_count, COALESCE(SUM(capacity), 0) as total_capacity, '
                        . 'SUM(CASE WHEN '
                        . '(card_expiry_date IS NOT NULL AND DATE(card_expiry_date) < ?) '
                        . 'OR (license_expiry_date IS NOT NULL AND DATE(license_expiry_date) < ?) '
                        . 'OR (insurance_expiry_date IS NOT NULL AND DATE(insurance_expiry_date) < ?) '
                        . 'THEN 1 ELSE 0 END) as expired_docs_count',
                        [$todayStr, $todayStr, $todayStr]
                    )
                    ->groupBy('branch_id')
                    ->get()
                    ->keyBy('branch_id');
            }

            if ($this->tableExists('transport_staff')) {
                $result['drivers_expired'] = DB::table('transport_staff')
                    ->where('is_active', true)
                    ->where('role_type', 'driver')
                    ->whereNotNull('license_expiry_date')
                    ->whereDate('license_expiry_date', '<', $todayStr)
                    ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('branch_id')
                    ->pluck('cnt', 'branch_id');
            }

            if ($this->tableExists('student_transport_subscriptions')) {
                $result['subscribers'] = DB::table('student_transport_subscriptions')
                    ->where('status', 'active')
                    ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('branch_id')
                    ->pluck('cnt', 'branch_id');
            }

            if ($this->tableExists('transport_trips')) {
                $result['today_trips'] = DB::table('transport_trips')
                    ->whereDate('trip_date', $todayStr)
                    ->where('status', '!=', 'cancelled')
                    ->select(
                        'branch_id',
                        DB::raw('COUNT(*) as total'),
                        DB::raw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress"),
                        DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
                    )
                    ->groupBy('branch_id')
                    ->get()
                    ->keyBy('branch_id');
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $result;
    }

    protected function queryClinicMetricsByBranch(string $sinceDateStr, string $todayStr): Collection
    {
        try {
            if (! $this->tableExists('clinic_visits')) {
                return collect();
            }

            return DB::table('clinic_visits')
                ->whereDate('visited_at', '>=', $sinceDateStr)
                ->whereDate('visited_at', '<=', $todayStr)
                ->select(
                    'branch_id',
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN status = 'emergency' THEN 1 ELSE 0 END) as emergencies"),
                    DB::raw("SUM(CASE WHEN status = 'sent_home' THEN 1 ELSE 0 END) as sent_home"),
                    DB::raw("SUM(CASE WHEN status = 'returned_to_class' THEN 1 ELSE 0 END) as returned_to_class")
                )
                ->groupBy('branch_id')
                ->get()
                ->keyBy('branch_id');
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    protected function applyActiveEnrollmentExists($query): void
    {
        $query->whereExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('students')
                ->join('enrollments', 'enrollments.student_id', '=', 'students.id')
                ->leftJoin('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
                ->whereColumn('students.user_id', 'users.id')
                ->where('enrollments.status', 'active')
                ->where(function ($ayQ) {
                    $ayQ->where('academic_years.is_active', true)
                        ->orWhereNull('enrollments.academic_year_id');
                });
        });
    }

    protected function safeCountClassroomVisitsByBranch(Carbon $since): Collection
    {
        try {
            if ($this->tableHasColumn('classroom_visits', 'branch_id')) {
                return ClassroomVisit::where('created_at', '>=', $since)
                    ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('branch_id')
                    ->pluck('cnt', 'branch_id');
            }

            return DB::table('classroom_visits')
                ->join('users', 'users.id', '=', 'classroom_visits.teacher_id')
                ->where('classroom_visits.created_at', '>=', $since)
                ->select('users.branch_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('users.branch_id')
                ->pluck('cnt', 'branch_id');
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    protected function safeCountStudentViolationsByBranch(Carbon $since): Collection
    {
        try {
            if ($this->tableHasColumn('student_violations', 'branch_id')) {
                return StudentViolation::where('created_at', '>=', $since)
                    ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('branch_id')
                    ->pluck('cnt', 'branch_id');
            }

            return DB::table('student_violations')
                ->join('students', 'students.id', '=', 'student_violations.student_id')
                ->join('users', 'users.id', '=', 'students.user_id')
                ->where('student_violations.created_at', '>=', $since)
                ->select('users.branch_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('users.branch_id')
                ->pluck('cnt', 'branch_id');
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    protected function safeCountStudentAchievementsByBranch(Carbon $since): Collection
    {
        try {
            if ($this->tableHasColumn('student_achievements', 'branch_id')) {
                return StudentAchievement::where('created_at', '>=', $since)
                    ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('branch_id')
                    ->pluck('cnt', 'branch_id');
            }

            return DB::table('student_achievements')
                ->join('students', 'students.id', '=', 'student_achievements.student_id')
                ->join('users', 'users.id', '=', 'students.user_id')
                ->where('student_achievements.created_at', '>=', $since)
                ->select('users.branch_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('users.branch_id')
                ->pluck('cnt', 'branch_id');
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    protected function safeCountReportsByBranch(Carbon $since): Collection
    {
        try {
            if ($this->tableHasColumn('reports', 'branch_id')) {
                return Report::where('created_at', '>=', $since)
                    ->select('branch_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('branch_id')
                    ->pluck('cnt', 'branch_id');
            }

            return DB::table('reports')
                ->join('users', 'users.id', '=', 'reports.submitter_id')
                ->where('reports.created_at', '>=', $since)
                ->select('users.branch_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('users.branch_id')
                ->pluck('cnt', 'branch_id');
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    protected function safeCountClassroomVisits(int $branchId, Carbon $since): int
    {
        try {
            $query = ClassroomVisit::where('created_at', '>=', $since);
            if ($this->tableHasColumn('classroom_visits', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('teacher', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    protected function safeCountStudentViolations(int $branchId, Carbon $since): int
    {
        try {
            $query = StudentViolation::where('created_at', '>=', $since);
            if ($this->tableHasColumn('student_violations', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('student.user', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    protected function safeCountStudentAchievements(int $branchId, Carbon $since): int
    {
        try {
            $query = StudentAchievement::where('created_at', '>=', $since);
            if ($this->tableHasColumn('student_achievements', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('student.user', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    protected function safeCountReports(int $branchId, Carbon $since): int
    {
        try {
            $query = Report::where('created_at', '>=', $since);
            if ($this->tableHasColumn('reports', 'branch_id')) {
                $query->where('branch_id', $branchId);
            } else {
                $query->whereHas('submitter', fn ($q) => $q->where('branch_id', $branchId));
            }

            return $query->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    protected function safeQueryReports(?int $branchId, int $limit)
    {
        try {
            $query = Report::with([
                'template',
                'submitter' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->with('branch'),
                'branch',
            ])->latest()->take($limit);
            if ($branchId !== null) {
                if ($this->tableHasColumn('reports', 'branch_id')) {
                    $query->where('branch_id', $branchId);
                } else {
                    $query->whereHas('submitter', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId));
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
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }
}
