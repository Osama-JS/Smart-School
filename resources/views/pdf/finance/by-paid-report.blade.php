<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف الطلاب حسب المدفوع</title>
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
        .badge-full { background: #dcfce7; color: #166534; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-partial { background: #fef3c7; color: #92400e; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .badge-none { background: #fee2e2; color: #b91c1c; padding: 2px 5px; border-radius: 3px; font-size: 8.5px; font-weight: bold; }
        .footer { margin-top: 16px; text-align: center; font-size: 9.5px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف الطلاب حسب المبلغ المدفوع — {{ $design['branch_name'] ?? '' }}</div>
    <div class="subtitle">
        عدد الطلاب: {{ $report['totals']['students_count'] }}
        — سداد كامل: {{ $report['totals']['full_count'] }}
        — سداد جزئي: {{ $report['totals']['partial_count'] }}
        — لم يدفع: {{ $report['totals']['none_count'] }}
    </div>

    <table class="summary">
        <tr>
            <td>إجمالي المستحق ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</strong></td>
            <td>إجمالي المدفوع ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</strong></td>
            <td>إجمالي المتبقي ({{ $setting->currency_symbol }})<br><strong class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</strong></td>
            <td>نسبة التحصيل<br><strong class="num">{{ number_format((float)$report['totals']['collection_rate'], 1) }}%</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>الرقم</th>
                <th>الصف / الشعبة</th>
                <th>المستحق</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>النسبة</th>
                <th>الحالة</th>
                <th>السندات</th>
                <th>آخر سداد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="num">{{ $idx + 1 }}</td>
                    <td><strong>{{ $row['student_name'] }}</strong></td>
                    <td class="num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num">{{ number_format((float)$row['total_billed'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['total_paid'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$row['total_remaining'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['paid_percent'], 1) }}%</td>
                    <td>
                        @if($row['payment_status'] === 'full')
                            <span class="badge-full">سداد كامل</span>
                        @elseif($row['payment_status'] === 'partial')
                            <span class="badge-partial">سداد جزئي</span>
                        @else
                            <span class="badge-none">لم يدفع</span>
                        @endif
                    </td>
                    <td class="num">{{ $row['payments_count'] }}</td>
                    <td class="num">{{ $row['last_payment_date'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center; padding: 14px;">لا توجد بيانات مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_paid'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['total_remaining'], 2) }}</td>
                    <td class="num">{{ number_format((float)$report['totals']['collection_rate'], 1) }}%</td>
                    <td colspan="3">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
