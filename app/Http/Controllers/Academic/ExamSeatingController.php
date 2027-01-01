<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\ExamHall;
use App\Models\ExamSchedule;
use App\Models\Semester;
use App\Models\StudentSeatAssignment;
use App\Services\ExamSeatingService;
use App\Services\Pdf\UnifiedReportPdfService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;

class ExamSeatingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:إدارة الجداول الدراسية|إدارة الدرجات|إدارة النظام'),
        ];
    }

    public function __construct(private ExamSeatingService $seatingService)
    {
    }

    private function authorizeScheduleAccess(ExamSchedule $examSchedule): void
    {
        $user = auth()->user();
        $isGlobal = $user && ($user->role?->name === 'مدير النظام' || $user->isChairman());
        if (!$isGlobal && $user?->branch_id && $examSchedule->period && (int) $examSchedule->period->branch_id !== (int) $user->branch_id) {
            abort(403, 'غير مصرح لك بالوصول إلى توزيع طلاب فرع آخر.');
        }
    }

    public function index(ExamSchedule $examSchedule)
    {
        $this->authorizeScheduleAccess($examSchedule);
        $branchId = $examSchedule->period?->branch_id ?? auth()->user()?->branch_id;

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
            ->withCount(['enrollments as students_count' => function ($q) use ($yearId) {
                $q->where('status', 'active');
                if ($yearId) {
                    $q->where('academic_year_id', $yearId);
                }
            }])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->orderBy('grade_id')
            ->orderBy('name')
            ->get(['id', 'name', 'grade_id']);

        $design = ReportDesignService::getDesignConfig($branchId);

        return Inertia::render('Academic/ExamSchedules/Seating', [
            'examSchedule'         => $examSchedule,
            'halls'                => $halls,
            'assignments'          => $assignments,
            'hallSummary'          => $this->seatingService->buildHallSummary($examSchedule),
            'yearSemesters'        => $yearSemesters,
            'divisions'            => $divisions,
            'scheduleDivIds'       => $divisionIds,
            'suggestedStartNumber' => $this->seatingService->getNextAvailableStartNumber($examSchedule),
            'schoolMeta'           => [
                'school_name' => $design['school_name'] ?? 'مدارس القيم الأهلية',
                'branch_name' => $design['branch_name'] ?? '',
            ],
        ]);
    }

    public function generate(Request $request, ExamSchedule $examSchedule)
    {
        $this->authorizeScheduleAccess($examSchedule);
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
        $this->authorizeScheduleAccess($examSchedule);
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
        $this->authorizeScheduleAccess($examSchedule);
        if ($assignment->exam_schedule_id !== $examSchedule->id) {
            abort(404);
        }

        $validated = $request->validate([
            'hall_id'     => 'required|exists:exam_halls,id',
            'seat_number' => 'required|string|max:40',
        ]);

        $duplicateInSchedule = StudentSeatAssignment::where('exam_schedule_id', $examSchedule->id)
            ->where('seat_number', $validated['seat_number'])
            ->where('id', '!=', $assignment->id)
            ->exists();

        if ($duplicateInSchedule) {
            return redirect()->back()->with('error', 'رقم الجلوس مستخدم بالفعل لطالب آخر في هذا الجدول.');
        }

        $reservedInBranch = $this->seatingService->getReservedSeatNumbersMap($examSchedule, [$assignment->enrollment_id]);
        if (isset($reservedInBranch[$validated['seat_number']])) {
            return redirect()->back()->with('error', 'رقم الجلوس مستخدم بالفعل لطالب آخر في نفس الفرع والفصل الدراسي.');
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
        $this->authorizeScheduleAccess($examSchedule);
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

    private function encodeImageFile(string $path): ?string
    {
        if (!@is_file($path) || !@is_readable($path)) {
            return null;
        }
        $size = @filesize($path);
        if ($size === false || $size <= 0 || $size > 5 * 1024 * 1024) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode($raw);
    }

    private function resolveLogoDataUri(?int $branchId): string
    {
        $design = ReportDesignService::getDesignConfig($branchId);
        $customLogo = $design['logo'] ?? null;

        $candidates = array_filter([
            $customLogo ? public_path('storage/' . ltrim((string) $customLogo, '/')) : null,
            $customLogo ? storage_path('app/public/' . ltrim((string) $customLogo, '/')) : null,
            public_path('images/logo.png'),
            public_path('images/school_logo.png'),
        ]);

        foreach ($candidates as $path) {
            $encoded = $this->encodeImageFile($path);
            if ($encoded !== null) {
                return $encoded;
            }
        }

        return '';
    }

    private function resolveCardTheme(ExamSchedule $examSchedule): array
    {
        return array_merge([
            'primary_color'  => '#1e5e3a',
            'accent_color'   => '#0f766e',
            'color_by'       => 'fixed',
            'cards_per_page' => 6,
            'show_timetable' => true,
            'show_photo'     => false,
            'instructions'   => 'يرجى إحضار بطاقة الجلوس والحضور قبل بدء الاختبار بـ 15 دقيقة.',
        ], is_array($examSchedule->card_theme) ? $examSchedule->card_theme : []);
    }

    public function printSeatCards(Request $request, ExamSchedule $examSchedule)
    {
        $this->authorizeScheduleAccess($examSchedule);
        $examSchedule->load(['period.semester.academicYear', 'period.branch', 'items.subject:id,name']);
        $branchId = $examSchedule->period?->branch_id ?? auth()->user()?->branch_id;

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

        $cardTheme = $this->resolveCardTheme($examSchedule);

        $timetableByDivision = $examSchedule->items
            ->sortBy(['exam_date', 'start_time'])
            ->groupBy('division_id')
            ->map(fn ($items) => $items->map(fn ($i) => [
                'subject'    => $i->subject?->name,
                'exam_date'  => $i->exam_date?->format('Y-m-d'),
                'day_name'   => $i->exam_date ? $i->exam_date->copy()->locale('ar')->translatedFormat('l') : null,
                'start_time' => $i->start_time ? substr($i->start_time, 0, 5) : null,
                'end_time'   => $i->end_time ? substr($i->end_time, 0, 5) : null,
            ])->values()->all())
            ->all();

        $avatarMap = [];
        if (!empty($cardTheme['show_photo'])) {
            foreach ($assignments as $a) {
                $avatar = $a->enrollment?->student?->user?->avatar;
                if (!$avatar) {
                    continue;
                }
                $rel = ltrim((string) $avatar, '/');
                $encoded = $this->encodeImageFile(public_path('storage/' . $rel))
                    ?? $this->encodeImageFile(storage_path('app/public/' . $rel));
                if ($encoded !== null) {
                    $avatarMap[$a->id] = $encoded;
                }
            }
        }

        $filename = 'exam_seat_cards_' . $examSchedule->id . ($request->filled('hall_id') ? '_hall_' . $request->hall_id : '') . '.pdf';

        return UnifiedReportPdfService::download(
            'pdf.academic.exam-seat-cards',
            [
                'branchId'            => $branchId,
                'examSchedule'        => $examSchedule,
                'assignments'         => $assignments,
                'timetableByDivision' => $timetableByDivision,
                'avatarMap'           => $avatarMap,
                'logoSrc'             => $this->resolveLogoDataUri($branchId),
                'cardTheme'           => $cardTheme,
            ],
            $filename,
            $request,
            [
                'margins'    => '1cm',
                'brandColor' => $cardTheme['primary_color'] ?? '#1e5e3a',
            ]
        );
    }

    public function printHallRoster(Request $request, ExamSchedule $examSchedule)
    {
        $this->authorizeScheduleAccess($examSchedule);
        $examSchedule->load([
            'period.semester.academicYear',
            'period.branch',
            'items.subject:id,name',
            'items.division.grade:id,name',
        ]);
        $branchId = $examSchedule->period?->branch_id ?? auth()->user()?->branch_id;
        $cardTheme = $this->resolveCardTheme($examSchedule);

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
        if ($request->filled('division_id')) {
            $query->whereHas('enrollment', fn ($q) => $q->where('division_id', $request->division_id));
        }

        $assignments = $query->get();

        $hallSummary = $this->seatingService->buildHallSummary($examSchedule);
        if ($request->filled('hall_id')) {
            $targetHallId = (int) $request->hall_id;
            $hallSummary = array_values(array_filter(
                $hallSummary,
                fn ($hs) => (int) ($hs['hall_id'] ?? 0) === $targetHallId
            ));
        }

        $subjectsByDivision = $examSchedule->items
            ->groupBy('division_id')
            ->map(fn ($items) => $items->pluck('subject.name')->filter()->unique()->implode('، '))
            ->all();

        $gradeSubjectsSummary = $examSchedule->items
            ->filter(fn ($item) => $item->division?->grade?->name && $item->subject?->name)
            ->groupBy(fn ($item) => $item->division->grade->name)
            ->map(fn ($items) => $items->pluck('subject.name')->filter()->unique()->implode('، '))
            ->all();

        $mode = $request->query('mode', 'roster');
        $hallSuffix = $request->filled('hall_id') ? '_hall_' . $request->hall_id : '';
        $safeBrandColor = $cardTheme['primary_color'] ?? '#1e5e3a';

        if ($mode === 'door') {
            return UnifiedReportPdfService::download(
                'pdf.academic.exam-door-stickers',
                [
                    'branchId'     => $branchId,
                    'examSchedule' => $examSchedule,
                    'hallSummary'  => $hallSummary,
                    'cardTheme'    => $cardTheme,
                    'logoSrc'      => $this->resolveLogoDataUri($branchId),
                ],
                'exam_door_stickers_' . $examSchedule->id . $hallSuffix . '.pdf',
                $request,
                [
                    'margins'    => '1cm',
                    'brandColor' => $safeBrandColor,
                ]
            );
        }

        if ($mode === 'desk') {
            return UnifiedReportPdfService::download(
                'pdf.academic.exam-desk-labels',
                [
                    'branchId'     => $branchId,
                    'examSchedule' => $examSchedule,
                    'assignments'  => $assignments,
                    'cardTheme'    => $cardTheme,
                    'logoSrc'      => $this->resolveLogoDataUri($branchId),
                ],
                'exam_desk_labels_' . $examSchedule->id . $hallSuffix . '.pdf',
                $request,
                [
                    'margins'    => '1cm',
                    'brandColor' => $safeBrandColor,
                ]
            );
        }

        return UnifiedReportPdfService::download(
            'pdf.academic.exam-hall-roster',
            [
                'branchId'             => $branchId,
                'examSchedule'         => $examSchedule,
                'hallSummary'          => $hallSummary,
                'assignmentsByHall'    => $assignments->groupBy('hall_id'),
                'subjectsByDivision'   => $subjectsByDivision,
                'gradeSubjectsSummary' => $gradeSubjectsSummary,
                'cardTheme'            => $cardTheme,
                'logoSrc'              => $this->resolveLogoDataUri($branchId),
            ],
            'exam_hall_roster_' . $examSchedule->id . $hallSuffix . '.pdf',
            $request,
            [
                'margins'    => '1cm',
                'brandColor' => $safeBrandColor,
            ]
        );
    }
}
