@php
    $design = $reportDesign ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $brandColor = $brandColor ?? ($design['default_brand_color'] ?? '#15623d');
    $republic = $design['republic'] ?? 'الجمهورية اليمنية';
    $ministry = $design['ministry'] ?? 'وزارة التربية والتعليم والبحث العلمي';
    $schoolName = $schoolName ?? ($design['school_name'] ?? 'مدارس القيم الأهلية');
    $branchName = $design['branch_name'] ?? '';
    $academicYearName = $examSchedule->period?->semester?->academicYear?->name ?? '';
    $semesterName = $examSchedule->period?->semester?->name ?? '';
    $periodName = $examSchedule->period?->month_name ?? '';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>ملصقات أبواب القاعات — {{ $examSchedule->title }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'xbriyaz', 'Tajawal', 'DejaVu Sans', Tahoma, Arial, sans-serif;
            direction: rtl;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .placard {
            border: 3px solid {{ $brandColor }};
            border-top: 9px solid {{ $brandColor }};
            border-radius: 8px;
            padding: 18px 22px;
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
            padding-bottom: 10px;
            margin-bottom: 16px;
        }
        table.placard-header td {
            vertical-align: middle;
            padding-bottom: 10px;
        }
        .logo-frame {
            width: 68px;
            height: 68px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 4px;
            text-align: center;
            background: #ffffff;
        }
        .logo-frame img {
            max-width: 58px;
            max-height: 58px;
        }
        .hdr-republic {
            font-size: 11px;
            font-weight: bold;
            color: #475569;
        }
        .hdr-school {
            font-size: 18px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .hdr-branch {
            font-size: 11px;
            color: #64748b;
            margin-top: 2px;
        }
        .exam-strip {
            text-align: center;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 8px 14px;
            margin-bottom: 18px;
        }
        .exam-strip-title {
            font-size: 17px;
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
            border: 2.5px dashed {{ $brandColor }};
            background: #f8fafc;
            border-radius: 8px;
            padding: 20px 18px;
            margin-bottom: 18px;
        }
        .hall-banner-lbl {
            font-size: 13px;
            font-weight: bold;
            color: #475569;
            margin-bottom: 4px;
        }
        .hall-banner-name {
            font-size: 46px;
            font-weight: bold;
            color: {{ $brandColor }};
            line-height: 1.15;
            margin: 4px 0;
        }
        .hall-banner-loc {
            font-size: 15px;
            color: #334155;
            font-weight: bold;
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
            border-right: 4px solid {{ $brandColor }};
            border-radius: 6px;
            background: #ffffff;
            padding: 12px 14px;
            text-align: center;
            vertical-align: middle;
        }
        table.kpi-grid td.kpi-gap {
            width: 3%;
            padding: 0;
        }
        .kpi-lbl {
            font-size: 12px;
            color: #64748b;
            font-weight: bold;
        }
        .kpi-val {
            font-size: 28px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 4px;
            direction: ltr;
        }
        .section-heading {
            font-size: 13.5px;
            font-weight: bold;
            color: {{ $brandColor }};
            border-right: 4px solid {{ $brandColor }};
            padding-right: 9px;
            margin: 0 0 8px 0;
        }
        table.grades-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        table.grades-table th {
            background: {{ $brandColor }};
            color: #ffffff;
            border: 1px solid {{ $brandColor }};
            padding: 8px 10px;
            font-size: 12.5px;
            text-align: center;
        }
        table.grades-table td {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            font-size: 13px;
            text-align: center;
            color: #0f172a;
        }
        table.grades-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }
        .placard-note {
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            text-align: center;
            font-size: 11px;
            color: #64748b;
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
                $location = trim(implode(' — ', array_filter([$hs['building'] ?? null, $hs['floor'] ?? null])));
                $metaLine = trim(implode(' • ', array_filter([$academicYearName, $semesterName, $periodName])));
            @endphp
            <div class="placard">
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

                <div class="hall-banner">
                    <div class="hall-banner-lbl">قاعة الاختبار</div>
                    <div class="hall-banner-name">{{ $hs['hall_name'] }}</div>
                    @if($location)
                        <div class="hall-banner-loc">{{ $location }}</div>
                    @endif
                    @if(!empty($hs['is_mixed']))
                        <div><span class="mixed-badge">قاعة مشتركة بين عدة صفوف دراسية</span></div>
                    @endif
                </div>

                <table class="kpi-grid">
                    <tr>
                        <td class="kpi-box">
                            <div class="kpi-lbl">إجمالي الطلاب في القاعة</div>
                            <div class="kpi-val">{{ $hs['assigned_count'] }}</div>
                        </td>
                        <td class="kpi-gap"></td>
                        <td class="kpi-box">
                            <div class="kpi-lbl">مدى أرقام الجلوس</div>
                            <div class="kpi-val" style="font-size: 24px;">{{ $hs['first_seat'] ?? '-' }} — {{ $hs['last_seat'] ?? '-' }}</div>
                        </td>
                    </tr>
                </table>

                <div class="section-heading">تفصيل الصفوف المتواجدة داخل القاعة</div>
                <table class="grades-table">
                    <thead>
                        <tr>
                            <th style="width: 44%; text-align: right;">الصف الدراسي</th>
                            <th style="width: 22%;">عدد الطلاب</th>
                            <th style="width: 34%;">مدى أرقام الجلوس</th>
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
                    يرجى التأكد من رقم الجلوس قبل دخول القاعة والالتزام التام بتعليمات لجنة الاختبارات.
                </div>
            </div>
        @endforeach
    @endif
</body>
</html>
