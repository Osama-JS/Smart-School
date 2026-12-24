<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشوفات المشتركين في الباصات مع الرسوم</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 12px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .group-title { background: #f1f5f9; border: 1px solid #cbd5e1; border-bottom: none; padding: 5px 8px; font-weight: bold; font-size: 10px; margin-top: 10px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f8fafc; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-size: 9px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 5px; font-size: 9px; }
        .subtotal td { background: #f8fafc; font-weight: bold; border-top: 1.5px solid #94a3b8; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #1e293b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 7px; border-radius: 4px; }
    </style>
</head>
<body>
    @php
        $dirLabels = ['round_trip' => 'ذهاب وعودة', 'pickup_only' => 'ذهاب فقط', 'dropoff_only' => 'عودة فقط'];
        $statusLabels = ['active' => 'نشط', 'suspended' => 'معلق', 'cancelled' => 'ملغي'];
        $grouped = $subscriptions->groupBy('route_id');
    @endphp
    <div class="title">كشف المشتركين في الباصات مع الرسوم</div>

    @forelse($grouped as $routeId => $items)
        @php
            $first = $items->first();
            $routeName = $first->route?->name ?? 'مسار #' . $routeId;
            $busNumber = $first->route?->vehicle?->bus_number ?? '—';
            $subTotal = (float) $items->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
        @endphp
        <div class="group-title">
            المسار: {{ $routeName }} — الحافلة: {{ $busNumber }} ({{ $items->count() }} طالب)
        </div>
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>الطالب</th>
                    <th>المرحلة / الصف / الشعبة</th>
                    <th>الهاتف</th>
                    <th>الاتجاه</th>
                    <th>المحطة</th>
                    <th>المقعد</th>
                    <th>الرسوم ({{ $currencySymbol }})</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items->values() as $i => $sub)
                    @php
                        $div = $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
                        $gradeLabel = trim(implode(' - ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                    @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</td>
                        <td>{{ $gradeLabel }}</td>
                        <td>{{ $sub->student?->user?->phone ?? '—' }}</td>
                        <td>{{ $dirLabels[$sub->direction] ?? $sub->direction }}</td>
                        <td>{{ $sub->pickupStop?->name ?? '—' }}</td>
                        <td>{{ $sub->seat_number ?? '—' }}</td>
                        <td>{{ number_format((float) ($sub->agreed_fee ?? 0), 2) }}</td>
                        <td>{{ $statusLabels[$sub->status] ?? $sub->status }}</td>
                    </tr>
                @endforeach
                <tr class="subtotal">
                    <td colspan="7" style="text-align:left;">إجمالي المسار ({{ $items->count() }} طالب):</td>
                    <td colspan="2">{{ number_format($subTotal, 2) }} {{ $currencySymbol }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <table class="data"><tr><td style="text-align:center; padding:16px;">لا يوجد مشتركون مطابقون للتصفية</td></tr></table>
    @endforelse

    <div class="footer">
        إجمالي المشتركين: <strong>{{ $subscriptions->count() }}</strong> |
        إجمالي الرسوم: <strong>{{ number_format((float) $totalFee, 2) }} {{ $currencySymbol }}</strong> |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
