<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف ركاب المسار</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $dirLabels = ['round_trip' => 'ذهاب وعودة', 'pickup_only' => 'ذهاب فقط', 'dropoff_only' => 'عودة فقط'];
    @endphp
    <div class="title">كشف ركاب المسار: {{ $route->name }}</div>
    <table class="meta">
        <tr>
            <td><strong>الحافلة:</strong> {{ $route->vehicle?->bus_number ?? '—' }} ({{ $route->vehicle?->plate_number ?? '—' }})</td>
            <td><strong>السعة:</strong> {{ $route->vehicle?->capacity ?? '—' }}</td>
            <td><strong>المنطقة:</strong> {{ $route->zone?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td><strong>السائق:</strong> {{ $route->driver?->employee?->user?->name ?? '—' }}</td>
            <td><strong>مشرف الحافلة:</strong> {{ $route->attendant?->employee?->user?->name ?? '—' }}</td>
            <td><strong>تاريخ الطباعة:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>اسم الطالب</th>
                <th>الهاتف</th>
                <th>الاتجاه</th>
                <th>محطة الصعود</th>
                <th>محطة النزول</th>
                <th>المقعد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($route->activeSubscriptions as $i => $sub)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</td>
                    <td>{{ $sub->student?->user?->phone ?? '—' }}</td>
                    <td>{{ $dirLabels[$sub->direction] ?? $sub->direction }}</td>
                    <td>{{ $sub->pickupStop?->name ?? '—' }}</td>
                    <td>{{ $sub->dropoffStop?->name ?? '—' }}</td>
                    <td>{{ $sub->seat_number ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center; padding:12px;">لا يوجد ركاب مسجلون في هذا المسار</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">إجمالي الركاب النشطين: {{ $route->activeSubscriptions->count() }}</div>
</body>
</html>
