<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف الطلاب الذين لم يدفعوا نهائياً</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 14px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .subtitle { text-align: center; color: #475569; font-size: 10px; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .num { font-variant-numeric: tabular-nums; }
        .badge-blocked { background: #fee2e2; color: #b91c1c; padding: 2px 6px; border-radius: 4px; font-size: 9px; font-weight: bold; }
        .badge-overdue { background: #fef3c7; color: #92400e; padding: 2px 6px; border-radius: 4px; font-size: 9px; font-weight: bold; }
        .badge-ok { background: #f1f5f9; color: #475569; padding: 2px 6px; border-radius: 4px; font-size: 9px; }
        .footer { margin-top: 18px; text-align: center; font-size: 9.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف الطلاب الذين لم يدفعوا نهائياً — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        @if(!empty($overdueOnly))
            نطاق الكشف: الطلاب الذين لم يسددوا أي مبلغ ولديهم أقساط متأخرة فقط
        @else
            نطاق الكشف: جميع الطلاب ذوي الفواتير المستحقة ولم يُسجّل لهم أي سداد
        @endif
    </div>

    <table class="summary">
        <tr>
            <td>عدد الطلاب<br><strong class="num">{{ $report['totals']['students_count'] }}</strong></td>
            <td>إجمالي المستحق ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</strong></td>
            <td>إجمالي المتأخر ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_overdue'], 2) }}</strong></td>
            <td>المحجوبون مالياً<br><strong class="num">{{ $report['totals']['blocked_count'] }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>الرقم الأكاديمي</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر</th>
                <th>جوال ولي الأمر</th>
                <th>الفواتير</th>
                <th>إجمالي المستحق</th>
                <th>المتأخر</th>
                <th>أقرب استحقاق</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td class="num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }}</td>
                    <td class="num">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="num">{{ $row['invoices_count'] }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['total_billed'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$row['total_overdue'], 2) }}</td>
                    <td class="num">{{ $row['next_due_date'] ?: '—' }}</td>
                    <td>
                        @if($row['is_result_blocked'])
                            <span class="badge-blocked">محجوب</span>
                        @elseif($row['total_overdue'] > 0)
                            <span class="badge-overdue">متأخر ({{ $row['max_days_overdue'] }} يوم)</span>
                        @else
                            <span class="badge-ok">غير متأخر</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center; padding: 14px;">لا يوجد طلاب لم يدفعوا نهائياً ضمن المعايير المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
