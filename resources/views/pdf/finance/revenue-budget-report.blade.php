<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير موازنة الإيرادات (المخطط مقابل الفعلي)</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; font-size: 10px; }
        .totals td { background: #f8fafc; font-weight: bold; border-top: 2px solid #94a3b8; }
        .num { text-align: left; direction: ltr; }
        .pos { color: #047857; }
        .neg { color: #be123c; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $t = $report['totals']; @endphp
    <div class="title">تقرير موازنة الإيرادات (المخطط مقابل الفعلي) — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>المستهدف (الموازنة)<br><strong>{{ number_format((float)$t['target_total'], 2) }} {{ $sym }}</strong></td>
            <td>المفوتر فعلياً<br><strong>{{ number_format((float)$t['billed_total'], 2) }} {{ $sym }}</strong></td>
            <td>المحصّل فعلياً<br><strong>{{ number_format((float)$t['collected_total'], 2) }} {{ $sym }}</strong></td>
            <td>الانحراف<br><strong class="{{ $t['variance_total'] >= 0 ? 'pos' : 'neg' }}">{{ number_format((float)$t['variance_total'], 2) }} {{ $sym }}</strong></td>
            <td>نسبة التحقق<br><strong>{{ $t['achievement_rate'] }}%</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>بند الرسوم</th>
                <th>الكود</th>
                <th>المستهدف (الموازنة)</th>
                <th>المفوتر فعلياً</th>
                <th>المحصّل فعلياً</th>
                <th>الانحراف</th>
                <th>نسبة التحقق</th>
                <th>ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $row)
                <tr>
                    <td>{{ $row['fee_type_name'] }}</td>
                    <td>{{ $row['fee_type_code'] ?: '—' }}</td>
                    <td class="num">{{ number_format((float)$row['target_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['billed_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['collected_amount'], 2) }}</td>
                    <td class="num {{ $row['variance_vs_target'] >= 0 ? 'pos' : 'neg' }}">{{ number_format((float)$row['variance_vs_target'], 2) }}</td>
                    <td class="num">{{ $row['achievement_rate'] }}%</td>
                    <td>{{ $row['notes'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
            <tr class="totals">
                <td colspan="2">الإجمالي العام</td>
                <td class="num">{{ number_format((float)$t['target_total'], 2) }}</td>
                <td class="num">{{ number_format((float)$t['billed_total'], 2) }}</td>
                <td class="num">{{ number_format((float)$t['collected_total'], 2) }}</td>
                <td class="num {{ $t['variance_total'] >= 0 ? 'pos' : 'neg' }}">{{ number_format((float)$t['variance_total'], 2) }}</td>
                <td class="num">{{ $t['achievement_rate'] }}%</td>
                <td>—</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
