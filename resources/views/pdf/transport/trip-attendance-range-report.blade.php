<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف الحضور والانصراف للمشتركين في الباصات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9px; margin: 0; padding: 12px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 7px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 6px; }
        .subtitle { text-align: center; font-size: 9.5px; color: #475569; margin-bottom: 8px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 8px; text-align: center; font-size: 9px; }
        .summary td { border: 1px solid #cbd5e1; padding: 5px; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 4px; text-align: right; font-size: 8.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px; font-size: 8.5px; }
        .footer { margin-top: 12px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $statusLabels = ['pending' => 'انتظار', 'boarded' => 'صعد الحافلة', 'dropped_off' => 'نزل بأمان', 'absent' => 'غائب'];
    @endphp
    <div class="title">كشف الحضور والانصراف للمشتركين في الباصات</div>
    <div class="subtitle">الفترة من: <strong>{{ $dateFrom }}</strong> إلى: <strong>{{ $dateTo }}</strong></div>

    <table class="summary">
        <tr>
            <td><strong>إجمالي السجلات:</strong> {{ $summary['total'] }}</td>
            <td style="color:#047857;"><strong>نزل بأمان:</strong> {{ $summary['dropped_off'] }}</td>
            <td style="color:#0369a1;"><strong>صعد الحافلة:</strong> {{ $summary['boarded'] }}</td>
            <td style="color:#be123c;"><strong>غائب:</strong> {{ $summary['absent'] }}</td>
            <td><strong>انتظار:</strong> {{ $summary['pending'] }}</td>
            <td><strong>نسبة الحضور:</strong> {{ $summary['attendance_pct'] }}%</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>التاريخ</th>
                <th>الفترة</th>
                <th>المسار</th>
                <th>الحافلة</th>
                <th>الطالب</th>
                <th>المحطة</th>
                <th>الحالة</th>
                <th>وقت الصعود (الحضور)</th>
                <th>وقت النزول (الانصراف)</th>
                <th>ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ optional($row->trip?->trip_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $row->trip?->period === 'morning' ? 'صباحي' : 'مسائي' }}</td>
                    <td>{{ $row->trip?->route?->name ?? '—' }}</td>
                    <td>{{ $row->trip?->vehicle?->bus_number ?? '—' }}</td>
                    <td>{{ $row->student?->user?->name ?? '#' . $row->student_id }}</td>
                    <td>{{ $row->stop?->name ?? '—' }}</td>
                    <td>{{ $statusLabels[$row->status] ?? $row->status }}</td>
                    <td>{{ optional($row->boarded_at)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>{{ optional($row->dropped_at)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>{{ $row->notes ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center; padding:14px;">لا توجد سجلات حضور وانصراف مطابقة للتصفية</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        إجمالي السجلات: {{ $summary['total'] }} | نسبة الحضور: {{ $summary['attendance_pct'] }}% | تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
