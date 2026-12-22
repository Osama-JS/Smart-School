<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير طلاب بدون بنود الرسوم الدراسية</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 9.5px; margin: 0; padding: 12px; }
        .title { background: #1e293b; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 13px; font-weight: bold; margin-bottom: 6px; }
        .subtitle { text-align: center; color: #475569; font-size: 9.5px; margin-bottom: 10px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #cbd5e1; padding: 6px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-weight: bold; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 5px; }
        .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .badge-no-inv { background: #fee2e2; color: #b91c1c; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-missing { background: #fef3c7; color: #92400e; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف الطلاب بدون بنود الرسوم الدراسية — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        البند المفحوص: {{ $report['totals']['target_fee_type_name'] ?? 'أي بند رسوم' }}
        — إجمالي الطلاب المقيدين: {{ $report['totals']['total_enrolled'] }}
        — بدون البند: {{ $report['totals']['students_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>إجمالي الطلاب المقيدين<br><strong class="num">{{ $report['totals']['total_enrolled'] }}</strong></td>
            <td>بدون البند / الرسوم<br><strong class="num">{{ $report['totals']['students_count'] }}</strong></td>
            <td>بدون أي فاتورة<br><strong class="num">{{ $report['totals']['no_invoice_count'] }}</strong></td>
            <td>فاتورة بدون البند<br><strong class="num">{{ $report['totals']['missing_item_count'] }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>الرقم الأكاديمي</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th>النقل</th>
                <th>رقم الفاتورة</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td class="num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} {{ $row['parent_phone'] ? '— ' . $row['parent_phone'] : '' }}</td>
                    <td>{{ $row['transport_subscription'] ? 'مشترك' : 'لا' }}</td>
                    <td class="num">{{ $row['invoice_number'] ?: '—' }}</td>
                    <td>
                        @if($row['missing_reason'] === 'no_invoice')
                            <span class="badge-no-inv">بدون أي فاتورة</span>
                        @else
                            <span class="badge-missing">فاتورة بدون البند</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center; padding: 14px;">ممتاز! جميع الطلاب المقيدين لديهم بنود الرسوم المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
