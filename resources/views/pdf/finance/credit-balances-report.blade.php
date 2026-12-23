<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف الأرصدة الدائنة والفوائض للطلاب</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .totals td { background: #f8fafc; font-weight: bold; border-top: 2px solid #94a3b8; }
        .num { text-align: left; direction: ltr; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $t = $report['totals']; @endphp
    <div class="title">كشف الأرصدة الدائنة والفوائض للطلاب — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>عدد الطلاب:</strong> {{ $t['students_count'] }}</td>
            <td><strong>إجمالي الفوائض الدائنة:</strong> {{ number_format((float)$t['total_credit_balance'], 2) }} {{ $sym }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d') }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر</th>
                <th>الهاتف</th>
                <th>تاريخ آخر حركة</th>
                <th>آخر بيان</th>
                <th>مبلغ الفائض الدائن</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }}</td>
                    <td>{{ $row['parent_phone'] ?: '—' }}</td>
                    <td>{{ $row['last_entry_date'] }}</td>
                    <td>{{ $row['last_description'] }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['credit_amount'], 2) }} {{ $sym }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center; padding: 14px;">لا توجد أرصدة دائنة للطلاب حالياً</td></tr>
            @endforelse
            @if(!empty($report['students']))
                <tr class="totals">
                    <td colspan="7">إجمالي الأرصدة الدائنة المستحقة للطلاب</td>
                    <td class="num">{{ number_format((float)$t['total_credit_balance'], 2) }} {{ $sym }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
