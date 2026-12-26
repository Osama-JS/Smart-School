@php
    use App\Support\TransportPdfPresenter as T;

    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $schoolName = $design['school_name'] ?? 'مدارس القيم الأهلية';
    $branchName = $design['branch_name'] ?? '';
    $logoSrc = T::resolveLogoSrc($design);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>لوحات الباصات</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'xbriyaz', 'Tajawal', 'Segoe UI', 'Tahoma', sans-serif;
            direction: rtl;
            color: #0f1419;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        .placard {
            border: 3px solid #1e3a0e;
            border-top: 8px solid #558a2a;
            padding: 14px 18px;
            page-break-after: always;
            background-color: #ffffff;
        }
        .placard:last-child {
            page-break-after: auto;
        }
        table.placard-header {
            width: 100%;
            border-collapse: collapse;
            background-color: #1e3a0e;
            border-bottom: 3px solid #558a2a;
            margin-bottom: 10px;
        }
        table.placard-header td {
            padding: 9px 14px;
            vertical-align: middle;
            color: #ffffff;
        }
        .placard-logo-wrap {
            background-color: #ffffff;
            border: 1px solid #c9dbb9;
            padding: 4px;
            text-align: center;
        }
        .placard-school {
            font-size: 11px;
            color: #dcefd1;
            font-weight: bold;
        }
        .placard-route-name {
            font-size: 22px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.25;
            margin-top: 2px;
        }
        .placard-sub-strip {
            text-align: center;
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            padding: 5px 10px;
            font-size: 12px;
            color: #343a40;
            margin-bottom: 12px;
        }
        .bus-number-box {
            text-align: center;
            background-color: #f0f7eb;
            border: 2.5px dashed #558a2a;
            padding: 14px 16px;
            margin-bottom: 12px;
        }
        .bus-label {
            font-size: 14px;
            color: #325518;
            font-weight: bold;
        }
        .bus-number {
            font-size: 62px;
            font-weight: bold;
            color: #1e3a0e;
            line-height: 1.05;
            margin: 4px 0 6px 0;
        }
        .bus-meta {
            font-size: 14px;
            color: #0f1419;
            font-weight: bold;
            background-color: #ffffff;
            border: 1px solid #b9dfa3;
            display: inline-block;
            padding: 4px 14px;
        }
        table.crew-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        table.crew-grid td.crew-spacer {
            width: 2%;
            border: none;
            padding: 0;
        }
        table.crew-grid td.crew-box {
            width: 49%;
            border: 1px solid #c9dbb9;
            border-right: 4px solid #558a2a;
            background-color: #f7faf4;
            padding: 8px 12px;
            font-size: 12.5px;
            vertical-align: top;
        }
        .crew-role {
            font-size: 10px;
            color: #325518;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .crew-name {
            font-size: 13.5px;
            font-weight: bold;
            color: #0f1419;
        }
        .crew-phone {
            font-size: 12px;
            color: #495057;
            margin-top: 2px;
            direction: ltr;
            text-align: right;
        }
        .stops-title {
            font-size: 12.5px;
            font-weight: bold;
            color: #1e3a0e;
            border-right: 4px solid #558a2a;
            padding-right: 8px;
            margin: 8px 0 5px 0;
        }
        table.stops {
            width: 100%;
            border-collapse: collapse;
        }
        table.stops th {
            background-color: #1e3a0e;
            color: #ffffff;
            border: 1px solid #1e3a0e;
            padding: 5px 8px;
            font-size: 11px;
            text-align: right;
        }
        table.stops td {
            border: 1px solid #c9dbb9;
            padding: 4.5px 8px;
            font-size: 11px;
            color: #0f1419;
        }
        table.stops tbody tr:nth-child(even) td {
            background-color: #f7faf4;
        }
        .num { direction: ltr; white-space: nowrap; }
    </style>
