<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\MonthlyGrade;
use App\Models\AttendanceLog;
use App\Models\ClassAttendance;
use App\Models\Enrollment;
use App\Models\StudentViolation;
use App\Models\StudentPledge;
use App\Models\StudentAchievement;
use App\Models\ParentSummon;
use App\Models\ParentVisit;
use App\Models\LibraryItem;
use Illuminate\Support\Carbon;
class ParentAppController extends Controller
{
    private function authorizeParentPermission($user, array $requiredPermissions = [], string $message = 'لا تملك صلاحية الوصول إلى هذا القسم في بوابة ولي الأمر')
    {
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $roleName = $user->role->name ?? '';
        $isParentUser = in_array($roleName, ['ولي أمر', 'ولي امر'], true)
            || $user->children()->exists()
            || $user->hasPermission('الدخول لبوابة ولي الأمر');

        if (!$isParentUser) {
            return response()->json(['success' => false, 'message' => 'الحساب غير مرتبط ببوابة ولي الأمر'], 403);
        }

        // Enforce granular parent_portal permissions only when configured on the user's role.
        $hasPortalConfig = $user->role && $user->role->permissions()->where('module', 'parent_portal')->exists();
        if (!$hasPortalConfig) {
            return null;
        }

        if (!$user->hasPermission('الدخول لبوابة ولي الأمر')) {
            return response()->json(['success' => false, 'message' => 'تم إيقاف صلاحية الدخول لبوابة ولي الأمر'], 403);
        }

        if (!empty($requiredPermissions)) {
            $allowed = false;
            foreach ($requiredPermissions as $perm) {
                if ($user->hasPermission($perm)) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                return response()->json(['success' => false, 'message' => $message], 403);
            }
        }

        return null;
    }

