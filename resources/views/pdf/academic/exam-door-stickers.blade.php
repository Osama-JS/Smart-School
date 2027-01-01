@php
    $design = $reportDesign ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $colorBy = $cardTheme['color_by'] ?? 'fixed';
    $defaultColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($cardTheme['primary_color'] ?? ''))
        ? $cardTheme['primary_color']
        : ($brandColor ?? ($design['default_brand_color'] ?? '#15623d'));
    $autoPalette = ['#1e5e3a', '#1d4ed8', '#7c2d12', '#6d28d9', '#0f766e', '#b45309', '#be123c', '#334155'];
    $republic = $design['republic'] ?? 'الجمهورية اليمنية';
    $ministry = $design['ministry'] ?? 'وزارة التربية والتعليم والبحث العلمي';
    $schoolName = $schoolName ?? ($design['school_name'] ?? 'مدارس القيم الأهلية');
    $branchName = $design['branch_name'] ?? '';
    $academicYearName = $examSchedule->period?->semester?->academicYear?->name ?? '';
    $semesterName = $examSchedule->period?->semester?->name ?? '';
    $periodName = $examSchedule->period?->month_name ?? '';
    $doorNote = trim((string) ($cardTheme['instructions'] ?? '')) ?: 'يرجى التأكد من رقم الجلوس قبل دخول القاعة والالتزام التام بتعليمات لجنة الاختبارات.';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>ملصقات أبواب القاعات — {{ $examSchedule->title }}</title>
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
        .placard {
            border: 3px solid {{ $defaultColor }};
            border-top: 10px solid {{ $defaultColor }};
            border-radius: 8px;
            padding: 20px 24px;
            background: #ffffff;
            page-break-after: always;
        }
        .placard:last-child {
            page-break-after: auto;
        }
        table.placard-header {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #cbd5e1;
            margin-bottom: 16px;
        }
        table.placard-header td {
            vertical-align: middle;
            padding-bottom: 12px;
        }
        .logo-frame {
            width: 72px;
            height: 72px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 4px;
            text-align: center;
            background: #ffffff;
        }
        .logo-frame img {
            max-width: 62px;
            max-height: 62px;
        }
        .hdr-republic {
            font-size: 11px;
            font-weight: bold;
            color: #475569;
        }
        .hdr-school {
            font-size: 19px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .hdr-branch {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 2px;
        }
        .exam-strip {
            text-align: center;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 9px 14px;
            margin-bottom: 18px;
        }
        .exam-strip-title {
            font-size: 18px;
            font-weight: bold;
            color: #0f172a;
        }
        .exam-strip-meta {
            font-size: 12px;
            color: #475569;
            margin-top: 3px;
        }
        .hall-banner {
            text-align: center;
            border: 2.5px dashed {{ $defaultColor }};
            background: #f8fafc;
            border-radius: 8px;
            padding: 22px 18px;
            margin-bottom: 18px;
        }
        .hall-banner-lbl {
            font-size: 13px;
            font-weight: bold;
            color: #475569;
            margin-bottom: 4px;
        }
        .hall-banner-name {
            font-size: 50px;
            font-weight: bold;
            color: {{ $defaultColor }};
            line-height: 1.15;
            margin: 6px 0;
        }
        .hall-banner-loc {
            display: inline-block;
            font-size: 15px;
            color: #0f172a;
            font-weight: bold;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 3px 14px;
            margin-top: 6px;
        }
        .mixed-badge {
            display: inline-block;
            margin-top: 10px;
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #f59e0b;
            border-radius: 4px;
            padding: 4px 12px;
            font-size: 12px;
            font-weight: bold;
        }
        table.kpi-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        table.kpi-grid td.kpi-box {
            width: 48.5%;
            border: 1.5px solid #cbd5e1;
            border-right: 5px solid {{ $defaultColor }};
            border-radius: 6px;
            background: #ffffff;
            padding: 13px 14px;
            text-align: center;
            vertical-align: middle;
        }
        table.kpi-grid td.kpi-gap {
            width: 3%;
            padding: 0;
        }
        .kpi-lbl {
            font-size: 12.5px;
            color: #64748b;
            font-weight: bold;
        }
        .kpi-val {
            font-size: 32px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 4px;
            direction: ltr;
        }
        .section-heading {
            font-size: 13.5px;
            font-weight: bold;
            color: {{ $defaultColor }};
            border-right: 4px solid {{ $defaultColor }};
            padding-right: 9px;
            margin: 0 0 8px 0;
        }
        table.grades-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        table.grades-table th {
            background: {{ $defaultColor }};
            color: #ffffff;
            border: 1px solid {{ $defaultColor }};
            padding: 9px 10px;
            font-size: 12.5px;
            text-align: center;
        }
        table.grades-table td {
            border: 1px solid #cbd5e1;
            padding: 9px 10px;
            font-size: 13.5px;
            text-align: center;
            color: #0f172a;
        }
        table.grades-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }
        .placard-note {
            border-top: 1.5px solid #e2e8f0;
            padding-top: 11px;
            text-align: center;
            font-size: 11.5px;
            color: #475569;
            font-weight: bold;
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
    @if(empty($hallSummary))
        <div class="empty-box">
            لا يوجد قاعات موزَّعة لهذا الاختبار حتى الآن. يرجى تنفيذ التوزيع أولاً ثم طباعة ملصقات الأبواب.
        </div>
    @else
        @foreach($hallSummary as $hs)
            @php
                $hallId = (int) ($hs['hall_id'] ?? 0);
                $hallColor = $colorBy === 'hall'
                    ? $autoPalette[$hallId % count($autoPalette)]
                    : $defaultColor;
                $location = trim(implode(' — ', array_filter([$hs['building'] ?? null, $hs['floor'] ?? null])));
                $metaLine = trim(implode(' • ', array_filter([$academicYearName, $semesterName, $periodName])));
            @endphp
            <div class="placard" style="border-color: {{ $hallColor }}; border-top-color: {{ $hallColor }};">
                <table class="placard-header">
                    <tr>
                        <td style="width: 72%;">
                            <div class="hdr-republic">{{ $republic }} — {{ $ministry }}</div>
                            <div class="hdr-school">{{ $schoolName }}</div>
                            <div class="hdr-branch">
                                {{ $branchName ?: 'المركز الرئيسي' }} • لجنة الاختبارات والكنترول
                            </div>
                        </td>
                        <td style="width: 28%; text-align: left;">
                            @if(!empty($logoSrc))
                                <div class="logo-frame" style="margin-right: auto;">
                                    <img src="{{ $logoSrc }}" alt="شعار المدرسة" />
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>

                <div class="exam-strip">
                    <div class="exam-strip-title">{{ $examSchedule->title }}</div>
                    @if($metaLine)
                        <div class="exam-strip-meta">{{ $metaLine }}</div>
                    @endif
                </div>

                <div class="hall-banner" style="border-color: {{ $hallColor }};">
                    <div class="hall-banner-lbl">قاعة الاختبار</div>
                    <div class="hall-banner-name" style="color: {{ $hallColor }};">{{ $hs['hall_name'] }}</div>
                    @if($location)
                        <div><span class="hall-banner-loc">{{ $location }}</span></div>
                    @endif
                    @if(!empty($hs['is_mixed']))
                        <div><span class="mixed-badge">قاعة مشتركة بين عدة صفوف دراسية</span></div>
                    @endif
                </div>

                <table class="kpi-grid">
                    <tr>
                        <td class="kpi-box" style="border-right-color: {{ $hallColor }};">
                            <div class="kpi-lbl">إجمالي الطلاب في القاعة</div>
                            <div class="kpi-val">{{ $hs['assigned_count'] }}</div>
                        </td>
                        <td class="kpi-gap"></td>
                        <td class="kpi-box" style="border-right-color: {{ $hallColor }};">
                            <div class="kpi-lbl">مدى أرقام الجلوس</div>
                            <div class="kpi-val" style="font-size: 26px; color: {{ $hallColor }};">{{ $hs['first_seat'] ?? '-' }} — {{ $hs['last_seat'] ?? '-' }}</div>
                        </td>
                    </tr>
                </table>

                <div class="section-heading" style="color: {{ $hallColor }}; border-right-color: {{ $hallColor }};">تفصيل الصفوف المتواجدة داخل القاعة</div>
                <table class="grades-table">
                    <thead>
                        <tr>
                            <th style="width: 44%; text-align: right; background: {{ $hallColor }}; border-color: {{ $hallColor }};">الصف الدراسي</th>
                            <th style="width: 22%; background: {{ $hallColor }}; border-color: {{ $hallColor }};">عدد الطلاب</th>
                            <th style="width: 34%; background: {{ $hallColor }}; border-color: {{ $hallColor }};">مدى أرقام الجلوس</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($hs['grades_breakdown'] ?? [] as $g)
                            <tr>
                                <td style="text-align: right; font-weight: bold;">{{ $g['grade_name'] }}</td>
                                <td style="font-weight: bold;" dir="ltr">{{ $g['count'] }}</td>
                                <td style="font-weight: bold;" dir="ltr">{{ $g['first_seat'] }} — {{ $g['last_seat'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="placard-note">
                    {{ $doorNote }}
                </div>
            </div>
        @endforeach
    @endif
</body>
</html>
