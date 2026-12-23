<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>سند تحويل مالي - {{ $transfer->voucher_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 12px; margin: 0; padding: 16px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 10px; border-radius: 6px; font-size: 15px; font-weight: bold; margin-bottom: 14px; }
        .meta-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-grid td { border: 1px solid #cbd5e1; padding: 8px; background: #f8fafc; }
        .parties { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .parties th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 8px; text-align: right; }
        .parties td { border: 1px solid #cbd5e1; padding: 8px; vertical-align: top; width: 50%; }
        .reason-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 10px; border-radius: 4px; margin-bottom: 14px; }
        .sigs { display: flex; justify-content: space-between; margin-top: 34px; text-align: center; font-size: 11px; }
        .sigs div { width: 30%; border-top: 1px solid #94a3b8; padding-top: 6px; }
        .footer { margin-top: 18px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $isPaid = $transfer->transfer_type === 'paid_amount';
        $typeLabel = $isPaid ? 'سند تحويل مبلغ مدفوع' : 'سند تحويل رسوم متبقية';
        $meta = is_array($transfer->meta) ? $transfer->meta : [];
        $sym = $setting->currency_symbol ?? 'ريال';
    @endphp

    <div class="title">{{ $typeLabel }} — {{ $transfer->voucher_number }} ({{ $design['branch_name'] ?? '' }})</div>

    <table class="meta-grid">
        <tr>
            <td><strong>رقم السند:</strong> {{ $transfer->voucher_number }}</td>
            <td><strong>تاريخ التحويل:</strong> {{ $transfer->transfer_date?->format('Y-m-d') }}</td>
            <td><strong>المبلغ:</strong> {{ number_format((float)$transfer->amount, 2) }} {{ $sym }}</td>
            <td><strong>الحالة:</strong> {{ $transfer->status === 'reversed' ? 'معكوس' : 'مرحل' }}</td>
        </tr>
    </table>

    <table class="parties">
        <thead>
            <tr>
                <th>من (المصدر)</th>
                <th>إلى (الهدف)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <div><strong>الطالب:</strong> {{ $transfer->sourceStudent?->user?->name ?? '—' }}</div>
                    <div><strong>الفاتورة:</strong> {{ $transfer->sourceInvoice?->invoice_number ?? '—' }}</div>
                    @if($isPaid)
                        <div>المدفوع قبل: {{ number_format((float)($meta['source_before_paid'] ?? 0), 2) }} {{ $sym }}</div>
                        <div>المدفوع بعد: <strong>{{ number_format((float)($meta['source_after_paid'] ?? 0), 2) }} {{ $sym }}</strong></div>
                    @else
                        <div>المتبقي قبل: {{ number_format((float)($meta['source_before_remaining'] ?? 0), 2) }} {{ $sym }}</div>
                        <div>المتبقي بعد: <strong>{{ number_format((float)($meta['source_after_remaining'] ?? 0), 2) }} {{ $sym }}</strong></div>
                    @endif
                </td>
                <td>
                    <div><strong>الطالب:</strong> {{ $transfer->targetStudent?->user?->name ?? '—' }}</div>
                    <div><strong>الفاتورة:</strong> {{ $transfer->targetInvoice?->invoice_number ?? '—' }}</div>
                    @if($isPaid)
                        <div>المدفوع قبل: {{ number_format((float)($meta['target_before_paid'] ?? 0), 2) }} {{ $sym }}</div>
                        <div>المدفوع بعد: <strong>{{ number_format((float)($meta['target_after_paid'] ?? 0), 2) }} {{ $sym }}</strong></div>
                    @else
                        <div>المتبقي قبل: {{ number_format((float)($meta['target_before_remaining'] ?? 0), 2) }} {{ $sym }}</div>
                        <div>المتبقي بعد: <strong>{{ number_format((float)($meta['target_after_remaining'] ?? 0), 2) }} {{ $sym }}</strong></div>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <div class="reason-box">
        <div><strong>سبب التحويل:</strong> {{ $transfer->reason }}</div>
        @if($transfer->notes)
            <div style="margin-top:6px;"><strong>ملاحظات:</strong> {{ $transfer->notes }}</div>
        @endif
        @if($transfer->status === 'reversed')
            <div style="margin-top:6px; color:#b91c1c;"><strong>سبب العكس:</strong> {{ $transfer->reversal_reason }} ({{ $transfer->reversedBy?->name ?? '—' }} — {{ $transfer->reversed_at?->format('Y-m-d H:i') }})</div>
        @endif
    </div>

    <div class="sigs">
        <div>المحاسب المُصدر ({{ $transfer->creator?->name ?? '—' }})</div>
        <div>المراجع المالي ({{ $transfer->reviewedBy?->name ?? 'غير مراجع' }})</div>
        <div>اعتماد مدير الفرع</div>
    </div>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — {{ $isPaid ? 'تحويل داخلي لمبلغ مدفوع مسبقاً (بدون أثر نقدي على الصندوق)' : 'تحويل داخلي لمديونية رسوم متبقية (أثر صفري على الإجمالي)' }}</div>
</body>
</html>
