<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $printSettings['title'] ?? 'السجل اليومي للعيادة المدرسية' }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif;
            direction: rtl;
            margin: 0;
            padding: 18px 22px;
            background: #ffffff;
            color: #0f1419;
            font-size: 11px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .report-header {
            border: 1px solid #c9dbb9;
            border-top: 4px solid #1e3a0e;
            border-radius: 6px;
            padding: 12px 16px;
            background: #f7faf4;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }
        .school-name { font-size: 15px; font-weight: 800; color: #1e3a0e; margin: 0 0 2px 0; }
        .dept-name { font-size: 10.5px; color: #495057; margin: 0; }
        .report-title-wrap { text-align: center; }
        .report-title { font-size: 14px; font-weight: 800; color: #1e3a0e; margin: 0; }
        .report-period { font-size: 10px; color: #495057; margin-top: 3px; }
        .meta-box { text-align: left; font-size: 9.5px; color: #495057; }
        .kpi-strip {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }
        .kpi-item {
            flex: 1;
            border: 1px solid #c9dbb9;
            border-radius: 6px;
            padding: 7px 10px;
            background: #f0f7eb;
            text-align: center;
        }
        .kpi-item.warn { background: #fffbeb; border-color: #fde68a; }
        .kpi-item.danger { background: #fef2f2; border-color: #fecaca; }
        .kpi-label { font-size: 9.5px; color: #495057; font-weight: 600; }
        .kpi-val { font-size: 15px; font-weight: 800; color: #1e3a0e; margin-top: 1px; }
        .kpi-item.warn .kpi-val { color: #92400e; }
        .kpi-item.danger .kpi-val { color: #991b1b; }
        table {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: auto;
            font-size: 10px;
        }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; page-break-after: auto; }
        th {
            background: #558a2a;
            color: #ffffff;
            font-weight: 700;
            padding: 7px 6px;
            border: 1px solid #325518;
            text-align: right;
        }
        th.center, td.center { text-align: center; }
        td {
            padding: 6px;
            border: 1px solid #c9dbb9;
            vertical-align: top;
        }
        tbody tr:nth-child(even) { background: #f7faf4; }
        .badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 4px;
            font-size: 9.5px;
            font-weight: 700;
            border: 1px solid #c9dbb9;
        }
        .badge-returned { background: #f0f7eb; color: #325518; border-color: #b9dfa3; }
        .badge-sent-home { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .badge-emergency { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
        .empty-state {
            border: 1px dashed #c9dbb9;
            background: #f7faf4;
            padding: 28px;
            text-align: center;
            color: #495057;
            border-radius: 6px;
            margin-top: 12px;
            font-size: 12px;
            font-weight: 700;
        }
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 28px;
            padding: 0 24px;
            page-break-inside: avoid;
        }
        .sig-block { width: 190px; text-align: center; }
        .sig-title { font-weight: 700; font-size: 11px; color: #1e3a0e; margin-bottom: 30px; }
        .sig-line { border-bottom: 1px solid #343a40; margin-bottom: 4px; }
        .sig-sub { font-size: 9.5px; color: #6c757d; }
        @if(($watermark ?? 'none') !== 'none')
        .watermark {
            position: fixed;
            top: 48%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-38deg);
            font-size: 7rem;
            color: rgba(30, 58, 14, 0.08);
            z-index: 9999;
            white-space: nowrap;
            pointer-events: none;
            font-weight: 800;
        }
        @endif
    </style>
</head>
<body>
    @php
        $statusMap = [
            'returned_to_class' => ['label' => 'عاد للفصل', 'class' => 'badge-returned'],
            'sent_home'         => ['label' => 'غادر للمنزل', 'class' => 'badge-sent-home'],
            'emergency'         => ['label' => 'حالة طارئة', 'class' => 'badge-emergency'],
        ];
        $collection = collect($visits);
        $computedStats = $stats ?? [
            'total' => $collection->count(),
            'returned_to_class' => $collection->where('status', 'returned_to_class')->count(),
            'sent_home' => $collection->where('status', 'sent_home')->count(),
            'emergency' => $collection->where('status', 'emergency')->count(),
        ];
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;
        $periodLabel = ($startDate || $endDate)
            ? 'الفترة: ' . ($startDate ?: 'البداية') . ' إلى ' . ($endDate ?: 'اليوم')
            : 'جميع الزيارات المسجّلة';
    @endphp

    @if(($watermark ?? 'none') === 'confidential')
        <div class="watermark">ســـــري</div>
    @elseif(($watermark ?? 'none') === 'draft')
        <div class="watermark">مســــودة</div>
    @endif

    <div class="report-header">
        <div>
            <p class="school-name">{{ $schoolName ?? 'مدارس القيم الأهلية' }}</p>
            <p class="dept-name">إدارة الشؤون الطبية والصحية — العيادة المدرسية</p>
        </div>
        <div class="report-title-wrap">
            <h1 class="report-title">{{ $printSettings['title'] ?? 'السجل اليومي للعيادة المدرسية' }}</h1>
            <div class="report-period">{{ $periodLabel }}</div>
        </div>
        <div class="meta-box">
            <div>تاريخ الإصدار: <span dir="ltr">{{ now()->format('Y-m-d') }}</span></div>
            <div>الوقت: <span dir="ltr">{{ now()->format('H:i') }}</span></div>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-item">
            <div class="kpi-label">إجمالي الزيارات</div>
            <div class="kpi-val">{{ $computedStats['total'] }}</div>
        </div>
        <div class="kpi-item">
            <div class="kpi-label">عاد للفصل</div>
            <div class="kpi-val">{{ $computedStats['returned_to_class'] }}</div>
        </div>
        <div class="kpi-item warn">
            <div class="kpi-label">غادر للمنزل</div>
            <div class="kpi-val">{{ $computedStats['sent_home'] }}</div>
        </div>
        <div class="kpi-item danger">
            <div class="kpi-label">حالات طارئة</div>
            <div class="kpi-val">{{ $computedStats['emergency'] }}</div>
        </div>
    </div>

    @if(count($visits) === 0)
        <div class="empty-state">لا توجد زيارات للعيادة مسجلة ضمن المعايير المحددة.</div>
    @else
        <table>
            <thead>
                <tr>
                    <th class="center" style="width: 32px;">م</th>
                    <th class="center" style="width: 86px;">التاريخ والوقت</th>
                    <th style="width: 155px;">الطالب / الصف</th>
                    <th style="width: 130px;">الملف الطبي</th>
                    <th>الشكوى / الأعراض</th>
                    <th>الإجراء المتخذ</th>
                    <th class="center" style="width: 78px;">الحالة</th>
                    <th style="width: 90px;">الممرض</th>
                    <th class="center" style="width: 70px;">التوقيع</th>
                </tr>
            </thead>
            <tbody>
                @foreach($visits as $index => $visit)
                    @php
                        $statusKey = is_array($visit) ? ($visit['status'] ?? '') : ($visit->status ?? '');
                        $statusInfo = $statusMap[$statusKey] ?? ['label' => $statusKey ?: 'غير محدد', 'class' => 'badge-returned'];
                        $visitedAt = is_array($visit) ? ($visit['visited_at'] ?? null) : ($visit->visited_at ?? null);
                        $student = is_array($visit) ? ($visit['student'] ?? null) : ($visit->student ?? null);
                        $studentName = data_get($student, 'user.name', 'غير معروف');
                        $gradeName = data_get($student, 'current_enrollment.division.grade.name') ?? data_get($student, 'currentEnrollment.division.grade.name');
                        $divName = data_get($student, 'current_enrollment.division.name') ?? data_get($student, 'currentEnrollment.division.name');
                        $record = data_get($student, 'medical_record') ?? data_get($student, 'medicalRecord');
                        $nurseName = data_get($visit, 'nurse.name', '—');
                    @endphp
                    <tr>
                        <td class="center"><strong>{{ $index + 1 }}</strong></td>
                        <td class="center" dir="ltr">
                            @if($visitedAt)
                                <div><strong>{{ \Carbon\Carbon::parse($visitedAt)->format('Y-m-d') }}</strong></div>
                                <div style="font-size:9px;color:#6c757d;">{{ \Carbon\Carbon::parse($visitedAt)->format('H:i') }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <div><strong>{{ $studentName }}</strong></div>
                            @if($gradeName || $divName)
                                <div style="font-size:9px;color:#495057;">{{ trim(($gradeName ?? '') . ' - ' . ($divName ?? ''), ' -') }}</div>
                            @endif
                        </td>
                        <td style="font-size:9px;">
                            @if($record)
                                @if(!empty(data_get($record, 'chronic_diseases')))
                                    <div><strong>أمراض:</strong> {{ data_get($record, 'chronic_diseases') }}</div>
                                @endif
                                @if(!empty(data_get($record, 'allergies')))
                                    <div style="color:#991b1b;"><strong>حساسية:</strong> {{ data_get($record, 'allergies') }}</div>
                                @endif
                                @if(empty(data_get($record, 'chronic_diseases')) && empty(data_get($record, 'allergies')))
                                    <span style="color:#6c757d;">سليم</span>
                                @endif
                            @else
                                <span style="color:#6c757d;">لا يوجد سجل</span>
                            @endif
                        </td>
                        <td>{{ data_get($visit, 'symptoms', '—') }}</td>
                        <td>{{ data_get($visit, 'action_taken', '—') }}</td>
                        <td class="center"><span class="badge {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span></td>
                        <td>{{ $nurseName }}</td>
                        <td></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig-block">
                <div class="sig-title">الممرض / الطبيب المختص</div>
                <div class="sig-line"></div>
                <div class="sig-sub">الاسم والتوقيع</div>
            </div>
            <div class="sig-block">
                <div class="sig-title">مدير المدرسة</div>
                <div class="sig-line"></div>
                <div class="sig-sub">الاسم والتوقيع</div>
            </div>
        </div>
    @endif
</body>
</html>
