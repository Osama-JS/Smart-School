<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشوفات المشتركين في الباصات بالصف</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 12px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .group-title { background: #f1f5f9; border: 1px solid #cbd5e1; border-bottom: none; padding: 5px 8px; font-weight: bold; font-size: 10px; margin-top: 10px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f8fafc; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-size: 9px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 5px; font-size: 9px; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #1e293b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 7px; border-radius: 4px; }
    </style>
</head>
<body>
    @php
        $dirLabels = ['round_trip' => 'ذهاب وعودة', 'pickup_only' => 'ذهاب فقط', 'dropoff_only' => 'عودة فقط'];
    @endphp
    <div class="title">كشف المشتركين في الباصات حسب المرحلة والصف والشعبة</div>

    @forelse($grouped as $groupLabel => $items)
        <div class="group-title">
            {{ $groupLabel }} — ({{ $items->count() }} طالب مشترك)
        </div>
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>اسم الطالب</th>
                    <th>الهاتف</th>
                    <th>المسار</th>
                    <th>الحافلة</th>
                    <th>الاتجاه</th>
                    <th>محطة الصعود</th>
                    <th>محطة النزول</th>
                    <th>المقعد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items->values() as $i => $sub)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</td>
                        <td>{{ $sub->student?->user?->phone ?? '—' }}</td>
                        <td>{{ $sub->route?->name ?? '—' }}</td>
                        <td>{{ $sub->route?->vehicle?->bus_number ?? '—' }}</td>
                        <td>{{ $dirLabels[$sub->direction] ?? $sub->direction }}</td>
                        <td>{{ $sub->pickupStop?->name ?? '—' }}</td>
                        <td>{{ $sub->dropoffStop?->name ?? '—' }}</td>
                        <td>{{ $sub->seat_number ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <table class="data"><tr><td style="text-align:center; padding:16px;">لا يوجد مشتركون مطابقون للتصفية</td></tr></table>
    @endforelse

    <div class="footer">
        إجمالي المجموعات (صف/شعبة): <strong>{{ $grouped->count() }}</strong> |
        إجمالي المشتركين: <strong>{{ $totalCount }}</strong> |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
