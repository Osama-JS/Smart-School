<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>إيصال حراري - {{ $payment->receipt_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; font-size: 9.5px; color: #000; margin: 0; padding: 6px; width: 72mm; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #333; margin: 6px 0; }
        .row { display: flex; justify-content: space-between; margin: 3px 0; }
        .bold { font-weight: bold; }
        .amount { font-size: 13px; font-weight: bold; text-align: center; padding: 5px 0; border: 1px solid #000; margin: 6px 0; }
        .words { font-size: 8.5px; text-align: center; color: #222; margin-bottom: 6px; }
        .qr { text-align: center; margin-top: 8px; }
        .qr img { width: 72px; height: 72px; }
    </style>
</head>
<body>
    @php
        $verifyUrl = \App\Http\Controllers\Finance\FinanceVerificationController::receiptUrl($payment);
        $amountWords = \App\Support\ArabicMoneyWords::toWords((float) $payment->amount, $setting->currency_symbol ?? 'ريال', $setting->currency_subunit ?? 'فلس');
    @endphp
    <div class="center bold" style="font-size:11px;">{{ $design['school_name'] ?? 'مدارس القيم الأهلية' }}</div>
    <div class="center" style="font-size:9px;">{{ $design['branch_name'] ?? '' }}</div>
    <div class="center bold" style="margin-top:4px;">
        @if($payment->direction === 'refund') سند استرداد
        @elseif($payment->direction === 'credit_note') إشعار دائن
        @else سند قبض مالي
        @endif
    </div>
    <div class="line"></div>
    <div class="row"><span>رقم السند:</span><span class="bold">{{ $payment->receipt_number }}</span></div>
    <div class="row"><span>التاريخ:</span><span>{{ $payment->payment_date?->format('Y-m-d') }}</span></div>
    <div class="row"><span>الطالب:</span><span class="bold">{{ $payment->student?->user?->name ?? '—' }}</span></div>
    <div class="row"><span>الطريقة:</span><span>{{ $payment->payment_method }}</span></div>
    @if($payment->reference_no)
        <div class="row"><span>المرجع:</span><span>{{ $payment->reference_no }}</span></div>
    @endif
    <div class="row"><span>المحصّل:</span><span>{{ $payment->receivedBy?->name ?? '—' }}</span></div>

    <div class="amount">{{ number_format((float) $payment->amount, 2) }} {{ $setting->currency_symbol }}</div>
    <div class="words">{{ $amountWords }}</div>

    @if($payment->status === 'voided')
        <div class="center bold" style="color:#b91c1c;border:1px solid #b91c1c;padding:3px;">ملغى: {{ $payment->void_reason }}</div>
    @endif

    @if($payment->allocations->isNotEmpty())
        <div class="line"></div>
        <div class="bold" style="margin-bottom:2px;">التوزيع:</div>
        @foreach($payment->allocations as $alloc)
            <div class="row">
                <span>{{ $alloc->invoice?->invoice_number ?? '—' }}</span>
                <span>{{ number_format((float) $alloc->allocated_amount, 2) }}</span>
            </div>
        @endforeach
    @endif

    <div class="line"></div>
    <div class="qr">
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=80x80&data={{ urlencode($verifyUrl) }}" alt="QR">
        <div style="font-size:7.5px;margin-top:2px;">امسح للتحقق من صحة السند</div>
    </div>
</body>
</html>
