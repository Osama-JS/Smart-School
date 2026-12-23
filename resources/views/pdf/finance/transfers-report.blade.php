<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير سندات التحويل</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9.5px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-size: 8.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 5px; font-size: 8.5px; }
        .num { text-align: left; direction: ltr; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
        $typeLabels = ['remaining_fees' => 'رسوم متبقية', 'paid_amount' => 'مبلغ مدفوع'];
        $statusLabels = ['posted' => 'مرحّل', 'reversed' => 'معكوس'];
        $reviewLabels = ['unreviewed' => 'غير مراجع', 'reviewed' => 'مراجع', 'flagged' => 'معلّم'];
    @endphp
    <div class="title">تقرير سندات التحويل — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ $fromDate ?: 'الكل' }} إلى {{ $toDate ?: 'الكل' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>إجمالي السندات<br><strong>{{ $s['total_count'] ?? 0 }}</strong> (معكوس: {{ $s['reversed_count'] ?? 0 }})</td>
            <td>تحويل رسوم متبقية<br><strong>{{ number_format((float)($s['remaining_fees_amount'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>تحويل مبالغ مدفوعة<br><strong>{{ number_format((float)($s['paid_amount_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>غير مراجعة / معلّمة<br><strong>{{ $s['unreviewed_count'] ?? 0 }} / {{ $s['flagged_count'] ?? 0 }}</strong></td>
        </tr>
    </table>
    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>النوع</th>
                <th>التاريخ</th>
                <th>من الطالب (الفاتورة)</th>
                <th>إلى الطالب (الفاتورة)</th>
                <th>المبلغ</th>
                <th>الحالة</th>
                <th>المراجعة</th>
                <th>المنشئ</th>
                <th>السبب</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="num">{{ $row['voucher_number'] }}</td>
                    <td>{{ $typeLabels[$row['transfer_type']] ?? $row['transfer_type'] }}</td>
                    <td class="num">{{ $row['transfer_date'] }}</td>
                    <td>{{ $row['source_student_name'] }} ({{ $row['source_invoice_number'] }})</td>
                    <td>{{ $row['target_student_name'] }} ({{ $row['target_invoice_number'] }})</td>
                    <td class="num"><strong>{{ number_format((float)$row['amount'], 2) }}</strong></td>
                    <td>{{ $statusLabels[$row['status']] ?? $row['status'] }}</td>
                    <td>{{ $reviewLabels[$row['review_status']] ?? $row['review_status'] }}</td>
                    <td>{{ $row['created_by_name'] }}</td>
                    <td>{{ $row['status'] === 'reversed' && $row['reversal_reason'] ? $row['reversal_reason'] : ($row['reason'] ?: '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;">لا توجد سندات تحويل مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
