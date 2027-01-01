<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\DivisionSubjectTeacher;
use App\Models\Enrollment;
use App\Models\EvaluationCriteria;
use App\Models\Grade;
use App\Models\MonthlyGrade;
use App\Models\Subject;
use App\Models\TeacherEvaluation;
use App\Models\WeeklyEvaluation;
use App\Services\EvaluationService;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvaluationController extends Controller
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

    private function authorizeView(): void
    {
        $user = auth()->user();
        $allowedRoles = ['اداري', 'إداري'];
        $hasRole = ($user?->role && in_array($user->role->name, $allowedRoles, true))
            || $this->hasSupervisoryAccess($user);

        if (
            !$hasRole
            && !$user?->hasPermission('عرض التقييمات')
            && !$user?->hasPermission('إدخال تقييم الطلاب')
            && !$user?->hasPermission('إدخال تقييم المعلمين')
            && !$user?->hasPermission('طباعة تقارير التقييم')
            && !$user?->hasPermission('إدارة معايير التقييم')
            && !$user?->hasPermission('إدارة إعدادات التقييم')
            && !$user?->hasPermission('تقارير الإشراف الأكاديمي')
            && !$user?->hasPermission('تقارير الطلاب والحضور')
        ) {
            abort(403, 'غير مصرح لك بعرض صفحة التقييمات.');
        }
    }

    private function buildEvaluationReportData(Request $request): array
    {
        $user = auth()->user();
        $isSystemAdmin = $user?->role?->name === 'مدير النظام';
        $branchId = $isSystemAdmin ? null : $user?->branch_id;

        EvaluationCriteria::ensureDefaults($branchId);

        $settings = $this->evaluationService->getSettings($branchId);
        $periodType = $settings['period_type'] ?? 'weekly';
        $weekStartDay = $settings['week_start_day'] ?? 'saturday';
        $periodOptions = $this->evaluationService->getPeriodOptions($periodType, $weekStartDay);
        $requestedPeriodKey = $request->input('period_key', 'all');
        $selectedPeriod = $this->evaluationService->resolvePeriod($requestedPeriodKey, $periodType, $requestedPeriodKey === 'all', $weekStartDay);
        $autoSyncGradebook = (bool) ($settings['auto_sync_gradebook_homework_oral'] ?? true);
        $gradebookThresholds = $settings['gradebook_thresholds'] ?? null;

        $activeTab = $request->input('tab', 'teacher_evals');
        if (!in_array($activeTab, ['teacher_evals', 'student_evals', 'student_upload_report', 'teacher_upload_report'], true)) {
            $activeTab = 'teacher_evals';
        }

        $allCriteria = EvaluationCriteria::forBranch($branchId)
            ->orderBy('target_type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $teacherCriteria = $allCriteria->where('target_type', 'teacher')->where('is_active', true)->values();
        $studentCriteria = $allCriteria->where('target_type', 'student')->where('is_active', true)->values();

        $allowedTeacherIds = $user ? $this->scopeService->getAllowedTeacherUserIds($user) : null;
        $allowedGradeIds = $user ? $this->scopeService->getAllowedGradeIds($user) : null;
        $allowedDivisionIds = $user ? $this->scopeService->getAllowedDivisionIds($user) : null;
        $allowedSubjectIds = $user ? $this->scopeService->getAllowedSubjectIds($user) : null;
        $hideSupervisorFilter = $allowedTeacherIds !== null;

        $branchTeachers = $this->evaluationService->getBranchTeachersWithSupervisors($branchId);
        if ($allowedTeacherIds !== null) {
            $branchTeachers = $branchTeachers
                ->filter(fn ($t) => in_array((int) $t['id'], $allowedTeacherIds, true))
                ->values();
        }

        $supervisorsList = $hideSupervisorFilter
            ? collect()
            : $this->evaluationService->buildSupervisorsFilterList($branchTeachers);

        $grades = Grade::with(['divisions' => function ($q) use ($allowedDivisionIds) {
            if ($allowedDivisionIds !== null) {
                $q->whereIn('id', $allowedDivisionIds);
            }
            $q->orderBy('name');
        }])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($allowedGradeIds !== null, fn ($q) => $q->whereIn('id', $allowedGradeIds))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $subjects = Subject::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('id', $allowedSubjectIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $academicContext = $this->evaluationService->getActiveAcademicContext($branchId);
        $activeYearId = $academicContext['academic_year_id'];
        $activeSemesterId = $academicContext['semester_id'];

        $teacherFilter = $request->input('teacher_id');
        if ($teacherFilter && $allowedTeacherIds !== null && !in_array((int) $teacherFilter, $allowedTeacherIds, true)) {
            $teacherFilter = '';
        }
        $supervisorFilter = $hideSupervisorFilter ? '' : $request->input('supervisor_id');
        $incompleteOnly = filter_var($request->input('incomplete_only', false), FILTER_VALIDATE_BOOLEAN);
        $gradeFilter = $request->input('grade_id');
        $divisionFilter = $request->input('division_id');
        $subjectFilter = $request->input('subject_id');
        $rateFilter = $request->input('rate_filter', 'all');

        // ── Tab 1: Teacher Evaluations ──
        $teacherIds = $branchTeachers->pluck('id')->all();
        $teacherEvalQuery = TeacherEvaluation::with(['scores'])
            ->whereIn('teacher_id', $teacherIds)
            ->when(!$selectedPeriod['is_all_time'], fn ($q) => $q->where('period_key', $selectedPeriod['key']))
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->get();

        // Keep latest evaluation per teacher when "all" is selected, or the matching period's evaluation
        $latestEvalByTeacher = $teacherEvalQuery->groupBy('teacher_id')->map(fn ($grp) => $grp->first());

        $teacherEvalRows = $branchTeachers
            ->filter(function ($t) use ($teacherFilter, $supervisorFilter) {
                if ($teacherFilter && (int) $t['id'] !== (int) $teacherFilter) {
                    return false;
                }
                return $this->evaluationService->teacherBelongsToSupervisor($t, $supervisorFilter);
            })
            ->map(function ($t) use ($latestEvalByTeacher, $teacherCriteria) {
                /** @var TeacherEvaluation|null $eval */
                $eval = $latestEvalByTeacher->get($t['id']);
                $scoresMap = [];
                $scoredCount = 0;

                if ($eval) {
                    foreach ($eval->scores as $sc) {
                        $scoresMap[$sc->criteria_id] = [
                            'rating' => $sc->rating,
                            'grade' => $sc->grade,
                            'note' => $sc->note,
                        ];
                    }
                }

                foreach ($teacherCriteria as $crit) {
                    if (isset($scoresMap[$crit->id])) {
                        $scoredCount++;
                    }
                }

                $isComplete = $teacherCriteria->isNotEmpty() && $scoredCount >= $teacherCriteria->count();

                return [
                    'teacher_id' => $t['id'],
                    'teacher_name' => $t['name'],
                    'supervisor_id' => $t['supervisor_id'],
                    'supervisor_name' => $t['supervisor_name'],
                    'period_label' => $eval?->period_label,
                    'notes' => $eval?->notes,
                    'scores' => $scoresMap,
                    'scored_count' => $scoredCount,
                    'is_complete' => $isComplete,
                ];
            })
            ->filter(fn ($row) => !$incompleteOnly || !$row['is_complete'])
            ->values();

        // ── Tab 2: Student Evaluations (Distribution by Grade + Optional Student List) ──
        $studentEvalQuery = WeeklyEvaluation::with([
            'enrollment.student.user:id,name',
            'enrollment.division.grade:id,name',
            'division.grade:id,name',
        ])
            ->when($branchId, fn ($q) => $q->where(fn ($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when(!$selectedPeriod['is_all_time'], fn ($q) => $q->where('week_name', $selectedPeriod['key']))
            ->when($subjectFilter, fn ($q) => $q->where('subject_id', $subjectFilter))
            ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('subject_id', $allowedSubjectIds))
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->when($divisionFilter, function ($q) use ($divisionFilter) {
                $q->where(function ($sub) use ($divisionFilter) {
                    $sub->where('division_id', $divisionFilter)
                        ->orWhereHas('enrollment', fn ($eq) => $eq->where('division_id', $divisionFilter));
                });
            })
            ->when($gradeFilter, function ($q) use ($gradeFilter) {
                $q->whereHas('enrollment.division', fn ($dq) => $dq->where('grade_id', $gradeFilter));
            })
            ->get();

        $gradeBuckets = [];
        foreach ($grades as $g) {
            if ($gradeFilter && (int) $g->id !== (int) $gradeFilter) {
                continue;
            }
            $gradeBuckets[$g->id] = [
                'grade_id' => $g->id,
                'grade_name' => $g->name,
                'total' => 0,
                'counts' => [4 => 0, 3 => 0, 2 => 0, 1 => 0],
                'criteria_counts' => [],
            ];
            foreach ($studentCriteria as $sc) {
                $gradeBuckets[$g->id]['criteria_counts'][$sc->id] = [
                    'total' => 0,
                    'counts' => [4 => 0, 3 => 0, 2 => 0, 1 => 0],
                ];
            }
        }

        $countedEvalKeys = [];
        foreach ($studentEvalQuery as $ev) {
            $gId = $ev->division?->grade_id ?? $ev->enrollment?->division?->grade_id;
            if (!$gId || !isset($gradeBuckets[$gId])) {
                continue;
            }
            $rating = $ev->rating ?: WeeklyEvaluation::ratingFromGrade($ev->grade);
            if (!$rating || !in_array($rating, [1, 2, 3, 4], true)) {
                continue;
            }

            $countedEvalKeys["{$ev->enrollment_id}_{$ev->subject_id}_{$ev->criteria_id}"] = true;
            $gradeBuckets[$gId]['total']++;
            $gradeBuckets[$gId]['counts'][$rating]++;

            if (isset($gradeBuckets[$gId]['criteria_counts'][$ev->criteria_id])) {
                $gradeBuckets[$gId]['criteria_counts'][$ev->criteria_id]['total']++;
                $gradeBuckets[$gId]['criteria_counts'][$ev->criteria_id]['counts'][$rating]++;
            }
        }

        // Auto-populate homework & oral criteria from student gradebook (monthly_grades)
        $hwCrit = $studentCriteria->first(fn ($c) => $c->code === 'homework' || str_contains($c->name, 'واجب'));
        $oralCrit = $studentCriteria->first(fn ($c) => $c->code === 'oral' || str_contains($c->name, 'شفه'));

        if ($autoSyncGradebook && ($hwCrit || $oralCrit)) {
            $gradebookRows = MonthlyGrade::with(['enrollment.division:id,grade_id'])
                ->whereHas('enrollment', function ($eq) use ($branchId, $activeYearId, $gradeFilter, $divisionFilter, $allowedDivisionIds) {
                    $eq->where('status', 'active')
                        ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                        ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
                        ->when($divisionFilter, fn ($q) => $q->where('division_id', $divisionFilter))
                        ->whereHas('division', function ($dq) use ($branchId, $gradeFilter) {
                            $dq->when($gradeFilter, fn ($gq) => $gq->where('grade_id', $gradeFilter))
                                ->when($branchId, fn ($gq) => $gq->whereHas('grade', fn ($bq) => $bq->where('branch_id', $branchId)));
                        });
                })
                ->when($subjectFilter, fn ($q) => $q->where('subject_id', $subjectFilter))
                ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('subject_id', $allowedSubjectIds))
                ->when($activeSemesterId, fn ($q) => $q->where('semester_id', $activeSemesterId))
                ->orderByDesc('id')
                ->get();

            $seenGradebook = [];
            foreach ($gradebookRows as $mg) {
                $gbKey = $mg->enrollment_id . '_' . $mg->subject_id;
                if (isset($seenGradebook[$gbKey])) {
                    continue;
                }
                $seenGradebook[$gbKey] = true;

                $gId = $mg->enrollment?->division?->grade_id;
                if (!$gId || !isset($gradeBuckets[$gId])) {
                    continue;
                }

                $extracted = $this->evaluationService->extractGradebookHomeworkOral($mg);

                if ($hwCrit && $extracted['homework'] !== null && !isset($countedEvalKeys["{$mg->enrollment_id}_{$mg->subject_id}_{$hwCrit->id}"])) {
                    $hwRating = $this->evaluationService->gradebookScoreToRating($extracted['homework'], $gradebookThresholds);
                    $gradeBuckets[$gId]['total']++;
                    $gradeBuckets[$gId]['counts'][$hwRating]++;
                    if (isset($gradeBuckets[$gId]['criteria_counts'][$hwCrit->id])) {
                        $gradeBuckets[$gId]['criteria_counts'][$hwCrit->id]['total']++;
                        $gradeBuckets[$gId]['criteria_counts'][$hwCrit->id]['counts'][$hwRating]++;
                    }
                }

                if ($oralCrit && $extracted['oral'] !== null && !isset($countedEvalKeys["{$mg->enrollment_id}_{$mg->subject_id}_{$oralCrit->id}"])) {
                    $oralRating = $this->evaluationService->gradebookScoreToRating($extracted['oral'], $gradebookThresholds);
                    $gradeBuckets[$gId]['total']++;
                    $gradeBuckets[$gId]['counts'][$oralRating]++;
                    if (isset($gradeBuckets[$gId]['criteria_counts'][$oralCrit->id])) {
                        $gradeBuckets[$gId]['criteria_counts'][$oralCrit->id]['total']++;
                        $gradeBuckets[$gId]['criteria_counts'][$oralCrit->id]['counts'][$oralRating]++;
                    }
                }
            }
        }

        $gradeDistributions = collect($gradeBuckets)->map(function ($bucket) use ($studentCriteria) {
            $tot = $bucket['total'];
            $criteriaPcts = [];
            foreach ($studentCriteria as $sc) {
                $cData = $bucket['criteria_counts'][$sc->id] ?? ['total' => 0, 'counts' => [4 => 0, 3 => 0, 2 => 0, 1 => 0]];
                $cTot = $cData['total'];
                $criteriaPcts[$sc->id] = [
                    'total' => $cTot,
                    'count_4' => (int) ($cData['counts'][4] ?? 0),
                    'count_3' => (int) ($cData['counts'][3] ?? 0),
                    'count_2' => (int) ($cData['counts'][2] ?? 0),
                    'count_1' => (int) ($cData['counts'][1] ?? 0),
                    'pct_4' => $cTot > 0 ? round(($cData['counts'][4] / $cTot) * 100, 2) : 0,
                    'pct_3' => $cTot > 0 ? round(($cData['counts'][3] / $cTot) * 100, 2) : 0,
                    'pct_2' => $cTot > 0 ? round(($cData['counts'][2] / $cTot) * 100, 2) : 0,
                    'pct_1' => $cTot > 0 ? round(($cData['counts'][1] / $cTot) * 100, 2) : 0,
                ];
            }

            return [
                'grade_id' => $bucket['grade_id'],
                'grade_name' => $bucket['grade_name'],
                'total' => $tot,
                'count_4' => (int) ($bucket['counts'][4] ?? 0),
                'count_3' => (int) ($bucket['counts'][3] ?? 0),
                'count_2' => (int) ($bucket['counts'][2] ?? 0),
                'count_1' => (int) ($bucket['counts'][1] ?? 0),
                'pct_4' => $tot > 0 ? round(($bucket['counts'][4] / $tot) * 100, 2) : 0,
                'pct_3' => $tot > 0 ? round(($bucket['counts'][3] / $tot) * 100, 2) : 0,
                'pct_2' => $tot > 0 ? round(($bucket['counts'][2] / $tot) * 100, 2) : 0,
                'pct_1' => $tot > 0 ? round(($bucket['counts'][1] / $tot) * 100, 2) : 0,
                'criteria' => $criteriaPcts,
            ];
        })->values();

        // Detailed student list when grade & division are selected
        $detailedStudents = [];
        if ($gradeFilter && $divisionFilter) {
            $enrollments = Enrollment::with(['student.user:id,name'])
                ->where('division_id', $divisionFilter)
                ->where('status', 'active')
                ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->get();

            $evalByEnrollment = $studentEvalQuery->groupBy('enrollment_id');
            $gradebookByEnrollment = $autoSyncGradebook
                ? $this->evaluationService->getGradebookStudentScores(
                    $enrollments->pluck('id')->all(),
                    $subjectFilter ? (int) $subjectFilter : null,
                    $activeSemesterId,
                    $gradebookThresholds
                )
                : [];
            $ratingLabels = $settings['rating_labels'] ?? WeeklyEvaluation::RATING_LABELS;

            $detailedStudents = $enrollments->map(function ($enr) use ($evalByEnrollment, $gradebookByEnrollment, $hwCrit, $oralCrit, $ratingLabels) {
                $scores = [];
                foreach ($evalByEnrollment->get($enr->id, collect()) as $ev) {
                    $rating = $ev->rating ?: WeeklyEvaluation::ratingFromGrade($ev->grade);
                    $scores[$ev->criteria_id] = [
                        'rating' => $rating,
                        'grade' => $ev->grade,
                    ];
                }

                $gb = $gradebookByEnrollment[$enr->id] ?? [];
                if ($hwCrit && !isset($scores[$hwCrit->id]) && isset($gb['homework'])) {
                    $r = $gb['homework']['rating'];
                    $scores[$hwCrit->id] = [
                        'rating' => $r,
                        'grade' => WeeklyEvaluation::gradeFromRating($r, $ratingLabels),
                    ];
                }
                if ($oralCrit && !isset($scores[$oralCrit->id]) && isset($gb['oral'])) {
                    $r = $gb['oral']['rating'];
                    $scores[$oralCrit->id] = [
                        'rating' => $r,
                        'grade' => WeeklyEvaluation::gradeFromRating($r, $ratingLabels),
                    ];
                }

                return [
                    'enrollment_id' => $enr->id,
                    'student_name' => $enr->student?->user?->name ?? 'طالب',
                    'scores' => $scores,
                ];
            })->sortBy('student_name')->values();
        }

        // ── Tab 3: Student Evaluation Upload Compliance Report ──
        $allocationsQuery = DivisionSubjectTeacher::with(['teacher:id,name', 'division.grade:id,name,branch_id', 'subject:id,name'])
            ->when($branchId, fn ($q) => $q->whereHas('division.grade', fn ($gq) => $gq->where('branch_id', $branchId)))
            ->when($activeSemesterId, fn ($q) => $q->where('semester_id', $activeSemesterId))
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('teacher_id', $allowedTeacherIds))
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('subject_id', $allowedSubjectIds))
            ->when($teacherFilter, fn ($q) => $q->where('teacher_id', $teacherFilter))
            ->when($subjectFilter, fn ($q) => $q->where('subject_id', $subjectFilter))
            ->when($divisionFilter, fn ($q) => $q->where('division_id', $divisionFilter))
            ->when($gradeFilter, fn ($q) => $q->whereHas('division', fn ($dq) => $dq->where('grade_id', $gradeFilter)))
            ->get();

        // Fallback if no semester allocations matched
        if ($allocationsQuery->isEmpty() && $activeSemesterId) {
            $allocationsQuery = DivisionSubjectTeacher::with(['teacher:id,name', 'division.grade:id,name,branch_id', 'subject:id,name'])
                ->when($branchId, fn ($q) => $q->whereHas('division.grade', fn ($gq) => $gq->where('branch_id', $branchId)))
                ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('teacher_id', $allowedTeacherIds))
                ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
                ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('subject_id', $allowedSubjectIds))
                ->when($teacherFilter, fn ($q) => $q->where('teacher_id', $teacherFilter))
                ->when($subjectFilter, fn ($q) => $q->where('subject_id', $subjectFilter))
                ->when($divisionFilter, fn ($q) => $q->where('division_id', $divisionFilter))
                ->when($gradeFilter, fn ($q) => $q->whereHas('division', fn ($dq) => $dq->where('grade_id', $gradeFilter)))
                ->get();
        }

        $divisionIds = $allocationsQuery->pluck('division_id')->unique()->filter()->values()->all();
        $studentCountsByDivision = !empty($divisionIds)
            ? Enrollment::whereIn('division_id', $divisionIds)
                ->where('status', 'active')
                ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                ->selectRaw('division_id, COUNT(*) as cnt')
                ->groupBy('division_id')
                ->pluck('cnt', 'division_id')
            : collect();

        $evaluatedEnrollmentsRaw = !empty($divisionIds)
            ? WeeklyEvaluation::whereIn('division_id', $divisionIds)
                ->when(!$selectedPeriod['is_all_time'], fn ($q) => $q->where('week_name', $selectedPeriod['key']))
                ->selectRaw('division_id, subject_id, COUNT(DISTINCT enrollment_id) as eval_cnt')
                ->groupBy('division_id', 'subject_id')
                ->get()
            : collect();

        $evaluatedMap = [];
        foreach ($evaluatedEnrollmentsRaw as $er) {
            $evaluatedMap[$er->division_id . '_' . $er->subject_id] = (int) $er->eval_cnt;
        }

        $studentUploadRows = $allocationsQuery
            ->unique(fn ($a) => $a->teacher_id . '_' . $a->division_id . '_' . $a->subject_id)
            ->map(function ($alloc) use ($studentCountsByDivision, $evaluatedMap) {
                $studentsCount = (int) ($studentCountsByDivision[$alloc->division_id] ?? 0);
                $expectedCount = $studentsCount;
                $evaluatedCount = min($expectedCount, (int) ($evaluatedMap[$alloc->division_id . '_' . $alloc->subject_id] ?? 0));
                $pct = $expectedCount > 0 ? (int) round(($evaluatedCount / $expectedCount) * 100) : 0;

                return [
                    'teacher_id' => $alloc->teacher_id,
                    'teacher_name' => $alloc->teacher?->name ?? 'معلم',
                    'grade_id' => $alloc->division?->grade_id,
                    'grade_name' => $alloc->division?->grade?->name ?? '',
                    'division_id' => $alloc->division_id,
                    'division_name' => $alloc->division?->name ?? '',
                    'subject_id' => $alloc->subject_id,
                    'subject_name' => $alloc->subject?->name ?? '',
                    'students_count' => $studentsCount,
                    'expected_count' => $expectedCount,
                    'evaluated_count' => $evaluatedCount,
                    'percentage' => $pct,
                ];
            })
            ->filter(fn ($row) => $this->evaluationService->matchesRateFilter($row['percentage'], $rateFilter))
            ->sortBy('teacher_name')
            ->values();

        // ── Tab 4: Teacher Evaluation Upload Compliance Report (by Supervisor) ──
        $teacherUploadRows = $branchTeachers
            ->groupBy('supervisor_id')
            ->map(function ($group) use ($latestEvalByTeacher) {
                $first = $group->first();
                $teachersCount = $group->count();
                $expectedCount = $teachersCount;
                $evaluatedCount = $group->filter(fn ($t) => $latestEvalByTeacher->has($t['id']))->count();
                $pct = $expectedCount > 0 ? (int) round(($evaluatedCount / $expectedCount) * 100) : 0;

                return [
                    'supervisor_id' => $first['supervisor_id'],
                    'supervisor_name' => $first['supervisor_name'],
                    'teachers_count' => $teachersCount,
                    'expected_count' => $expectedCount,
                    'evaluated_count' => $evaluatedCount,
                    'percentage' => $pct,
                ];
            })
            ->filter(function ($row) use ($supervisorFilter, $rateFilter) {
                if ($supervisorFilter === 'none' && $row['supervisor_id'] !== 0) {
                    return false;
                }
                if ($supervisorFilter && $supervisorFilter !== 'none' && (int) $row['supervisor_id'] !== (int) $supervisorFilter) {
                    return false;
                }
                return $this->evaluationService->matchesRateFilter($row['percentage'], $rateFilter);
            })
            ->sortByDesc('teachers_count')
            ->values();

        return [
            'activeTab' => $activeTab,
            'teacherEvalRows' => $teacherEvalRows,
            'gradeDistributions' => $gradeDistributions,
            'detailedStudents' => $detailedStudents,
            'studentUploadRows' => $studentUploadRows,
            'teacherUploadRows' => $teacherUploadRows,
            'teacherCriteria' => $teacherCriteria,
            'studentCriteria' => $studentCriteria,
            'allCriteria' => $allCriteria,
            'settings' => $settings,
            'periodOptions' => $periodOptions,
            'selectedPeriod' => $selectedPeriod,
            'teachers' => $branchTeachers->map(fn ($t) => ['id' => $t['id'], 'name' => $t['name']])->values(),
            'supervisors' => $supervisorsList,
            'hideSupervisorFilter' => $hideSupervisorFilter,
            'grades' => $grades,
            'subjects' => $subjects,
            'branchId' => $branchId,
            'filters' => [
                'tab' => $activeTab,
                'period_key' => $selectedPeriod['key'],
                'teacher_id' => $teacherFilter ?: '',
                'supervisor_id' => $supervisorFilter ?: '',
                'incomplete_only' => $incompleteOnly,
                'grade_id' => $gradeFilter ?: '',
                'division_id' => $divisionFilter ?: '',
                'subject_id' => $subjectFilter ?: '',
                'rate_filter' => $rateFilter ?: 'all',
            ],
        ];
    }

    public function index(Request $request)
    {
        $this->authorizeView();

        $data = $this->buildEvaluationReportData($request);
        unset($data['branchId']);

        return Inertia::render('Academic/Evaluations/Index', $data);
    }

    public function print(Request $request)
    {
        $this->authorizeView();

        $user = auth()->user();
        $allowedPrintRoles = ['اداري', 'إداري'];
        $hasPrintRole = ($user?->role && in_array($user->role->name, $allowedPrintRoles, true))
            || $this->hasSupervisoryAccess($user);
        if (
            !$hasPrintRole
            && !$user?->hasPermission('طباعة تقارير التقييم')
            && !$user?->hasPermission('تقارير الإشراف الأكاديمي')
            && !$user?->hasPermission('تقارير الطلاب والحضور')
        ) {
            abort(403, 'غير مصرح لك بطباعة تقارير التقييم.');
        }

        $data = $this->buildEvaluationReportData($request);

        return response()->view('pdf.hr.evaluations', $data, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
