@extends('pdf.finance.layouts.report')

@section('title', 'سند قبض جهة مانحة - ' . $payment->receipt_number)

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $subunit = $setting->currency_subunit ?? 'فلس';
        $isVoided = strtolower((string) $payment->status) === 'voided' || strtolower((string) $payment->status) === 'cancelled';
        $amountWords = \App\Support\ArabicMoneyWords::toWords((float) $payment->amount, $sym, $subunit);
    @endphp

    @if($isVoided)
        <div class="fin-watermark-void">سند ملغى</div>
    @endif

    <div class="fin-voucher-frame">
        @include('pdf.finance.partials.header', [
            'design' => $design,
            'title' => 'سند قبض جهة مانحة / كفيل',
            'subtitle' => 'إيصال استلام دفعة مالية لتغطية الكفالات والمنح الدراسية',
            'docNumber' => $payment->receipt_number,
            'statusLabel' => \App\Support\FinancePdfPresenter::paymentStatusLabel($payment->status),
            'statusBadge' => \App\Support\FinancePdfPresenter::paymentStatusBadge($payment->status),
            'compact' => true,
        ])

        @if($isVoided)
            <div class="fin-callout-danger">
                <strong>سند ملغى:</strong> {{ $payment->void_reason ?: 'تم إلغاء هذا السند ولا يُعتد به مالياً.' }}
            </div>
        @endif

        <table class="fin-amount-box">
            <tr>
                <td style="vertical-align: middle;">
                    <div class="fin-amount-words-lbl">المبلغ وقدره كتابةً:</div>
                    <div class="fin-amount-words">{{ $amountWords }}</div>
                </td>
                <td class="text-left" style="width: 200px; vertical-align: middle;">
                    <div class="fin-amount-words-lbl" style="text-align: left;">المبلغ بالأرقام</div>
                    <div class="fin-amount-value num">{{ \App\Support\FinancePdfPresenter::money($payment->amount, $sym) }}</div>
                </td>
            </tr>
        </table>

        <table class="fin-meta-table">
            <tr>
                <td class="fin-meta-lbl">استلمنا من الجهة</td>
                <td class="fin-meta-val bold">{{ $payment->sponsor?->name ?? '—' }}</td>
                <td class="fin-meta-lbl">التاريخ</td>
                <td class="fin-meta-val num text-right">{{ $payment->payment_date?->format('Y-m-d') ?? '—' }}</td>
            </tr>
            <tr>
                <td class="fin-meta-lbl">طريقة الدفع</td>
                <td class="fin-meta-val bold">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($payment->payment_method) }}</td>
                <td class="fin-meta-lbl">البنك</td>
                <td class="fin-meta-val">{{ $payment->bank_name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="fin-meta-lbl">رقم المرجع</td>
                <td class="fin-meta-val num text-right">{{ $payment->reference_no ?? '—' }}</td>
                <td class="fin-meta-lbl">المحصّل</td>
                <td class="fin-meta-val">{{ $payment->receivedBy?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="fin-meta-lbl">البيان / الملاحظات</td>
                <td class="fin-meta-val" colspan="3">{{ $payment->notes ?? 'دفعة لتغطية كفالات ومنح دراسية' }}</td>
            </tr>
        </table>

        @include('pdf.finance.partials.footer', [
            'design' => $design,
            'signatures' => [
                ['title' => 'المحصّل / المستلم', 'name' => $payment->receivedBy?->name ?? ''],
                ['title' => 'مندوب الجهة المانحة', 'name' => ''],
                ['title' => 'اعتماد الإدارة المالية والختم', 'name' => '', 'is_stamp_box' => true],
            ],
        ])
    </div>
@endsection
