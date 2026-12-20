<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\FollowupBook;
use App\Models\MasterTimetable;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FollowupBookReportController extends Controller
{
    private function authorizeView(): void
    {
        $user = auth()->user();
        $isAllowedRole = $user?->role && in_array($user->role->name, ['مدير النظام', 'مدير الفرع', 'مدير فرع', 'موجه', 'موجه تربوي', 'مشرف تربوي', 'رئيس مجلس الإدارة'], true);
        if (
            !$isAllowedRole
            && !$user?->hasPermission('عرض دفاتر المتابعة')
            && !$user?->hasPermission('إدارة دفاتر المتابعة')
            && !$user?->hasPermission('إدارة التقارير')
        ) {
            abort(403, 'غير مصرح لك بعرض تقرير دفاتر المتابعة.');
        }
    }

    private function syncExpectedRecords(?int $branchId, Carbon $start, Carbon $end): void
    {
        $today = now()->startOfDay();
        $rangeEnd = $end->copy()->startOfDay();
        if ($rangeEnd->gt($today)) {
            $rangeEnd = $today->copy();
        }

        $rangeStart = $start->copy()->startOfDay();
        if ($rangeStart->gt($rangeEnd)) {
            return;
        }

        if ($rangeStart->diffInDays($rangeEnd) > 31) {
            $rangeStart = $rangeEnd->copy()->subDays(31);
        }

        $activeYear = AcademicYear::where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->first() ?? AcademicYear::where('is_active', true)->first();

        $activeYearId = $activeYear?->id;
        $activeSemester = Semester::where('is_active', true)
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->first() ?? Semester::where('is_active', true)->first();

        $workingDays = is_array($activeYear?->working_days) && !empty($activeYear->working_days)
            ? $activeYear->working_days
            : ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

        $timetables = MasterTimetable::with(['teacher:id,branch_id', 'division.grade:id,branch_id'])
            ->when($activeSemester, fn ($q) => $q->where('semester_id', $activeSemester->id))
            ->when($branchId, function ($q) use ($branchId) {
                $q->where(function ($sub) use ($branchId) {
                    $sub->whereHas('teacher', fn ($tq) => $tq->where('branch_id', $branchId))
                        ->orWhereHas('division.grade', fn ($gq) => $gq->where('branch_id', $branchId));
                });
            })
            ->get();

        if ($timetables->isEmpty()) {
            return;
        }

        $existing = FollowupBook::whereBetween('date', [$rangeStart->format('Y-m-d'), $rangeEnd->format('Y-m-d')])
            ->get(['id', 'teacher_id', 'subject_id', 'division_id', 'period_id', 'date']);

        $existingByDate = $existing->groupBy(function (FollowupBook $item) {
            return $item->date instanceof Carbon
                ? $item->date->format('Y-m-d')
                : substr((string) $item->date, 0, 10);
        });

        $nowTimestamp = now()->toDateTimeString();
        $toInsert = [];

        foreach (CarbonPeriod::create($rangeStart, $rangeEnd) as $date) {
            $englishDay = $date->format('l');
            $isWorkingDay = collect($workingDays)->contains(
                fn ($wd) => FollowupBook::matchesDayOfWeek((string) $wd, $englishDay)
            );
            if (!$isWorkingDay) {
                continue;
            }

            $dateStr = $date->format('Y-m-d');
            $dayExisting = $existingByDate->get($dateStr, collect());
            $matchedIds = [];

            $dayLessons = $timetables->filter(function ($tt) use ($englishDay) {
                return $tt->teacher_id
                    && $tt->subject_id
                    && $tt->division_id
                    && FollowupBook::matchesDayOfWeek($tt->day_of_week, $englishDay);
            })->unique(function ($tt) {
                return $tt->teacher_id . '_' . $tt->subject_id . '_' . $tt->division_id . '_' . ($tt->period_id ?? 0);
            });

            foreach ($dayLessons as $tt) {
                $slotCandidates = $dayExisting->filter(function (FollowupBook $item) use ($tt, $matchedIds) {
                    return !isset($matchedIds[$item->id])
                        && (int) $item->teacher_id === (int) $tt->teacher_id
                        && (int) $item->subject_id === (int) $tt->subject_id
                        && (int) $item->division_id === (int) $tt->division_id;
                });

                $match = $tt->period_id
                    ? ($slotCandidates->first(fn (FollowupBook $item) => (int) $item->period_id === (int) $tt->period_id)
                        ?? $slotCandidates->first(fn (FollowupBook $item) => empty($item->period_id)))
                    : $slotCandidates->first();

                if ($match) {
                    $matchedIds[$match->id] = true;
                    continue;
                }

                $toInsert[] = [
                    'teacher_id' => $tt->teacher_id,
                    'subject_id' => $tt->subject_id,
                    'division_id' => $tt->division_id,
                    'period_id' => $tt->period_id ?: null,
                    'branch_id' => $tt->teacher?->branch_id ?? $tt->division?->grade?->branch_id ?? $branchId,
                    'academic_year_id' => $activeYearId,
                    'date' => $dateStr,
                    'upload_source' => 'dashboard',
                    'created_at' => $nowTimestamp,
                    'updated_at' => $nowTimestamp,
                ];
            }
        }

        if (!empty($toInsert)) {
            foreach (array_chunk($toInsert, 500) as $chunk) {
                FollowupBook::insert($chunk);
            }
        }
    }

    private function getReportData(Request $request): array
    {
        $timeLimit = Setting::where('key', 'followup_upload_time_limit')->value('value') ?: '14:00';

        $search = trim((string) $request->input('search', ''));
        $startDateInput = $request->input('start_date');
        $endDateInput = $request->input('end_date');
        $departmentId = $request->input('department_id');
        $employeeId = $request->input('employee_id');
        $statuses = $request->input('statuses');
        $violatorsOnly = filter_var($request->input('violators_only', false), FILTER_VALIDATE_BOOLEAN);

        if (is_string($statuses) && !empty($statuses)) {
            $statusesList = explode(',', $statuses);
        } elseif (is_array($statuses)) {
            $statusesList = $statuses;
        } else {
            $statusesList = ['uploaded', 'late', 'pending'];
        }

        if ($startDateInput && $endDateInput) {
            $startOfPeriod = Carbon::parse($startDateInput)->startOfDay();
            $endOfPeriod = Carbon::parse($endDateInput)->endOfDay();
        } else {
            $startOfPeriod = now()->startOfWeek(Carbon::SATURDAY)->startOfDay();
            $endOfPeriod = $startOfPeriod->copy()->addDays(6)->endOfDay();
        }

        $user = auth()->user();
        $branchId = $user?->branch_id;

        $this->syncExpectedRecords($branchId ? (int) $branchId : null, $startOfPeriod, $endOfPeriod);

        $departments = Department::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->select('id', 'name')
            ->get();

        $scopeService = app(\App\Services\SupervisionScopeService::class);
        $allowedTeacherIds = $user ? $scopeService->getAllowedTeacherUserIds($user) : null;

        $teachersQuery = User::whereHas('role', function ($query) {
                $query->where('name', 'like', '%معلم%')
                    ->orWhere('name', 'Teacher');
            })
            ->when($allowedTeacherIds !== null, fn ($q) => empty($allowedTeacherIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedTeacherIds))
            ->with(['employee.department']);

        if ($branchId) {
            $teachersQuery->where(function ($q) use ($branchId) {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        }

        if ($search !== '') {
            $teachersQuery->where('name', 'like', '%' . $search . '%');
        }

        if ($employeeId) {
            $teachersQuery->where('id', $employeeId);
        }

        if ($departmentId) {
            $teachersQuery->whereHas('employee', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $teachers = $teachersQuery->orderBy('name')->get();
        $teacherIds = $teachers->pluck('id')->toArray();

        $followupsByTeacher = FollowupBook::with(['subject:id,name', 'division.grade:id,name', 'period:id,period_name'])
            ->whereIn('teacher_id', $teacherIds)
            ->whereBetween('date', [$startOfPeriod->format('Y-m-d'), $endOfPeriod->format('Y-m-d')])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('teacher_id');

        $statusLabels = [
            'uploaded' => 'مرفوع في الوقت',
            'late'     => 'مرفوع متأخر',
            'pending'  => 'غير مرفوع (تقصير)',
        ];

        $teachersData = [];
        $deptStatsMap = [];

        $totalExpectedAll = 0;
        $totalDashboardAll = 0;
        $totalAppAll = 0;
        $totalUploadedAll = 0;
        $totalLateAll = 0;
        $totalDeficitAll = 0;
        $violatorTeachersCount = 0;

        foreach ($teachers as $teacher) {
            $deptName = $teacher->employee && $teacher->employee->department
                ? $teacher->employee->department->name
                : 'القسم الأكاديمي';

            $teacherItems = $followupsByTeacher->get($teacher->id, collect());

            $records = [];
            $totalLessons = 0;
            $dashboardUploads = 0;
            $appUploads = 0;
            $uploadedOnTime = 0;
            $lateUploads = 0;
            $deficitCount = 0;

            foreach ($teacherItems as $item) {
                $statusCode = $item->resolveStatus($timeLimit);
                if (!in_array($statusCode, $statusesList, true)) {
                    continue;
                }

                $totalLessons++;
                if ($statusCode === 'pending') {
                    $deficitCount++;
                } else {
                    if ($item->upload_source === 'app') {
                        $appUploads++;
                    } else {
                        $dashboardUploads++;
                    }
                    if ($statusCode === 'late') {
                        $lateUploads++;
                    } else {
                        $uploadedOnTime++;
                    }
                }

                $dateStr = $item->date instanceof Carbon
                    ? $item->date->format('Y-m-d')
                    : substr((string) $item->date, 0, 10);

                $records[] = [
                    'id' => $item->id,
                    'date' => $dateStr,
                    'day' => FollowupBook::arabicDayName(Carbon::parse($dateStr)->format('l')),
                    'subject_name' => $item->subject?->name ?? 'مادة',
                    'grade_name' => $item->division?->grade?->name ?? '',
                    'division_name' => $item->division?->name ?? '',
                    'period_name' => $item->period?->period_name ?? '',
                    'lesson_title' => $item->lesson_title ?: ($statusCode === 'pending' ? 'غير مرفوع' : 'بدون عنوان'),
                    'homework' => $item->homework ?: '',
                    'upload_source' => $item->upload_source ?: 'dashboard',
                    'status_code' => $statusCode,
                    'status' => $statusLabels[$statusCode] ?? $statusCode,
                    'uploaded_at' => $item->uploaded_at ? $item->uploaded_at->format('H:i') : '-',
                ];
            }

            if ($totalLessons === 0) {
                continue;
            }

            if ($violatorsOnly && $deficitCount === 0 && $lateUploads === 0) {
                continue;
            }

            if ($deficitCount > 0 || $lateUploads > 0) {
                $violatorTeachersCount++;
            }

            $totalExpectedAll += $totalLessons;
            $totalDashboardAll += $dashboardUploads;
            $totalAppAll += $appUploads;
            $totalUploadedAll += $uploadedOnTime;
            $totalLateAll += $lateUploads;
            $totalDeficitAll += $deficitCount;

            if (!isset($deptStatsMap[$deptName])) {
                $deptStatsMap[$deptName] = [
                    'name' => $deptName,
                    'uploaded' => 0,
                    'late' => 0,
                    'pending' => 0,
                ];
            }
            $deptStatsMap[$deptName]['uploaded'] += $uploadedOnTime;
            $deptStatsMap[$deptName]['late'] += $lateUploads;
            $deptStatsMap[$deptName]['pending'] += $deficitCount;

            $teachersData[] = [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'employee_name' => $teacher->name,
                'department' => $deptName,
                'total_lessons' => $totalLessons,
                'dashboard_uploads' => $dashboardUploads,
                'app_uploads' => $appUploads,
                'uploaded_on_time' => $uploadedOnTime,
                'late_uploads' => $lateUploads,
                'deficit_count' => $deficitCount,
                'compliance_rate' => $totalLessons > 0 ? (int) round((($dashboardUploads + $appUploads) / $totalLessons) * 100) : 100,
                'records' => $records,
            ];
        }

        usort($teachersData, function ($a, $b) {
            return [$b['deficit_count'], $b['late_uploads'], $b['total_lessons']]
                <=> [$a['deficit_count'], $a['late_uploads'], $a['total_lessons']];
        });

        $allTeachersList = User::whereHas('role', function ($query) {
                $query->where('name', 'like', '%معلم%')
                    ->orWhere('name', 'Teacher');
            })
            ->when($branchId, fn ($q) => $q->where(fn ($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'teachersData' => $teachersData,
            'kpis' => [
                'total_expected' => $totalExpectedAll,
                'total_dashboard' => $totalDashboardAll,
                'total_app' => $totalAppAll,
                'total_uploaded' => $totalUploadedAll,
                'total_late' => $totalLateAll,
                'total_deficit' => $totalDeficitAll,
                'unique_teachers' => $violatorTeachersCount,
                'compliance_rate' => $totalExpectedAll > 0 ? (int) round((($totalDashboardAll + $totalAppAll) / $totalExpectedAll) * 100) : 100,
            ],
            'departmentChartData' => array_values($deptStatsMap),
            'departments' => $departments,
            'allTeachersList' => $allTeachersList,
            'timeLimit' => $timeLimit,
            'periodStart' => $startOfPeriod->format('Y-m-d'),
            'periodEnd' => $endOfPeriod->format('Y-m-d'),
            'branchId' => $branchId,
        ];
    }

    public function report(Request $request)
    {
        $this->authorizeView();

        $data = $this->getReportData($request);

        return Inertia::render('HR/Reports/FollowupBooks', [
            'teachers' => $data['teachersData'],
            'kpis' => $data['kpis'],
            'departmentChartData' => $data['departmentChartData'],
            'departments' => $data['departments'],
            'allTeachers' => $data['allTeachersList'],
            'timeLimit' => $data['timeLimit'],
            'periodStart' => $data['periodStart'],
            'periodEnd' => $data['periodEnd'],
            'filters' => [
                'search' => $request->input('search', ''),
                'start_date' => $request->input('start_date', $data['periodStart']),
                'end_date' => $request->input('end_date', $data['periodEnd']),
                'department_id' => $request->input('department_id', ''),
                'employee_id' => $request->input('employee_id', ''),
                'statuses' => $request->input('statuses', ''),
                'violators_only' => filter_var($request->input('violators_only', false), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $this->authorizeView();

        $data = $this->getReportData($request);
        $teachersData = $data['teachersData'];

        $fileName = 'followup_books_report_' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename={$fileName}",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = [
            'اسم المعلم',
            'القسم',
            'إجمالي الحصص',
            'إجمالي الرفع من لوحة التحكم',
            'إجمالي الرفع من التطبيق',
            'الرفع المتأخر',
            'التقصير',
        ];

        $callback = function () use ($teachersData, $columns) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, $columns);

            foreach ($teachersData as $row) {
                fputcsv($file, [
                    $row['name'],
                    $row['department'],
                    $row['total_lessons'],
                    $row['dashboard_uploads'],
                    $row['app_uploads'],
                    $row['late_uploads'],
                    $row['deficit_count'],
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function downloadPdf(Request $request)
    {
        $this->authorizeView();

        $data = $this->getReportData($request);

        $printSettings = json_decode($request->input('printSettings', '{}'), true) ?: [];
        $paperSize = $printSettings['paperSize'] ?? 'a4';
        $brandColor = $printSettings['brandColor'] ?? '#63a22f';
        $orientation = $printSettings['orientation'] ?? 'portrait';
        $marginSetting = $printSettings['margins'] ?? 'normal';

        $margins = match ($marginSetting) {
            'none' => [0, 0, 0, 0],
            '1cm' => [10, 10, 10, 10],
            '2cm' => [20, 20, 20, 20],
            default => [15, 15, 15, 15],
        };

        $data['printSettings'] = $printSettings;
        $data['brandColor'] = $brandColor;
        $data['watermark'] = $printSettings['watermark'] ?? 'none';
        $data['orientation'] = $orientation;

        $footerHtml = '
            <div style="width: 100%; padding: 0 40px 10px 40px; margin: 0; font-family: tahoma, arial, sans-serif; direction: rtl; box-sizing: border-box;">
                <div style="border-top: 1px solid #e2e8f0; padding-top: 8px; display: flex; justify-content: space-between; align-items: center; width: 100%; font-size: 9px; color: #64748b;">
                    <div style="width: 33%; text-align: right;">
                        <strong style="color: ' . $brandColor . ';">نظام الإدارة الذكية</strong> (Smart School)
                    </div>
                    <div style="width: 33%; text-align: center; color: #94a3b8;">
                        طُبع بتاريخ: ' . now()->format('Y-m-d H:i') . '
                    </div>
                    <div style="width: 33%; text-align: left;">
                        <span style="background-color: #f1f5f9; padding: 4px 10px; border-radius: 12px; font-weight: bold; color: #475569; display: inline-block;">
                            صفحة <span class="pageNumber"></span> / <span class="totalPages"></span>
                        </span>
                    </div>
                </div>
            </div>
        ';

        if (class_exists('\Spatie\LaravelPdf\Facades\Pdf')) {
            try {
                $format = $paperSize;
                if ($orientation === 'landscape' && class_exists('\Spatie\LaravelPdf\Enums\Format')) {
                    $format = \Spatie\LaravelPdf\Enums\Format::tryFrom(strtolower($paperSize)) ?? \Spatie\LaravelPdf\Enums\Format::A4;
                }

                $pdf = \Spatie\LaravelPdf\Facades\Pdf::view('pdf.hr.followup-books', $data)
                    ->format($format)
                    ->margins($margins[0], $margins[1], $margins[2] + 12, $margins[3])
                    ->footerHtml($footerHtml);

                if ($orientation === 'landscape') {
                    $pdf->landscape();
                }

                return $pdf->withBrowsershot(function ($browsershot) {
                    if (PHP_OS_FAMILY === 'Windows') {
                        $chromePaths = [
                            'C:\Program Files\Google\Chrome\Application\chrome.exe',
                            'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
                            'C:\Users\\' . get_current_user() . '\AppData\Local\Google\Chrome\Application\chrome.exe',
                        ];
                        foreach ($chromePaths as $path) {
                            if (file_exists($path)) {
                                $browsershot->setChromePath($path);
                                break;
                            }
                        }
                    } else {
                        $linuxChromePaths = [
                            '/usr/bin/google-chrome',
                            '/usr/bin/google-chrome-stable',
                            '/usr/bin/chromium-browser',
                            '/usr/bin/chromium',
                            '/snap/bin/chromium',
                        ];
                        foreach ($linuxChromePaths as $path) {
                            if (file_exists($path)) {
                                $browsershot->setChromePath($path);
                                break;
                            }
                        }
                        $browsershot->setIncludePath('$PATH:/usr/local/bin:/usr/bin:/bin:/opt/homebrew/bin:/usr/local/nvm/current/bin');
                    }
                    $browsershot->noSandbox()
                        ->showBackground()
                        ->waitUntilNetworkIdle()
                        ->delay(2000);
                })->download('followup_books_report.pdf');
            } catch (\Throwable $e) {
                \Log::warning('FollowupBookReport PDF via Browsershot failed (' . $e->getMessage() . '), falling back to printable view.');
            }
        }

        return response()->view('pdf.hr.followup-books', array_merge($data, ['autoPrint' => true]), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
