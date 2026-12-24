<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير إشغال الحافلات والمسارات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        tr.near-full td { background: #fffbeb; color: #92400e; font-weight: bold; }
        tr.full td { background: #fef2f2; color: #991b1b; font-weight: bold; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #334155; background: #f8fafc; border: 1px solid #cbd5e1; padding: 6px; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="title">تقرير إشغال الحافلات والمسارات</div>
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>المسار</th>
                <th>المنطقة</th>
                <th>الحافلة</th>
                <th>السائق</th>
                <th>السعة</th>
                <th>المشتركون</th>
                <th>المتبقي</th>
                <th>نسبة الإشغال</th>
            </tr>
        </thead>
        <tbody>
            @php $totalCap = 0; $totalSub = 0; @endphp
            @forelse($routes as $i => $route)
                @php
                    $cap = (int) ($route->vehicle?->capacity ?? 0);
                    $cnt = (int) $route->active_subscriptions_count;
                    $rem = $cap > 0 ? max(0, $cap - $cnt) : 0;
                    $pct = $cap > 0 ? round(($cnt / $cap) * 100, 1) : 0;
                    $rowClass = $pct >= 100 ? 'full' : ($pct >= 90 ? 'near-full' : '');
                    $totalCap += $cap;
                    $totalSub += $cnt;
                @endphp
                <tr class="{{ $rowClass }}">
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $route->name }}</td>
                    <td>{{ $route->zone?->name ?? '—' }}</td>
                    <td>{{ $route->vehicle?->bus_number ?? '—' }}</td>
                    <td>{{ $route->driver?->employee?->user?->name ?? '—' }}</td>
                    <td>{{ $cap }}</td>
                    <td>{{ $cnt }}</td>
                    <td>{{ $rem }}</td>
                    <td>{{ $pct }}%</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center; padding:12px;">لا توجد مسارات</td></tr>
            @endforelse
        </tbody>
    </table>
    @php
        $overallPct = $totalCap > 0 ? round(($totalSub / $totalCap) * 100, 1) : 0;
        $totalRem = $totalCap > 0 ? max(0, $totalCap - $totalSub) : 0;
    @endphp
    <div class="footer">
        إجمالي السعة: <strong>{{ $totalCap }}</strong> |
        إجمالي المشتركين: <strong>{{ $totalSub }}</strong> |
        المقاعد المتبقية: <strong>{{ $totalRem }}</strong> |
        نسبة الإشغال الإجمالية: <strong>{{ $overallPct }}%</strong> |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
