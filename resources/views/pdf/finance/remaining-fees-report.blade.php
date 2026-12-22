<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير المتبقي من الرسوم</title>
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
        .badge-blocked { background: #fee2e2; color: #b91c1c; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-overdue { background: #fef3c7; color: #92400e; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-ok { background: #f1f5f9; color: #475569; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; }
        .footer { margin-top: 16px; text-align: center; font-size: 9.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف المتبقي من الرسوم الدراسية — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        @if(!empty($overdueOnly))
            نطاق الكشف: الطلاب ذوو الأقساط المتأخرة فقط
        @else
            نطاق الكشف: جميع الطلاب ذوي الأرصدة المتبقية
        @endif
        — عدد الطلاب: {{ $report['totals']['students_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>إجمالي المستحق ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</strong></td>
            <td>إجمالي المدفوع ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</strong></td>
            <td>إجمالي المتبقي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</strong></td>
            <td>المتأخر منها<br><strong class="num">{{ number_format((float)$report['totals']['total_overdue'], 2) }}</strong></td>
            <td>غير مستحق بعد<br><strong class="num">{{ number_format((float)$report['totals']['upcoming_amount'], 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th>المستحق</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>المتأخر</th>
                <th>غير مستحق</th>
                <th>أقرب استحقاق</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} {{ $row['parent_phone'] ? '— ' . $row['parent_phone'] : '' }}</td>
                    <td class="num">{{ number_format((float)$row['total_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['total_paid'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['total_remaining'], 2) }}</strong></td>
                    <td class="num">{{ $row['overdue_amount'] > 0 ? number_format((float)$row['overdue_amount'], 2) : '—' }}</td>
                    <td class="num">{{ $row['upcoming_amount'] > 0 ? number_format((float)$row['upcoming_amount'], 2) : '—' }}</td>
                    <td class="num">{{ $row['next_due_date'] ?: '—' }}</td>
                    <td>
                        @if($row['is_result_blocked'])
                            <span class="badge-blocked">محجوب</span>
                        @elseif($row['overdue_amount'] > 0)
                            <span class="badge-overdue">متأخر ({{ $row['max_days_overdue'] }} يوم)</span>
                        @else
                            <span class="badge-ok">غير متأخر</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center; padding: 14px;">ممتاز! لا توجد مبالغ متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_overdue'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['upcoming_amount'], 2) }}</td>
                    <td colspan="2">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
