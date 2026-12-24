<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف بيانات الباصات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9px; margin: 0; padding: 12px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 4px; text-align: right; font-size: 8px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px; font-size: 8px; vertical-align: top; }
        .badge-active { color: #065f46; font-weight: bold; }
        .badge-inactive { color: #64748b; font-weight: bold; }
        .footer { margin-top: 12px; text-align: center; font-size: 9px; color: #334155; background: #f8fafc; border: 1px solid #cbd5e1; padding: 6px; border-radius: 4px; }
    </style>
</head>
<body>
    @php
        $totalVehicles = $vehicles->count();
        $activeCount = $vehicles->where('status', 'active')->count();
        $inactiveCount = $totalVehicles - $activeCount;
        $totalCap = (int) $vehicles->sum('capacity');
    @endphp
    <div class="title">كشف بيانات الباصات والسائقين</div>
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>رقم الحافلة</th>
                <th>المدرسي</th>
                <th>اللوحة</th>
                <th>الموديل / الصنع</th>
                <th>السعة</th>
                <th>رقم الكرت / الإصدار</th>
                <th>انتهاء الكرت</th>
                <th>انتهاء الرخصة</th>
                <th>انتهاء التأمين</th>
                <th>السائق / الدرجة الوظيفية</th>
                <th>رخصة القيادة</th>
                <th>المسارات</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($vehicles as $i => $v)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $v->bus_number }}</strong></td>
                    <td>{{ $v->school_bus_number ?? '—' }}</td>
                    <td>{{ $v->plate_number ?? '—' }}</td>
                    <td>{{ trim(($v->model ?? '') . ($v->manufacture_year ? ' (' . $v->manufacture_year . ')' : '')) ?: '—' }}</td>
                    <td>{{ $v->capacity }}</td>
                    <td>
                        {{ $v->card_number ?? '—' }}
                        @if($v->card_issue_place)<br><span style="color:#64748b;">{{ $v->card_issue_place }}</span>@endif
                    </td>
                    <td>{{ optional($v->card_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ optional($v->license_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ optional($v->insurance_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>
                        {{ $v->driver?->employee?->user?->name ?? '—' }}
                        @if($v->driver?->employee?->jobGrade?->name)<br><span style="color:#64748b;">{{ $v->driver->employee->jobGrade->name }}</span>@endif
                        @if($v->driver?->emergency_phone || $v->driver?->employee?->user?->phone)<br><span dir="ltr">{{ $v->driver->emergency_phone ?: $v->driver->employee->user->phone }}</span>@endif
                    </td>
                    <td>
                        {{ $v->driver?->license_number ?? '—' }}
                        @if($v->driver?->license_expiry_date)<br><span style="color:#64748b;">{{ $v->driver->license_expiry_date->format('Y-m-d') }}</span>@endif
                    </td>
                    <td>{{ $v->routes->pluck('name')->implode('، ') ?: '—' }}</td>
                    <td class="{{ $v->status === 'active' ? 'badge-active' : 'badge-inactive' }}">{{ $v->status === 'active' ? 'نشطة' : 'متوقفة' }}</td>
                </tr>
            @empty
                <tr><td colspan="14" style="text-align:center; padding:12px;">لا توجد حافلات مطابقة للتصفية</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">
        إجمالي الحافلات: <strong>{{ $totalVehicles }}</strong> |
        نشطة: <strong>{{ $activeCount }}</strong> |
        متوقفة: <strong>{{ $inactiveCount }}</strong> |
        إجمالي السعة: <strong>{{ $totalCap }}</strong> مقعد |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