</head>
<body>
    @forelse($routes as $route)
        @php
            $veh = $route->vehicle;
            $drvPhone = $route->driver?->emergency_phone ?: ($route->driver?->employee?->user?->phone ?? '');
            $attPhone = $route->attendant?->emergency_phone ?: ($route->attendant?->employee?->user?->phone ?? '');
        @endphp
        <div class="placard">
            <table class="placard-header">
                <tr>
                    @if($logoSrc)
                        <td style="width: 68px; text-align: center;">
                            <div class="placard-logo-wrap">
                                <img src="{{ $logoSrc }}" alt="شعار المدرسة" height="44" style="height: 44px; width: auto;">
                            </div>
                        </td>
                    @endif
                    <td style="text-align: right;">
                        <div class="placard-school">{{ $schoolName }}@if($branchName) — {{ $branchName }}@endif &nbsp;|&nbsp; إدارة النقل والمواصلات</div>
                        <div class="placard-route-name">{{ $route->name }}</div>
                    </td>
                    @if($route->code)
                        <td style="width: 120px; text-align: left;">
                            <div style="font-size: 10px; color: #dcefd1;">رمز المسار</div>
                            <div style="font-size: 18px; font-weight: bold; color: #ffffff;" class="num">{{ $route->code }}</div>
                        </td>
                    @endif
                </tr>
            </table>

            <div class="placard-sub-strip">
                المنطقة: <strong>{{ $route->zone?->name ?? '—' }}</strong>
                &nbsp;&nbsp;|&nbsp;&nbsp;
                الفترة: <strong>{{ T::routeTypeLabel($route->route_type) }}</strong>
                &nbsp;&nbsp;|&nbsp;&nbsp;
                الركاب: <strong class="num">{{ $route->active_subscriptions_count }} / {{ $veh?->capacity ?? '—' }}</strong>
            </div>

            <div class="bus-number-box">
                <div class="bus-label">حافلة رقم</div>
                <div class="bus-number num">{{ $veh?->bus_number ?: '—' }}</div>
                <div class="bus-meta">
                    @if($veh?->school_bus_number) الرقم المدرسي: <span class="num">{{ $veh->school_bus_number }}</span> &nbsp;|&nbsp; @endif
                    رقم اللوحة: {{ $veh?->plate_number ?? '—' }}
                    @if($veh?->capacity) &nbsp;|&nbsp; السعة: <span class="num">{{ $veh->capacity }}</span> مقعد @endif
                </div>
            </div>

            <table class="crew-grid">
                <tr>
                    <td class="crew-box">
                        <div class="crew-role">السائق</div>
                        <div class="crew-name">{{ $route->driver?->employee?->user?->name ?? '—' }}</div>
                        @if($drvPhone)
                            <div class="crew-phone">{{ $drvPhone }}</div>
                        @endif
                    </td>
                    <td class="crew-spacer"></td>
                    <td class="crew-box">
                        <div class="crew-role">مشرف الحافلة</div>
                        <div class="crew-name">{{ $route->attendant?->employee?->user?->name ?? '—' }}</div>
                        @if($attPhone)
                            <div class="crew-phone">{{ $attPhone }}</div>
                        @endif
                    </td>
                </tr>
            </table>

            @if($route->stops->count() > 0)
                <div class="stops-title">محطات المسار بالترتيب:</div>
                <table class="stops">
                    <thead>
                        <tr>
                            <th style="width: 7%; text-align: center;">#</th>
                            <th style="width: 53%;">اسم المحطة</th>
                            <th style="width: 20%; text-align: center;">الوقت الصباحي</th>
                            <th style="width: 20%; text-align: center;">الوقت المسائي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($route->stops as $stop)
                            <tr>
                                <td style="text-align: center;" class="num">{{ $stop->sort_order }}</td>
                                <td style="font-weight: bold;">{{ $stop->name }}</td>
                                <td style="text-align: center;" class="num">{{ $stop->morning_time ? substr($stop->morning_time, 0, 5) : '—' }}</td>
                                <td style="text-align: center;" class="num">{{ $stop->evening_time ? substr($stop->evening_time, 0, 5) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <div style="text-align: center; padding: 40px; font-size: 14px; color: #6c757d;">لا توجد مسارات أو حافلات مطابقة للتصفية</div>
    @endforelse
</body>
</html>
