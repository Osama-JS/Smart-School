@php
    $design = $reportDesign ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $colorBy = $cardTheme['color_by'] ?? 'fixed';
    $fixedColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($cardTheme['primary_color'] ?? ''))
        ? $cardTheme['primary_color']
        : ($brandColor ?? ($design['default_brand_color'] ?? '#1e5e3a'));
    $autoPalette = ['#1e5e3a', '#1d4ed8', '#7c2d12', '#6d28d9', '#0f766e', '#b45309', '#be123c', '#334155'];

    $resolveColor = function ($assignment) use ($colorBy, $fixedColor, $autoPalette) {
        if ($colorBy === 'grade') {
            $gid = (int) ($assignment->enrollment?->division?->grade_id ?? 0);
            return $autoPalette[$gid % count($autoPalette)];
        }
        if ($colorBy === 'hall') {
            $hid = (int) ($assignment->hall_id ?? 0);
            return $autoPalette[$hid % count($autoPalette)];
        }
        return $fixedColor;
    };

    // 12 labels per A4 page (3 columns x 4 rows)
    $pages = $assignments->chunk(12);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>ملصقات الطاولات — {{ $examSchedule->title }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Tajawal', 'xbriyaz', 'DejaVu Sans', Tahoma, Arial, sans-serif;
            direction: rtl;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .page-block {
            width: 100%;
            page-break-after: always;
        }
        .page-block:last-child {
            page-break-after: auto;
        }
        table.labels-grid {
            width: 100%;
            border-collapse: collapse;
        }
        table.labels-grid > tbody > tr > td.label-slot {
            width: 32%;
            vertical-align: top;
            padding-bottom: 8px;
        }
        table.labels-grid > tbody > tr > td.label-gap {
            width: 2%;
            padding: 0;
        }
        .cut-guide {
            border: 1px dashed #cbd5e1;
            border-radius: 5px;
            padding: 3px;
            background: #ffffff;
            page-break-inside: avoid;
        }
        .label-card {
            border: 1.5px solid #1e5e3a;
            border-radius: 4px;
            overflow: hidden;
            background: #ffffff;
            min-height: 158px;
        }
        table.label-top {
            width: 100%;
            border-collapse: collapse;
            color: #ffffff;
        }
        table.label-top td {
            padding: 4px 7px;
            font-size: 7.8px;
            font-weight: bold;
            vertical-align: middle;
        }
        .label-body {
            padding: 10px 8px 8px 8px;
            text-align: center;
        }
        .seat-lbl {
            font-size: 7.5px;
            font-weight: bold;
            color: #64748b;
            margin-bottom: 2px;
        }
        .seat-big {
            font-size: 26px;
            font-weight: bold;
            line-height: 1.1;
            direction: ltr;
            margin: 2px 0;
        }
        .seat-idx-pill {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 1px 6px;
            font-size: 7.5px;
            font-weight: bold;
            color: #334155;
            margin-top: 2px;
        }
        .divider {
            border-top: 1px solid #e2e8f0;
            margin: 7px 0 6px 0;
        }
        .student-name {
            font-size: 10.8px;
            font-weight: bold;
            color: #0f172a;
            line-height: 1.3;
        }
        .student-meta {
            font-size: 8.6px;
            color: #475569;
            font-weight: bold;
            margin-top: 3px;
        }
        .hall-meta {
            font-size: 8px;
            color: #64748b;
            margin-top: 2px;
        }
        .empty-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 28px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
            margin-top: 30px;
        }
    </style>
</head>
<body>
    @if($assignments->isEmpty())
        <div class="empty-box">
            لا يوجد طلاب موزَّعون لهذا الجدول حتى الآن. يرجى تنفيذ التوزيع أولاً ثم طباعة ملصقات الطاولات.
        </div>
    @else
        @foreach($pages as $pageAssignments)
            <div class="page-block">
                <table class="labels-grid">
                    <tbody>
                        @foreach($pageAssignments->chunk(3) as $row)
                            <tr>
                                @foreach($row->values() as $colIdx => $a)
                                    @if($colIdx > 0)
                                        <td class="label-gap"></td>
                                    @endif
                                    @php
                                        $color = $resolveColor($a);
                                        $studentName = $a->enrollment?->student?->user?->name ?? '—';
                                        $gradeName = $a->enrollment?->division?->grade?->name ?? '';
                                        $divisionName = $a->enrollment?->division?->name ?? '';
                                        $gradeFull = trim(implode(' — ', array_filter([$gradeName, $divisionName]))) ?: '—';
                                        $hallName = $a->hall?->name ?? '—';
                                        $location = trim(implode(' - ', array_filter([$a->hall?->building, $a->hall?->floor])));
                                    @endphp
                                    <td class="label-slot">
                                        <div class="cut-guide">
                                            <div class="label-card" style="border-color: {{ $color }};">
                                                <table class="label-top" style="background-color: {{ $color }};">
                                                    <tr>
                                                        <td style="text-align: right;">{{ $hallName }}</td>
                                                        <td style="text-align: left;">{{ \Illuminate\Support\Str::limit($examSchedule->title, 18) }}</td>
                                                    </tr>
                                                </table>
                                                <div class="label-body">
                                                    <div class="seat-lbl">رقم الجلوس</div>
                                                    <div class="seat-big" style="color: {{ $color }};">{{ $a->seat_number }}</div>
                                                    <span class="seat-idx-pill">مقعد #{{ $a->seat_index }}</span>
                                                    <div class="divider"></div>
                                                    <div class="student-name">{{ $studentName }}</div>
                                                    <div class="student-meta">{{ $gradeFull }}</div>
                                                    @if($location)
                                                        <div class="hall-meta">{{ $location }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                @endforeach
                                @for($empty = $row->count(); $empty < 3; $empty++)
                                    <td class="label-gap"></td>
                                    <td class="label-slot"></td>
                                @endfor
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif
</body>
</html>
