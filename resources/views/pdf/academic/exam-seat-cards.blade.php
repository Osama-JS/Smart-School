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
            font-family: 'Tajawal', 'xbriyaz', 'DejaVu Sans', Tahoma, Arial, sans-serif;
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
            width: 49%;
            vertical-align: top;
            padding-bottom: 10px;
        }
        table.cards-grid > tbody > tr > td.card-gap {
            width: 2%;
            padding: 0;
        }
        /* Dashed cut guide for clean trimming after printing */
        .cut-guide {
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            padding: 3px;
            background: #ffffff;
            page-break-inside: avoid;
        }
        .card-box {
            border: 1.5px solid #1e5e3a;
            border-radius: 5px;
            background: #ffffff;
            overflow: hidden;
            position: relative;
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
            color: #f1f5f9;
            line-height: 1.25;
        }
        .card-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #ffffff;
            line-height: 1.3;
        }
        .card-sub {
            font-size: 7.8px;
            color: #e2e8f0;
        }
        .seat-badge {
            background: #ffffff;
            border-radius: 4px;
            padding: 3px 7px;
            text-align: center;
            min-width: 72px;
        }
        .seat-badge-lbl {
            font-size: 7.2px;
            color: #64748b;
            font-weight: bold;
            line-height: 1.2;
        }
        .seat-badge-num {
            font-size: 15.5px;
            font-weight: bold;
            line-height: 1.15;
            direction: ltr;
        }
        .seat-order-tag {
            font-size: 7px;
            color: #475569;
            font-weight: bold;
            border-top: 1px solid #e2e8f0;
            margin-top: 2px;
            padding-top: 1px;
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
            width: 30%;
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
        .photo-placeholder {
            width: 48px;
            height: 58px;
            border: 1px dashed #cbd5e1;
            border-radius: 4px;
            background: #f8fafc;
            text-align: center;
            vertical-align: middle;
            line-height: 56px;
            font-size: 16px;
            font-weight: bold;
            color: #64748b;
        }
        .mini-tt-wrap {
            margin-top: 6px;
            padding-top: 5px;
            border-top: 1px dashed #cbd5e1;
        }
        .mini-tt-title {
            font-size: 7.8px;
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
            padding: 2px 4px;
            font-size: 7.8px;
            color: #334155;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .tt-subj {
            font-weight: bold;
            color: #0f172a;
        }
        .tt-meta {
            color: #64748b;
            font-size: 7px;
            margin-right: 2px;
        }
        .tt-more {
            font-size: 7.2px;
            color: #64748b;
            font-weight: bold;
            text-align: center;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 1.5px 4px;
            margin-top: 2px;
            border-radius: 3px;
        }
        table.card-foot {
            width: 100%;
            border-collapse: collapse;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
        }
        table.card-foot td {
            padding: 4px 8px;
            font-size: 7.6px;
            color: #475569;
            vertical-align: middle;
        }
        .stamp-cell {
            width: 82px;
            text-align: left;
            white-space: nowrap;
            color: #334155;
            font-weight: bold;
            border-right: 1px solid #e2e8f0;
        }

        /* Uniform heights per density preset for 4 / 6 / 8 cards per A4 page */
        .density-4 .card-box { min-height: 310px; }
        .density-4 table.cards-grid > tbody > tr > td.card-slot { padding-bottom: 14px; }
        .density-4 .card-body { padding: 10px 11px; }
        .density-4 table.info-rows td { padding: 4px 5px; font-size: 10.2px; }
        .density-4 .seat-badge-num { font-size: 18px; }
        .density-4 table.mini-tt td { padding: 3px 5px; font-size: 8.2px; }

        .density-6 .card-box { min-height: 210px; }
        .density-6 table.cards-grid > tbody > tr > td.card-slot { padding-bottom: 10px; }

        .density-8 .card-box { min-height: 152px; }
        .density-8 table.cards-grid > tbody > tr > td.card-slot { padding-bottom: 6px; }
        .density-8 table.card-head td { padding: 4px 6px; }
        .density-8 .card-body { padding: 4px 7px; }
        .density-8 table.info-rows td { padding: 1.5px 3px; font-size: 8.4px; }
        .density-8 .seat-badge-num { font-size: 13px; }
        .density-8 .seat-order-tag { font-size: 6.4px; }
        .density-8 .mini-tt-wrap { margin-top: 3px; padding-top: 3px; }
        .density-8 table.mini-tt td { padding: 1px 3px; font-size: 7.2px; }
        .density-8 table.card-foot td { padding: 2.5px 6px; font-size: 7px; }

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
                                        $initialLetter = mb_substr(trim($studentName), 0, 1) ?: 'ط';
                                        $gradeName = $a->enrollment?->division?->grade?->name ?? '';
                                        $divisionName = $a->enrollment?->division?->name ?? '';
                                        $gradeFull = trim(implode(' — ', array_filter([$gradeName, $divisionName]))) ?: '—';
                                        $hallName = $a->hall?->name ?? '—';
                                        $location = trim(implode(' - ', array_filter([$a->hall?->building, $a->hall?->floor])));
                                        $scheduleItems = $timetableByDivision[$a->enrollment?->division_id] ?? [];
                                        $avatarSrc = $avatarMap[$a->id] ?? null;
                                        $maxItems = $cardsPerPage === 8 ? 4 : 8;
                                        $slicedItems = array_slice($scheduleItems, 0, $maxItems);
                                        $remainingCount = max(0, count($scheduleItems) - count($slicedItems));
                                    @endphp
                                    <td class="card-slot">
                                        <div class="cut-guide">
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
                                                        <td style="width: 86px; text-align: left;">
                                                            <div class="seat-badge">
                                                                <div class="seat-badge-lbl">رقم الجلوس</div>
                                                                <div class="seat-badge-num" style="color: {{ $color }};">{{ $a->seat_number }}</div>
                                                                <div class="seat-order-tag">مقعد #{{ $a->seat_index }}</div>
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
                                                            @if($showPhoto)
                                                                <td class="photo-cell">
                                                                    @if($avatarSrc)
                                                                        <div class="photo-box">
                                                                            <img src="{{ $avatarSrc }}" alt="صورة الطالب" />
                                                                        </div>
                                                                    @else
                                                                        <div class="photo-placeholder">{{ $initialLetter }}</div>
                                                                    @endif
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
                                                                            @php
                                                                                $shortDate = !empty($item['exam_date']) ? substr($item['exam_date'], 5) : '';
                                                                                $dayLabel = $item['day_name'] ?? '';
                                                                                $timeLabel = !empty($item['start_time']) ? $item['start_time'] : '';
                                                                            @endphp
                                                                            <td>
                                                                                <span class="tt-subj">{{ $item['subject'] ?? '-' }}</span>
                                                                                <span class="tt-meta">
                                                                                    @if($dayLabel){{ $dayLabel }}@endif
                                                                                    @if($shortDate) {{ $shortDate }}@endif
                                                                                    @if($timeLabel) • {{ $timeLabel }}@endif
                                                                                </span>
                                                                            </td>
                                                                        @endforeach
                                                                        @if(count($ttPair) === 1)
                                                                            <td></td>
                                                                        @endif
                                                                    </tr>
                                                                @endforeach
                                                            </table>
                                                            @if($remainingCount > 0)
                                                                <div class="tt-more">+ {{ $remainingCount }} مواد أخرى في الجدول الكامل</div>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>

                                                <table class="card-foot">
                                                    <tr>
                                                        <td>{{ $instructions !== '' ? $instructions : 'يرجى إحضار هذه البطاقة في جميع أيام الاختبارات.' }}</td>
                                                        <td class="stamp-cell">ختم لجنة الاختبارات</td>
                                                    </tr>
                                                </table>
                                            </div>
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
