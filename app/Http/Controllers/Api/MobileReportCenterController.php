<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Admin\ReportCenterController;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AdministrativeRequest;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\ClassAttendance;
use App\Models\ClassCoverage;
use App\Models\ClassroomVisit;
use App\Models\ClinicVisit;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\EmployeeAchievement;
use App\Models\EmployeeAppraisal;
use App\Models\EmployeeLeave;
use App\Models\EmployeeViolation;
use App\Models\ExamSchedule;
use App\Models\FollowupBook;
use App\Models\Grade;
use App\Models\LessonPreparation;
use App\Models\Meeting;
use App\Models\MonthlyGrade;
use App\Models\ParentSummon;
use App\Models\ParentVisit;
use App\Models\SavedReportTemplate;
use App\Models\Semester;
use App\Models\SemesterResult;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\StudentPledge;
use App\Models\StudyPlan;
use App\Models\TransportSubscription;
use App\Models\TransportTrip;
use App\Models\User;
use App\Services\Pdf\UnifiedReportPdfService;
use App\Services\ReportDesignService;
use App\Support\ReportCenterPermissions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class MobileReportCenterController extends Controller
{
    private function isGlobal($user): bool
    {
        return $user && ($user->isChairman() || $user->isSystemAdmin());
    }

    private function canAccessCenter($user): bool
    {
        if (!$user) {
            return false;
        }
        if ($this->isGlobal($user)) {
            return true;
        }
        return collect(ReportCenterPermissions::anyCenterAccessPermissions())
            ->contains(fn (string $perm) => $user->hasPermission($perm));
    }

    private function hasAnyPerm($user, string $permission): bool
    {
        if (!$user) {
            return false;
        }
        if ($this->isGlobal($user)) {
            return true;
        }
        $parts = array_filter(array_map('trim', explode('|', $permission)));
        foreach ($parts as $perm) {
            if ($user->hasPermission($perm)) {
                return true;
            }
        }
        return false;
    }

    private function resolveBranchId(Request $request, $user): ?int
    {
        if ($this->isGlobal($user) && $request->filled('branch_id')) {
            return (int) $request->input('branch_id');
        }
        return $user?->branch_id ? (int) $user->branch_id : null;
    }

    /**
     * Full Report Center Registry — mirrored from resources/js/Pages/Reports/Center.jsx.
     */
    private function reportCatalog(): array
    {
        return [
            [
                'key' => 'hr',
                'title' => 'تقارير شؤون الموظفين والـ HR',
                'permission' => ReportCenterPermissions::CAT_HR,
                'color' => '#2E4D16',
                'icon' => 'users',
                'reports' => [
                    ['key' => 'teacher_absences', 'name' => 'تقرير غياب المعلمين', 'description' => 'سجلات الحضور والانصراف والغياب اليومي والتراكمي للمعلمين', 'icon' => 'clock', 'filters' => ['date_range']],
                    ['key' => 'employee_appraisals', 'name' => 'كشف تقييمات الموظفين', 'description' => 'استعراض تفصيلي لدرجات التقييم الإداري للموظفين', 'icon' => 'file_text', 'filters' => ['date_range']],
                    ['key' => 'employee_leaves', 'name' => 'تقارير إجازات الموظفين', 'description' => 'الإجازات المعتمدة (مرضي، اعتيادي، اضطراري) وحالتها', 'icon' => 'calendar', 'filters' => ['date_range']],
                    ['key' => 'administrative_requests', 'name' => 'تقرير الطلبات الإدارية', 'description' => 'سجل طلبات الاستئذان والسلف والشهادات وحالات الموافقة', 'icon' => 'clipboard', 'filters' => ['date_range']],
                    ['key' => 'employee_violations', 'name' => 'سجل مخالفات الموظفين', 'description' => 'حالات لفت النظر والتنبيهات والإنذارات الموجهة للكادر', 'icon' => 'alert', 'filters' => ['date_range']],
                    ['key' => 'employee_achievements', 'name' => 'سجل إنجازات الموظفين', 'description' => 'الدورات التدريبية وشهادات الشكر والتميز المهني', 'icon' => 'trophy', 'filters' => ['date_range']],
                ],
            ],
            [
                'key' => 'supervision',
                'title' => 'تقارير الإشراف الأكاديمي',
                'permission' => ReportCenterPermissions::CAT_SUPERVISION,
                'color' => '#1D4ED8',
                'icon' => 'book',
                'reports' => [
                    ['key' => 'followup_books', 'name' => 'تقرير رفع دفاتر المتابعة', 'description' => 'متابعة التزام المعلمين برفع دفاتر المتابعة اليومية', 'icon' => 'clipboard', 'filters' => ['date_range']],
                    ['key' => 'lesson_preparations', 'name' => 'تقرير انضباط دفاتر التحضير', 'description' => 'متابعة إعداد ونشر دفاتر التحضير الأسبوعية للمعلمين', 'icon' => 'book', 'filters' => ['date_range']],
                    ['key' => 'study_plans', 'name' => 'تقارير الخطط الدراسية', 'description' => 'الخطط الفصلية والأسبوعية المرفوعة من المعلمين وحالتها', 'icon' => 'map', 'filters' => ['date_range']],
                    ['key' => 'classroom_visits', 'name' => 'الزيارات الصفية الأكاديمية', 'description' => 'سجلات الزيارات الصفية للموجهين وتقييم الأداء', 'icon' => 'eye', 'filters' => ['date_range']],
                    ['key' => 'peer_visits_summary', 'name' => 'ملخص الزيارات الصفية التبادلية', 'description' => 'ملخص الزيارات التبادلية بين المعلمين والموجهين', 'icon' => 'swap', 'filters' => ['date_range']],
                    ['key' => 'teacher_evaluations', 'name' => 'تقرير رفع تقييم المعلمين', 'description' => 'متابعة التزام المشرفين برصد تقييمات المعلمين', 'icon' => 'check_square', 'filters' => ['date_range']],
                ],
            ],
            [
                'key' => 'students_attendance',
                'title' => 'تقارير الطلاب والحضور المدرسي',
                'permission' => ReportCenterPermissions::CAT_STUDENTS_ATTENDANCE,
                'color' => '#059669',
                'icon' => 'school',
                'reports' => [
                    ['key' => 'student_daily_absences', 'name' => 'تقرير غياب الطلاب اليومي', 'description' => 'سجلات الحضور والغياب اليومي للطلاب حسب الصف والشعبة', 'icon' => 'alert', 'filters' => ['date_range', 'grade', 'division']],
                    ['key' => 'student_class_absences', 'name' => 'تقرير الغياب بالحصص', 'description' => 'تفصيل غياب الطلاب لكل حصة دراسية', 'icon' => 'file_text', 'filters' => ['date_range', 'grade', 'division']],
                    ['key' => 'student_weekly_absences', 'name' => 'كشف الغياب الأسبوعي للطلاب', 'description' => 'ملخص حضور وغياب الطلاب خلال آخر أسبوع/فترة', 'icon' => 'calendar', 'filters' => ['date_range', 'grade', 'division']],
                    ['key' => 'student_evaluations', 'name' => 'تقرير رفع تقييم الطلاب', 'description' => 'متابعة رصد تقييمات الطلاب حسب الصف والشعبة', 'icon' => 'star', 'filters' => ['date_range', 'grade', 'division']],
                ],
            ],
            [
                'key' => 'clinic',
                'title' => 'تقارير العيادة المدرسية',
                'permission' => ReportCenterPermissions::CAT_CLINIC,
                'color' => '#BE123C',
                'icon' => 'clinic',
                'reports' => [
                    ['key' => 'clinic_visits', 'name' => 'سجلات وزيارات العيادة المدرسية', 'description' => 'الحالات المرضية والإسعافات الأولية ومتابعة الطلاب', 'icon' => 'clinic', 'filters' => ['date_range']],
                ],
            ],
            [
                'key' => 'guidance',
                'title' => 'تقارير التوجيه والإرشاد الطلابي',
                'permission' => ReportCenterPermissions::CAT_GUIDANCE,
                'color' => '#B45309',
                'icon' => 'scale',
                'reports' => [
                    ['key' => 'parent_summons', 'name' => 'كشف استدعاء أولياء الأمور', 'description' => 'الاستدعاءات الرسمية لأولياء الأمور وأسبابها وحالتها', 'icon' => 'megaphone', 'filters' => ['date_range']],
                    ['key' => 'parent_visits', 'name' => 'سجل زيارات أولياء الأمور', 'description' => 'توثيق حضور أولياء الأمور للمدرسة وتوصيات اللقاء', 'icon' => 'user_check', 'filters' => ['date_range']],
                    ['key' => 'student_pledges', 'name' => 'كشف تعهدات الطلاب السلوكية', 'description' => 'التعهدات السلوكية وحالة توقيع الطلاب وأولياء الأمور', 'icon' => 'shield', 'filters' => ['date_range']],
                ],
            ],
            [
                'key' => 'exams_grades',
                'title' => 'تقارير الاختبارات والنتائج',
                'permission' => ReportCenterPermissions::CAT_EXAMS_GRADES,
                'color' => '#4338CA',
                'icon' => 'award',
                'reports' => [
                    ['key' => 'monthly_grades', 'name' => 'تقرير الدرجات الشهرية', 'description' => 'ملخص درجات الطلاب خلال الفترات الشهرية', 'icon' => 'chart', 'filters' => ['grade', 'division']],
                    ['key' => 'semester_results', 'name' => 'كشف العلامات المجمع الفصلي', 'description' => 'نتائج الطلاب الفصلية والنسب المئوية والترتيب', 'icon' => 'file_text', 'filters' => ['grade', 'division']],
                    ['key' => 'certificates_summary', 'name' => 'إصدار الشهادات وتحليل النتائج', 'description' => 'ملخص الشهادات ونسب النجاح والتفوق للشعب', 'icon' => 'award', 'filters' => ['grade', 'division']],
                    ['key' => 'exam_schedules', 'name' => 'جداول الاختبارات وتوزيع اللجان', 'description' => 'قائمة جداول الاختبارات المعتمدة وحالتها', 'icon' => 'clipboard', 'filters' => []],
                ],
            ],
            [
                'key' => 'timetable_coverage',
                'title' => 'تقارير الجدول والاحتياط',
                'permission' => ReportCenterPermissions::CAT_TIMETABLE_COVERAGE,
                'color' => '#334155',
                'icon' => 'table',
                'reports' => [
                    ['key' => 'master_timetable', 'name' => 'الجدول المدرسي العام ونصاب المعلمين', 'description' => 'إجمالي نصاب كل معلم من الحصص الدراسية', 'icon' => 'table', 'filters' => []],
                    ['key' => 'class_coverages', 'name' => 'حصص الانتظار والاحتياط', 'description' => 'المعلمون الذين غطوا حصص الاحتياط خلال الفترة', 'icon' => 'swap', 'filters' => ['date_range']],
                ],
            ],
            [
                'key' => 'meetings',
                'title' => 'تقارير الاجتماعات والمجالس',
                'permission' => ReportCenterPermissions::CAT_MEETINGS,
                'color' => '#0E7490',
                'icon' => 'users',
                'reports' => [
                    ['key' => 'meetings_report', 'name' => 'محاضر الاجتماعات والمجالس', 'description' => 'المجالس المدرسية، مواعيدها، وحالتها وقراراتها', 'icon' => 'users', 'filters' => ['date_range']],
                ],
            ],
            [
                'key' => 'finance',
                'title' => 'التقارير المالية والمحاسبية',
                'permission' => ReportCenterPermissions::CAT_FINANCE,
                'color' => '#047857',
                'icon' => 'wallet',
                'reports' => [
                    ['key' => 'finance_invoices_summary', 'name' => 'تقرير الفواتير والمتبقي على الطلاب', 'description' => 'إجمالي الفواتير والمسدّد والمتبقي حسب الطالب', 'icon' => 'wallet', 'filters' => ['grade', 'division']],
                    ['key' => 'finance_payments_report', 'name' => 'تقرير سندات التحصيل والمقبوضات', 'description' => 'سجل المدفوعات المرحّلة خلال الفترة المحددة', 'icon' => 'file_text', 'filters' => ['date_range']],
                    ['key' => 'finance_non_payers', 'name' => 'كشف غير المسددين والمتأخرات', 'description' => 'الطلاب ذوو الأرصدة المتبقية المستحقة للسداد', 'icon' => 'alert', 'filters' => ['grade', 'division']],
                ],
            ],
            [
                'key' => 'transport',
                'title' => 'تقارير النقل والمواصلات',
                'permission' => ReportCenterPermissions::CAT_TRANSPORT,
                'color' => '#0369A1',
                'icon' => 'bus',
                'reports' => [
                    ['key' => 'transport_subscribers', 'name' => 'تقرير المشتركين في النقل', 'description' => 'قائمة الطلاب المشتركين وخطوط السير والحافلات', 'icon' => 'bus', 'filters' => []],
                    ['key' => 'transport_trips', 'name' => 'تقرير رحلات الحافلات اليومية', 'description' => 'الرحلات المنفذة وحالاتها وأعداد الطلاب', 'icon' => 'calendar', 'filters' => ['date_range']],
                ],
            ],
        ];
    }

    private function findReportMeta(string $reportKey): ?array
    {
        foreach ($this->reportCatalog() as $cat) {
            foreach ($cat['reports'] as $rep) {
                if ($rep['key'] === $reportKey) {
                    return array_merge($rep, [
                        'category_key' => $cat['key'],
                        'category_title' => $cat['title'],
                        'permission' => $cat['permission'],
                    ]);
                }
            }
        }
        return null;
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();
        if (!$this->canAccessCenter($user)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية الوصول إلى مركز التقارير.'], 403);
        }

        $branchId = $this->resolveBranchId($request, $user);
        $isGlobal = $this->isGlobal($user);

        $canViewKpis = $isGlobal || $user->hasPermission(ReportCenterPermissions::VIEW_KPIS);
        $allowedCustomEntities = ReportCenterPermissions::allowedCustomEntitiesFor($user);
        $canUseCustomBuilder = ($isGlobal || $user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER))
            && !empty($allowedCustomEntities);
        $canManageDesign = $isGlobal || $user->hasPermission(ReportCenterPermissions::MANAGE_DESIGN);

        $academicYears = AcademicYear::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->select('id', 'name', 'is_active')
            ->orderByDesc('id')
            ->get();

        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->input('academic_year_id')
            : ($academicYears->firstWhere('is_active', true)?->id ?? $academicYears->first()?->id);

        $semesters = $selectedYearId
            ? Semester::where('academic_year_id', $selectedYearId)
                ->select('id', 'name', 'term_number', 'is_active')
                ->orderBy('term_number')
                ->get()
            : collect();

        $selectedSemesterId = $request->filled('semester_id')
            ? (int) $request->input('semester_id')
            : ($semesters->firstWhere('is_active', true)?->id ?? $semesters->first()?->id);

        $chartPeriod = $request->input('chart_period', '5days');
        $stats = null;
        $chartData = [];

        if ($canViewKpis) {
            $today = now()->toDateString();
            $totalStudents = Student::when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
                ->when($selectedYearId, fn ($q) => $q->whereHas('enrollments', fn ($eq) => $eq->where('academic_year_id', $selectedYearId)))
                ->count();
            $totalTeachers = Employee::when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))->count();
            $expectedFollowups = DivisionSubjectTeacher::whereHas('division', function ($q) use ($branchId, $selectedYearId) {
                if ($branchId) {
                    $q->where('branch_id', $branchId);
                }
                if ($selectedYearId) {
                    $q->where('academic_year_id', $selectedYearId);
                }
            })->when($selectedSemesterId, fn ($q) => $q->where('semester_id', $selectedSemesterId))->count();
            if ($expectedFollowups === 0) {
                $expectedFollowups = max($totalTeachers, 1);
            }

            $stats = [
                'student_absences_today' => AttendanceLog::whereDate('attendance_date', $today)
                    ->where('status', 'absent')
                    ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
                    ->count(),
                'total_students' => $totalStudents,
                'teacher_absences_today' => Attendance::whereDate('date', $today)
                    ->where('status', 'absent')
                    ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                    ->count(),
                'total_teachers' => $totalTeachers,
                'followup_books_today' => FollowupBook::whereDate('uploaded_at', $today)
                    ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                    ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                    ->count(),
                'expected_followups' => $expectedFollowups,
                'classroom_visits_this_week' => ClassroomVisit::whereBetween('visit_date', [now()->startOfWeek(), now()->endOfWeek()])
                    ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                    ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
                    ->count(),
                'expected_visits_per_week' => max((int) round($totalTeachers * 0.25), 1),
            ];

            $chartData = $this->generateChartData($chartPeriod, $branchId);
        }

        $categories = collect($this->reportCatalog())
            ->filter(fn ($cat) => $this->hasAnyPerm($user, $cat['permission']))
            ->values()
            ->all();

        $grades = Grade::with('divisions:id,name,grade_id')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->select('id', 'name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'capabilities' => [
                    'canViewKpis' => $canViewKpis,
                    'canUseCustomBuilder' => $canUseCustomBuilder,
                    'canManageDesign' => $canManageDesign,
                    'allowedCustomEntities' => $allowedCustomEntities,
                ],
                'userBranch' => $user->branch ? [
                    'id' => $user->branch->id,
                    'name' => $user->branch->name,
                ] : null,
                'academicYears' => $academicYears,
                'semesters' => $semesters,
                'grades' => $grades,
                'filters' => [
                    'academic_year_id' => $selectedYearId,
                    'semester_id' => $selectedSemesterId,
                    'chart_period' => $chartPeriod,
                ],
                'stats' => $stats,
                'chartData' => $chartData,
                'categories' => $categories,
            ],
        ]);
    }

    public function chart(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::VIEW_KPIS)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية عرض مؤشرات الأداء.'], 403);
        }

        $branchId = $this->resolveBranchId($request, $user);
        $period = $request->input('chart_period', '5days');

        return response()->json([
            'status' => 'success',
            'data' => [
                'chartData' => $this->generateChartData($period, $branchId),
            ],
        ]);
    }

    private function generateChartData(string $period, ?int $branchId): array
    {
        $daysCount = match ($period) {
            'week' => 7,
            'month' => 30,
            default => 5,
        };

        $startDate = now()->subDays($daysCount - 1)->format('Y-m-d');
        $endDate = now()->format('Y-m-d');

        $studentCounts = AttendanceLog::query()
            ->selectRaw('DATE(attendance_date) as day_key, COUNT(*) as total')
            ->whereBetween('attendance_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->where('status', 'absent')
            ->when($branchId, fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('branch_id', $branchId)))
            ->groupByRaw('DATE(attendance_date)')
            ->pluck('total', 'day_key');

        $teacherCounts = Attendance::query()
            ->selectRaw('DATE(date) as day_key, COUNT(*) as total')
            ->whereBetween('date', [$startDate, $endDate])
            ->where('status', 'absent')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->groupByRaw('DATE(date)')
            ->pluck('total', 'day_key');

        $result = [];
        for ($i = $daysCount - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $cDate = Carbon::parse($date)->locale('ar');
            $result[] = [
                'name' => $period === 'month' ? $cDate->isoFormat('D MMM') : $cDate->translatedFormat('l'),
                'date' => $date,
                'student_absences' => (int) ($studentCounts[$date] ?? 0),
                'teacher_absences' => (int) ($teacherCounts[$date] ?? 0),
            ];
        }

        return $result;
    }

    public function previewReport(Request $request, string $reportKey)
    {
        $user = $request->user();
        $meta = $this->findReportMeta($reportKey);
        if (!$meta) {
            return response()->json(['status' => 'error', 'message' => 'التقرير غير موجود.'], 404);
        }
        if (!$this->hasAnyPerm($user, $meta['permission'])) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية عرض هذا التقرير.'], 403);
        }

        $branchId = $this->resolveBranchId($request, $user);
        $report = $this->buildReportData($reportKey, $meta, $request, $branchId);

        return response()->json([
            'status' => 'success',
            'data' => $report,
        ]);
    }

    public function downloadReportPdf(Request $request, string $reportKey)
    {
        $user = $request->user();
        $meta = $this->findReportMeta($reportKey);
        if (!$meta) {
            return response()->json(['status' => 'error', 'message' => 'التقرير غير موجود.'], 404);
        }
        if (!$this->hasAnyPerm($user, $meta['permission'])) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية تصدير هذا التقرير.'], 403);
        }

        $branchId = $this->resolveBranchId($request, $user);
        $report = $this->buildReportData($reportKey, $meta, $request, $branchId, 500);

        $overrides = [
            'orientation' => $request->input('orientation', count($report['columns']) > 5 ? 'landscape' : 'portrait'),
        ];
        if ($request->filled('paperSize')) {
            $overrides['paperSize'] = $request->input('paperSize');
        }
        if ($request->filled('margins')) {
            $overrides['margins'] = $request->input('margins');
        }

        return UnifiedReportPdfService::download(
            'pdf.custom.report',
            [
                'title' => $report['title'],
                'subtitle' => $report['subtitle'],
                'rows' => $report['rows'],
                'columns' => $report['columns'],
                'summary' => $report['summary_kpis'],
                'startDate' => $request->input('start_date'),
                'endDate' => $request->input('end_date'),
                'branchId' => $branchId,
            ],
            $reportKey . '_' . now()->format('Ymd_His') . '.pdf',
            $request,
            $overrides
        );
    }

    public function signedUrl(Request $request, string $reportKey)
    {
        $user = $request->user();
        $meta = $this->findReportMeta($reportKey);
        if (!$meta) {
            return response()->json(['status' => 'error', 'message' => 'التقرير غير موجود.'], 404);
        }
        if (!$this->hasAnyPerm($user, $meta['permission'])) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية الوصول لهذا التقرير.'], 403);
        }

        $url = URL::temporarySignedRoute(
            'mobile.reports.signed-pdf',
            now()->addMinutes(5),
            [
                'reportKey' => $reportKey,
                'uid' => $user->id,
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'grade_id' => $request->input('grade_id'),
                'division_id' => $request->input('division_id'),
                'orientation' => $request->input('orientation', 'landscape'),
            ]
        );

        return response()->json([
            'status' => 'success',
            'data' => ['url' => $url],
        ]);
    }

    public function streamSignedPdf(Request $request, string $reportKey)
    {
        $user = User::find((int) $request->query('uid'));
        $meta = $this->findReportMeta($reportKey);
        if (!$user || !$meta || !$this->hasAnyPerm($user, $meta['permission'])) {
            abort(403);
        }

        $branchId = $user->branch_id ? (int) $user->branch_id : null;
        $report = $this->buildReportData($reportKey, $meta, $request, $branchId, 500);

        return UnifiedReportPdfService::download(
            'pdf.custom.report',
            [
                'title' => $report['title'],
                'subtitle' => $report['subtitle'],
                'rows' => $report['rows'],
                'columns' => $report['columns'],
                'summary' => $report['summary_kpis'],
                'startDate' => $request->query('start_date'),
                'endDate' => $request->query('end_date'),
                'branchId' => $branchId,
            ],
            $reportKey . '_' . now()->format('Ymd_His') . '.pdf',
            $request,
            ['orientation' => $request->query('orientation', 'landscape')]
        );
    }

    private function buildReportData(string $key, array $meta, Request $request, ?int $branchId, int $limit = 150): array
    {
        $start = $request->input('start_date');
        $end = $request->input('end_date');
        $gradeId = $request->filled('grade_id') ? (int) $request->input('grade_id') : null;
        $divisionId = $request->filled('division_id') ? (int) $request->input('division_id') : null;

        $applyDates = function ($q, string $col) use ($start, $end) {
            if ($start) {
                $q->whereDate($col, '>=', $start);
            }
            if ($end) {
                $q->whereDate($col, '<=', $end);
            }
            return $q;
        };

        $columns = [];
        $rows = [];
        $kpis = [];
        $subtitle = $meta['category_title'];

        try {
            switch ($key) {
                case 'teacher_absences':
                    $q = Attendance::with(['employee.user:id,name'])
                        ->whereIn('status', ['absent', 'late', 'excused'])
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $applyDates($q, 'date');
                    $items = $q->orderByDesc('date')->limit($limit)->get();
                    $columns = ['الموظف', 'التاريخ', 'الحالة', 'الحضور', 'الانصراف'];
                    $statusMap = ['absent' => 'غائب', 'late' => 'متأخر', 'excused' => 'بعذر', 'present' => 'حاضر'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الموظف' => $it->employee?->user?->name ?? '—',
                            'التاريخ' => $it->date ? Carbon::parse($it->date)->format('Y-m-d') : '—',
                            'الحالة' => $statusMap[$it->status] ?? $it->status,
                            'الحضور' => $it->check_in_time ? substr((string) $it->check_in_time, 0, 5) : '—',
                            'الانصراف' => $it->check_out_time ? substr((string) $it->check_out_time, 0, 5) : '—',
                        ];
                    }
                    $kpis = [
                        ['label' => 'إجمالي السجلات', 'value' => $items->count()],
                        ['label' => 'حالات الغياب', 'value' => $items->where('status', 'absent')->count()],
                        ['label' => 'حالات التأخر', 'value' => $items->where('status', 'late')->count()],
                    ];
                    break;

                case 'employee_appraisals':
                    $q = EmployeeAppraisal::with(['employee.user:id,name', 'evaluator:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('employee.user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'created_at');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الموظف', 'المقيّم', 'الدرجة النهائية', 'التاريخ'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الموظف' => $it->employee?->user?->name ?? '—',
                            'المقيّم' => $it->evaluator?->name ?? '—',
                            'الدرجة النهائية' => $it->total_score ?? $it->final_score ?? '—',
                            'التاريخ' => optional($it->created_at)->format('Y-m-d') ?? '—',
                        ];
                    }
                    $avg = round((float) $items->avg(fn ($i) => (float) ($i->total_score ?? $i->final_score ?? 0)), 1);
                    $kpis = [
                        ['label' => 'عدد التقييمات', 'value' => $items->count()],
                        ['label' => 'متوسط التقييم', 'value' => $avg],
                    ];
                    break;

                case 'employee_leaves':
                    $q = EmployeeLeave::with(['user:id,name', 'leaveType:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'start_date');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الموظف', 'نوع الإجازة', 'من تاريخ', 'إلى تاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الموظف' => $it->user?->name ?? '—',
                            'نوع الإجازة' => $it->leaveType?->name ?? 'إجازة',
                            'من تاريخ' => $it->start_date ? Carbon::parse($it->start_date)->format('Y-m-d') : '—',
                            'إلى تاريخ' => $it->end_date ? Carbon::parse($it->end_date)->format('Y-m-d') : '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [
                        ['label' => 'إجمالي الإجازات', 'value' => $items->count()],
                        ['label' => 'المعتمدة', 'value' => $items->where('status', 'approved')->count()],
                        ['label' => 'قيد الانتظار', 'value' => $items->where('status', 'pending')->count()],
                    ];
                    break;

                case 'administrative_requests':
                    $q = AdministrativeRequest::with(['user:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'created_at');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الموظف', 'النوع', 'العنوان', 'التاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الموظف' => $it->user?->name ?? '—',
                            'النوع' => $it->type ?? '—',
                            'العنوان' => $it->title ?? $it->reason ?? '—',
                            'التاريخ' => optional($it->created_at)->format('Y-m-d') ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [
                        ['label' => 'إجمالي الطلبات', 'value' => $items->count()],
                        ['label' => 'معتمدة', 'value' => $items->where('status', 'approved')->count()],
                        ['label' => 'قيد المراجعة', 'value' => $items->where('status', 'pending')->count()],
                    ];
                    break;

                case 'employee_violations':
                    $q = EmployeeViolation::with(['user:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'violation_date');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الموظف', 'التاريخ', 'الإجراء / الوصف', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الموظف' => $it->user?->name ?? '—',
                            'التاريخ' => $it->violation_date ? Carbon::parse($it->violation_date)->format('Y-m-d') : '—',
                            'الإجراء / الوصف' => $it->description ?? $it->action_taken ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي المخالفات', 'value' => $items->count()]];
                    break;

                case 'employee_achievements':
                    $q = EmployeeAchievement::with(['user:id,name', 'achievementType:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'achievement_date');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الموظف', 'نوع الإنجاز', 'التاريخ', 'العنوان'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الموظف' => $it->user?->name ?? '—',
                            'نوع الإنجاز' => $it->achievementType?->name ?? '—',
                            'التاريخ' => $it->achievement_date ? Carbon::parse($it->achievement_date)->format('Y-m-d') : '—',
                            'العنوان' => $it->title ?? $it->notes ?? '—',
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الإنجازات', 'value' => $items->count()]];
                    break;

                case 'followup_books':
                    $q = FollowupBook::with(['teacher:id,name', 'subject:id,name', 'division.grade:id,name'])
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $applyDates($q, 'uploaded_at');
                    $items = $q->latest('uploaded_at')->limit($limit)->get();
                    $columns = ['المعلم', 'المادة', 'الصف/الشعبة', 'تاريخ الرفع', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعلم' => $it->teacher?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'الصف/الشعبة' => trim(($it->division?->grade?->name ?? '') . ' ' . ($it->division?->name ?? '')) ?: '—',
                            'تاريخ الرفع' => $it->uploaded_at ? Carbon::parse($it->uploaded_at)->format('Y-m-d') : '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الدفاتر', 'value' => $items->count()]];
                    break;

                case 'lesson_preparations':
                    $q = LessonPreparation::with(['teacher:id,name', 'subject:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('teacher', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'created_at');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['المعلم', 'المادة', 'عنوان الدرس', 'التاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعلم' => $it->teacher?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'عنوان الدرس' => $it->lesson_title ?? $it->title ?? '—',
                            'التاريخ' => optional($it->created_at)->format('Y-m-d') ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي التحضيرات', 'value' => $items->count()]];
                    break;

                case 'study_plans':
                    $q = StudyPlan::with(['teacher:id,name', 'subject:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('teacher', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'created_at');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['المعلم', 'المادة', 'العنوان', 'التاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعلم' => $it->teacher?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'العنوان' => $it->title ?? '—',
                            'التاريخ' => optional($it->created_at)->format('Y-m-d') ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الخطط', 'value' => $items->count()]];
                    break;

                case 'classroom_visits':
                case 'peer_visits_summary':
                    $q = ClassroomVisit::with(['teacher:id,name', 'supervisor:id,name', 'subject:id,name'])
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    if ($key === 'peer_visits_summary' && Schema::hasColumn('classroom_visits', 'visit_type')) {
                        $q->where('visit_type', 'peer');
                    }
                    $applyDates($q, 'visit_date');
                    $items = $q->orderByDesc('visit_date')->limit($limit)->get();
                    $columns = ['المعلم', 'المشرف/الزائر', 'المادة', 'تاريخ الزيارة', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعلم' => $it->teacher?->name ?? '—',
                            'المشرف/الزائر' => $it->supervisor?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'تاريخ الزيارة' => $it->visit_date ? Carbon::parse($it->visit_date)->format('Y-m-d') : '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'عدد الزيارات', 'value' => $items->count()]];
                    break;

                case 'teacher_evaluations':
                case 'student_evaluations':
                    $isStudent = $key === 'student_evaluations';
                    $q = \Illuminate\Support\Facades\DB::table('evaluations')
                        ->when($start, fn ($x) => $x->whereDate('created_at', '>=', $start))
                        ->when($end, fn ($x) => $x->whereDate('created_at', '<=', $end))
                        ->when(Schema::hasColumn('evaluations', 'type'), fn ($x) => $x->where('type', $isStudent ? 'student' : 'teacher'));
                    $items = $q->orderByDesc('id')->limit($limit)->get();
                    $columns = ['المعرف', 'الدرجة', 'التاريخ', 'ملاحظات'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعرف' => '#' . $it->id,
                            'الدرجة' => $it->total_score ?? $it->score ?? '—',
                            'التاريخ' => isset($it->created_at) ? substr((string) $it->created_at, 0, 10) : '—',
                            'ملاحظات' => $it->notes ?? '—',
                        ];
                    }
                    $kpis = [['label' => 'إجمالي التقييمات', 'value' => $items->count()]];
                    break;

                case 'student_daily_absences':
                case 'student_weekly_absences':
                    $q = AttendanceLog::with(['user:id,name'])
                        ->whereIn('status', ['absent', 'late', 'excused'])
                        ->when($branchId, fn ($x) => $x->whereHas('user', fn ($u) => $u->where('branch_id', $branchId)));
                    if ($key === 'student_weekly_absences' && !$start && !$end) {
                        $q->whereDate('attendance_date', '>=', now()->subDays(6)->toDateString());
                    } else {
                        $applyDates($q, 'attendance_date');
                    }
                    $items = $q->orderByDesc('attendance_date')->limit($limit)->get();
                    $columns = ['الطالب', 'التاريخ', 'الحالة'];
                    $statusMap = ['absent' => 'غائب', 'late' => 'متأخر', 'excused' => 'بعذر'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->user?->name ?? '—',
                            'التاريخ' => $it->attendance_date ? Carbon::parse($it->attendance_date)->format('Y-m-d') : '—',
                            'الحالة' => $statusMap[$it->status] ?? $it->status,
                        ];
                    }
                    $kpis = [
                        ['label' => 'إجمالي السجلات', 'value' => $items->count()],
                        ['label' => 'غياب', 'value' => $items->where('status', 'absent')->count()],
                        ['label' => 'تأخر', 'value' => $items->where('status', 'late')->count()],
                    ];
                    break;

                case 'student_class_absences':
                    $q = ClassAttendance::with(['student:id,name', 'subject:id,name', 'teacher:id,name'])
                        ->whereIn('status', ['absent', 'late', 'unexcused'])
                        ->when($branchId, fn ($x) => $x->whereHas('student', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'date');
                    $items = $q->orderByDesc('date')->limit($limit)->get();
                    $columns = ['الطالب', 'المادة', 'المعلم', 'التاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'المعلم' => $it->teacher?->name ?? '—',
                            'التاريخ' => $it->date ? Carbon::parse($it->date)->format('Y-m-d') : '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي حالات الغياب بالحصص', 'value' => $items->count()]];
                    break;

                case 'clinic_visits':
                    $q = ClinicVisit::with(['student.user:id,name'])
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $applyDates($q, 'visit_date');
                    $items = $q->orderByDesc('visit_date')->limit($limit)->get();
                    $columns = ['الطالب', 'تاريخ الزيارة', 'السبب / الشكوى', 'الإجراء'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'تاريخ الزيارة' => $it->visit_date ? Carbon::parse($it->visit_date)->format('Y-m-d') : '—',
                            'السبب / الشكوى' => $it->symptoms ?? $it->reason ?? '—',
                            'الإجراء' => $it->action_taken ?? $it->treatment ?? '—',
                        ];
                    }
                    $kpis = [['label' => 'إجمالي زيارات العيادة', 'value' => $items->count()]];
                    break;

                case 'parent_summons':
                    $q = ParentSummon::with(['student.user:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('student.user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'created_at');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الطالب', 'السبب', 'التاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'السبب' => $it->reason ?? '—',
                            'التاريخ' => optional($it->created_at)->format('Y-m-d') ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الاستدعاءات', 'value' => $items->count()]];
                    break;

                case 'parent_visits':
                    $q = ParentVisit::with(['student.user:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('student.user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'visit_date');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الطالب', 'التاريخ', 'الغرض / التوصيات'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'التاريخ' => $it->visit_date ? Carbon::parse($it->visit_date)->format('Y-m-d') : '—',
                            'الغرض / التوصيات' => $it->notes ?? $it->purpose ?? '—',
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الزيارات', 'value' => $items->count()]];
                    break;

                case 'student_pledges':
                    $q = StudentPledge::with(['student.user:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('student.user', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'created_at');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الطالب', 'العنوان / المخالفة', 'التاريخ', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'العنوان / المخالفة' => $it->title ?? $it->pledge_text ?? 'تعهد سلوكي',
                            'التاريخ' => optional($it->created_at)->format('Y-m-d') ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي التعهدات', 'value' => $items->count()]];
                    break;

                case 'monthly_grades':
                    $q = MonthlyGrade::with(['enrollment.student.user:id,name', 'subject:id,name', 'period:id,month_name'])
                        ->when($divisionId, fn ($x) => $x->whereHas('enrollment', fn ($e) => $e->where('division_id', $divisionId)))
                        ->when($gradeId && !$divisionId, fn ($x) => $x->whereHas('enrollment.division', fn ($d) => $d->where('grade_id', $gradeId)))
                        ->when($branchId, fn ($x) => $x->whereHas('enrollment.division', fn ($d) => $d->where('branch_id', $branchId)));
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الطالب', 'المادة', 'الفترة', 'المجموع'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->enrollment?->student?->user?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'الفترة' => $it->period?->month_name ?? '—',
                            'المجموع' => $it->total ?? $it->total_score ?? '—',
                        ];
                    }
                    $kpis = [['label' => 'عدد السجلات', 'value' => $items->count()]];
                    break;

                case 'semester_results':
                case 'certificates_summary':
                    $q = SemesterResult::with(['enrollment.student.user:id,name', 'enrollment.division.grade:id,name', 'subject:id,name'])
                        ->when($divisionId, fn ($x) => $x->whereHas('enrollment', fn ($e) => $e->where('division_id', $divisionId)))
                        ->when($gradeId && !$divisionId, fn ($x) => $x->whereHas('enrollment.division', fn ($d) => $d->where('grade_id', $gradeId)))
                        ->when($branchId, fn ($x) => $x->whereHas('enrollment.division', fn ($d) => $d->where('branch_id', $branchId)));
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الطالب', 'الصف/الشعبة', 'المادة', 'الدرجة النهائية'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->enrollment?->student?->user?->name ?? '—',
                            'الصف/الشعبة' => trim(($it->enrollment?->division?->grade?->name ?? '') . ' ' . ($it->enrollment?->division?->name ?? '')) ?: '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'الدرجة النهائية' => $it->final_score ?? $it->total_score ?? '—',
                        ];
                    }
                    $kpis = [['label' => 'عدد النتائج', 'value' => $items->count()]];
                    break;

                case 'exam_schedules':
                    $q = ExamSchedule::with(['period.semester.academicYear'])
                        ->withCount('items')
                        ->when($branchId, fn ($x) => $x->whereHas('period', fn ($p) => $p->where('branch_id', $branchId)));
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الجدول', 'الفصل', 'الفترة', 'عدد المواد', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الجدول' => $it->title,
                            'الفصل' => $it->period?->semester?->name ?? '—',
                            'الفترة' => $it->period?->month_name ?? '—',
                            'عدد المواد' => $it->items_count,
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الجداول', 'value' => $items->count()]];
                    break;

                case 'master_timetable':
                    $q = \App\Models\MasterTimetable::with(['teacher:id,name'])
                        ->selectRaw('teacher_id, COUNT(*) as total_periods')
                        ->when($branchId, fn ($x) => $x->whereHas('division', fn ($d) => $d->where('branch_id', $branchId)))
                        ->groupBy('teacher_id');
                    $items = $q->get();
                    $columns = ['المعلم', 'إجمالي الحصص الأسبوعية'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعلم' => $it->teacher?->name ?? '—',
                            'إجمالي الحصص الأسبوعية' => (int) $it->total_periods,
                        ];
                    }
                    $kpis = [
                        ['label' => 'عدد المعلمين', 'value' => $items->count()],
                        ['label' => 'إجمالي الحصص', 'value' => (int) $items->sum('total_periods')],
                    ];
                    break;

                case 'class_coverages':
                    $q = ClassCoverage::with(['absentTeacher:id,name', 'substituteTeacher:id,name', 'subject:id,name'])
                        ->when($branchId, fn ($x) => $x->whereHas('substituteTeacher', fn ($u) => $u->where('branch_id', $branchId)));
                    $applyDates($q, 'coverage_date');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['المعلم الغائب', 'المعلم البديل', 'المادة', 'التاريخ'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'المعلم الغائب' => $it->absentTeacher?->name ?? '—',
                            'المعلم البديل' => $it->substituteTeacher?->name ?? '—',
                            'المادة' => $it->subject?->name ?? '—',
                            'التاريخ' => $it->coverage_date ? Carbon::parse($it->coverage_date)->format('Y-m-d') : '—',
                        ];
                    }
                    $kpis = [['label' => 'إجمالي التغطيات', 'value' => $items->count()]];
                    break;

                case 'meetings_report':
                    $q = Meeting::when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $applyDates($q, 'meeting_date');
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['العنوان', 'التاريخ', 'المكان', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'العنوان' => $it->title,
                            'التاريخ' => $it->meeting_date ? Carbon::parse($it->meeting_date)->format('Y-m-d') : '—',
                            'المكان' => $it->location ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الاجتماعات', 'value' => $items->count()]];
                    break;

                case 'finance_invoices_summary':
                case 'finance_non_payers':
                    $q = StudentInvoice::withoutGlobalScope('branch_isolation')
                        ->with(['student.user:id,name', 'enrollment.division.grade:id,name'])
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId))
                        ->when($divisionId, fn ($x) => $x->whereHas('enrollment', fn ($e) => $e->where('division_id', $divisionId)))
                        ->when($gradeId && !$divisionId, fn ($x) => $x->whereHas('enrollment.division', fn ($d) => $d->where('grade_id', $gradeId)));
                    if ($key === 'finance_non_payers') {
                        $q->where('remaining_balance', '>', 0);
                    }
                    $items = $q->orderByDesc('remaining_balance')->limit($limit)->get();
                    $columns = ['الطالب', 'الصف/الشعبة', 'الصافي', 'المسدّد', 'المتبقي'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'الصف/الشعبة' => trim(($it->enrollment?->division?->grade?->name ?? '') . ' ' . ($it->enrollment?->division?->name ?? '')) ?: '—',
                            'الصافي' => number_format((float) $it->net_total, 2),
                            'المسدّد' => number_format((float) $it->paid_total, 2),
                            'المتبقي' => number_format((float) $it->remaining_balance, 2),
                        ];
                    }
                    $kpis = [
                        ['label' => 'عدد الفواتير', 'value' => $items->count()],
                        ['label' => 'إجمالي المسدّد', 'value' => number_format((float) $items->sum('paid_total'), 2)],
                        ['label' => 'إجمالي المتبقي', 'value' => number_format((float) $items->sum('remaining_balance'), 2)],
                    ];
                    break;

                case 'finance_payments_report':
                    $q = StudentPayment::withoutGlobalScope('branch_isolation')
                        ->with(['student.user:id,name'])
                        ->where('status', StudentPayment::STATUS_POSTED)
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $applyDates($q, 'payment_date');
                    $items = $q->orderByDesc('payment_date')->limit($limit)->get();
                    $columns = ['الطالب', 'رقم السند', 'التاريخ', 'المبلغ', 'الطريقة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'رقم السند' => $it->receipt_no ?? ('#' . $it->id),
                            'التاريخ' => $it->payment_date ? Carbon::parse($it->payment_date)->format('Y-m-d') : '—',
                            'المبلغ' => number_format((float) $it->amount, 2),
                            'الطريقة' => $it->payment_method ?? '—',
                        ];
                    }
                    $kpis = [
                        ['label' => 'عدد السندات', 'value' => $items->count()],
                        ['label' => 'إجمالي التحصيل', 'value' => number_format((float) $items->sum('amount'), 2)],
                    ];
                    break;

                case 'transport_subscribers':
                    $q = TransportSubscription::withoutGlobalScope('branch_isolation')
                        ->with(['student.user:id,name', 'route:id,name'])
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $items = $q->latest()->limit($limit)->get();
                    $columns = ['الطالب', 'الخط', 'الاتجاه', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الطالب' => $it->student?->user?->name ?? '—',
                            'الخط' => $it->route?->name ?? '—',
                            'الاتجاه' => $it->direction ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي المشتركين', 'value' => $items->count()]];
                    break;

                case 'transport_trips':
                    $q = TransportTrip::withoutGlobalScope('branch_isolation')
                        ->with(['route:id,name'])
                        ->when($branchId, fn ($x) => $x->where('branch_id', $branchId));
                    $applyDates($q, 'trip_date');
                    $items = $q->orderByDesc('trip_date')->limit($limit)->get();
                    $columns = ['الخط', 'التاريخ', 'النوع', 'الحالة'];
                    foreach ($items as $it) {
                        $rows[] = [
                            'الخط' => $it->route?->name ?? '—',
                            'التاريخ' => $it->trip_date ? Carbon::parse($it->trip_date)->format('Y-m-d') : '—',
                            'النوع' => $it->trip_type ?? '—',
                            'الحالة' => $this->arStatus($it->status),
                        ];
                    }
                    $kpis = [['label' => 'إجمالي الرحلات', 'value' => $items->count()]];
                    break;
            }
        } catch (\Throwable $e) {
            \Log::warning("Mobile report [{$key}] build warning: " . $e->getMessage());
        }

        return [
            'key' => $key,
            'title' => $meta['name'],
            'subtitle' => $subtitle,
            'columns' => $columns,
            'rows' => $rows,
            'summary_kpis' => $kpis,
            'filters' => $meta['filters'] ?? [],
        ];
    }

    private function arStatus(?string $status): string
    {
        return match ($status) {
            'approved', 'published', 'active', 'completed' => 'معتمد / مكتمل',
            'pending', 'draft' => 'قيد الانتظار',
            'rejected', 'cancelled' => 'مرفوض / ملغي',
            'absent' => 'غائب',
            'late' => 'متأخر',
            'unexcused' => 'غياب بدون عذر',
            default => $status ?: '—',
        };
    }

    // ── Custom Report Builder & Templates ──
    public function customMeta(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية استخدام منشئ التقارير المخصصة.'], 403);
        }

        $branchId = $this->resolveBranchId($request, $user);
        $allowedEntities = ReportCenterPermissions::allowedCustomEntitiesFor($user);

        $grades = in_array('students', $allowedEntities, true)
            ? Grade::with('divisions:id,name,grade_id')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->select('id', 'name')
                ->get()
            : collect();

        $templates = (Schema::hasTable('saved_report_templates') && !empty($allowedEntities))
            ? SavedReportTemplate::where('user_id', $user->id)
                ->whereIn('entity', $allowedEntities)
                ->latest()
                ->get(['id', 'name', 'entity', 'config', 'created_at'])
            : collect();

        $fieldsByEntity = [
            'teachers' => [
                ['key' => 'name', 'label' => 'الاسم'],
                ['key' => 'department', 'label' => 'القسم'],
                ['key' => 'absences', 'label' => 'إجمالي الغياب'],
                ['key' => 'appraisal', 'label' => 'نتيجة التقييم'],
                ['key' => 'leaves', 'label' => 'إجمالي الإجازات'],
                ['key' => 'requests', 'label' => 'الطلبات الإدارية'],
                ['key' => 'violations', 'label' => 'إجمالي المخالفات'],
                ['key' => 'achievements', 'label' => 'إجمالي الإنجازات'],
                ['key' => 'master_timetables', 'label' => 'نصاب الحصص'],
                ['key' => 'substitute_coverages', 'label' => 'حصص الاحتياط'],
                ['key' => 'lesson_preparations', 'label' => 'التحضيرات المرفوعة'],
                ['key' => 'meetings_total', 'label' => 'إجمالي الاجتماعات'],
            ],
            'employees' => [
                ['key' => 'name', 'label' => 'الاسم'],
                ['key' => 'department', 'label' => 'القسم'],
                ['key' => 'absences', 'label' => 'إجمالي الغياب'],
                ['key' => 'appraisal', 'label' => 'نتيجة التقييم'],
                ['key' => 'leaves', 'label' => 'إجمالي الإجازات'],
                ['key' => 'requests', 'label' => 'الطلبات الإدارية'],
                ['key' => 'violations', 'label' => 'إجمالي المخالفات'],
                ['key' => 'achievements', 'label' => 'إجمالي الإنجازات'],
            ],
            'supervisors' => [
                ['key' => 'name', 'label' => 'الاسم'],
                ['key' => 'department', 'label' => 'القسم'],
                ['key' => 'absences', 'label' => 'إجمالي الغياب'],
                ['key' => 'appraisal', 'label' => 'نتيجة التقييم'],
                ['key' => 'leaves', 'label' => 'إجمالي الإجازات'],
                ['key' => 'meetings_total', 'label' => 'إجمالي الاجتماعات'],
            ],
            'students' => [
                ['key' => 'name', 'label' => 'الاسم'],
                ['key' => 'grade', 'label' => 'الصف'],
                ['key' => 'absences', 'label' => 'إجمالي الغياب'],
                ['key' => 'clinic_visits', 'label' => 'زيارات العيادة'],
                ['key' => 'parent_summons', 'label' => 'الاستدعاءات'],
                ['key' => 'parent_visits', 'label' => 'زيارات ولي الأمر'],
                ['key' => 'student_violations', 'label' => 'المخالفات'],
                ['key' => 'student_pledges', 'label' => 'التعهدات'],
                ['key' => 'monthly_grades', 'label' => 'الدرجات الشهرية'],
                ['key' => 'semester_results', 'label' => 'النتائج الفصلية'],
                ['key' => 'gamification_achievements', 'label' => 'الأوسمة والإنجازات'],
            ],
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'allowedEntities' => $allowedEntities,
                'fieldsByEntity' => array_intersect_key($fieldsByEntity, array_flip($allowedEntities)),
                'grades' => $grades,
                'savedTemplates' => $templates,
            ],
        ]);
    }

    public function generateCustom(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية استخدام منشئ التقارير المخصصة.'], 403);
        }

        return app(ReportCenterController::class)->generateCustomReport($request);
    }

    public function downloadCustomPdf(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية تصدير التقارير المخصصة.'], 403);
        }

        return app(ReportCenterController::class)->downloadCustomReportPdf($request);
    }

    public function storeTemplate(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية حفظ قوالب التقارير.'], 403);
        }

        return app(ReportCenterController::class)->storeSavedTemplate($request);
    }

    public function deleteTemplate(Request $request, SavedReportTemplate $template)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::USE_CUSTOM_BUILDER)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية حذف قوالب التقارير.'], 403);
        }

        return app(ReportCenterController::class)->deleteSavedTemplate($template);
    }

    // ── Official Report Design Settings ──
    public function getDesignSettings(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::MANAGE_DESIGN)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية إدارة تصميم التقارير الرسمية.'], 403);
        }

        $branchId = $this->resolveBranchId($request, $user);
        $config = ReportDesignService::getDesignConfig($branchId);

        return response()->json([
            'status' => 'success',
            'data' => [
                'design' => $config,
                'branchId' => $branchId,
            ],
        ]);
    }

    public function updateDesignSettings(Request $request)
    {
        $user = $request->user();
        if (!$this->isGlobal($user) && !$user->hasPermission(ReportCenterPermissions::MANAGE_DESIGN)) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية تعديل تصميم التقارير الرسمية.'], 403);
        }

        $validated = $request->validate([
            'republic' => 'required|string|max:255',
            'ministry' => 'required|string|max:255',
            'school_name' => 'required|string|max:255',
            'branch_name' => 'nullable|string|max:255',
            'department_name' => 'required|string|max:255',
            'default_brand_color' => 'required|string|max:20',
            'show_header' => 'nullable|boolean',
            'show_qr_code' => 'nullable|boolean',
            'show_footer' => 'nullable|boolean',
            'show_signatures' => 'nullable|boolean',
            'sig1_active' => 'nullable|boolean',
            'sig1_title' => 'nullable|string|max:100',
            'sig1_name' => 'nullable|string|max:100',
            'sig2_active' => 'nullable|boolean',
            'sig2_title' => 'nullable|string|max:100',
            'sig2_name' => 'nullable|string|max:100',
            'sig3_active' => 'nullable|boolean',
            'sig3_title' => 'nullable|string|max:100',
            'sig3_name' => 'nullable|string|max:100',
            'show_stamp' => 'nullable|boolean',
            'show_page_number' => 'nullable|boolean',
            'footer_notice' => 'nullable|string|max:500',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:3072',
            'stamp_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:3072',
        ]);

        $branchId = $this->resolveBranchId($request, $user);
        $set = fn (string $k, $v, string $type = 'string') => ReportDesignService::setBranchSetting($k, $v, $branchId, $type);

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('report_logos', 'public');
            $set('report_logo', $path);
        }
        if ($request->hasFile('stamp_image')) {
            $path = $request->file('stamp_image')->store('report_stamps', 'public');
            $set('report_stamp_image', $path);
        }

        foreach (['republic', 'ministry', 'school_name', 'branch_name', 'department_name', 'default_brand_color', 'sig1_title', 'sig1_name', 'sig2_title', 'sig2_name', 'sig3_title', 'sig3_name', 'footer_notice'] as $key) {
            if (array_key_exists($key, $validated)) {
                $set('report_' . $key, $validated[$key] ?? '');
            }
        }

        foreach (['show_header', 'show_qr_code', 'show_footer', 'show_signatures', 'sig1_active', 'sig2_active', 'sig3_active', 'show_stamp', 'show_page_number'] as $boolKey) {
            if ($request->has($boolKey)) {
                $set('report_' . $boolKey, filter_var($request->input($boolKey), FILTER_VALIDATE_BOOLEAN) ? '1' : '0', 'boolean');
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'تم حفظ إعدادات هوية وتصميم التقارير بنجاح.',
            'data' => [
                'design' => ReportDesignService::getDesignConfig($branchId),
            ],
        ]);
    }
}
