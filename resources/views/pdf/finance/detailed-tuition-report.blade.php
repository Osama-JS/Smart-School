<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>الكشف التفصيلي للرسوم الدراسية</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9px; margin: 0; padding: 10px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 6px; }
        .subtitle { text-align: center; color: #475569; font-size: 9.5px; margin-bottom: 10px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #cbd5e1; padding: 6px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 4px 4px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 3.5px 4px; }
        table.data tfoot td { background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: bold; padding: 5px 4px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">الكشف التفصيلي للرسوم الدراسية — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        عدد الفواتير: {{ $report['totals']['invoices_count'] }}
        — عدد الطلاب: {{ $report['totals']['students_count'] }}
        — العملة: {{ $setting->currency_symbol }}
    </div>

    <table class="summary">
        <tr>
            <td>الإجمالي قبل الخصم<br><strong class="num">{{ number_format((float)$report['totals']['subtotal'], 2) }}</strong></td>
            <td>الخصومات<br><strong class="num">{{ number_format((float)$report['totals']['discount_total'], 2) }}</strong></td>
            <td>الضريبة<br><strong class="num">{{ number_format((float)$report['totals']['tax_total'], 2) }}</strong></td>
            <td>الصافي النهائي<br><strong class="num">{{ number_format((float)$report['totals']['net_total'], 2) }}</strong></td>
            <td>المدفوع<br><strong class="num">{{ number_format((float)$report['totals']['paid_total'], 2) }}</strong></td>
            <td>المتبقي<br><strong class="num">{{ number_format((float)$report['totals']['remaining_balance'], 2) }}</strong></td>
        </tr>
    </table>

    @php $colCount = 10 + count($report['fee_columns']); @endphp

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الفاتورة</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                @foreach($report['fee_columns'] as $col)
                    <th>{{ $col['name'] }}</th>
                @endforeach
                <th>قبل الخصم</th>
                <th>الخصم</th>
                <th>الضريبة</th>
                <th>الصافي</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td class="num">{{ $row['invoice_number'] }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    @foreach($report['fee_columns'] as $col)
                        <td class="num">{{ ($row['fee_breakdown'][$col['key']] ?? 0) > 0 ? number_format((float)$row['fee_breakdown'][$col['key']], 2) : '—' }}</td>
                    @endforeach
                    <td class="num">{{ number_format((float)$row['subtotal'], 2) }}</td>
                    <td class="num">{{ $row['discount_total'] > 0 ? number_format((float)$row['discount_total'], 2) : '—' }}</td>
                    <td class="num">{{ $row['tax_total'] > 0 ? number_format((float)$row['tax_total'], 2) : '—' }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['net_total'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$row['paid_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['remaining_balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $colCount }}" style="text-align:center; padding: 14px;">لا توجد فواتير مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['rows']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام</td>
                    @foreach($report['fee_columns'] as $col)
                        <td class="num">{{ number_format((float)($report['totals']['fee_totals'][$col['key']] ?? 0), 2) }}</td>
                    @endforeach
                    <td class="num">{{ number_format((float)$report['totals']['subtotal'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['discount_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['tax_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['net_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['paid_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['remaining_balance'], 2) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
