<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $title ?? 'تقرير مخصص' }}</title>
    @include('pdf.components.styles')
</head>
<body>
    @include('pdf.components.header', [
        'title' => $title ?? 'تقرير مخصص',
        'subtitle' => $subtitle ?? null,
        'startDate' => $startDate ?? null,
        'endDate' => $endDate ?? null,
        'departmentName' => 'مركز التقارير الموحد',
    ])

    @if(!empty($summary))
        <div class="grid grid-cols-3 gap-3 mb-4">
            @foreach($summary as $kpi)
                <div class="border border-slate-200 rounded-lg p-3 bg-slate-50">
                    <div class="text-[10px] font-bold text-slate-500">{{ $kpi['label'] }}</div>
                    <div class="text-lg font-black text-slate-900 mt-1">{{ $kpi['value'] }}</div>
                </div>
            @endforeach
        </div>
    @endif

    @if(!empty($rows) && !empty($columns))
        <table class="pdf-table">
            <thead>
                <tr>
                    <th style="width:36px;text-align:center;">م</th>
                    @foreach($columns as $col)
                        <th>{{ $col }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $idx => $row)
                    <tr>
                        <td style="text-align:center;color:#64748b;font-weight:700;">{{ $idx + 1 }}</td>
                        @foreach($columns as $col)
                            <td>{{ $row[$col] ?? '-' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="border border-slate-200 rounded-lg p-4 text-center text-slate-500">
            لا توجد بيانات مطابقة لمعايير التقرير المحددة.
        </div>
    @endif

    @include('pdf.components.footer')
</body>
</html>
