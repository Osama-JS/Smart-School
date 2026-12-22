<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير إجمالي حركة الطلاب المالية</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 8px; }
        .subtitle { text-align: center; color: #475569; font-size: 10px; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 6px; }
        table.data tfoot td { background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: bold; padding: 6px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .footer { margin-top: 16px; text-align: center; font-size: 9.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">تقرير إجمالي حركة الطلاب المالية — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        الفترة: {{ $fromDate ?: 'من البداية' }} إلى {{ $toDate ?: 'حتى تاريخه' }}
        — عدد الطلاب: {{ $report['totals']['students_count'] }}
        — عدد الحركات: {{ $report['totals']['entries_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>الرصيد السابق<br><strong class="num">{{ number_format((float)$report['totals']['opening_balance'], 2) }}</strong></td>
            <td>إجمالي المدين ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_debit'], 2) }}</strong></td>
            <td>إجمالي الدائن ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_credit'], 2) }}</strong></td>
            <td>إجمالي المدفوعات<br><strong class="num">{{ number_format((float)$report['totals']['payments_total'], 2) }}</strong></td>
            <td>الرصيد الختامي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['closing_balance'], 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>الرقم</th>
                <th>الصف / الشعبة</th>
                <th>الرصيد السابق</th>
                <th>الفواتير</th>
                <th>الاستردادات</th>
                <th>المدفوعات</th>
                <th>الخصومات</th>
                <th>إجمالي المدين</th>
                <th>إجمالي الدائن</th>
                <th>الرصيد الختامي</th>
                <th>الحركات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td class="num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num">{{ number_format((float)$row['opening_balance'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['invoices_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['refunds_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['payments_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['discounts_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['period_debit'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['period_credit'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['closing_balance'], 2) }}</strong></td>
                    <td class="num">{{ $row['entries_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="13" style="text-align:center; padding: 14px;">لا توجد حركات مالية للطلاب ضمن المعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام</td>
                    <td class="num">{{ number_format((float)$report['totals']['opening_balance'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['invoices_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['refunds_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['payments_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['discounts_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_debit'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_credit'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['closing_balance'], 2) }}</td>
                    <td class="num">{{ $report['totals']['entries_count'] }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
