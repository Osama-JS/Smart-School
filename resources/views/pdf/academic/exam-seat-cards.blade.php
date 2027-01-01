@php
    $design = $reportDesign ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $schoolName = $schoolName ?? ($design['school_name'] ?? 'مدارس القيم الأهلية');
    $branchName = $design['branch_name'] ?? '';
    $colorBy = $cardTheme['color_by'] ?? 'fixed';
    $fixedColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($cardTheme['primary_color'] ?? ''))
        ? $cardTheme['primary_color']
        : ($brandColor ?? '#1e5e3a');
    $cardsPerPage = in_array((int) ($cardTheme['cards_per_page'] ?? 6), [4, 6, 8], true)
        ? (int) $cardTheme['cards_per_page']
        : 6;
    $showTimetable = (bool) ($cardTheme['show_timetable'] ?? true);
    $showPhoto = (bool) ($cardTheme['show_photo'] ?? false);
    $instructions = trim((string) ($cardTheme['instructions'] ?? ''));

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

    $densityClass = $cardsPerPage === 4 ? 'density-4' : ($cardsPerPage === 8 ? 'density-8' : 'density-6');
    $pages = $assignments->chunk($cardsPerPage);
    $academicYearName = $examSchedule->period?->semester?->academicYear?->name ?? '';
    $semesterName = $examSchedule->period?->semester?->name ?? '';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطاقات أرقام الجلوس — {{ $examSchedule->title }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'xbriyaz', 'Tajawal', 'DejaVu Sans', Tahoma, Arial, sans-serif;
            direction: rtl;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 0;
            font-size: 10px;
            line-height: 1.4;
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
        table.cards-grid {
            width: 100%;
            border-collapse: collapse;
        }
        table.cards-grid > tbody > tr > td.card-slot {
            width: 48.8%;
            vertical-align: top;
            padding-bottom: 10px;
        }
        table.cards-grid > tbody > tr > td.card-gap {
            width: 2.4%;
            padding: 0;
        }
        .card-box {
            border: 1.5px solid #1e5e3a;
            border-radius: 6px;
            background: #ffffff;
            overflow: hidden;
            page-break-inside: avoid;
        }
        table.card-head {
            width: 100%;
            border-collapse: collapse;
        }
        table.card-head td {
            padding: 6px 8px;
            vertical-align: middle;
            color: #ffffff;
        }
        .card-logo-box {
            width: 34px;
            height: 34px;
            background: #ffffff;
            border-radius: 4px;
            padding: 2px;
            text-align: center;
        }
        .card-logo-box img {
            max-width: 28px;
            max-height: 28px;
        }
        .card-school {
            font-size: 8.5px;
            color: #e2f5ea;
            line-height: 1.25;
        }
        .card-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.3;
        }
        .card-sub {
            font-size: 8px;
            color: #dcfce7;
        }
        .seat-badge {
            background: #ffffff;
            border-radius: 4px;
            padding: 3px 8px;
            text-align: center;
            min-width: 68px;
        }
        .seat-badge-lbl {
            font-size: 7.5px;
            color: #64748b;
            font-weight: bold;
            line-height: 1.2;
        }
        .seat-badge-num {
            font-size: 15px;
            font-weight: bold;
            line-height: 1.15;
            direction: ltr;
        }
        .card-body {
            padding: 7px 9px;
        }
        table.info-layout {
            width: 100%;
            border-collapse: collapse;
        }
        table.info-layout td {
            vertical-align: top;
        }
        table.info-rows {
            width: 100%;
            border-collapse: collapse;
        }
        table.info-rows td {
            padding: 2.5px 4px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 9.2px;
        }
        table.info-rows tr:last-child td {
            border-bottom: none;
        }
        table.info-rows td.lbl {
            width: 28%;
            color: #475569;
            font-weight: bold;
            white-space: nowrap;
        }
        table.info-rows td.val {
            color: #0f172a;
            font-weight: bold;
        }
        .photo-cell {
            width: 54px;
            padding-right: 6px;
            text-align: left;
        }
        .photo-box {
            width: 48px;
            height: 58px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            overflow: hidden;
            background: #f8fafc;
            text-align: center;
        }
        .photo-box img {
            width: 48px;
            height: 58px;
            object-fit: cover;
        }
        .mini-tt-wrap {
            margin-top: 6px;
            padding-top: 5px;
            border-top: 1px dashed #cbd5e1;
        }
        .mini-tt-title {
            font-size: 8px;
            font-weight: bold;
            color: #475569;
            margin-bottom: 3px;
        }
        table.mini-tt {
            width: 100%;
            border-collapse: collapse;
        }
        table.mini-tt td {
            width: 50%;
            padding: 1.5px 4px;
            font-size: 8px;
            color: #334155;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .tt-subj {
            font-weight: bold;
            color: #0f172a;
        }
        .tt-date {
            color: #64748b;
            direction: ltr;
            font-size: 7.5px;
        }
        .card-foot {
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            padding: 4px 8px;
            font-size: 8px;
            color: #475569;
            text-align: center;
        }
        /* Density presets for 4 / 6 / 8 cards per A4 page */
        .density-4 table.cards-grid > tbody > tr > td.card-slot { padding-bottom: 14px; }
        .density-4 .card-body { padding: 10px 11px; }
        .density-4 table.info-rows td { padding: 4px 5px; font-size: 10.2px; }
        .density-4 .seat-badge-num { font-size: 18px; }

        .density-8 table.cards-grid > tbody > tr > td.card-slot { padding-bottom: 6px; }
        .density-8 table.card-head td { padding: 4px 6px; }
        .density-8 .card-body { padding: 4px 7px; }
        .density-8 table.info-rows td { padding: 1.5px 3px; font-size: 8.5px; }
        .density-8 .seat-badge-num { font-size: 13px; }
        .density-8 .mini-tt-wrap { margin-top: 3px; padding-top: 3px; }
        .density-8 table.mini-tt td { padding: 1px 3px; font-size: 7.3px; }
        .density-8 .card-foot { padding: 2.5px 6px; font-size: 7.3px; }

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
<body class="{{ $densityClass }}">
    @if($assignments->isEmpty())
        <div class="empty-box">
            لا يوجد طلاب موزَّعون لهذا الجدول حتى الآن. يرجى تنفيذ التوزيع أولاً ثم إعادة الطباعة.
        </div>
    @else
        @foreach($pages as $pageAssignments)
            <div class="page-block">
                <table class="cards-grid">
                    <tbody>
                        @foreach($pageAssignments->chunk(2) as $pair)
                            <tr>
                                @foreach($pair->values() as $colIdx => $a)
                                    @if($colIdx === 1)
                                        <td class="card-gap"></td>
                                    @endif
                                    @php
                                        $color = $resolveColor($a);
                                        $studentName = $a->enrollment?->student?->user?->name ?? '—';
                                        $gradeName = $a->enrollment?->division?->grade?->name ?? '';
                                        $divisionName = $a->enrollment?->division?->name ?? '';
                                        $gradeFull = trim(implode(' — ', array_filter([$gradeName, $divisionName]))) ?: '—';
                                        $hallName = $a->hall?->name ?? '—';
                                        $location = trim(implode(' - ', array_filter([$a->hall?->building, $a->hall?->floor])));
                                        $scheduleItems = $timetableByDivision[$a->enrollment?->division_id] ?? [];
                                        $avatarSrc = $avatarMap[$a->id] ?? null;
                                        $maxItems = $cardsPerPage === 8 ? 4 : 6;
                                        $slicedItems = array_slice($scheduleItems, 0, $maxItems);
                                    @endphp
                                    <td class="card-slot">
                                        <div class="card-box" style="border-color: {{ $color }};">
                                            <table class="card-head" style="background-color: {{ $color }};">
                                                <tr>
                                                    @if(!empty($logoSrc))
                                                        <td style="width: 42px; padding-left: 2px;">
                                                            <div class="card-logo-box">
                                                                <img src="{{ $logoSrc }}" alt="شعار" />
                                                            </div>
                                                        </td>
                                                    @endif
                                                    <td>
                                                        <div class="card-school">
                                                            {{ $schoolName }}@if($branchName) — {{ $branchName }}@endif
                                                        </div>
                                                        <div class="card-title">{{ $examSchedule->title }}</div>
                                                        @if($academicYearName || $semesterName)
                                                            <div class="card-sub">
                                                                {{ trim(implode(' • ', array_filter([$academicYearName, $semesterName]))) }}
                                                            </div>
                                                        @endif
                                                    </td>
                                                    <td style="width: 82px; text-align: left;">
                                                        <div class="seat-badge">
                                                            <div class="seat-badge-lbl">رقم الجلوس</div>
                                                            <div class="seat-badge-num" style="color: {{ $color }};">{{ $a->seat_number }}</div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </table>

                                            <div class="card-body">
                                                <table class="info-layout">
                                                    <tr>
                                                        <td>
                                                            <table class="info-rows">
                                                                <tr>
                                                                    <td class="lbl">اسم الطالب:</td>
                                                                    <td class="val">{{ $studentName }}</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="lbl">الصف والشعبة:</td>
                                                                    <td class="val">{{ $gradeFull }}</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="lbl">قاعة الاختبار:</td>
                                                                    <td class="val" style="color: {{ $color }};">
                                                                        {{ $hallName }}
                                                                        @if($location)
                                                                            <span style="color: #64748b; font-weight: normal;">({{ $location }})</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            </table>
                                                        </td>
                                                        @if($showPhoto && $avatarSrc)
                                                            <td class="photo-cell">
                                                                <div class="photo-box">
                                                                    <img src="{{ $avatarSrc }}" alt="صورة الطالب" />
                                                                </div>
                                                            </td>
                                                        @endif
                                                    </tr>
                                                </table>

                                                @if($showTimetable && count($slicedItems) > 0)
                                                    <div class="mini-tt-wrap">
                                                        <div class="mini-tt-title">جدول الاختبارات:</div>
                                                        <table class="mini-tt">
                                                            @foreach(array_chunk($slicedItems, 2) as $ttPair)
                                                                <tr>
                                                                    @foreach($ttPair as $item)
                                                                        <td>
                                                                            <span class="tt-subj">{{ $item['subject'] ?? '-' }}</span>
                                                                            @if(!empty($item['exam_date']))
                                                                                — <span class="tt-date">{{ $item['exam_date'] }}</span>
                                                                            @endif
                                                                        </td>
                                                                    @endforeach
                                                                    @if(count($ttPair) === 1)
                                                                        <td></td>
                                                                    @endif
                                                                </tr>
                                                            @endforeach
                                                        </table>
                                                    </div>
                                                @endif
                                            </div>

                                            @if($instructions !== '')
                                                <div class="card-foot">{{ $instructions }}</div>
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                                @if($pair->count() === 1)
                                    <td class="card-gap"></td>
                                    <td class="card-slot"></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif
</body>
</html>
