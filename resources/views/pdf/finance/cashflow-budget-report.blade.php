<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير موازنة التدفقات النقدية الشهرية</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 9.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 9.5px; }
        .totals td { background: #f8fafc; font-weight: bold; border-top: 2px solid #94a3b8; }
        .num { text-align: left; direction: ltr; }
        .pos { color: #047857; }
        .neg { color: #be123c; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $t = $report['totals']; @endphp
    <div class="title">تقرير موازنة التدفقات النقدية الشهرية — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>المتوقع تحصيله (الأقساط)<br><strong>{{ number_format((float)$t['expected_total'], 2) }} {{ $sym }}</strong></td>
            <td>المحصّل الفعلي<br><strong>{{ number_format((float)$t['receipts_total'], 2) }} {{ $sym }}</strong></td>
            <td>الاستردادات<br><strong>{{ number_format((float)$t['refunds_total'], 2) }} {{ $sym }}</strong></td>
            <td>صافي التدفق الفعلي<br><strong>{{ number_format((float)$t['actual_net_total'], 2) }} {{ $sym }}</strong></td>
            <td>الفجوة<br><strong class="{{ $t['variance_total'] >= 0 ? 'pos' : 'neg' }}">{{ number_format((float)$t['variance_total'], 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>الشهر</th>
                <th>الأقساط</th>
                <th>المتوقع</th>
                <th>السندات</th>
                <th>المحصّل</th>
                <th>الاستردادات</th>
                <th>صافي الفعلي</th>
                <th>الفجوة الشهرية</th>
                <th>نسبة التحقيق</th>
                <th>المتوقع التراكمي</th>
                <th>الفعلي التراكمي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['months'] as $row)
                <tr>
                    <td>{{ $row['month'] }}</td>
                    <td>{{ $row['installments_count'] }}</td>
                    <td class="num">{{ number_format((float)$row['expected_amount'], 2) }}</td>
                    <td>{{ $row['receipts_count'] }}</td>
                    <td class="num">{{ number_format((float)$row['receipts_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['refunds_amount'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['actual_net'], 2) }}</strong></td>
                    <td class="num {{ $row['variance'] >= 0 ? 'pos' : 'neg' }}">{{ number_format((float)$row['variance'], 2) }}</td>
                    <td class="num">{{ $row['achievement_rate'] }}%</td>
                    <td class="num">{{ number_format((float)$row['cumulative_expected'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['cumulative_actual'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center;">لا توجد بيانات شهرية</td></tr>
            @endforelse
            <tr class="totals">
                <td colspan="2">الإجمالي</td>
                <td class="num">{{ number_format((float)$t['expected_total'], 2) }}</td>
                <td>—</td>
                <td class="num">{{ number_format((float)$t['receipts_total'], 2) }}</td>
                <td class="num">{{ number_format((float)$t['refunds_total'], 2) }}</td>
                <td class="num">{{ number_format((float)$t['actual_net_total'], 2) }}</td>
                <td class="num {{ $t['variance_total'] >= 0 ? 'pos' : 'neg' }}">{{ number_format((float)$t['variance_total'], 2) }}</td>
                <td class="num">{{ $t['achievement_rate'] }}%</td>
                <td colspan="2">—</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
