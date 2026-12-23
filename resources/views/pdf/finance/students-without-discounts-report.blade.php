<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>الطلاب الذين ليس لديهم تخفيضات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#334155' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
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
    <div class="title">كشف الطلاب الذين ليس لديهم تخفيضات — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>استبعاد المعلقين:</strong> {{ !empty($excludePending) ? 'نعم' : 'لا' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>الطلاب بدون تخفيض<br><strong>{{ $t['without_discounts_count'] ?? 0 }} / {{ $t['total_billed_students'] ?? 0 }}</strong> ({{ $t['without_discounts_percent'] ?? 0 }}%)</td>
            <td>لديهم طلب معلق فقط<br><strong>{{ $t['pending_only_count'] ?? 0 }}</strong></td>
            <td>إجمالي الرسوم<br><strong>{{ number_format((float)($t['gross_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المدفوع<br><strong>{{ number_format((float)($t['paid_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المتبقي<br><strong>{{ number_format((float)($t['remaining_total'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر</th>
                <th>الجوال</th>
                <th>الفواتير</th>
                <th>الإجمالي</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>طلب معلق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }}</td>
                    <td class="num">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="num">{{ $row['invoice_numbers'] }}</td>
                    <td class="num">{{ number_format((float)$row['gross_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$row['paid_total'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['remaining_balance'], 2) }}</strong></td>
                    <td>{{ $row['has_pending_discount'] ? 'نعم' : 'لا' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;">جميع الطلاب المفوترين لديهم تخفيضات معتمدة</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
