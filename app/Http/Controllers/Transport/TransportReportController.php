<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\Division;
use App\Models\FeeType;
use App\Models\FinanceSetting;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportTrip;
use App\Models\TransportTripAttendance;
use App\Models\TransportVehicle;
use App\Services\ReportDesignService;
use App\Support\TransportPdfPresenter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransportReportController extends Controller
{
    use ResolvesTransportBranch;

    private const DIRECTION_LABELS = [
        'round_trip' => 'ذهاب وعودة',
        'pickup_only' => 'ذهاب فقط',
        'dropoff_only' => 'عودة فقط',
    ];

    private const ATTENDANCE_STATUS_LABELS = [
        'pending' => 'انتظار',
        'boarded' => 'صعد الحافلة',
        'dropped_off' => 'نزل بأمان',
        'absent' => 'غائب',
    ];

    private const DOC_STATUS_LABELS = [
        'valid' => 'سارية',
        'expiring_soon' => 'قريبة الانتهاء',
        'expired' => 'منتهية',
        'missing' => 'غير محدد',
    ];

    private const SUBSCRIPTION_STATUS_LABELS = [
        'active' => 'نشط',
        'suspended' => 'معلق',
        'cancelled' => 'ملغي',
    ];

    private const VEHICLE_STATUS_LABELS = [
        'active' => 'نشطة',
        'inactive' => 'متوقفة',
    ];

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $routes = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with([
                'vehicle:id,bus_number,school_bus_number,plate_number,capacity',
                'zone:id,name',
                'driver.employee.user:id,name',
            ])
            ->withCount('activeSubscriptions')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get();

        $trips = TransportTrip::withoutGlobalScope('branch_isolation')
            ->with('route:id,name')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderByDesc('trip_date')
            ->limit(30)
            ->get(['id', 'route_id', 'trip_date', 'period', 'status']);

        $vehicles = $this->getDocumentsVehicles($branchId);
        $docsExpired = $vehicles->where('documents_alert_status', TransportVehicle::DOC_EXPIRED)->count();
        $docsExpiringSoon = $vehicles->where('documents_alert_status', TransportVehicle::DOC_EXPIRING_SOON)->count();

        $totalCapacity = (int) $routes->sum(fn ($r) => (int) ($r->vehicle?->capacity ?? 0));
        $totalSubscriptions = (int) $routes->sum(fn ($r) => (int) $r->active_subscriptions_count);
        $occupancyPct = $totalCapacity > 0 ? round(($totalSubscriptions / $totalCapacity) * 100, 1) : 0;

        $summary = [
            'routes_count' => $routes->count(),
            'total_capacity' => $totalCapacity,
            'total_subscriptions' => $totalSubscriptions,
            'occupancy_pct' => $occupancyPct,
            'docs_expired' => $docsExpired,
            'docs_expiring_soon' => $docsExpiringSoon,
            'docs_issues' => $docsExpired + $docsExpiringSoon,
        ];

        $sections = Section::where('branch_id', $branchId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $grades = Grade::where('branch_id', $branchId)
            ->orderBy('name')
            ->get(['id', 'name', 'section_id']);

        $divisions = Division::where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get(['id', 'name', 'grade_id']);

        $reportVehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderBy('bus_number')
            ->get(['id', 'bus_number', 'school_bus_number', 'plate_number']);

        return Inertia::render('Transport/Reports/Index', [
            'routes' => $routes,
            'trips' => $trips,
            'vehicles' => $reportVehicles,
            'sections' => $sections,
            'grades' => $grades,
            'divisions' => $divisions,
            'currencySymbol' => $this->resolveCurrencySymbol($branchId),
            'summary' => $summary,
            'defaultDates' => [
                'from' => Carbon::today()->subDays(7)->toDateString(),
                'to' => Carbon::today()->toDateString(),
            ],
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function excelData(Request $request, string $report): JsonResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);
        $design = ReportDesignService::getDesignConfig($branchId);
        $currency = $this->resolveCurrencySymbol($branchId);

        $meta = [
            'school_name' => $design['school_name'] ?? 'مدارس القيم الأهلية',
            'branch_name' => $design['branch_name'] ?? '',
            'department' => 'إدارة النقل والمواصلات',
            'logo_url' => '/images/logo.png',
            'currency' => $currency,
            'exported_at' => now()->format('Y-m-d H:i'),
            'filters' => [],
        ];

        $signatures = ['مسؤول النقل والمواصلات', 'مشرف الحركة / المراجعة', $design['sig3_title'] ?? 'اعتماد / مدير الفرع'];

        $dateTone = static function ($date): ?string {
            if (empty($date)) {
                return null;
            }
            $c = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
            $today = Carbon::today();
            if ($c->lt($today)) {
                return 'danger';
            }
            if ($c->lte($today->copy()->addDays(30))) {
                return 'warning';
            }
            return null;
        };

        $docTone = static fn (?string $s): string => match ($s) {
            'valid' => 'success',
            'expiring_soon' => 'warning',
            'expired' => 'danger',
            default => 'neutral',
        };

        $attTone = static fn (?string $s): string => match ($s) {
            'dropped_off' => 'success',
            'boarded' => 'info',
            'absent' => 'danger',
            default => 'neutral',
        };

        $subTone = static fn (?string $s): string => match ($s) {
            'active' => 'success',
            'suspended' => 'warning',
            'cancelled' => 'danger',
            default => 'neutral',
        };

        $dirTone = static fn (?string $d): string => match ($d) {
            'round_trip' => 'info',
            'pickup_only' => 'success',
            'dropoff_only' => 'warning',
            default => 'neutral',
        };

        $vehTone = static fn (?string $s): string => match ($s) {
            'active' => 'success',
            'maintenance' => 'warning',
            default => 'neutral',
        };

        $todayStr = date('Y-m-d');

        switch ($report) {
            case 'roster':
                $routeId = $request->integer('route_id');
                $rows = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
                    ->with([
                        'student.user:id,name,phone',
                        'route.vehicle:id,bus_number,plate_number',
                        'pickupStop:id,name,sort_order,morning_time',
                        'dropoffStop:id,name,sort_order,evening_time',
                    ])
                    ->where('branch_id', $branchId)
                    ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                    ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
                    ->when($routeId > 0, fn ($q) => $q->where('route_id', $routeId))
                    ->get()
                    ->sortBy(fn ($sub) => [
                        $sub->route_id,
                        $sub->pickupStop?->sort_order ?? PHP_INT_MAX,
                        $sub->seat_number ?? 'zzz',
                        $sub->id,
                    ])
                    ->values();

                $routeCount = $rows->pluck('route_id')->unique()->count();
                $totalFee = (float) $rows->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
                if ($routeId > 0 && $rows->first()?->route?->name) {
                    $meta['filters'][] = 'المسار: ' . $rows->first()->route->name;
                } else {
                    $meta['filters'][] = 'جميع المسارات';
                }

                $sheets = [[
                    'name' => 'كشف الركاب',
                    'columns' => [
                        ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                        ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                        ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 11, 'align' => 'center'],
                        ['key' => 'student', 'header' => 'الطالب', 'type' => 'text', 'width' => 26, 'align' => 'right'],
                        ['key' => 'phone', 'header' => 'الهاتف', 'type' => 'phone', 'width' => 14, 'align' => 'center'],
                        ['key' => 'direction', 'header' => 'الاتجاه', 'type' => 'badge', 'width' => 14, 'align' => 'center'],
                        ['key' => 'pickup', 'header' => 'محطة الصعود', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                        ['key' => 'dropoff', 'header' => 'محطة النزول', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                        ['key' => 'seat', 'header' => 'المقعد', 'type' => 'text', 'width' => 9, 'align' => 'center'],
                        ['key' => 'agreed_fee', 'header' => "الرسوم ({$currency})", 'type' => 'currency', 'width' => 15, 'align' => 'left', 'sum' => true],
                    ],
                    'rows' => $rows->values()->map(fn ($sub, $i) => [
                        'idx' => $i + 1,
                        'route' => $sub->route?->name ?? '—',
                        'bus' => $sub->route?->vehicle?->bus_number ?? '—',
                        'student' => $sub->student?->user?->name ?? ('#' . $sub->student_id),
                        'phone' => (string) ($sub->student?->user?->phone ?? ''),
                        'direction' => self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                        'pickup' => $sub->pickupStop?->name ?? '—',
                        'dropoff' => $sub->dropoffStop?->name ?? '—',
                        'seat' => (string) ($sub->seat_number ?? '—'),
                        'agreed_fee' => (float) ($sub->agreed_fee ?? 0),
                        '_cellTones' => ['direction' => $dirTone($sub->direction)],
                    ])->all(),
                    'totals' => ['labelCol' => 0, 'label' => 'الإجمالي العام', 'formulas' => ['agreed_fee' => 'sum']],
                ]];

                if ($routeCount > 1) {
                    $sheets[] = [
                        'name' => 'ملخص المسارات',
                        'columns' => [
                            ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                            ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 26, 'align' => 'right'],
                            ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'count', 'header' => 'عدد الركاب', 'type' => 'number', 'width' => 13, 'align' => 'center', 'sum' => true],
                            ['key' => 'fees', 'header' => "إجمالي الرسوم ({$currency})", 'type' => 'currency', 'width' => 18, 'align' => 'left', 'sum' => true],
                        ],
                        'rows' => $rows->groupBy('route_id')->values()->map(fn ($g, $i) => [
                            'idx' => $i + 1,
                            'route' => $g->first()->route?->name ?? '—',
                            'bus' => $g->first()->route?->vehicle?->bus_number ?? '—',
                            'count' => $g->count(),
                            'fees' => (float) $g->sum(fn ($s) => (float) ($s->agreed_fee ?? 0)),
                        ])->all(),
                        'totals' => ['labelCol' => 0, 'label' => 'الإجمالي', 'formulas' => ['count' => 'sum', 'fees' => 'sum']],
                    ];
                }

                return response()->json([
                    'report' => 'roster',
                    'filename' => "transport_roster_{$todayStr}",
                    'title' => 'كشف ركاب المسارات',
                    'subtitle' => 'قائمة الطلبة المشتركين النشطين مرتبة حسب المحطات وأرقام المقاعد',
                    'orientation' => 'landscape',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'عدد المسارات', 'value' => $routeCount, 'tone' => 'slate'],
                        ['label' => 'إجمالي الركاب', 'value' => $rows->count(), 'tone' => 'brand'],
                        ['label' => 'إجمالي الرسوم', 'value' => number_format($totalFee, 2) . ' ' . $currency, 'tone' => 'emerald'],
                    ],
                    'sheets' => $sheets,
                    'signatures' => $signatures,
                ]);

            case 'occupancy':
                $routes = TransportRoute::withoutGlobalScope('branch_isolation')
                    ->with(['vehicle:id,bus_number,plate_number,capacity', 'zone:id,name', 'driver.employee.user:id,name'])
                    ->withCount('activeSubscriptions')
                    ->where('branch_id', $branchId)
                    ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                    ->orderBy('name')
                    ->get();

                $totalCap = (int) $routes->sum(fn ($r) => (int) ($r->vehicle?->capacity ?? 0));
                $totalSub = (int) $routes->sum(fn ($r) => (int) $r->active_subscriptions_count);
                $totalRem = max(0, $totalCap - $totalSub);
                $overallPct = $totalCap > 0 ? round(($totalSub / $totalCap) * 100, 1) : 0;

                return response()->json([
                    'report' => 'occupancy',
                    'filename' => "transport_occupancy_{$todayStr}",
                    'title' => 'تقرير إشغال الحافلات والمسارات',
                    'subtitle' => 'تحليل الطاقة الاستيعابية والمقاعد المشغولة والشاغرة لكل مسار وحافلة',
                    'orientation' => 'portrait',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'إجمالي السعة', 'value' => $totalCap, 'tone' => 'slate'],
                        ['label' => 'إجمالي المشتركين', 'value' => $totalSub, 'tone' => 'brand'],
                        ['label' => 'المقاعد المتبقية', 'value' => $totalRem, 'tone' => 'emerald'],
                        ['label' => 'نسبة الإشغال العامة', 'value' => $overallPct . '%', 'tone' => $overallPct >= 95 ? 'rose' : ($overallPct >= 85 ? 'amber' : 'emerald')],
                    ],
                    'sheets' => [[
                        'name' => 'إشغال الحافلات',
                        'columns' => [
                            ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                            ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 24, 'align' => 'right'],
                            ['key' => 'zone', 'header' => 'المنطقة', 'type' => 'text', 'width' => 16, 'align' => 'right'],
                            ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 11, 'align' => 'center'],
                            ['key' => 'driver', 'header' => 'السائق', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                            ['key' => 'capacity', 'header' => 'السعة', 'type' => 'number', 'width' => 10, 'align' => 'center', 'sum' => true],
                            ['key' => 'subscribers', 'header' => 'المشتركون', 'type' => 'number', 'width' => 11, 'align' => 'center', 'sum' => true],
                            ['key' => 'remaining', 'header' => 'المتبقي', 'type' => 'number', 'width' => 10, 'align' => 'center', 'sum' => true],
                            ['key' => 'pct', 'header' => 'نسبة الإشغال', 'type' => 'percent', 'width' => 13, 'align' => 'center'],
                        ],
                        'rows' => $routes->values()->map(function ($route, $i) {
                            $cap = (int) ($route->vehicle?->capacity ?? 0);
                            $cnt = (int) $route->active_subscriptions_count;
                            $rem = $cap > 0 ? max(0, $cap - $cnt) : 0;
                            $ratio = $cap > 0 ? round($cnt / $cap, 4) : 0;
                            $rowTone = $ratio >= 1 ? 'danger' : ($ratio >= 0.9 ? 'warning' : null);
                            return [
                                'idx' => $i + 1,
                                'route' => $route->name,
                                'zone' => $route->zone?->name ?? '—',
                                'bus' => $route->vehicle?->bus_number ?? '—',
                                'driver' => $route->driver?->employee?->user?->name ?? '—',
                                'capacity' => $cap,
                                'subscribers' => $cnt,
                                'remaining' => $rem,
                                'pct' => $ratio,
                                '_rowTone' => $rowTone,
                                '_cellTones' => ['pct' => $ratio >= 1 ? 'danger' : ($ratio >= 0.9 ? 'warning' : 'success')],
                            ];
                        })->all(),
                        'totals' => [
                            'labelCol' => 0,
                            'label' => 'الإجمالي العام',
                            'formulas' => [
                                'capacity' => 'sum',
                                'subscribers' => 'sum',
                                'remaining' => 'sum',
                                'pct' => ['type' => 'ratio', 'numKey' => 'subscribers', 'denKey' => 'capacity'],
                            ],
                        ],
                    ]],
                    'signatures' => $signatures,
                ]);

            case 'trip-attendance':
                $data = $this->getTripAttendanceRange($request, $branchId);
                $summary = $data['summary'];
                $meta['filters'][] = 'من: ' . $data['dateFrom'] . ' إلى: ' . $data['dateTo'];
                $total = max((int) ($summary['total'] ?? 0), 1);

                return response()->json([
                    'report' => 'trip-attendance',
                    'filename' => "transport_trip_attendance_{$todayStr}",
                    'title' => 'كشف الحضور والانصراف للمشتركين في الباصات',
                    'subtitle' => 'سجل تفصيلي لعمليات الصعود والنزول خلال الفترة المحددة',
                    'orientation' => 'landscape',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'إجمالي السجلات', 'value' => $summary['total'], 'tone' => 'brand'],
                        ['label' => 'نزل بأمان', 'value' => $summary['dropped_off'], 'tone' => 'emerald'],
                        ['label' => 'صعد الحافلة', 'value' => $summary['boarded'], 'tone' => 'slate'],
                        ['label' => 'غائب', 'value' => $summary['absent'], 'tone' => $summary['absent'] > 0 ? 'rose' : 'slate'],
                        ['label' => 'نسبة الحضور', 'value' => $summary['attendance_pct'] . '%', 'tone' => $summary['attendance_pct'] >= 90 ? 'emerald' : 'amber'],
                    ],
                    'sheets' => [
                        [
                            'name' => 'كشف الحضور والانصراف',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                                ['key' => 'date', 'header' => 'التاريخ', 'type' => 'date', 'width' => 12, 'align' => 'center'],
                                ['key' => 'period', 'header' => 'الفترة', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                                ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                                ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                                ['key' => 'student', 'header' => 'الطالب', 'type' => 'text', 'width' => 24, 'align' => 'right'],
                                ['key' => 'stop', 'header' => 'المحطة', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'status', 'header' => 'الحالة', 'type' => 'badge', 'width' => 13, 'align' => 'center'],
                                ['key' => 'boarded_at', 'header' => 'وقت الصعود', 'type' => 'text', 'width' => 16, 'align' => 'center'],
                                ['key' => 'dropped_at', 'header' => 'وقت النزول', 'type' => 'text', 'width' => 16, 'align' => 'center'],
                                ['key' => 'notes', 'header' => 'ملاحظات', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                            ],
                            'rows' => $data['rows']->values()->map(fn ($row, $i) => [
                                'idx' => $i + 1,
                                'date' => optional($row->trip?->trip_date)->format('Y-m-d') ?? '—',
                                'period' => TransportPdfPresenter::periodLabel($row->trip?->period),
                                'route' => $row->trip?->route?->name ?? '—',
                                'bus' => $row->trip?->vehicle?->bus_number ?? '—',
                                'student' => $row->student?->user?->name ?? ('#' . $row->student_id),
                                'stop' => $row->stop?->name ?? '—',
                                'status' => self::ATTENDANCE_STATUS_LABELS[$row->status] ?? $row->status,
                                'boarded_at' => optional($row->boarded_at)->format('Y-m-d H:i') ?? '—',
                                'dropped_at' => optional($row->dropped_at)->format('Y-m-d H:i') ?? '—',
                                'notes' => $row->notes ?? '',
                                '_cellTones' => ['status' => $attTone($row->status)],
                            ])->all(),
                        ],
                        [
                            'name' => 'ملخص الحالات',
                            'columns' => [
                                ['key' => 'label', 'header' => 'الحالة', 'type' => 'badge', 'width' => 20, 'align' => 'center'],
                                ['key' => 'count', 'header' => 'العدد', 'type' => 'number', 'width' => 14, 'align' => 'center', 'sum' => true],
                                ['key' => 'pct', 'header' => 'النسبة', 'type' => 'percent', 'width' => 14, 'align' => 'center'],
                            ],
                            'rows' => [
                                ['label' => 'نزل بأمان', 'count' => (int) $summary['dropped_off'], 'pct' => round($summary['dropped_off'] / $total, 4), '_cellTones' => ['label' => 'success']],
                                ['label' => 'صعد الحافلة', 'count' => (int) $summary['boarded'], 'pct' => round($summary['boarded'] / $total, 4), '_cellTones' => ['label' => 'info']],
                                ['label' => 'غائب', 'count' => (int) $summary['absent'], 'pct' => round($summary['absent'] / $total, 4), '_cellTones' => ['label' => 'danger']],
                                ['label' => 'انتظار', 'count' => (int) $summary['pending'], 'pct' => round($summary['pending'] / $total, 4), '_cellTones' => ['label' => 'neutral']],
                            ],
                            'totals' => ['labelCol' => 0, 'label' => 'الإجمالي', 'formulas' => ['count' => 'sum']],
                        ],
                    ],
                    'signatures' => $signatures,
                ]);

            case 'trip-single':
                $tripId = $request->integer('trip_id');
                $trip = TransportTrip::withoutGlobalScope('branch_isolation')
                    ->with([
                        'route:id,name,code',
                        'vehicle:id,bus_number,plate_number',
                        'driver.employee.user:id,name',
                        'attendant.employee.user:id,name',
                        'attendances.student.user:id,name',
                        'attendances.stop:id,name,sort_order',
                    ])
                    ->findOrFail($tripId);

                $this->authorizeTransportBranch($trip->branch_id);

                $attendances = $trip->attendances
                    ->sortBy(fn ($att) => [$att->stop?->sort_order ?? PHP_INT_MAX, $att->id])
                    ->values();

                $periodLabel = TransportPdfPresenter::periodLabel($trip->period);
                $meta['filters'] = [
                    'التاريخ: ' . (optional($trip->trip_date)->format('Y-m-d') ?? '—'),
                    'الفترة: ' . $periodLabel,
                    'الحافلة: ' . ($trip->vehicle?->bus_number ?? '—'),
                    'السائق: ' . ($trip->driver?->employee?->user?->name ?? '—'),
                    'المشرف: ' . ($trip->attendant?->employee?->user?->name ?? '—'),
                ];

                return response()->json([
                    'report' => 'trip-single',
                    'filename' => "transport_trip_{$trip->id}_{$todayStr}",
                    'title' => 'تقرير حضور الرحلة — ' . ($trip->route?->name ?? '—') . " ({$periodLabel})",
                    'subtitle' => 'سجل الصعود والنزول وتأكيد خلو الحافلة من الطلاب',
                    'orientation' => 'portrait',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'إجمالي الركاب', 'value' => $attendances->count(), 'tone' => 'brand'],
                        ['label' => 'نزل بأمان', 'value' => $attendances->where('status', 'dropped_off')->count(), 'tone' => 'emerald'],
                        ['label' => 'صعد الحافلة', 'value' => $attendances->where('status', 'boarded')->count(), 'tone' => 'slate'],
                        ['label' => 'غائب', 'value' => $attendances->where('status', 'absent')->count(), 'tone' => $attendances->where('status', 'absent')->count() > 0 ? 'rose' : 'slate'],
                        ['label' => 'خلو الحافلة', 'value' => $trip->all_students_cleared ? 'تم التأكيد' : 'لم يُؤكَّد', 'tone' => $trip->all_students_cleared ? 'emerald' : 'amber'],
                    ],
                    'sheets' => [[
                        'name' => 'حضور الرحلة',
                        'columns' => [
                            ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                            ['key' => 'student', 'header' => 'الطالب', 'type' => 'text', 'width' => 26, 'align' => 'right'],
                            ['key' => 'stop', 'header' => 'المحطة', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                            ['key' => 'status', 'header' => 'الحالة', 'type' => 'badge', 'width' => 14, 'align' => 'center'],
                            ['key' => 'boarded_at', 'header' => 'وقت الصعود', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'dropped_at', 'header' => 'وقت النزول', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'notes', 'header' => 'ملاحظات', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                        ],
                        'rows' => $attendances->map(fn ($att, $i) => [
                            'idx' => $i + 1,
                            'student' => $att->student?->user?->name ?? ('#' . $att->student_id),
                            'stop' => $att->stop?->name ?? '—',
                            'status' => self::ATTENDANCE_STATUS_LABELS[$att->status] ?? $att->status,
                            'boarded_at' => optional($att->boarded_at)->format('H:i') ?? '—',
                            'dropped_at' => optional($att->dropped_at)->format('H:i') ?? '—',
                            'notes' => $att->notes ?? '',
                            '_cellTones' => ['status' => $attTone($att->status)],
                        ])->all(),
                    ]],
                    'signatures' => ['سائق الحافلة', 'مشرف الحافلة (تأكيد الخلو)', 'مسؤول النقل والمواصلات'],
                ]);

            case 'documents':
                $alertFilter = $request->input('status');
                $vehicles = $this->getDocumentsVehicles($branchId, $alertFilter);
                $validCount = $vehicles->where('documents_alert_status', 'valid')->count();
                $expiringCount = $vehicles->where('documents_alert_status', 'expiring_soon')->count();
                $expiredCount = $vehicles->where('documents_alert_status', 'expired')->count();
                $isAlert = $expiredCount > 0 || in_array($alertFilter, ['expired', 'issues'], true);
                if ($alertFilter) {
                    $meta['filters'][] = 'التصفية: ' . match ($alertFilter) {
                        'issues' => 'المنتهية والقريبة من الانتهاء',
                        'expired' => 'المنتهية فقط',
                        'expiring_soon' => 'قريبة الانتهاء فقط',
                        default => $alertFilter,
                    };
                }

                return response()->json([
                    'report' => 'documents',
                    'filename' => "transport_documents_{$todayStr}",
                    'title' => 'تقرير صلاحية وثائق الحافلات والسائقين',
                    'subtitle' => 'متابعة انتهاء بطاقات التشغيل والتراخيص والتأمين ورخص قيادة السائقين',
                    'orientation' => 'landscape',
                    'accent' => $isAlert ? 'danger' : 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'إجمالي الحافلات', 'value' => $vehicles->count(), 'tone' => 'slate'],
                        ['label' => 'سارية الصلاحية', 'value' => $validCount, 'tone' => 'emerald'],
                        ['label' => 'قريبة الانتهاء', 'value' => $expiringCount, 'tone' => $expiringCount > 0 ? 'amber' : 'slate'],
                        ['label' => 'منتهية الصلاحية', 'value' => $expiredCount, 'tone' => $expiredCount > 0 ? 'rose' : 'slate'],
                    ],
                    'sheets' => [[
                        'name' => 'صلاحية الوثائق',
                        'columns' => [
                            ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                            ['key' => 'bus', 'header' => 'رقم الحافلة', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'school_bus', 'header' => 'الرقم المدرسي', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'plate', 'header' => 'رقم اللوحة', 'type' => 'text', 'width' => 13, 'align' => 'center'],
                            ['key' => 'card_no', 'header' => 'رقم البطاقة', 'type' => 'text', 'width' => 13, 'align' => 'center'],
                            ['key' => 'card_exp', 'header' => 'انتهاء البطاقة', 'type' => 'date', 'width' => 14, 'align' => 'center'],
                            ['key' => 'card_status', 'header' => 'حالة البطاقة', 'type' => 'badge', 'width' => 13, 'align' => 'center'],
                            ['key' => 'lic_exp', 'header' => 'انتهاء الرخصة', 'type' => 'date', 'width' => 14, 'align' => 'center'],
                            ['key' => 'ins_exp', 'header' => 'انتهاء التأمين', 'type' => 'date', 'width' => 14, 'align' => 'center'],
                            ['key' => 'driver', 'header' => 'السائق', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                            ['key' => 'drv_lic_exp', 'header' => 'انتهاء رخصة السائق', 'type' => 'date', 'width' => 15, 'align' => 'center'],
                            ['key' => 'overall', 'header' => 'الحالة العامة', 'type' => 'badge', 'width' => 14, 'align' => 'center'],
                        ],
                        'rows' => $vehicles->values()->map(function ($v, $i) use ($dateTone, $docTone) {
                            $st = $v->documents_alert_status ?? 'missing';
                            return [
                                'idx' => $i + 1,
                                'bus' => $v->bus_number ?? '—',
                                'school_bus' => $v->school_bus_number ?? '—',
                                'plate' => $v->plate_number ?? '—',
                                'card_no' => $v->card_number ?? '—',
                                'card_exp' => optional($v->card_expiry_date)->format('Y-m-d') ?? '—',
                                'card_status' => self::DOC_STATUS_LABELS[$v->card_status] ?? $v->card_status,
                                'lic_exp' => optional($v->license_expiry_date)->format('Y-m-d') ?? '—',
                                'ins_exp' => optional($v->insurance_expiry_date)->format('Y-m-d') ?? '—',
                                'driver' => $v->driver?->employee?->user?->name ?? '—',
                                'drv_lic_exp' => optional($v->driver?->license_expiry_date)->format('Y-m-d') ?? '—',
                                'overall' => self::DOC_STATUS_LABELS[$st] ?? $st,
                                '_rowTone' => $st === 'expired' ? 'danger' : ($st === 'expiring_soon' ? 'warning' : null),
                                '_cellTones' => array_filter([
                                    'card_exp' => $dateTone($v->card_expiry_date),
                                    'lic_exp' => $dateTone($v->license_expiry_date),
                                    'ins_exp' => $dateTone($v->insurance_expiry_date),
                                    'drv_lic_exp' => $dateTone($v->driver?->license_expiry_date),
                                    'card_status' => $docTone($v->card_status),
                                    'overall' => $docTone($st),
                                ]),
                            ];
                        })->all(),
                    ]],
                    'signatures' => $signatures,
                ]);

            case 'vehicles':
                $vehicles = $this->getVehiclesDirectory($branchId, $request->input('status'));
                $activeCount = $vehicles->where('status', 'active')->count();
                $inactiveCount = $vehicles->count() - $activeCount;
                $totalCap = (int) $vehicles->sum('capacity');

                return response()->json([
                    'report' => 'vehicles',
                    'filename' => "transport_vehicles_{$todayStr}",
                    'title' => 'كشف بيانات الباصات والسائقين',
                    'subtitle' => 'دليل الأسطول المدرسي الشامل مع بيانات الكروت والتراخيص والتأمين والمسارات',
                    'orientation' => 'landscape',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'إجمالي الحافلات', 'value' => $vehicles->count(), 'tone' => 'brand'],
                        ['label' => 'نشطة', 'value' => $activeCount, 'tone' => 'emerald'],
                        ['label' => 'متوقفة / صيانة', 'value' => $inactiveCount, 'tone' => $inactiveCount > 0 ? 'amber' : 'slate'],
                        ['label' => 'إجمالي السعة', 'value' => $totalCap, 'tone' => 'slate'],
                    ],
                    'sheets' => [[
                        'name' => 'دليل الحافلات',
                        'columns' => [
                            ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 5, 'align' => 'center'],
                            ['key' => 'bus', 'header' => 'رقم الحافلة', 'type' => 'text', 'width' => 11, 'align' => 'center'],
                            ['key' => 'school_bus', 'header' => 'المدرسي', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                            ['key' => 'plate', 'header' => 'رقم اللوحة', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'model', 'header' => 'الموديل', 'type' => 'text', 'width' => 15, 'align' => 'right'],
                            ['key' => 'year', 'header' => 'سنة الصنع', 'type' => 'number', 'width' => 9, 'align' => 'center'],
                            ['key' => 'capacity', 'header' => 'السعة', 'type' => 'number', 'width' => 8, 'align' => 'center', 'sum' => true],
                            ['key' => 'card_no', 'header' => 'رقم الكرت', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'card_place', 'header' => 'مكان الإصدار', 'type' => 'text', 'width' => 12, 'align' => 'right'],
                            ['key' => 'card_issue', 'header' => 'تاريخ الإصدار', 'type' => 'date', 'width' => 12, 'align' => 'center'],
                            ['key' => 'card_exp', 'header' => 'انتهاء الكرت', 'type' => 'date', 'width' => 12, 'align' => 'center'],
                            ['key' => 'lic_exp', 'header' => 'انتهاء الرخصة', 'type' => 'date', 'width' => 12, 'align' => 'center'],
                            ['key' => 'ins_exp', 'header' => 'انتهاء التأمين', 'type' => 'date', 'width' => 12, 'align' => 'center'],
                            ['key' => 'driver', 'header' => 'السائق', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                            ['key' => 'job_grade', 'header' => 'الدرجة الوظيفية', 'type' => 'text', 'width' => 14, 'align' => 'right'],
                            ['key' => 'driver_phone', 'header' => 'هاتف السائق', 'type' => 'phone', 'width' => 13, 'align' => 'center'],
                            ['key' => 'drv_lic', 'header' => 'رخصة القيادة', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                            ['key' => 'drv_lic_exp', 'header' => 'انتهاء رخصة القيادة', 'type' => 'date', 'width' => 13, 'align' => 'center'],
                            ['key' => 'routes', 'header' => 'المسارات المرتبطة', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                            ['key' => 'status', 'header' => 'الحالة', 'type' => 'badge', 'width' => 10, 'align' => 'center'],
                        ],
                        'rows' => $vehicles->values()->map(fn ($v, $i) => [
                            'idx' => $i + 1,
                            'bus' => $v->bus_number ?? '',
                            'school_bus' => $v->school_bus_number ?? '',
                            'plate' => $v->plate_number ?? '',
                            'model' => $v->model ?? '',
                            'year' => $v->manufacture_year ?? '',
                            'capacity' => (int) ($v->capacity ?? 0),
                            'card_no' => $v->card_number ?? '',
                            'card_place' => $v->card_issue_place ?? '',
                            'card_issue' => optional($v->card_issue_date)->format('Y-m-d') ?? '',
                            'card_exp' => optional($v->card_expiry_date)->format('Y-m-d') ?? '',
                            'lic_exp' => optional($v->license_expiry_date)->format('Y-m-d') ?? '',
                            'ins_exp' => optional($v->insurance_expiry_date)->format('Y-m-d') ?? '',
                            'driver' => $v->driver?->employee?->user?->name ?? '',
                            'job_grade' => $v->driver?->employee?->jobGrade?->name ?? '',
                            'driver_phone' => (string) ($v->driver?->emergency_phone ?: ($v->driver?->employee?->user?->phone ?? '')),
                            'drv_lic' => $v->driver?->license_number ?? '',
                            'drv_lic_exp' => optional($v->driver?->license_expiry_date)->format('Y-m-d') ?? '',
                            'routes' => $v->routes->pluck('name')->implode('، '),
                            'status' => self::VEHICLE_STATUS_LABELS[$v->status] ?? $v->status,
                            '_cellTones' => array_filter([
                                'card_exp' => $dateTone($v->card_expiry_date),
                                'lic_exp' => $dateTone($v->license_expiry_date),
                                'ins_exp' => $dateTone($v->insurance_expiry_date),
                                'drv_lic_exp' => $dateTone($v->driver?->license_expiry_date),
                                'status' => $vehTone($v->status),
                            ]),
                        ])->all(),
                        'totals' => ['labelCol' => 0, 'label' => 'الإجمالي', 'formulas' => ['capacity' => 'sum']],
                    ]],
                    'signatures' => $signatures,
                ]);

            case 'subscribers-fees':
                $routeId = $request->integer('route_id');
                $status = $request->input('status', StudentTransportSubscription::STATUS_ACTIVE);
                $subs = $this->getSubscribersWithFees($branchId, $academicYearId, $routeId, $status);
                $totalFee = (float) $subs->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
                $grouped = $subs->groupBy('route_id');
                $meta['filters'][] = 'الحالة: ' . (self::SUBSCRIPTION_STATUS_LABELS[$status] ?? 'الكل');

                $groups = $grouped->values()->map(function ($items) use ($dirTone, $subTone) {
                    $first = $items->first();
                    $routeName = $first->route?->name ?? ('مسار #' . $first->route_id);
                    $busNumber = $first->route?->vehicle?->bus_number ?? '—';
                    return [
                        'title' => "المسار: {$routeName}  |  الحافلة: {$busNumber}  |  عدد الطلاب: {$items->count()}",
                        'subtotalLabel' => "إجمالي المسار ({$items->count()} طالب)",
                        'rows' => $items->values()->map(function ($sub, $i) use ($dirTone, $subTone) {
                            $div = $this->resolveSubscriptionDivision($sub);
                            return [
                                'idx' => $i + 1,
                                'student' => $sub->student?->user?->name ?? ('#' . $sub->student_id),
                                'grade' => trim(implode(' — ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—',
                                'phone' => (string) ($sub->student?->user?->phone ?? ''),
                                'direction' => self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                                'pickup' => $sub->pickupStop?->name ?? '—',
                                'seat' => (string) ($sub->seat_number ?? '—'),
                                'agreed_fee' => (float) ($sub->agreed_fee ?? 0),
                                'start_date' => optional($sub->start_date)->format('Y-m-d') ?? '—',
                                'status' => self::SUBSCRIPTION_STATUS_LABELS[$sub->status] ?? $sub->status,
                                '_cellTones' => [
                                    'direction' => $dirTone($sub->direction),
                                    'status' => $subTone($sub->status),
                                ],
                            ];
                        })->all(),
                    ];
                })->all();

                return response()->json([
                    'report' => 'subscribers-fees',
                    'filename' => "transport_subscribers_fees_{$todayStr}",
                    'title' => 'كشف المشتركين في الباصات مع الرسوم',
                    'subtitle' => "مجمّع حسب المسار والحافلة مع الرسوم المتفق عليها ({$currency}) والمجاميع الفرعية والإجمالية",
                    'orientation' => 'landscape',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'عدد المسارات', 'value' => $grouped->count(), 'tone' => 'slate'],
                        ['label' => 'إجمالي المشتركين', 'value' => $subs->count(), 'tone' => 'brand'],
                        ['label' => 'إجمالي الرسوم', 'value' => number_format($totalFee, 2) . ' ' . $currency, 'tone' => 'emerald'],
                    ],
                    'sheets' => [
                        [
                            'name' => 'المشتركون والرسوم',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                                ['key' => 'student', 'header' => 'الطالب', 'type' => 'text', 'width' => 25, 'align' => 'right'],
                                ['key' => 'grade', 'header' => 'المرحلة / الصف / الشعبة', 'type' => 'text', 'width' => 24, 'align' => 'right'],
                                ['key' => 'phone', 'header' => 'الهاتف', 'type' => 'phone', 'width' => 14, 'align' => 'center'],
                                ['key' => 'direction', 'header' => 'الاتجاه', 'type' => 'badge', 'width' => 13, 'align' => 'center'],
                                ['key' => 'pickup', 'header' => 'محطة الصعود', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'seat', 'header' => 'المقعد', 'type' => 'text', 'width' => 8, 'align' => 'center'],
                                ['key' => 'agreed_fee', 'header' => "الرسوم ({$currency})", 'type' => 'currency', 'width' => 15, 'align' => 'left', 'sum' => true],
                                ['key' => 'start_date', 'header' => 'تاريخ البدء', 'type' => 'date', 'width' => 12, 'align' => 'center'],
                                ['key' => 'status', 'header' => 'الحالة', 'type' => 'badge', 'width' => 10, 'align' => 'center'],
                            ],
                            'groups' => $groups,
                            'totals' => ['labelCol' => 0, 'label' => 'الإجمالي العام', 'formulas' => ['agreed_fee' => 'sum']],
                        ],
                        [
                            'name' => 'ملخص المسارات',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                                ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 26, 'align' => 'right'],
                                ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 12, 'align' => 'center'],
                                ['key' => 'count', 'header' => 'المشتركون', 'type' => 'number', 'width' => 12, 'align' => 'center', 'sum' => true],
                                ['key' => 'fees', 'header' => "إجمالي الرسوم ({$currency})", 'type' => 'currency', 'width' => 18, 'align' => 'left', 'sum' => true],
                            ],
                            'rows' => $grouped->values()->map(fn ($items, $i) => [
                                'idx' => $i + 1,
                                'route' => $items->first()->route?->name ?? '—',
                                'bus' => $items->first()->route?->vehicle?->bus_number ?? '—',
                                'count' => $items->count(),
                                'fees' => (float) $items->sum(fn ($s) => (float) ($s->agreed_fee ?? 0)),
                            ])->all(),
                            'totals' => ['labelCol' => 0, 'label' => 'الإجمالي العام', 'formulas' => ['count' => 'sum', 'fees' => 'sum']],
                        ],
                    ],
                    'signatures' => $signatures,
                ]);

            case 'subscribers-by-grade':
                $subs = $this->getSubscribersByGrade(
                    $branchId,
                    $academicYearId,
                    $request->integer('section_id'),
                    $request->integer('grade_id'),
                    $request->integer('division_id'),
                    $request->integer('route_id')
                );
                $grouped = $subs->groupBy(function ($sub) {
                    $div = $this->resolveSubscriptionDivision($sub);
                    $label = trim(implode(' — ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name])));
                    return $label !== '' ? $label : 'غير محدد الصف/الشعبة';
                });

                return response()->json([
                    'report' => 'subscribers-by-grade',
                    'filename' => "transport_subscribers_by_grade_{$todayStr}",
                    'title' => 'كشف المشتركين في الباصات حسب الصف والشعبة',
                    'subtitle' => 'توزيع طلبة النقل المدرسي حسب المرحلة والصف والشعبة',
                    'orientation' => 'landscape',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'عدد الصفوف / الشعب', 'value' => $grouped->count(), 'tone' => 'slate'],
                        ['label' => 'إجمالي المشتركين', 'value' => $subs->count(), 'tone' => 'brand'],
                    ],
                    'sheets' => [
                        [
                            'name' => 'المشتركون حسب الصف',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                                ['key' => 'group', 'header' => 'المرحلة / الصف / الشعبة', 'type' => 'text', 'width' => 24, 'align' => 'right'],
                                ['key' => 'student', 'header' => 'الطالب', 'type' => 'text', 'width' => 25, 'align' => 'right'],
                                ['key' => 'phone', 'header' => 'الهاتف', 'type' => 'phone', 'width' => 14, 'align' => 'center'],
                                ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                                ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                                ['key' => 'direction', 'header' => 'الاتجاه', 'type' => 'badge', 'width' => 13, 'align' => 'center'],
                                ['key' => 'pickup', 'header' => 'محطة الصعود', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'dropoff', 'header' => 'محطة النزول', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'seat', 'header' => 'المقعد', 'type' => 'text', 'width' => 8, 'align' => 'center'],
                            ],
                            'rows' => $subs->values()->map(function ($sub, $i) use ($dirTone) {
                                $div = $this->resolveSubscriptionDivision($sub);
                                $label = trim(implode(' — ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: 'غير محدد';
                                return [
                                    'idx' => $i + 1,
                                    'group' => $label,
                                    'student' => $sub->student?->user?->name ?? ('#' . $sub->student_id),
                                    'phone' => (string) ($sub->student?->user?->phone ?? ''),
                                    'route' => $sub->route?->name ?? '—',
                                    'bus' => $sub->route?->vehicle?->bus_number ?? '—',
                                    'direction' => self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                                    'pickup' => $sub->pickupStop?->name ?? '—',
                                    'dropoff' => $sub->dropoffStop?->name ?? '—',
                                    'seat' => (string) ($sub->seat_number ?? '—'),
                                    '_cellTones' => ['direction' => $dirTone($sub->direction)],
                                ];
                            })->all(),
                        ],
                        [
                            'name' => 'ملخص الصفوف والشعب',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                                ['key' => 'group', 'header' => 'المرحلة / الصف / الشعبة', 'type' => 'text', 'width' => 30, 'align' => 'right'],
                                ['key' => 'count', 'header' => 'عدد المشتركين', 'type' => 'number', 'width' => 15, 'align' => 'center', 'sum' => true],
                            ],
                            'rows' => $grouped->map(fn ($items, $label) => ['group' => $label, 'count' => $items->count()])
                                ->values()
                                ->map(fn ($r, $i) => ['idx' => $i + 1, ...$r])
                                ->all(),
                            'totals' => ['labelCol' => 0, 'label' => 'الإجمالي', 'formulas' => ['count' => 'sum']],
                        ],
                    ],
                    'signatures' => $signatures,
                ]);

            case 'subscribers-detailed':
                $subs = $this->getDetailedSubscribers($branchId, $academicYearId, [
                    'route_id' => $request->integer('route_id'),
                    'vehicle_id' => $request->integer('vehicle_id'),
                    'section_id' => $request->integer('section_id'),
                    'grade_id' => $request->integer('grade_id'),
                    'division_id' => $request->integer('division_id'),
                    'direction' => (string) $request->input('direction', ''),
                    'status' => (string) $request->input('status', StudentTransportSubscription::STATUS_ACTIVE),
                ]);
                $totalFee = (float) $subs->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
                $grouped = $subs->groupBy('route_id');

                return response()->json([
                    'report' => 'subscribers-detailed',
                    'filename' => "transport_subscribers_detailed_{$todayStr}",
                    'title' => 'كشف المشتركين بالباصات (تفصيلي)',
                    'subtitle' => 'البيانات الكاملة للمسارات والطاقم والطلبة وأولياء الأمور والمحطات والرسوم',
                    'orientation' => 'landscape',
                    'accent' => 'brand',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'إجمالي المسارات', 'value' => $grouped->count(), 'tone' => 'slate'],
                        ['label' => 'إجمالي المشتركين', 'value' => $subs->count(), 'tone' => 'brand'],
                        ['label' => 'إجمالي الرسوم', 'value' => number_format($totalFee, 2) . ' ' . $currency, 'tone' => 'emerald'],
                    ],
                    'sheets' => [
                        [
                            'name' => 'الكشف التفصيلي',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 5, 'align' => 'center'],
                                ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'zone', 'header' => 'المنطقة', 'type' => 'text', 'width' => 14, 'align' => 'right'],
                                ['key' => 'bus', 'header' => 'رقم الحافلة', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                                ['key' => 'school_bus', 'header' => 'المدرسي', 'type' => 'text', 'width' => 9, 'align' => 'center'],
                                ['key' => 'plate', 'header' => 'رقم اللوحة', 'type' => 'text', 'width' => 11, 'align' => 'center'],
                                ['key' => 'driver', 'header' => 'السائق', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'driver_phone', 'header' => 'هاتف السائق', 'type' => 'phone', 'width' => 13, 'align' => 'center'],
                                ['key' => 'attendant', 'header' => 'مشرف الحافلة', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                                ['key' => 'student', 'header' => 'الطالب', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                                ['key' => 'student_phone', 'header' => 'هاتف الطالب', 'type' => 'phone', 'width' => 13, 'align' => 'center'],
                                ['key' => 'parent', 'header' => 'ولي الأمر', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                                ['key' => 'parent_phone', 'header' => 'هاتف ولي الأمر', 'type' => 'phone', 'width' => 13, 'align' => 'center'],
                                ['key' => 'section', 'header' => 'المرحلة', 'type' => 'text', 'width' => 12, 'align' => 'right'],
                                ['key' => 'grade', 'header' => 'الصف', 'type' => 'text', 'width' => 12, 'align' => 'right'],
                                ['key' => 'division', 'header' => 'الشعبة', 'type' => 'text', 'width' => 8, 'align' => 'center'],
                                ['key' => 'direction', 'header' => 'الاتجاه', 'type' => 'badge', 'width' => 12, 'align' => 'center'],
                                ['key' => 'pickup', 'header' => 'محطة الصعود', 'type' => 'text', 'width' => 16, 'align' => 'right'],
                                ['key' => 'pickup_time', 'header' => 'وقت الصعود', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                                ['key' => 'dropoff', 'header' => 'محطة النزول', 'type' => 'text', 'width' => 16, 'align' => 'right'],
                                ['key' => 'dropoff_time', 'header' => 'وقت النزول', 'type' => 'text', 'width' => 10, 'align' => 'center'],
                                ['key' => 'seat', 'header' => 'المقعد', 'type' => 'text', 'width' => 7, 'align' => 'center'],
                                ['key' => 'agreed_fee', 'header' => "الرسوم ({$currency})", 'type' => 'currency', 'width' => 14, 'align' => 'left', 'sum' => true],
                                ['key' => 'start_date', 'header' => 'البدء', 'type' => 'date', 'width' => 11, 'align' => 'center'],
                                ['key' => 'end_date', 'header' => 'الانتهاء', 'type' => 'date', 'width' => 11, 'align' => 'center'],
                                ['key' => 'status', 'header' => 'الحالة', 'type' => 'badge', 'width' => 10, 'align' => 'center'],
                                ['key' => 'notes', 'header' => 'ملاحظات', 'type' => 'text', 'width' => 18, 'align' => 'right'],
                            ],
                            'rows' => $subs->values()->map(function ($sub, $i) use ($dirTone, $subTone) {
                                $div = $this->resolveSubscriptionDivision($sub);
                                $parent = $sub->student?->parents?->first();
                                return [
                                    'idx' => $i + 1,
                                    'route' => $sub->route?->name ?? '',
                                    'zone' => $sub->route?->zone?->name ?? '',
                                    'bus' => $sub->route?->vehicle?->bus_number ?? '',
                                    'school_bus' => $sub->route?->vehicle?->school_bus_number ?? '',
                                    'plate' => $sub->route?->vehicle?->plate_number ?? '',
                                    'driver' => $sub->route?->driver?->employee?->user?->name ?? '',
                                    'driver_phone' => (string) ($sub->route?->driver?->emergency_phone ?: ($sub->route?->driver?->employee?->user?->phone ?? '')),
                                    'attendant' => $sub->route?->attendant?->employee?->user?->name ?? '',
                                    'student' => $sub->student?->user?->name ?? '',
                                    'student_phone' => (string) ($sub->student?->user?->phone ?? ''),
                                    'parent' => $parent?->name ?? '',
                                    'parent_phone' => (string) ($parent?->phone ?? ''),
                                    'section' => $div?->grade?->section?->name ?? '',
                                    'grade' => $div?->grade?->name ?? '',
                                    'division' => $div?->name ?? '',
                                    'direction' => self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                                    'pickup' => $sub->pickupStop?->name ?? '',
                                    'pickup_time' => $sub->pickupStop?->morning_time ? substr($sub->pickupStop->morning_time, 0, 5) : '',
                                    'dropoff' => $sub->dropoffStop?->name ?? '',
                                    'dropoff_time' => $sub->dropoffStop?->evening_time ? substr($sub->dropoffStop->evening_time, 0, 5) : '',
                                    'seat' => (string) ($sub->seat_number ?? ''),
                                    'agreed_fee' => (float) ($sub->agreed_fee ?? 0),
                                    'start_date' => optional($sub->start_date)->format('Y-m-d') ?? '',
                                    'end_date' => optional($sub->end_date)->format('Y-m-d') ?? '',
                                    'status' => self::SUBSCRIPTION_STATUS_LABELS[$sub->status] ?? $sub->status,
                                    'notes' => $sub->notes ?? '',
                                    '_cellTones' => [
                                        'direction' => $dirTone($sub->direction),
                                        'status' => $subTone($sub->status),
                                    ],
                                ];
                            })->all(),
                            'totals' => ['labelCol' => 0, 'label' => 'الإجمالي العام', 'formulas' => ['agreed_fee' => 'sum']],
                        ],
                        [
                            'name' => 'ملخص المسارات والطاقم',
                            'columns' => [
                                ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                                ['key' => 'route', 'header' => 'المسار', 'type' => 'text', 'width' => 24, 'align' => 'right'],
                                ['key' => 'bus', 'header' => 'الحافلة', 'type' => 'text', 'width' => 11, 'align' => 'center'],
                                ['key' => 'driver', 'header' => 'السائق', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                                ['key' => 'attendant', 'header' => 'المشرف', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                                ['key' => 'count', 'header' => 'المشتركون', 'type' => 'number', 'width' => 11, 'align' => 'center', 'sum' => true],
                                ['key' => 'fees', 'header' => "إجمالي الرسوم ({$currency})", 'type' => 'currency', 'width' => 16, 'align' => 'left', 'sum' => true],
                            ],
                            'rows' => $grouped->values()->map(fn ($items, $i) => [
                                'idx' => $i + 1,
                                'route' => $items->first()->route?->name ?? '—',
                                'bus' => $items->first()->route?->vehicle?->bus_number ?? '—',
                                'driver' => $items->first()->route?->driver?->employee?->user?->name ?? '—',
                                'attendant' => $items->first()->route?->attendant?->employee?->user?->name ?? '—',
                                'count' => $items->count(),
                                'fees' => (float) $items->sum(fn ($s) => (float) ($s->agreed_fee ?? 0)),
                            ])->all(),
                            'totals' => ['labelCol' => 0, 'label' => 'الإجمالي', 'formulas' => ['count' => 'sum', 'fees' => 'sum']],
                        ],
                    ],
                    'signatures' => $signatures,
                ]);

            case 'unassigned-fees':
                $rows = $this->getUnassignedWithTransportFees($branchId, $academicYearId, [
                    'section_id' => $request->integer('section_id'),
                    'grade_id' => $request->integer('grade_id'),
                    'division_id' => $request->integer('division_id'),
                    'fee_mode' => (string) $request->input('fee_mode', 'all'),
                ]);
                $totalBilled = (float) $rows->sum('billed_fee');
                $flagged = $rows->where('has_transport_flag', true)->count();

                return response()->json([
                    'report' => 'unassigned-fees',
                    'filename' => "transport_unassigned_fees_{$todayStr}",
                    'title' => 'كشف الطلاب غير الموزعين وعليهم رسوم مواصلات',
                    'subtitle' => 'تقرير رقابي لمطابقة الفواتير المالية مع التسكين الفعلي على مسارات الحافلات',
                    'orientation' => 'landscape',
                    'accent' => 'danger',
                    'meta' => $meta,
                    'kpis' => [
                        ['label' => 'الطلاب غير الموزعين', 'value' => $rows->count(), 'tone' => $rows->count() > 0 ? 'rose' : 'emerald'],
                        ['label' => 'علامة نقل بالملف', 'value' => $flagged, 'tone' => $flagged > 0 ? 'amber' : 'slate'],
                        ['label' => 'إجمالي الرسوم المفوترة', 'value' => number_format($totalBilled, 2) . ' ' . $currency, 'tone' => 'brand'],
                    ],
                    'sheets' => [[
                        'name' => 'طلاب غير موزعين',
                        'columns' => [
                            ['key' => 'idx', 'header' => '#', 'type' => 'number', 'width' => 6, 'align' => 'center'],
                            ['key' => 'student_name', 'header' => 'الطالب', 'type' => 'text', 'width' => 24, 'align' => 'right'],
                            ['key' => 'grade_label', 'header' => 'المرحلة / الصف / الشعبة', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                            ['key' => 'student_phone', 'header' => 'هاتف الطالب', 'type' => 'phone', 'width' => 13, 'align' => 'center'],
                            ['key' => 'parent_name', 'header' => 'ولي الأمر', 'type' => 'text', 'width' => 20, 'align' => 'right'],
                            ['key' => 'parent_phone', 'header' => 'هاتف ولي الأمر', 'type' => 'phone', 'width' => 13, 'align' => 'center'],
                            ['key' => 'flag', 'header' => 'علامة النقل', 'type' => 'badge', 'width' => 11, 'align' => 'center'],
                            ['key' => 'invoice_numbers', 'header' => 'رقم الفاتورة', 'type' => 'text', 'width' => 16, 'align' => 'center'],
                            ['key' => 'billed_fee', 'header' => "الرسوم المفوترة ({$currency})", 'type' => 'currency', 'width' => 16, 'align' => 'left', 'sum' => true],
                            ['key' => 'status_reason', 'header' => 'الملاحظة / السبب', 'type' => 'text', 'width' => 22, 'align' => 'right'],
                        ],
                        'rows' => $rows->values()->map(fn (array $row, $i) => [
                            'idx' => $i + 1,
                            'student_name' => $row['student_name'],
                            'grade_label' => $row['grade_label'] ?: '—',
                            'student_phone' => (string) ($row['student_phone'] ?? ''),
                            'parent_name' => $row['parent_name'] ?: '—',
                            'parent_phone' => (string) ($row['parent_phone'] ?? ''),
                            'flag' => $row['has_transport_flag'] ? 'نعم' : 'لا',
                            'invoice_numbers' => $row['invoice_numbers'] ?: '—',
                            'billed_fee' => (float) ($row['billed_fee'] ?? 0),
                            'status_reason' => $row['status_reason'],
                            '_cellTones' => ['flag' => $row['has_transport_flag'] ? 'warning' : 'neutral'],
                        ])->all(),
                        'totals' => ['labelCol' => 0, 'label' => 'الإجمالي العام', 'formulas' => ['billed_fee' => 'sum']],
                    ]],
                    'signatures' => ['مسؤول النقل والمواصلات', 'المراجعة المالية', $design['sig3_title'] ?? 'اعتماد / مدير الفرع'],
                ]);

            default:
                return response()->json(['message' => 'تقرير غير معروف'], 404);
        }
    }

    public function exportRosterCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);
        $routeId = $request->integer('route_id');

        $rows = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,phone',
                'route.vehicle:id,bus_number,plate_number',
                'pickupStop:id,name,sort_order,morning_time',
                'dropoffStop:id,name,sort_order,evening_time',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->when($routeId > 0, fn ($q) => $q->where('route_id', $routeId))
            ->get()
            ->sortBy(fn ($sub) => [
                $sub->route_id,
                $sub->pickupStop?->sort_order ?? PHP_INT_MAX,
                $sub->seat_number ?? 'zzz',
                $sub->id,
            ])
            ->values();

        return $this->streamCsv('transport_roster_' . date('Y-m-d') . '.csv', [
            'المسار', 'رقم الحافلة', 'الطالب', 'الهاتف', 'الاتجاه', 'محطة الصعود', 'محطة النزول', 'المقعد', 'الرسوم المتفق عليها',
        ], $rows->map(fn ($sub) => [
            $sub->route?->name ?? '',
            $sub->route?->vehicle?->bus_number ?? '',
            $sub->student?->user?->name ?? '',
            $sub->student?->user?->phone ?? '',
            self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
            $sub->pickupStop?->name ?? '',
            $sub->dropoffStop?->name ?? '',
            $sub->seat_number ?? '',
            $sub->agreed_fee ?? '',
        ])->all());
    }

    public function exportOccupancyCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $routes = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with(['vehicle:id,bus_number,plate_number,capacity', 'zone:id,name', 'driver.employee.user:id,name'])
            ->withCount('activeSubscriptions')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get();

        return $this->streamCsv('transport_occupancy_' . date('Y-m-d') . '.csv', [
            'المسار', 'المنطقة', 'الحافلة', 'السائق', 'السعة', 'المشتركين', 'المتبقي', 'نسبة الإشغال %',
        ], $routes->map(function ($route) {
            $capacity = (int) ($route->vehicle?->capacity ?? 0);
            $count = (int) $route->active_subscriptions_count;
            $remaining = $capacity > 0 ? max(0, $capacity - $count) : 0;
            $pct = $capacity > 0 ? round(($count / $capacity) * 100, 1) : 0;

            return [
                $route->name,
                $route->zone?->name ?? '',
                $route->vehicle?->bus_number ?? '',
                $route->driver?->employee?->user?->name ?? '',
                $capacity,
                $count,
                $remaining,
                $pct,
            ];
        })->all());
    }

    public function exportTripAttendanceCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $data = $this->getTripAttendanceRange($request, $branchId);

        return $this->streamCsv('transport_trip_attendance_' . date('Y-m-d') . '.csv', [
            'التاريخ', 'الفترة', 'المسار', 'الحافلة', 'الطالب', 'المحطة', 'الحالة',
            'وقت الصعود (الحضور)', 'وقت النزول (الانصراف)', 'ملاحظات',
        ], $data['rows']->map(fn ($row) => [
            optional($row->trip?->trip_date)->format('Y-m-d') ?? '',
            $row->trip?->period === 'morning' ? 'صباحي' : 'مسائي',
            $row->trip?->route?->name ?? '',
            $row->trip?->vehicle?->bus_number ?? '',
            $row->student?->user?->name ?? '',
            $row->stop?->name ?? '',
            self::ATTENDANCE_STATUS_LABELS[$row->status] ?? $row->status,
            optional($row->boarded_at)->format('Y-m-d H:i') ?? '',
            optional($row->dropped_at)->format('Y-m-d H:i') ?? '',
            $row->notes ?? '',
        ])->all());
    }

    public function tripAttendanceRangePdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $design = ReportDesignService::getDesignConfig($branchId);
        $data = $this->getTripAttendanceRange($request, $branchId);
        $data['design'] = $design;
        $data['branchId'] = $branchId;

        return Pdf::view('pdf.transport.trip-attendance-range-report', $data)
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-attendance-departure.pdf');
    }

    public function exportUnassignedFeesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $rows = $this->getUnassignedWithTransportFees($branchId, $academicYearId, [
            'section_id' => $request->integer('section_id'),
            'grade_id' => $request->integer('grade_id'),
            'division_id' => $request->integer('division_id'),
            'fee_mode' => (string) $request->input('fee_mode', 'all'),
        ]);

        $totalBilled = (float) $rows->sum('billed_fee');

        $csvRows = $rows->map(fn (array $row) => [
            $row['student_name'],
            $row['section_name'],
            $row['grade_name'],
            $row['division_name'],
            $row['student_phone'],
            $row['parent_name'],
            $row['parent_phone'],
            $row['has_transport_flag'] ? 'نعم' : 'لا',
            $row['invoice_numbers'],
            number_format((float) $row['billed_fee'], 2, '.', ''),
            $row['status_reason'],
        ])->all();

        $csvRows[] = [
            'الإجمالي', $rows->count() . ' طالب', '', '', '', '', '', '', '',
            number_format($totalBilled, 2, '.', ''), '',
        ];

        return $this->streamCsv('transport_unassigned_fees_' . date('Y-m-d') . '.csv', [
            'الطالب', 'المرحلة', 'الصف', 'الشعبة', 'هاتف الطالب',
            'ولي الأمر', 'هاتف ولي الأمر', 'علامة النقل بالملف',
            'رقم الفاتورة', 'رسوم المواصلات المفوترة', 'الملاحظة',
        ], $csvRows);
    }

    public function unassignedFeesPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $rows = $this->getUnassignedWithTransportFees($branchId, $academicYearId, [
            'section_id' => $request->integer('section_id'),
            'grade_id' => $request->integer('grade_id'),
            'division_id' => $request->integer('division_id'),
            'fee_mode' => (string) $request->input('fee_mode', 'all'),
        ]);

        $totalBilled = (float) $rows->sum('billed_fee');
        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.unassigned-fees-report', [
            'rows' => $rows,
            'currencySymbol' => $this->resolveCurrencySymbol($branchId),
            'totalBilled' => $totalBilled,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-unassigned-fees.pdf');
    }

    public function exportDocumentsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $alertFilter = $request->input('status');
        $vehicles = $this->getDocumentsVehicles($branchId, $alertFilter);

        return $this->streamCsv('transport_documents_' . date('Y-m-d') . '.csv', [
            'رقم الحافلة', 'رقم حافلة المدرسة', 'رقم اللوحة', 'رقم البطاقة',
            'انتهاء البطاقة', 'حالة البطاقة', 'انتهاء الرخصة', 'انتهاء التأمين',
            'السائق', 'انتهاء رخصة السائق', 'الحالة العامة',
        ], $vehicles->map(fn ($v) => [
            $v->bus_number ?? '',
            $v->school_bus_number ?? '',
            $v->plate_number ?? '',
            $v->card_number ?? '',
            optional($v->card_expiry_date)->format('Y-m-d') ?? '',
            self::DOC_STATUS_LABELS[$v->card_status] ?? $v->card_status,
            optional($v->license_expiry_date)->format('Y-m-d') ?? '',
            optional($v->insurance_expiry_date)->format('Y-m-d') ?? '',
            $v->driver?->employee?->user?->name ?? '',
            optional($v->driver?->license_expiry_date)->format('Y-m-d') ?? '',
            self::DOC_STATUS_LABELS[$v->documents_alert_status] ?? $v->documents_alert_status,
        ])->all());
    }

    public function exportVehiclesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $vehicles = $this->getVehiclesDirectory($branchId, $request->input('status'));

        return $this->streamCsv('transport_vehicles_' . date('Y-m-d') . '.csv', [
            'رقم الحافلة', 'الرقم المدرسي', 'رقم اللوحة', 'الموديل', 'سنة الصنع', 'السعة',
            'رقم الكرت', 'مكان إصدار الكرت', 'تاريخ إصدار الكرت', 'انتهاء الكرت',
            'انتهاء الرخصة', 'انتهاء التأمين', 'السائق', 'الدرجة الوظيفية',
            'هاتف السائق', 'رقم رخصة القيادة', 'انتهاء رخصة القيادة', 'المسارات المرتبطة', 'الحالة',
        ], $vehicles->map(fn ($v) => [
            $v->bus_number ?? '',
            $v->school_bus_number ?? '',
            $v->plate_number ?? '',
            $v->model ?? '',
            $v->manufacture_year ?? '',
            $v->capacity ?? '',
            $v->card_number ?? '',
            $v->card_issue_place ?? '',
            optional($v->card_issue_date)->format('Y-m-d') ?? '',
            optional($v->card_expiry_date)->format('Y-m-d') ?? '',
            optional($v->license_expiry_date)->format('Y-m-d') ?? '',
            optional($v->insurance_expiry_date)->format('Y-m-d') ?? '',
            $v->driver?->employee?->user?->name ?? '',
            $v->driver?->employee?->jobGrade?->name ?? '',
            $v->driver?->emergency_phone ?: ($v->driver?->employee?->user?->phone ?? ''),
            $v->driver?->license_number ?? '',
            optional($v->driver?->license_expiry_date)->format('Y-m-d') ?? '',
            $v->routes->pluck('name')->implode('، '),
            self::VEHICLE_STATUS_LABELS[$v->status] ?? $v->status,
        ])->all());
    }

    public function vehiclesPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $design = ReportDesignService::getDesignConfig($branchId);
        $vehicles = $this->getVehiclesDirectory($branchId, $request->input('status'));

        return Pdf::view('pdf.transport.vehicles-directory-report', [
            'vehicles' => $vehicles,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-vehicles-directory.pdf');
    }

    public function exportSubscribersFeesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);
        $routeId = $request->integer('route_id');
        $status = $request->input('status', StudentTransportSubscription::STATUS_ACTIVE);

        $subs = $this->getSubscribersWithFees($branchId, $academicYearId, $routeId, $status);
        $totalFee = (float) $subs->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));

        $rows = $subs->map(function ($sub) {
            $div = $this->resolveSubscriptionDivision($sub);
            return [
                $sub->route?->name ?? '',
                $sub->route?->vehicle?->bus_number ?? '',
                $sub->student?->user?->name ?? '',
                $div?->grade?->section?->name ?? '',
                $div?->grade?->name ?? '',
                $div?->name ?? '',
                $sub->student?->user?->phone ?? '',
                self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                $sub->pickupStop?->name ?? '',
                $sub->seat_number ?? '',
                number_format((float) ($sub->agreed_fee ?? 0), 2, '.', ''),
                optional($sub->start_date)->format('Y-m-d') ?? '',
                optional($sub->end_date)->format('Y-m-d') ?? '',
                self::SUBSCRIPTION_STATUS_LABELS[$sub->status] ?? $sub->status,
            ];
        })->all();

        $rows[] = [
            'الإجمالي', '', $subs->count() . ' طالب', '', '', '', '', '', '', '',
            number_format($totalFee, 2, '.', ''), '', '', '',
        ];

        return $this->streamCsv('transport_subscribers_fees_' . date('Y-m-d') . '.csv', [
            'المسار', 'رقم الحافلة', 'الطالب', 'المرحلة', 'الصف', 'الشعبة', 'الهاتف',
            'الاتجاه', 'محطة الصعود', 'المقعد', 'الرسوم المتفق عليها', 'تاريخ البدء', 'تاريخ الانتهاء', 'الحالة',
        ], $rows);
    }

    public function subscribersFeesPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);
        $routeId = $request->integer('route_id');
        $status = $request->input('status', StudentTransportSubscription::STATUS_ACTIVE);

        $subs = $this->getSubscribersWithFees($branchId, $academicYearId, $routeId, $status);
        $totalFee = (float) $subs->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.subscribers-fees-report', [
            'subscriptions' => $subs,
            'currencySymbol' => $this->resolveCurrencySymbol($branchId),
            'statusFilter' => $status,
            'totalFee' => $totalFee,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-subscribers-fees.pdf');
    }

    public function exportSubscribersByGradeCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $subs = $this->getSubscribersByGrade(
            $branchId,
            $academicYearId,
            $request->integer('section_id'),
            $request->integer('grade_id'),
            $request->integer('division_id'),
            $request->integer('route_id')
        );

        return $this->streamCsv('transport_subscribers_by_grade_' . date('Y-m-d') . '.csv', [
            'المرحلة', 'الصف', 'الشعبة', 'الطالب', 'الهاتف', 'المسار',
            'رقم الحافلة', 'الاتجاه', 'محطة الصعود', 'محطة النزول', 'المقعد',
        ], $subs->map(function ($sub) {
            $div = $this->resolveSubscriptionDivision($sub);
            return [
                $div?->grade?->section?->name ?? 'غير محدد',
                $div?->grade?->name ?? 'غير محدد',
                $div?->name ?? 'غير محدد',
                $sub->student?->user?->name ?? '',
                $sub->student?->user?->phone ?? '',
                $sub->route?->name ?? '',
                $sub->route?->vehicle?->bus_number ?? '',
                self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                $sub->pickupStop?->name ?? '',
                $sub->dropoffStop?->name ?? '',
                $sub->seat_number ?? '',
            ];
        })->all());
    }

    public function subscribersByGradePdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $subs = $this->getSubscribersByGrade(
            $branchId,
            $academicYearId,
            $request->integer('section_id'),
            $request->integer('grade_id'),
            $request->integer('division_id'),
            $request->integer('route_id')
        );

        $grouped = $subs->groupBy(function ($sub) {
            $div = $this->resolveSubscriptionDivision($sub);
            $label = trim(implode(' — ', array_filter([
                $div?->grade?->section?->name,
                $div?->grade?->name,
                $div?->name,
            ])));
            return $label !== '' ? $label : 'غير محدد الصف/الشعبة';
        });

        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.subscribers-by-grade-report', [
            'grouped' => $grouped,
            'totalCount' => $subs->count(),
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-subscribers-by-grade.pdf');
    }

    public function exportSubscribersDetailedCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $subs = $this->getDetailedSubscribers($branchId, $academicYearId, [
            'route_id' => $request->integer('route_id'),
            'vehicle_id' => $request->integer('vehicle_id'),
            'section_id' => $request->integer('section_id'),
            'grade_id' => $request->integer('grade_id'),
            'division_id' => $request->integer('division_id'),
            'direction' => (string) $request->input('direction', ''),
            'status' => (string) $request->input('status', StudentTransportSubscription::STATUS_ACTIVE),
        ]);

        $totalFee = (float) $subs->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));

        $rows = $subs->map(function ($sub) {
            $div = $this->resolveSubscriptionDivision($sub);
            $parent = $sub->student?->parents?->first();
            $pickupTime = $sub->pickupStop?->morning_time ? substr($sub->pickupStop->morning_time, 0, 5) : '';
            $dropoffTime = $sub->dropoffStop?->evening_time ? substr($sub->dropoffStop->evening_time, 0, 5) : '';

            return [
                $sub->route?->name ?? '',
                $sub->route?->zone?->name ?? '',
                $sub->route?->vehicle?->bus_number ?? '',
                $sub->route?->vehicle?->school_bus_number ?? '',
                $sub->route?->vehicle?->plate_number ?? '',
                $sub->route?->driver?->employee?->user?->name ?? '',
                $sub->route?->driver?->emergency_phone ?: ($sub->route?->driver?->employee?->user?->phone ?? ''),
                $sub->route?->attendant?->employee?->user?->name ?? '',
                $sub->student?->user?->name ?? '',
                $sub->student?->user?->phone ?? '',
                $parent?->name ?? '',
                $parent?->phone ?? '',
                $div?->grade?->section?->name ?? '',
                $div?->grade?->name ?? '',
                $div?->name ?? '',
                self::DIRECTION_LABELS[$sub->direction] ?? $sub->direction,
                $sub->pickupStop?->name ?? '',
                $pickupTime,
                $sub->dropoffStop?->name ?? '',
                $dropoffTime,
                $sub->seat_number ?? '',
                number_format((float) ($sub->agreed_fee ?? 0), 2, '.', ''),
                optional($sub->start_date)->format('Y-m-d') ?? '',
                optional($sub->end_date)->format('Y-m-d') ?? '',
                self::SUBSCRIPTION_STATUS_LABELS[$sub->status] ?? $sub->status,
                $sub->notes ?? '',
            ];
        })->all();

        $rows[] = array_replace(array_fill(0, 26, ''), [
            0 => 'الإجمالي',
            8 => $subs->count() . ' طالب',
            21 => number_format($totalFee, 2, '.', ''),
        ]);

        return $this->streamCsv('transport_subscribers_detailed_' . date('Y-m-d') . '.csv', [
            'المسار', 'المنطقة', 'رقم الحافلة', 'الرقم المدرسي', 'رقم اللوحة',
            'السائق', 'هاتف السائق', 'مشرف الحافلة',
            'الطالب', 'هاتف الطالب', 'ولي الأمر', 'هاتف ولي الأمر',
            'المرحلة', 'الصف', 'الشعبة', 'الاتجاه',
            'محطة الصعود', 'وقت الصعود', 'محطة النزول', 'وقت النزول',
            'المقعد', 'الرسوم المتفق عليها', 'تاريخ البدء', 'تاريخ الانتهاء', 'الحالة', 'ملاحظات',
        ], $rows);
    }

    public function subscribersDetailedPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $subs = $this->getDetailedSubscribers($branchId, $academicYearId, [
            'route_id' => $request->integer('route_id'),
            'vehicle_id' => $request->integer('vehicle_id'),
            'section_id' => $request->integer('section_id'),
            'grade_id' => $request->integer('grade_id'),
            'division_id' => $request->integer('division_id'),
            'direction' => (string) $request->input('direction', ''),
            'status' => (string) $request->input('status', StudentTransportSubscription::STATUS_ACTIVE),
        ]);

        $totalFee = (float) $subs->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.subscribers-detailed-report', [
            'subscriptions' => $subs,
            'currencySymbol' => $this->resolveCurrencySymbol($branchId),
            'totalFee' => $totalFee,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-subscribers-detailed.pdf');
    }

    public function rosterPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $route = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with([
                'vehicle',
                'zone',
                'driver.employee.user:id,name,phone',
                'attendant.employee.user:id,name,phone',
                'activeSubscriptions.student.user:id,name,phone',
                'activeSubscriptions.pickupStop:id,name,sort_order,morning_time',
                'activeSubscriptions.dropoffStop:id,name,sort_order,evening_time',
            ])
            ->where('branch_id', $branchId)
            ->findOrFail($request->integer('route_id'));

        $route->setRelation(
            'activeSubscriptions',
            $route->activeSubscriptions
                ->sortBy(fn ($sub) => [
                    $sub->pickupStop?->sort_order ?? PHP_INT_MAX,
                    $sub->seat_number ?? 'zzz',
                    $sub->id,
                ])
                ->values()
        );

        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.route-roster', [
            'route' => $route,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name("transport-roster-{$route->id}.pdf");
    }

    public function occupancyPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $routes = TransportRoute::withoutGlobalScope('branch_isolation')
            ->with(['vehicle', 'zone', 'driver.employee.user:id,name'])
            ->withCount('activeSubscriptions')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get();

        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.occupancy-report', [
            'routes' => $routes,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-occupancy-report.pdf');
    }

    public function tripAttendancePdf(Request $request, TransportTrip $trip)
    {
        $this->authorizeTransportBranch($trip->branch_id);

        $trip->load([
            'route:id,name,code',
            'vehicle:id,bus_number,plate_number',
            'driver.employee.user:id,name',
            'attendant.employee.user:id,name',
            'attendances.student.user:id,name',
            'attendances.stop:id,name,sort_order',
        ]);

        $trip->setRelation(
            'attendances',
            $trip->attendances
                ->sortBy(fn ($att) => [$att->stop?->sort_order ?? PHP_INT_MAX, $att->id])
                ->values()
        );

        $design = ReportDesignService::getDesignConfig($trip->branch_id);

        return Pdf::view('pdf.transport.trip-attendance-report', [
            'trip' => $trip,
            'design' => $design,
            'branchId' => $trip->branch_id,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name("transport-trip-{$trip->id}.pdf");
    }

    public function documentsPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $alertFilter = $request->input('status');
        $vehicles = $this->getDocumentsVehicles($branchId, $alertFilter);

        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.documents-expiry-report', [
            'vehicles' => $vehicles,
            'filterStatus' => $alertFilter,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.transport.partials.page-footer', ['design' => $design])
            ->name('transport-documents-expiry-report.pdf');
    }

    public function boardingCardsPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);
        $groupByGrade = $request->boolean('group_by_grade');

        $subscriptions = $this->getDetailedSubscribers($branchId, $academicYearId, [
            'route_id' => $request->integer('route_id'),
            'vehicle_id' => $request->integer('vehicle_id'),
            'section_id' => $request->integer('section_id'),
            'grade_id' => $request->integer('grade_id'),
            'division_id' => $request->integer('division_id'),
            'status' => StudentTransportSubscription::STATUS_ACTIVE,
        ]);

        $design = ReportDesignService::getDesignConfig($branchId);

        if ($groupByGrade) {
            $sorted = $subscriptions->sortBy(function ($sub) {
                $div = $this->resolveSubscriptionDivision($sub);
                return [
                    $div?->grade?->section?->name ?? 'ي ي ي',
                    $div?->grade?->name ?? 'ي ي ي',
                    $div?->name ?? 'ي ي ي',
                    $sub->student?->user?->name ?? '',
                ];
            })->values();

            $grouped = $sorted->groupBy(function ($sub) {
                $div = $this->resolveSubscriptionDivision($sub);
                $label = trim(implode(' — ', array_filter([
                    $div?->grade?->section?->name,
                    $div?->grade?->name,
                    $div?->name,
                ])));
                return $label !== '' ? $label : 'غير محدد الصف/الشعبة';
            });

            return Pdf::view('pdf.transport.boarding-cards', [
                'groupByGrade' => true,
                'grouped' => $grouped,
                'subscriptions' => $sorted,
                'design' => $design,
                'branchId' => $branchId,
            ])
                ->format('a4')
                ->margins(8, 8, 8, 8)
                ->name('transport-boarding-cards-by-grade.pdf');
        }

        return Pdf::view('pdf.transport.boarding-cards', [
            'groupByGrade' => false,
            'grouped' => collect(),
            'subscriptions' => $subscriptions,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(8, 8, 8, 8)
            ->name('transport-boarding-cards.pdf');
    }

    public function busPlacardsPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $routes = $this->getBusPlacards(
            $branchId,
            $academicYearId,
            $request->integer('route_id'),
            $request->integer('vehicle_id')
        );

        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.bus-placards', [
            'routes' => $routes,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->landscape()
            ->margins(8, 8, 8, 8)
            ->name('transport-bus-placards.pdf');
    }

    public function nonSubscribersCardsPdf(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);
        $academicYearId = $this->resolveActiveAcademicYearId($branchId, $request);

        $students = $this->getNonSubscribers(
            $branchId,
            $academicYearId,
            $request->integer('section_id'),
            $request->integer('grade_id'),
            $request->integer('division_id')
        );

        $design = ReportDesignService::getDesignConfig($branchId);

        return Pdf::view('pdf.transport.non-subscribers-cards', [
            'students' => $students,
            'design' => $design,
            'branchId' => $branchId,
        ])
            ->format('a4')
            ->margins(8, 8, 8, 8)
            ->name('transport-non-subscribers-cards.pdf');
    }

    private function resolveCurrencySymbol(int $branchId): string
    {
        if (Schema::hasTable('finance_settings')) {
            return FinanceSetting::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->value('currency_symbol') ?: 'ريال';
        }

        return 'ريال';
    }

    private function resolveSubscriptionDivision($sub)
    {
        return $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
    }

    private function getVehiclesDirectory(int $branchId, ?string $status = null): Collection
    {
        return TransportVehicle::withoutGlobalScope('branch_isolation')
            ->with([
                'driver.employee.user:id,name,phone',
                'driver.employee.jobGrade:id,name',
                'routes' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->where('is_active', true)
                    ->select('id', 'name', 'vehicle_id'),
            ])
            ->where('branch_id', $branchId)
            ->when(in_array($status, [TransportVehicle::STATUS_ACTIVE, TransportVehicle::STATUS_INACTIVE], true), fn ($q) => $q->where('status', $status))
            ->orderBy('bus_number')
            ->get();
    }

    private function getSubscribersWithFees(
        int $branchId,
        ?int $academicYearId,
        int $routeId = 0,
        ?string $status = 'active'
    ): Collection {
        $allowedStatuses = [
            StudentTransportSubscription::STATUS_ACTIVE,
            StudentTransportSubscription::STATUS_SUSPENDED,
            StudentTransportSubscription::STATUS_CANCELLED,
        ];

        return StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,phone',
                'student.currentEnrollment.division.grade.section:id,name',
                'enrollment.division.grade.section:id,name',
                'route.vehicle:id,bus_number,plate_number',
                'pickupStop:id,name,sort_order',
                'dropoffStop:id,name,sort_order',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($routeId > 0, fn ($q) => $q->where('route_id', $routeId))
            ->when(in_array($status, $allowedStatuses, true), fn ($q) => $q->where('status', $status))
            ->get()
            ->sortBy(fn ($sub) => [
                $sub->route_id,
                $sub->pickupStop?->sort_order ?? PHP_INT_MAX,
                $sub->seat_number ?? 'zzz',
                $sub->id,
            ])
            ->values();
    }

    private function getSubscribersByGrade(
        int $branchId,
        ?int $academicYearId,
        int $sectionId = 0,
        int $gradeId = 0,
        int $divisionId = 0,
        int $routeId = 0
    ): Collection {
        return StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,phone',
                'student.currentEnrollment.division.grade.section:id,name',
                'enrollment.division.grade.section:id,name',
                'route.vehicle:id,bus_number,plate_number',
                'pickupStop:id,name',
                'dropoffStop:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->when($routeId > 0, fn ($q) => $q->where('route_id', $routeId))
            ->when($divisionId > 0, function ($q) use ($divisionId) {
                $q->where(function ($subQ) use ($divisionId) {
                    $subQ->whereHas('enrollment', fn ($eq) => $eq->where('division_id', $divisionId))
                        ->orWhere(function ($fb) use ($divisionId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
                        });
                });
            })
            ->when($gradeId > 0 && $divisionId === 0, function ($q) use ($gradeId) {
                $q->where(function ($subQ) use ($gradeId) {
                    $subQ->whereHas('enrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId))
                        ->orWhere(function ($fb) use ($gradeId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
                        });
                });
            })
            ->when($sectionId > 0 && $gradeId === 0 && $divisionId === 0, function ($q) use ($sectionId) {
                $q->where(function ($subQ) use ($sectionId) {
                    $subQ->whereHas('enrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId))
                        ->orWhere(function ($fb) use ($sectionId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId));
                        });
                });
            })
            ->get()
            ->sortBy(function ($sub) {
                $div = $this->resolveSubscriptionDivision($sub);
                return [
                    $div?->grade?->section?->name ?? 'ي ي ي',
                    $div?->grade?->name ?? 'ي ي ي',
                    $div?->name ?? 'ي ي ي',
                    $sub->student?->user?->name ?? '',
                ];
            })
            ->values();
    }

    private function getDetailedSubscribers(int $branchId, ?int $academicYearId, array $filters): Collection
    {
        $routeId = (int) ($filters['route_id'] ?? 0);
        $vehicleId = (int) ($filters['vehicle_id'] ?? 0);
        $sectionId = (int) ($filters['section_id'] ?? 0);
        $gradeId = (int) ($filters['grade_id'] ?? 0);
        $divisionId = (int) ($filters['division_id'] ?? 0);
        $direction = (string) ($filters['direction'] ?? '');
        $status = (string) ($filters['status'] ?? StudentTransportSubscription::STATUS_ACTIVE);

        $allowedStatuses = [
            StudentTransportSubscription::STATUS_ACTIVE,
            StudentTransportSubscription::STATUS_SUSPENDED,
            StudentTransportSubscription::STATUS_CANCELLED,
        ];
        $allowedDirections = [
            StudentTransportSubscription::DIRECTION_ROUND_TRIP,
            StudentTransportSubscription::DIRECTION_PICKUP_ONLY,
            StudentTransportSubscription::DIRECTION_DROPOFF_ONLY,
        ];

        return StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,phone',
                'student.parents:id,name,phone',
                'student.currentEnrollment.division.grade.section:id,name',
                'enrollment.division.grade.section:id,name',
                'route.vehicle:id,bus_number,school_bus_number,plate_number,capacity',
                'route.zone:id,name',
                'route.driver.employee.user:id,name,phone',
                'route.attendant.employee.user:id,name,phone',
                'pickupStop:id,name,sort_order,morning_time',
                'dropoffStop:id,name,sort_order,evening_time',
            ])
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($routeId > 0, fn ($q) => $q->where('route_id', $routeId))
            ->when($vehicleId > 0, fn ($q) => $q->whereHas('route', fn ($rq) => $rq->withoutGlobalScope('branch_isolation')->where('vehicle_id', $vehicleId)))
            ->when(in_array($status, $allowedStatuses, true), fn ($q) => $q->where('status', $status))
            ->when(in_array($direction, $allowedDirections, true), fn ($q) => $q->where('direction', $direction))
            ->when($divisionId > 0, function ($q) use ($divisionId) {
                $q->where(function ($subQ) use ($divisionId) {
                    $subQ->whereHas('enrollment', fn ($eq) => $eq->where('division_id', $divisionId))
                        ->orWhere(function ($fb) use ($divisionId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId));
                        });
                });
            })
            ->when($gradeId > 0 && $divisionId === 0, function ($q) use ($gradeId) {
                $q->where(function ($subQ) use ($gradeId) {
                    $subQ->whereHas('enrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId))
                        ->orWhere(function ($fb) use ($gradeId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId));
                        });
                });
            })
            ->when($sectionId > 0 && $gradeId === 0 && $divisionId === 0, function ($q) use ($sectionId) {
                $q->where(function ($subQ) use ($sectionId) {
                    $subQ->whereHas('enrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId))
                        ->orWhere(function ($fb) use ($sectionId) {
                            $fb->whereNull('enrollment_id')
                                ->whereHas('student.currentEnrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId));
                        });
                });
            })
            ->get()
            ->sortBy(fn ($sub) => [
                $sub->route_id,
                $sub->pickupStop?->sort_order ?? PHP_INT_MAX,
                $sub->seat_number ?? 'zzz',
                $sub->id,
            ])
            ->values();
    }

    private function getTripAttendanceRange(Request $request, int $branchId): array
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'route_id' => ['nullable', 'integer'],
            'period' => ['nullable', Rule::in([TransportTrip::PERIOD_MORNING, TransportTrip::PERIOD_EVENING])],
            'status' => ['nullable', Rule::in(['pending', 'boarded', 'dropped_off', 'absent'])],
        ]);

        $dateFrom = $request->filled('date_from')
            ? $validated['date_from']
            : Carbon::today()->subDays(7)->toDateString();
        $dateTo = $request->filled('date_to')
            ? $validated['date_to']
            : Carbon::today()->toDateString();
        $routeId = $request->filled('route_id') ? (int) $validated['route_id'] : 0;
        $period = $request->filled('period') ? $validated['period'] : null;
        $status = $request->filled('status') ? $validated['status'] : null;

        $rows = TransportTripAttendance::with([
            'trip.route:id,name',
            'trip.vehicle:id,bus_number',
            'student.user:id,name',
            'stop:id,name,sort_order',
        ])
            ->whereHas('trip', function ($q) use ($branchId, $dateFrom, $dateTo, $routeId, $period) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->whereBetween('trip_date', [$dateFrom, $dateTo])
                    ->when($routeId > 0, fn ($rq) => $rq->where('route_id', $routeId))
                    ->when($period !== null, fn ($pq) => $pq->where('period', $period));
            })
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->get()
            ->sortBy(fn ($row) => [
                optional($row->trip?->trip_date)->format('Y-m-d') ?? '',
                $row->trip_id,
                $row->stop?->sort_order ?? PHP_INT_MAX,
                $row->id,
            ])
            ->values();

        $total = $rows->count();
        $boarded = $rows->where('status', 'boarded')->count();
        $dropped = $rows->where('status', 'dropped_off')->count();
        $absent = $rows->where('status', 'absent')->count();
        $pending = $rows->where('status', 'pending')->count();
        $attended = $boarded + $dropped;
        $attendancePct = $total > 0 ? round(($attended / $total) * 100, 1) : 0;

        return [
            'rows' => $rows,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'summary' => [
                'total' => $total,
                'boarded' => $boarded,
                'dropped_off' => $dropped,
                'absent' => $absent,
                'pending' => $pending,
                'attendance_pct' => $attendancePct,
            ],
        ];
    }

    private function getUnassignedWithTransportFees(int $branchId, ?int $academicYearId, array $filters): Collection
    {
        $assignedStudentIds = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->pluck('student_id')
            ->unique()
            ->all();

        $billedByStudent = [];
        if (
            Schema::hasTable('student_invoices')
            && Schema::hasTable('student_invoice_items')
            && Schema::hasTable('fee_types')
            && Schema::hasTable('fee_structures')
        ) {
            $items = StudentInvoiceItem::with(['invoice:id,student_id,invoice_number,status,branch_id,academic_year_id'])
                ->whereHas('invoice', function ($q) use ($branchId, $academicYearId) {
                    $q->withoutGlobalScope('branch_isolation')
                        ->where('branch_id', $branchId)
                        ->when($academicYearId, fn ($yq) => $yq->where('academic_year_id', $academicYearId))
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                })
                ->where(function ($q) {
                    $q->whereHas('feeType', fn ($fq) => $fq->where('student_scope', FeeType::SCOPE_TRANSPORT_ONLY))
                        ->orWhereHas('feeStructure', fn ($sq) => $sq->where('applies_only_to_transport_subscribers', true));
                })
                ->get();

            foreach ($items as $item) {
                $sid = (int) ($item->invoice?->student_id ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                if (!isset($billedByStudent[$sid])) {
                    $billedByStudent[$sid] = ['total' => 0.0, 'invoices' => []];
                }
                $billedByStudent[$sid]['total'] += (float) $item->line_total;
                $invNo = $item->invoice?->invoice_number;
                if ($invNo && !in_array($invNo, $billedByStudent[$sid]['invoices'], true)) {
                    $billedByStudent[$sid]['invoices'][] = $invNo;
                }
            }
        }

        $billedStudentIds = array_keys($billedByStudent);
        $sectionId = (int) ($filters['section_id'] ?? 0);
        $gradeId = (int) ($filters['grade_id'] ?? 0);
        $divisionId = (int) ($filters['division_id'] ?? 0);
        $feeMode = (string) ($filters['fee_mode'] ?? 'all');

        $students = Student::with([
            'user:id,name,phone,branch_id',
            'parents:id,name,phone',
            'currentEnrollment.division.grade.section:id,name',
        ])
            ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId))
            ->when(!empty($assignedStudentIds), fn ($q) => $q->whereNotIn('id', $assignedStudentIds))
            ->where(function ($q) use ($billedStudentIds) {
                $q->where('transport_subscription', true);
                if (!empty($billedStudentIds)) {
                    $q->orWhereIn('id', $billedStudentIds);
                }
            })
            ->get();

        return $students->map(function (Student $s) use ($billedByStudent) {
            $div = $s->currentEnrollment?->division;
            $grade = $div?->grade;
            $section = $grade?->section;
            $parent = $s->parents?->first();
            $billedInfo = $billedByStudent[$s->id] ?? ['total' => 0.0, 'invoices' => []];
            $hasFlag = (bool) $s->transport_subscription;
            $hasBilled = $billedInfo['total'] > 0;

            $reason = ($hasFlag && $hasBilled)
                ? 'علامة نقل + فاتورة مواصلات بدون باص'
                : ($hasBilled ? 'فاتورة مواصلات بدون باص' : 'علامة نقل بالملف بدون باص');

            return [
                'student_id' => $s->id,
                'student_name' => $s->user?->name ?? "طالب #{$s->id}",
                'student_phone' => $s->user?->phone ?? '',
                'parent_name' => $parent?->name ?? '',
                'parent_phone' => $parent?->phone ?? '',
                'section_id' => $section?->id,
                'section_name' => $section?->name ?? '',
                'grade_id' => $grade?->id,
                'grade_name' => $grade?->name ?? '',
                'division_id' => $div?->id,
                'division_name' => $div?->name ?? '',
                'grade_label' => trim(implode(' - ', array_filter([$section?->name, $grade?->name, $div?->name]))),
                'has_transport_flag' => $hasFlag,
                'invoice_numbers' => implode('، ', $billedInfo['invoices']),
                'billed_fee' => round($billedInfo['total'], 2),
                'status_reason' => $reason,
            ];
        })->filter(function (array $row) use ($sectionId, $gradeId, $divisionId, $feeMode) {
            if ($divisionId > 0 && (int) ($row['division_id'] ?? 0) !== $divisionId) {
                return false;
            }
            if ($gradeId > 0 && (int) ($row['grade_id'] ?? 0) !== $gradeId) {
                return false;
            }
            if ($sectionId > 0 && (int) ($row['section_id'] ?? 0) !== $sectionId) {
                return false;
            }
            if ($feeMode === 'billed_only' && $row['billed_fee'] <= 0) {
                return false;
            }
            if ($feeMode === 'flag_only' && !($row['has_transport_flag'] && $row['billed_fee'] <= 0)) {
                return false;
            }
            return true;
        })->sortBy('student_name')->values();
    }

    private function getBusPlacards(
        int $branchId,
        ?int $academicYearId,
        int $routeId = 0,
        int $vehicleId = 0
    ): Collection {
        return TransportRoute::withoutGlobalScope('branch_isolation')
            ->with([
                'vehicle:id,bus_number,school_bus_number,plate_number,capacity,model',
                'zone:id,name',
                'driver.employee.user:id,name,phone',
                'attendant.employee.user:id,name,phone',
                'stops' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
            ])
            ->withCount('activeSubscriptions')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('is_active', true)
            ->when($routeId > 0, fn ($q) => $q->where('id', $routeId))
            ->when($vehicleId > 0, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->orderBy('name')
            ->get();
    }

    private function getNonSubscribers(
        int $branchId,
        ?int $academicYearId,
        int $sectionId = 0,
        int $gradeId = 0,
        int $divisionId = 0
    ): Collection {
        $subscribedIds = StudentTransportSubscription::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE)
            ->pluck('student_id')
            ->unique()
            ->all();

        return Student::with([
            'user:id,name,phone,branch_id,is_active',
            'parents:id,name,phone',
            'currentEnrollment.division.grade.section:id,name',
        ])
            ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId)->where('is_active', true))
            ->when(!empty($subscribedIds), fn ($q) => $q->whereNotIn('id', $subscribedIds))
            ->when($divisionId > 0, fn ($q) => $q->whereHas('currentEnrollment', fn ($eq) => $eq->where('division_id', $divisionId)))
            ->when($gradeId > 0 && $divisionId === 0, fn ($q) => $q->whereHas('currentEnrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId)))
            ->when($sectionId > 0 && $gradeId === 0 && $divisionId === 0, fn ($q) => $q->whereHas('currentEnrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId)))
            ->get()
            ->sortBy(function (Student $s) {
                $div = $s->currentEnrollment?->division;
                return [
                    $div?->grade?->section?->name ?? 'ي ي ي',
                    $div?->grade?->name ?? 'ي ي ي',
                    $div?->name ?? 'ي ي ي',
                    $s->user?->name ?? '',
                ];
            })
            ->values();
    }

    private function getDocumentsVehicles(int $branchId, ?string $alertFilter = null): Collection
    {
        $vehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
            ->with('driver.employee.user:id,name,phone')
            ->where('branch_id', $branchId)
            ->orderBy('bus_number')
            ->get();

        if ($alertFilter === TransportVehicle::DOC_EXPIRED) {
            return $vehicles->where('documents_alert_status', TransportVehicle::DOC_EXPIRED)->values();
        }

        if ($alertFilter === TransportVehicle::DOC_EXPIRING_SOON) {
            return $vehicles->where('documents_alert_status', TransportVehicle::DOC_EXPIRING_SOON)->values();
        }

        if ($alertFilter === 'issues') {
            return $vehicles->whereIn('documents_alert_status', [
                TransportVehicle::DOC_EXPIRED,
                TransportVehicle::DOC_EXPIRING_SOON,
            ])->values();
        }

        return $vehicles;
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $trimmedLeft = ltrim($str, ' ');
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            if ($trimmedLeft[0] === '-' && preg_match('/^-\d+(\.\d+)?$/', trim($str))) {
                return $str;
            }

            return "'" . $str;
        }

        return $str;
    }

    private function streamCsv(string $filename, array $headers, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $headers));
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $row));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
