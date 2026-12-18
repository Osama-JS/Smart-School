<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ClassroomVisit;
use App\Models\FollowupBook;
use App\Models\MonthlyGrade;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use App\Models\WeeklyEvaluation;
use Carbon\Carbon;

class EvaluationService
{
    public const DEFAULT_SETTINGS = [
        'period_type' => 'weekly',
        'week_start_day' => 'saturday',
        'entry_window_days' => 7,
        'allow_late_entry' => true,
        'allow_teacher_student_eval' => true,
        'allow_supervisor_teacher_eval' => true,
        'require_note_on_weak' => false,
        'auto_sync_gradebook_homework_oral' => true,
        'lock_gradebook_criteria' => false,
        'gradebook_thresholds' => [
            '4' => 5,
            '3' => 4,
            '2' => 3,
        ],
        'auto_suggest_teacher_scores' => true,
        'teacher_pct_thresholds' => [
            '4' => 90,
            '3' => 75,
            '2' => 60,
        ],
        'notify_teacher_on_eval' => false,
        'show_student_eval_to_parent' => true,
        'rating_labels' => [
            '4' => 'ممتاز',
            '3' => 'جيد جداً',
            '2' => 'جيد',
            '1' => 'ضعيف',
        ],
    ];

    public function getSettings(?int $branchId): array
    {
        $key = $this->settingsKey($branchId);
        $raw = Setting::get($key);

        if (!$raw && $branchId) {
            $raw = Setting::get($this->settingsKey(null));
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        $settings = array_merge(self::DEFAULT_SETTINGS, $decoded);
        $settings['rating_labels'] = (is_array($decoded['rating_labels'] ?? null) ? $decoded['rating_labels'] : [])
            + self::DEFAULT_SETTINGS['rating_labels'];
        $settings['gradebook_thresholds'] = (is_array($decoded['gradebook_thresholds'] ?? null) ? $decoded['gradebook_thresholds'] : [])
            + self::DEFAULT_SETTINGS['gradebook_thresholds'];
        $settings['teacher_pct_thresholds'] = (is_array($decoded['teacher_pct_thresholds'] ?? null) ? $decoded['teacher_pct_thresholds'] : [])
            + self::DEFAULT_SETTINGS['teacher_pct_thresholds'];

        return $settings;
    }

    public function saveSettings(?int $branchId, array $data): array
    {
        $current = $this->getSettings($branchId);
        $boolVal = function (string $key) use ($data, $current): bool {
            return array_key_exists($key, $data) ? (bool) $data[$key] : (bool) ($current[$key] ?? self::DEFAULT_SETTINGS[$key]);
        };

        $gbInput = is_array($data['gradebook_thresholds'] ?? null) ? $data['gradebook_thresholds'] : [];
        $pctInput = is_array($data['teacher_pct_thresholds'] ?? null) ? $data['teacher_pct_thresholds'] : [];

        $clampScore = fn ($val, $fallback) => max(0, min(100, (float) ($val ?? $fallback)));
        $clampPct = fn ($val, $fallback) => max(0, min(100, (int) ($val ?? $fallback)));

        $merged = [
            'period_type' => in_array($data['period_type'] ?? '', ['weekly', 'monthly'], true)
                ? $data['period_type']
                : $current['period_type'],
            'week_start_day' => in_array($data['week_start_day'] ?? '', ['saturday', 'sunday'], true)
                ? $data['week_start_day']
                : ($current['week_start_day'] ?? 'saturday'),
            'entry_window_days' => max(1, min(60, (int) ($data['entry_window_days'] ?? $current['entry_window_days']))),
            'allow_late_entry' => $boolVal('allow_late_entry'),
            'allow_teacher_student_eval' => $boolVal('allow_teacher_student_eval'),
            'allow_supervisor_teacher_eval' => $boolVal('allow_supervisor_teacher_eval'),
            'require_note_on_weak' => $boolVal('require_note_on_weak'),
            'auto_sync_gradebook_homework_oral' => $boolVal('auto_sync_gradebook_homework_oral'),
            'lock_gradebook_criteria' => $boolVal('lock_gradebook_criteria'),
            'gradebook_thresholds' => [
                '4' => $clampScore($gbInput['4'] ?? null, $current['gradebook_thresholds']['4'] ?? 5),
                '3' => $clampScore($gbInput['3'] ?? null, $current['gradebook_thresholds']['3'] ?? 4),
                '2' => $clampScore($gbInput['2'] ?? null, $current['gradebook_thresholds']['2'] ?? 3),
            ],
            'auto_suggest_teacher_scores' => $boolVal('auto_suggest_teacher_scores'),
            'teacher_pct_thresholds' => [
                '4' => $clampPct($pctInput['4'] ?? null, $current['teacher_pct_thresholds']['4'] ?? 90),
                '3' => $clampPct($pctInput['3'] ?? null, $current['teacher_pct_thresholds']['3'] ?? 75),
                '2' => $clampPct($pctInput['2'] ?? null, $current['teacher_pct_thresholds']['2'] ?? 60),
            ],
            'notify_teacher_on_eval' => $boolVal('notify_teacher_on_eval'),
            'show_student_eval_to_parent' => $boolVal('show_student_eval_to_parent'),
            'rating_labels' => [
                '4' => trim((string) ($data['rating_labels']['4'] ?? ($current['rating_labels']['4'] ?? 'ممتاز'))) ?: 'ممتاز',
                '3' => trim((string) ($data['rating_labels']['3'] ?? ($current['rating_labels']['3'] ?? 'جيد جداً'))) ?: 'جيد جداً',
                '2' => trim((string) ($data['rating_labels']['2'] ?? ($current['rating_labels']['2'] ?? 'جيد'))) ?: 'جيد',
                '1' => trim((string) ($data['rating_labels']['1'] ?? ($current['rating_labels']['1'] ?? 'ضعيف'))) ?: 'ضعيف',
            ],
        ];

        Setting::set($this->settingsKey($branchId), json_encode($merged, JSON_UNESCAPED_UNICODE), 'json');

        return $merged;
    }

    public function resetSettings(?int $branchId): array
    {
        Setting::set(
            $this->settingsKey($branchId),
            json_encode(self::DEFAULT_SETTINGS, JSON_UNESCAPED_UNICODE),
            'json'
        );

        return self::DEFAULT_SETTINGS;
    }

    private function settingsKey(?int $branchId): string
    {
        return $branchId ? "evaluation_settings_branch_{$branchId}" : 'evaluation_settings_global';
    }

    /**
     * Build selectable periods for weekly or monthly evaluation mode, plus "all" (أي وقت).
     */
    public function getPeriodOptions(string $periodType = 'weekly', string $weekStartDay = 'saturday'): array
    {
        $options = [
            [
                'key' => 'all',
                'label' => 'أي وقت',
                'start' => null,
                'end' => null,
                'is_all_time' => true,
            ],
        ];

        if ($periodType === 'monthly') {
            $cursor = now()->startOfMonth();
            $arabicMonths = [
                1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
                5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
                9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر',
            ];
            for ($i = 0; $i < 6; $i++) {
                $monthStart = $cursor->copy()->subMonths($i)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $monthName = $arabicMonths[(int) $monthStart->format('n')] ?? $monthStart->format('m');
                $options[] = [
                    'key' => 'M_' . $monthStart->format('Y-m'),
                    'label' => "{$monthName} {$monthStart->format('Y')}",
                    'start' => $monthStart->format('Y-m-d'),
                    'end' => $monthEnd->format('Y-m-d'),
                    'is_all_time' => false,
                ];
            }
            return $options;
        }

        $startDayConst = $weekStartDay === 'sunday' ? Carbon::SUNDAY : Carbon::SATURDAY;
        $currentWeekStart = now()->startOfWeek($startDayConst);
        for ($i = 0; $i < 8; $i++) {
            $wStart = $currentWeekStart->copy()->subWeeks($i);
            $wEnd = $wStart->copy()->addDays(6);
            $prefix = $i === 0 ? 'الأسبوع الحالي' : ($i === 1 ? 'الأسبوع الماضي' : 'أسبوع');
            $options[] = [
                'key' => 'W_' . $wStart->format('Y-m-d'),
                'label' => "{$prefix} ({$wStart->format('Y-m-d')} إلى {$wEnd->format('Y-m-d')})",
                'start' => $wStart->format('Y-m-d'),
                'end' => $wEnd->format('Y-m-d'),
                'is_all_time' => false,
            ];
        }

        return $options;
    }

    public function resolvePeriod(?string $requestedKey, string $periodType = 'weekly', bool $defaultAll = false, string $weekStartDay = 'saturday'): array
    {
        $options = $this->getPeriodOptions($periodType, $weekStartDay);

        if ($requestedKey) {
            foreach ($options as $opt) {
                if ($opt['key'] === $requestedKey) {
                    return $opt;
                }
            }

            if (str_starts_with($requestedKey, 'W_')) {
                $start = Carbon::parse(substr($requestedKey, 2))->startOfDay();
                $end = $start->copy()->addDays(6);
                return [
                    'key' => $requestedKey,
                    'label' => "أسبوع ({$start->format('Y-m-d')} إلى {$end->format('Y-m-d')})",
                    'start' => $start->format('Y-m-d'),
                    'end' => $end->format('Y-m-d'),
                    'is_all_time' => false,
                ];
            }

            if (str_starts_with($requestedKey, 'M_')) {
                $start = Carbon::parse(substr($requestedKey, 2) . '-01')->startOfMonth();
                $end = $start->copy()->endOfMonth();
                return [
                    'key' => $requestedKey,
                    'label' => $start->format('Y-m'),
                    'start' => $start->format('Y-m-d'),
                    'end' => $end->format('Y-m-d'),
                    'is_all_time' => false,
                ];
            }
        }

        if ($defaultAll) {
            return $options[0];
        }

        return $options[1] ?? $options[0];
    }

    public function getActiveAcademicContext(?int $branchId): array
    {
        $year = AcademicYear::where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->first() ?? AcademicYear::where('is_active', true)->first();

        $semester = Semester::where('is_active', true)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->first() ?? Semester::where('is_active', true)->first();

        return [
            'academic_year_id' => $year?->id,
            'semester_id' => $semester?->id,
        ];
    }

    /**
     * Fetch teachers in branch along with their assigned supervisor (from Employee.manager_id).
     */
    public function getBranchTeachersWithSupervisors(?int $branchId): \Illuminate\Support\Collection
    {
        return User::with(['employee.manager.user:id,name', 'employee.managers.user:id,name', 'role:id,name'])
            ->whereHas('role', function ($q) {
                $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher');
            })
            ->when($branchId, fn ($q) => $q->where(fn ($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get()
            ->map(function (User $teacher) {
                $supervisors = $teacher->employee?->managers
                    ?->map(fn ($m) => $m->user ? ['id' => (int) $m->user->id, 'name' => $m->user->name] : null)
                    ->filter()
                    ->values()
                    ->all() ?? [];

                $primarySupervisor = $teacher->employee?->manager?->user;
                if ($primarySupervisor && !collect($supervisors)->contains('id', (int) $primarySupervisor->id)) {
                    array_unshift($supervisors, ['id' => (int) $primarySupervisor->id, 'name' => $primarySupervisor->name]);
                }

                $supervisorIds = collect($supervisors)->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
                $joinedNames = collect($supervisors)->pluck('name')->implode('، ');

                return [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'employee_id' => $teacher->employee?->id,
                    'supervisor_id' => $primarySupervisor?->id ?? ($supervisorIds[0] ?? 0),
                    'supervisor_ids' => $supervisorIds,
                    'supervisor_name' => $joinedNames !== '' ? $joinedNames : 'بدون مشرف',
                    'supervisors' => $supervisors,
                ];
            });
    }

    public function teacherBelongsToSupervisor(array $teacherRow, $supervisorFilter): bool
    {
        if ($supervisorFilter === 'none') {
            return empty($teacherRow['supervisor_ids']) && (int) ($teacherRow['supervisor_id'] ?? 0) === 0;
        }

        if (!$supervisorFilter) {
            return true;
        }

        $targetId = (int) $supervisorFilter;
        $ids = $teacherRow['supervisor_ids'] ?? [];
        if (!empty($ids)) {
            return in_array($targetId, $ids, true);
        }

        return (int) ($teacherRow['supervisor_id'] ?? 0) === $targetId;
    }

    public function buildSupervisorsFilterList(\Illuminate\Support\Collection $teachers): \Illuminate\Support\Collection
    {
        $list = $teachers
            ->flatMap(fn ($t) => $t['supervisors'] ?? [])
            ->filter(fn ($s) => !empty($s['id']))
            ->unique('id')
            ->map(fn ($s) => ['id' => (int) $s['id'], 'name' => $s['name']])
            ->sortBy('name')
            ->values();

        if ($teachers->contains(fn ($t) => $this->teacherBelongsToSupervisor($t, 'none'))) {
            $list->push(['id' => 'none', 'name' => 'بدون مشرف']);
        }

        return $list;
    }

    /**
     * Check whether evaluation entry is currently permitted for the given period and target role.
     */
    public function getEntryStatus(array $period, array $settings, bool $isAdmin, string $targetType): array
    {
        $windowDays = max(1, (int) ($settings['entry_window_days'] ?? 7));
        $deadline = !empty($period['end'])
            ? Carbon::parse($period['end'])->addDays($windowDays)->endOfDay()
            : null;
        $deadlineStr = $deadline?->format('Y-m-d');

        if ($isAdmin) {
            return [
                'allowed' => true,
                'reason' => null,
                'deadline' => $deadlineStr,
            ];
        }

        if ($targetType === 'student' && empty($settings['allow_teacher_student_eval'])) {
            return [
                'allowed' => false,
                'reason' => 'تم إيقاف إدخال تقييم الطلاب للمعلمين من إعدادات التقييم.',
                'deadline' => $deadlineStr,
            ];
        }

        if ($targetType === 'teacher' && empty($settings['allow_supervisor_teacher_eval'])) {
            return [
                'allowed' => false,
                'reason' => 'تم إيقاف إدخال تقييم المعلمين للمشرفين من إعدادات التقييم.',
                'deadline' => $deadlineStr,
            ];
        }

        if (empty($settings['allow_late_entry']) && $deadline && now()->greaterThan($deadline)) {
            return [
                'allowed' => false,
                'reason' => "انتهت مهلة إدخال التقييم لهذه الفترة (الموعد النهائي: {$deadlineStr}).",
                'deadline' => $deadlineStr,
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'deadline' => $deadlineStr,
        ];
    }

    /**
     * Compute auto-suggested 1..4 scores per teacher from attendance, classroom visits, and follow-up books.
     */
    public function getSuggestedTeacherMetrics(array $teacherIds, ?string $startDate, ?string $endDate, ?array $pctThresholds = null): array
    {
        if (empty($teacherIds)) {
            return [];
        }

        $start = $startDate ?: now()->startOfWeek(Carbon::SATURDAY)->format('Y-m-d');
        $end = $endDate ?: now()->endOfWeek(Carbon::FRIDAY)->format('Y-m-d');

        $users = User::with('employee:id,user_id')
            ->whereIn('id', $teacherIds)
            ->get(['id', 'name']);

        $employeeToUser = [];
        foreach ($users as $u) {
            if ($u->employee) {
                $employeeToUser[$u->employee->id] = $u->id;
            }
        }

        $attendancesByUser = [];
        if (!empty($employeeToUser)) {
            $attRows = Attendance::whereIn('employee_id', array_keys($employeeToUser))
                ->whereBetween('date', [$start, $end])
                ->get(['employee_id', 'status']);
            foreach ($attRows as $row) {
                $uid = $employeeToUser[$row->employee_id] ?? null;
                if ($uid) {
                    $attendancesByUser[$uid][] = $row->status;
                }
            }
        }

        $visitsByTeacher = ClassroomVisit::whereIn('teacher_id', $teacherIds)
            ->whereBetween('visit_date', [$start, $end])
            ->where('score', '>', 0)
            ->get(['teacher_id', 'score'])
            ->groupBy('teacher_id');

        $followupsByTeacher = FollowupBook::whereIn('teacher_id', $teacherIds)
            ->whereBetween('date', [$start, $end])
            ->get(['teacher_id', 'uploaded_at', 'upload_source'])
            ->groupBy('teacher_id');

        $suggestions = [];

        foreach ($teacherIds as $tid) {
            $teacherMetrics = [];
            $componentRatings = [];

            // 1. Attendance discipline (الانضباط الوظيفي)
            $attStatuses = $attendancesByUser[$tid] ?? [];
            $tracked = array_filter($attStatuses, fn ($s) => !in_array($s, ['weekend', 'holiday', 'future'], true));
            if (count($tracked) > 0) {
                $present = count(array_filter($tracked, fn ($s) => in_array($s, ['present', 'late', 'extra'], true)));
                $late = count(array_filter($tracked, fn ($s) => $s === 'late'));
                $rate = max(0, (($present / count($tracked)) * 100) - min(15, $late * 2));
                $rating = $this->pctToRating($rate, $pctThresholds);
                $componentRatings[] = $rating;
                $teacherMetrics['attendance_discipline'] = [
                    'rating' => $rating,
                    'detail' => 'الحضور ' . round($rate) . '%',
                ];
            }

            // 2. Classroom management (الإدارة الصفية) from Classroom Visits
            $visits = $visitsByTeacher->get($tid, collect());
            if ($visits->isNotEmpty()) {
                $avgVisit = round((float) $visits->avg('score'), 1);
                $rating = $this->pctToRating($avgVisit, $pctThresholds);
                $componentRatings[] = $rating;
                $teacherMetrics['classroom_management'] = [
                    'rating' => $rating,
                    'detail' => "متوسط الزيارات {$avgVisit}%",
                ];
            }

            // 3 & 4. Followup books & App activation
            $followups = $followupsByTeacher->get($tid, collect());
            if ($followups->isNotEmpty()) {
                $totalFb = $followups->count();
                $uploadedFb = $followups->whereNotNull('uploaded_at')->count();
                $appFb = $followups->whereNotNull('uploaded_at')->where('upload_source', 'app')->count();

                $fbRate = ($uploadedFb / $totalFb) * 100;
                $fbRating = $this->pctToRating($fbRate, $pctThresholds);
                $componentRatings[] = $fbRating;
                $teacherMetrics['followup_books'] = [
                    'rating' => $fbRating,
                    'detail' => 'نسبة الرفع ' . round($fbRate) . '%',
                ];

                $appRate = $uploadedFb > 0 ? ($appFb / $uploadedFb) * 100 : 0;
                $appRating = $appRate >= 70 ? 4 : ($appRate >= 40 ? 3 : ($appRate > 0 ? 2 : 1));
                $componentRatings[] = $appRating;
                $teacherMetrics['app_activation'] = [
                    'rating' => $appRating,
                    'detail' => 'الرفع من التطبيق ' . round($appRate) . '%',
                ];
            }

            $suggestions[$tid] = $teacherMetrics;
        }

        return $suggestions;
    }

    public function pctToRating(float $pct, ?array $thresholds = null): int
    {
        $t4 = (float) ($thresholds['4'] ?? 90);
        $t3 = (float) ($thresholds['3'] ?? 75);
        $t2 = (float) ($thresholds['2'] ?? 60);

        if ($pct >= $t4) {
            return 4;
        }
        if ($pct >= $t3) {
            return 3;
        }
        if ($pct >= $t2) {
            return 2;
        }
        return 1;
    }

    /**
     * Map student gradebook score to evaluation rating (1..4) using configured thresholds.
     * Default: >=5 -> 4 (ممتاز), >=4 -> 3 (جيد جداً), >=3 -> 2 (جيد), <3 -> 1 (ضعيف).
     */
    public function gradebookScoreToRating(float $score, ?array $thresholds = null): int
    {
        $t4 = (float) ($thresholds['4'] ?? 5);
        $t3 = (float) ($thresholds['3'] ?? 4);
        $t2 = (float) ($thresholds['2'] ?? 3);

        if ($score >= $t4) {
            return 4;
        }
        if ($score >= $t3) {
            return 3;
        }
        if ($score >= $t2) {
            return 2;
        }
        return 1;
    }

    /**
     * Extract homework and oral numeric scores from a MonthlyGrade record.
     */
    public function extractGradebookHomeworkOral(MonthlyGrade $mg): array
    {
        $scores = is_array($mg->scores) ? $mg->scores : [];
        $weekly = is_array($mg->weekly_scores) ? $mg->weekly_scores : [];

        $homework = null;
        if (isset($scores['homework_total']) && is_numeric($scores['homework_total'])) {
            $homework = (float) $scores['homework_total'];
        } elseif (isset($scores['homework']) && is_numeric($scores['homework'])) {
            $homework = (float) $scores['homework'];
        } elseif (!empty($weekly)) {
            $homework = $mg->computeWeeklyHomeworkTotal();
        }

        $oral = null;
        if (isset($scores['oral_total']) && is_numeric($scores['oral_total'])) {
            $oral = (float) $scores['oral_total'];
        } elseif (isset($scores['oral']) && is_numeric($scores['oral'])) {
            $oral = (float) $scores['oral'];
        } elseif (!empty($weekly)) {
            $oral = $mg->computeWeeklyOralTotal();
        }

        return [
            'homework' => $homework,
            'oral' => $oral,
        ];
    }

    /**
     * Fetch latest gradebook homework/oral ratings per enrollment (optionally filtered by subject/semester).
     */
    public function getGradebookStudentScores(array $enrollmentIds, ?int $subjectId = null, ?int $semesterId = null, ?array $thresholds = null): array
    {
        if (empty($enrollmentIds)) {
            return [];
        }

        $rows = MonthlyGrade::whereIn('enrollment_id', $enrollmentIds)
            ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->orderByDesc('id')
            ->get();

        // Fallback if no records matched the active semester
        if ($rows->isEmpty() && $semesterId) {
            $rows = MonthlyGrade::whereIn('enrollment_id', $enrollmentIds)
                ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
                ->orderByDesc('id')
                ->get();
        }

        $result = [];
        $seen = [];

        foreach ($rows as $mg) {
            $key = $mg->enrollment_id . '_' . $mg->subject_id;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $extracted = $this->extractGradebookHomeworkOral($mg);
            $enrId = $mg->enrollment_id;

            if (!isset($result[$enrId])) {
                $result[$enrId] = [
                    'homework_scores' => [],
                    'oral_scores' => [],
                ];
            }

            if ($extracted['homework'] !== null) {
                $result[$enrId]['homework_scores'][] = $extracted['homework'];
            }
            if ($extracted['oral'] !== null) {
                $result[$enrId]['oral_scores'][] = $extracted['oral'];
            }
        }

        $mapped = [];
        foreach ($result as $enrId => $data) {
            $entry = [];
            if (!empty($data['homework_scores'])) {
                $avgHw = round(array_sum($data['homework_scores']) / count($data['homework_scores']), 1);
                $entry['homework'] = [
                    'raw' => $avgHw,
                    'rating' => $this->gradebookScoreToRating($avgHw, $thresholds),
                ];
            }
            if (!empty($data['oral_scores'])) {
                $avgOral = round(array_sum($data['oral_scores']) / count($data['oral_scores']), 1);
                $entry['oral'] = [
                    'raw' => $avgOral,
                    'rating' => $this->gradebookScoreToRating($avgOral, $thresholds),
                ];
            }
            if (!empty($entry)) {
                $mapped[$enrId] = $entry;
            }
        }

        return $mapped;
    }

    public function matchesRateFilter(int $percentage, ?string $rateFilter): bool
    {
        if (!$rateFilter || $rateFilter === 'all') {
            return true;
        }

        return match ($rateFilter) {
            '0' => $percentage === 0,
            'lt50' => $percentage < 50,
            '50_99' => $percentage >= 50 && $percentage < 100,
            '100' => $percentage === 100,
            default => true,
        };
    }
}
