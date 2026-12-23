<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف حساب المحصّل وعهدة أمين الصندوق</title>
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
        .sigs { width: 100%; border-collapse: collapse; margin-top: 22px; }
        .sigs td { width: 50%; text-align: center; padding-top: 26px; font-size: 10px; }
        .sig-line { border-top: 1px dashed #94a3b8; width: 60%; margin: 0 auto 4px; }
        .footer { margin-top: 14px; text-align: center; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $methodLabels = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'pos_card' => 'بطاقة / POS', 'cheque' => 'شيك', 'online' => 'إلكتروني'];
        $dirLabels = ['payment' => 'قبض', 'refund' => 'استرداد', 'credit_note' => 'إشعار دائن'];
    @endphp
    <div class="title">كشف حساب المحصّل وعهدة أمين الصندوق — {{ $design['branch_name'] ?? '' }}</div>

    <table class="meta">
        <tr>
            <td><strong>المحصّل:</strong> {{ $collector?->name ?? 'جميع المحصلين' }}</td>
            <td><strong>الفترة:</strong> {{ $fromDate ?: '...' }} ← {{ $toDate ?: '...' }}</td>
            <td><strong>تاريخ الإصدار:</strong> {{ now()->format('Y-m-d H:i') }}</td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            <td>إجمالي المقبوضات<br><strong>{{ number_format((float)$t['total_receipts'], 2) }} {{ $sym }}</strong></td>
            <td>النقدي<br><strong>{{ number_format((float)$t['cash_receipts'], 2) }} {{ $sym }}</strong></td>
            <td>الاستردادات<br><strong>{{ number_format((float)$t['total_refunds'], 2) }} {{ $sym }}</strong></td>
            <td>المرحّل للصندوق<br><strong>{{ number_format((float)$t['posted_amount'], 2) }} {{ $sym }}</strong></td>
            <td>العهدة المفتوحة غير المرحلة<br><strong style="color:#be123c;">{{ number_format((float)$t['open_custody_amount'], 2) }} {{ $sym }}</strong></td>
        </tr>
    </table>

    <div class="sec">أولاً: ملخص عهدة المحصلين</div>
    <table class="data">
        <thead>
            <tr>
                <th>المحصّل</th>
                <th>عدد السندات</th>
                <th>نقدي</th>
                <th>غير نقدي</th>
                <th>إجمالي المقبوضات</th>
                <th>الاستردادات</th>
                <th>الصافي</th>
                <th>المرحّل</th>
                <th>العهدة المفتوحة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['collectors'] as $c)
                <tr>
                    <td>{{ $c['collector_name'] }}</td>
                    <td>{{ $c['vouchers_count'] }}</td>
                    <td class="num">{{ number_format((float)$c['cash_receipts'], 2) }}</td>
                    <td class="num">{{ number_format((float)$c['non_cash_receipts'], 2) }}</td>
                    <td class="num">{{ number_format((float)$c['total_receipts'], 2) }}</td>
                    <td class="num">{{ number_format((float)$c['total_refunds'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$c['net_total'], 2) }}</strong></td>
                    <td class="num">{{ number_format((float)$c['posted_amount'], 2) }}</td>
                    <td class="num"><strong>{{ number_format((float)$c['open_custody_amount'], 2) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;">لا توجد بيانات في الفترة المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="sec">ثانياً: السندات التفصيلية</div>
    <table class="data">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>التاريخ</th>
                <th>المحصّل</th>
                <th>الطالب</th>
                <th>النوع</th>
                <th>طريقة الدفع</th>
                <th>المبلغ</th>
                <th>حالة الترحيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['vouchers'] as $v)
                <tr>
                    <td>{{ $v['receipt_number'] }}</td>
                    <td>{{ $v['payment_date'] }}</td>
                    <td>{{ $v['collector_name'] }}</td>
                    <td>{{ $v['student_name'] }}</td>
                    <td>{{ $dirLabels[$v['direction']] ?? $v['direction'] }}</td>
                    <td>{{ $methodLabels[$v['payment_method']] ?? $v['payment_method'] }}</td>
                    <td class="num">{{ number_format((float)$v['amount'], 2) }}</td>
                    <td>{{ $v['is_posted'] ? 'مرحّل للصندوق' : 'مفتوح (بعهدة المحصل)' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">لا توجد سندات</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="sigs">
        <tr>
            <td><div class="sig-line"></div>توقيع المحصّل / أمين الصندوق</td>
            <td><div class="sig-line"></div>توقيع المدير المالي / المراجع</td>
        </tr>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }}</div>
</body>
</html>
