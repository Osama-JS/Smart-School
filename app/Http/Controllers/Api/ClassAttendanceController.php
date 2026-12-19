<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Grade;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\ClassAttendance;
use App\Models\AttendanceLog;
use App\Models\DailyPeriod;
use App\Models\MasterTimetable;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class ClassAttendanceController extends Controller
{
    /**
     * Check whether student attendance can be taken for a period right now.
     * Allowed ONLY on today's date, between period start_time and end_time + 10 minutes.
     */
    private function checkAttendanceWindow(string $date, ?DailyPeriod $period): array
    {
        $now = Carbon::now();
        $targetDate = Carbon::parse($date)->startOfDay();
        $today = Carbon::today();

        if ($targetDate->gt($today)) {
            return [
                'allowed' => false,
                'status' => 'future_date',
                'message' => 'لا يمكن تحضير الطلاب لحصة لم يحن يومها بعد.',
            ];
        }

        if ($targetDate->lt($today)) {
            return [
                'allowed' => false,
                'status' => 'past_date',
                'message' => 'لا يمكن تحضير الطلاب لحصة في يوم سابق.',
            ];
        }

        if (!$period || !$period->start_time || !$period->end_time) {
            return [
                'allowed' => true,
                'status' => 'open',
                'message' => 'التحضير متاح الآن',
            ];
        }

        $startAt = Carbon::parse($today->toDateString() . ' ' . substr($period->start_time, 0, 8));
        $endAt = Carbon::parse($today->toDateString() . ' ' . substr($period->end_time, 0, 8));
        $graceEndAt = (clone $endAt)->addMinutes(10);

        if ($now->lt($startAt)) {
            return [
                'allowed' => false,
                'status' => 'not_started',
                'message' => 'لم يبدأ وقت الحصة بعد (تبدأ الساعة ' . $startAt->format('H:i') . ').',
            ];
        }

        if ($now->gt($graceEndAt)) {
            return [
                'allowed' => false,
                'status' => 'expired',
                'message' => 'انتهى وقت التحضير المسموح لهذه الحصة (هامش 10 دقائق بعد انتهاء الحصة).',
            ];
        }

        $remaining = (int) max(0, $now->diffInMinutes($graceEndAt, false));
        return [
            'allowed' => true,
            'status' => 'open',
            'message' => $now->gt($endAt)
                ? "وقت السماح الإضافي (متبقي {$remaining} د)"
                : "التحضير متاح الآن (متبقي {$remaining} د)",
        ];
    }

    /**
     * Get Teacher's scheduled classes for a selected date (or today).
     */
    public function getTeacherTodaySchedule(Request $request)
    {
        $teacherId = Auth::id();
        $date = $request->query('date', Carbon::today()->toDateString());
        $dayName = Carbon::parse($date)->format('l');

        $daysAr = [
            'Saturday' => 'السبت',
            'Sunday' => 'الأحد',
            'Monday' => 'الإثنين',
            'Tuesday' => 'الثلاثاء',
            'Wednesday' => 'الأربعاء',
            'Thursday' => 'الخميس',
            'Friday' => 'الجمعة',
        ];

        // Fetch the teacher's timetable for the selected date
        $timetables = MasterTimetable::with(['subject', 'division.grade', 'period'])
            ->where('teacher_id', $teacherId)
            ->where('day_of_week', $dayName)
            ->orderBy('period_id')
            ->get();

        $completedCount = 0;

        $formattedTimetables = $timetables->map(function ($tt) use ($date, &$completedCount) {
            $divisionId = $tt->division_id;
            $subjectId = $tt->subject_id;
            $periodId = $tt->period_id;

            // Total students in this division
            $totalStudents = Enrollment::where('division_id', $divisionId)->count();

            // Check existing attendance records for this period on selected date
            $existingRecords = ClassAttendance::where('division_id', $divisionId)
                ->where('subject_id', $subjectId)
                ->where('period_id', $periodId)
                ->whereDate('date', $date)
                ->get();

            $isCompleted = $existingRecords->isNotEmpty();
            if ($isCompleted) {
                $completedCount++;
            }

            $presentCount = $existingRecords->where('status', 'present')->count();
            $absentCount = $existingRecords->where('status', 'absent')->count();
            $lateCount = $existingRecords->where('status', 'late')->count();
            $excusedCount = $existingRecords->where('status', 'excused')->count();

            $periodTime = '';
            $startShort = '';
            $endShort = '';
            if ($tt->period) {
                $startShort = $tt->period->start_time ? substr($tt->period->start_time, 0, 5) : '';
                $endShort = $tt->period->end_time ? substr($tt->period->end_time, 0, 5) : '';
                $periodTime = ($startShort && $endShort) ? "$startShort - $endShort" : ($tt->period->period_name ?? '');
            }

            $window = $this->checkAttendanceWindow($date, $tt->period);

            return [
                'id' => $tt->id,
                'division_id' => $divisionId,
                'division_name' => $tt->division?->name ?? 'شعبة',
                'grade_name' => $tt->division?->grade?->name ?? '',
                'subject_id' => $subjectId,
                'subject_name' => $tt->subject?->name ?? 'مادة',
                'subject_icon' => $tt->subject?->icon ?? null,
                'period_id' => $periodId,
                'period_name' => $tt->period?->period_name ?? "الحصة $periodId",
                'period_time' => $periodTime,
                'start_time' => $startShort,
                'end_time' => $endShort,
                'day_of_week' => $tt->day_of_week,
                'room' => $tt->room ?? '',
                'is_completed' => $isCompleted,
                'is_recorded' => $isCompleted,
                'total_students' => $totalStudents,
                'students_count' => $totalStudents,
                'present_count' => $presentCount,
                'absent_count' => $absentCount,
                'late_count' => $lateCount,
                'excused_count' => $excusedCount,
                'attendance_summary' => [
                    'present' => $presentCount,
                    'absent' => $absentCount,
                    'late' => $lateCount,
                    'excused' => $excusedCount,
                ],
                'can_take_attendance' => $window['allowed'],
                'attendance_window_status' => $window['status'],
                'attendance_window_message' => $window['message'],
            ];
        });

        return response()->json([
            'success' => true,
            'today_date' => $date,
            'today_day_name' => $daysAr[$dayName] ?? $dayName,
            'stats' => [
                'total_periods' => $timetables->count(),
                'completed' => $completedCount,
                'pending' => $timetables->count() - $completedCount,
            ],
            'data' => $formattedTimetables
        ]);
    }

    /**
     * Get students for a specific class period.
     */
    public function getStudents(Request $request)
    {
        $date = $request->input('date', Carbon::today()->toDateString());

        $request->validate([
            'division_id' => 'required|exists:divisions,id',
            'subject_id' => 'required|exists:subjects,id',
            'period_id' => 'required|exists:daily_periods,id',
            'date' => 'nullable|date',
        ]);

        $divisionId = $request->division_id;
        $subjectId = $request->subject_id;
        $periodId = $request->period_id;
        $teacherId = Auth::id();

        // 1. Verify Teacher owns this class for the selected day
        $dayName = Carbon::parse($date)->format('l');
        $ownsClass = MasterTimetable::where('teacher_id', $teacherId)
            ->where('division_id', $divisionId)
            ->where('subject_id', $subjectId)
            ->where('period_id', $periodId)
            ->where('day_of_week', $dayName)
            ->exists();

        if (!$ownsClass) {
            $user = $request->user();
            $isAdmin = $user->role && in_array($user->role->name, [
                'مدير النظام', 'مدير الفرع', 'مدير فرع',
                'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة',
                'وكيل', 'وكيل شؤون الطلاب', 'وكيل مدرسة',
                'موجه', 'موجه تربوي', 'مشرف تربوي',
            ], true);
            if (!$isAdmin) {
                return response()->json(['success' => false, 'message' => 'غير مصرح لك بتحضير هذه الحصة'], 403);
            }
        }

        // 2. Fetch students enrolled in this division
        $enrollments = Enrollment::with('student.user')
            ->where('division_id', $divisionId)
            ->get();

        // 3. Fetch Daily Gate Attendance for the selected date
        $dailyLogs = AttendanceLog::whereIn('user_id', $enrollments->pluck('student.user_id')->filter())
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('user_id');

        // 4. Fetch existing class period attendance for the selected date
        $existingClassAttendances = ClassAttendance::where('division_id', $divisionId)
            ->where('subject_id', $subjectId)
            ->where('period_id', $periodId)
            ->whereDate('date', $date)
            ->get()
            ->keyBy('student_id');

        $studentsList = $enrollments->map(function ($enrollment) use ($dailyLogs, $existingClassAttendances) {
            $studentUser = $enrollment->student?->user;
            if (!$studentUser) return null;

            $userId = $studentUser->id;
            $dailyLog = $dailyLogs->get($userId);
            $classRecord = $existingClassAttendances->get($userId);

            $defaultStatus = ($dailyLog && $dailyLog->status === 'absent') ? 'absent' : 'present';

            return [
                'student_id' => $userId,
                'name' => $studentUser->name,
                'avatar' => $studentUser->avatar ? asset('storage/' . $studentUser->avatar) : null,
                'status' => $classRecord ? $classRecord->status : $defaultStatus,
                'notes' => $classRecord ? ($classRecord->notes ?? '') : '',
                'daily_gate_status' => $dailyLog ? $dailyLog->status : 'present',
                'is_gate_absent' => $dailyLog && $dailyLog->status === 'absent',
                'is_saved' => $classRecord !== null,
            ];
        })->filter()->values();

        $period = DailyPeriod::find($periodId);
        $window = $this->checkAttendanceWindow($date, $period);

        return response()->json([
            'success' => true,
            'today_date' => $date,
            'can_take_attendance' => $window['allowed'],
            'attendance_window_status' => $window['status'],
            'attendance_window_message' => $window['message'],
            'data' => $studentsList
        ]);
    }

    /**
     * Store or update class attendance.
     */
    public function store(Request $request)
    {
        $date = $request->input('date', Carbon::today()->toDateString());

        $request->validate([
            'division_id' => 'required|exists:divisions,id',
            'subject_id' => 'required|exists:subjects,id',
            'period_id' => 'required|exists:daily_periods,id',
            'date' => 'required|date',
            'attendances' => 'required|array',
            'attendances.*.student_id' => 'required|exists:users,id',
            'attendances.*.status' => 'required|in:present,absent,late,excused',
            'attendances.*.notes' => 'nullable|string',
        ]);

        $teacherId = Auth::id();
        $divisionId = $request->division_id;
        $subjectId = $request->subject_id;
        $periodId = $request->period_id;

        // Authorize Teacher ownership
        $dayName = Carbon::parse($date)->format('l');
        $ownsClass = MasterTimetable::where('teacher_id', $teacherId)
            ->where('division_id', $divisionId)
            ->where('subject_id', $subjectId)
            ->where('period_id', $periodId)
            ->where('day_of_week', $dayName)
            ->exists();

        if (!$ownsClass) {
            $user = $request->user();
            $isAdmin = $user->role && in_array($user->role->name, [
                'مدير النظام', 'مدير الفرع', 'مدير فرع',
                'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة',
                'وكيل', 'وكيل شؤون الطلاب', 'وكيل مدرسة',
                'موجه', 'موجه تربوي', 'مشرف تربوي',
            ], true);
            if (!$isAdmin) {
                return response()->json(['success' => false, 'message' => 'غير مصرح لك بتحضير هذه الحصة'], 403);
            }
        }

        $subject = \App\Models\Subject::find($subjectId);
        $period = \App\Models\DailyPeriod::find($periodId);

        // Enforce strict attendance window: period day only, from start_time to end_time + 10 minutes
        $window = $this->checkAttendanceWindow($date, $period);
        if (!$window['allowed']) {
            return response()->json([
                'success' => false,
                'code' => $window['status'],
                'message' => $window['message'],
            ], 422);
        }

        $autoNotifService = app(\App\Services\AutomaticNotificationService::class);

        foreach ($request->attendances as $attendance) {
            $studentId = $attendance['student_id'];
            $status = $attendance['status'];
            $notes = $attendance['notes'] ?? null;

            ClassAttendance::updateOrCreate(
                [
                    'student_id' => $studentId,
                    'division_id' => $divisionId,
                    'subject_id' => $subjectId,
                    'period_id' => $periodId,
                    'date' => $date,
                ],
                [
                    'teacher_id' => $teacherId,
                    'recorder_id' => $teacherId,
                    'status' => $status,
                    'notes' => $notes,
                ]
            );

            // إرسال إشعار فوري لولي الأمر في حال الغياب أو التأخر
            if (in_array($status, ['absent', 'late'])) {
                $student = \App\Models\Student::where('user_id', $studentId)->first();
                if ($student) {
                    $autoNotifService->notifyStudentAbsenceOrLate(
                        $student,
                        $status,
                        $date,
                        $subject?->name,
                        $period?->period_name ?? "الحصة $periodId"
                    );
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'تم حفظ واعتماد تحضير الحصة بنجاح ✅'
        ]);
    }

    /**
     * Get Grades & Periods for generic administrative lookup if needed.
     */
    public function getFormData(Request $request)
    {
        $user = $request->user();
        $branchId = $user->branch_id;

        $gradesQuery = Grade::with(['divisions' => function($q) use ($branchId) {
            if ($branchId) {
                $q->where('branch_id', $branchId);
            }
        }])->when($branchId, fn($q) => $q->where('branch_id', $branchId));

        $grades = $gradesQuery->get();
        $periods = DailyPeriod::orderBy('start_time')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'grades' => $grades,
                'periods' => $periods,
            ]
        ]);
    }
}

