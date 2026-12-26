@extends('pdf.finance.layouts.report')

@section('title', \App\Support\FinancePdfPresenter::paymentDirectionLabel($payment->direction) . ' - ' . $payment->receipt_number)

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $subunit = $setting->currency_subunit ?? 'فلس';
        $isRefund = strtolower((string) $payment->direction) === 'refund';
        $isVoided = strtolower((string) $payment->status) === 'voided' || strtolower((string) $payment->status) === 'cancelled';
        $directionLabel = \App\Support\FinancePdfPresenter::paymentDirectionLabel($payment->direction);
        $receiptWords = \App\Support\ArabicMoneyWords::toWords((float) $payment->amount, $sym, $subunit);
        $receiptVerifyUrl = $payment->id ? \App\Http\Controllers\Finance\FinanceVerificationController::receiptUrl($payment) : null;
    @endphp

    @if($isVoided)
        <div class="fin-watermark-void">سند ملغى</div>
    @endif

    <div class="fin-voucher-frame">
        @include('pdf.finance.partials.header', [
            'design' => $design,
            'title' => $directionLabel,
            'subtitle' => 'مستند مالي رسمي صادر من قسم الحسابات والتحصيل',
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

        <table class="fin-amount-box {{ $isRefund ? 'is-refund' : '' }}">
            <tr>
                <td style="vertical-align: middle;">
                    <div class="fin-amount-words-lbl">المبلغ وقدره كتابةً:</div>
                    <div class="fin-amount-words">{{ $receiptWords }}</div>
                </td>
                <td class="text-left" style="width: 200px; vertical-align: middle;">
                    <div class="fin-amount-words-lbl" style="text-align: left;">المبلغ بالأرقام</div>
                    <div class="fin-amount-value num">{{ \App\Support\FinancePdfPresenter::money($payment->amount, $sym) }}</div>
                </td>
            </tr>
        </table>

        <table class="fin-meta-table">
            <tr>
                <td class="fin-meta-lbl">{{ $isRefund ? 'صُرف إلى / الطالب' : 'استلمنا من / الطالب' }}</td>
                <td class="fin-meta-val bold">{{ $payment->student?->user?->name ?? '—' }}</td>
                <td class="fin-meta-lbl">تاريخ السند</td>
                <td class="fin-meta-val num text-right">{{ $payment->payment_date?->format('Y-m-d') ?? '—' }}</td>
            </tr>
            <tr>
                <td class="fin-meta-lbl">الصف / الشعبة</td>
                <td class="fin-meta-val">
                    {{ $payment->student?->currentEnrollment?->division?->grade?->name ?? '—' }}
                    @if($payment->student?->currentEnrollment?->division?->name)
                        / {{ $payment->student->currentEnrollment->division->name }}
                    @endif
                </td>
                <td class="fin-meta-lbl">طريقة الدفع</td>
                <td class="fin-meta-val bold">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($payment->payment_method) }}</td>
            </tr>
            <tr>
                <td class="fin-meta-lbl">رقم المرجع / البنك</td>
                <td class="fin-meta-val">
                    <span class="num">{{ $payment->reference_no ?? '—' }}</span>
                    @if(!empty($payment->bank_name))
                        &nbsp;/&nbsp; {{ $payment->bank_name }}
                    @endif
                </td>
                <td class="fin-meta-lbl">المحصّل / أمين الصندوق</td>
                <td class="fin-meta-val">{{ $payment->receivedBy?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="fin-meta-lbl">البيان / الملاحظات</td>
                <td class="fin-meta-val" colspan="3">{{ $payment->notes ?: ($isRefund ? 'استرداد مبلغ مالي للطالب' : 'سداد رسوم دراسية') }}</td>
            </tr>
        </table>

        @if($payment->allocations->isNotEmpty())
            <div class="fin-section-title">تفاصيل توزيع المبلغ على الفواتير والأقساط</div>
            <table class="fin-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 32px;">#</th>
                        <th style="width: 150px;">رقم الفاتورة</th>
                        <th>القسط / البيان</th>
                        <th class="text-left" style="width: 120px;">المبلغ الموزّع ({{ $sym }})</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payment->allocations as $idx => $alloc)
                        <tr>
                            <td class="text-center num">{{ $idx + 1 }}</td>
                            <td class="num text-right bold">{{ $alloc->invoice?->invoice_number ?? '—' }}</td>
                            <td>{{ $alloc->installment?->title ?? 'دفعة على الفاتورة' }}</td>
                            <td class="num text-left bold">{{ number_format((float) $alloc->allocated_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">إجمالي المبلغ الموزّع</td>
                        <td class="num text-left">{{ \App\Support\FinancePdfPresenter::money($payment->allocations->sum('allocated_amount'), $sym) }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif

        @if($receiptVerifyUrl)
            <div class="fin-callout avoid-break" style="margin-top: 10px;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="vertical-align: middle;">
                            <div class="bold" style="color: #0f172a;">التحقق الإلكتروني الرسمي من صحة السند</div>
                            <div style="font-size: 8.5px; color: #64748b; margin-top: 2px;">
                                يمكن لولي الأمر أو المراجع مسح رمز QR للتحقق الفوري من مطابقة بيانات السند في النظام المالي.
                            </div>
                        </td>
                        <td style="width: 82px; text-align: left; vertical-align: middle;">
                            <div class="fin-qr-box">
                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=75x75&data={{ urlencode($receiptVerifyUrl) }}" alt="QR">
                                <div class="fin-qr-caption">امسح للتحقق</div>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>
        @endif

        @include('pdf.finance.partials.footer', [
            'design' => $design,
            'signatures' => [
                ['title' => 'توقيع المستلم / المحصّل', 'name' => $payment->receivedBy?->name ?? ''],
                ['title' => 'توقيع ولي الأمر / المودع', 'name' => ''],
                ['title' => 'الختم المالي / الاعتماد', 'name' => '', 'is_stamp_box' => true],
            ],
        ])
    </div>
@endsection
