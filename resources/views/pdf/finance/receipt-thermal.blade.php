@php
    $sym = $setting->currency_symbol ?? 'ريال';
    $subunit = $setting->currency_subunit ?? 'فلس';
    $verifyUrl = $payment->id ? \App\Http\Controllers\Finance\FinanceVerificationController::receiptUrl($payment) : null;
    $amountWords = \App\Support\ArabicMoneyWords::toWords((float) $payment->amount, $sym, $subunit);
    $directionLabel = \App\Support\FinancePdfPresenter::paymentDirectionLabel($payment->direction);
    $methodLabel = \App\Support\FinancePdfPresenter::paymentMethodLabel($payment->payment_method);
    $isVoided = strtolower((string) $payment->status) === 'voided' || strtolower((string) $payment->status) === 'cancelled';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>إيصال حراري - {{ $payment->receipt_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'xbriyaz', 'Tajawal', 'Segoe UI', 'Tahoma', sans-serif;
            direction: rtl;
            font-size: 9.5px;
            line-height: 1.45;
            color: #000000;
            margin: 0;
            padding: 4px 5px;
            width: 72mm;
            background: #ffffff;
        }
        .center { text-align: center; }
        .bold { font-weight: 700; }
        .num { font-variant-numeric: tabular-nums; direction: ltr; unicode-bidi: embed; white-space: nowrap; }
        .school { font-size: 11.5px; font-weight: 700; margin-bottom: 1px; }
        .branch { font-size: 8.8px; color: #222; }
        .doc-type {
            display: inline-block;
            margin-top: 5px;
            padding: 2px 10px;
            border: 1.5px solid #000;
            border-radius: 3px;
            font-size: 10px;
            font-weight: 700;
        }
        .divider { border-top: 1px dashed #000; margin: 6px 0; }
        .divider-solid { border-top: 1.5px solid #000; margin: 6px 0; }
        table.meta { width: 100%; border-collapse: collapse; }
        table.meta td { padding: 2px 0; font-size: 9px; vertical-align: top; }
        table.meta .lbl { color: #222; width: 34%; font-weight: 600; }
        table.meta .val { text-align: left; font-weight: 700; }
        .amount-box {
            border: 1.5px solid #000;
            padding: 6px 4px;
            margin: 6px 0;
            text-align: center;
        }
        .amount-num { font-size: 14px; font-weight: 700; }
        .amount-words { font-size: 8.2px; margin-top: 3px; color: #111; }
        .void-box {
            border: 1.5px solid #000;
            padding: 4px;
            text-align: center;
            font-weight: 700;
            font-size: 9px;
            margin: 6px 0;
        }
        table.alloc { width: 100%; border-collapse: collapse; margin-top: 3px; }
        table.alloc th { border-bottom: 1px solid #000; font-size: 8.5px; padding: 2px 0; text-align: right; }
        table.alloc td { font-size: 8.5px; padding: 2px 0; border-bottom: 1px dotted #666; }
        .qr { text-align: center; margin-top: 7px; }
        .qr img { width: 68px; height: 68px; display: block; margin: 0 auto; }
        .qr-cap { font-size: 7.8px; margin-top: 2px; }
        .foot { font-size: 7.5px; text-align: center; color: #333; margin-top: 5px; }
    </style>
</head>
<body>
    <div class="center">
        <div class="school">{{ $design['school_name'] ?? 'مدارس القيم الأهلية' }}</div>
        @if(!empty($design['branch_name']))
            <div class="branch">{{ $design['branch_name'] }}</div>
        @endif
        <div class="doc-type">{{ $directionLabel }}</div>
    </div>

    <div class="divider-solid"></div>

    <table class="meta">
        <tr><td class="lbl">رقم السند:</td><td class="val num">{{ $payment->receipt_number }}</td></tr>
        <tr><td class="lbl">التاريخ:</td><td class="val num">{{ $payment->payment_date?->format('Y-m-d') ?? '—' }}</td></tr>
        <tr><td class="lbl">الطالب:</td><td class="val">{{ $payment->student?->user?->name ?? '—' }}</td></tr>
        <tr><td class="lbl">طريقة الدفع:</td><td class="val">{{ $methodLabel }}</td></tr>
        @if($payment->reference_no)
            <tr><td class="lbl">المرجع:</td><td class="val num">{{ $payment->reference_no }}</td></tr>
        @endif
        <tr><td class="lbl">المحصّل:</td><td class="val">{{ $payment->receivedBy?->name ?? '—' }}</td></tr>
    </table>

    <div class="amount-box">
        <div class="amount-num num">{{ number_format((float) $payment->amount, 2) }} {{ $sym }}</div>
        <div class="amount-words">{{ $amountWords }}</div>
    </div>

    @if($isVoided)
        <div class="void-box">سند ملغى{{ $payment->void_reason ? ': ' . $payment->void_reason : '' }}</div>
    @endif

    @if($payment->allocations->isNotEmpty())
        <div class="divider"></div>
        <div class="bold" style="font-size: 8.8px; margin-bottom: 2px;">توزيع السداد:</div>
        <table class="alloc">
            <thead>
                <tr>
                    <th>الفاتورة</th>
                    <th style="text-align: left;">المبلغ</th>
                </tr>
            </thead>
            <tbody>
                @foreach($payment->allocations as $alloc)
                    <tr>
                        <td class="num" style="text-align: right;">{{ $alloc->invoice?->invoice_number ?? '—' }}</td>
                        <td class="num" style="text-align: left;">{{ number_format((float) $alloc->allocated_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="divider"></div>

    @if($verifyUrl)
        <div class="qr">
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=80x80&data={{ urlencode($verifyUrl) }}" alt="QR">
            <div class="qr-cap">امسح للتحقق من صحة السند</div>
        </div>
    @endif

    <div class="foot">طُبع: <span class="num">{{ now()->format('Y-m-d H:i') }}</span></div>
</body>
</html>
