<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير التخفيضات والخصومات</title>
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
    <div class="title">تقرير التخفيضات والخصومات — {{ $design['branch_name'] ?? '' }}</div>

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
            <td>بانتظار الاعتماد<br><strong>{{ number_format((float)($t['pending_amount'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $t['pending_count'] ?? 0 }})</td>
            <td>مرفوض / ملغى<br><strong>{{ number_format((float)($t['rejected_amount'] ?? 0), 2) }} {{ $sym }}</strong> ({{ $t['rejected_count'] ?? 0 }})</td>
            <td>عدد الطلاب المستفيدين<br><strong>{{ $t['students_count'] ?? 0 }}</strong></td>
            <td>متوسط الخصم المعتمد<br><strong>{{ number_format((float)($t['avg_approved_amount'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: ملخص التخفيضات حسب القاعدة / البند</div>
    <table class="data">
        <thead>
            <tr>
                <th>القاعدة / البند</th>
                <th>إجمالي السجلات</th>
                <th>المعتمدة</th>
                <th>مبلغ المعتمد</th>
                <th>مبلغ المعلق</th>
                <th>النسبة من المعتمد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_rule'] ?? [] as $r)
                <tr>
                    <td>{{ $r['rule_name'] }}</td>
                    <td class="num">{{ $r['count'] }}</td>
                    <td class="num">{{ $r['approved_count'] }}</td>
                    <td class="num">{{ number_format((float)$r['approved_amount'], 2) }} {{ $sym }}</td>
                    <td class="num">{{ number_format((float)$r['pending_amount'], 2) }} {{ $sym }}</td>
                    <td class="num">{{ $r['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;">لا توجد تخفيضات مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: التفاصيل الكاملة للتخفيضات</div>
    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>الفاتورة</th>
                <th>القاعدة / العنوان</th>
                <th>النوع / القيمة</th>
                <th>مبلغ الخصم</th>
                <th>الحالة</th>
                <th>السبب</th>
                <th>التاريخ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num">{{ $row['invoice_number'] }}</td>
                    <td>{{ $row['title'] ?: $row['rule_name'] }}</td>
                    <td class="num">{{ $row['value'] }} {{ $row['type'] === 'percentage' ? '%' : $sym }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['calculated_amount'], 2) }}</strong></td>
                    <td>{{ $statusLabels[$row['status']] ?? $row['status'] }}</td>
                    <td>{{ $row['reason'] ?: '—' }}</td>
                    <td class="num">{{ $row['date'] }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;">لا توجد سجلات تخفيضات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
