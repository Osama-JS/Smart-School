<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف حساب الجهات المانحة المختصر</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; @endphp
    <div class="title">كشف حساب الجهات المانحة المختصر — ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>عدد الجهات<br><strong>{{ $statement['totals']['sponsors_count'] ?? 0 }}</strong></td>
            <td>عدد الطلاب المكفولين<br><strong>{{ $statement['totals']['students_count'] ?? 0 }}</strong></td>
            <td>إجمالي الكفالات ({{ $sym }})<br><strong>{{ number_format((float)($statement['totals']['total_sponsored'] ?? 0), 2) }}</strong></td>
            <td>إجمالي المدفوع<br><strong>{{ number_format((float)($statement['totals']['total_paid'] ?? 0), 2) }}</strong></td>
            <td>إجمالي المتبقي<br><strong>{{ number_format((float)($statement['totals']['total_remaining'] ?? 0), 2) }}</strong></td>
            <td>نسبة التحصيل<br><strong>{{ $statement['totals']['collection_rate'] ?? 0 }}%</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>الجهة المانحة</th>
                <th>الكود</th>
                <th>الهاتف</th>
                <th>الطلاب</th>
                <th>إجمالي الكفالات</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>نسبة التحصيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['rows'] as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['code'] ?? '—' }}</td>
                    <td>{{ $row['phone'] ?? '—' }}</td>
                    <td>{{ $row['students_count'] }}</td>
                    <td>{{ number_format((float)$row['total_sponsored'], 2) }}</td>
                    <td>{{ number_format((float)$row['total_paid'], 2) }}</td>
                    <td><strong>{{ number_format((float)$row['total_remaining'], 2) }}</strong></td>
                    <td>{{ $row['collection_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center; padding:12px;">لا توجد جهات مانحة مسجلة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
