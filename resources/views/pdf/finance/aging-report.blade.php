<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير أعمار الديون والمتأخرات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: #dc2626; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #fef2f2; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .footer { margin-top: 18px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">تقرير أعمار الديون والمتأخرات — {{ $design['branch_name'] ?? '' }}</div>

    <table class="summary">
        <tr>
            <td>0 - 30 يوم<br><strong>{{ number_format((float)$report['totals']['bucket_0_30'], 2) }}</strong></td>
            <td>31 - 60 يوم<br><strong>{{ number_format((float)$report['totals']['bucket_31_60'], 2) }}</strong></td>
            <td>61 - 90 يوم<br><strong>{{ number_format((float)$report['totals']['bucket_61_90'], 2) }}</strong></td>
            <td>+90 يوم<br><strong>{{ number_format((float)$report['totals']['bucket_over_90'], 2) }}</strong></td>
            <td>الإجمالي ({{ $setting->currency_symbol }})<br><strong>{{ number_format((float)$report['totals']['total_overdue'], 2) }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف</th>
                <th>0-30 يوم</th>
                <th>31-60 يوم</th>
                <th>61-90 يوم</th>
                <th>+90 يوم</th>
                <th>إجمالي المتأخرات</th>
                <th>أقصى تأخير (يوم)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $row)
                <tr>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }}</td>
                    <td>{{ number_format((float)$row['bucket_0_30'], 2) }}</td>
                    <td>{{ number_format((float)$row['bucket_31_60'], 2) }}</td>
                    <td>{{ number_format((float)$row['bucket_61_90'], 2) }}</td>
                    <td>{{ number_format((float)$row['bucket_over_90'], 2) }}</td>
                    <td><strong>{{ number_format((float)$row['total_overdue'], 2) }}</strong></td>
                    <td>{{ $row['max_days_overdue'] }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد متأخرات مالية حالياً</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
