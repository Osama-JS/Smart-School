<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف إقفال الصندوق والترحيل - {{ $batch->batch_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .sigs { display: flex; justify-content: space-between; margin-top: 28px; text-align: center; font-size: 11px; }
        .sigs div { width: 30%; border-top: 1px solid #94a3b8; padding-top: 6px; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف إقفال الصندوق والترحيل اليومي — {{ $batch->batch_number }} ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>تاريخ الإقفال<br><strong>{{ $batch->batch_date?->format('Y-m-d') }}</strong></td>
            <td>عدد السندات<br><strong>{{ $batch->payments_count }}</strong></td>
            <td>نقدي<br><strong>{{ number_format((float)$batch->total_cash, 2) }}</strong></td>
            <td>تحويل بنكي<br><strong>{{ number_format((float)$batch->total_bank_transfer, 2) }}</strong></td>
            <td>بطاقة / POS<br><strong>{{ number_format((float)$batch->total_pos_card, 2) }}</strong></td>
            <td>الاستردادات<br><strong>-{{ number_format((float)$batch->total_refunds, 2) }}</strong></td>
            <td>الصافي ({{ $setting->currency_symbol }})<br><strong>{{ number_format((float)$batch->net_total, 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th>النوع</th>
                <th>الطريقة</th>
                <th>المرجع</th>
                <th>التاريخ</th>
                <th>المحصّل</th>
                <th>المبلغ</th>
            </tr>
        </thead>
        <tbody>
            @foreach($batch->payments as $p)
                <tr>
                    <td>{{ $p->receipt_number }}</td>
                    <td>{{ $p->student?->user?->name ?? '—' }}</td>
                    <td>{{ $p->direction }}</td>
                    <td>{{ $p->payment_method }}</td>
                    <td>{{ $p->reference_no ?? '—' }}</td>
                    <td>{{ $p->payment_date?->format('Y-m-d') }}</td>
                    <td>{{ $p->receivedBy?->name ?? '—' }}</td>
                    <td><strong>{{ number_format((float)$p->amount, 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="sigs">
        <div>أمين الصندوق / المحصّل</div>
        <div>المراجع المالي ({{ $batch->postedBy?->name ?? '—' }})</div>
        <div>اعتماد مدير الفرع</div>
    </div>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — أُقفل بتاريخ {{ $batch->posted_at?->format('Y-m-d H:i') }}</div>
</body>
</html>