    /**
     * Get the children of the authenticated parent.
     */
    public function getChildren(Request $request)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['عرض مركز التحكم الشامل لولي الأمر', 'تبديل الأبناء'], 'لا تملك صلاحية عرض قائمة الأبناء')) {
            return $denied;
        }

        $children = $user->children()->withCount(['achievements', 'violations', 'pledges'])->with(['enrollments' => function($q) {
            $q->where('status', 'active')->with('division.grade');
        }])->get()->map(function($student) {
            $enrollment = $student->enrollments->first();
            return [
                'id' => $student->id,
                'name' => $student->user->name ?? $student->name,
                'division' => $enrollment ? $enrollment->division->name : null,
                'grade' => $enrollment ? $enrollment->division->grade->name : null,
                'relationship' => $student->pivot->relationship_type ?? 'غير محدد',
                'achievements_count' => $student->achievements_count ?? 0,
                'violations_count' => $student->violations_count ?? 0,
                'pledges_count' => $student->pledges_count ?? 0,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $children
        ]);
    }

    /**
     * Get a specific child's attendance records.
     */
    public function getChildAttendance(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة حضور وغياب الأبناء'], 'لا تملك صلاحية متابعة حضور وغياب الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $child = $user->children()->where('students.id', $student_id)->first();

        $month = $request->input('month', now()->month);
        $year = $request->input('year', now()->year);

        $enrollment = Enrollment::with('division')->where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            $enrollment = Enrollment::with('division')->where('student_id', $student_id)->latest()->first();
        }

        $academicYear = null;
        $activeSemester = null;
        if ($enrollment) {
             $academicYear = \App\Models\AcademicYear::where('branch_id', $enrollment->division->branch_id ?? null)
                 ->where('is_active', true)
                 ->first();
             if ($academicYear) {
                 $activeSemester = \App\Models\Semester::where('academic_year_id', $academicYear->id)
                     ->where('is_active', true)
                     ->first();
             }
        }
        
        if (!$activeSemester && !$academicYear) {
            $activeSemester = \App\Models\Semester::where('is_active', true)->first();
            $academicYear = $activeSemester ? $activeSemester->academicYear : \App\Models\AcademicYear::where('is_active', true)->first();
        }

        if (!$academicYear) {
            $academicYear = \App\Models\AcademicYear::latest()->first();
        }

        $daily = collect();

        if ($child->user_id && $academicYear) {
            $requestedStart = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
            $requestedEnd = \Carbon\Carbon::create($year, $month, 1)->endOfMonth();

            $boundStart = $activeSemester && $activeSemester->start_date ? \Carbon\Carbon::parse($activeSemester->start_date)->startOfDay() : ($academicYear->start_date ? \Carbon\Carbon::parse($academicYear->start_date)->startOfDay() : $requestedStart);
            
            $boundEndObj = null;
            if ($activeSemester && $activeSemester->end_date) {
                $boundEndObj = \Carbon\Carbon::parse($activeSemester->end_date)->endOfDay();
            } elseif ($academicYear->end_date) {
                $boundEndObj = \Carbon\Carbon::parse($academicYear->end_date)->endOfDay();
            } else {
                $boundEndObj = \Carbon\Carbon::today()->endOfDay();
            }

            $startDate = max($requestedStart, $boundStart);
            $endDate = min($requestedEnd, $boundEndObj, \Carbon\Carbon::today()->endOfDay());

            if ($startDate->gt($endDate) && $requestedStart->lte(\Carbon\Carbon::today()->endOfDay())) {
                $startDate = $requestedStart;
                $endDate = min($requestedEnd, \Carbon\Carbon::today()->endOfDay());
            }
            
            if ($startDate->lte($endDate)) {
                $workingDays = $academicYear->working_days ?? [];
                if (empty($workingDays)) {
                    $workingDays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
                }
                
                $workingDaysEnglish = array_map(function($day) {
                    if (is_numeric($day)) {
                        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                        return $days[$day] ?? 'Sunday';
                    }
                    return ucfirst(strtolower($day));
                }, $workingDays);

                $holidays = \App\Models\Holiday::where('academic_year_id', $academicYear->id)->get();
                
                $actualLogs = AttendanceLog::where('user_id', $child->user_id)
                    ->whereBetween('attendance_date', [$startDate->toDateString(), $endDate->toDateString()])
                    ->get()
                    ->keyBy(function($log) {
                        return \Carbon\Carbon::parse($log->attendance_date)->toDateString();
                    });

                // Get class attendance
                $classAttendances = ClassAttendance::with(['subject', 'period', 'teacher'])
                    ->where('student_id', $child->user_id)
                    ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
                    ->get()
                    ->groupBy(function($item) {
                        return \Carbon\Carbon::parse($item->date)->toDateString();
                    });

                // Get timetable to know total classes per day
                $timetable = $enrollment?->division_id
                    ? \App\Models\MasterTimetable::with(['subject', 'period', 'teacher'])
                        ->where('division_id', $enrollment->division_id)
                        ->when($activeSemester, function ($q) use ($activeSemester) {
                            return $q->where('semester_id', $activeSemester->id);
                        })
                        ->get()
                        ->groupBy('day_of_week')
                    : collect();

                $arabicDays = [
                    'Sunday' => 'الأحد',
                    'Monday' => 'الإثنين',
                    'Tuesday' => 'الثلاثاء',
                    'Wednesday' => 'الأربعاء',
                    'Thursday' => 'الخميس',
                    'Friday' => 'الجمعة',
                    'Saturday' => 'السبت'
                ];

                $currentDate = $startDate->copy();
                
                while ($currentDate->lte($endDate)) {
                    $dateStr = $currentDate->toDateString();
                    $dayName = $currentDate->englishDayOfWeek;
                    $dayNameAr = $arabicDays[$dayName] ?? $dayName;

                    $isHoliday = false;
                    foreach ($holidays as $holiday) {
                        if ($holiday->start_date && $holiday->end_date) {
                            $hStart = \Carbon\Carbon::parse($holiday->start_date)->startOfDay();
                            $hEnd = \Carbon\Carbon::parse($holiday->end_date)->endOfDay();
                            if ($currentDate->between($hStart, $hEnd)) {
                                $isHoliday = true;
                                break;
                            }
                        }
                    }

                    $classesForDay = $classAttendances->get($dateStr) ?? collect();
                    $dayNameEn = $currentDate->englishDayOfWeek;
                    
                    // Get timetable classes for this day
                    $timetableClasses = $timetable->get($dayNameEn) ?? collect();
                    $totalClasses = $timetableClasses->count();

                    $attendedClasses = $classesForDay->filter(function($c) {
                        return !in_array($c->status, ['absent', 'unexcused', 'غائب']);
                    })->count();

                    $classesDetails = $timetableClasses->map(function($tt) use ($classesForDay) {
                        // Find if there is an attendance record for this period
                        $attendance = $classesForDay->firstWhere('period_id', $tt->period_id);
                        
                        return [
                            'id' => $attendance ? $attendance->id : 'tt_'.$tt->id,
                            'subject' => $tt->subject ? $tt->subject->name : 'غير محدد',
                            'period' => $tt->period ? $tt->period->period_name : 'غير محدد',
                            'teacher' => $tt->teacher ? $tt->teacher->name : 'غير محدد',
                            'status' => $attendance ? $attendance->status : 'غير مسجل',
                            'notes' => $attendance ? $attendance->notes : '',
                        ];
                    })->values();

                    $baseData = [
                        'date' => $dateStr,
                        'day_name' => $dayNameAr,
                        'total_classes' => $totalClasses,
                        'attended_classes' => $attendedClasses,
                        'classes_details' => $classesDetails,
                    ];

                    if ($actualLogs->has($dateStr)) {
                        $log = $actualLogs->get($dateStr);
                        $daily->push(array_merge($baseData, [
                            'id' => $log->id,
                            'status' => $log->status,
                        ]));
                    } else {
                        if ($isHoliday) {
                            $daily->push(array_merge($baseData, [
                                'id' => 'holiday_' . $dateStr,
                                'status' => 'holiday',
                            ]));
                        } elseif (!in_array($dayName, $workingDaysEnglish)) {
                            $daily->push(array_merge($baseData, [
                                'id' => 'weekend_' . $dateStr,
                                'status' => 'weekend',
                            ]));
                        } else {
                            $daily->push(array_merge($baseData, [
                                'id' => 'missing_' . $dateStr,
                                'status' => 'absent',
                            ]));
                        }
                    }

                    $currentDate->addDay();
                }

                $daily = $daily->sortByDesc('date')->values();
            }
        } else {
            if ($child->user_id) {
                $requestedStart = \Carbon\Carbon::create($year, $month, 1)->startOfDay();
                $endDate = min(\Carbon\Carbon::create($year, $month, 1)->endOfMonth(), \Carbon\Carbon::today()->endOfDay());
                $currentDate = $requestedStart->copy();
                $arabicDays = [
                    'Sunday' => 'الأحد', 'Monday' => 'الإثنين', 'Tuesday' => 'الثلاثاء', 
                    'Wednesday' => 'الأربعاء', 'Thursday' => 'الخميس', 'Friday' => 'الجمعة', 'Saturday' => 'السبت'
                ];
                $workingDaysEnglish = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

                $actualLogs = AttendanceLog::where('user_id', $child->user_id)
                    ->whereBetween('attendance_date', [$requestedStart->toDateString(), $endDate->toDateString()])
                    ->get()
                    ->keyBy(function($log) {
                        return \Carbon\Carbon::parse($log->attendance_date)->toDateString();
                    });

                while ($currentDate->lte($endDate)) {
                    $dateStr = $currentDate->toDateString();
                    $dayName = $currentDate->englishDayOfWeek;
                    $dayNameAr = $arabicDays[$dayName] ?? $dayName;

                    $status = 'absent';
                    if ($actualLogs->has($dateStr)) {
                        $status = $actualLogs->get($dateStr)->status;
                    } elseif (!in_array($dayName, $workingDaysEnglish)) {
                        $status = 'weekend';
                    }

                    $daily->push([
                        'id' => $actualLogs->has($dateStr) ? $actualLogs->get($dateStr)->id : 'day_' . $dateStr,
                        'date' => $dateStr,
                        'day_name' => $dayNameAr,
                        'status' => $status,
                        'total_classes' => 0,
                        'attended_classes' => 0,
                        'classes_details' => [],
                    ]);

                    $currentDate->addDay();
                }

                $daily = $daily->sortByDesc('date')->values();
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'daily_attendance' => $daily,
            ]
        ]);
    }



    /**
     * Get a specific child's monthly grades.
     */
    public function getChildGrades(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة درجات ونتائج الأبناء', 'عرض نتائج الطلاب'], 'لا تملك صلاحية متابعة درجات الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $enrollment = Enrollment::where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            return response()->json(['message' => 'No active enrollment found'], 404);
        }

        $grades = \App\Models\MonthlyGrade::with(['subject', 'period', 'semester'])
            ->where('enrollment_id', $enrollment->id)
            ->orderBy('period_id', 'desc')
            ->get();

        $labelMap = [
            'oral_total'     => 'الشفهي والأنشطة',
            'homework_total' => 'الواجبات المنزلية',
            'behavior'       => 'المواظبة والسلوك',
            'monthly_exam'   => 'اختبار الشهر',
            'oral'           => 'الشفهي',
            'homework'       => 'الواجبات',
            'exam'           => 'الاختبار التحريري',
            'activities'     => 'الأنشطة الصفية',
            'attendance'     => 'الحضور والغياب',
        ];

        $data = $grades->map(function ($grade) use ($labelMap) {
            $rawScores = is_array($grade->scores) ? $grade->scores : [];
            $weeklyScores = is_array($grade->weekly_scores) ? $grade->weekly_scores : [];

            // If final monthly scores haven't been submitted yet, aggregate weekly_scores automatically
            if (!empty($weeklyScores)) {
                if (!isset($rawScores['oral_total']) && !isset($rawScores['oral'])) {
                    $rawScores['oral_total'] = $grade->computeWeeklyOralTotal();
                }
                if (!isset($rawScores['homework_total']) && !isset($rawScores['homework'])) {
                    $rawScores['homework_total'] = $grade->computeWeeklyHomeworkTotal();
                }
            }

            $total = 0;
            $breakdown = [];

            if (isset($rawScores['grand_total']) && is_numeric($rawScores['grand_total'])) {
                $total = (float)$rawScores['grand_total'];
            }

            foreach ($rawScores as $key => $val) {
                if ($key === 'grand_total' || $key === 'total' || $key === 'note') continue;
                if (is_numeric($val)) {
                    $breakdown[$labelMap[$key] ?? $key] = (float)$val;
                    if (!isset($rawScores['grand_total'])) {
                        $total += (float)$val;
                    }
                }
            }

            $maxScore = 50.0;
            if ($total > 50 || count($breakdown) > 4) {
                $maxScore = 100.0;
            }
            $percentage = $maxScore > 0 ? round(($total / $maxScore) * 100, 1) : 0;

            $rating = 'ممتاز 🌟';
            if ($percentage < 50) $rating = 'راسب ⚠️';
            elseif ($percentage < 65) $rating = 'مقبول';
            elseif ($percentage < 75) $rating = 'جيد';
            elseif ($percentage < 85) $rating = 'جيد جداً';

            return [
                'id' => $grade->id,
                'subject_name' => $grade->subject?->name ?? 'غير محدد',
                'period_name' => $grade->period?->month_name ?? ($grade->period?->title ?? 'فترة رصد'),
                'semester_name' => $grade->semester?->name ?? 'الفصل الدراسي',
                'scores' => $breakdown,
                'total_score' => round($total, 2),
                'max_score' => $maxScore,
                'percentage' => $percentage,
                'rating' => $rating,
            ];
        });

        $grouped = $data->groupBy('period_name')->toArray();

        return response()->json([
            'status' => 'success',
            'data' => (object)$grouped
        ]);
    }

    /**
     * Get a specific child's semester results.
     */
    public function getChildSemesterResults(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة درجات ونتائج الأبناء', 'عرض نتائج الطلاب'], 'لا تملك صلاحية متابعة نتائج الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $enrollment = Enrollment::where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            return response()->json(['message' => 'No active enrollment found'], 404);
        }

        $results = \App\Models\SemesterResult::with(['subject', 'semester'])
            ->where('enrollment_id', $enrollment->id)
            ->where('status', 'locked')
            ->orderBy('semester_id', 'desc')
            ->get();

        $data = $results->map(function ($result) {
            $monthlyAggregate = (float)($result->monthly_aggregate ?? 0);
            $finalExamScore   = (float)($result->final_exam_score ?? 0);
            $semesterTotal    = (float)($result->semester_total ?? ($monthlyAggregate + $finalExamScore));

            $maxScore = 100.0;
            $percentage = round(($semesterTotal / $maxScore) * 100, 1);

            $statusText = $semesterTotal >= 50 ? 'ناجح ✓' : 'دور ثانٍ ⚠️';
            $rating = 'ممتاز 🌟';
            if ($percentage < 50) $rating = 'راسب ⚠️';
            elseif ($percentage < 65) $rating = 'مقبول';
            elseif ($percentage < 75) $rating = 'جيد';
            elseif ($percentage < 85) $rating = 'جيد جداً';

            return [
                'id' => $result->id,
                'subject_name' => $result->subject?->name ?? 'غير محدد',
                'semester_name' => $result->semester?->name ?? 'الفصل الدراسي',
                'monthly_aggregate' => round($monthlyAggregate, 2),
                'final_exam_score' => round($finalExamScore, 2),
                'semester_total' => round($semesterTotal, 2),
                'percentage' => $percentage,
                'status_text' => $statusText,
                'rating' => $rating,
            ];
        });

        $grouped = $data->groupBy('semester_name')->toArray();

        return response()->json([
            'status' => 'success',
            'data' => (object)$grouped
        ]);
    }

    /**
     * Get a specific child's timetable.
     */
    public function getChildTimetable(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة الجدول الأسبوعي للأبناء'], 'لا تملك صلاحية متابعة الجدول الأسبوعي للأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $enrollment = Enrollment::with('division.grade')->where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment || !$enrollment->division) {
            return response()->json(['message' => 'No active enrollment or division found'], 404);
        }

        $activeSemester = \App\Models\Semester::where('is_active', true)
            ->orWhere(function($q) {
                $q->whereDate('start_date', '<=', now())->whereDate('end_date', '>=', now());
            })->first();

        $schedules = \App\Models\MasterTimetable::with(['teacher', 'subject', 'period', 'division.grade'])
            ->where('division_id', $enrollment->division_id)
            ->when($activeSemester, function ($q) use ($activeSemester) {
                return $q->where(function($sq) use ($activeSemester) {
                    $sq->where('semester_id', $activeSemester->id)->orWhereNull('semester_id');
                });
            })
            ->get();

        $timetableGroupGrade = \DB::table('timetable_group_grades')->where('grade_id', $enrollment->division->grade_id)->first();
        $timetableGroupId = $timetableGroupGrade ? $timetableGroupGrade->timetable_group_id : null;

        $academicYear = \App\Models\AcademicYear::where('is_active', 1)->first();
        $workingDays = $academicYear ? $academicYear->working_days : ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

        $breaks = [];
        if ($timetableGroupId) {
            $breakPeriods = \App\Models\DailyPeriod::where('is_break', 1)
                ->where('timetable_group_id', $timetableGroupId)
                ->get();
            
            foreach ($breakPeriods as $period) {
                foreach ($workingDays as $day) {
                    $breaks[] = [
                        'id' => 'break_' . $period->id . '_' . $day,
                        'day_of_week' => $day,
                        'period' => $period,
                        'subject' => ['name' => 'استراحة'],
                        'teacher' => null,
                        'division' => null,
                        'is_break' => true
                    ];
                }
            }
        }

        $schedulesArray = $schedules->toArray();
        $schedulesArray = array_merge($schedulesArray, $breaks);

        return response()->json([
            'status' => 'success',
            'working_days' => $workingDays,
            'data' => $schedulesArray
        ]);
    }

    /**
     * Get a specific child's exam schedules.
     */
    public function getChildExamSchedules(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة جدول اختبارات الأبناء'], 'لا تملك صلاحية متابعة جدول اختبارات الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $enrollment = Enrollment::with('division')->where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            return response()->json(['message' => 'No active enrollment found'], 404);
        }

        $query = \App\Models\ExamScheduleItem::with(['schedule.period', 'subject', 'division.grade'])
            ->whereHas('schedule', fn($q) => $q->where('status', 'published'))
            ->where('division_id', $enrollment->division_id);

        if ((clone $query)->count() === 0 && $enrollment->division?->grade_id) {
            $gradeId = $enrollment->division->grade_id;
            $query = \App\Models\ExamScheduleItem::with(['schedule.period', 'subject', 'division.grade'])
                ->whereHas('schedule', fn($q) => $q->where('status', 'published'))
                ->whereHas('division', fn($q) => $q->where('grade_id', $gradeId));
        }

        if ($request->boolean('upcoming_only')) {
            $query->whereDate('exam_date', '>=', now()->subDays(7));
        }

        $schedules = $query->orderBy('exam_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        if ($schedules->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('student_seat_assignments')) {
            $seats = \App\Models\StudentSeatAssignment::with('hall:id,name,building,floor')
                ->where('enrollment_id', $enrollment->id)
                ->whereIn('exam_schedule_id', $schedules->pluck('schedule_id')->unique())
                ->get()
                ->keyBy('exam_schedule_id');

            $schedules->each(function ($item) use ($seats) {
                $seat = $seats->get($item->schedule_id);
                $item->setAttribute('seat_number', $seat?->seat_number);
                $item->setAttribute('hall_name', $seat?->hall?->name ?? $item->room);
                $item->setAttribute('hall_building', $seat?->hall?->building);
                $item->setAttribute('hall_floor', $seat?->hall?->floor);
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => $schedules
        ]);
    }

    /**
     * Get a specific child's homework/lesson plans.
     */
    public function getChildHomework(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة مهام وواجبات الأبناء'], 'لا تملك صلاحية متابعة مهام وواجبات الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $enrollment = Enrollment::where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            return response()->json(['message' => 'No active enrollment found'], 404);
        }

        $homework = \App\Models\FollowupBook::getCombinedDivisionHomework((int) $enrollment->division_id, $request);

        return response()->json([
            'status' => 'success',
            'data' => $homework
        ]);
    }

    /**
     * Get the student's medical record (Allergies, Chronic Diseases, etc.)
     */
    public function getChildMedicalRecord(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة الملف الطبي والعيادة للأبناء'], 'لا تملك صلاحية متابعة الملف الطبي للأبناء')) {
            return $denied;
        }

        // 1. Security Check: Ensure the child belongs to this parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized access to child data'], 403);
        }

        $medicalRecord = \App\Models\StudentMedicalRecord::where('student_id', $student_id)->first();

        if (!$medicalRecord) {
            return response()->json([
                'status' => 'success',
                'message' => 'لا يوجد ملف طبي مسجل لهذا الطالب',
                'data' => null
            ]);
        }

        // Add BMI dynamically to the response (accessing the accessor)
        $medicalRecord->bmi = $medicalRecord->bmi;

        return response()->json([
            'status' => 'success',
            'data' => $medicalRecord
        ]);
    }

    /**
     * Get the student's clinic visits log
     */
    public function getChildClinicVisits(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة الملف الطبي والعيادة للأبناء'], 'لا تملك صلاحية متابعة زيارات العيادة للأبناء')) {
            return $denied;
        }

        // 1. Security Check: Ensure the child belongs to this parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized access to child data'], 403);
        }

        $visits = \App\Models\ClinicVisit::with('nurse:id,name')
            ->where('student_id', $student_id)
            ->orderBy('visited_at', 'desc')
            ->get()
            ->map(function ($visit) {
                return [
                    'id' => $visit->id,
                    'visited_at' => clone $visit->visited_at,
                    'formatted_date' => $visit->visited_at ? $visit->visited_at->format('Y-m-d g:i A') : null,
                    'symptoms' => $visit->symptoms,
                    'action_taken' => $visit->action_taken,
                    'status' => $visit->status,
                    'nurse_name' => $visit->nurse->name ?? 'غير محدد',
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $visits
        ]);
    }

    /**
     * Update the student's medical record (Allergies, Consent, etc.)
     */
    public function updateChildMedicalRecord(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة الملف الطبي والعيادة للأبناء'], 'لا تملك صلاحية تعديل الملف الطبي للأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // 2. Validate the incoming data
        $validated = $request->validate([
            'height' => 'nullable|numeric|min:30|max:250',
            'weight' => 'nullable|numeric|min:10|max:200',
            'blood_type' => 'nullable|string|max:10',
            'allergies' => 'nullable|string',
            'chronic_diseases' => 'nullable|string',
            'regular_medications' => 'nullable|string',
            'past_surgeries' => 'nullable|string',
            'consent_given' => 'boolean',
        ]);

        // 3. Update or Create the medical record
        $medicalRecord = \App\Models\StudentMedicalRecord::updateOrCreate(
            ['student_id' => $student_id],
            $validated
        );

        // Add BMI dynamically to the response (accessing the accessor)
        $medicalRecord->bmi = $medicalRecord->bmi;

        return response()->json([
            'status' => 'success',
            'message' => 'تم تحديث الملف الطبي بنجاح',
            'data' => $medicalRecord
        ]);
    }

    /**
     * Get the child's discipline records (Violations & Pledges).
     */
    public function getChildDiscipline(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة مخالفات وتعهدات الأبناء'], 'لا تملك صلاحية متابعة مخالفات وتعهدات الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Automatically mark discipline/violation/pledge notifications as seen/read by this parent
        $unreadNotifications = \App\Models\Notification::whereIn('type', ['violation', 'pledge', 'discipline'])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhereJsonContains('target_users', $user->id);
            })
            ->get();
        foreach ($unreadNotifications as $notif) {
            if ($notif->user_id === $user->id && !$notif->is_read) {
                $notif->update(['is_read' => true]);
            }
            \App\Models\UserNotificationRead::firstOrCreate(
                ['user_id' => $user->id, 'notification_id' => $notif->id],
                ['read_at' => now()]
            );
        }

        // Get Violations
        $violations = StudentViolation::with(['violationType', 'supervisor'])
            ->where('student_id', $student_id)
            ->orderBy('violation_date', 'desc')
            ->get()
            ->map(function ($violation) {
                return [
                    'id' => $violation->id,
                    'type' => $violation->violationType ? $violation->violationType->name : 'مخالفة',
                    'degree' => $violation->violationType ? $violation->violationType->degree : null,
                    'date' => Carbon::parse($violation->violation_date)->format('Y-m-d'),
                    'supervisor' => $violation->supervisor ? $violation->supervisor->name : null,
                    'details' => $violation->details,
                    'action_taken' => $violation->action_taken,
                    'status' => $violation->status,
                    'attachment_url' => $violation->attachment_path ? asset('storage/' . $violation->attachment_path) : null,
                ];
            });

        // Get Pledges
        $pledges = StudentPledge::with('violation.violationType')
            ->where('student_id', $student_id)
            ->orderBy('date', 'desc')
            ->get()
            ->map(function ($pledge) {
                return [
                    'id' => $pledge->id,
                    'violation_type' => $pledge->violation && $pledge->violation->violationType ? $pledge->violation->violationType->name : null,
                    'pledge_text' => $pledge->pledge_text,
                    'date' => Carbon::parse($pledge->date)->format('Y-m-d'),
                    'is_signed_by_student' => (bool)$pledge->is_signed_by_student,
                    'is_signed_by_parent' => (bool)$pledge->is_signed_by_parent,
                    'attachment_url' => $pledge->attachment_path ? asset('storage/' . $pledge->attachment_path) : null,
                    'student_signature_url' => $pledge->student_signature_path ? asset('storage/' . $pledge->student_signature_path) : null,
                    'parent_signature_url' => $pledge->parent_signature_path ? asset('storage/' . $pledge->parent_signature_path) : null,
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => [
                'violations' => $violations,
                'pledges' => $pledges,
                'stats' => [
                    'totalViolations' => $violations->count(),
                    'pendingPledges' => $pledges->where('is_signed_by_parent', false)->count(),
                    'resolvedViolations' => $violations->where('status', 'resolved')->count(),
                ],
            ]
        ]);
    }

    /**
     * Parent signs a child's pledge.
     */
    public function signChildPledge(Request $request, $student_id, $pledgeId)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة مخالفات وتعهدات الأبناء'], 'لا تملك صلاحية توقيع تعهدات الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $pledge = StudentPledge::find($pledgeId);

        if (!$pledge) {
            return response()->json(['message' => 'التعهد غير موجود'], 404);
        }

        if ($pledge->student_id != $student_id) {
            return response()->json(['message' => 'التعهد لا يخص هذا الطالب'], 403);
        }

        if ($pledge->is_signed_by_parent) {
            return response()->json(['message' => 'تم توقيع هذا التعهد مسبقاً'], 400);
        }

        $updateData = ['is_signed_by_parent' => true];
        $sigInput = $request->input('signature') ?? $request->input('signature_data');
        if ($sigInput && is_string($sigInput)) {
            $base64 = preg_replace('/^data:image\/\w+;base64,/', '', $sigInput);
            $decoded = base64_decode($base64);
            if ($decoded) {
                $fileName = 'pledges/signatures/parent_' . $pledge->id . '_' . uniqid() . '.png';
                \Illuminate\Support\Facades\Storage::disk('public')->put($fileName, $decoded);
                $updateData['parent_signature_path'] = $fileName;
            }
        }

        $pledge->update($updateData);

        return response()->json([
            'status' => 'success',
            'message' => 'تم توقيع التعهد بنجاح'
        ]);
    }

    /**
     * Get the child's achievements.
     */
    public function getChildAchievements(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة سجل إنجازات الأبناء'], 'لا تملك صلاحية متابعة سجل إنجازات الأبناء')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Automatically mark achievement notifications as seen/read by this parent
        $unreadNotifications = \App\Models\Notification::whereIn('type', ['achievement', 'gamification'])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhereJsonContains('target_users', $user->id);
            })
            ->get();
        foreach ($unreadNotifications as $notif) {
            if ($notif->user_id === $user->id && !$notif->is_read) {
                $notif->update(['is_read' => true]);
            }
            \App\Models\UserNotificationRead::firstOrCreate(
                ['user_id' => $user->id, 'notification_id' => $notif->id],
                ['read_at' => now()]
            );
        }

        $achievements = StudentAchievement::with(['type', 'awardedBy'])
            ->where('student_id', $student_id)
            ->where('status', 'approved')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($achievement) {
                return [
                    'id' => $achievement->id,
                    'title' => $achievement->type ? $achievement->type->name : 'إنجاز',
                    'category' => $achievement->type ? $achievement->type->category : 'عام',
                    'points' => (int) $achievement->points,
                    'date' => Carbon::parse($achievement->created_at)->format('Y-m-d'),
                    'awarded_by' => $achievement->awardedBy ? $achievement->awardedBy->name : 'النظام',
                    'description' => $achievement->description,
                ];
            });

        // Group achievements by category
        $groupedAchievements = $achievements->groupBy('category');

        return response()->json([
            'status' => 'success',
            'data' => [
                'achievements' => $achievements,
                'grouped_achievements' => $groupedAchievements,
                'stats' => [
                    'totalPoints' => $achievements->sum('points'),
                    'totalCount' => $achievements->count(),
                ],
            ]
        ]);
    }

    /**
     * Get the parent summons for a specific child.
     */
    public function getChildSummons(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة استدعاءات وزيارات أولياء الأمور'], 'لا تملك صلاحية متابعة استدعاءات أولياء الأمور')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $summons = ParentSummon::with(['violation.violationType'])
            ->where('student_id', $student_id)
            ->orderBy('summon_date', 'desc')
            ->get()
            ->map(function ($summon) {
                return [
                    'id' => $summon->id,
                    'summon_date' => Carbon::parse($summon->summon_date)->format('Y-m-d'),
                    'reason' => $summon->reason,
                    'status' => $summon->status,
                    'notes' => $summon->notes,
                    'violation' => $summon->violation ? [
                        'id' => $summon->violation->id,
                        'name' => $summon->violation->violationType ? $summon->violation->violationType->name : 'مخالفة',
                        'date' => Carbon::parse($summon->violation->violation_date)->format('Y-m-d'),
                    ] : null,
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $summons
        ]);
    }

    /**
     * Get the digital library items for a specific child's grade.
     */
    public function getChildLibraryItems(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['الدخول للمكتبة الرقمية لولي الأمر', 'عرض المكتبة الرقمية'], 'لا تملك صلاحية الدخول للمكتبة الرقمية')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $enrollment = Enrollment::with('division')->where('student_id', $student_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            $enrollment = Enrollment::with('division')->where('student_id', $student_id)->latest()->first();
        }

        $gradeId = $enrollment?->division?->grade_id;

        $query = LibraryItem::with(['subject', 'uploader'])
            ->where(function($q) use ($gradeId) {
                if ($gradeId) {
                    $q->where('grade_id', $gradeId)
                      ->orWhereNull('grade_id');
                } else {
                    $q->whereNull('grade_id');
                }
            })
            ->where(function($q) {
                // Target audience can be null, 'all', 'students', or 'parents'
                $q->whereNull('target_audience')
                  ->orWhere('target_audience', 'all')
                  ->orWhere('target_audience', 'like', '%students%')
                  ->orWhere('target_audience', 'like', '%parents%');
            });

        // Search query
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter by subject if requested
        if ($request->has('subject_id') && $request->input('subject_id') != 'all') {
            $query->where('subject_id', $request->input('subject_id'));
        }

        // Filter by category
        if ($request->has('category') && $request->input('category') != 'all') {
            $query->where('category', $request->input('category'));
        }

        $items = $query->orderBy('created_at', 'desc')->paginate(15);

        // Transform pagination items cleanly
        $items->getCollection()->transform(function ($item) {
            return [
                'id' => $item->id,
                'title' => $item->title,
                'category' => $item->category,
                'item_type' => $item->item_type,
                'file_url' => $item->file_url,
                'thumbnail_url' => $item->thumbnail_url,
                'subject_name' => $item->subject?->name ?? 'عام',
                'uploader_name' => $item->uploader?->name ?? 'إدارة المدرسة',
                'views_count' => $item->views_count,
                'created_at_formatted' => $item->created_at->format('Y-m-d'),
                'description' => $item->description,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $items
        ]);
    }

    /**
     * Get digital library items for parent (across their children's grades).
     */
    public function getGeneralLibraryItems(Request $request)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['الدخول للمكتبة الرقمية لولي الأمر', 'عرض المكتبة الرقمية'], 'لا تملك صلاحية الدخول للمكتبة الرقمية')) {
            return $denied;
        }

        $childrenIds = $user->children()->pluck('students.id')->toArray();
        $gradeIds = Enrollment::whereIn('student_id', $childrenIds)
            ->with('division')
            ->get()
            ->pluck('division.grade_id')
            ->filter()
            ->unique()
            ->toArray();

        $query = LibraryItem::with(['subject', 'uploader'])
            ->where(function($q) use ($gradeIds) {
                if (!empty($gradeIds)) {
                    $q->whereIn('grade_id', $gradeIds)->orWhereNull('grade_id');
                } else {
                    $q->whereNull('grade_id');
                }
            })
            ->where(function($q) {
                $q->whereNull('target_audience')
                  ->orWhere('target_audience', 'all')
                  ->orWhere('target_audience', 'parents')
                  ->orWhere('target_audience', 'students');
            });

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->has('category') && $request->input('category') != 'all') {
            $query->where('category', $request->input('category'));
        }

        $items = $query->orderBy('created_at', 'desc')->paginate(15);
        $items->getCollection()->transform(function ($item) {
            return [
                'id' => $item->id,
                'title' => $item->title,
                'category' => $item->category,
                'item_type' => $item->item_type,
                'file_url' => $item->file_url,
                'thumbnail_url' => $item->thumbnail_url,
                'subject_name' => $item->subject?->name ?? 'عام',
                'uploader_name' => $item->uploader?->name ?? 'إدارة المدرسة',
                'views_count' => $item->views_count,
                'created_at_formatted' => $item->created_at->format('Y-m-d'),
                'description' => $item->description,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $items
        ]);
    }

    /**
     * Get the parent's visits for a specific child.
     */
    public function getChildVisits(Request $request, $student_id)
    {
        $user = $request->user();
        if ($denied = $this->authorizeParentPermission($user, ['متابعة استدعاءات وزيارات أولياء الأمور'], 'لا تملك صلاحية متابعة زيارات أولياء الأمور')) {
            return $denied;
        }

        // Verify child belongs to parent
        $isChild = $user->children()->where('students.id', $student_id)->exists();
        if (!$isChild) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $visits = ParentVisit::with(['employee:id,name'])
            ->where('student_id', $student_id)
            ->orderBy('visit_date', 'desc')
            ->orderBy('visit_time', 'desc')
            ->get()
            ->map(function ($visit) {
                return [
                    'id' => $visit->id,
                    'visit_date' => Carbon::parse($visit->visit_date)->format('Y-m-d'),
                    'visit_time' => Carbon::parse($visit->visit_time)->format('H:i'),
                    'visitor_name' => $visit->visitor_name,
                    'visitor_relation' => $visit->visitor_relation,
                    'purpose_category' => $visit->purpose_category,
                    'purpose' => $visit->purpose,
                    'status' => $visit->status,
                    'notes' => $visit->notes,
                    'met_with_employee' => $visit->employee ? $visit->employee->name : null,
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $visits
        ]);
    }
}
