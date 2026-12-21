<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>سند مالي - {{ $payment->receipt_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 12px; margin: 0; padding: 18px; }
        .card { border: 2px solid {{ $design['default_brand_color'] ?? '#059669' }}; border-radius: 10px; padding: 18px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 14px; }
        .badge { background: {{ $payment->direction === 'refund' ? '#dc2626' : ($design['default_brand_color'] ?? '#059669') }}; color: #fff; padding: 6px 14px; border-radius: 6px; font-weight: bold; font-size: 14px; }
        .amount-box { background: #f8fafc; border: 1px dashed #64748b; padding: 12px; text-align: center; font-size: 20px; font-weight: bold; color: #0f172a; margin: 14px 0; border-radius: 8px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.meta td { border: 1px solid #e2e8f0; padding: 8px 10px; font-size: 11px; }
        table.meta .lbl { background: #f8fafc; font-weight: bold; width: 22%; color: #475569; }
        table.alloc { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.alloc th, table.alloc td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 11px; text-align: right; }
        table.alloc th { background: #f1f5f9; }
        .sigs { display: flex; justify-content: space-between; margin-top: 32px; font-size: 11px; text-align: center; }
        .sigs div { width: 30%; border-top: 1px solid #94a3b8; padding-top: 6px; }
        .footer { margin-top: 20px; text-align: center; font-size: 10px; color: #64748b; }
        .void-stamp { color: #dc2626; font-weight: bold; border: 2px solid #dc2626; display: inline-block; padding: 4px 10px; border-radius: 4px; margin-bottom: 8px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <div>
                <strong style="font-size:14px;">{{ $design['school_name'] ?? 'مدارس القيم الأهلية' }}</strong><br>
                <span style="font-size:11px;color:#475569;">{{ $design['branch_name'] ?? '' }}</span>
            </div>
            <div>
                <span class="badge">
                    @if($payment->direction === 'refund') سند استرداد
                    @elseif($payment->direction === 'credit_note') إشعار دائن
                    @else سند قبض
                    @endif
                </span>
            </div>
            <div style="text-align:left;font-size:11px;">
                رقم السند: <strong>{{ $payment->receipt_number }}</strong><br>
                التاريخ: {{ $payment->payment_date?->format('Y-m-d') }}
            </div>
        </div>

        @if($payment->status === 'voided')
            <div style="text-align:center;"><span class="void-stamp">سند ملغى — {{ $payment->void_reason }}</span></div>
        @endif

        @php
            $receiptWords = \App\Support\ArabicMoneyWords::toWords((float) $payment->amount, $setting->currency_symbol ?? 'ريال', $setting->currency_subunit ?? 'فلس');
            $receiptVerifyUrl = $payment->id ? \App\Http\Controllers\Finance\FinanceVerificationController::receiptUrl($payment) : null;
        @endphp

        <div class="amount-box">
            {{ number_format((float)$payment->amount, 2) }} {{ $setting->currency_symbol }}
            <div style="font-size:11px;font-weight:normal;color:#475569;margin-top:4px;">{{ $receiptWords }}</div>
        </div>

        <table class="meta">
            <tr>
                <td class="lbl">استلمنا من / الطالب</td>
                <td>{{ $payment->student?->user?->name ?? '—' }}</td>
                <td class="lbl">الصف</td>
                <td>{{ $payment->student?->currentEnrollment?->division?->grade?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="lbl">طريقة الدفع</td>
                <td>{{ $payment->payment_method }}</td>
                <td class="lbl">المرجع / البنك</td>
                <td>{{ $payment->reference_no ?? '—' }} {{ $payment->bank_name ? '/ ' . $payment->bank_name : '' }}</td>
            </tr>
            <tr>
                <td class="lbl">المحصّل</td>
                <td>{{ $payment->receivedBy?->name ?? '—' }}</td>
                <td class="lbl">ملاحظات</td>
                <td>{{ $payment->notes ?? '—' }}</td>
            </tr>
        </table>

        @if($payment->allocations->isNotEmpty())
            <strong style="font-size:11px;">تفاصيل توزيع المبلغ على الفواتير والأقساط:</strong>
            <table class="alloc">
                <thead>
                    <tr>
                        <th>رقم الفاتورة</th>
                        <th>القسط</th>
                        <th>المبلغ الموزّع</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payment->allocations as $alloc)
                        <tr>
                            <td>{{ $alloc->invoice?->invoice_number ?? '—' }}</td>
                            <td>{{ $alloc->installment?->title ?? 'دفعة على الفاتورة' }}</td>
                            <td>{{ number_format((float)$alloc->allocated_amount, 2) }} {{ $setting->currency_symbol }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="sigs">
            <div>توقيع المستلم / المحصّل</div>
            <div>الختم المالي</div>
            <div>توقيع ولي الأمر / المودع</div>
        </div>

        @if($receiptVerifyUrl)
            <div style="text-align:center;margin-top:16px;">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=75x75&data={{ urlencode($receiptVerifyUrl) }}" alt="QR" style="width:70px;height:70px;">
                <div style="font-size:9px;color:#64748b;margin-top:2px;">امسح رمز QR للتحقق الرسمي من صحة السند</div>
            </div>
        @endif
    </div>
    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
