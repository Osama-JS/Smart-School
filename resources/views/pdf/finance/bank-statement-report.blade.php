<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف حساب البنوك والمطابقة البنكية</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 10.5px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#0f766e' }}; color: #fff; text-align: center; padding: 8px; border-radius: 6px; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .meta, .kpis { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10px; }
        .meta td, .kpis td { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; text-align: center; }
        .sec { font-weight: bold; margin: 10px 0 4px; font-size: 12px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: right; font-size: 9.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 4px 6px; font-size: 9.5px; }
        .num { text-align: left; direction: ltr; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $methodLabels = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'pos_card' => 'بطاقة / POS', 'cheque' => 'شيك', 'online' => 'إلكتروني'];
    @endphp
    <div class="title">كشف حساب البنوك والمطابقة البنكية — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>البنك:</strong> {{ $bankName ?: 'جميع البنوك' }}</td>
            <td><strong>الفترة:</strong> {{ $fromDate ?: '...' }} ← {{ $toDate ?: '...' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>عدد البنوك<br><strong>{{ $t['banks_count'] }}</strong></td>
            <td>عدد العمليات<br><strong>{{ $t['transactions_count'] }}</strong></td>
            <td>إجمالي الوارد<br><strong>{{ number_format((float)$t['inflow_total'], 2) }} {{ $sym }}</strong></td>
            <td>إجمالي الاستردادات<br><strong>{{ number_format((float)$t['outflow_total'], 2) }} {{ $sym }}</strong></td>
            <td>الصافي البنكي<br><strong style="color:#047857;">{{ number_format((float)$t['net_total'], 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: ملخص الحسابات البنكية</div>
    <table class="data">
        <thead>
            <tr>
                <th>اسم البنك</th>
                <th>عدد العمليات</th>
                <th>إجمالي الوارد</th>
                <th>الاستردادات</th>
                <th>الصافي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['banks'] as $b)
                <tr>
                    <td>{{ $b['bank_name'] }}</td>
                    <td>{{ $b['transactions_count'] }}</td>
                    <td class="num">{{ number_format((float)$b['inflow_total'], 2) }}</td>
                    <td class="num">{{ number_format((float)$b['outflow_total'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$b['net_total'], 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;">لا توجد عمليات بنكية في الفترة المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: العمليات البنكية التفصيلية</div>
    <table class="data">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th>البنك</th>
                <th>الطريقة</th>
                <th>رقم المرجع</th>
                <th>المبلغ</th>
                <th>الترحيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['transactions'] as $tr)
                <tr>
                    <td>{{ $tr['payment_date'] }}</td>
                    <td>{{ $tr['receipt_number'] }}</td>
                    <td>{{ $tr['student_name'] }}</td>
                    <td>{{ $tr['bank_name'] }}</td>
                    <td>{{ $methodLabels[$tr['payment_method']] ?? $tr['payment_method'] }}</td>
                    <td>{{ $tr['reference_no'] }}</td>
                    <td class="num">{{ number_format((float)$tr['amount'], 2) }}</td>
                    <td>{{ $tr['is_posted'] ? 'مرحّل' : 'مفتوح' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد عمليات تفصيلية</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
