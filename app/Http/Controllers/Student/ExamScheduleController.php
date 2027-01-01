<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ExamSchedule;
use App\Models\Student;
use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Inertia\Inertia;

use App\Traits\ResolvesStudent;

class ExamScheduleController extends Controller
{
    use ResolvesStudent;

    public function index(Request $request)
    {
        [$student, $children] = $this->resolveStudent($request);
        
        $divisionIds = [];
        $enrollmentIds = [];

        if ($student) {
            // Get enrollments for this student
            $enrollments = Enrollment::where('student_id', $student->id)->get(['id', 'division_id']);
            $divisionIds = $enrollments->pluck('division_id')->unique()->toArray();
            $enrollmentIds = $enrollments->pluck('id')->toArray();
        }

        if (empty($divisionIds)) {
            $schedules = collect([]);
        } else {
            // Get published schedules that contain items for these divisions
            $schedules = ExamSchedule::published()
            ->with(['period.semester.academicYear', 'items' => function($query) use ($divisionIds) {
                $query->whereIn('division_id', $divisionIds)
                      ->with(['subject', 'division.grade'])->orderBy('exam_date');
            }])
            ->whereHas('items', function($query) use ($divisionIds) {
                $query->whereIn('division_id', $divisionIds);
            })
            ->latest()
            ->get();

            // Attach the student's seat assignment & hall for each schedule if generated
            if (!empty($enrollmentIds) && \Illuminate\Support\Facades\Schema::hasTable('student_seat_assignments')) {
                $seats = \App\Models\StudentSeatAssignment::with('hall:id,name,building,floor')
                    ->whereIn('exam_schedule_id', $schedules->pluck('id'))
                    ->whereIn('enrollment_id', $enrollmentIds)
                    ->get()
                    ->keyBy('exam_schedule_id');

                $schedules->each(function ($schedule) use ($seats) {
                    $seat = $seats->get($schedule->id);
                    $schedule->setAttribute('seat_assignment', $seat ? [
                        'seat_number' => $seat->seat_number,
                        'seat_index'  => $seat->seat_index,
                        'hall_name'   => $seat->hall?->name,
                        'building'    => $seat->hall?->building,
                        'floor'       => $seat->hall?->floor,
                    ] : null);
                });
            }
        }

        return Inertia::render('Student/MyExamSchedule', [
            'schedules' => $schedules,
            'isStudent' => $student ? true : false,
            'children' => $children ?? [],
            'activeChildId' => $student?->id,
        ]);
    }

    public function exportIcs(Request $request, ExamSchedule $examSchedule)
    {
        if ($examSchedule->status !== 'published') {
            abort(403, 'هذا الجدول غير منشور بعد.');
        }

        [$student] = $this->resolveStudent($request);

        $divisionIds = [];
        if ($student) {
            $divisionIds = Enrollment::where('student_id', $student->id)->pluck('division_id')->toArray();
        }

        if (empty($divisionIds)) {
            // Return empty if no divisions
            $examSchedule->setRelation('items', collect([]));
        } else {
            $examSchedule->load(['items' => function($query) use ($divisionIds) {
                $query->whereIn('division_id', $divisionIds)
                      ->with(['subject', 'division.grade'])->orderBy('exam_date')->orderBy('start_time');
            }]);
        }

        $ics = "BEGIN:VCALENDAR\r\n";
        $ics .= "VERSION:2.0\r\n";
        $ics .= "PRODID:-//Smart School//Exam Schedule//AR\r\n";
        $ics .= "CALSCALE:GREGORIAN\r\n";
        $ics .= "METHOD:PUBLISH\r\n";
        $ics .= "X-WR-CALNAME:جدول الاختبارات - {$examSchedule->title}\r\n";
        $ics .= "X-WR-TIMEZONE:Asia/Riyadh\r\n";

        foreach ($examSchedule->items as $item) {
            $startDate = \Carbon\Carbon::parse($item->exam_date);
            if ($item->start_time) {
                $startTime = explode(':', $item->start_time);
                $startDate->setHour($startTime[0])->setMinute($startTime[1]);
            } else {
                $startDate->setHour(8)->setMinute(0); // Default to 8 AM
            }

            $endDate = clone $startDate;
            if ($item->end_time) {
                $endTime = explode(':', $item->end_time);
                $endDate->setHour($endTime[0])->setMinute($endTime[1]);
            } else {
                $endDate->addHours(1)->addMinutes(30); // Default 1.5 hours
            }

            $uid = md5($item->id . time()) . "@smartschool.com";
            $dtStamp = gmdate('Ymd\THis\Z');
            $dtStart = gmdate('Ymd\THis\Z', $startDate->timestamp);
            $dtEnd = gmdate('Ymd\THis\Z', $endDate->timestamp);

            $subject = $item->subject ? $item->subject->name : 'اختبار مادة';
            $room = $item->room ? "القاعة: {$item->room}" : "القاعة: غير محدد";
            $syllabus = $item->syllabus ? "المقرر: {$item->syllabus}" : "";
            
            $description = "{$room}\\n{$syllabus}";
            $description = str_replace(["\r", "\n"], ["", "\\n"], $description); // Clean up for ICS format

            $ics .= "BEGIN:VEVENT\r\n";
            $ics .= "UID:{$uid}\r\n";
            $ics .= "DTSTAMP:{$dtStamp}\r\n";
            $ics .= "DTSTART:{$dtStart}\r\n";
            $ics .= "DTEND:{$dtEnd}\r\n";
            $ics .= "SUMMARY:اختبار {$subject}\r\n";
            $ics .= "DESCRIPTION:{$description}\r\n";
            $ics .= "END:VEVENT\r\n";
        }

        $ics .= "END:VCALENDAR\r\n";

        $filename = "exam_schedule_" . date('Ymd_Hi') . ".ics";

        return Response::make($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function printSchedule(Request $request, ExamSchedule $examSchedule)
    {
        if ($examSchedule->status !== 'published') {
            abort(403, 'هذا الجدول غير منشور بعد.');
        }

        [$student] = $this->resolveStudent($request);

        $divisionIds = [];
        if ($student) {
            $divisionIds = Enrollment::where('student_id', $student->id)->pluck('division_id')->toArray();
        }

        if (empty($divisionIds)) {
            $examSchedule->load(['period.semester.academicYear']);
            $examSchedule->setRelation('items', collect([]));
        } else {
            $examSchedule->load(['period.semester.academicYear', 'items' => function($query) use ($divisionIds) {
                $query->whereIn('division_id', $divisionIds)
                      ->with(['subject', 'division.grade'])->orderBy('exam_date')->orderBy('start_time');
            }]);
        }

        return Inertia::render('Student/PrintExamSchedule', [
            'examSchedule' => $examSchedule,
            'student' => $student,
        ]);
    }
}
