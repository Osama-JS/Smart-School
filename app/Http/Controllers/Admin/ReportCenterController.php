<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ReportCenterPermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class ReportCenterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware(function ($request, $next) {
                $user = auth()->user();
                if (!$user) {
                    abort(403);
                }
                if ($user->isChairman() || $user->isSystemAdmin()) {
                    return $next($request);
                }
                $allowed = collect(ReportCenterPermissions::anyCenterAccessPermissions())
                    ->contains(fn (string $perm) => $user->hasPermission($perm));
                if (!$allowed) {
                    abort(403, 'لا تملك صلاحية الوصول إلى مركز التقارير.');
                }
                return $next($request);
            }, only: ['index']),
            new Middleware(function ($request, $next) {
                $user = auth()->user();
                if (
                    !$user
                    || (
                        !$user->isChairman()
                        && !$user->isSystemAdmin()
                        && !$user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER)
                    )
                ) {
                    abort(403, 'لا تملك صلاحية استخدام منشئ التقارير المخصصة.');
                }
                return $next($request);
            }, only: ['customBuilder', 'generateCustomReport', 'downloadCustomReportPdf', 'storeSavedTemplate', 'deleteSavedTemplate']),
        ];
    }

    /**
     * Resolve effective branch scope (strictly enforced for branch users; selectable for global admins).
     */
    private function resolveBranchId(Request $request): ?int
    {
        $user = auth()->user();
        $isGlobal = $user && ($user->role?->name === 'مدير النظام' || $user->isChairman());
        if ($isGlobal) {
            if ($request->filled('branch_id')) {
                return (int) $request->input('branch_id');
            }
            $sessionBranch = session('active_branch_id') ?? session('chairman_active_branch_id');
            if ($sessionBranch && $sessionBranch !== 'all') {
                return (int) $sessionBranch;
            }
            return $user->branch_id ? (int) $user->branch_id : null;
        }
        return $user?->branch_id ? (int) $user->branch_id : null;
    }

    /**
     * Display the centralized reports dashboard.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchId($request);
        $isGlobal = $user->isChairman() || $user->isSystemAdmin();

        $canViewKpis = $isGlobal || $user->hasPermission(ReportCenterPermissions::VIEW_KPIS);
        $allowedCustomEntities = ReportCenterPermissions::allowedCustomEntitiesFor($user);
        $canUseCustomBuilder = ($isGlobal || $user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER))
            && !empty($allowedCustomEntities);
        $canManageDesign = $isGlobal || $user->hasPermission(ReportCenterPermissions::MANAGE_DESIGN);

        // Chart AJAX reload requires KPI permission
        if ($request->wantsJson() && $request->has('chart_period')) {
            if (!$canViewKpis) {
                abort(403, 'لا تملك صلاحية عرض مؤشرات الأداء.');
            }
            $chartPeriod = $request->input('chart_period', '5days');
            return response()->json([
                'chartData' => $this->generateAttendanceChartData($chartPeriod, $branchId),
            ]);
        }

        // Years and Semesters for the scoped branch
        $academicYears = \App\Models\AcademicYear::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->select('id', 'name', 'is_active')
            ->orderBy('id', 'desc')
            ->get();

        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : ($academicYears->firstWhere('is_active', true)?->id ?? $academicYears->first()?->id);

        $semesters = [];
        if ($selectedYearId) {
            $semesters = \App\Models\Semester::where('academic_year_id', $selectedYearId)
                ->select('id', 'name', 'term_number', 'is_active')
                ->orderBy('term_number')
                ->get();
        }

        $selectedSemesterId = $request->filled('semester_id')
            ? (int) $request->semester_id
            : ($semesters->firstWhere('is_active', true)?->id ?? $semesters->first()?->id);

        $chartPeriod = $request->input('chart_period', '5days');
        $stats = null;
        $chartData = [];

        if ($canViewKpis) {
            $today = now()->toDateString();

            // 1. Total Students in current branch and selected academic year (or active enrollments)
            $totalStudents = \App\Models\Student::when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
                ->when($selectedYearId, function ($q) use ($selectedYearId) {
                    $q->whereHas('enrollments', function ($eq) use ($selectedYearId) {
                        $eq->where('academic_year_id', $selectedYearId);
                    });
                })
                ->count();

            // 2. Total Teachers/Employees in current branch
            $totalTeachers = \App\Models\Employee::when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))->count();

            // 3. Expected Followup Books per day in this branch (number of division-subject allocations or active teachers)
            $expectedFollowups = \App\Models\DivisionSubjectTeacher::whereHas('division', function ($q) use ($branchId, $selectedYearId) {
                    if ($branchId) $q->where('branch_id', $branchId);
                    if ($selectedYearId) $q->where('academic_year_id', $selectedYearId);
                })
                ->when($selectedSemesterId, function ($q) use ($selectedSemesterId) {
                    $q->where('semester_id', $selectedSemesterId);
                })
                ->count();
            if ($expectedFollowups === 0) {
                $expectedFollowups = max($totalTeachers, 1);
            }

            // 4. Expected Classroom Visits per week (realistic target based on teachers count)
            $expectedVisitsPerWeek = max(round($totalTeachers * 0.25), 1);

            // 5. غياب الطلاب اليوم (ضمن فرع المستخدم)
            $studentAbsencesToday = \App\Models\AttendanceLog::whereDate('attendance_date', $today)
                ->where('status', 'absent')
                ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
                ->count();

            // 6. غياب المعلمين/الموظفين اليوم (ضمن فرع المستخدم)
            $teacherAbsencesToday = \App\Models\Attendance::whereDate('date', $today)
                ->where('status', 'absent')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->count();

            // 7. عدد دفاتر المتابعة المرفوعة اليوم (ضمن فرع المستخدم والسنة/الفصل إن وجد)
            $followupBooksToday = \App\Models\FollowupBook::whereDate('uploaded_at', $today)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($selectedYearId, function ($q) use ($selectedYearId) {
                    $q->where('academic_year_id', $selectedYearId);
                })
                ->count();

            // 8. الزيارات الصفية المنفذة أو المجدولة هذا الأسبوع (ضمن فرع المستخدم)
            $classroomVisitsThisWeek = \App\Models\ClassroomVisit::whereBetween('visit_date', [now()->startOfWeek(), now()->endOfWeek()])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($selectedYearId, function ($q) use ($selectedYearId) {
                    $q->where('academic_year_id', $selectedYearId);
                })
                ->count();

            $stats = [
                'student_absences_today' => $studentAbsencesToday,
                'total_students' => $totalStudents,
                'teacher_absences_today' => $teacherAbsencesToday,
                'total_teachers' => $totalTeachers,
                'followup_books_today' => $followupBooksToday,
                'expected_followups' => $expectedFollowups,
                'classroom_visits_this_week' => $classroomVisitsThisWeek,
                'expected_visits_per_week' => $expectedVisitsPerWeek,
            ];

            $chartData = $this->generateAttendanceChartData($chartPeriod, $branchId);
        }

        return Inertia::render('Reports/Center', [
            'stats' => $stats,
            'chartData' => $chartData,
            'capabilities' => [
                'canViewKpis' => $canViewKpis,
                'canUseCustomBuilder' => $canUseCustomBuilder,
                'canManageDesign' => $canManageDesign,
                'allowedCustomEntities' => $allowedCustomEntities,
            ],
            'filters' => [
                'academic_year_id' => $selectedYearId,
                'semester_id' => $selectedSemesterId,
                'chart_period' => $chartPeriod,
            ],
            'academicYears' => $academicYears,
            'semesters' => $semesters,
            'userBranch' => $user->branch ? [
                'id' => $user->branch->id,
                'name' => $user->branch->name,
            ] : null,
        ]);
    }

    /**
     * Generate dynamic chart data using 2 grouped SQL queries instead of N+1 per-day queries.
     */
    protected function generateAttendanceChartData(string $period, ?int $branchId): array
    {
        $daysCount = match($period) {
            'week' => 7,
            'month' => 30,
            default => 5,
        };

        $startDate = now()->subDays($daysCount - 1)->format('Y-m-d');
        $endDate = now()->format('Y-m-d');

        $studentCounts = \App\Models\AttendanceLog::query()
            ->selectRaw('DATE(attendance_date) as day_key, COUNT(*) as total')
            ->whereBetween('attendance_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->where('status', 'absent')
            ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
            ->groupByRaw('DATE(attendance_date)')
            ->pluck('total', 'day_key');

        $teacherCounts = \App\Models\Attendance::query()
            ->selectRaw('DATE(date) as day_key, COUNT(*) as total')
            ->whereBetween('date', [$startDate, $endDate])
            ->where('status', 'absent')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->groupByRaw('DATE(date)')
            ->pluck('total', 'day_key');

        $dates = [];
        for ($i = $daysCount - 1; $i >= 0; $i--) {
            $dates[] = now()->subDays($i)->format('Y-m-d');
        }

        return collect($dates)->map(function ($date) use ($studentCounts, $teacherCounts, $period) {
            $carbonDate = \Carbon\Carbon::parse($date)->locale('ar');
            $label = $period === 'month'
                ? $carbonDate->isoFormat('D MMM')
                : $carbonDate->translatedFormat('l');

            return [
                'name' => $label,
                'date' => $date,
                'student_absences' => (int) ($studentCounts[$date] ?? 0),
                'teacher_absences' => (int) ($teacherCounts[$date] ?? 0),
            ];
        })->values()->toArray();
    }

    public function customBuilder(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchId($request);
        $allowedEntities = ReportCenterPermissions::allowedCustomEntitiesFor($user);

        $needsStaff = !empty(array_intersect($allowedEntities, ['teachers', 'supervisors', 'employees']));
        $teachers = collect();
        $supervisors = collect();
        $employees = collect();

        if ($needsStaff) {
            $users = \App\Models\User::with('role:id,name')
                ->select('id', 'name', 'role_id')
                ->where('is_active', true)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->get();

            if (in_array('teachers', $allowedEntities, true)) {
                $teachers = $users->filter(fn ($u) => str_contains($u->role->name ?? '', 'معلم') || str_contains($u->role->name ?? '', 'مدرس'))->values();
            }
            if (in_array('supervisors', $allowedEntities, true)) {
                $supervisors = $users->filter(fn ($u) => str_contains($u->role->name ?? '', 'موجه') || str_contains($u->role->name ?? '', 'مشرف'))->values();
            }
            if (in_array('employees', $allowedEntities, true)) {
                $employees = $users->filter(fn ($u) => !str_contains($u->role->name ?? '', 'طالب') && !str_contains($u->role->name ?? '', 'ولي'))->values();
            }
        }

        $grades = collect();
        $students = collect();
        if (in_array('students', $allowedEntities, true)) {
            $grades = \App\Models\Grade::with('divisions:id,name,grade_id')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->select('id', 'name')
                ->get();

            $studentData = \App\Models\Student::with(['user:id,name', 'currentEnrollment.division:id,grade_id'])
                ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
                ->get();

            $students = $studentData->map(function ($st) {
                return [
                    'id' => $st->user_id,
                    'name' => $st->user->name ?? 'غير معروف',
                    'grade_id' => $st->currentEnrollment->division->grade_id ?? null,
                    'division_id' => $st->currentEnrollment->division_id ?? null,
                ];
            })->values();
        }

        $savedTemplates = (\Illuminate\Support\Facades\Schema::hasTable('saved_report_templates') && !empty($allowedEntities))
            ? \App\Models\SavedReportTemplate::where('user_id', auth()->id())
                ->whereIn('entity', $allowedEntities)
                ->latest()
                ->get(['id', 'name', 'entity', 'config', 'created_at'])
            : collect();

        return Inertia::render('Reports/CustomBuilder', [
            'teachersList'    => $teachers,
            'studentsList'    => $students,
            'employeesList'   => $employees,
            'supervisorsList' => $supervisors,
            'gradesList'      => $grades,
            'savedTemplates'  => $savedTemplates,
            'allowedEntities' => $allowedEntities,
        ]);
    }

    public function generateCustomReport(Request $request)
    {
        $validated = $request->validate([
            'entity' => 'required|in:teachers,students,supervisors,employees',
            'fields' => 'required|array',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'filters' => 'nullable|array',
            'filters.*.field' => 'required|string',
            'filters.*.operator' => 'nullable|string',
            'filters.*.value' => 'nullable',
            'filters.*.logic' => 'nullable|in:and,or',
        ]);

        $allowedEntities = ReportCenterPermissions::allowedCustomEntitiesFor(auth()->user());
        if (!in_array($validated['entity'], $allowedEntities, true)) {
            abort(403, 'لا تملك صلاحية استخراج تقارير مخصصة لهذا الكيان.');
        }

        $branchId = $this->resolveBranchId($request);
        $entity = $validated['entity'];
        $fields = $validated['fields'];
        $startDate = $validated['start_date'] ?? null;
        $endDate = $validated['end_date'] ?? null;
        $filters = $request->input('filters', []);

        $isExport = filter_var($request->input('is_export', false), FILTER_VALIDATE_BOOLEAN);
        $groupBy = $request->input('group_by');
        $page = $request->input('page', 1);

        $results = [];
        $paginationMeta = null;

        if (in_array($entity, ['teachers', 'supervisors', 'employees'])) {
            $query = \App\Models\Employee::with(['user', 'department'])
                ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)));
            
            $countsToLoad = [];
            
            $relationsMap = [
                'leaves' => 'leaves',
                'requests' => 'requests',
                'violations' => 'violations',
                'achievements' => 'achievements',
                'master_timetables' => 'masterTimetables',
                'substitute_coverages' => 'substituteCoverages',
                'lesson_preparations' => 'lessonPreparations',
                'meetings_total' => 'meetingParticipations',
            ];
            
            foreach ($fields as $field) {
                if (isset($relationsMap[$field])) {
                    $rel = $relationsMap[$field];
                    $countsToLoad[$rel] = function($q) use ($startDate, $endDate, $rel) {
                        $dateCol = 'created_at';
                        if ($rel === 'violations') $dateCol = 'violation_date';
                        if ($rel === 'achievements') $dateCol = 'achievement_date';
                        if ($rel === 'substituteCoverages') $dateCol = 'coverage_date';
                        if ($rel === 'lessonPreparations') $dateCol = 'preparation_date';
                        
                        if ($startDate) $q->where($dateCol, '>=', $startDate);
                        if ($endDate) $q->where($dateCol, '<=', $endDate);
                    };
                }
            }
            
            if (in_array('absences', $fields)) {
                $countsToLoad['attendances as absences_count'] = function($q) use ($startDate, $endDate) {
                    $q->where('status', 'absent');
                    if ($startDate) $q->where('date', '>=', $startDate);
                    if ($endDate) $q->where('date', '<=', $endDate);
                };
            }
            if (in_array('meetings_absent', $fields)) {
                $countsToLoad['meetingParticipations as meetings_absent_count'] = function($q) use ($startDate, $endDate) {
                    $q->where('attendance_status', 'absent');
                    $q->whereHas('meeting', function($mq) use ($startDate, $endDate) {
                        if ($startDate) $mq->where('date', '>=', $startDate);
                        if ($endDate) $mq->where('date', '<=', $endDate);
                    });
                };
            }
            
            if (!empty($countsToLoad)) {
                $query->withCount($countsToLoad);
            }

            if ($entity === 'teachers') {
                $query->whereHas('user.role', function($q) {
                    $q->where('name', 'like', '%معلم%')->orWhere('name', 'like', '%مدرس%');
                });
            } elseif ($entity === 'supervisors') {
                $query->whereHas('user.role', function($q) {
                    $q->where(fn($sq) => $sq->where('name', 'like', '%موجه%')->orWhere('name', 'like', '%مشرف%'));
                });
            } elseif ($entity === 'employees') {
                $query->whereHas('user.role', function($q) {
                    $q->where('name', 'not like', '%معلم%')
                      ->where('name', 'not like', '%مدرس%')
                      ->where('name', 'not like', '%موجه%')
                      ->where('name', 'not like', '%مشرف%');
                });
            }

            if (!empty($filters)) {
                $query->where(function($q) use ($filters) {
                    foreach ($filters as $index => $filter) {
                        if (empty($filter['value']) || empty($filter['field'])) continue;
                        $val = $filter['value'];
                        $operator = $filter['operator'] ?? '=';
                        $op = $operator === 'like' ? 'like' : $operator;
                        $dbVal = $op === 'like' ? "%{$val}%" : $val;
                        
                        $isOr = $index > 0 && isset($filter['logic']) && $filter['logic'] === 'or';

                        if ($filter['field'] === 'name') {
                            $method = $isOr ? 'orWhereHas' : 'whereHas';
                            $q->$method('user', function($uq) use ($op, $dbVal) {
                                $uq->where('name', $op, $dbVal);
                            });
                        } elseif ($filter['field'] === 'department') {
                            $method = $isOr ? 'orWhereHas' : 'whereHas';
                            $q->$method('department', function($dq) use ($op, $dbVal) {
                                $dq->where('name', $op, $dbVal);
                            });
                        } elseif ($filter['field'] === 'created_at') {
                            $method = $isOr ? 'orWhereDate' : 'whereDate';
                            $q->$method('created_at', $op, $dbVal);
                        } else {
                            $relMap = [
                                'leaves' => 'leaves',
                                'requests' => 'requests',
                                'violations' => 'violations',
                                'achievements' => 'achievements',
                                'master_timetables' => 'masterTimetables',
                                'meetings_total' => 'meetingParticipations',
                            ];
                            
                            if (isset($relMap[$filter['field']])) {
                                $method = $isOr ? 'orHas' : 'has';
                                $q->$method($relMap[$filter['field']], $op, (int)$dbVal);
                            }
                        }
                    }
                });
            }
            
            if ($isExport) {
                $employees = $query->get();
            } else {
                $paginator = $query->paginate(50, ['*'], 'page', $page);
                $employees = $paginator->items();
                $paginationMeta = [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage()
                ];
            }
            
            $appraisalAverages = collect();
            if (in_array('appraisal', $fields) && count($employees) > 0) {
                $empIds = collect($employees)->pluck('id')->all();
                $appraisalAverages = \App\Models\EmployeeAppraisal::whereIn('employee_id', $empIds)
                    ->whereNotNull('final_score')
                    ->selectRaw('employee_id, ROUND(AVG(final_score), 1) as avg_score')
                    ->groupBy('employee_id')
                    ->pluck('avg_score', 'employee_id');
            }

            foreach ($employees as $emp) {
                $row = [];
                foreach ($fields as $field) {
                    if ($field === 'name') $row['الاسم'] = $emp->user->name ?? 'غير محدد';
                    elseif ($field === 'department') $row['القسم'] = $emp->department->name ?? 'غير محدد';
                    elseif ($field === 'absences') $row['إجمالي الغياب'] = $emp->absences_count ?? 0;
                    elseif ($field === 'appraisal') {
                        $avg = $appraisalAverages->get($emp->id);
                        $row['نتيجة التقييم'] = $avg !== null ? ($avg . '%') : 'لا يوجد تقييم';
                    }
                    elseif ($field === 'leaves') $row['إجمالي الإجازات'] = $emp->leaves_count ?? 0;
                    elseif ($field === 'requests') $row['الطلبات الإدارية'] = $emp->requests_count ?? 0;
                    elseif ($field === 'violations') $row['إجمالي المخالفات'] = $emp->violations_count ?? 0;
                    elseif ($field === 'achievements') $row['إجمالي الإنجازات'] = $emp->achievements_count ?? 0;
                    elseif ($field === 'master_timetables') $row['إجمالي الحصص (النصاب)'] = $emp->master_timetables_count ?? 0;
                    elseif ($field === 'substitute_coverages') $row['إجمالي حصص الاحتياط'] = $emp->substitute_coverages_count ?? 0;
                    elseif ($field === 'lesson_preparations') $row['التحضيرات المرفوعة'] = $emp->lesson_preparations_count ?? 0;
                    elseif ($field === 'meetings_total') $row['إجمالي الاجتماعات المطلوبة'] = $emp->meeting_participations_count ?? 0;
                    elseif ($field === 'meetings_absent') $row['الاجتماعات التي غاب عنها'] = $emp->meetings_absent_count ?? 0;
                    elseif ($field === 'created_at') $row['تاريخ التعيين'] = $emp->created_at ? $emp->created_at->format('Y-m-d') : 'غير متوفر';
                }
                $results[] = $row;
            }
            
        } elseif ($entity === 'students') {
            $query = \App\Models\Student::with(['user', 'currentEnrollment.division.grade', 'medicalRecord'])
                ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)));
            
            $countsToLoad = [];
            
            $relationsMap = [
                'clinic_visits' => ['clinicVisits', 'visited_at'],
                'parent_summons' => ['parentSummons', 'summon_date'],
                'parent_visits' => ['parentVisits', 'visit_date'],
                'student_violations' => ['violations', 'violation_date'],
                'student_pledges' => ['pledges', 'date'],
                'monthly_grades' => ['monthlyGrades', 'created_at'],
                'semester_results' => ['semesterResults', 'created_at'],
                'gamification_achievements' => ['achievements', 'date_awarded'],
            ];
            
            foreach ($fields as $field) {
                if (isset($relationsMap[$field])) {
                    $rel = $relationsMap[$field][0];
                    $dateCol = $relationsMap[$field][1];
                    $countsToLoad[$rel] = function($q) use ($startDate, $endDate, $dateCol) {
                        if ($startDate) $q->where($dateCol, '>=', $startDate);
                        if ($endDate) $q->where($dateCol, '<=', $endDate);
                    };
                }
            }
            
            if (in_array('absences', $fields)) {
                $countsToLoad['attendanceLogs as absences_count'] = function($q) use ($startDate, $endDate) {
                    $q->where('status', 'absent');
                    if ($startDate) $q->where('attendance_date', '>=', $startDate);
                    if ($endDate) $q->where('attendance_date', '<=', $endDate);
                };
            }
            if (in_array('gamification_points', $fields)) {
                $query->withSum(['achievements as total_points' => function($q) use ($startDate, $endDate) {
                    if ($startDate) $q->where('date_awarded', '>=', $startDate);
                    if ($endDate) $q->where('date_awarded', '<=', $endDate);
                }], 'points');
            }
            
            if (!empty($countsToLoad)) {
                $query->withCount($countsToLoad);
            }

            if (!empty($filters)) {
                $query->where(function($q) use ($filters) {
                    foreach ($filters as $index => $filter) {
                        if (empty($filter['value']) || empty($filter['field'])) continue;
                        $val = $filter['value'];
                        $operator = $filter['operator'] ?? '=';
                        $op = $operator === 'like' ? 'like' : $operator;
                        $dbVal = $op === 'like' ? "%{$val}%" : $val;
                        
                        $isOr = $index > 0 && isset($filter['logic']) && $filter['logic'] === 'or';

                        if ($filter['field'] === 'name') {
                            $method = $isOr ? 'orWhereHas' : 'whereHas';
                            $q->$method('user', function($uq) use ($val, $op, $dbVal) {
                                if (is_array($val)) {
                                    $uq->whereIn('name', $val);
                                } else {
                                    $uq->where('name', $op, $dbVal);
                                }
                            });
                        } elseif ($filter['field'] === 'division_id') {
                            $method = $isOr ? 'orWhereHas' : 'whereHas';
                            $q->$method('currentEnrollment', function($eq) use ($val, $op, $dbVal) {
                                if (is_array($val)) {
                                    $eq->whereIn('division_id', $val);
                                } else {
                                    $eq->where('division_id', $op, $dbVal);
                                }
                            });
                        } elseif ($filter['field'] === 'grade_id') {
                            $method = $isOr ? 'orWhereHas' : 'whereHas';
                            $q->$method('currentEnrollment.division', function($dq) use ($val, $op, $dbVal) {
                                if (is_array($val)) {
                                    $dq->whereIn('grade_id', $val);
                                } else {
                                    $dq->where('grade_id', $op, $dbVal);
                                }
                            });
                        } elseif ($filter['field'] === 'created_at') {
                            $method = $isOr ? 'orWhereDate' : 'whereDate';
                            $q->$method('created_at', $op, $dbVal);
                        } else {
                            $filterMap = [
                                'clinic_visits' => 'clinicVisits',
                                'parent_summons' => 'parentSummons',
                                'parent_visits' => 'parentVisits',
                                'student_violations' => 'violations',
                                'student_pledges' => 'pledges',
                                'monthly_grades' => 'monthlyGrades',
                                'semester_results' => 'semesterResults',
                                'gamification_achievements' => 'achievements',
                            ];
                            if (isset($filterMap[$filter['field']])) {
                                $method = $isOr ? 'orHas' : 'has';
                                $q->$method($filterMap[$filter['field']], $op, (int)$dbVal);
                            }
                        }
                    }
                });
            }
            
            if ($isExport) {
                $students = $query->get();
            } else {
                $paginator = $query->paginate(50, ['*'], 'page', $page);
                $students = $paginator->items();
                $paginationMeta = [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage()
                ];
            }
            
            foreach ($students as $student) {
                $row = [];
                foreach ($fields as $field) {
                    if ($field === 'name') $row['الاسم'] = $student->user->name ?? 'غير محدد';
                    elseif ($field === 'grade') $row['الصف'] = $student->currentEnrollment->division->grade->name ?? 'غير محدد';
                    elseif ($field === 'absences') $row['إجمالي الغياب'] = $student->absences_count ?? 0;
                    elseif ($field === 'clinic_visits') $row['إجمالي زيارات العيادة'] = $student->clinic_visits_count ?? 0;
                    elseif ($field === 'medical_record') $row['حالة الملف الطبي'] = $student->medicalRecord ? 'مكتمل' : 'غير متوفر';
                    elseif ($field === 'parent_summons') $row['إجمالي الاستدعاءات'] = $student->parent_summons_count ?? 0;
                    elseif ($field === 'parent_visits') $row['إجمالي الزيارات (ولي الأمر)'] = $student->parent_visits_count ?? 0;
                    elseif ($field === 'student_violations') $row['إجمالي المخالفات'] = $student->student_violations_count ?? 0;
                    elseif ($field === 'student_pledges') $row['إجمالي التعهدات'] = $student->student_pledges_count ?? 0;
                    elseif ($field === 'monthly_grades') $row['إجمالي السجلات الشهرية'] = $student->monthly_grades_count ?? 0;
                    elseif ($field === 'semester_results') $row['إجمالي نتائج الفصول'] = $student->semester_results_count ?? 0;
                    elseif ($field === 'gamification_achievements') $row['الأوسمة والإنجازات'] = $student->gamification_achievements_count ?? 0;
                    elseif ($field === 'gamification_points') $row['إجمالي نقاط التحفيز'] = $student->total_points ?? 0;
                    elseif ($field === 'created_at') $row['تاريخ التسجيل'] = $student->created_at ? $student->created_at->format('Y-m-d') : 'غير متوفر';
                }
                $results[] = $row;
            }
        }
        
        if ($groupBy && count($results) > 0) {
            $grouped = [];
            $groupByLabel = $this->getFieldLabel($groupBy, $entity);
            
            foreach ($results as $row) {
                $groupVal = $row[$groupByLabel] ?? 'غير محدد';
                if (!isset($grouped[$groupVal])) {
                    $grouped[$groupVal] = [];
                    foreach ($fields as $f) {
                        $label = $this->getFieldLabel($f, $entity);
                        if ($label === $groupByLabel) {
                            $grouped[$groupVal][$label] = $groupVal;
                        } elseif (is_numeric($row[$label])) {
                            $grouped[$groupVal][$label] = 0;
                        } else {
                            $grouped[$groupVal][$label] = '-';
                        }
                    }
                }
                foreach ($fields as $f) {
                    $label = $this->getFieldLabel($f, $entity);
                    if (is_numeric($row[$label])) {
                        $grouped[$groupVal][$label] += $row[$label];
                    }
                }
            }
            $results = array_values($grouped);
            $paginationMeta = null;
        }

        return response()->json([
            'data' => $results,
            'meta' => $paginationMeta
        ]);
    }

    /**
     * Server-side native PDF export for CustomBuilder via UnifiedReportPdfService (replaces html2pdf.js canvas screenshots).
     */
    public function downloadCustomReportPdf(Request $request)
    {
        $request->merge(['is_export' => true]);
        $jsonResp = $this->generateCustomReport($request);
        $payload = $jsonResp->getData(true);
        $rows = $payload['data'] ?? [];
        $columns = !empty($rows) ? array_keys($rows[0]) : [];

        $title = $request->input('title', 'تقرير مخصص');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $summary = [
            ['label' => 'إجمالي السجلات', 'value' => count($rows)],
            ['label' => 'عدد الأعمدة', 'value' => count($columns)],
            ['label' => 'تاريخ الإصدار', 'value' => now()->format('Y-m-d')],
        ];

        return \App\Services\Pdf\UnifiedReportPdfService::download(
            'pdf.custom.report',
            [
                'title'     => $title,
                'rows'      => $rows,
                'columns'   => $columns,
                'summary'   => $summary,
                'startDate' => $startDate,
                'endDate'   => $endDate,
                'branchId'  => $this->resolveBranchId($request),
            ],
            'custom_report_' . now()->format('Ymd_His') . '.pdf',
            $request,
            ['orientation' => $request->input('orientation', 'landscape')]
        );
    }

    public function storeSavedTemplate(Request $request)
    {
        $validated = $request->validate([
            'name'   => 'required|string|max:255',
            'entity' => 'required|in:teachers,students,supervisors,employees',
            'config' => 'required|array',
        ]);

        $allowedEntities = ReportCenterPermissions::allowedCustomEntitiesFor(auth()->user());
        if (!in_array($validated['entity'], $allowedEntities, true)) {
            abort(403, 'لا تملك صلاحية حفظ قالب لهذا الكيان.');
        }

        $template = \App\Models\SavedReportTemplate::create([
            'user_id'   => auth()->id(),
            'branch_id' => $this->resolveBranchId($request),
            'name'      => $validated['name'],
            'entity'    => $validated['entity'],
            'config'    => $validated['config'],
        ]);

        return response()->json(['success' => true, 'template' => $template]);
    }

    public function deleteSavedTemplate(\App\Models\SavedReportTemplate $template)
    {
        if ($template->user_id !== auth()->id()) {
            abort(403);
        }
        $template->delete();

        return response()->json(['success' => true]);
    }

    private function getFieldLabel($field, $entity) {
        $labels = [
            'name' => 'الاسم',
            'department' => 'القسم',
            'grade' => 'الصف',
            'absences' => 'إجمالي الغياب',
            'appraisal' => 'نتيجة التقييم',
            'leaves' => 'إجمالي الإجازات',
            'requests' => 'الطلبات الإدارية',
            'violations' => 'إجمالي المخالفات',
            'achievements' => 'إجمالي الإنجازات',
            'master_timetables' => 'إجمالي الحصص (النصاب)',
            'substitute_coverages' => 'إجمالي حصص الاحتياط',
            'lesson_preparations' => 'التحضيرات المرفوعة',
            'meetings_total' => 'إجمالي الاجتماعات المطلوبة',
            'meetings_absent' => 'الاجتماعات التي غاب عنها',
            'clinic_visits' => 'إجمالي زيارات العيادة',
            'medical_record' => 'حالة الملف الطبي',
            'parent_summons' => 'إجمالي الاستدعاءات',
            'parent_visits' => 'إجمالي الزيارات (ولي الأمر)',
            'student_violations' => 'إجمالي المخالفات',
            'student_pledges' => 'إجمالي التعهدات',
            'monthly_grades' => 'إجمالي السجلات الشهرية',
            'semester_results' => 'إجمالي نتائج الفصول',
            'gamification_achievements' => 'الأوسمة والإنجازات',
            'gamification_points' => 'إجمالي نقاط التحفيز',
            'created_at' => $entity === 'students' ? 'تاريخ التسجيل' : 'تاريخ التعيين'
        ];
        return $labels[$field] ?? $field;
    }
}
