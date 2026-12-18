<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\DivisionSubjectTeacher;
use App\Models\Enrollment;
use App\Models\EvaluationCriteria;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\TeacherEvaluation;
use App\Models\TeacherEvaluationScore;
use App\Models\WeeklyEvaluation;
use App\Services\EvaluationService;
use App\Services\NotificationService;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class EvaluationEntryController extends Controller
{
    public function __construct(
        private EvaluationService $evaluationService,
        private SupervisionScopeService $scopeService,
    ) {
    }

    private function hasSupervisoryAccess($user): bool
    {
        return $this->scopeService->isBranchWideSupervisor($user)
            || $this->scopeService->isVicePrincipal($user)
            || $this->scopeService->isAdminSupervisor($user)
            || $this->scopeService->isAcademicMentor($user);
    }

    private function authorizeStudentEntry(): void
    {
        $user = auth()->user();
        $isTeacher = $user?->role && (str_contains($user->role->name, 'معلم') || $user->role->name === 'Teacher');
        $allowedRoles = ['اداري', 'إداري'];
        $hasRole = ($user?->role && in_array($user->role->name, $allowedRoles, true))
            || $this->hasSupervisoryAccess($user);

        if (!$hasRole && !$isTeacher && !$user?->hasPermission('إدخال تقييم الطلاب')) {
            abort(403, 'غير مصرح لك بإدخال تقييم الطلاب.');
        }
    }

    private function authorizeTeacherEntry(): void
    {
        $user = auth()->user();
        $allowedRoles = ['اداري', 'إداري'];
        $hasRole = ($user?->role && in_array($user->role->name, $allowedRoles, true))
            || $this->hasSupervisoryAccess($user);

        if (!$hasRole && !$user?->hasPermission('إدخال تقييم المعلمين')) {
            abort(403, 'غير مصرح لك بإدخال تقييم المعلمين.');
        }
    }

    private function isAdminUser($user): bool
    {
        $adminRoles = ['مدير النظام', 'مدير الفرع', 'مدير فرع', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة'];
        return $user?->role && in_array($user->role->name, $adminRoles, true);
    }

    public function studentEntry(Request $request)
    {
        $this->authorizeStudentEntry();

        $user = auth()->user();
        $isAdmin = $this->isAdminUser($user);
        $isSystemAdmin = $user?->role?->name === 'مدير النظام';
        $branchId = $isSystemAdmin ? null : $user?->branch_id;
        $isTeacherOnly = $user?->role
            && (str_contains($user->role->name, 'معلم') || $user->role->name === 'Teacher')
            && !$user->hasPermission('عرض التقييمات');

        EvaluationCriteria::ensureDefaults($branchId);

        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $periodOptions = array_values(array_filter(
            $this->evaluationService->getPeriodOptions($periodType, $weekStartDay),
            fn ($opt) => !$opt['is_all_time']
        ));

        $selectedPeriod = $this->evaluationService->resolvePeriod(
            $request->input('period_key'),
            $periodType,
            false,
            $weekStartDay
        );

        $entryStatus = $this->evaluationService->getEntryStatus($selectedPeriod, $settings, $isAdmin, 'student');
        $autoSyncGradebook = (bool) ($settings['auto_sync_gradebook_homework_oral'] ?? true);
        $lockGradebookCriteria = $autoSyncGradebook && !empty($settings['lock_gradebook_criteria']) && !$isAdmin;

        $academicContext = $this->evaluationService->getActiveAcademicContext($branchId);
        $activeYearId = $academicContext['academic_year_id'];
        $activeSemesterId = $academicContext['semester_id'];

        $criteria = EvaluationCriteria::forTarget('student')
            ->forBranch($branchId)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'code']);

        $allocationsQuery = DivisionSubjectTeacher::with(['division.grade:id,name,branch_id', 'subject:id,name'])
            ->when($branchId, fn ($q) => $q->whereHas('division.grade', fn ($gq) => $gq->where('branch_id', $branchId)))
            ->when($activeSemesterId, fn ($q) => $q->where('semester_id', $activeSemesterId))
            ->when($isTeacherOnly, fn ($q) => $q->where('teacher_id', $user->id))
            ->get();

        $scopedDivisionIds = $user ? $this->scopeService->getAllowedDivisionIds($user) : null;
        $scopedSubjectIds = $user ? $this->scopeService->getAllowedSubjectIds($user) : null;

        if ($isTeacherOnly && $allocationsQuery->isNotEmpty()) {
            $allowedDivisionIds = $allocationsQuery->pluck('division_id')->unique()->all();
            $allowedSubjectIds = $allocationsQuery->pluck('subject_id')->unique()->all();
        } else {
            $allowedDivisionIds = $scopedDivisionIds;
            $allowedSubjectIds = $scopedSubjectIds;
        }

        $grades = Grade::with(['divisions' => function ($q) use ($allowedDivisionIds) {
            if ($allowedDivisionIds !== null) {
                $q->whereIn('id', $allowedDivisionIds);
            }
            $q->orderBy('name');
        }])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn ($g) => $g->divisions->isNotEmpty())
            ->values();

        $subjects = Subject::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('id', $allowedSubjectIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $divisionId = $request->input('division_id');
        $subjectId = $request->input('subject_id');

        if ($divisionId && $user) {
            $this->scopeService->assertCanAccessDivision($user, (int) $divisionId);
        }
        if ($subjectId && $user) {
            $this->scopeService->assertCanAccessSubject($user, (int) $subjectId);
        }

        $students = [];
        if ($divisionId && $subjectId) {
            $enrollments = Enrollment::with(['student.user:id,name'])
                ->where('division_id', $divisionId)
                ->where('status', 'active')
                ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->get();

            $existing = WeeklyEvaluation::whereIn('enrollment_id', $enrollments->pluck('id'))
                ->where('subject_id', $subjectId)
                ->where('week_name', $selectedPeriod['key'])
                ->get()
                ->groupBy('enrollment_id');

            $gradebookScores = $autoSyncGradebook
                ? $this->evaluationService->getGradebookStudentScores(
                    $enrollments->pluck('id')->all(),
                    (int) $subjectId,
                    $activeSemesterId,
                    $settings['gradebook_thresholds'] ?? null
                )
                : [];
            $hwCrit = $criteria->first(fn ($c) => $c->code === 'homework' || str_contains($c->name, 'واجب'));
            $oralCrit = $criteria->first(fn ($c) => $c->code === 'oral' || str_contains($c->name, 'شفه'));

            $students = $enrollments->map(function ($enr) use ($existing, $gradebookScores, $hwCrit, $oralCrit, $lockGradebookCriteria) {
                $scores = [];
                $notes = [];
                $gradebookHints = [];
                $lockedCriteria = [];

                foreach ($existing->get($enr->id, collect()) as $ev) {
                    $scores[$ev->criteria_id] = $ev->rating ?: WeeklyEvaluation::ratingFromGrade($ev->grade);
                    if ($ev->notes !== null && $ev->notes !== '') {
                        $notes[$ev->criteria_id] = $ev->notes;
                    }
                }

                $gb = $gradebookScores[$enr->id] ?? [];
                if ($hwCrit && isset($gb['homework'])) {
                    $gradebookHints[$hwCrit->id] = 'سجل الدرجات: ' . $gb['homework']['raw'];
                    if ($lockGradebookCriteria) {
                        $lockedCriteria[] = $hwCrit->id;
                        $scores[$hwCrit->id] = $gb['homework']['rating'];
                    } elseif (!isset($scores[$hwCrit->id])) {
                        $scores[$hwCrit->id] = $gb['homework']['rating'];
                    }
                }
                if ($oralCrit && isset($gb['oral'])) {
                    $gradebookHints[$oralCrit->id] = 'سجل الدرجات: ' . $gb['oral']['raw'];
                    if ($lockGradebookCriteria) {
                        $lockedCriteria[] = $oralCrit->id;
                        $scores[$oralCrit->id] = $gb['oral']['rating'];
                    } elseif (!isset($scores[$oralCrit->id])) {
                        $scores[$oralCrit->id] = $gb['oral']['rating'];
                    }
                }

                return [
                    'enrollment_id' => $enr->id,
                    'student_name' => $enr->student?->user?->name ?? 'طالب',
                    'scores' => $scores,
                    'notes' => $notes,
                    'gradebook_hints' => $gradebookHints,
                    'locked_criteria' => $lockedCriteria,
                ];
            })->sortBy('student_name')->values();
        }

        return Inertia::render('Academic/Evaluations/StudentEntry', [
            'criteria' => $criteria,
            'grades' => $grades,
            'subjects' => $subjects,
            'students' => $students,
            'periodOptions' => $periodOptions,
            'selectedPeriod' => $selectedPeriod,
            'settings' => $settings,
            'entryStatus' => $entryStatus,
            'filters' => [
                'grade_id' => $request->input('grade_id', ''),
                'division_id' => $divisionId ?: '',
                'subject_id' => $subjectId ?: '',
                'period_key' => $selectedPeriod['key'],
            ],
        ]);
    }

    public function storeStudentEntry(Request $request)
    {
        $this->authorizeStudentEntry();

        $validated = $request->validate([
            'division_id' => 'required|exists:divisions,id',
            'subject_id' => 'required|exists:subjects,id',
            'period_key' => 'required|string|max:60',
            'entries' => 'required|array',
            'entries.*.enrollment_id' => 'required|exists:enrollments,id',
            'entries.*.scores' => 'nullable|array',
            'entries.*.notes' => 'nullable|array',
            'entries.*.notes.*' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();
        if ($user) {
            $this->scopeService->assertCanAccessDivision($user, (int) $validated['division_id']);
            $this->scopeService->assertCanAccessSubject($user, (int) $validated['subject_id']);
        }
        $isAdmin = $this->isAdminUser($user);
        $branchId = $user?->branch_id;
        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $period = $this->evaluationService->resolvePeriod(
            $validated['period_key'],
            $periodType,
            false,
            $weekStartDay
        );

        $entryStatus = $this->evaluationService->getEntryStatus($period, $settings, $isAdmin, 'student');
        if (!$entryStatus['allowed']) {
            return back()->withErrors(['entry' => $entryStatus['reason']]);
        }

        $academicContext = $this->evaluationService->getActiveAcademicContext($branchId);
        $ratingLabels = $settings['rating_labels'] ?? [];

        $autoSyncGradebook = (bool) ($settings['auto_sync_gradebook_homework_oral'] ?? true);
        $lockGradebookCriteria = $autoSyncGradebook && !empty($settings['lock_gradebook_criteria']) && !$isAdmin;
        $lockedGradebookMap = [];
        $hwCrit = null;
        $oralCrit = null;

        if ($lockGradebookCriteria) {
            $studentCriteria = EvaluationCriteria::forTarget('student')->forBranch($branchId)->active()->get(['id', 'name', 'code']);
            $hwCrit = $studentCriteria->first(fn ($c) => $c->code === 'homework' || str_contains($c->name, 'واجب'));
            $oralCrit = $studentCriteria->first(fn ($c) => $c->code === 'oral' || str_contains($c->name, 'شفه'));
            $enrollmentIds = collect($validated['entries'])->pluck('enrollment_id')->map(fn ($id) => (int) $id)->all();
            $lockedGradebookMap = $this->evaluationService->getGradebookStudentScores(
                $enrollmentIds,
                (int) $validated['subject_id'],
                $academicContext['semester_id'],
                $settings['gradebook_thresholds'] ?? null
            );
        }

        DB::transaction(function () use ($validated, $user, $branchId, $period, $academicContext, $ratingLabels, $lockGradebookCriteria, $lockedGradebookMap, $hwCrit, $oralCrit) {
            foreach ($validated['entries'] as $entry) {
                $scores = $entry['scores'] ?? [];
                $notes = $entry['notes'] ?? [];
                if ($lockGradebookCriteria) {
                    $gb = $lockedGradebookMap[(int) $entry['enrollment_id']] ?? [];
                    if ($hwCrit && isset($gb['homework'])) {
                        $scores[$hwCrit->id] = $gb['homework']['rating'];
                    }
                    if ($oralCrit && isset($gb['oral'])) {
                        $scores[$oralCrit->id] = $gb['oral']['rating'];
                    }
                }
                foreach ($scores as $criteriaId => $rating) {
                    $ratingInt = (int) $rating;
                    if ($ratingInt < 1 || $ratingInt > 4) {
                        continue;
                    }

                    $noteText = isset($notes[$criteriaId]) ? trim((string) $notes[$criteriaId]) : '';

                    WeeklyEvaluation::updateOrCreate(
                        [
                            'enrollment_id' => $entry['enrollment_id'],
                            'criteria_id' => (int) $criteriaId,
                            'subject_id' => (int) $validated['subject_id'],
                            'week_name' => $period['key'],
                        ],
                        [
                            'branch_id' => $branchId,
                            'teacher_id' => $user?->id,
                            'division_id' => (int) $validated['division_id'],
                            'academic_year_id' => $academicContext['academic_year_id'],
                            'semester_id' => $academicContext['semester_id'],
                            'period_start' => $period['start'],
                            'rating' => $ratingInt,
                            'grade' => WeeklyEvaluation::gradeFromRating($ratingInt, $ratingLabels),
                            'notes' => $noteText !== '' ? $noteText : null,
                        ]
                    );
                }
            }
        });

        return back()->with('success', 'تم حفظ تقييمات الطلاب بنجاح.');
    }

    public function teacherEntry(Request $request)
    {
        $this->authorizeTeacherEntry();

        $user = auth()->user();
        $isAdmin = $this->isAdminUser($user);
        $isSystemAdmin = $user?->role?->name === 'مدير النظام';
        $branchId = $isSystemAdmin ? null : $user?->branch_id;

        EvaluationCriteria::ensureDefaults($branchId);

        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $periodOptions = array_values(array_filter(
            $this->evaluationService->getPeriodOptions($periodType, $weekStartDay),
            fn ($opt) => !$opt['is_all_time']
        ));

        $selectedPeriod = $this->evaluationService->resolvePeriod(
            $request->input('period_key'),
            $periodType,
            false,
            $weekStartDay
        );

        $entryStatus = $this->evaluationService->getEntryStatus($selectedPeriod, $settings, $isAdmin, 'teacher');
        $autoSuggestTeacher = (bool) ($settings['auto_suggest_teacher_scores'] ?? true);

        $criteria = EvaluationCriteria::forTarget('teacher')
            ->forBranch($branchId)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'code']);

        $allowedTeacherIds = $user ? $this->scopeService->getAllowedTeacherUserIds($user) : null;
        $isScopeRestricted = $allowedTeacherIds !== null;

        $supervisorFilter = $isScopeRestricted ? '' : $request->input('supervisor_id');
        $branchTeachers = $this->evaluationService->getBranchTeachersWithSupervisors($branchId);
        if ($allowedTeacherIds !== null) {
            $branchTeachers = $branchTeachers
                ->filter(fn ($t) => in_array((int) $t['id'], $allowedTeacherIds, true))
                ->values();
        }

        $supervisors = $isScopeRestricted
            ? collect()
            : $this->evaluationService->buildSupervisorsFilterList($branchTeachers);

        $filteredTeachers = $branchTeachers
            ->filter(fn ($t) => $this->evaluationService->teacherBelongsToSupervisor($t, $supervisorFilter))
            ->values();

        $teacherIds = $filteredTeachers->pluck('id')->all();

        $existingEvals = TeacherEvaluation::with('scores')
            ->whereIn('teacher_id', $teacherIds)
            ->where('period_key', $selectedPeriod['key'])
            ->get()
            ->keyBy('teacher_id');

        $suggestedByTeacher = $autoSuggestTeacher
            ? $this->evaluationService->getSuggestedTeacherMetrics(
                $teacherIds,
                $selectedPeriod['start'],
                $selectedPeriod['end'],
                $settings['teacher_pct_thresholds'] ?? null
            )
            : [];

        $rows = $filteredTeachers->map(function ($t) use ($existingEvals, $suggestedByTeacher, $criteria) {
            /** @var TeacherEvaluation|null $existing */
            $existing = $existingEvals->get($t['id']);
            $scores = [];
            $suggestedDetails = [];

            $existingScoresMap = $existing ? $existing->scores->keyBy('criteria_id') : collect();
            $teacherSuggestions = $suggestedByTeacher[$t['id']] ?? [];

            foreach ($criteria as $crit) {
                if ($existingScoresMap->has($crit->id)) {
                    $scores[$crit->id] = $existingScoresMap->get($crit->id)->rating;
                } elseif ($crit->code && isset($teacherSuggestions[$crit->code])) {
                    $scores[$crit->id] = $teacherSuggestions[$crit->code]['rating'];
                } else {
                    $scores[$crit->id] = '';
                }

                if ($crit->code && isset($teacherSuggestions[$crit->code])) {
                    $suggestedDetails[$crit->id] = $teacherSuggestions[$crit->code]['detail'];
                }
            }

            return [
                'teacher_id' => $t['id'],
                'teacher_name' => $t['name'],
                'supervisor_id' => $t['supervisor_id'],
                'supervisor_name' => $t['supervisor_name'],
                'is_saved' => $existing !== null,
                'notes' => $existing?->notes ?? '',
                'scores' => $scores,
                'suggested_details' => $suggestedDetails,
            ];
        })->values();

        return Inertia::render('Academic/Evaluations/TeacherEntry', [
            'criteria' => $criteria,
            'rows' => $rows,
            'supervisors' => $supervisors,
            'hideSupervisorFilter' => $isScopeRestricted,
            'periodOptions' => $periodOptions,
            'selectedPeriod' => $selectedPeriod,
            'settings' => $settings,
            'entryStatus' => $entryStatus,
            'filters' => [
                'supervisor_id' => $supervisorFilter ?: '',
                'period_key' => $selectedPeriod['key'],
            ],
        ]);
    }

    public function storeTeacherEntry(Request $request)
    {
        $this->authorizeTeacherEntry();

        $validated = $request->validate([
            'period_key' => 'required|string|max:60',
            'evaluations' => 'required|array',
            'evaluations.*.teacher_id' => 'required|exists:users,id',
            'evaluations.*.notes' => 'nullable|string|max:1000',
            'evaluations.*.scores' => 'nullable|array',
        ]);

        $user = auth()->user();
        if ($user) {
            foreach ($validated['evaluations'] as $item) {
                $scores = array_filter($item['scores'] ?? [], fn ($r) => (int) $r >= 1 && (int) $r <= 4);
                if (!empty($scores)) {
                    $this->scopeService->assertCanAccessTeacher($user, (int) $item['teacher_id']);
                }
            }
        }
        $isAdmin = $this->isAdminUser($user);
        $branchId = $user?->branch_id;
        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $period = $this->evaluationService->resolvePeriod(
            $validated['period_key'],
            $periodType,
            false,
            $weekStartDay
        );

        $entryStatus = $this->evaluationService->getEntryStatus($period, $settings, $isAdmin, 'teacher');
        if (!$entryStatus['allowed']) {
            return back()->withErrors(['entry' => $entryStatus['reason']]);
        }

        if (!empty($settings['require_note_on_weak'])) {
            foreach ($validated['evaluations'] as $item) {
                $scores = array_filter($item['scores'] ?? [], fn ($r) => (int) $r >= 1 && (int) $r <= 4);
                $hasWeak = in_array(1, array_map('intval', $scores), true);
                if ($hasWeak && trim((string) ($item['notes'] ?? '')) === '') {
                    return back()->withErrors([
                        'notes' => 'يجب كتابة ملاحظة توضيحية لكل معلم يحصل على تقييم (ضعيف) حسب إعدادات التقييم.',
                    ]);
                }
            }
        }

        $academicContext = $this->evaluationService->getActiveAcademicContext($branchId);
        $ratingLabels = $settings['rating_labels'] ?? [];
        $teacherSupervisors = $this->evaluationService->getBranchTeachersWithSupervisors($branchId)
            ->keyBy('id');

        $savedTeacherIds = [];

        DB::transaction(function () use ($validated, $user, $branchId, $period, $academicContext, $ratingLabels, $teacherSupervisors, &$savedTeacherIds) {
            foreach ($validated['evaluations'] as $item) {
                $scores = array_filter($item['scores'] ?? [], fn ($r) => (int) $r >= 1 && (int) $r <= 4);
                if (empty($scores)) {
                    continue;
                }

                $teacherId = (int) $item['teacher_id'];
                $savedTeacherIds[] = $teacherId;
                $teacherInfo = $teacherSupervisors->get($teacherId);
                $supervisorId = ($teacherInfo && $teacherInfo['supervisor_id'] > 0)
                    ? $teacherInfo['supervisor_id']
                    : $user?->id;

                $eval = TeacherEvaluation::updateOrCreate(
                    [
                        'teacher_id' => $teacherId,
                        'period_key' => $period['key'],
                    ],
                    [
                        'supervisor_id' => $supervisorId,
                        'branch_id' => $branchId,
                        'academic_year_id' => $academicContext['academic_year_id'],
                        'semester_id' => $academicContext['semester_id'],
                        'period_label' => $period['label'],
                        'period_start' => $period['start'],
                        'period_end' => $period['end'],
                        'status' => 'submitted',
                        'notes' => $item['notes'] ?? null,
                    ]
                );

                foreach ($scores as $criteriaId => $rating) {
                    $ratingInt = (int) $rating;
                    TeacherEvaluationScore::updateOrCreate(
                        [
                            'teacher_evaluation_id' => $eval->id,
                            'criteria_id' => (int) $criteriaId,
                        ],
                        [
                            'rating' => $ratingInt,
                            'grade' => WeeklyEvaluation::gradeFromRating($ratingInt, $ratingLabels),
                        ]
                    );
                }
            }
        });

        if (!empty($settings['notify_teacher_on_eval']) && !empty($savedTeacherIds)) {
            $notificationService = app(NotificationService::class);
            foreach (array_unique($savedTeacherIds) as $tid) {
                try {
                    $notificationService->sendInternalNotification(
                        $tid,
                        'تم رصد تقييمك الدوري',
                        "تم اعتماد وتحديث تقييمك للفترة: {$period['label']}",
                        'evaluation',
                        $user?->id
                    );
                } catch (\Throwable $e) {
                    // Do not fail saving if internal notification fails
                }
            }
        }

        return back()->with('success', 'تم حفظ تقييمات المعلمين بنجاح.');
    }
}
