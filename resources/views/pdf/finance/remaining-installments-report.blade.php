<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف المتبقي من الرسوم - أقساط</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9.5px; margin: 0; padding: 12px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 6px; }
        .subtitle { text-align: center; color: #475569; font-size: 9.5px; margin-bottom: 10px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #cbd5e1; padding: 6px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 5px; }
        table.data tfoot td { background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: bold; padding: 5px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .badge-overdue { background: #fee2e2; color: #b91c1c; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-partial { background: #fef3c7; color: #92400e; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-ok { background: #f1f5f9; color: #475569; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف المتبقي من الرسوم الدراسية (تفصيلي أقساط) — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        @if(!empty($overdueOnly))
            نطاق الكشف: الأقساط المتأخرة فقط
        @else
            نطاق الكشف: جميع الأقساط المفتوحة غير المسددة بالكامل
        @endif
        — عدد الأقساط: {{ $report['totals']['installments_count'] }}
        — عدد الطلاب: {{ $report['totals']['students_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>عدد الأقساط المفتوحة<br><strong class="num">{{ $report['totals']['installments_count'] }}</strong></td>
            <td>الأقساط المتأخرة<br><strong class="num">{{ $report['totals']['overdue_count'] }}</strong></td>
            <td>إجمالي قيمة الأقساط ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_amount'], 2) }}</strong></td>
            <td>إجمالي المدفوع منها<br><strong class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</strong></td>
            <td>إجمالي المتبقي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الفاتورة</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th>القسط</th>
                <th>الاستحقاق</th>
                <th>القيمة</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td class="num">{{ $row['invoice_number'] }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} {{ $row['parent_phone'] ? '— ' . $row['parent_phone'] : '' }}</td>
                    <td>{{ $row['title'] }}</td>
                    <td class="num">{{ $row['due_date'] ?: '—' }}</td>
                    <td class="num">{{ number_format((float)$row['amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['paid_amount'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['remaining_amount'], 2) }}</strong></td>
                    <td>
                        @if($row['is_overdue'])
                            <span class="badge-overdue">متأخر ({{ $row['days_overdue'] }} يوم)</span>
                        @elseif($row['status'] === 'partial')
                            <span class="badge-partial">جزئي</span>
                        @else
                            <span class="badge-ok">قادم</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center; padding: 14px;">لا توجد أقساط متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['rows']))
            <tfoot>
                <tr>
                    <td colspan="7">الإجمالي العام</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</td>
                    <td>—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
