<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير الرسوم حسب البند</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 8px; }
        .subtitle { text-align: center; color: #475569; font-size: 10px; margin-bottom: 12px; }
        h4 { margin: 12px 0 6px; font-size: 11px; color: #0f172a; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 6px; }
        table.data tfoot td { background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: bold; padding: 6px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف الرسوم حسب البند — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        البند المحدد: {{ $selectedFeeTypeName ?: 'جميع البنود' }}
        — عدد البنود: {{ $report['totals']['fee_types_count'] }}
        — عدد السجلات: {{ $report['totals']['items_count'] }}
        — عدد الطلاب: {{ $report['totals']['students_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>الإجمالي قبل الخصم<br><strong class="num">{{ number_format((float)$report['totals']['gross_total'], 2) }}</strong></td>
            <td>إجمالي الخصومات<br><strong class="num">{{ number_format((float)$report['totals']['discount_total'], 2) }}</strong></td>
            <td>إجمالي الضريبة<br><strong class="num">{{ number_format((float)$report['totals']['tax_total'], 2) }}</strong></td>
            <td>الصافي النهائي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['net_total'], 2) }}</strong></td>
        </tr>
    </table>

    <h4>ملخص حسب بند الرسم</h4>
    <table class="data">
        <thead>
            <tr>
                <th>البند</th>
                <th>الطلاب</th>
                <th>عدد السجلات</th>
                <th>قبل الخصم</th>
                <th>الخصم</th>
                <th>الضريبة</th>
                <th>الصافي</th>
                <th>النسبة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['summary'] as $row)
                <tr>
                    <td><strong>{{ $row['fee_type_name'] }}</strong></td>
                    <td class="num">{{ $row['students_count'] }}</td>
                    <td class="num">{{ $row['items_count'] }}</td>
                    <td class="num">{{ number_format((float)$row['gross_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['discount_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['tax_total'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['net_total'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$row['share_percent'], 1) }}%</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center; padding: 12px;">لا توجد بنود مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <h4>تفاصيل الطلاب والبنود</h4>
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>البند</th>
                <th>رقم الفاتورة</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>الكمية</th>
                <th>قبل الخصم</th>
                <th>الخصم</th>
                <th>الضريبة</th>
                <th>الصافي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['details'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td>{{ $row['fee_type_name'] }}</td>
                    <td class="num">{{ $row['invoice_number'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num">{{ number_format((float)$row['quantity'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['gross_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['discount_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['tax_amount'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['line_total'], 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center; padding: 12px;">لا توجد تفاصيل</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['details']))
            <tfoot>
                <tr>
                    <td colspan="6">الإجمالي العام</td>
                    <td class="num">{{ number_format((float)$report['totals']['gross_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['discount_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['tax_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['net_total'], 2) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
