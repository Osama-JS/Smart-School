<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير مقارنة الأداء الأكاديمي والنتائج بين الفروع</title>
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
            border-bottom: 2.5px solid #0369a1;
            margin-bottom: 14px;
            padding-bottom: 8px;
        }
        .header-table td { vertical-align: middle; padding: 4px 6px; }
        .kpi-table { width: 100%; border-collapse: separate; border-spacing: 6px; margin-bottom: 14px; }
        .kpi-cell {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-top: 3px solid #0369a1;
            border-radius: 6px;
            padding: 8px;
            text-align: center;
            width: 20%;
        }
        .kpi-label { font-size: 9.5px; color: #64748b; font-weight: bold; display: block; margin-bottom: 4px; }
        .kpi-value { font-size: 15px; font-weight: bold; color: #0f172a; }
        .section-heading {
            font-size: 12px;
            font-weight: bold;
            color: #0c4a6e;
            border-right: 4px solid #0369a1;
            padding-right: 8px;
            margin: 12px 0 8px 0;
        }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .data-table th {
            background: #0c4a6e;
            color: #ffffff;
            padding: 7px 6px;
            font-size: 10px;
            border: 1px solid #0c4a6e;
            text-align: center;
        }
        .data-table td {
            padding: 6px;
            border: 1px solid #cbd5e1;
            text-align: center;
            font-size: 10.5px;
        }
        .data-table tr:nth-child(even) td { background: #f8fafc; }
        .two-col { width: 100%; border-collapse: collapse; }
        .two-col > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 4px; }
    </style>
</head>
<body>
    @php
        $logoPath = file_exists(public_path('images/school_logo.png'))
            ? public_path('images/school_logo.png')
            : (file_exists(public_path('images/logo.png')) ? public_path('images/logo.png') : null);
        $logoSrc = $logoPath ? ('data:image/png;base64,' . base64_encode(file_get_contents($logoPath))) : null;
        $termLabel = $term === '1' ? 'الفصل الدراسي الأول' : ($term === '2' ? 'الفصل الدراسي الثاني' : 'جميع الفصول الدراسية');
        $year = $year ?? 'active';
        $yearLabel = $year === 'active'
            ? 'السنة الدراسية النشطة'
            : ($year === 'all' ? 'جميع السنوات الدراسية' : 'العام الدراسي: ' . $year);
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 36%; text-align: right;">
                <div style="font-weight: bold;">الجمهورية اليمنية — وزارة التربية والتعليم والبحث العلمي</div>
                <div style="font-size: 10px; color: #475569;">مكتب التربية والتعليم بالأمانة - السبعين</div>
                <div style="font-weight: bold; font-size: 13px; color: #0c4a6e; margin-top: 3px;">مدارس القيم الأهلية — مكتب رئيس مجلس الإدارة</div>
            </td>
            <td style="width: 28%; text-align: center;">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" width="56" height="56" style="width: 56px; height: 56px; object-fit: contain;" alt="شعار المدرسة" />
                @endif
                <div style="font-size: 15px; font-weight: bold; color: #0c4a6e;">تقرير مقارنة الأداء الأكاديمي بين الفروع</div>
                <div style="font-size: 10px; color: #475569;">{{ $yearLabel }} — {{ $termLabel }}</div>
            </td>
            <td style="width: 36%; text-align: left; font-size: 10px; color: #475569;">
                <div><strong>تاريخ الإصدار:</strong> {{ $generatedAt }}</div>
                <div><strong>بواسطة:</strong> {{ $generatedBy }}</div>
            </td>
        </tr>
    </table>

    <table class="kpi-table">
        <tr>
            <td class="kpi-cell">
                <span class="kpi-label">المتوسط العام للدرجات الفصلية</span>
                <span class="kpi-value">{{ $summary['overall_avg'] }}%</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">متوسط التقييمات الشهرية</span>
                <span class="kpi-value">{{ $summary['monthly_avg'] }}%</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">نسبة النجاح العامة</span>
                <span class="kpi-value" style="color: #166534;">{{ $summary['overall_pass_rate'] }}%</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">نسبة التعثر / الرسوب</span>
                <span class="kpi-value" style="color: #991b1b;">{{ $summary['overall_fail_rate'] }}%</span>
            </td>
            <td class="kpi-cell">
                <span class="kpi-label">أعلى فرع تحصيلاً</span>
                <span class="kpi-value" style="font-size: 12px;">{{ $summary['top_branch_name'] }} ({{ $summary['top_branch_avg'] }}%)</span>
            </td>
        </tr>
    </table>

    <div class="section-heading">مقارنة النتائج ومعدلات النجاح بين الفروع</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>الفرع</th>
                <th>الطلاب المقيّمون</th>
                <th>عدد السجلات</th>
                <th>متوسط الفصلي</th>
                <th>متوسط الشهري</th>
                <th>ناجح</th>
                <th>متعثر</th>
                <th>نسبة النجاح</th>
                <th>نسبة التميز (90%+)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($branchComparison as $idx => $b)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="text-align: right; font-weight: bold;">{{ $b['branch_name'] }}</td>
                    <td>{{ $b['students_evaluated'] }}</td>
                    <td>{{ $b['records_count'] }}</td>
                    <td style="font-weight: bold;">{{ $b['semester_avg'] }}%</td>
                    <td>{{ $b['monthly_avg'] }}%</td>
                    <td style="color: #166534;">{{ $b['pass_count'] }}</td>
                    <td style="color: #991b1b;">{{ $b['fail_count'] }}</td>
                    <td style="font-weight: bold; color: #166534;">{{ $b['pass_rate'] }}%</td>
                    <td style="color: #0369a1; font-weight: bold;">{{ $b['excellence_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="10">لا توجد نتائج مرصودة بعد.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-heading">أعلى المواد تحصيلاً</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>المادة الدراسية</th>
                <th>عدد السجلات</th>
                <th>المتوسط العام</th>
                <th>نسبة النجاح</th>
            </tr>
        </thead>
        <tbody>
            @forelse($topSubjects as $idx => $s)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="text-align: right; font-weight: bold;">{{ $s['subject_name'] }}</td>
                    <td>{{ $s['records'] }}</td>
                    <td style="color: #166534; font-weight: bold;">{{ $s['avg_score'] }}%</td>
                    <td>{{ $s['pass_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="5">لا توجد بيانات مواد مرصودة بعد.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-heading">أقل المواد تحصيلاً — تحتاج دعم توجيهي</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>المادة الدراسية</th>
                <th>عدد السجلات</th>
                <th>المتوسط العام</th>
                <th>نسبة النجاح</th>
            </tr>
        </thead>
        <tbody>
            @forelse($lowestSubjects as $idx => $s)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="text-align: right; font-weight: bold;">{{ $s['subject_name'] }}</td>
                    <td>{{ $s['records'] }}</td>
                    <td style="color: #991b1b; font-weight: bold;">{{ $s['avg_score'] }}%</td>
                    <td>{{ $s['pass_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="5">لا توجد بيانات مواد مرصودة بعد.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
