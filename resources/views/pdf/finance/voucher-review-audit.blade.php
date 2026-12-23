<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير فحص وتحرير مراجعة السندات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#1e293b' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">تقرير تدقيق فحص وتحرير مراجعة السندات — ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>إجمالي السندات<br><strong>{{ $summary['total_count'] ?? 0 }}</strong></td>
            <td>غير مراجعة<br><strong>{{ $summary['unreviewed_count'] ?? 0 }}</strong></td>
            <td>بها تنبيهات فحص<br><strong>{{ $summary['anomalies_count'] ?? 0 }}</strong></td>
            <td>معلّمة بملاحظة<br><strong>{{ $summary['flagged_count'] ?? 0 }}</strong></td>
            <td>مراجَعة ومعتمدة<br><strong>{{ $summary['reviewed_count'] ?? 0 }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>النوع</th>
                <th>الإجراء</th>
                <th>الانتقال</th>
                <th>السبب / الملاحظة</th>
                <th>بواسطة</th>
                <th>IP</th>
                <th>التاريخ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td>{{ $log->voucher_number }}</td>
                    <td>{{ $log->voucher_type === 'transfer_voucher' ? 'سند تحويل' : 'سند قبض/استرداد' }}</td>
                    <td>
                        @if($log->action === 'reviewed') اعتماد مراجعة
                        @elseif($log->action === 'flagged') تعليم بملاحظة
                        @else تحرير مراجعة
                        @endif
                    </td>
                    <td>{{ $log->old_status }} &larr; {{ $log->new_status }}</td>
                    <td>{{ $log->reason ?? '—' }}</td>
                    <td>{{ $log->performedBy?->name ?? '—' }}</td>
                    <td>{{ $log->ip_address ?? '—' }}</td>
                    <td>{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center; padding:12px;">لا توجد عمليات مراجعة مسجلة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
