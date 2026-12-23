<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>سند قبض جهة مانحة - {{ $payment->receipt_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 12px; margin: 0; padding: 18px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 10px; border-radius: 6px; font-size: 16px; font-weight: bold; margin-bottom: 16px; }
        table.box { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.box td { border: 1px solid #cbd5e1; padding: 9px; background: #f8fafc; }
        .sigs { display: flex; justify-content: space-between; margin-top: 36px; text-align: center; font-size: 11px; }
        .sigs div { width: 30%; border-top: 1px solid #94a3b8; padding-top: 6px; }
        .footer { margin-top: 18px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; @endphp
    <div class="title">سند قبض جهة مانحة — {{ $payment->receipt_number }} ({{ $design['branch_name'] ?? '' }})</div>

    <table class="box">
        <tr>
            <td><strong>استلمنا من الجهة:</strong> {{ $payment->sponsor?->name ?? '—' }}</td>
            <td><strong>التاريخ:</strong> {{ $payment->payment_date?->format('Y-m-d') }}</td>
        </tr>
        <tr>
            <td><strong>المبلغ وقدره:</strong> {{ number_format((float)$payment->amount, 2) }} {{ $sym }}</td>
            <td><strong>طريقة الدفع:</strong> {{ $payment->payment_method }}</td>
        </tr>
        <tr>
            <td><strong>البنك:</strong> {{ $payment->bank_name ?? '—' }}</td>
            <td><strong>رقم المرجع:</strong> {{ $payment->reference_no ?? '—' }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>البيان / الملاحظات:</strong> {{ $payment->notes ?? 'دفعة لتغطية كفالات ومنح دراسية' }}</td>
        </tr>
    </table>

    <div class="sigs">
        <div>المحصّل ({{ $payment->receivedBy?->name ?? '—' }})</div>
        <div>مندوب الجهة المانحة</div>
        <div>اعتماد الإدارة المالية</div>
    </div>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — الحالة: {{ $payment->status === 'voided' ? 'ملغى' : 'مرحّل ومعتمد' }}</div>
</body>
</html>
