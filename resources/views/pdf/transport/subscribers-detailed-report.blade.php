<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف المشتركين بالباصات تفصيلي</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 8.5px; margin: 0; padding: 10px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 7px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 8px; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 10px; background: #f1f5f9; }
        .meta td { border: 1px solid #cbd5e1; padding: 4px 6px; font-size: 8.5px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f8fafc; border: 1px solid #cbd5e1; padding: 4px 3px; text-align: right; font-size: 7.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 3px; font-size: 7.5px; vertical-align: top; }
        .subtotal td { background: #f8fafc; font-weight: bold; border-top: 1.5px solid #94a3b8; font-size: 8px; }
        .muted { color: #64748b; }
        .footer { margin-top: 12px; text-align: center; font-size: 9px; color: #1e293b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; border-radius: 4px; }
    </style>
</head>
<body>
    @php
        $dirLabels = ['round_trip' => 'ذهاب وعودة', 'pickup_only' => 'ذهاب فقط', 'dropoff_only' => 'عودة فقط'];
        $statusLabels = ['active' => 'نشط', 'suspended' => 'معلق', 'cancelled' => 'ملغي'];
        $grouped = $subscriptions->groupBy('route_id');
    @endphp
    <div class="title">كشف المشتركين بالباصات (تفصيلي)</div>

    @forelse($grouped as $routeId => $items)
        @php
            $first = $items->first();
            $route = $first->route;
            $veh = $route?->vehicle;
            $subTotal = (float) $items->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
        @endphp
        <table class="meta">
            <tr>
                <td><strong>المسار:</strong> {{ $route?->name ?? 'مسار #' . $routeId }}</td>
                <td><strong>المنطقة:</strong> {{ $route?->zone?->name ?? '—' }}</td>
                <td><strong>الحافلة:</strong> {{ $veh?->bus_number ?? '—' }}@if($veh?->school_bus_number) (مدرسي: {{ $veh->school_bus_number }})@endif — {{ $veh?->plate_number ?? '—' }}</td>
                <td><strong>الإشغال / السعة:</strong> {{ $items->count() }} / {{ $veh?->capacity ?? '—' }}</td>
            </tr>
            <tr>
                <td colspan="2"><strong>السائق:</strong> {{ $route?->driver?->employee?->user?->name ?? '—' }} @if($route?->driver?->emergency_phone || $route?->driver?->employee?->user?->phone) (<span dir="ltr">{{ $route->driver->emergency_phone ?: $route->driver->employee->user->phone }}</span>) @endif</td>
                <td colspan="2"><strong>مشرف الحافلة:</strong> {{ $route?->attendant?->employee?->user?->name ?? '—' }} @if($route?->attendant?->emergency_phone || $route?->attendant?->employee?->user?->phone) (<span dir="ltr">{{ $route->attendant->emergency_phone ?: $route->attendant->employee->user->phone }}</span>) @endif</td>
            </tr>
        </table>
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>الطالب / الهاتف</th>
                    <th>ولي الأمر / الهاتف</th>
                    <th>المرحلة / الصف / الشعبة</th>
                    <th>الاتجاه</th>
                    <th>محطة الصعود (الوقت)</th>
                    <th>محطة النزول (الوقت)</th>
                    <th>المقعد</th>
                    <th>الرسوم ({{ $currencySymbol }})</th>
                    <th>البدء / الانتهاء</th>
                    <th>الحالة</th>
                    <th>ملاحظات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items->values() as $i => $sub)
                    @php
                        $div = $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
                        $gradeLabel = trim(implode(' - ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                        $parent = $sub->student?->parents?->first();
                        $pickupTime = $sub->pickupStop?->morning_time ? substr($sub->pickupStop->morning_time, 0, 5) : null;
                        $dropoffTime = $sub->dropoffStop?->evening_time ? substr($sub->dropoffStop->evening_time, 0, 5) : null;
                    @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>
                            <strong>{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</strong>
                            @if($sub->student?->user?->phone)<br><span class="muted" dir="ltr">{{ $sub->student->user->phone }}</span>@endif
                        </td>
                        <td>
                            {{ $parent?->name ?? '—' }}
                            @if($parent?->phone)<br><span class="muted" dir="ltr">{{ $parent->phone }}</span>@endif
                        </td>
                        <td>{{ $gradeLabel }}</td>
                        <td>{{ $dirLabels[$sub->direction] ?? $sub->direction }}</td>
                        <td>
                            {{ $sub->pickupStop?->name ?? '—' }}
                            @if($pickupTime)<br><span class="muted">{{ $pickupTime }}</span>@endif
                        </td>
                        <td>
                            {{ $sub->dropoffStop?->name ?? '—' }}
                            @if($dropoffTime)<br><span class="muted">{{ $dropoffTime }}</span>@endif
                        </td>
                        <td>{{ $sub->seat_number ?? '—' }}</td>
                        <td>{{ number_format((float) ($sub->agreed_fee ?? 0), 2) }}</td>
                        <td>
                            {{ optional($sub->start_date)->format('Y-m-d') ?? '—' }}
                            @if($sub->end_date)<br><span class="muted">{{ $sub->end_date->format('Y-m-d') }}</span>@endif
                        </td>
                        <td>{{ $statusLabels[$sub->status] ?? $sub->status }}</td>
                        <td>{{ $sub->notes ?? '' }}</td>
                    </tr>
                @endforeach
                <tr class="subtotal">
                    <td colspan="8" style="text-align:left;">إجمالي المسار ({{ $items->count() }} طالب):</td>
                    <td colspan="4">{{ number_format($subTotal, 2) }} {{ $currencySymbol }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <table class="data"><tr><td style="text-align:center; padding:16px;">لا يوجد مشتركون مطابقون للتصفية</td></tr></table>
    @endforelse

    <div class="footer">
        إجمالي المسارات: <strong>{{ $grouped->count() }}</strong> |
        إجمالي المشتركين: <strong>{{ $subscriptions->count() }}</strong> |
        إجمالي الرسوم: <strong>{{ number_format((float) $totalFee, 2) }} {{ $currencySymbol }}</strong> |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
