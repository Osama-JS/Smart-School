<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير السندات الملغاة والمستردات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9.5px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-size: 9px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4.5px 5px; font-size: 9px; }
        .num { text-align: left; direction: ltr; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
        $dirLabels = ['payment' => 'قبض', 'refund' => 'استرداد', 'credit_note' => 'إشعار دائن'];
        $statusLabels = ['draft' => 'مسودة', 'posted' => 'مرحّل', 'voided' => 'ملغى'];
        $methodLabels = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'pos_card' => 'بطاقة / POS', 'cheque' => 'شيك', 'online' => 'إلكتروني'];
    @endphp
    <div class="title">تقرير السندات الملغاة والمستردات — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ $fromDate ?: 'الكل' }} إلى {{ $toDate ?: 'الكل' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>إجمالي السجلات<br><strong>{{ $s['total_count'] ?? 0 }}</strong></td>
            <td>السندات الملغاة<br><strong>{{ $s['voided_count'] ?? 0 }} ({{ number_format((float)($s['voided_amount'] ?? 0), 2) }} {{ $sym }})</strong></td>
            <td>المستردات السارية<br><strong>{{ $s['refund_count'] ?? 0 }} ({{ number_format((float)($s['refund_amount'] ?? 0), 2) }} {{ $sym }})</strong></td>
            <td>إجمالي الأثر الرقابي<br><strong>{{ number_format((float)($s['total_impact_amount'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>
    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th>النوع</th>
                <th>الحالة</th>
                <th>طريقة الدفع</th>
                <th>المبلغ</th>
                <th>تاريخ السند</th>
                <th>المحصّل</th>
                <th>ألغي بواسطة</th>
                <th>السبب</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="num">{{ $row['receipt_number'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $dirLabels[$row['direction']] ?? $row['direction'] }}</td>
                    <td>{{ $statusLabels[$row['status']] ?? $row['status'] }}</td>
                    <td>{{ $methodLabels[$row['payment_method']] ?? $row['payment_method'] }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['amount'], 2) }}</strong></td>
                    <td class="num">{{ $row['payment_date'] }}</td>
                    <td>{{ $row['received_by_name'] }}</td>
                    <td>{{ $row['voided_by_name'] }}</td>
                    <td>{{ $row['void_reason'] ?: ($row['notes'] ?: '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;">لا توجد سندات ملغاة أو مستردة مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
