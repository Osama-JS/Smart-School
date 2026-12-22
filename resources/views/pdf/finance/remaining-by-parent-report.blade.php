<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير المتبقي من الرسوم حسب ولي الأمر</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9.5px; margin: 0; padding: 12px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 6px; }
        .subtitle { text-align: center; color: #475569; font-size: 9.5px; margin-bottom: 10px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #cbd5e1; padding: 6px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 5px; vertical-align: top; }
        table.data tfoot td { background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: bold; padding: 5px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .child-line { font-size: 8.5px; color: #475569; margin-top: 2px; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف المتبقي من الرسوم الدراسية حسب ولي الأمر — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        @if(!empty($overdueOnly))
            نطاق الكشف: أولياء الأمور ذوو الأقساط المتأخرة فقط
        @else
            نطاق الكشف: جميع أولياء الأمور ذوي الأرصدة المتبقية على أبنائهم
        @endif
        — عدد أولياء الأمور: {{ $report['totals']['parents_count'] }}
        — عدد الأبناء: {{ $report['totals']['children_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>أولياء الأمور<br><strong class="num">{{ $report['totals']['parents_count'] }}</strong></td>
            <td>عدد الأبناء<br><strong class="num">{{ $report['totals']['children_count'] }}</strong></td>
            <td>إجمالي المستحق ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</strong></td>
            <td>إجمالي المدفوع<br><strong class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</strong></td>
            <td>إجمالي المتبقي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</strong></td>
            <td>المتأخر منها<br><strong class="num">{{ number_format((float)$report['totals']['total_overdue'], 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>ولي الأمر / الجوال</th>
                <th>الأبناء</th>
                <th>المستحق</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>المتأخر</th>
                <th>غير مستحق</th>
                <th>أقرب استحقاق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['parents'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $row['parent_name'] }}</strong>
                        @if($row['parent_phone'])
                            <div class="child-line num">{{ $row['parent_phone'] }}</div>
                        @endif
                    </td>
                    <td>
                        @foreach($row['children'] as $c)
                            <div class="child-line">
                                • {{ $c['student_name'] }} ({{ $c['grade_name'] }}) — {{ number_format((float)$c['remaining'], 2) }}
                                @if($c['is_result_blocked']) [محجوب] @endif
                            </div>
                        @endforeach
                    </td>
                    <td class="num">{{ number_format((float)$row['total_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_paid'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['total_remaining'], 2) }}</strong></td>
                    <td class="num">{{ $row['overdue_amount'] > 0 ? number_format((float)$row['overdue_amount'], 2) : '—' }}</td>
                    <td class="num">{{ $row['upcoming_amount'] > 0 ? number_format((float)$row['upcoming_amount'], 2) : '—' }}</td>
                    <td class="num">{{ $row['next_due_date'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center; padding: 14px;">لا توجد مبالغ متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['parents']))
            <tfoot>
                <tr>
                    <td colspan="3">الإجمالي العام</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_overdue'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['upcoming_amount'], 2) }}</td>
                    <td>—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
