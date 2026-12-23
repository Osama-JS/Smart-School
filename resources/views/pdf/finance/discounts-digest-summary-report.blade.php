<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>خلاصة التخفيضات مختصر</title>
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
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
        $stLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];
    @endphp
    <div class="title">خلاصة التخفيضات مختصر — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ ($fromDate ?: 'الكل') }} إلى {{ ($toDate ?: 'الكل') }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>إجمالي الفواتير قبل الخصم<br><strong>{{ number_format((float)($t['branch_gross_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المعتمد<br><strong>{{ number_format((float)($t['approved_total'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $t['discount_of_gross_percent'] ?? 0 }}%)</td>
            <td>نسبة تغطية الطلاب<br><strong>{{ $t['discounted_students_count'] ?? 0 }} / {{ $t['billed_students_count'] ?? 0 }}</strong> ({{ $t['coverage_percent'] ?? 0 }}%)</td>
            <td>المعلق<br><strong>{{ number_format((float)($t['pending_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: الخلاصة حسب تصنيف الخصم</div>
    <table class="data">
        <thead>
            <tr>
                <th>التصنيف</th>
                <th>الطلاب</th>
                <th>العدد</th>
                <th>مبالغ مقطوعة</th>
                <th>تخفيضات نسب</th>
                <th>إجمالي المعتمد</th>
                <th>المعلق</th>
                <th>الحصة %</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_kind'] ?? [] as $k)
                <tr>
                    <td>{{ $k['kind_label'] }}</td>
                    <td class="num">{{ $k['students_count'] }}</td>
                    <td class="num">{{ $k['discounts_count'] }}</td>
                    <td class="num">{{ number_format((float)$k['fixed_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$k['percentage_amount'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$k['approved_amount'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$k['pending_amount'], 2) }}</td>
                    <td class="num">{{ $k['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: الخلاصة حسب الحالة والنوع</div>
    <table class="data">
        <thead>
            <tr>
                <th>الحالة</th>
                <th>عدد المقطوع</th>
                <th>مبلغ المقطوع</th>
                <th>عدد النسبي</th>
                <th>مبلغ النسبي</th>
                <th>إجمالي العدد</th>
                <th>الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['by_status_type'] ?? [] as $s)
                <tr>
                    <td>{{ $stLabels[$s['status']] ?? $s['status'] }}</td>
                    <td class="num">{{ $s['fixed_count'] }}</td>
                    <td class="num">{{ number_format((float)$s['fixed_amount'], 2) }}</td>
                    <td class="num">{{ $s['percentage_count'] }}</td>
                    <td class="num">{{ number_format((float)$s['percentage_amount'], 2) }}</td>
                    <td class="num">{{ $s['total_count'] }}</td>
                    <td class="num"><strong>{{ number_format((float)$s['total_amount'], 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
