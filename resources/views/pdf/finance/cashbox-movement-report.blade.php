<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير حركة الصندوق</title>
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
        .badge-posted { background: #dcfce7; color: #166534; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-draft { background: #fef3c7; color: #92400e; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .footer { margin-top: 16px; text-align: center; font-size: 9.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">تقرير حركة الصندوق — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        الفترة: {{ $fromDate ?: 'من البداية' }} إلى {{ $toDate ?: 'حتى تاريخه' }}
        — سندات مرحّلة: {{ $report['totals']['posted_count'] }}
        — مسودات غير مرحّلة: {{ $report['totals']['draft_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>الرصيد الافتتاحي<br><strong class="num">{{ number_format((float)$report['totals']['opening_balance'], 2) }}</strong></td>
            <td>إجمالي الوارد (قبض)<br><strong class="num">{{ number_format((float)$report['totals']['total_inflow'], 2) }}</strong></td>
            <td>إجمالي المنصرف (استرداد)<br><strong class="num">{{ number_format((float)$report['totals']['total_outflow'], 2) }}</strong></td>
            <td>صافي الحركة<br><strong class="num">{{ number_format((float)$report['totals']['net_movement'], 2) }}</strong></td>
            <td>الرصيد الختامي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['closing_balance'], 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>التاريخ</th>
                <th>الطالب</th>
                <th>طريقة الدفع</th>
                <th>الحالة</th>
                <th>دفعة الإقفال</th>
                <th>الوارد</th>
                <th>المنصرف</th>
                <th>الرصيد التراكمي</th>
                <th>المحصّل</th>
            </tr>
        </thead>
        <tbody>
            <tr style="background:#f8fafc;">
                <td colspan="8"><strong>الرصيد الافتتاحي قبل الفترة</strong></td>
                <td class="num"><strong>{{ number_format((float)$report['totals']['opening_balance'], 2) }}</strong></td>
                <td>—</td>
            </tr>
            @forelse($report['rows'] as $row)
                <tr>
                    <td class="num">{{ $row['receipt_number'] }}</td>
                    <td class="num">{{ $row['payment_date'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['payment_method'] }}</td>
                    <td>
                        @if($row['status'] === 'posted')
                            <span class="badge-posted">مرحّل</span>
                        @else
                            <span class="badge-draft">مسودة</span>
                        @endif
                    </td>
                    <td class="num">{{ $row['posting_batch_number'] ?: '—' }}</td>
                    <td class="num">{{ $row['inflow'] > 0 ? number_format((float)$row['inflow'], 2) : '—' }}</td>
                    <td class="num">{{ $row['outflow'] > 0 ? number_format((float)$row['outflow'], 2) : '—' }}</td>
                    <td class="num">{{ $row['running_balance'] !== null ? number_format((float)$row['running_balance'], 2) : 'مسودة' }}</td>
                    <td>{{ $row['collector_name'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center; padding: 14px;">لا توجد حركات صندوق في الفترة المحددة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">الإجمالي العام / الرصيد الختامي (للسندات المرحّلة)</td>
                <td class="num">{{ number_format((float)$report['totals']['total_inflow'], 2) }}</td>
                <td class="num">{{ number_format((float)$report['totals']['total_outflow'], 2) }}</td>
                <td class="num">{{ number_format((float)$report['totals']['closing_balance'], 2) }}</td>
                <td>—</td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
