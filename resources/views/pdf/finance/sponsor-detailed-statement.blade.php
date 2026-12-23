<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف حساب الجهة المانحة التفصيلي - {{ $statement['sponsor']->name }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; }
        .sec { font-weight: bold; margin: 10px 0 4px; font-size: 12px; color: #0f172a; }
        .footer { margin-top: 14px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    @php $sym = $setting->currency_symbol ?? 'ريال'; $sp = $statement['sponsor']; @endphp
    <div class="title">كشف حساب تفصيلي للجهة المانحة: {{ $sp->name }} — ({{ $design['branch_name'] ?? '' }})</div>

    <table class="summary">
        <tr>
            <td>الرصيد الافتتاحي<br><strong>{{ number_format((float)$statement['summary']['opening_balance'], 2) }} {{ $sym }}</strong></td>
            <td>إجمالي المدين (كفالات)<br><strong>{{ number_format((float)$statement['summary']['total_debit'], 2) }} {{ $sym }}</strong></td>
            <td>إجمالي الدائن (دفعات)<br><strong>{{ number_format((float)$statement['summary']['total_credit'], 2) }} {{ $sym }}</strong></td>
            <td>الرصيد المتبقي المستحق<br><strong>{{ number_format((float)$statement['summary']['closing_balance'], 2) }} {{ $sym }}</strong></td>
            <td>الطلاب المكفولون<br><strong>{{ $statement['summary']['students_count'] }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: الطلاب المكفولون</div>
    <table class="data">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الفاتورة</th>
                <th>التغطية</th>
                <th>المبلغ المكفول</th>
                <th>المدفوع</th>
                <th>المتبقي</th>
                <th>الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['sponsorships'] as $row)
                <tr>
                    <td>{{ $row->student?->user?->name ?? '—' }}</td>
                    <td>{{ $row->invoice?->invoice_number ?? '—' }}</td>
                    <td>{{ $row->coverage_type === 'percentage' ? $row->coverage_value . '%' : number_format((float)$row->coverage_value, 2) . ' ' . $sym }}</td>
                    <td>{{ number_format((float)$row->sponsored_amount, 2) }}</td>
                    <td>{{ number_format((float)$row->paid_amount, 2) }}</td>
                    <td><strong>{{ number_format((float)$row->remaining_amount, 2) }}</strong></td>
                    <td>{{ $row->status }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;">لا توجد كفالات طلاب</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: حركة الحساب التفصيلية (دفتر الأستاذ)</div>
    <table class="data">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>البيان</th>
                <th>الطالب</th>
                <th>مدين</th>
                <th>دائن</th>
                <th>الرصيد التراكمي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['entries'] as $e)
                <tr>
                    <td>{{ $e->entry_date?->format('Y-m-d') }}</td>
                    <td>{{ $e->description }}</td>
                    <td>{{ $e->student?->user?->name ?? '—' }}</td>
                    <td>{{ number_format((float)$e->debit, 2) }}</td>
                    <td>{{ number_format((float)$e->credit, 2) }}</td>
                    <td><strong>{{ number_format((float)$e->running_balance, 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;">لا توجد حركات مالية</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
