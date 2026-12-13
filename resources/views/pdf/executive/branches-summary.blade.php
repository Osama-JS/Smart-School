<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>التقرير التنفيذي المجمّع لفروع المدرسة</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'xbriyaz', 'Cairo', 'Tahoma', sans-serif;
            direction: rtl;
            color: #1e293b;
            font-size: 11px;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #4d7c1f;
            margin-bottom: 14px;
            padding-bottom: 8px;
        }
        .header-table td {
            vertical-align: middle;
            padding: 4px 6px;
        }
        .title-main {
            font-size: 16px;
            font-weight: bold;
            color: #14532d;
            margin: 0 0 3px 0;
        }
        .subtitle {
            font-size: 10.5px;
            color: #475569;
            margin: 0;
        }
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin-bottom: 14px;
        }
        .kpi-cell {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-top: 3px solid #4d7c1f;
            border-radius: 6px;
            padding: 8px 10px;
            text-align: center;
            width: 16.6%;
        }
        .kpi-label {
            font-size: 9.5px;
            color: #64748b;
            font-weight: bold;
            display: block;
            margin-bottom: 4px;
        }
        .kpi-value {
            font-size: 16px;
            font-weight: bold;
            color: #0f172a;
        }
        .section-heading {
            font-size: 12.5px;
            font-weight: bold;
            color: #14532d;
            border-right: 4px solid #4d7c1f;
            padding-right: 8px;
            margin: 10px 0 8px 0;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .data-table th {
            background: #1e3a1e;
            color: #ffffff;
            padding: 7px 6px;
            font-size: 10px;
            border: 1px solid #1e3a1e;
            text-align: center;
        }
        .data-table td {
            padding: 6px;
            border: 1px solid #cbd5e1;
            text-align: center;
            font-size: 10.5px;
        }
        .data-table tr:nth-child(even) td {
            background: #f8fafc;
        }
        .badge-active {
            background: #dcfce7;
            color: #166534;
            padding: 2px 7px;
            border-radius: 10px;
            font-weight: bold;
            font-size: 9.5px;
        }
        .badge-inactive {
            background: #fee2e2;
            color: #991b1b;
            padding: 2px 7px;
            border-radius: 10px;
            font-weight: bold;
            font-size: 9.5px;
        }
        .footer-sign {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
        }
        .footer-sign td {
            width: 33.3%;
            text-align: center;
            padding: 8px;
            font-weight: bold;
            color: #334155;
        }
    </style>
</head>
<body>
    @php
        $logoPath = file_exists(public_path('images/school_logo.png'))
            ? public_path('images/school_logo.png')
            : (file_exists(public_path('images/logo.png')) ? public_path('images/logo.png') : null);
        $logoSrc = $logoPath ? ('data:image/png;base64,' . base64_encode(file_get_contents($logoPath))) : null;
        $periodLabels = ['today' => 'اليوم', 'week' => 'آخر 7 أيام', 'month' => 'الشهر الحالي', 'year' => 'العام الحالي'];
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 38%; text-align: right;">
                <div style="font-weight: bold; font-size: 11px;">الجمهورية اليمنية</div>
                <div style="font-size: 10px; color: #475569;">وزارة التربية والتعليم والبحث العلمي</div>
                <div style="font-size: 10px; color: #475569;">مكتب التربية والتعليم بالأمانة - السبعين</div>
                <div style="font-weight: bold; font-size: 13px; color: #14532d; margin-top: 3px;">مدارس القيم الأهلية — مجلس الإدارة</div>
            </td>
            <td style="width: 24%; text-align: center;">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" width="64" height="64" style="width: 64px; height: 64px; object-fit: contain;" alt="شعار المدرسة" />
                @endif
                <div class="title-main">التقرير التنفيذي المجمّع للفروع</div>
                <div class="subtitle">النطاق الزمني: {{ $periodLabels[$period] ?? 'الشهر الحالي' }}</div>
            </td>
            <td style="width: 38%; text-align: left; font-size: 10px; color: #475569;">
                <div><strong>تاريخ الإصدار:</strong> {{ $generatedAt }}</div>
                <div><strong>بواسطة:</strong> {{ $generatedBy }}</div>
                <div><strong>إجمالي الفروع:</strong> {{ $kpis['branches_total'] }} (نشط: {{ $kpis['branches_active'] }})</div>
            </td>
        </tr>
    </table>

    <table class="kpi-table">
        <tr>
            <td class="kpi-cell">
                <span class="kpi-label">إجمالي الفروع</span>
                <span class="kpi-value">{{ $kpis['branches_total'] }}</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">إجمالي الطلاب</span>
                <span class="kpi-value">{{ number_format($kpis['students_total']) }}</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">الكادر (موظفون / معلمون)</span>
                <span class="kpi-value">{{ number_format($kpis['employees_total']) }} / {{ number_format($kpis['teachers_total']) }}</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">حضور الطلاب ({{ $periodLabels[$period] ?? 'الشهر الحالي' }})</span>
                <span class="kpi-value">{{ ($kpis['has_student_attendance'] ?? true) ? ($kpis['student_attendance_rate'] . '%') : '—' }}</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">حضور الموظفين ({{ $periodLabels[$period] ?? 'الشهر الحالي' }})</span>
                <span class="kpi-value">{{ ($kpis['has_employee_attendance'] ?? true) ? ($kpis['employee_attendance_rate'] . '%') : '—' }}</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">طلبات / تقييمات معلقة</span>
                <span class="kpi-value">{{ $kpis['pending_requests'] + $kpis['pending_leaves'] }} / {{ $kpis['pending_appraisals'] }}</span>
            </td>
        </tr>
    </table>

    <div class="section-heading">مصفوفة مقارنة أداء فروع المدرسة</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>اسم الفرع</th>
                <th>مدير الفرع</th>
                <th>الحالة</th>
                <th>الطلاب</th>
                <th>الشعب</th>
                <th>المعلمون</th>
                <th>الموظفون</th>
                <th>حضور الطلاب</th>
                <th>حضور الموظفين</th>
                <th>طلبات معلقة</th>
                <th>زيارات صفية</th>
                <th>مخالفات / إنجازات</th>
                <th>مؤشر الأداء</th>
            </tr>
        </thead>
        <tbody>
            @forelse($branchesMatrix as $idx => $b)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="text-align: right; font-weight: bold;">{{ $b['name'] }}</td>
                    <td>{{ $b['manager_name'] }}</td>
                    <td>
                        @if($b['is_active'])
                            <span class="badge-active">نشط</span>
                        @else
                            <span class="badge-inactive">متوقف</span>
                        @endif
                    </td>
                    <td>{{ number_format($b['students_count']) }}</td>
                    <td>{{ $b['divisions_count'] }}</td>
                    <td>{{ $b['teachers_count'] }}</td>
                    <td>{{ $b['employees_count'] }}</td>
                    <td>{{ ($b['has_student_attendance'] ?? true) ? ($b['student_attendance_rate'] . '%') : '—' }}</td>
                    <td>{{ ($b['has_employee_attendance'] ?? true) ? ($b['employee_attendance_rate'] . '%') : '—' }}</td>
                    <td>{{ $b['pending_requests'] + $b['pending_leaves'] }}</td>
                    <td>{{ $b['classroom_visits_count'] }}</td>
                    <td>{{ $b['violations_count'] }} / {{ $b['achievements_count'] }}</td>
                    <td style="font-weight: bold; color: {{ $b['health_score'] >= 75 ? '#166534' : ($b['health_score'] >= 50 ? '#b45309' : '#991b1b') }};">{{ $b['health_score'] }}%</td>
                </tr>
            @empty
                <tr>
                    <td colspan="14">لا توجد فروع مسجلة حالياً.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="footer-sign">
        <tr>
            <td>إعداد / مكتب مجلس الإدارة<br><br>........................</td>
            <td>المراجعة والتدقيق التنفيذي<br><br>........................</td>
            <td>اعتماد / رئيس مجلس الإدارة<br><br>........................</td>
        </tr>
    </table>
</body>
</html>
