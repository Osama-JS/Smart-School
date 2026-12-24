<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>لوحات الباصات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #0f172a; margin: 0; padding: 12px; }
        .placard { border: 3px solid #1e3a0e; border-radius: 10px; padding: 18px 22px; page-break-after: always; }
        .placard:last-child { page-break-after: auto; }
        .header { background: #1e3a0e; color: #fff; text-align: center; padding: 10px; border-radius: 6px; font-size: 20px; font-weight: bold; }
        .sub-header { text-align: center; font-size: 14px; color: #475569; margin: 8px 0; }
        .bus-number-box { text-align: center; border: 2px dashed #1e3a0e; background: #f8fafc; border-radius: 8px; padding: 16px; margin: 12px 0; }
        .bus-label { font-size: 14px; color: #475569; font-weight: bold; }
        .bus-number { font-size: 56px; font-weight: bold; color: #1e3a0e; line-height: 1.1; margin: 4px 0; }
        .bus-meta { font-size: 15px; color: #1e293b; font-weight: bold; }
        table.info { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.info td { border: 1px solid #cbd5e1; padding: 8px 12px; font-size: 13px; background: #f8fafc; width: 50%; }
        .stops-title { font-size: 13px; font-weight: bold; margin: 12px 0 6px; color: #1e3a0e; }
        .stops { width: 100%; border-collapse: collapse; }
        .stops td { border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 11px; }
        .stops th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 11px; text-align: right; }
    </style>
</head>
<body>
    @php
        $typeLabels = ['morning' => 'صباحي فقط', 'evening' => 'مسائي فقط', 'both' => 'صباحي ومسائي'];
    @endphp
    @forelse($routes as $route)
        @php $veh = $route->vehicle; @endphp
        <div class="placard">
            <div class="header">{{ $route->name }}</div>
            <div class="sub-header">
                المنطقة: <strong>{{ $route->zone?->name ?? '—' }}</strong>
                | الفترة: <strong>{{ $typeLabels[$route->route_type] ?? $route->route_type }}</strong>
                @if($route->code) | الرمز: <strong>{{ $route->code }}</strong>@endif
            </div>

            <div class="bus-number-box">
                <div class="bus-label">حافلة رقم</div>
                <div class="bus-number">{{ $veh?->bus_number ?: '—' }}</div>
                <div class="bus-meta">
                    @if($veh?->school_bus_number) الرقم المدرسي: {{ $veh->school_bus_number }} | @endif
                    اللوحة: {{ $veh?->plate_number ?? '—' }}
                    | الركاب: {{ $route->active_subscriptions_count }} / {{ $veh?->capacity ?? '—' }}
                </div>
            </div>

            <table class="info">
                <tr>
                    <td>
                        <strong>السائق:</strong> {{ $route->driver?->employee?->user?->name ?? '—' }}
                        @if($route->driver?->emergency_phone || $route->driver?->employee?->user?->phone)
                            <br><strong>الهاتف:</strong> <span dir="ltr">{{ $route->driver->emergency_phone ?: $route->driver->employee->user->phone }}</span>
                        @endif
                    </td>
                    <td>
                        <strong>مشرف الحافلة:</strong> {{ $route->attendant?->employee?->user?->name ?? '—' }}
                        @if($route->attendant?->emergency_phone || $route->attendant?->employee?->user?->phone)
                            <br><strong>الهاتف:</strong> <span dir="ltr">{{ $route->attendant->emergency_phone ?: $route->attendant->employee->user->phone }}</span>
                        @endif
                    </td>
                </tr>
            </table>

            @if($route->stops->count() > 0)
                <div class="stops-title">محطات المسار بالترتيب:</div>
                <table class="stops">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>اسم المحطة</th>
                            <th>الوقت الصباحي</th>
                            <th>الوقت المسائي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($route->stops as $stop)
                            <tr>
                                <td>{{ $stop->sort_order }}</td>
                                <td>{{ $stop->name }}</td>
                                <td>{{ $stop->morning_time ? substr($stop->morning_time, 0, 5) : '—' }}</td>
                                <td>{{ $stop->evening_time ? substr($stop->evening_time, 0, 5) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <div style="text-align:center; padding:40px; font-size:14px; color:#64748b;">لا توجد مسارات أو حافلات مطابقة للتصفية</div>
    @endforelse
</body>
</html>
