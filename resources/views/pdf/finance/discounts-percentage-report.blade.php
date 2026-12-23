<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف تفصيلي بالتخفيضات حسب النسب</title>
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
        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];
    @endphp
    <div class="title">كشف تفصيلي بالتخفيضات حسب النسب — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>الفترة:</strong> {{ ($fromDate ?: 'الكل') }} إلى {{ ($toDate ?: 'الكل') }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>إجمالي المعتمد<br><strong>{{ number_format((float)($t['approved_amount'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $t['approved_count'] ?? 0 }})</td>
            <td>إجمالي السجلات<br><strong>{{ $t['total_count'] ?? 0 }}</strong></td>
            <td>عدد الطلاب<br><strong>{{ $t['students_count'] ?? 0 }}</strong></td>
            <td>متوسط النسبة<br><strong>{{ $t['avg_percent'] ?? 0 }}%</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: توزيع شرائح النسب</div>
    <table class="data">
        <thead>
            <tr>
                <th>الشريحة (%)</th>
                <th>العدد</th>
                <th>المعتمد</th>
                <th>الطلاب</th>
                <th>مبلغ المعتمد</th>
                <th>النسبة من المعتمد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['tiers'] ?? [] as $tier)
                <tr>
                    <td class="num"><strong>{{ $tier['percent'] }}%</strong></td>
                    <td class="num">{{ $tier['count'] }}</td>
                    <td class="num">{{ $tier['approved_count'] }}</td>
                    <td class="num">{{ $tier['students_count'] }}</td>
                    <td class="num">{{ number_format((float)$tier['approved_amount'], 2) }} {{ $sym }}</td>
                    <td class="num">{{ $tier['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: التفاصيل حسب الطالب</div>
    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>الفاتورة</th>
                <th>الوعاء الخاضع</th>
                <th>النسبة</th>
                <th>مبلغ الخصم</th>
                <th>الصافي</th>
                <th>القاعدة</th>
                <th>الحالة</th>
                <th>التاريخ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num">{{ $row['invoice_number'] }}</td>
                    <td class="num">{{ number_format((float)$row['base_amount'], 2) }}</td>
                    <td class="num"><strong>{{ $row['percent'] }}%</strong></td>
                    <td class="num">{{ number_format((float)$row['calculated_amount'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['invoice_net_total'], 2) }}</td>
                    <td>{{ $row['rule_name'] }}</td>
                    <td>{{ $statusLabels[$row['status']] ?? $row['status'] }}</td>
                    <td class="num">{{ $row['date'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;">لا توجد تخفيضات نسب</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
