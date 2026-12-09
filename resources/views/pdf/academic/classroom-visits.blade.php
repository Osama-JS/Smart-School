<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #ffffff;
            color: #1e293b;
            margin: 0;
            padding: 16px 20px;
            direction: rtl;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .top-bar {
            height: 5px;
            background: {{ $brandColor }};
            border-radius: 4px;
            margin-bottom: 14px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid {{ $brandColor }};
            padding-bottom: 14px;
            margin-bottom: 16px;
        }
        .header-right {
            width: 38%;
        }
        .header-center {
            width: 24%;
            text-align: center;
        }
        .header-left {
            width: 38%;
            text-align: left;
            font-size: 11px;
            color: #475569;
            line-height: 1.8;
        }
        .school-name {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 4px 0;
        }
        .dept-sub {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            margin: 0 0 10px 0;
        }
        .report-title {
            display: inline-block;
            border-right: 4px solid {{ $brandColor }};
            padding-right: 10px;
            font-size: 16px;
            font-weight: 800;
            color: {{ $brandColor }};
            margin: 0;
        }
        .logo {
            max-width: 72px;
            max-height: 72px;
            object-fit: contain;
        }
        .filters-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 8px 12px;
            margin-bottom: 14px;
            font-size: 11px;
            color: #334155;
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
        }
        .filter-item strong {
            color: #0f172a;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            page-break-inside: auto;
        }
        tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }
        thead th {
            background: {{ $brandColor }};
            color: #ffffff;
            font-weight: 700;
            padding: 9px 10px;
            text-align: right;
            border: 1px solid {{ $brandColor }};
        }
        thead th.center,
        tbody td.center,
        tfoot td.center {
            text-align: center;
        }
        tbody td {
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        tfoot td {
            background: #f1f5f9;
            font-weight: 800;
            padding: 9px 10px;
            border: 1px solid #cbd5e1;
            color: #0f172a;
        }
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 700;
        }
        .badge-blue {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }
        .badge-purple {
            background: #faf5ff;
            color: #7e22ce;
            border: 1px solid #e9d5ff;
        }
        .badge-emerald {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }
        .badge-amber {
            background: #fffbeb;
            color: #b45309;
            border: 1px solid #fde68a;
        }
        .sub-line {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }
        .visitor-line {
            font-size: 10px;
            color: #047857;
            font-weight: 700;
            margin-top: 2px;
        }
        .count-pill {
            display: inline-block;
            min-width: 28px;
            padding: 2px 10px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-weight: 800;
        }
        .empty {
            text-align: center;
            padding: 30px;
            color: #64748b;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="top-bar"></div>

    <div class="header">
        <div class="header-right">
            <h2 class="school-name">{{ $schoolName }}</h2>
            <p class="dept-sub">النظام الأكاديمي — الشؤون التعليمية</p>
            <h1 class="report-title">{{ $title }}</h1>
        </div>

        <div class="header-center">
            @if($logoDataUri)
                <img src="{{ $logoDataUri }}" alt="شعار المدرسة" class="logo" />
            @endif
        </div>

        <div class="header-left">
            <div><strong>تاريخ التصدير:</strong> {{ $printedAt }}</div>
            <div><strong>إجمالي السجلات:</strong> {{ $rows->count() }}</div>
            @if($tab !== 'list')
                <div><strong>مجموع الزيارات:</strong> {{ $rows->sum('visits_count') }}</div>
            @endif
        </div>
    </div>

    @if(!empty($activeFilters))
        <div class="filters-box">
            @foreach($activeFilters as $label => $val)
                <div class="filter-item"><strong>{{ $label }}:</strong> {{ $val }}</div>
            @endforeach
        </div>
    @endif

    @if($tab === 'list')
        <table>
            <thead>
                <tr>
                    <th class="center" style="width: 40px;">#</th>
                    <th>التاريخ</th>
                    <th>المعلم</th>
                    <th>الصف والشعبة</th>
                    <th class="center">نوع الزيارة</th>
                    <th>الموجه</th>
                    <th class="center">الحالة والتقييم</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $idx => $visit)
                    <tr>
                        <td class="center">{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $visit->visit_date ? \Carbon\Carbon::parse($visit->visit_date)->format('Y-m-d') : '—' }}</strong>
                            @if($visit->visit_date)
                                <div class="sub-line">{{ \Carbon\Carbon::parse($visit->visit_date)->locale('ar')->dayName }}</div>
                            @endif
                        </td>
                        <td>
                            <strong>{{ $visit->teacher?->name ?? '—' }}</strong>
                            @if($visit->visit_type === 'تبادلية' && $visit->visitingTeacher)
                                <div class="visitor-line">الزائر: {{ $visit->visitingTeacher->name }}</div>
                            @endif
                        </td>
                        <td>
                            {{ $visit->grade?->name ?? '—' }}
                            @if($visit->division)
                                — {{ $visit->division->name }}
                            @endif
                        </td>
                        <td class="center">
                            @php
                                $typeClass = match($visit->visit_type) {
                                    'نموذجية' => 'badge-purple',
                                    'تبادلية' => 'badge-emerald',
                                    default => 'badge-blue',
                                };
                            @endphp
                            <span class="badge {{ $typeClass }}">{{ $visit->visit_type ?? '—' }}</span>
                        </td>
                        <td>{{ $visit->supervisor?->name ?? '—' }}</td>
                        <td class="center">
                            @if($visit->is_approved)
                                <span class="badge badge-emerald">معتمدة ({{ $visit->score }}%)</span>
                            @else
                                <span class="badge badge-amber">قيد المراجعة</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty">لا توجد زيارات صفية مطابقة للفرز الحالي.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @elseif($tab === 'summary')
        <table>
            <thead>
                <tr>
                    <th class="center" style="width: 40px;">#</th>
                    <th>اسم المعلم</th>
                    <th>اسم الموجه</th>
                    <th>الصف والشعبة</th>
                    <th class="center" style="width: 110px;">عدد الزيارات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $idx => $row)
                    <tr>
                        <td class="center">{{ $idx + 1 }}</td>
                        <td><strong>{{ $row['teacher_name'] }}</strong></td>
                        <td>{{ $row['supervisor_name'] }}</td>
                        <td>
                            {{ $row['grade_name'] }}
                            @if(!empty($row['division_name']) && $row['division_name'] !== '—')
                                — {{ $row['division_name'] }}
                            @endif
                        </td>
                        <td class="center"><span class="count-pill">{{ $row['visits_count'] }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty">لا توجد بيانات للملخص.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot>
                    <tr>
                        <td colspan="4">إجمالي الزيارات الصفية</td>
                        <td class="center">{{ $rows->sum('visits_count') }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @else
        <table>
            <thead>
                <tr>
                    <th class="center" style="width: 40px;">#</th>
                    <th>اسم المعلم المستضاف</th>
                    <th>اسم المعلم الزائر</th>
                    <th>اسم الموجه</th>
                    <th class="center" style="width: 110px;">عدد الزيارات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $idx => $row)
                    <tr>
                        <td class="center">{{ $idx + 1 }}</td>
                        <td><strong>{{ $row['teacher_name'] }}</strong></td>
                        <td style="color: #047857; font-weight: 700;">{{ $row['visiting_teacher_name'] }}</td>
                        <td>{{ $row['supervisor_name'] }}</td>
                        <td class="center"><span class="count-pill">{{ $row['visits_count'] }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty">لا توجد زيارات تبادلية مسجلة.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot>
                    <tr>
                        <td colspan="4">إجمالي الزيارات التبادلية</td>
                        <td class="center">{{ $rows->sum('visits_count') }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif
</body>
</html>
