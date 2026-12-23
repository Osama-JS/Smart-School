<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير أخطاء السندات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#991b1b' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; vertical-align: top; }
        .crit { color: #b91c1c; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">كشف أخطاء السندات وفجوات التسلسل — ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>سندات بها أخطاء<br><strong>{{ $report['summary']['total_errors_vouchers'] ?? 0 }}</strong></td>
            <td>أخطاء حرجة<br><strong class="crit">{{ $report['summary']['critical_count'] ?? 0 }}</strong></td>
            <td>تحذيرات<br><strong class="warn">{{ $report['summary']['warning_count'] ?? 0 }}</strong></td>
            <td>فجوات تسلسل رقمي<br><strong>{{ $report['summary']['sequence_gaps_count'] ?? 0 }}</strong></td>
        </tr>
    </table>

    @if(!empty($report['sequence_gaps']))
        <table class="data">
            <thead>
                <tr>
                    <th colspan="3">فجوات التسلسل الرقمي المكتشفة</th>
                </tr>
                <tr>
                    <th>الرقم المفقود</th>
                    <th>من رقم</th>
                    <th>إلى رقم</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['sequence_gaps'] as $g)
                    <tr>
                        <td class="crit">{{ $g['missing_number'] }}</td>
                        <td>{{ $g['between_from'] }}</td>
                        <td>{{ $g['between_to'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب / الأطراف</th>
                <th>المبلغ ({{ $setting->currency_symbol ?? 'ريال' }})</th>
                <th>التاريخ</th>
                <th>الحالة</th>
                <th>الخطورة</th>
                <th>الأخطاء والتفاصيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['items'] as $row)
                <tr>
                    <td>{{ $row['voucher_number'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td>{{ number_format((float)$row['amount'], 2) }}</td>
                    <td>{{ $row['voucher_date'] }}</td>
                    <td>{{ $row['status'] }}</td>
                    <td class="{{ $row['highest_severity'] === 'critical' ? 'crit' : 'warn' }}">
                        {{ $row['highest_severity'] === 'critical' ? 'حرج' : 'تحذير' }}
                    </td>
                    <td>
                        @foreach($row['errors'] as $err)
                            <div>• <strong>{{ $err['label'] }}:</strong> {{ $err['detail'] }}</div>
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center; padding:12px;">لا توجد أخطاء مكتشفة في السندات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
