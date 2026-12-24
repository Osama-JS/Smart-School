<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير صلاحية وثائق الحافلات والسائقين</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .title { background: #1e3a0e; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .subtitle { text-align: center; font-size: 10px; color: #475569; margin-bottom: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-size: 9px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px; font-size: 9px; }
        .badge { display: inline-block; padding: 2px 5px; border-radius: 3px; font-size: 8px; font-weight: bold; border: 1px solid #cbd5e1; }
        .badge-valid { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
        .badge-expiring_soon { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .badge-expired { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
        .badge-missing { background: #f8fafc; color: #475569; border-color: #cbd5e1; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #334155; background: #f8fafc; border: 1px solid #cbd5e1; padding: 6px; border-radius: 4px; }
    </style>
</head>
<body>
    @php
        $statusLabels = [
            'valid' => 'سارية',
            'expiring_soon' => 'قريبة الانتهاء',
            'expired' => 'منتهية',
            'missing' => 'غير محدد',
        ];
        $filterLabels = [
            'issues' => 'المنتهية والقريبة من الانتهاء',
            'expired' => 'المنتهية فقط',
            'expiring_soon' => 'قريبة الانتهاء فقط',
        ];
        $validCount = $vehicles->where('documents_alert_status', 'valid')->count();
        $expiringCount = $vehicles->where('documents_alert_status', 'expiring_soon')->count();
        $expiredCount = $vehicles->where('documents_alert_status', 'expired')->count();
    @endphp
    <div class="title">تقرير صلاحية وثائق الحافلات والسائقين</div>
    @if(!empty($filterStatus) && isset($filterLabels[$filterStatus]))
        <div class="subtitle">التصفية: {{ $filterLabels[$filterStatus] }}</div>
    @endif
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>رقم الحافلة</th>
                <th>رقم اللوحة</th>
                <th>رقم البطاقة</th>
                <th>انتهاء البطاقة</th>
                <th>انتهاء الرخصة</th>
                <th>انتهاء التأمين</th>
                <th>السائق</th>
                <th>انتهاء رخصة السائق</th>
                <th>الحالة العامة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($vehicles as $i => $v)
                @php $st = $v->documents_alert_status ?? 'missing'; @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $v->bus_number ?: ($v->school_bus_number ?: '—') }}</td>
                    <td>{{ $v->plate_number ?? '—' }}</td>
                    <td>{{ $v->card_number ?? '—' }}</td>
                    <td>{{ optional($v->card_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ optional($v->license_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ optional($v->insurance_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $v->driver?->employee?->user?->name ?? '—' }}</td>
                    <td>{{ optional($v->driver?->license_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td><span class="badge badge-{{ $st }}">{{ $statusLabels[$st] ?? $st }}</span></td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center; padding:12px;">لا توجد حافلات مطابقة للتصفية</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">
        إجمالي الحافلات: <strong>{{ $vehicles->count() }}</strong> |
        سارية: <strong>{{ $validCount }}</strong> |
        قريبة الانتهاء: <strong>{{ $expiringCount }}</strong> |
        منتهية: <strong>{{ $expiredCount }}</strong> |
        تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}
    </div>
</body>
</html>
