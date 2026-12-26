@extends('pdf.finance.layouts.report')

@section('title', 'سند تحويل مالي - ' . $transfer->voucher_number)

@section('content')
    @php
        $isPaid = $transfer->transfer_type === 'paid_amount';
        $isReversed = $transfer->status === 'reversed';
        $typeLabel = $isPaid ? 'سند تحويل مبلغ مدفوع' : 'سند تحويل رسوم متبقية';
        $meta = is_array($transfer->meta) ? $transfer->meta : [];
        $sym = $setting->currency_symbol ?? 'ريال';
        $subunit = $setting->currency_subunit ?? 'فلس';
        $amountWords = \App\Support\ArabicMoneyWords::toWords((float) $transfer->amount, $sym, $subunit);
        $sourceBefore = (float) ($isPaid ? ($meta['source_before_paid'] ?? 0) : ($meta['source_before_remaining'] ?? 0));
        $sourceAfter = (float) ($isPaid ? ($meta['source_after_paid'] ?? 0) : ($meta['source_after_remaining'] ?? 0));
        $targetBefore = (float) ($isPaid ? ($meta['target_before_paid'] ?? 0) : ($meta['target_before_remaining'] ?? 0));
        $targetAfter = (float) ($isPaid ? ($meta['target_after_paid'] ?? 0) : ($meta['target_after_remaining'] ?? 0));
        $balanceLabel = $isPaid ? 'المدفوع' : 'المتبقي';
    @endphp

    @if($isReversed)
        <div class="fin-watermark-void">سند معكوس</div>
    @endif

    <div class="fin-voucher-frame">
        @include('pdf.finance.partials.header', [
            'design' => $design,
            'title' => $typeLabel,
            'subtitle' => $isPaid ? 'تحويل داخلي لمبلغ مدفوع مسبقاً (بدون أثر نقدي على الصندوق)' : 'تحويل داخلي لمديونية رسوم متبقية (أثر صفري على الإجمالي)',
            'docNumber' => $transfer->voucher_number,
            'statusLabel' => \App\Support\FinancePdfPresenter::transferStatusLabel($transfer->status),
            'statusBadge' => \App\Support\FinancePdfPresenter::transferStatusBadge($transfer->status),
            'compact' => true,
        ])

        @if($isReversed)
            <div class="fin-callout-danger">
                <strong>سبب عكس السند:</strong> {{ $transfer->reversal_reason ?: 'تم عكس العملية' }}
                @if($transfer->reversedBy?->name || $transfer->reversed_at)
                    <div style="font-size: 8.5px; margin-top: 2px;">
                        بواسطة: {{ $transfer->reversedBy?->name ?? '—' }}
                        @if($transfer->reversed_at)
                            — <span class="num">{{ $transfer->reversed_at->format('Y-m-d H:i') }}</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif

        <table class="fin-amount-box {{ $isReversed ? 'is-refund' : '' }}">
            <tr>
                <td style="vertical-align: middle;">
                    <div class="fin-amount-words-lbl">مبلغ التحويل كتابةً:</div>
                    <div class="fin-amount-words">{{ $amountWords }}</div>
                </td>
                <td class="text-left" style="width: 200px; vertical-align: middle;">
                    <div class="fin-amount-words-lbl" style="text-align: left;">مبلغ التحويل</div>
                    <div class="fin-amount-value num">{{ \App\Support\FinancePdfPresenter::money($transfer->amount, $sym) }}</div>
                </td>
            </tr>
        </table>

        <table class="fin-meta-table">
            <tr>
                <td class="fin-meta-lbl">رقم السند</td>
                <td class="fin-meta-val num text-right bold">{{ $transfer->voucher_number }}</td>
                <td class="fin-meta-lbl">تاريخ التحويل</td>
                <td class="fin-meta-val num text-right">{{ $transfer->transfer_date?->format('Y-m-d') ?? '—' }}</td>
            </tr>
        </table>

        <div class="fin-section-title">تفاصيل أطراف التحويل (المصدر والهدف)</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th style="width: 50%;">من (الحساب المصدر)</th>
                    <th style="width: 50%;">إلى (الحساب الهدف)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="vertical-align: top; padding: 9px 10px; line-height: 1.75; background: #ffffff;">
                        <div><span style="color: #64748b;">الطالب:</span> <strong>{{ $transfer->sourceStudent?->user?->name ?? '—' }}</strong></div>
                        <div><span style="color: #64748b;">رقم الفاتورة:</span> <span class="num bold">{{ $transfer->sourceInvoice?->invoice_number ?? '—' }}</span></div>
                        <div style="margin-top: 5px; padding-top: 5px; border-top: 1px dashed #cbd5e1;">
                            <span style="color: #64748b;">{{ $balanceLabel }} قبل التحويل:</span>
                            <span class="num bold">{{ \App\Support\FinancePdfPresenter::money($sourceBefore, $sym) }}</span>
                        </div>
                        <div>
                            <span style="color: #64748b;">{{ $balanceLabel }} بعد التحويل:</span>
                            <span class="num bold num-neg">{{ \App\Support\FinancePdfPresenter::money($sourceAfter, $sym) }}</span>
                        </div>
                    </td>
                    <td style="vertical-align: top; padding: 9px 10px; line-height: 1.75; background: #ffffff;">
                        <div><span style="color: #64748b;">الطالب:</span> <strong>{{ $transfer->targetStudent?->user?->name ?? '—' }}</strong></div>
                        <div><span style="color: #64748b;">رقم الفاتورة:</span> <span class="num bold">{{ $transfer->targetInvoice?->invoice_number ?? '—' }}</span></div>
                        <div style="margin-top: 5px; padding-top: 5px; border-top: 1px dashed #cbd5e1;">
                            <span style="color: #64748b;">{{ $balanceLabel }} قبل التحويل:</span>
                            <span class="num bold">{{ \App\Support\FinancePdfPresenter::money($targetBefore, $sym) }}</span>
                        </div>
                        <div>
                            <span style="color: #64748b;">{{ $balanceLabel }} بعد التحويل:</span>
                            <span class="num bold num-pos">{{ \App\Support\FinancePdfPresenter::money($targetAfter, $sym) }}</span>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="fin-callout">
            <div><strong>سبب التحويل:</strong> {{ $transfer->reason }}</div>
            @if(!empty($transfer->notes))
                <div style="margin-top: 4px;"><strong>ملاحظات:</strong> {{ $transfer->notes }}</div>
            @endif
        </div>

        @include('pdf.finance.partials.footer', [
            'design' => $design,
            'signatures' => [
                ['title' => 'المحاسب المُصدر', 'name' => $transfer->creator?->name ?? '—'],
                ['title' => 'المراجع المالي', 'name' => $transfer->reviewedBy?->name ?? 'غير مراجع'],
                ['title' => 'اعتماد مدير الفرع والختم', 'name' => '', 'is_stamp_box' => true],
            ],
            'extraNotice' => $isPaid ? 'تحويل داخلي لمبلغ مدفوع مسبقاً' : 'تحويل داخلي لمديونية رسوم متبقية',
        ])
    </div>
@endsection
