@php
    $design = $reportDesign ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $colorBy = $cardTheme['color_by'] ?? 'fixed';
    $defaultColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($cardTheme['primary_color'] ?? ''))
        ? $cardTheme['primary_color']
        : (preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($brandColor ?? ''))
            ? $brandColor
            : (preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($design['default_brand_color'] ?? ''))
                ? $design['default_brand_color']
                : '#1e5e3a'));
    $autoPalette = ['#1e5e3a', '#1d4ed8', '#7c2d12', '#6d28d9', '#0f766e', '#b45309', '#be123c', '#334155'];
    $mixWithWhite = static function (string $hex, float $whiteRatio = 0.92): string {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return '#f8fafc';
        }
        $r = (int) round(hexdec(substr($hex, 0, 2)) * (1 - $whiteRatio) + 255 * $whiteRatio);
        $g = (int) round(hexdec(substr($hex, 2, 2)) * (1 - $whiteRatio) + 255 * $whiteRatio);
        $b = (int) round(hexdec(substr($hex, 4, 2)) * (1 - $whiteRatio) + 255 * $whiteRatio);
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    };

    $republic = $design['republic'] ?? 'الجمهورية اليمنية';
    $ministry = $design['ministry'] ?? 'وزارة التربية والتعليم والبحث العلمي';
    $schoolName = $schoolName ?? ($design['school_name'] ?? 'مدارس القيم الأهلية');
    $branchName = $design['branch_name'] ?? ($examSchedule->period?->branch?->name ?? '');
    $showHeader = (bool) ($design['show_header'] ?? true);
    $showFooter = (bool) ($design['show_footer'] ?? true);
    $footerNotice = trim((string) ($design['footer_notice'] ?? '')) ?: 'وثيقة رسمية صادرة عن لجنة الاختبارات والكنترول — تُسلَّم بعد انتهاء الجلسة مرفقة بأوراق الإجابة.';
    $printedAt = now()->format('Y/m/d H:i');

    $academicYearName = $examSchedule->period?->semester?->academicYear?->name ?? date('Y');
    $semesterName = $examSchedule->period?->semester?->name ?? '—';
    $periodName = $examSchedule->period?->month_name ?? '';
    $gradeSubjects = $gradeSubjectsSummary ?? [];

    $gradePalette = [
        ['bg' => '#ecfdf5', 'text' => '#065f46', 'border' => '#a7f3d0'],
        ['bg' => '#eff6ff', 'text' => '#1e40af', 'border' => '#bfdbfe'],
        ['bg' => '#fef3c7', 'text' => '#92400e', 'border' => '#fcd34d'],
        ['bg' => '#f5f3ff', 'text' => '#5b21b6', 'border' => '#ddd6fe'],
        ['bg' => '#fff1f2', 'text' => '#9f1239', 'border' => '#fecdd3'],
        ['bg' => '#f0fdfa', 'text' => '#115e59', 'border' => '#99f6e4'],
    ];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف مناداة وحضور القاعات — {{ $examSchedule->title }}</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Tajawal', 'xbriyaz', 'DejaVu Sans', Tahoma, Arial, sans-serif;
            direction: rtl;
            text-align: right;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 0;
            font-size: 10px;
            line-height: 1.4;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .hall-page {
            page-break-after: always;
        }
        .hall-page:last-child {
            page-break-after: auto;
        }
        .top-accent {
            width: 100%;
            height: 4px;
            margin-bottom: 8px;
        }
        .letterhead-spacer {
            height: 24mm;
            border: 1px dashed #cbd5e1;
            margin-bottom: 8px;
        }
        table {
            border-collapse: collapse;
        }
        /* Official 3-Column Letterhead */
        table.lh-table {
            width: 100%;
            border-bottom: 1.5px solid #cbd5e1;
            margin-bottom: 8px;
        }
        table.lh-table > tbody > tr > td {
            vertical-align: middle;
            padding-bottom: 7px;
        }
        .lh-org-line {
            font-size: 9px;
            color: #475569;
            font-weight: 700;
            line-height: 1.35;
        }
        .lh-school {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 2px;
        }
        .lh-dept {
            display: inline-block;
            font-size: 8.5px;
            font-weight: 700;
            color: #334155;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 1px 6px;
            margin-top: 3px;
        }
        .logo-box {
            width: 56px;
            height: 56px;
            margin: 0 auto;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #ffffff;
            text-align: center;
            vertical-align: middle;
        }
        .logo-box img {
            max-width: 48px;
            max-height: 48px;
            display: inline-block;
        }
        table.lh-meta {
            width: 100%;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
        }
        table.lh-meta td {
            border-bottom: 1px solid #e2e8f0;
            padding: 2.5px 6px;
            font-size: 8.5px;
        }
        table.lh-meta tr:last-child td {
            border-bottom: none;
        }
        .lh-meta-lbl {
            color: #64748b;
            font-weight: 700;
            width: 42%;
            white-space: nowrap;
        }
        .lh-meta-val {
            color: #0f172a;
            font-weight: 700;
        }
        /* Title Banner */
        table.banner-table {
            width: 100%;
            border: 1px solid #cbd5e1;
            margin-bottom: 7px;
        }
        table.banner-table td {
            padding: 7px 10px;
            vertical-align: middle;
        }
        .banner-title {
            font-size: 13.5px;
            font-weight: 800;
            color: #0f172a;
            margin: 0;
        }
        .banner-sub {
            font-size: 9px;
            color: #475569;
            margin-top: 2px;
        }
        .loc-pill {
            display: inline-block;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 2px 7px;
            font-size: 8.5px;
            font-weight: 700;
            color: #334155;
        }
        .mixed-pill {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fcd34d;
            border-radius: 3px;
            padding: 2px 7px;
            font-size: 8.5px;
            font-weight: 700;
            margin-top: 3px;
        }
        /* 4-Column Hall KPI Strip */
        table.kpi-table {
            width: 100%;
            margin-bottom: 7px;
        }
        table.kpi-table td {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 5.5px 8px;
            vertical-align: top;
        }
        .kpi-lbl {
            font-size: 8px;
            color: #64748b;
            font-weight: 700;
        }
        .kpi-val {
            font-size: 12px;
            color: #0f172a;
            font-weight: 800;
            margin-top: 2px;
        }
        .kpi-sub {
            font-size: 8px;
            color: #475569;
            margin-top: 2px;
        }
        .grade-chip {
            display: inline-block;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 1px 5px;
            font-size: 8px;
            font-weight: 700;
            color: #334155;
            margin-left: 3px;
            margin-top: 2px;
        }
        /* Session Fill-in & Subjects Strip */
        table.session-table {
            width: 100%;
            border: 1px solid #cbd5e1;
            margin-bottom: 8px;
            background: #ffffff;
        }
        table.session-table td {
            border-bottom: 1px solid #e2e8f0;
            border-left: 1px solid #e2e8f0;
            padding: 5px 8px;
            font-size: 9px;
            color: #334155;
            vertical-align: middle;
        }
        table.session-table td:last-child {
            border-left: none;
        }
        table.session-table tr:last-child td {
            border-bottom: none;
        }
        .subjects-cell {
            background: #f8fafc;
            font-size: 8.5px;
            line-height: 1.5;
        }
        /* Main Attendance & Sign-in Table */
        table.roster-table {
            width: 100%;
            border: 1px solid #94a3b8;
        }
        table.roster-table thead {
            display: table-header-group;
        }
        table.roster-table tbody tr {
            page-break-inside: avoid;
        }
        table.roster-table th {
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            padding: 7px 5px;
            border-left: 1px solid rgba(255, 255, 255, 0.25);
            border-bottom: 1px solid #64748b;
            white-space: nowrap;
            text-align: center;
        }
        table.roster-table th:last-child {
            border-left: none;
        }
        table.roster-table td {
            border-bottom: 1px solid #cbd5e1;
            border-left: 1px solid #e2e8f0;
            padding: 7px 6px;
            font-size: 9.5px;
            vertical-align: middle;
            color: #0f172a;
        }
        table.roster-table td:last-child {
            border-left: none;
        }
        table.roster-table tbody tr:last-child td {
            border-bottom: none;
        }
        .row-alt td {
            background: #f8fafc;
        }
        .seq-cell {
            text-align: center;
            color: #64748b;
            font-weight: 700;
            font-size: 9px;
        }
        .seat-num-cell {
            text-align: center;
            font-weight: 800;
            font-size: 10.5px;
            direction: ltr;
            white-space: nowrap;
        }
        .seat-pill {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 1px 5px;
            font-size: 8.5px;
            font-weight: 700;
            color: #334155;
            direction: ltr;
        }
        .student-name {
            font-weight: 700;
            font-size: 9.8px;
            color: #0f172a;
        }
        .grade-tag {
            display: inline-block;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 1.5px 5px;
            font-size: 8.5px;
            font-weight: 700;
        }
        .att-cell {
            text-align: center;
            font-size: 9px;
            font-weight: 700;
            color: #334155;
            white-space: nowrap;
        }
        .cb {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1.2px solid #475569;
            border-radius: 1px;
            vertical-align: middle;
            margin-left: 2px;
            background: #ffffff;
        }
        /* Unified Committee Handover & Signatures Protocol */
        .protocol-wrap {
            margin-top: 10px;
            page-break-inside: avoid;
        }
        table.protocol-table {
            width: 100%;
            border: 1px solid #94a3b8;
        }
        .protocol-hdr td {
            background: #f1f5f9;
            border-bottom: 1px solid #cbd5e1;
            padding: 5px 9px;
            font-size: 9.5px;
            font-weight: 800;
            color: #0f172a;
        }
        table.protocol-table td.proto-stat {
            border-left: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
            padding: 6px 8px;
            font-size: 9px;
            color: #334155;
            background: #ffffff;
            text-align: center;
        }
        table.protocol-table td.proto-stat:last-child {
            border-left: none;
        }
        .proto-stat-lbl {
            font-size: 8px;
            color: #64748b;
            font-weight: 700;
        }
        .proto-stat-val {
            font-size: 11px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 3px;
        }
        .proto-blank {
            border-bottom: 1px dotted #64748b;
            height: 14px;
            margin: 3px 10px 0 10px;
        }
        table.protocol-table td.sig-cell {
            border-left: 1px solid #cbd5e1;
            padding: 7px 10px 8px 10px;
            vertical-align: top;
            background: #ffffff;
            width: 33.33%;
        }
        table.protocol-table td.sig-cell:last-child {
            border-left: none;
        }
        .sig-title {
            font-size: 9px;
            font-weight: 800;
            color: #0f172a;
        }
        .sig-space {
            height: 26px;
        }
        .sig-meta {
            font-size: 8.2px;
            color: #475569;
            border-top: 1px dotted #94a3b8;
            padding-top: 3px;
        }
        /* Footer Strip */
        table.footer-table {
            width: 100%;
            margin-top: 8px;
            border-top: 1px solid #cbd5e1;
        }
        table.footer-table td {
            padding-top: 4px;
            font-size: 7.8px;
            color: #64748b;
        }
        .empty-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            padding: 28px 16px;
            text-align: center;
            color: #475569;
            font-size: 11px;
            font-weight: 700;
            margin: 18px 0;
        }
        .ltr {
            direction: ltr;
            unicode-bidi: embed;
        }
    </style>
