@php
    $design = $reportDesign ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $brandColor = $brandColor ?? ($design['default_brand_color'] ?? '#15623d');
    $academicYearName = $examSchedule->period?->semester?->academicYear?->name ?? date('Y');
    $semesterName = $examSchedule->period?->semester?->name ?? '';
    $periodName = $examSchedule->period?->month_name ?? '';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف مناداة وحضور القاعات — {{ $examSchedule->title }}</title>
    @include('pdf.components.styles')
    <style>
        .hall-page {
            page-break-after: always;
        }
        .hall-page:last-child {
            page-break-after: auto;
        }
        table.hall-meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        table.hall-meta td {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 7px 10px;
            vertical-align: middle;
        }
        .meta-lbl {
            font-size: 9.5px;
            color: #64748b;
            font-weight: 700;
        }
        .meta-val {
            font-size: 13px;
            color: #0f172a;
            font-weight: 800;
            margin-top: 2px;
        }
        .mixed-pill {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fcd34d;
            border-radius: 4px;
            padding: 2px 7px;
            font-size: 9.5px;
            font-weight: 700;
            margin-top: 3px;
        }
        .grade-chip {
            display: inline-block;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 2px 7px;
            font-size: 9.5px;
            font-weight: 700;
            color: #334155;
            margin-left: 5px;
            margin-top: 3px;
        }
        .seat-num-cell {
            font-weight: 800;
            text-align: center;
            direction: ltr;
            color: {{ $brandColor }};
        }
        .empty-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 24px;
            text-align: center;
            color: #64748b;
        }
    </style>
</head>
<body>
    @if(empty($hallSummary))
        @include('pdf.components.header', [
            'title' => 'كشف مناداة وحضور القاعات',
            'subtitle' => $examSchedule->title,
            'departmentName' => 'لجنة الاختبارات والكنترول',
            'academicYear' => $academicYearName,
            'documentNumber' => 'EXM-RST-' . $examSchedule->id,
        ])
        <div class="empty-box">
            لا يوجد طلاب موزَّعون على قاعات لهذا الاختبار حتى الآن.
        </div>
        @include('pdf.components.footer')
    @else
        @foreach($hallSummary as $hs)
            @php
                $seats = $assignmentsByHall[$hs['hall_id']] ?? collect();
                $location = trim(implode(' — ', array_filter([$hs['building'] ?? null, $hs['floor'] ?? null])));
                $subtitleParts = array_filter([$examSchedule->title, $semesterName, $periodName]);
            @endphp
            <div class="hall-page">
                @include('pdf.components.header', [
                    'title' => 'كشف مناداة وحضور — ' . $hs['hall_name'],
                    'subtitle' => implode(' • ', $subtitleParts),
                    'departmentName' => 'لجنة الاختبارات والكنترول',
                    'academicYear' => $academicYearName,
                    'documentNumber' => 'EXM-' . $examSchedule->id . '-H' . $hs['hall_id'],
                ])

                <table class="hall-meta">
                    <tr>
                        <td style="width: 30%;">
                            <div class="meta-lbl">القاعة والموقع</div>
                            <div class="meta-val" style="color: {{ $brandColor }};">{{ $hs['hall_name'] }}</div>
                            @if($location)
                                <div style="font-size: 9.5px; color: #475569; margin-top: 2px;">{{ $location }}</div>
                            @endif
                        </td>
                        <td style="width: 22%;">
                            <div class="meta-lbl">عدد الطلاب / السعة</div>
                            <div class="meta-val" dir="ltr" style="text-align: right;">{{ $hs['assigned_count'] }} / {{ $hs['capacity'] }}</div>
                        </td>
                        <td style="width: 24%;">
                            <div class="meta-lbl">مدى أرقام الجلوس</div>
                            <div class="meta-val" dir="ltr" style="text-align: right;">{{ $hs['first_seat'] ?? '-' }} — {{ $hs['last_seat'] ?? '-' }}</div>
                        </td>
                        <td style="width: 24%;">
                            <div class="meta-lbl">الصفوف داخل القاعة</div>
                            <div>
                                @foreach($hs['grades_breakdown'] ?? [] as $g)
                                    <span class="grade-chip">{{ $g['grade_name'] }}: {{ $g['count'] }}</span>
                                @endforeach
                            </div>
                            @if(!empty($hs['is_mixed']))
                                <div class="mixed-pill">قاعة مشتركة بين عدة صفوف</div>
                            @endif
                        </td>
                    </tr>
                </table>

                <table class="pdf-table">
                    <thead>
                        <tr>
                            <th style="width: 34px; text-align: center;">م</th>
                            <th style="width: 82px; text-align: center;">رقم الجلوس</th>
                            <th style="width: 28%;">اسم الطالب</th>
                            <th style="width: 18%;">الصف والشعبة</th>
                            <th>المواد المقررة</th>
                            <th style="width: 96px; text-align: center;">الحضور / التوقيع</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($seats as $idx => $s)
                            <tr>
                                <td style="text-align: center; color: #64748b; font-weight: 700;">{{ $idx + 1 }}</td>
                                <td class="seat-num-cell">{{ $s->seat_number }}</td>
                                <td style="font-weight: 700;">{{ $s->enrollment?->student?->user?->name ?? '—' }}</td>
                                <td>
                                    {{ trim(implode(' — ', array_filter([$s->enrollment?->division?->grade?->name, $s->enrollment?->division?->name]))) ?: '—' }}
                                </td>
                                <td style="font-size: 10px; color: #475569;">
                                    {{ $subjectsByDivision[$s->enrollment?->division_id] ?? '—' }}
                                </td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @include('pdf.components.footer')
            </div>
        @endforeach
    @endif
</body>
</html>
