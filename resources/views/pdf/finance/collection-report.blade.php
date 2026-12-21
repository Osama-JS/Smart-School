<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير التحصيل المالي</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .footer { margin-top: 18px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">تقرير التحصيل المالي — {{ $design['branch_name'] ?? '' }} ({{ $fromDate ?: 'البداية' }} إلى {{ $toDate ?: 'اليوم' }})</div>

    <table class="summary">
        <tr>
            <td>إجمالي المقبوضات<br><strong>{{ number_format((float)$report['total_receipts'], 2) }} {{ $setting->currency_symbol }}</strong></td>
            <td>الاستردادات<br><strong>{{ number_format((float)$report['total_refunds'], 2) }} {{ $setting->currency_symbol }}</strong></td>
            <td>إشعارات الدائن<br><strong>{{ number_format((float)$report['total_credit_notes'], 2) }} {{ $setting->currency_symbol }}</strong></td>
            <td>صافي التحصيل<br><strong>{{ number_format((float)$report['net_collected'], 2) }} {{ $setting->currency_symbol }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>التاريخ</th>
                <th>الطالب</th>
                <th>النوع</th>
                <th>طريقة الدفع</th>
                <th>المرجع</th>
                <th>المحصّل</th>
                <th>المبلغ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['payments'] as $p)
                <tr>
                    <td>{{ $p->receipt_number }}</td>
                    <td>{{ $p->payment_date?->format('Y-m-d') }}</td>
                    <td>{{ $p->student?->user?->name ?? '—' }}</td>
                    <td>{{ $p->direction }}</td>
                    <td>{{ $p->payment_method }}</td>
                    <td>{{ $p->reference_no ?? '—' }}</td>
                    <td>{{ $p->receivedBy?->name ?? '—' }}</td>
                    <td><strong>{{ number_format((float)$p->amount, 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد سندات ضمن الفترة المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