</head>
<body>
    @if(empty($hallSummary))
        <div class="top-accent" style="background: {{ $defaultColor }};"></div>

        @if($showHeader)
            <table class="lh-table">
                <tr>
                    <td style="width: 40%;">
                        <div class="lh-org-line">{{ $republic }}</div>
                        <div class="lh-org-line">{{ $ministry }}</div>
                        <div class="lh-school">{{ $schoolName }}@if($branchName) — {{ $branchName }}@endif</div>
                        <div class="lh-dept">لجنة الاختبارات والكنترول</div>
                    </td>
                    <td style="width: 20%; text-align: center;">
                        @if(!empty($logoSrc))
                            <table class="logo-box">
                                <tr>
                                    <td style="text-align: center; vertical-align: middle;">
                                        <img src="{{ $logoSrc }}" alt="شعار المدرسة">
                                    </td>
                                </tr>
                            </table>
                        @endif
                    </td>
                    <td style="width: 40%;">
                        <table class="lh-meta">
                            <tr>
                                <td class="lh-meta-lbl">رقم الوثيقة</td>
                                <td class="lh-meta-val ltr" style="text-align: right;">EXM-RST-{{ $examSchedule->id }}</td>
                            </tr>
                            <tr>
                                <td class="lh-meta-lbl">العام الدراسي</td>
                                <td class="lh-meta-val">{{ $academicYearName }}</td>
                            </tr>
                            <tr>
                                <td class="lh-meta-lbl">الفصل الدراسي</td>
                                <td class="lh-meta-val">{{ $semesterName }}</td>
                            </tr>
                            <tr>
                                <td class="lh-meta-lbl">تاريخ الطباعة</td>
                                <td class="lh-meta-val ltr" style="text-align: right;">{{ $printedAt }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        @else
            <div class="letterhead-spacer"></div>
        @endif

        <table class="banner-table" style="border-right: 4px solid {{ $defaultColor }}; background: {{ $mixWithWhite($defaultColor, 0.94) }};">
            <tr>
                <td>
                    <div class="banner-title">كشف مناداة وحضور القاعات</div>
                    <div class="banner-sub">{{ implode(' • ', array_filter([$examSchedule->title, $semesterName, $periodName])) }}</div>
                </td>
            </tr>
        </table>

        <div class="empty-box">
            لا يوجد طلاب موزَّعون على قاعات لهذا الاختبار حتى الآن.
        </div>

        @if($showFooter)
            <table class="footer-table">
                <tr>
                    <td style="width: 72%;">{{ $footerNotice }}</td>
                    <td style="width: 28%; text-align: left;" class="ltr">EXM-RST-{{ $examSchedule->id }} • {{ $printedAt }}</td>
                </tr>
            </table>
        @endif
    @else
        @foreach($hallSummary as $hs)
            @php
                $hallId = (int) ($hs['hall_id'] ?? 0);
                $hallColor = $colorBy === 'hall'
                    ? $autoPalette[$hallId % count($autoPalette)]
                    : $defaultColor;
                $hallTint = $mixWithWhite($hallColor, 0.94);

                $seats = $assignmentsByHall[$hs['hall_id']] ?? collect();
                $assignedCount = (int) ($hs['assigned_count'] ?? $seats->count());
                $capacity = (int) ($hs['capacity'] ?? 0);
                $occupancyPct = $capacity > 0 ? (int) round(($assignedCount / $capacity) * 100) : 0;

                $location = trim(implode(' — ', array_filter([$hs['building'] ?? null, $hs['floor'] ?? null])));
                $subtitleParts = array_filter([$examSchedule->title, $semesterName, $periodName]);
                $hallGradeNames = collect($hs['grades_breakdown'] ?? [])->pluck('grade_name')->filter()->unique()->all();
                $isMixedHall = !empty($hs['is_mixed']);
                $relevantGradeSubjects = !empty($hallGradeNames)
                    ? array_intersect_key($gradeSubjects, array_flip($hallGradeNames))
                    : $gradeSubjects;
                $docRef = 'EXM-' . $examSchedule->id . '-H' . $hallId;
            @endphp
            <div class="hall-page">
                <div class="top-accent" style="background: {{ $hallColor }};"></div>

                @if($showHeader)
                    <table class="lh-table">
                        <tr>
                            <td style="width: 40%;">
                                <div class="lh-org-line">{{ $republic }}</div>
                                <div class="lh-org-line">{{ $ministry }}</div>
                                <div class="lh-school">{{ $schoolName }}@if($branchName) — {{ $branchName }}@endif</div>
                                <div class="lh-dept" style="border-color: {{ $mixWithWhite($hallColor, 0.65) }}; color: {{ $hallColor }}; background: {{ $hallTint }};">لجنة الاختبارات والكنترول</div>
                            </td>
                            <td style="width: 20%; text-align: center;">
                                @if(!empty($logoSrc))
                                    <table class="logo-box">
                                        <tr>
                                            <td style="text-align: center; vertical-align: middle;">
                                                <img src="{{ $logoSrc }}" alt="شعار المدرسة">
                                            </td>
                                        </tr>
                                    </table>
                                @endif
                            </td>
                            <td style="width: 40%;">
                                <table class="lh-meta">
                                    <tr>
                                        <td class="lh-meta-lbl">رقم الوثيقة</td>
                                        <td class="lh-meta-val ltr" style="text-align: right; color: {{ $hallColor }};">{{ $docRef }}</td>
                                    </tr>
                                    <tr>
                                        <td class="lh-meta-lbl">العام الدراسي</td>
                                        <td class="lh-meta-val">{{ $academicYearName }}</td>
                                    </tr>
                                    <tr>
                                        <td class="lh-meta-lbl">الفصل الدراسي</td>
                                        <td class="lh-meta-val">{{ $semesterName }}</td>
                                    </tr>
                                    <tr>
                                        <td class="lh-meta-lbl">تاريخ الطباعة</td>
                                        <td class="lh-meta-val ltr" style="text-align: right;">{{ $printedAt }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                @else
                    <div class="letterhead-spacer"></div>
                @endif

                <table class="banner-table" style="border-right: 4px solid {{ $hallColor }}; background: {{ $hallTint }};">
                    <tr>
                        <td style="width: 72%;">
                            <div class="banner-title">كشف مناداة وحضور القاعة — <span style="color: {{ $hallColor }};">{{ $hs['hall_name'] }}</span></div>
                            <div class="banner-sub">{{ implode(' • ', $subtitleParts) }}</div>
                        </td>
                        <td style="width: 28%; text-align: left;">
                            @if($location)
                                <div><span class="loc-pill">{{ $location }}</span></div>
                            @endif
                            @if($isMixedHall)
                                <div><span class="mixed-pill">قاعة مشتركة بين عدة صفوف</span></div>
                            @endif
                        </td>
                    </tr>
                </table>

                <table class="kpi-table">
                    <tr>
                        <td style="width: 24%;">
                            <div class="kpi-lbl">القاعة والموقع</div>
                            <div class="kpi-val" style="color: {{ $hallColor }};">{{ $hs['hall_name'] }}</div>
                            <div class="kpi-sub">{{ $location ?: 'المبنى الرئيسي' }}</div>
                        </td>
                        <td style="width: 20%;">
                            <div class="kpi-lbl">الطلاب / السعة</div>
                            <div class="kpi-val ltr" style="text-align: right;">{{ $assignedCount }} / {{ $capacity }}</div>
                            <div class="kpi-sub">نسبة الإشغال: <strong style="color: {{ $hallColor }};">{{ $occupancyPct }}%</strong></div>
                        </td>
                        <td style="width: 24%;">
                            <div class="kpi-lbl">مدى أرقام الجلوس</div>
                            <div class="kpi-val ltr" style="text-align: right; color: {{ $hallColor }};">{{ $hs['first_seat'] ?? '—' }} — {{ $hs['last_seat'] ?? '—' }}</div>
                            <div class="kpi-sub">تسلسل المقاعد: <span class="ltr">1 — {{ $seats->count() }}</span></div>
                        </td>
                        <td style="width: 32%;">
                            <div class="kpi-lbl">توزيع الصفوف داخل القاعة</div>
                            <div>
                                @forelse($hs['grades_breakdown'] ?? [] as $g)
                                    <span class="grade-chip">{{ $g['grade_name'] }}: {{ $g['count'] }}</span>
                                @empty
                                    <span class="kpi-sub">—</span>
                                @endforelse
                            </div>
                        </td>
                    </tr>
                </table>

                <table class="session-table">
                    <tr>
                        <td style="width: 34%;"><strong>اليوم والتاريخ:</strong> &nbsp; ______ / ______ / 202__</td>
                        <td style="width: 36%;"><strong>المادة:</strong> &nbsp; ____________________________</td>
                        <td style="width: 30%;"><strong>الفترة / الوقت:</strong> &nbsp; _______________</td>
                    </tr>
                    @if(!empty($relevantGradeSubjects))
                        <tr>
                            <td colspan="3" class="subjects-cell">
                                <strong style="color: #0f172a;">المواد المقررة حسب الصف:</strong>
                                @foreach($relevantGradeSubjects as $gName => $subs)
                                    <span style="margin-right: 10px;"><strong style="color: {{ $hallColor }};">{{ $gName }}:</strong> {{ $subs }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endif
                </table>

                <table class="roster-table">
                    <thead>
                        <tr style="background: {{ $hallColor }};">
                            <th style="width: 4%; background: {{ $hallColor }};">م</th>
                            <th style="width: 11%; background: {{ $hallColor }};">رقم الجلوس</th>
                            <th style="width: 6%; background: {{ $hallColor }};">المقعد</th>
                            <th style="width: 28%; text-align: right; background: {{ $hallColor }};">اسم الطالب الرباعي</th>
                            <th style="width: 17%; text-align: right; background: {{ $hallColor }};">الصف والشعبة</th>
                            <th style="width: 10%; background: {{ $hallColor }};">الحضور</th>
                            <th style="width: 12%; background: {{ $hallColor }};">توقيع الطالب</th>
                            <th style="width: 12%; text-align: right; background: {{ $hallColor }};">ملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($seats as $idx => $s)
                            @php
                                $gid = (int) ($s->enrollment?->division?->grade_id ?? 0);
                                $gStyle = $gradePalette[$gid % count($gradePalette)];
                                $gradeLabel = trim(implode(' — ', array_filter([$s->enrollment?->division?->grade?->name, $s->enrollment?->division?->name]))) ?: '—';
                            @endphp
                            <tr class="{{ $idx % 2 === 1 ? 'row-alt' : '' }}">
                                <td class="seq-cell">{{ $idx + 1 }}</td>
                                <td class="seat-num-cell" style="color: {{ $hallColor }};">{{ $s->seat_number }}</td>
                                <td style="text-align: center;"><span class="seat-pill">#{{ $s->seat_index }}</span></td>
                                <td class="student-name">{{ $s->enrollment?->student?->user?->name ?? '—' }}</td>
                                <td>
                                    @if($isMixedHall)
                                        <span class="grade-tag" style="background: {{ $gStyle['bg'] }}; color: {{ $gStyle['text'] }}; border-color: {{ $gStyle['border'] }};">
                                            {{ $gradeLabel }}
                                        </span>
                                    @else
                                        {{ $gradeLabel }}
                                    @endif
                                </td>
                                <td class="att-cell">
                                    <span class="cb"></span>ح &nbsp; <span class="cb"></span>غ
                                </td>
                                <td></td>
                                <td></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 16px; color: #64748b;">
                                    لا توجد مقاعد مخصصة في هذه القاعة حالياً.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                <div class="protocol-wrap">
                    <table class="protocol-table">
                        <tr class="protocol-hdr">
                            <td colspan="12" style="border-right: 4px solid {{ $hallColor }};">محضر تسليم واستلام اللجنة وتوقيع المراقبين</td>
                        </tr>
                        <tr>
                            <td colspan="3" class="proto-stat">
                                <div class="proto-stat-lbl">إجمالي المقيدين</div>
                                <div class="proto-stat-val" style="color: {{ $hallColor }};">{{ $assignedCount }}</div>
                            </td>
                            <td colspan="3" class="proto-stat">
                                <div class="proto-stat-lbl">عدد الحاضرين</div>
                                <div class="proto-blank"></div>
                            </td>
                            <td colspan="3" class="proto-stat">
                                <div class="proto-stat-lbl">عدد الغائبين</div>
                                <div class="proto-blank"></div>
                            </td>
                            <td colspan="3" class="proto-stat">
                                <div class="proto-stat-lbl">أوراق الإجابة المستلمة</div>
                                <div class="proto-blank"></div>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="4" class="sig-cell">
                                <div class="sig-title">المراقب الأول</div>
                                <div class="sig-space"></div>
                                <div class="sig-meta">الاسم: ........................ &nbsp;|&nbsp; التوقيع: ................</div>
                            </td>
                            <td colspan="4" class="sig-cell">
                                <div class="sig-title">المراقب الثاني</div>
                                <div class="sig-space"></div>
                                <div class="sig-meta">الاسم: ........................ &nbsp;|&nbsp; التوقيع: ................</div>
                            </td>
                            <td colspan="4" class="sig-cell">
                                <div class="sig-title">اعتماد رئيس لجنة الاختبارات</div>
                                <div class="sig-space"></div>
                                <div class="sig-meta">التوقيع: ........................ &nbsp;|&nbsp; الختم: [ &nbsp;&nbsp;&nbsp;&nbsp; ]</div>
                            </td>
                        </tr>
                    </table>
                </div>

                @if($showFooter)
                    <table class="footer-table">
                        <tr>
                            <td style="width: 72%;">{{ $footerNotice }}</td>
                            <td style="width: 28%; text-align: left;" class="ltr">{{ $docRef }} • {{ $printedAt }}</td>
                        </tr>
                    </table>
                @endif
            </div>
        @endforeach
    @endif
</body>
</html>
