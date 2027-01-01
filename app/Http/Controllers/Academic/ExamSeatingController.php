<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\ExamHall;
use App\Models\ExamSchedule;
use App\Models\Semester;
use App\Models\StudentSeatAssignment;
use App\Services\ExamSeatingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExamSeatingController extends Controller
{
    public function __construct(private ExamSeatingService $seatingService)
    {
    }

    public function index(ExamSchedule $examSchedule)
    {
        $branchId = auth()->user()?->branch_id;
        if ($branchId && $examSchedule->period && $examSchedule->period->branch_id !== $branchId) {
            abort(403);
        }

        $examSchedule->load([
            'period.semester.academicYear',
            'items.division.grade:id,name',
            'items.subject:id,name',
        ]);

        $halls = ExamHall::active()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('building')->orderBy('floor')->orderBy('name')
            ->get();

        $assignments = StudentSeatAssignment::with([
            'hall:id,name,building,floor,capacity,effective_capacity',
            'enrollment.student.user:id,name,avatar',
            'enrollment.division.grade:id,name',
        ])
            ->where('exam_schedule_id', $examSchedule->id)
            ->orderBy('hall_id')
            ->orderBy('seat_index')
            ->get();

        $yearId = $examSchedule->period?->semester?->academic_year_id;
        $yearSemesters = $yearId
            ? Semester::where('academic_year_id', $yearId)->orderBy('start_date')->get(['id', 'name'])
            : collect();

        $divisionIds = $examSchedule->items->pluck('division_id')->unique()->values()->all();
        $divisions = Division::with('grade:id,name')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get(['id', 'name', 'grade_id']);

        return Inertia::render('Academic/ExamSchedules/Seating', [
            'examSchedule'     => $examSchedule,
            'halls'            => $halls,
            'assignments'      => $assignments,
            'hallSummary'      => $this->seatingService->buildHallSummary($examSchedule),
            'yearSemesters'    => $yearSemesters,
            'divisions'        => $divisions,
            'scheduleDivIds'   => $divisionIds,
        ]);
    }

    public function generate(Request $request, ExamSchedule $examSchedule)
    {
        $validated = $request->validate([
            'hall_ids'                 => 'required|array|min:1',
            'hall_ids.*'               => 'exists:exam_halls,id',
            'division_ids'             => 'nullable|array',
            'division_ids.*'           => 'exists:divisions,id',
            'strategy'                 => 'required|in:alphabetical,random,interleaved_grades,by_division',
            'start_number'             => 'required|integer|min:1',
            'prefix'                   => 'nullable|string|max:12',
            'padding'                  => 'nullable|integer|min:0|max:6',
            'save_as_semester_default' => 'boolean',
        ]);

        $res = $this->seatingService->generateForSchedule($examSchedule, $validated);

        return redirect()->back()->with(
            'success',
            "تم توزيع {$res['assigned_count']} طالب على {$res['halls_used']} قاعة بنجاح."
        );
    }

    public function copyFromSemester(Request $request, ExamSchedule $examSchedule)
    {
        $validated = $request->validate([
            'source_semester_id' => 'nullable|exists:semesters,id',
        ]);

        $res = $this->seatingService->copyFromSemester($examSchedule, $validated['source_semester_id'] ?? null);

        return redirect()->back()->with(
            'success',
            "تم نسخ {$res['assigned_count']} رقم جلوس من الفصل الدراسي بنجاح."
        );
    }

    public function updateSeat(Request $request, ExamSchedule $examSchedule, StudentSeatAssignment $assignment)
    {
        if ($assignment->exam_schedule_id !== $examSchedule->id) {
            abort(404);
        }

        $validated = $request->validate([
            'hall_id'     => 'required|exists:exam_halls,id',
            'seat_number' => 'required|string|max:40',
        ]);

        $duplicate = StudentSeatAssignment::where('exam_schedule_id', $examSchedule->id)
            ->where('seat_number', $validated['seat_number'])
            ->where('id', '!=', $assignment->id)
            ->exists();

        if ($duplicate) {
            return redirect()->back()->with('error', 'رقم الجلوس مستخدم بالفعل لطالب آخر في هذا الجدول.');
        }

        $assignment->update([
            'hall_id'            => $validated['hall_id'],
            'seat_number'        => $validated['seat_number'],
            'is_manual_override' => true,
        ]);

        return redirect()->back()->with('success', 'تم تحديث مقعد الطالب بنجاح.');
    }

    public function saveCardTheme(Request $request, ExamSchedule $examSchedule)
    {
        $validated = $request->validate([
            'primary_color'   => 'required|string|max:20',
            'accent_color'    => 'nullable|string|max:20',
            'color_by'        => 'required|in:fixed,grade,hall',
            'cards_per_page'  => 'required|in:4,6,8',
            'show_timetable'  => 'boolean',
            'show_photo'      => 'boolean',
            'instructions'    => 'nullable|string|max:500',
        ]);

        $examSchedule->update(['card_theme' => $validated]);

        return redirect()->back()->with('success', 'تم حفظ إعدادات تصميم بطاقات الجلوس بنجاح.');
    }

    public function printSeatCards(Request $request, ExamSchedule $examSchedule)
    {
        $examSchedule->load(['period.semester.academicYear', 'period.branch', 'items.subject:id,name']);

        $query = StudentSeatAssignment::with([
            'hall',
            'enrollment.student.user:id,name,avatar',
            'enrollment.division.grade:id,name',
        ])
            ->where('exam_schedule_id', $examSchedule->id)
            ->orderBy('hall_id')
            ->orderBy('seat_index');

        if ($request->filled('hall_id')) {
            $query->where('hall_id', $request->hall_id);
        }
        if ($request->filled('division_id')) {
            $query->whereHas('enrollment', fn ($q) => $q->where('division_id', $request->division_id));
        }

        $assignments = $query->get();

        // Map division_id => ordered exam items for optional mini timetable inside each card
        $timetableByDivision = $examSchedule->items
            ->sortBy(['exam_date', 'start_time'])
            ->groupBy('division_id')
            ->map(fn ($items) => $items->map(fn ($i) => [
                'subject'    => $i->subject?->name,
                'exam_date'  => $i->exam_date?->format('Y-m-d'),
                'start_time' => $i->start_time ? substr($i->start_time, 0, 5) : null,
                'end_time'   => $i->end_time ? substr($i->end_time, 0, 5) : null,
            ])->values());

        return Inertia::render('Academic/ExamSchedules/PrintSeatCards', [
            'examSchedule'        => $examSchedule,
            'assignments'         => $assignments,
            'timetableByDivision' => $timetableByDivision,
            'schoolName'          => $examSchedule->period?->branch?->name ?? 'مدارس القيم',
            'cardTheme'           => $examSchedule->card_theme ?? [
                'primary_color'  => '#1e5e3a',
                'accent_color'   => '#0f766e',
                'color_by'       => 'fixed',
                'cards_per_page' => 6,
                'show_timetable' => true,
                'show_photo'     => false,
                'instructions'   => 'يرجى إحضار بطاقة الجلوس والحضور قبل بدء الاختبار بـ 15 دقيقة.',
            ],
        ]);
    }

    public function printHallRoster(Request $request, ExamSchedule $examSchedule)
    {
        $examSchedule->load(['period.semester.academicYear', 'period.branch', 'items.subject:id,name']);

        $query = StudentSeatAssignment::with([
            'hall',
            'enrollment.student.user:id,name',
            'enrollment.division.grade:id,name',
        ])
            ->where('exam_schedule_id', $examSchedule->id)
            ->orderBy('hall_id')
            ->orderBy('seat_index');

        if ($request->filled('hall_id')) {
            $query->where('hall_id', $request->hall_id);
        }

        $assignments = $query->get();

        // Map division_id => subject names for mixed-hall clarity
        $subjectsByDivision = $examSchedule->items
            ->groupBy('division_id')
            ->map(fn ($items) => $items->pluck('subject.name')->filter()->unique()->implode('، '));

        return Inertia::render('Academic/ExamSchedules/PrintHallRoster', [
            'examSchedule'       => $examSchedule,
            'hallSummary'        => $this->seatingService->buildHallSummary($examSchedule),
            'assignmentsByHall'  => $assignments->groupBy('hall_id'),
            'subjectsByDivision' => $subjectsByDivision,
            'mode'               => $request->query('mode', 'roster'), // roster | door | labels
            'schoolName'         => $examSchedule->period?->branch?->name ?? 'مدارس القيم',
        ]);
    }
}
