<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف السندات مختلفة بنود التسديد</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#3730a3' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; vertical-align: top; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف السندات مختلفة بنود التسديد — ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>إجمالي السندات<br><strong>{{ $report['summary']['total_vouchers'] ?? 0 }}</strong></td>
            <td>إجمالي المبالغ ({{ $setting->currency_symbol ?? 'ريال' }})<br><strong>{{ number_format((float)($report['summary']['total_amount'] ?? 0), 2) }}</strong></td>
            <td>تعدد فواتير<br><strong>{{ $report['summary']['multi_invoice_count'] ?? 0 }}</strong></td>
            <td>تعدد بنود رسوم<br><strong>{{ $report['summary']['multi_fee_type_count'] ?? 0 }}</strong></td>
            <td>تعدد أقساط<br><strong>{{ $report['summary']['multi_installment_count'] ?? 0 }}</strong></td>
            <td>اختلاف سنة دراسية<br><strong>{{ $report['summary']['cross_year_count'] ?? 0 }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th>التاريخ</th>
                <th>المبلغ</th>
                <th>أسباب الإدراج</th>
                <th>بنود الرسوم</th>
                <th>تفصيل التوزيع</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['items'] as $row)
                <tr>
                    <td>{{ $row['receipt_number'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['payment_date'] }}</td>
                    <td><strong>{{ number_format((float)$row['amount'], 2) }}</strong></td>
                    <td>{{ implode('، ', array_column($row['reasons'], 'label')) }}</td>
                    <td>{{ implode('، ', array_column($row['fee_types'], 'name')) }}</td>
                    <td>
                        @foreach($row['allocations_detail'] as $a)
                            <div>• {{ $a['invoice_number'] }} ({{ $a['installment'] }}): {{ number_format((float)$a['allocated_amount'], 2) }}</div>
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center; padding:12px;">لا توجد سندات مطابقة للمعايير المختارة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
