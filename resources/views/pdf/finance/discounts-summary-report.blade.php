<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف التخفيضات مختصر</title>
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
    <div class="title">كشف التخفيضات مختصر — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ ($fromDate ?: 'الكل') }} إلى {{ ($toDate ?: 'الكل') }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>إجمالي الرسوم قبل الخصم<br><strong>{{ number_format((float)($t['gross_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>مبالغ مقطوعة<br><strong>{{ number_format((float)($t['fixed_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>تخفيضات نسب<br><strong>{{ number_format((float)($t['percentage_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي التخفيضات<br><strong>{{ number_format((float)($t['total_discounts'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $t['effective_percent'] ?? 0 }}%)</td>
            <td>الصافي بعد الخصم<br><strong>{{ number_format((float)($t['net_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: الملخص حسب الصف الدراسي</div>
    <table class="data">
        <thead>
            <tr>
                <th>الصف الدراسي</th>
                <th>عدد الطلاب</th>
                <th>عدد التخفيضات</th>
                <th>مبالغ مقطوعة</th>
                <th>تخفيضات نسب</th>
                <th>الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_grade'] ?? [] as $g)
                <tr>
                    <td>{{ $g['grade_name'] }}</td>
                    <td class="num">{{ $g['students_count'] }}</td>
                    <td class="num">{{ $g['discounts_count'] }}</td>
                    <td class="num">{{ number_format((float)$g['fixed_total'], 2) }} {{ $sym }}</td>
                    <td class="num">{{ number_format((float)$g['percentage_total'], 2) }} {{ $sym }}</td>
                    <td class="num"><strong>{{ number_format((float)$g['total_discounts'], 2) }} {{ $sym }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: الملخص لكل طالب</div>
    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>قبل الخصم</th>
                <th>مبالغ مقطوعة</th>
                <th>تخفيضات نسب</th>
                <th>إجمالي الخصم</th>
                <th>النسبة الفعلية</th>
                <th>الصافي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] ?? [] as $s)
                <tr>
                    <td>{{ $s['student_name'] }}</td>
                    <td>{{ $s['grade_name'] }} / {{ $s['division_name'] }}</td>
                    <td class="num">{{ number_format((float)$s['gross_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$s['fixed_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$s['percentage_total'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$s['total_discounts'], 2) }}</strong></td>
                    <td class="num">{{ $s['effective_percent'] }}%</td>
                    <td class="num">{{ number_format((float)$s['net_total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد سجلات</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
