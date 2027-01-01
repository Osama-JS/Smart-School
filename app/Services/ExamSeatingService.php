<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\ExamHall;
use App\Models\ExamSchedule;
use App\Models\Semester;
use App\Models\SemesterSeatNumber;
use App\Models\StudentSeatAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamSeatingService
{
    /**
     * Suggest the next free numeric seat number across the entire branch & semester.
     */
    public function getNextAvailableStartNumber(ExamSchedule $schedule): int
    {
        $schedule->loadMissing('period.semester');
        $semesterId = $schedule->period?->semester_id;
        $branchId = $schedule->period?->branch_id;
        if (!$semesterId) {
            return 101;
        }

        $usedInSemesterDefaults = SemesterSeatNumber::where('semester_id', $semesterId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('seat_number');

        $usedInOtherSchedules = StudentSeatAssignment::where('exam_schedule_id', '!=', $schedule->id)
            ->whereHas('schedule.period', function ($q) use ($semesterId, $branchId) {
                $q->where('semester_id', $semesterId);
                if ($branchId) {
                    $q->where('branch_id', $branchId);
                }
            })
            ->pluck('seat_number');

        $maxNum = 0;
        foreach ($usedInSemesterDefaults->merge($usedInOtherSchedules) as $raw) {
            if (preg_match('/(\d+)$/', (string) $raw, $m)) {
                $val = (int) $m[1];
                if ($val > $maxNum) {
                    $maxNum = $val;
                }
            }
        }

        return $maxNum > 0 ? ($maxNum + 1) : 101;
    }

    /**
     * Return a lookup map of seat numbers already reserved by OTHER students in the same branch & semester.
     */
    public function getReservedSeatNumbersMap(ExamSchedule $schedule, array $excludingEnrollmentIds = []): array
    {
        $schedule->loadMissing('period.semester');
        $semesterId = $schedule->period?->semester_id;
        $branchId = $schedule->period?->branch_id;
        if (!$semesterId) {
            return [];
        }

        $fromDefaults = SemesterSeatNumber::where('semester_id', $semesterId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when(!empty($excludingEnrollmentIds), fn ($q) => $q->whereNotIn('enrollment_id', $excludingEnrollmentIds))
            ->pluck('seat_number')
            ->all();

        $fromOtherSchedules = StudentSeatAssignment::where('exam_schedule_id', '!=', $schedule->id)
            ->when(!empty($excludingEnrollmentIds), fn ($q) => $q->whereNotIn('enrollment_id', $excludingEnrollmentIds))
            ->whereHas('schedule.period', function ($q) use ($semesterId, $branchId) {
                $q->where('semester_id', $semesterId);
                if ($branchId) {
                    $q->where('branch_id', $branchId);
                }
            })
            ->pluck('seat_number')
            ->all();

        return array_fill_keys(array_merge($fromDefaults, $fromOtherSchedules), true);
    }

    /**
     * Generate fresh seat numbers & hall assignments for an exam schedule.
     * Supports shared/mixed-grade halls via round-robin interleaving.
     *
     * @param array $options [
     *   'hall_ids' => int[],
     *   'division_ids' => int[] (optional, defaults to schedule item divisions),
     *   'strategy' => 'alphabetical'|'random'|'interleaved_grades'|'by_division',
     *   'start_number' => int,
     *   'prefix' => string,
     *   'padding' => int,
     *   'save_as_semester_default' => bool,
     * ]
     */
    public function generateForSchedule(ExamSchedule $schedule, array $options): array
    {
        $schedule->loadMissing('period.semester', 'items');
        $period = $schedule->period;
        $semester = $period?->semester;
        if (!$semester) {
            throw ValidationException::withMessages([
                'schedule' => ['جدول الاختبار غير مرتبط بفصل دراسي صحيح.'],
            ]);
        }

        $hallIds = array_values(array_unique(array_filter($options['hall_ids'] ?? [])));
        $halls = ExamHall::active()->whereIn('id', $hallIds)->orderBy('id')->get();
        if ($halls->isEmpty()) {
            throw ValidationException::withMessages([
                'hall_ids' => ['يرجى اختيار قاعة اختبار واحدة نشطة على الأقل.'],
            ]);
        }

        $divisionIds = !empty($options['division_ids'])
            ? array_values(array_unique($options['division_ids']))
            : $schedule->items->pluck('division_id')->unique()->values()->all();

        if (empty($divisionIds)) {
            throw ValidationException::withMessages([
                'division_ids' => ['لا توجد شعب محددة في هذا الجدول لتوزيع طلابها.'],
            ]);
        }

        $enrollments = Enrollment::with(['student.user:id,name', 'division.grade:id,name'])
            ->whereIn('division_id', $divisionIds)
            ->where('academic_year_id', $semester->academic_year_id)
            ->where('status', 'active')
            ->get();

        if ($enrollments->isEmpty()) {
            throw ValidationException::withMessages([
                'division_ids' => ['لا يوجد طلاب مقيّدون بنشاط في الشعب المحددة لهذه السنة الدراسية.'],
            ]);
        }

        $totalCapacity = $halls->sum(fn (ExamHall $h) => $h->usable_capacity);
        if ($enrollments->count() > $totalCapacity) {
            throw ValidationException::withMessages([
                'hall_ids' => ["إجمالي الطلاب ({$enrollments->count()}) يتجاوز السعة الفعلية للقاعات المحددة ({$totalCapacity}). يرجى إضافة قاعات أخرى."],
            ]);
        }

        $strategy = $options['strategy'] ?? 'interleaved_grades';
        $orderedStudents = $this->orderStudents($enrollments, $strategy);

        $startNumber = max(1, (int) ($options['start_number'] ?? $this->getNextAvailableStartNumber($schedule)));
        $prefix = trim((string) ($options['prefix'] ?? ''));
        $padding = max(0, min(6, (int) ($options['padding'] ?? 0)));
        $saveAsDefault = (bool) ($options['save_as_semester_default'] ?? false);
        $enrollmentIdsBeingAssigned = $orderedStudents->pluck('id')->all();
        $reservedMap = $this->getReservedSeatNumbersMap($schedule, $enrollmentIdsBeingAssigned);

        return DB::transaction(function () use (
            $schedule,
            $semester,
            $period,
            $halls,
            $orderedStudents,
            $startNumber,
            $prefix,
            $padding,
            $saveAsDefault,
            $reservedMap
        ) {
            // Reset previous assignments for this schedule
            StudentSeatAssignment::where('exam_schedule_id', $schedule->id)->delete();

            $hallIndex = 0;
            $seatInHall = 0;
            $counter = $startNumber;
            $assigned = [];

            foreach ($orderedStudents as $enroll) {
                while ($hallIndex < $halls->count()) {
                    $hall = $halls[$hallIndex];
                    if ($seatInHall < $hall->usable_capacity) {
                        break;
                    }
                    $hallIndex++;
                    $seatInHall = 0;
                }

                $currentHall = $halls[$hallIndex];
                $seatInHall++;

                // Advance counter past any seat number already used by another student in this branch & semester
                do {
                    $formattedNum = $padding > 0
                        ? str_pad((string) $counter, $padding, '0', STR_PAD_LEFT)
                        : (string) $counter;
                    $seatNumber = $prefix !== '' ? "{$prefix}{$formattedNum}" : $formattedNum;
                    $counter++;
                } while (isset($reservedMap[$seatNumber]));

                $reservedMap[$seatNumber] = true;

                $assigned[] = StudentSeatAssignment::create([
                    'exam_schedule_id'   => $schedule->id,
                    'enrollment_id'      => $enroll->id,
                    'hall_id'            => $currentHall->id,
                    'seat_number'        => $seatNumber,
                    'seat_index'         => $seatInHall,
                    'is_manual_override' => false,
                ]);

                if ($saveAsDefault) {
                    SemesterSeatNumber::updateOrCreate(
                        [
                            'semester_id'   => $semester->id,
                            'enrollment_id' => $enroll->id,
                        ],
                        [
                            'branch_id'        => $period?->branch_id,
                            'academic_year_id' => $semester->academic_year_id,
                            'hall_id'          => $currentHall->id,
                            'seat_number'      => $seatNumber,
                            'seat_order'       => $counter - 1,
                        ]
                    );
                }
            }

            $schedule->update(['seat_mode' => $saveAsDefault ? 'reuse_semester' : 'per_schedule']);

            return [
                'assigned_count' => count($assigned),
                'halls_used'     => $hallIndex + 1,
                'total_capacity' => $halls->sum(fn (ExamHall $h) => $h->usable_capacity),
            ];
        });
    }

    /**
     * Reuse the semester's default seat numbers for this exam schedule.
     */
    public function copyFromSemester(ExamSchedule $schedule, ?int $sourceSemesterId = null): array
    {
        $schedule->loadMissing('period.semester', 'items');
        $targetSemester = $schedule->period?->semester;
        if (!$targetSemester) {
            throw ValidationException::withMessages(['schedule' => ['جدول الاختبار غير مرتبط بفصل دراسي.']]);
        }

        $semId = $sourceSemesterId ?: $targetSemester->id;
        $divisionIds = $schedule->items->pluck('division_id')->unique()->values()->all();

        $defaults = SemesterSeatNumber::where('semester_id', $semId)
            ->when(!empty($divisionIds), function ($q) use ($divisionIds) {
                $q->whereHas('enrollment', fn ($eq) => $eq->whereIn('division_id', $divisionIds));
            })
            ->whereNotNull('hall_id')
            ->orderBy('seat_order')
            ->get();

        if ($defaults->isEmpty()) {
            throw ValidationException::withMessages([
                'semester' => ['لا توجد أرقام جلوس أساسية محفوظة لهذا الفصل بعد. يرجى توليدها أولاً.'],
            ]);
        }

        return DB::transaction(function () use ($schedule, $defaults, $targetSemester, $semId) {
            StudentSeatAssignment::where('exam_schedule_id', $schedule->id)->delete();

            $hallCounters = [];
            $count = 0;

            foreach ($defaults as $def) {
                $hallId = $def->hall_id;
                $hallCounters[$hallId] = ($hallCounters[$hallId] ?? 0) + 1;

                StudentSeatAssignment::create([
                    'exam_schedule_id'   => $schedule->id,
                    'enrollment_id'      => $def->enrollment_id,
                    'hall_id'            => $hallId,
                    'seat_number'        => $def->seat_number,
                    'seat_index'         => $hallCounters[$hallId],
                    'is_manual_override' => false,
                ]);

                // If copying from semester 1 into semester 2 of the same year, store as semester 2 defaults too
                if ($semId !== $targetSemester->id) {
                    SemesterSeatNumber::updateOrCreate(
                        [
                            'semester_id'   => $targetSemester->id,
                            'enrollment_id' => $def->enrollment_id,
                        ],
                        [
                            'branch_id'        => $def->branch_id,
                            'academic_year_id' => $targetSemester->academic_year_id,
                            'hall_id'          => $hallId,
                            'seat_number'      => $def->seat_number,
                            'seat_order'       => $def->seat_order,
                        ]
                    );
                }

                $count++;
            }

            $schedule->update(['seat_mode' => 'reuse_semester']);

            return ['assigned_count' => $count];
        });
    }

    /**
     * Order students according to the chosen distribution strategy.
     */
    private function orderStudents(Collection $enrollments, string $strategy): Collection
    {
        return match ($strategy) {
            'random' => $enrollments->shuffle()->values(),
            'alphabetical' => $enrollments->sortBy(fn ($e) => $e->student?->user?->name ?? '')->values(),
            'by_division' => $enrollments
                ->sortBy(fn ($e) => ($e->division?->grade_id ?? 0) . '_' . $e->division_id . '_' . ($e->student?->user?->name ?? ''))
                ->values(),
            // Default: round-robin interleave across grades/divisions for mixed halls
            default => $this->interleaveByGrade($enrollments),
        };
    }

    private function interleaveByGrade(Collection $enrollments): Collection
    {
        $groups = $enrollments
            ->groupBy(fn ($e) => $e->division?->grade_id ?? 0)
            ->map(fn (Collection $g) => $g->sortBy(fn ($e) => $e->student?->user?->name ?? '')->values())
            ->values();

        $result = collect();
        $maxLen = $groups->map->count()->max() ?? 0;

        for ($i = 0; $i < $maxLen; $i++) {
            foreach ($groups as $group) {
                if (isset($group[$i])) {
                    $result->push($group[$i]);
                }
            }
        }

        return $result;
    }

    /**
     * Build per-hall utilization summary showing mixed grades/divisions inside each hall.
     */
    public function buildHallSummary(ExamSchedule $schedule): array
    {
        $assignments = StudentSeatAssignment::with([
            'hall',
            'enrollment.division.grade:id,name',
            'enrollment.student.user:id,name',
        ])
            ->where('exam_schedule_id', $schedule->id)
            ->orderBy('hall_id')
            ->orderBy('seat_index')
            ->get();

        return $assignments->groupBy('hall_id')->map(function (Collection $hallSeats) {
            $hall = $hallSeats->first()->hall;
            $byGrade = $hallSeats->groupBy(fn ($s) => $s->enrollment?->division?->grade?->name ?? 'غير محدد')
                ->map(function (Collection $gradeSeats, $gradeName) {
                    return [
                        'grade_name' => $gradeName,
                        'count'      => $gradeSeats->count(),
                        'first_seat' => $gradeSeats->first()->seat_number,
                        'last_seat'  => $gradeSeats->last()->seat_number,
                    ];
                })->values();

            return [
                'hall_id'            => $hall?->id,
                'hall_name'          => $hall?->name,
                'building'           => $hall?->building,
                'floor'              => $hall?->floor,
                'capacity'           => $hall?->usable_capacity ?? 0,
                'assigned_count'     => $hallSeats->count(),
                'is_mixed'           => $byGrade->count() > 1,
                'grades_breakdown'   => $byGrade,
                'first_seat'         => $hallSeats->first()->seat_number,
                'last_seat'          => $hallSeats->last()->seat_number,
            ];
        })->values()->all();
    }
}
