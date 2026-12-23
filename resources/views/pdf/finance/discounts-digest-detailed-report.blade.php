<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>خلاصة التخفيضات تفصيلي</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        .sec { font-weight: bold; margin: 10px 0 4px; font-size: 11.5px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-size: 9.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4.5px 6px; font-size: 9.5px; }
        .num { text-align: left; direction: ltr; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $t = $report['totals'] ?? []; @endphp
    <div class="title">خلاصة التخفيضات تفصيلي — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ ($fromDate ?: 'الكل') }} إلى {{ ($toDate ?: 'الكل') }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>الفواتير قبل الخصم<br><strong>{{ number_format((float)($t['gross_billed'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>مقطوع معتمد<br><strong>{{ number_format((float)($t['fixed_approved'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>نسب معتمدة<br><strong>{{ number_format((float)($t['percentage_approved'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المعتمد<br><strong>{{ number_format((float)($t['approved_total'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $t['effective_percent'] ?? 0 }}%)</td>
            <td>الصافي بعد الخصم<br><strong>{{ number_format((float)($t['net_after_discounts'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: التفصيل حسب الصف والشعبة</div>
    <table class="data">
        <thead>
            <tr>
                <th>الصف / الشعبة</th>
                <th>المفوترون</th>
                <th>الحاصلون على تخفيض</th>
                <th>التغطية %</th>
                <th>قبل الخصم</th>
                <th>مقطوع</th>
                <th>نسب</th>
                <th>إجمالي المعتمد</th>
                <th>الصافي</th>
                <th>نسبة الخصم</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_division'] ?? [] as $row)
                <tr>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num">{{ $row['billed_students_count'] }}</td>
                    <td class="num">{{ $row['discounted_students_count'] }}</td>
                    <td class="num">{{ $row['coverage_percent'] }}%</td>
                    <td class="num">{{ number_format((float)$row['gross_billed'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['fixed_approved'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['percentage_approved'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['approved_total'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$row['net_after_discounts'], 2) }}</td>
                    <td class="num">{{ $row['effective_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: توزيع القواعد على الصفوف</div>
    <table class="data">
        <thead>
            <tr>
                <th>قاعدة / بند الخصم</th>
                <th>الصف</th>
                <th>الطلاب</th>
                <th>العدد</th>
                <th>المعتمد</th>
                <th>المعلق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_rule_grade'] ?? [] as $rg)
                <tr>
                    <td>{{ $rg['rule_name'] }}</td>
                    <td>{{ $rg['grade_name'] }}</td>
                    <td class="num">{{ $rg['students_count'] }}</td>
                    <td class="num">{{ $rg['discounts_count'] }}</td>
                    <td class="num"><strong>{{ number_format((float)$rg['approved_amount'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$rg['pending_amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
