<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>فاتورة رسوم دراسية - {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 12px; margin: 0; padding: 16px; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid {{ $design['default_brand_color'] ?? '#059669' }}; padding-bottom: 12px; margin-bottom: 18px; }
        .header-right, .header-left { width: 35%; font-size: 11px; line-height: 1.7; }
        .header-left { text-align: left; }
        .header-center { width: 30%; text-align: center; }
        .title-box { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 8px 14px; border-radius: 8px; font-size: 15px; font-weight: bold; margin-bottom: 16px; }
        .meta-grid { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta-grid td { border: 1px solid #e2e8f0; padding: 7px 10px; font-size: 11px; }
        .meta-label { background: #f8fafc; font-weight: bold; width: 18%; color: #475569; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        table.data th { background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 7px 8px; font-size: 11px; text-align: right; }
        table.data td { border: 1px solid #e2e8f0; padding: 7px 8px; font-size: 11px; }
        .totals { width: 42%; margin-right: auto; border-collapse: collapse; margin-bottom: 18px; }
        .totals td { padding: 6px 10px; border: 1px solid #cbd5e1; font-size: 11px; }
        .totals .grand td { background: #f0fdf4; font-weight: bold; font-size: 13px; color: #065f46; }
        .footer { border-top: 1px solid #cbd5e1; margin-top: 24px; padding-top: 10px; font-size: 10px; color: #64748b; text-align: center; }
        .section-title { font-weight: bold; color: #0f172a; margin: 12px 0 6px; font-size: 12px; }
    </style>
</head>
<body>
    @if($design['show_header'] ?? true)
        <div class="header">
            <div class="header-right">
                <strong>{{ $design['republic'] ?? '' }}</strong><br>
                {{ $design['ministry'] ?? '' }}<br>
                {{ $design['school_name'] ?? '' }} - {{ $design['branch_name'] ?? '' }}
            </div>
            <div class="header-center">
                <strong style="font-size:14px;">{{ $design['school_name'] ?? 'مدارس القيم الأهلية' }}</strong><br>
                <span style="font-size:10px;color:#64748b;">الإدارة المالية</span>
            </div>
            <div class="header-left">
                رقم الفاتورة: <strong>{{ $invoice->invoice_number }}</strong><br>
                تاريخ الإصدار: {{ $invoice->issue_date?->format('Y-m-d') }}<br>
                @if(!empty($setting->tax_registration_number))
                    الرقم الضريبي: {{ $setting->tax_registration_number }}<br>
                @endif
                الحالة: {{ $invoice->status }}
            </div>
        </div>
    @endif

    <div class="title-box">فاتورة رسوم دراسية</div>

    <table class="meta-grid">
        <tr>
            <td class="meta-label">اسم الطالب</td>
            <td>{{ $invoice->student?->user?->name ?? '—' }}</td>
            <td class="meta-label">السنة الدراسية</td>
            <td>{{ $invoice->academicYear?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td class="meta-label">الصف / الشعبة</td>
            <td>{{ $invoice->enrollment?->division?->grade?->name ?? '—' }} / {{ $invoice->enrollment?->division?->name ?? '—' }}</td>
            <td class="meta-label">خطة التقسيط</td>
            <td>{{ $invoice->installmentPlan?->name ?? 'دفعة واحدة' }}</td>
        </tr>
    </table>

    <div class="section-title">تفاصيل البنود والرسوم</div>
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>البيان</th>
                <th>الكمية</th>
                <th>سعر الوحدة</th>
                <th>الخصم</th>
                <th>الضريبة</th>
                <th>الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $item->description }}</td>
                    <td>{{ number_format((float)$item->quantity, 2) }}</td>
                    <td>{{ number_format((float)$item->unit_amount, 2) }}</td>
                    <td>{{ number_format((float)$item->discount_amount, 2) }}</td>
                    <td>{{ number_format((float)$item->tax_amount, 2) }} ({{ number_format((float)$item->tax_rate, 0) }}%)</td>
                    <td>{{ number_format((float)$item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>المجموع الفرعي</td><td>{{ number_format((float)$invoice->subtotal, 2) }} {{ $setting->currency_symbol }}</td></tr>
        <tr><td>إجمالي الخصومات</td><td>-{{ number_format((float)$invoice->discount_total, 2) }} {{ $setting->currency_symbol }}</td></tr>
        @if((float)$invoice->tax_total > 0)
            <tr><td>الضريبة (VAT)</td><td>{{ number_format((float)$invoice->tax_total, 2) }} {{ $setting->currency_symbol }}</td></tr>
        @endif
        @if((float)$invoice->carry_forward_amount > 0)
            <tr><td>رصيد مرحّل سابق</td><td>{{ number_format((float)$invoice->carry_forward_amount, 2) }} {{ $setting->currency_symbol }}</td></tr>
        @endif
        <tr class="grand"><td>الصافي المستحق</td><td>{{ number_format((float)$invoice->net_total, 2) }} {{ $setting->currency_symbol }}</td></tr>
        <tr><td>المدفوع</td><td>{{ number_format((float)$invoice->paid_total, 2) }} {{ $setting->currency_symbol }}</td></tr>
        <tr><td><strong>المتبقي</strong></td><td><strong>{{ number_format((float)$invoice->remaining_balance, 2) }} {{ $setting->currency_symbol }}</strong></td></tr>
    </table>

    @if($invoice->installments->isNotEmpty())
        <div class="section-title">جدول الأقساط</div>
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>القسط</th>
                    <th>تاريخ الاستحقاق</th>
                    <th>المبلغ</th>
                    <th>المدفوع</th>
                    <th>المتبقي</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->installments as $inst)
                    <tr>
                        <td>{{ $inst->installment_number }}</td>
                        <td>{{ $inst->title }}</td>
                        <td>{{ $inst->due_date?->format('Y-m-d') }}</td>
                        <td>{{ number_format((float)$inst->amount, 2) }}</td>
                        <td>{{ number_format((float)$inst->paid_amount, 2) }}</td>
                        <td>{{ number_format((float)$inst->remaining_amount, 2) }}</td>
                        <td>{{ $inst->status }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(!empty($setting->invoice_footer_notes))
        <p style="font-size:11px;color:#475569;margin-top:12px;">{{ $setting->invoice_footer_notes }}</p>
    @endif

    @php
        $invoiceWords = \App\Support\ArabicMoneyWords::toWords((float) $invoice->net_total, $setting->currency_symbol ?? 'ريال', $setting->currency_subunit ?? 'فلس');
        $invoiceVerifyUrl = $invoice->id ? \App\Http\Controllers\Finance\FinanceVerificationController::invoiceUrl($invoice) : null;
    @endphp
    <div style="margin-top:14px;padding:10px 12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;display:flex;justify-content:space-between;align-items:center;">
        <div style="font-size:11px;">
            <strong>المبلغ الصافي كتابةً:</strong><br>
            <span>{{ $invoiceWords }}</span>
        </div>
        @if($invoiceVerifyUrl)
            <div style="text-align:center;">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=75x75&data={{ urlencode($invoiceVerifyUrl) }}" alt="QR" style="width:70px;height:70px;">
                <div style="font-size:9px;color:#64748b;">امسح للتحقق</div>
            </div>
        @endif
    </div>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبعت بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
