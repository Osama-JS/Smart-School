<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير السندات المكررة</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#b45309' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        .group-hdr { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 8px; font-weight: bold; margin-top: 10px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.data th { background: #f8fafc; border: 1px solid #cbd5e1; padding: 5px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">تقرير البحث عن السندات المكررة — ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>مجموعات التكرار<br><strong>{{ $report['summary']['groups_count'] ?? 0 }}</strong></td>
            <td>ثقة عالية<br><strong>{{ $report['summary']['high_confidence_count'] ?? 0 }}</strong></td>
            <td>ثقة متوسطة<br><strong>{{ $report['summary']['medium_confidence_count'] ?? 0 }}</strong></td>
            <td>عدد السندات المشتبهة<br><strong>{{ $report['summary']['suspected_vouchers_count'] ?? 0 }}</strong></td>
            <td>إجمالي المبالغ ({{ $setting->currency_symbol ?? 'ريال' }})<br><strong>{{ number_format((float)($report['summary']['suspected_amount_total'] ?? 0), 2) }}</strong></td>
        </tr>
    </table>

    @forelse($report['groups'] as $g)
        <div class="group-hdr">
            {{ $g['label'] }} — ({{ $g['confidence'] === 'high' ? 'ثقة عالية' : 'ثقة متوسطة' }}) — عدد: {{ $g['count'] }} — الإجمالي: {{ number_format((float)$g['total_amount'], 2) }}
        </div>
        <table class="data">
            <thead>
                <tr>
                    <th>رقم السند</th>
                    <th>الطالب</th>
                    <th>المبلغ</th>
                    <th>الطريقة</th>
                    <th>تاريخ السند</th>
                    <th>وقت التسجيل</th>
                    <th>المرجع</th>
                    <th>المحصّل</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($g['vouchers'] as $v)
                    <tr>
                        <td>{{ $v['receipt_number'] }}</td>
                        <td>{{ $v['student_name'] }}</td>
                        <td>{{ number_format((float)$v['amount'], 2) }}</td>
                        <td>{{ $v['payment_method'] }}</td>
                        <td>{{ $v['payment_date'] }}</td>
                        <td>{{ $v['created_at'] }}</td>
                        <td>{{ $v['reference_no'] ?? '—' }}</td>
                        <td>{{ $v['received_by_name'] }}</td>
                        <td>{{ $v['status'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p style="text-align:center; padding:16px;">لا توجد سندات مكررة مطابقة للمعايير المختارة.</p>
    @endforelse

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
