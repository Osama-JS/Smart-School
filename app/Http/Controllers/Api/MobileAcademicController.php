<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassCoverage;
use App\Models\DailyPeriod;
use App\Models\Enrollment;
use App\Models\EvaluationCriteria;
use App\Models\FollowupBook;
use App\Models\Grade;
use App\Models\LessonPreparation;
use App\Models\MasterTimetable;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TeacherEvaluation;
use App\Models\TeacherEvaluationScore;
use App\Models\User;
use App\Models\WeeklyEvaluation;
use App\Services\EvaluationService;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MobileAcademicController extends Controller
{
    public function __construct(
        private SupervisionScopeService $scopeService,
        private EvaluationService $evaluationService,
    ) {
    }

    // =========================================================================
    // 1. دفتر تحاضير المعلمين (Supervisor / Academic Lesson Preparations)
    // =========================================================================

    public function getAcademicPreparations(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('عرض دفاتر التحضير') && !$user->hasPermission('إدارة دفاتر التحضير')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية عرض دفاتر تحاضير المعلمين'], 403);
        }

        $branchId = $user->branch_id;
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);
        $allowedGradeIds = $this->scopeService->getAllowedGradeIds($user);
        $allowedSubjectIds = $this->scopeService->getAllowedSubjectIds($user);

        $query = LessonPreparation::with(['teacher:id,name', 'subject:id,name', 'grade:id,name', 'division:id,name', 'reviewer:id,name'])
            ->when($branchId, fn($q) => $q->where(fn($sub) => $sub->where('branch_id', $branchId)->orWhereHas('grade', fn($g) => $g->where('branch_id', $branchId))))
            ->when($allowedTeacherIds !== null, fn($q) => empty($allowedTeacherIds) ? $q->whereRaw('1 = 0') : $q->whereIn('teacher_id', $allowedTeacherIds))
            ->when($allowedGradeIds !== null, fn($q) => empty($allowedGradeIds) ? $q->whereRaw('1 = 0') : $q->whereIn('grade_id', $allowedGradeIds))
            ->when($allowedSubjectIds !== null, fn($q) => empty($allowedSubjectIds) ? $q->whereRaw('1 = 0') : $q->whereIn('subject_id', $allowedSubjectIds))
            ->when($request->filled('teacher_id') && $request->teacher_id !== 'all', fn($q) => $q->where('teacher_id', $request->teacher_id))
            ->when($request->filled('subject_id') && $request->subject_id !== 'all', fn($q) => $q->where('subject_id', $request->subject_id))
            ->when($request->filled('grade_id') && $request->grade_id !== 'all', fn($q) => $q->where('grade_id', $request->grade_id))
            ->when($request->filled('date'), fn($q) => $q->whereDate('preparation_date', $request->date))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn($sub) => $sub->where('lesson_title', 'like', "%{$s}%")
                    ->orWhere('title', 'like', "%{$s}%")
                    ->orWhereHas('teacher', fn($t) => $t->where('name', 'like', "%{$s}%")));
            })
            ->latest('preparation_date');

        $preparations = $query->paginate(15);

        $teachers = User::whereHas('role', fn($q) => $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher'))
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($allowedTeacherIds !== null, fn($q) => $q->whereIn('id', $allowedTeacherIds))
            ->orderBy('name')->get(['id', 'name']);

        $subjects = Subject::when($branchId, fn($q) => $q->where(fn($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when($allowedSubjectIds !== null, fn($q) => $q->whereIn('id', $allowedSubjectIds))
            ->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'success' => true,
            'data' => $preparations,
            'teachers' => $teachers,
            'subjects' => $subjects,
        ]);
    }

    public function reviewAcademicPreparation(Request $request, LessonPreparation $lessonPreparation)
    {
        $user = $request->user();
        if (!$user->hasPermission('عرض دفاتر التحضير') && !$user->hasPermission('إدارة دفاتر التحضير')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية تقييم التحاضير'], 403);
        }

        $prepBranchId = $lessonPreparation->branch_id ?? $lessonPreparation->grade?->branch_id;
        if ($user->branch_id && $prepBranchId && (int) $prepBranchId !== (int) $user->branch_id) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بتقييم تحضير خارج فرعك'], 403);
        }
        if ($lessonPreparation->teacher_id) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $lessonPreparation->teacher_id);
        }
        if ($lessonPreparation->grade_id) {
            $this->scopeService->assertCanAccessGrade($user, (int) $lessonPreparation->grade_id);
        }
        if ($lessonPreparation->subject_id) {
            $this->scopeService->assertCanAccessSubject($user, (int) $lessonPreparation->subject_id);
        }

        $validated = $request->validate([
            'supervisor_rating' => 'nullable|integer|min:1|max:5',
            'supervisor_notes' => 'nullable|string|max:2000',
        ]);

        $lessonPreparation->update([
            'supervisor_rating' => $validated['supervisor_rating'] ?? null,
            'supervisor_notes' => $validated['supervisor_notes'] ?? null,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ تقييم وملاحظات الموجه بنجاح.',
            'data' => $lessonPreparation->fresh(['teacher:id,name', 'subject:id,name', 'grade:id,name', 'division:id,name', 'reviewer:id,name']),
        ]);
    }

    // =========================================================================
    // 2. دفاتر المتابعة للإدارة والإشراف (Academic Followup Books Management)
    // =========================================================================

    public function getAcademicFollowupBooks(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدارة دفاتر المتابعة') && !$user->hasPermission('عرض دفاتر المتابعة')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية عرض دفاتر المتابعة'], 403);
        }

        $branchId = $user->branch_id;
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);
        $allowedDivisionIds = $this->scopeService->getAllowedDivisionIds($user);
        $allowedSubjectIds = $this->scopeService->getAllowedSubjectIds($user);

        $query = FollowupBook::with(['teacher:id,name', 'subject:id,name', 'division.grade', 'period:id,period_name', 'reviewer:id,name'])
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($allowedTeacherIds !== null, fn($q) => empty($allowedTeacherIds) ? $q->whereRaw('1 = 0') : $q->whereIn('teacher_id', $allowedTeacherIds))
            ->when($allowedDivisionIds !== null, fn($q) => empty($allowedDivisionIds) ? $q->whereRaw('1 = 0') : $q->whereIn('division_id', $allowedDivisionIds))
            ->when($allowedSubjectIds !== null, fn($q) => empty($allowedSubjectIds) ? $q->whereRaw('1 = 0') : $q->whereIn('subject_id', $allowedSubjectIds))
            ->when($request->filled('teacher_id') && $request->teacher_id !== 'all', fn($q) => $q->where('teacher_id', $request->teacher_id))
            ->when($request->filled('date'), fn($q) => $q->whereDate('date', $request->date))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn($sub) => $sub->where('lesson_title', 'like', "%{$s}%")
                    ->orWhereHas('teacher', fn($t) => $t->where('name', 'like', "%{$s}%")));
            })
            ->latest('date');

        $books = $query->paginate(15);

        $teachers = User::whereHas('role', fn($q) => $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher'))
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($allowedTeacherIds !== null, fn($q) => $q->whereIn('id', $allowedTeacherIds))
            ->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'success' => true,
            'data' => $books,
            'teachers' => $teachers,
        ]);
    }

    public function reviewAcademicFollowupBook(Request $request, FollowupBook $followupBook)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدارة دفاتر المتابعة')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية مراجعة دفاتر المتابعة'], 403);
        }

        if ($user->branch_id && $followupBook->branch_id && (int) $followupBook->branch_id !== (int) $user->branch_id) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بتقييم سجل خارج فرعك'], 403);
        }
        if ($followupBook->teacher_id) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $followupBook->teacher_id);
        }
        if ($followupBook->division_id) {
            $this->scopeService->assertCanAccessDivision($user, (int) $followupBook->division_id);
        }
        if ($followupBook->subject_id) {
            $this->scopeService->assertCanAccessSubject($user, (int) $followupBook->subject_id);
        }

        $validated = $request->validate([
            'supervisor_rating' => 'nullable|integer|min:1|max:5',
            'supervisor_notes'  => 'nullable|string|max:2000',
            'review_notes'      => 'nullable|string|max:2000',
        ]);

        $followupBook->update([
            'supervisor_rating' => $validated['supervisor_rating'] ?? $followupBook->supervisor_rating,
            'supervisor_notes'  => $validated['supervisor_notes'] ?? $validated['review_notes'] ?? null,
            'reviewed_by'       => $user->id,
            'reviewed_at'       => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ تقييم وملاحظات الموجه على دفتر المتابعة بنجاح.',
            'data' => $followupBook->fresh(['teacher:id,name', 'subject:id,name', 'division.grade', 'period:id,period_name', 'reviewer:id,name']),
        ]);
    }

    public function destroyAcademicFollowupBook(Request $request, FollowupBook $followupBook)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدارة دفاتر المتابعة')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية حذف دفاتر المتابعة'], 403);
        }
        if ($user->branch_id && $followupBook->branch_id && (int) $followupBook->branch_id !== (int) $user->branch_id) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بحذف سجل خارج فرعك'], 403);
        }
        if ($followupBook->teacher_id) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $followupBook->teacher_id);
        }
        if ($followupBook->division_id) {
            $this->scopeService->assertCanAccessDivision($user, (int) $followupBook->division_id);
        }
        $followupBook->delete();
        return response()->json(['success' => true, 'message' => 'تم حذف السجل بنجاح']);
    }

    // =========================================================================
    // 3. سجل تغطيات الحصص (Academic Class Coverages Management)
    // =========================================================================

    public function getAcademicCoverages(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('عرض حصص الاحتياط') && !$user->hasPermission('إدارة حصص الاحتياط') && !$user->hasPermission('حصص الاحتياط')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية عرض سجل تغطيات الحصص'], 403);
        }

        $branchId = $user->branch_id;
        $allowedDivisionIds = $this->scopeService->getAllowedDivisionIds($user);
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);

        $query = ClassCoverage::with([
            'absentTeacher:id,name',
            'substituteTeacher:id,name',
            'period:id,period_name,start_time,end_time',
            'division.grade',
            'subject:id,name',
            'recordedBy:id,name',
        ])
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($allowedDivisionIds !== null, fn($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->when($allowedTeacherIds !== null, fn($q) => $q->whereIn('absent_teacher_id', $allowedTeacherIds))
            ->when($request->filled('date'), fn($q) => $q->whereDate('coverage_date', $request->date))
            ->when($request->filled('absent_teacher_id') && $request->absent_teacher_id !== 'all', fn($q) => $q->where('absent_teacher_id', $request->absent_teacher_id))
            ->orderByDesc('coverage_date');

        $coverages = $query->paginate(20);

        $today = Carbon::today();
        $weekStart = Carbon::now()->startOfWeek(Carbon::SATURDAY);
        $monthStart = Carbon::now()->startOfMonth();
        $statsBase = ClassCoverage::when($branchId, fn($q) => $q->where('branch_id', $branchId));

        return response()->json([
            'success' => true,
            'data' => $coverages,
            'stats' => [
                'today' => (clone $statsBase)->whereDate('coverage_date', $today)->count(),
                'week'  => (clone $statsBase)->where('coverage_date', '>=', $weekStart)->count(),
                'month' => (clone $statsBase)->where('coverage_date', '>=', $monthStart)->count(),
                'total' => (clone $statsBase)->count(),
            ],
        ]);
    }

    public function getAcademicCoveragesFormData(Request $request)
    {
        $user = $request->user();
        $branchId = $user->branch_id;

        $teachers = User::whereHas('role', fn($q) => $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher'))
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->orderBy('name')->get(['id', 'name']);

        $grades = Grade::with('divisions:id,grade_id,name')
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->get(['id', 'name']);

        $subjects = Subject::when($branchId, fn($q) => $q->where(fn($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')->get(['id', 'name']);

        $periods = DailyPeriod::when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->orderBy('start_time')->get(['id', 'period_name', 'start_time', 'end_time']);

        return response()->json([
            'success' => true,
            'teachers' => $teachers,
            'grades' => $grades,
            'subjects' => $subjects,
            'periods' => $periods,
        ]);
    }

    public function storeAcademicCoverage(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدارة حصص الاحتياط') && !$user->hasPermission('إدارة الجداول الدراسية')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية إضافة تغطية حصة'], 403);
        }

        $validated = $request->validate([
            'absent_teacher_id'     => 'required|exists:users,id',
            'substitute_teacher_id' => 'required|exists:users,id|different:absent_teacher_id',
            'division_id'           => 'required|exists:divisions,id',
            'subject_id'            => 'required|exists:subjects,id',
            'period_id'             => 'required|exists:daily_periods,id',
            'coverage_date'         => 'required|date',
            'reason'                => 'nullable|string|max:500',
            'notes'                 => 'nullable|string|max:1000',
        ]);

        $semester = Semester::where('branch_id', $user->branch_id)->where('is_active', true)->first();

        $this->scopeService->assertCanAccessTeacher($user, (int) $validated['absent_teacher_id']);
        $this->scopeService->assertCanAccessDivision($user, (int) $validated['division_id']);
        $this->scopeService->assertCanAccessSubject($user, (int) $validated['subject_id']);

        $coverage = ClassCoverage::create([
            'branch_id'             => $user->branch_id,
            'semester_id'           => $semester?->id,
            'absent_teacher_id'     => $validated['absent_teacher_id'],
            'substitute_teacher_id' => $validated['substitute_teacher_id'],
            'division_id'           => $validated['division_id'],
            'subject_id'            => $validated['subject_id'],
            'period_id'             => $validated['period_id'],
            'coverage_date'         => $validated['coverage_date'],
            'reason'                => $validated['reason'] ?? null,
            'notes'                 => $validated['notes'] ?? null,
            'recorded_by'           => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم تسجيل تغطية الحصة بنجاح.',
            'data'    => $coverage,
        ]);
    }

    public function destroyAcademicCoverage(Request $request, ClassCoverage $coverage)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدارة حصص الاحتياط') && !$user->hasPermission('إدارة الجداول الدراسية')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية حذف التغطيات'], 403);
        }
        if ($user->branch_id && $coverage->branch_id && (int) $coverage->branch_id !== (int) $user->branch_id) {
            return response()->json(['success' => false, 'message' => 'غير مصرح لك بحذف تغطية خارج فرعك.'], 403);
        }
        if ($coverage->absent_teacher_id) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $coverage->absent_teacher_id);
        }
        if ($coverage->division_id) {
            $this->scopeService->assertCanAccessDivision($user, (int) $coverage->division_id);
        }
        $coverage->delete();
        return response()->json(['success' => true, 'message' => 'تم حذف سجل التغطية بنجاح.']);
    }

    // =========================================================================
    // 4. الجدول العام للحصص للصفوف (Master Class Timetable)
    // =========================================================================

    public function getMasterTimetable(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('عرض الجداول الدراسية') && !$user->hasPermission('إدارة الجداول الدراسية')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية عرض الجداول العامة للصفوف'], 403);
        }

        $branchId = $user->branch_id;
        $activeYear = $branchId ? AcademicYear::currentForBranch($branchId) : null;
        $workingDays = $activeYear && !empty($activeYear->working_days)
            ? $activeYear->working_days
            : ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

        $allowedGradeIds = $this->scopeService->getAllowedGradeIds($user);
        $allowedDivisionIds = $this->scopeService->getAllowedDivisionIds($user);

        $grades = Grade::with(['divisions' => function ($q) use ($allowedDivisionIds) {
                if ($allowedDivisionIds !== null) {
                    empty($allowedDivisionIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedDivisionIds);
                }
                $q->orderBy('name');
            }])
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($allowedGradeIds !== null, fn($q) => empty($allowedGradeIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedGradeIds))
            ->orderBy('id')->get(['id', 'name']);

        $divisionId = $request->input('division_id');
        if ($divisionId) {
            $this->scopeService->assertCanAccessDivision($user, (int) $divisionId);
        }
        if (!$divisionId && $grades->isNotEmpty() && $grades->first()->divisions->isNotEmpty()) {
            $divisionId = $grades->first()->divisions->first()->id;
        }

        $entries = [];
        if ($divisionId) {
            $entries = MasterTimetable::with(['subject:id,name,icon', 'teacher:id,name', 'period:id,period_name,start_time,end_time', 'division.grade'])
                ->where('division_id', $divisionId)
                ->get()
                ->map(fn($item) => [
                    'id'          => $item->id,
                    'day_of_week' => $item->day_of_week,
                    'subject'     => $item->subject,
                    'teacher'     => $item->teacher,
                    'period'      => $item->period,
                    'division'    => $item->division,
                ]);
        }

        return response()->json([
            'success'      => true,
            'working_days' => $workingDays,
            'grades'       => $grades,
            'division_id'  => $divisionId ? (int) $divisionId : null,
            'data'         => $entries,
        ]);
    }

    // =========================================================================
    // 5. تقييم الطلاب (Student Evaluations Entry)
    // =========================================================================

    public function getStudentEvaluationsFormData(Request $request)
    {
        $user = $request->user();
        $branchId = $user->branch_id;
        EvaluationCriteria::ensureDefaults($branchId);

        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $periods = array_values(array_filter(
            $this->evaluationService->getPeriodOptions($periodType, $weekStartDay),
            fn($opt) => empty($opt['is_all_time'])
        ));

        $grades = Grade::with(['divisions:id,grade_id,name'])->when($branchId, fn($q) => $q->where('branch_id', $branchId))->get(['id', 'name']);
        $subjects = Subject::when($branchId, fn($q) => $q->where(fn($s) => $s->where('branch_id', $branchId)->orWhereNull('branch_id')))->orderBy('name')->get(['id', 'name']);
        $criteria = EvaluationCriteria::where('is_active', true)
            ->where(fn($q) => $q->where('target_type', 'student')->orWhereNull('target_type'))
            ->when($branchId, fn($q) => $q->where(fn($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('sort_order')->get(['id', 'name', 'max_score']);

        return response()->json([
            'success'  => true,
            'periods'  => $periods,
            'grades'   => $grades,
            'subjects' => $subjects,
            'criteria' => $criteria,
        ]);
    }

    public function getStudentEvaluations(Request $request)
    {
        $user = $request->user();
        $isTeacher = $user?->role && (str_contains($user->role->name, 'معلم') || $user->role->name === 'Teacher');
        if (!$isTeacher && !$user->hasPermission('إدخال تقييم الطلاب') && !$user->hasPermission('عرض التقييمات')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية عرض تقييمات الطلاب'], 403);
        }

        $request->validate([
            'division_id' => 'required|integer',
            'subject_id'  => 'required|integer',
            'period_key'  => 'required|string',
        ]);

        if (!$isTeacher) {
            $this->scopeService->assertCanAccessDivision($user, (int) $request->division_id);
            $this->scopeService->assertCanAccessSubject($user, (int) $request->subject_id);
        }

        $enrollments = Enrollment::with('student:id,name')
            ->where('division_id', $request->division_id)
            ->where('status', 'active')
            ->get();

        $existing = WeeklyEvaluation::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->where('subject_id', $request->subject_id)
            ->where('week_name', $request->period_key)
            ->get()
            ->groupBy('enrollment_id');

        $rows = $enrollments->map(function ($enr) use ($existing) {
            $scores = [];
            foreach ($existing->get($enr->id, collect()) as $ev) {
                $scores[(string) $ev->criteria_id] = $ev->rating ?: WeeklyEvaluation::ratingFromGrade($ev->grade);
            }
            return [
                'enrollment_id' => $enr->id,
                'student_id'    => $enr->student_id,
                'student_name'  => $enr->student?->name ?? 'طالب',
                'scores'        => (object) $scores,
            ];
        })->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function storeStudentEvaluations(Request $request)
    {
        $user = $request->user();
        $isTeacher = $user?->role && (str_contains($user->role->name, 'معلم') || $user->role->name === 'Teacher');
        if (!$isTeacher && !$user->hasPermission('إدخال تقييم الطلاب')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية إدخال تقييم الطلاب'], 403);
        }
        $branchId = $user->branch_id;

        $validated = $request->validate([
            'division_id'  => 'required|integer',
            'subject_id'   => 'required|integer',
            'period_key'   => 'required|string',
            'period_start' => 'required|date',
            'entries'      => 'required|array',
        ]);

        if (!$isTeacher) {
            $this->scopeService->assertCanAccessDivision($user, (int) $validated['division_id']);
            $this->scopeService->assertCanAccessSubject($user, (int) $validated['subject_id']);
        }

        $settings = $this->evaluationService->getSettings($branchId);
        $ratingLabels = $settings['rating_labels'] ?? null;
        $activeYear = $branchId ? AcademicYear::currentForBranch($branchId) : null;
        $activeSemester = $branchId ? Semester::where('branch_id', $branchId)->where('is_active', true)->first() : null;

        DB::transaction(function () use ($validated, $user, $branchId, $ratingLabels, $activeYear, $activeSemester) {
            foreach ($validated['entries'] as $entry) {
                $enrId = (int) ($entry['enrollment_id'] ?? 0);
                if (!$enrId) continue;
                $scores = $entry['scores'] ?? [];
                foreach ($scores as $criteriaId => $ratingVal) {
                    $ratingInt = max(1, min(5, (int) $ratingVal));
                    WeeklyEvaluation::updateOrCreate(
                        [
                            'enrollment_id' => $enrId,
                            'criteria_id'   => (int) $criteriaId,
                            'subject_id'    => (int) $validated['subject_id'],
                            'week_name'     => $validated['period_key'],
                        ],
                        [
                            'branch_id'        => $branchId,
                            'teacher_id'       => $user->id,
                            'division_id'      => (int) $validated['division_id'],
                            'academic_year_id' => $activeYear?->id,
                            'semester_id'      => $activeSemester?->id,
                            'period_start'     => $validated['period_start'],
                            'rating'           => $ratingInt,
                            'grade'            => WeeklyEvaluation::gradeFromRating($ratingInt, $ratingLabels),
                        ]
                    );
                }
            }
        });

        return response()->json(['success' => true, 'message' => 'تم حفظ تقييمات الطلاب بنجاح.']);
    }

    // =========================================================================
    // 6. تقييم المعلمين (Teacher Evaluations Entry)
    // =========================================================================

    public function getTeacherEvaluationsFormData(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدخال تقييم المعلمين') && !$user->hasPermission('عرض التقييمات')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية تقييم المعلمين'], 403);
        }
        $branchId = $user->branch_id;
        EvaluationCriteria::ensureDefaults($branchId);

        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $periods = array_values(array_filter(
            $this->evaluationService->getPeriodOptions($periodType, $weekStartDay),
            fn($opt) => empty($opt['is_all_time'])
        ));

        $periodKey = $request->input('period_key', $periods[0]['key'] ?? '');
        $allowedTeacherIds = $this->scopeService->getAllowedTeacherUserIds($user);

        $teachers = User::whereHas('role', fn($q) => $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher'))
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->when($allowedTeacherIds !== null, fn($q) => $q->whereIn('id', $allowedTeacherIds))
            ->orderBy('name')->get(['id', 'name']);

        $criteria = EvaluationCriteria::where('is_active', true)
            ->where('target_type', 'teacher')
            ->when($branchId, fn($q) => $q->where(fn($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('sort_order')->get(['id', 'name', 'max_score']);

        $existing = $periodKey
            ? TeacherEvaluation::with('scores')
                ->whereIn('teacher_id', $teachers->pluck('id'))
                ->where('period_key', $periodKey)
                ->get()
                ->keyBy('teacher_id')
            : collect();

        $teachersData = $teachers->map(function ($t) use ($existing) {
            $ev = $existing->get($t->id);
            $scores = [];
            if ($ev) {
                foreach ($ev->scores as $sc) {
                    $scores[(string) $sc->criteria_id] = $sc->rating;
                }
            }
            return [
                'teacher_id'   => $t->id,
                'teacher_name' => $t->name,
                'notes'        => $ev?->notes ?? '',
                'scores'       => (object) $scores,
            ];
        })->values();

        return response()->json([
            'success'  => true,
            'periods'  => $periods,
            'criteria' => $criteria,
            'teachers' => $teachersData,
        ]);
    }

    public function storeTeacherEvaluations(Request $request)
    {
        $user = $request->user();
        if (!$user->hasPermission('إدخال تقييم المعلمين')) {
            return response()->json(['success' => false, 'message' => 'لا تملك صلاحية حفظ تقييمات المعلمين'], 403);
        }
        $branchId = $user->branch_id;

        $validated = $request->validate([
            'period_key'   => 'required|string',
            'period_label' => 'nullable|string',
            'period_start' => 'required|date',
            'period_end'   => 'required|date',
            'entries'      => 'required|array',
        ]);

        foreach ($validated['entries'] as $entry) {
            $tid = (int) ($entry['teacher_id'] ?? 0);
            if ($tid > 0) {
                $this->scopeService->assertCanAccessTeacher($user, $tid);
            }
        }

        $settings = $this->evaluationService->getSettings($branchId);
        $ratingLabels = $settings['rating_labels'] ?? null;
        $activeYear = $branchId ? AcademicYear::currentForBranch($branchId) : null;
        $activeSemester = $branchId ? Semester::where('branch_id', $branchId)->where('is_active', true)->first() : null;

        DB::transaction(function () use ($validated, $user, $branchId, $ratingLabels, $activeYear, $activeSemester) {
            foreach ($validated['entries'] as $entry) {
                $teacherId = (int) ($entry['teacher_id'] ?? 0);
                $scores = $entry['scores'] ?? [];
                if (!$teacherId || empty($scores)) continue;

                $eval = TeacherEvaluation::updateOrCreate(
                    [
                        'teacher_id' => $teacherId,
                        'period_key' => $validated['period_key'],
                    ],
                    [
                        'supervisor_id'    => $user->id,
                        'branch_id'        => $branchId,
                        'academic_year_id' => $activeYear?->id,
                        'semester_id'      => $activeSemester?->id,
                        'period_label'     => $validated['period_label'] ?? $validated['period_key'],
                        'period_start'     => $validated['period_start'],
                        'period_end'       => $validated['period_end'],
                        'status'           => 'approved',
                        'notes'            => $entry['notes'] ?? null,
                    ]
                );

                foreach ($scores as $criteriaId => $ratingVal) {
                    $ratingInt = max(1, min(5, (int) $ratingVal));
                    TeacherEvaluationScore::updateOrCreate(
                        [
                            'teacher_evaluation_id' => $eval->id,
                            'criteria_id'           => (int) $criteriaId,
                        ],
                        [
                            'rating' => $ratingInt,
                            'grade'  => WeeklyEvaluation::gradeFromRating($ratingInt, $ratingLabels),
                        ]
                    );
                }
            }
        });

        return response()->json(['success' => true, 'message' => 'تم حفظ تقييمات المعلمين بنجاح.']);
    }
}
