<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف حساب طالب - {{ $student->user?->name }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 16px; }
        .header { display: flex; justify-content: space-between; border-bottom: 3px solid {{ $design['default_brand_color'] ?? '#059669' }}; padding-bottom: 10px; margin-bottom: 16px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 7px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 14px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #cbd5e1; padding: 8px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 7px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 6px 7px; }
        .footer { margin-top: 20px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <strong>{{ $design['school_name'] ?? 'مدارس القيم الأهلية' }}</strong><br>
            {{ $design['branch_name'] ?? '' }}
        </div>
        <div style="text-align:left;">
            الطالب: <strong>{{ $student->user?->name ?? '—' }}</strong><br>
            الصف: {{ $student->currentEnrollment?->division?->grade?->name ?? '—' }}
        </div>
    </div>

    <div class="title">كشف حساب طالب (Statement of Account)</div>

    <table class="summary">
        <tr>
            <td>الرصيد الافتتاحي<br><strong>{{ number_format((float)$statement['opening_balance'], 2) }} {{ $setting->currency_symbol }}</strong></td>
            <td>إجمالي المدين<br><strong>{{ number_format((float)$statement['total_debit'], 2) }} {{ $setting->currency_symbol }}</strong></td>
            <td>إجمالي الدائن<br><strong>{{ number_format((float)$statement['total_credit'], 2) }} {{ $setting->currency_symbol }}</strong></td>
            <td>الرصيد الختامي<br><strong>{{ number_format((float)$statement['closing_balance'], 2) }} {{ $setting->currency_symbol }}</strong></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>نوع الحركة</th>
                <th>البيان</th>
                <th>مدين (+)</th>
                <th>دائن (-)</th>
                <th>الرصيد التراكمي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['entries'] as $entry)
                <tr>
                    <td>{{ $entry->entry_date?->format('Y-m-d') }}</td>
                    <td>{{ $entry->entry_type }}</td>
                    <td>{{ $entry->description }}</td>
                    <td>{{ (float)$entry->debit > 0 ? number_format((float)$entry->debit, 2) : '—' }}</td>
                    <td>{{ (float)$entry->credit > 0 ? number_format((float)$entry->credit, 2) : '—' }}</td>
                    <td><strong>{{ number_format((float)$entry->running_balance, 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;color:#64748b;">لا توجد حركات مالية مسجلة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
