<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير مراقبة وتعديل تواريخ السندات</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 15px; font-weight: bold; margin-bottom: 12px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; background: #f8fafc; }
        table.meta td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; font-size: 11px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: center; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; text-align: center; font-size: 10px; }
        table.data td.right { text-align: right; }
        .signatures { width: 100%; margin-top: 26px; border-collapse: collapse; }
        .signatures td { width: 33.3%; text-align: center; font-size: 10.5px; padding-top: 24px; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">
        تقرير مراقبة وتعديل تواريخ السندات — {{ $design['school_name'] ?? '' }} / {{ $design['branch_name'] ?? '' }}
    </div>

    <table class="meta">
        <tr>
            <td><strong>سندات بأثر رجعي:</strong> {{ $kpis['backdated_count'] ?? 0 }}</td>
            <td><strong>سندات بتاريخ مستقبلي:</strong> {{ $kpis['future_count'] ?? 0 }}</td>
            <td><strong>سندات معدّل تاريخها:</strong> {{ $kpis['modified_count'] ?? 0 }}</td>
            <td><strong>إجمالي التعديلات:</strong> {{ $kpis['total_changes_count'] ?? 0 }}</td>
            <td><strong>تاريخ الإقفال المحاسبي:</strong> {{ $kpis['accounting_lock_date'] ?? 'غير محدد' }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th>المبلغ</th>
                <th>التاريخ القديم</th>
                <th>التاريخ الجديد</th>
                <th>السبب</th>
                <th>المنفّذ</th>
                <th>وقت التعديل</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
            @forelse($auditLogs as $idx => $log)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $log->payment?->receipt_number ?? '—' }}</strong></td>
                    <td class="right">{{ $log->payment?->student?->user?->name ?? '—' }}</td>
                    <td>{{ number_format((float) ($log->payment?->amount ?? 0), 2) }} {{ $setting->currency_symbol ?? 'ريال' }}</td>
                    <td>{{ $log->old_date?->format('Y-m-d') }}</td>
                    <td><strong>{{ $log->new_date?->format('Y-m-d') }}</strong></td>
                    <td class="right">{{ $log->reason }}</td>
                    <td>{{ $log->changedBy?->name ?? '—' }}</td>
                    <td>{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                    <td>{{ $log->ip_address ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" style="padding: 14px; color: #64748b;">لا توجد تعديلات مسجلة على تواريخ السندات في هذه الفترة.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="signatures">
        <tr>
            <td>المراقب المالي<br><br>______________________</td>
            <td>المدير المالي<br><br>______________________</td>
            <td>اعتماد الإدارة<br><br>______________________</td>
        </tr>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
