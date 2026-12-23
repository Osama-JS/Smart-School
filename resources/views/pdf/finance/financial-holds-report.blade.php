<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير الحجب المالي والاستثناءات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9.5px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px; text-align: right; font-size: 9px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4.5px 5px; font-size: 9px; }
        .num { text-align: left; direction: ltr; white-space: nowrap; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
        $statusLabels = [
            'blocked' => 'محجوب حالياً',
            'active_override' => 'استثناء ساري',
            'expired_override' => 'استثناء منتهي',
        ];
    @endphp
    <div class="title">تقرير الحجب المالي والاستثناءات — {{ $design['branch_name'] ?? '' }}</div>
    <table class="meta">
        <tr>
            <td><strong>العام الدراسي:</strong> {{ $academicYear?->name ?? 'جميع الأعوام' }}</td>
            <td><strong>إجمالي السجلات:</strong> {{ $s['total_count'] ?? 0 }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>
    <table class="kpis">
        <tr>
            <td>محجوبون حالياً<br><strong>{{ $s['blocked_count'] ?? 0 }}</strong></td>
            <td>استثناءات سارية<br><strong>{{ $s['active_override_count'] ?? 0 }}</strong></td>
            <td>استثناءات منتهية<br><strong>{{ $s['expired_override_count'] ?? 0 }}</strong></td>
            <td>إجمالي المتأخر<br><strong>{{ number_format((float)($s['total_overdue_amount'] ?? 0), 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المتبقي<br><strong>{{ number_format((float)($s['total_remaining_balance'] ?? 0), 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>
    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th>الحالة</th>
                <th>المتأخر</th>
                <th>المتبقي الكلي</th>
                <th>مانح الاستثناء</th>
                <th>انتهاء الاستثناء</th>
                <th>السبب</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} {{ $row['parent_phone'] ? '(' . $row['parent_phone'] . ')' : '' }}</td>
                    <td>{{ $statusLabels[$row['hold_status']] ?? $row['hold_status'] }}</td>
                    <td class="num"><strong>{{ number_format((float)$row['overdue_amount'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$row['remaining_balance'], 2) }}</td>
                    <td>{{ $row['override_by_name'] }}</td>
                    <td class="num">{{ $row['override_until'] }}</td>
                    <td>{{ $row['override_reason'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;">لا توجد حالات حجب أو استثناءات مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
