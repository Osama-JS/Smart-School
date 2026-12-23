<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف فوارق تخفيضات النسب</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#b45309' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-size: 9.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4.5px 6px; font-size: 9.5px; }
        .num { text-align: left; direction: ltr; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $t = $report['totals'] ?? []; @endphp
    <div class="title">كشف فوارق تخفيضات النسب (تقرير رقابي) — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ ($fromDate ?: 'الكل') }} إلى {{ ($toDate ?: 'الكل') }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>السجلات المفحوصة<br><strong>{{ $t['checked_count'] ?? 0 }}</strong></td>
            <td>حالات الفوارق<br><strong>{{ $t['variances_count'] ?? 0 }}</strong></td>
            <td>اختلاف نسبة عن القاعدة<br><strong>{{ $t['rate_mismatch_count'] ?? 0 }}</strong></td>
            <td>مقيّد بسقف<br><strong>{{ $t['cap_count'] ?? 0 }}</strong></td>
            <td>صافي الفارق<br><strong>{{ number_format((float)($t['net_variance'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الفاتورة</th>
                <th>القاعدة</th>
                <th>الوعاء الخاضع</th>
                <th>النسبة المطبّقة / القياسية</th>
                <th>المتوقع</th>
                <th>الفعلي</th>
                <th>الفارق</th>
                <th>التصنيف</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td>{{ $row['student_name'] }}</td>
                    <td class="num">{{ $row['invoice_number'] }}</td>
                    <td>{{ $row['rule_name'] }}</td>
                    <td class="num">{{ number_format((float)$row['base_amount'], 2) }}</td>
                    <td class="num">{{ $row['applied_rate'] }}% / {{ $row['rule_rate'] !== null ? $row['rule_rate'] . '%' : '—' }}</td>
                    <td class="num">{{ number_format((float)$row['expected_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['actual_amount'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['variance_amount'], 2) }}</strong></td>
                    <td>{{ $row['variance_label'] }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;">لا توجد فوارق مسجلة — جميع تخفيضات النسب مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
