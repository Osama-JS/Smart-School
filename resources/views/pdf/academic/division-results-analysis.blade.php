<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير تحليل النتائج</title>
    <style>
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body {
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            margin: 0;
            padding: 0;
            color: #0f172a;
            background: #ffffff;
            direction: rtl;
            font-size: 11px;
        }
        .accent-bar { height: 5px; background: linear-gradient(to left, #4d7c0f, #84b819, #059669); border-radius: 999px; margin-bottom: 12px; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 12px;
            margin-bottom: 14px;
        }
        .header-right { display: flex; align-items: center; gap: 12px; }
        .logo { width: 52px; height: 52px; object-fit: contain; border-radius: 10px; border: 1px solid #e2e8f0; padding: 4px; }
        .title { font-size: 18px; font-weight: 800; margin: 0; color: #0f172a; }
        .subtitle { font-size: 11px; color: #475569; margin: 3px 0 0; font-weight: 600; }
        .meta-box { text-align: left; font-size: 10px; color: #475569; line-height: 1.7; }
        .meta-box strong { color: #0f172a; }

        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px; }
        .kpi-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; }
        .kpi-label { font-size: 9.5px; color: #64748b; font-weight: 700; }
        .kpi-val { font-size: 17px; font-weight: 800; color: #0f172a; margin-top: 3px; }
        .kpi-sub { font-size: 9px; color: #64748b; margin-top: 2px; }

        .section { margin-bottom: 14px; break-inside: avoid; }
        .section-title { font-size: 13px; font-weight: 800; color: #1e293b; margin: 0 0 8px; padding-right: 8px; border-right: 3px solid #65a30d; }

        table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        th { background: #f1f5f9; color: #334155; font-weight: 800; padding: 7px 8px; border: 1px solid #e2e8f0; text-align: right; }
        td { padding: 6px 8px; border: 1px solid #e2e8f0; color: #1e293b; }
        tr:nth-child(even) td { background: #f8fafc; }

        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .bar-bg { width: 100%; height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
        .bar-fill { height: 100%; border-radius: 999px; background: #65a30d; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 999px; font-size: 9px; font-weight: 800; }
        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-warn { background: #fef3c7; color: #92400e; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    @php
        $summary = $analytics['summary'] ?? [];
        $dist = $analytics['grade_distribution'] ?? [];
        $subjects = $analytics['subjects'] ?? [];
        $topStudents = $analytics['top_students'] ?? [];
        $atRisk = $analytics['at_risk_students'] ?? [];
    @endphp

    <div class="accent-bar"></div>
    <div class="header">
        <div class="header-right">
            @if(!empty($logoDataUri))
                <img src="{{ $logoDataUri }}" class="logo" alt="Logo" />
            @endif
            <div>
                <h1 class="title">تقرير تحليل النتائج الأكاديمية</h1>
                <p class="subtitle">
                    {{ $division->grade?->name ?? '' }} — {{ $division->name }}
                    @if(!empty($analytics['period_label']))
                        | {{ $analytics['period_label'] }}
                    @endif
                </p>
            </div>
        </div>
        <div class="meta-box">
            <div>النوع: <strong>{{ $type === 'monthly' ? 'نتائج شهرية' : 'نتائج فصلية' }}</strong></div>
            <div>إجمالي الطلاب: <strong>{{ $summary['total_students'] ?? 0 }}</strong> (مرصود: {{ $summary['graded_students'] ?? 0 }})</div>
            <div>تاريخ التصدير: <strong>{{ now()->format('Y-m-d') }}</strong></div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">نسبة النجاح العامة</div>
            <div class="kpi-val" style="color:#059669;">{{ $summary['pass_rate'] ?? 0 }}%</div>
            <div class="kpi-sub">ناجح: {{ $summary['passed_count'] ?? 0 }} | راسب: {{ $summary['failed_count'] ?? 0 }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">المتوسط العام / الوسيط</div>
            <div class="kpi-val" style="color:#4f46e5;">{{ $summary['avg_percentage'] ?? 0 }}%</div>
            <div class="kpi-sub">الوسيط: {{ $summary['median_percentage'] ?? 0 }}%</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">أعلى وأدنى نسبة</div>
            <div class="kpi-val">{{ $summary['highest_percentage'] ?? 0 }}%</div>
            <div class="kpi-sub">أدنى نسبة: {{ $summary['lowest_percentage'] ?? 0 }}%</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">نسبة التميز (ممتاز)</div>
            <div class="kpi-val" style="color:#65a30d;">{{ $summary['excellent_rate'] ?? 0 }}%</div>
            <div class="kpi-sub">عدد المتفوقين: {{ $summary['excellent_count'] ?? 0 }}</div>
        </div>
    </div>

    <div class="section">
        <h2 class="section-title">توزيع التقديرات</h2>
        <table>
            <thead>
                <tr>
                    <th>التقدير</th>
                    <th>عدد الطلاب</th>
                    <th>النسبة المئوية</th>
                    <th style="width:45%;">التمثيل البياني</th>
                </tr>
            </thead>
            <tbody>
                @foreach($dist as $row)
                <tr>
                    <td><strong>{{ $row['label'] }}</strong></td>
                    <td>{{ $row['count'] }}</td>
                    <td>{{ $row['percentage'] }}%</td>
                    <td>
                        <div class="bar-bg"><div class="bar-fill" style="width: {{ min(100, $row['percentage']) }}%;"></div></div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if(count($subjects) > 0)
    <div class="section">
        <h2 class="section-title">تحليل الأداء حسب المواد الدراسية</h2>
        <table>
            <thead>
                <tr>
                    <th>المادة</th>
                    <th>عدد المرصودين</th>
                    <th>متوسط النسبة</th>
                    <th>أعلى / أدنى</th>
                    <th>نسبة النجاح</th>
                    <th>المتعثرون (&lt;50%)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($subjects as $sub)
                <tr>
                    <td><strong>{{ $sub['subject_name'] }}</strong></td>
                    <td>{{ $sub['graded_count'] }}</td>
                    <td><strong>{{ $sub['avg_percentage'] }}%</strong></td>
                    <td>{{ $sub['highest_percentage'] }}% / {{ $sub['lowest_percentage'] }}%</td>
                    <td>
                        <span class="badge {{ $sub['pass_rate'] >= 80 ? 'badge-ok' : ($sub['pass_rate'] >= 50 ? 'badge-warn' : 'badge-danger') }}">
                            {{ $sub['pass_rate'] }}%
                        </span>
                    </td>
                    <td>{{ $sub['failed_count'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <div class="two-col">
        <div class="section">
            <h2 class="section-title">لوحة الشرف (أوائل الشعبة)</h2>
            <table>
                <thead>
                    <tr>
                        <th>المركز</th>
                        <th>الطالب</th>
                        <th>النسبة</th>
                        <th>التقدير</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($topStudents as $st)
                    <tr>
                        <td><strong>#{{ $st['rank'] ?? $loop->iteration }}</strong></td>
                        <td>{{ $st['student_name'] }}</td>
                        <td><strong>{{ $st['percentage'] }}%</strong></td>
                        <td>{{ $st['grade_text'] }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" style="text-align:center; color:#94a3b8;">لا توجد بيانات</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="section">
            <h2 class="section-title">قائمة التدخل الأكاديمي (المتعثرون)</h2>
            <table>
                <thead>
                    <tr>
                        <th>الطالب</th>
                        <th>النسبة</th>
                        <th>مواد التعثر (&lt;50%)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(array_slice($atRisk, 0, 10) as $st)
                    <tr>
                        <td>{{ $st['student_name'] }}</td>
                        <td><span class="badge badge-danger">{{ $st['percentage'] }}%</span></td>
                        <td>{{ !empty($st['weak_subjects']) ? implode('، ', $st['weak_subjects']) : '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center; color:#059669; font-weight:700;">لا يوجد طلاب متعثرون</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
