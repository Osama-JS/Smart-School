<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير حضور الرحلة</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; text-align: center; }
        .summary td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #fff; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $statusLabels = ['pending' => 'انتظار', 'boarded' => 'صعد الحافلة', 'dropped_off' => 'نزل بأمان', 'absent' => 'غائب'];
        $periodLabel = $trip->period === 'morning' ? 'صباحي' : 'مسائي';
        $pendingCount = $trip->attendances->where('status', 'pending')->count();
        $boardedCount = $trip->attendances->where('status', 'boarded')->count();
        $droppedCount = $trip->attendances->where('status', 'dropped_off')->count();
        $absentCount = $trip->attendances->where('status', 'absent')->count();
    @endphp
    <div class="title">تقرير حضور الرحلة — {{ $trip->route?->name ?? '—' }} ({{ $periodLabel }})</div>
    <table class="meta">
        <tr>
            <td><strong>التاريخ:</strong> {{ optional($trip->trip_date)->format('Y-m-d') }}</td>
            <td><strong>الحافلة:</strong> {{ $trip->vehicle?->bus_number ?? '—' }}</td>
            <td><strong>تأكيد خلو الحافلة:</strong> {{ $trip->all_students_cleared ? 'نعم' : 'لا' }}</td>
        </tr>
        <tr>
            <td><strong>السائق:</strong> {{ $trip->driver?->employee?->user?->name ?? '—' }}</td>
            <td><strong>مشرف الحافلة:</strong> {{ $trip->attendant?->employee?->user?->name ?? '—' }}</td>
            <td><strong>وقت البدء / الإغلاق:</strong> {{ optional($trip->started_at)->format('H:i') ?? '—' }} / {{ optional($trip->completed_at)->format('H:i') ?? '—' }}</td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><strong>إجمالي الركاب:</strong> {{ $trip->attendances->count() }}</td>
            <td><strong>انتظار:</strong> {{ $pendingCount }}</td>
            <td style="color:#0369a1;"><strong>صعد الحافلة:</strong> {{ $boardedCount }}</td>
            <td style="color:#047857;"><strong>نزل بأمان:</strong> {{ $droppedCount }}</td>
            <td style="color:#be123c;"><strong>غائب:</strong> {{ $absentCount }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>المحطة</th>
                <th>الحالة</th>
                <th>وقت الصعود</th>
                <th>وقت النزول</th>
                <th>ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($trip->attendances as $i => $att)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $att->student?->user?->name ?? '#' . $att->student_id }}</td>
                    <td>{{ $att->stop?->name ?? '—' }}</td>
                    <td>{{ $statusLabels[$att->status] ?? $att->status }}</td>
                    <td>{{ optional($att->boarded_at)->format('H:i') ?? '—' }}</td>
                    <td>{{ optional($att->dropped_at)->format('H:i') ?? '—' }}</td>
                    <td>{{ $att->notes ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center; padding:12px;">لا توجد سجلات حضور</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        إجمالي الركاب: {{ $trip->attendances->count() }} |
        انتظار: {{ $pendingCount }} |
        صعد: {{ $boardedCount }} |
        نزل: {{ $droppedCount }} |
        غائب: {{ $absentCount }} |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
