<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير موازنة الخصومات والمنح والكفالات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        .sec { font-weight: bold; margin: 10px 0 4px; font-size: 12px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .num { text-align: left; direction: ltr; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $s = $report['summary']; @endphp
    <div class="title">تقرير موازنة الخصومات والمنح والكفالات — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>خطة التخفيضات النشطة:</strong> {{ $s['discount_plan_name'] ?? 'غير محددة' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>إجمالي الخصومات المعتمدة<br><strong>{{ number_format((float)$s['discounts_total'], 2) }} {{ $sym }}</strong> ({{ $s['discount_percent_of_gross'] }}%)</td>
            <td>سقف خطة التخفيضات<br><strong>{{ $s['discount_plan_budget_cap'] ? number_format((float)$s['discount_plan_budget_cap'], 2) . ' ' . $sym : 'غير محدد' }}</strong></td>
            <td>سقوف الجهات المانحة<br><strong>{{ number_format((float)$s['sponsors_cap_total'], 2) }} {{ $sym }}</strong></td>
            <td>الكفالات الممنوحة<br><strong>{{ number_format((float)$s['sponsors_sponsored_total'], 2) }} {{ $sym }}</strong></td>
            <td>المحصّل من الجهات<br><strong>{{ number_format((float)$s['sponsors_paid_total'], 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: توزيع الخصومات المعتمدة حسب القاعدة</div>
    <table class="data">
        <thead>
            <tr>
                <th>قاعدة / عنوان الخصم</th>
                <th>العدد</th>
                <th>الإجمالي</th>
                <th>النسبة من الخصومات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['discounts_by_rule'] as $row)
                <tr>
                    <td>{{ $row['rule_name'] }}</td>
                    <td>{{ $row['discounts_count'] }}</td>
                    <td class="num">{{ number_format((float)$row['total_amount'], 2) }}</td>
                    <td class="num">{{ $row['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="4" style="text-align:center;">لا توجد خصومات معتمدة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: موازنة سقوف الجهات المانحة والمنح</div>
    <table class="data">
        <thead>
            <tr>
                <th>الجهة المانحة</th>
                <th>الطلاب</th>
                <th>السقف السنوي</th>
                <th>الكفالات الممنوحة</th>
                <th>المحصّل</th>
                <th>المتبقي</th>
                <th>المتاح من السقف</th>
                <th>نسبة الاستهلاك</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['sponsors'] as $sp)
                <tr>
                    <td>{{ $sp['name'] }}</td>
                    <td>{{ $sp['students_count'] }}</td>
                    <td class="num">{{ $sp['annual_budget_cap'] !== null ? number_format((float)$sp['annual_budget_cap'], 2) : 'غير محدد' }}</td>
                    <td class="num">{{ number_format((float)$sp['sponsored_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$sp['paid_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$sp['remaining_amount'], 2) }}</td>
                    <td class="num">{{ $sp['budget_remaining'] !== null ? number_format((float)$sp['budget_remaining'], 2) : '—' }}</td>
                    <td class="num">{{ $sp['utilization_percent'] !== null ? $sp['utilization_percent'] . '%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد جهات مانحة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
