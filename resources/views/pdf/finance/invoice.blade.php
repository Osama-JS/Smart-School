@extends('pdf.finance.layouts.report')

@section('title', 'فاتورة رسوم دراسية - ' . $invoice->invoice_number)

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $subunit = $setting->currency_subunit ?? 'فلس';
        $isVoided = strtolower((string) $invoice->status) === 'voided' || strtolower((string) $invoice->status) === 'cancelled';
        $invoiceWords = \App\Support\ArabicMoneyWords::toWords((float) $invoice->net_total, $sym, $subunit);
        $invoiceVerifyUrl = $invoice->id ? \App\Http\Controllers\Finance\FinanceVerificationController::invoiceUrl($invoice) : null;
        $remainingVal = (float) $invoice->remaining_balance;
    @endphp

    @if($isVoided)
        <div class="fin-watermark-void">فاتورة ملغاة</div>
    @endif

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'فاتورة رسوم دراسية',
        'subtitle' => 'بيان تفصيلي للرسوم والخصومات والضريبة وجدول الأقساط المستحقة',
        'docNumber' => $invoice->invoice_number,
        'academicYearLabel' => $invoice->academicYear?->name ?? '—',
        'statusLabel' => \App\Support\FinancePdfPresenter::invoiceStatusLabel($invoice->status),
        'statusBadge' => \App\Support\FinancePdfPresenter::invoiceStatusBadge($invoice->status),
    ])

    @if($isVoided && !empty($invoice->void_reason))
        <div class="fin-callout-danger">
            <strong>ملاحظة الإلغاء:</strong> تم إلغاء هذه الفاتورة — {{ $invoice->void_reason }}
        </div>
    @endif

    <table class="fin-meta-table">
        <tr>
            <td class="fin-meta-lbl">اسم الطالب</td>
            <td class="fin-meta-val bold">{{ $invoice->student?->user?->name ?? '—' }}</td>
            <td class="fin-meta-lbl">تاريخ الإصدار</td>
            <td class="fin-meta-val num text-right">{{ $invoice->issue_date?->format('Y-m-d') ?? '—' }}</td>
        </tr>
        <tr>
            <td class="fin-meta-lbl">الصف / الشعبة</td>
            <td class="fin-meta-val">
                {{ $invoice->enrollment?->division?->grade?->name ?? '—' }}
                @if($invoice->enrollment?->division?->name)
                    / {{ $invoice->enrollment->division->name }}
                @endif
            </td>
            <td class="fin-meta-lbl">خطة التقسيط</td>
            <td class="fin-meta-val">{{ $invoice->installmentPlan?->name ?? 'دفعة واحدة' }}</td>
        </tr>
        @if(!empty($setting->tax_registration_number) || $invoice->student?->user?->username)
            <tr>
                <td class="fin-meta-lbl">الرقم الأكاديمي</td>
                <td class="fin-meta-val num text-right">{{ $invoice->student?->user?->username ?? '—' }}</td>
                <td class="fin-meta-lbl">الرقم الضريبي</td>
                <td class="fin-meta-val num text-right">{{ !empty($setting->tax_registration_number) ? $setting->tax_registration_number : '—' }}</td>
            </tr>
        @endif
    </table>

    <div class="fin-section-title">تفاصيل البنود والرسوم</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 32px;">#</th>
                <th>البيان</th>
                <th class="text-left" style="width: 68px;">الكمية</th>
                <th class="text-left" style="width: 92px;">سعر الوحدة</th>
                <th class="text-left" style="width: 82px;">الخصم</th>
                <th class="text-left" style="width: 95px;">الضريبة</th>
                <th class="text-left" style="width: 96px;">الإجمالي ({{ $sym }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoice->items as $idx => $item)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $item->description }}</td>
                    <td class="num text-left">{{ number_format((float) $item->quantity, 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $item->unit_amount, 2) }}</td>
                    <td class="num text-left {{ (float) $item->discount_amount > 0 ? 'num-pos' : 'num-muted' }}">
                        {{ (float) $item->discount_amount > 0 ? number_format((float) $item->discount_amount, 2) : '—' }}
                    </td>
                    <td class="num text-left {{ (float) $item->tax_amount > 0 ? '' : 'num-muted' }}">
                        @if((float) $item->tax_amount > 0)
                            {{ number_format((float) $item->tax_amount, 2) }} ({{ number_format((float) $item->tax_rate, 0) }}%)
                        @else
                            —
                        @endif
                    </td>
                    <td class="num text-left bold">{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا توجد بنود رسوم مسجلة في هذه الفاتورة</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="fin-summary-split avoid-break">
        <tbody>
            <tr>
                <td style="width: 55%; padding-left: 12px;">
                    <div class="fin-callout" style="margin-top: 0;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="vertical-align: top; padding: 0;">
                                    <div class="fin-amount-words-lbl">المبلغ الصافي كتابةً:</div>
                                    <div class="fin-amount-words" style="margin-top: 3px;">{{ $invoiceWords }}</div>
                                    @if(!empty($setting->invoice_footer_notes))
                                        <div style="margin-top: 8px; padding-top: 6px; border-top: 1px dashed #cbd5e1; font-size: 8.5px; color: #475569;">
                                            {{ $setting->invoice_footer_notes }}
                                        </div>
                                    @endif
                                </td>
                                @if($invoiceVerifyUrl)
                                    <td style="width: 82px; text-align: left; vertical-align: middle; padding-right: 8px;">
                                        <div class="fin-qr-box">
                                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=75x75&data={{ urlencode($invoiceVerifyUrl) }}" alt="QR">
                                            <div class="fin-qr-caption">امسح للتحقق</div>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        </table>
                    </div>
                </td>
                <td style="width: 45%;">
                    <table class="fin-totals-box">
                        <tr>
                            <td class="tot-lbl">المجموع الفرعي</td>
                            <td class="tot-val num">{{ \App\Support\FinancePdfPresenter::money($invoice->subtotal, $sym) }}</td>
                        </tr>
                        <tr>
                            <td class="tot-lbl">إجمالي الخصومات</td>
                            <td class="tot-val num {{ (float) $invoice->discount_total > 0 ? 'num-pos' : 'num-muted' }}">
                                {{ (float) $invoice->discount_total > 0 ? '-' . \App\Support\FinancePdfPresenter::money($invoice->discount_total, $sym) : '—' }}
                            </td>
                        </tr>
                        @if((float) $invoice->tax_total > 0)
                            <tr>
                                <td class="tot-lbl">ضريبة القيمة المضافة (VAT)</td>
                                <td class="tot-val num">{{ \App\Support\FinancePdfPresenter::money($invoice->tax_total, $sym) }}</td>
                            </tr>
                        @endif
                        @if((float) $invoice->carry_forward_amount > 0)
                            <tr>
                                <td class="tot-lbl">رصيد مرحّل سابق</td>
                                <td class="tot-val num">{{ \App\Support\FinancePdfPresenter::money($invoice->carry_forward_amount, $sym) }}</td>
                            </tr>
                        @endif
                        <tr class="grand-row">
                            <td>الصافي المستحق</td>
                            <td class="num text-left">{{ \App\Support\FinancePdfPresenter::money($invoice->net_total, $sym) }}</td>
                        </tr>
                        <tr>
                            <td class="tot-lbl">إجمالي المدفوع</td>
                            <td class="tot-val num num-pos">{{ \App\Support\FinancePdfPresenter::money($invoice->paid_total, $sym) }}</td>
                        </tr>
                        <tr class="{{ $remainingVal > 0.009 ? 'remaining-row' : 'settled-row' }}">
                            <td>المتبقي للسداد</td>
                            <td class="num text-left">{{ \App\Support\FinancePdfPresenter::money($remainingVal, $sym) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>

    @if($invoice->installments->isNotEmpty())
        <div class="fin-section-title">جدول الأقساط وجدولة السداد</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 32px;">#</th>
                    <th>القسط</th>
                    <th class="text-center" style="width: 88px;">تاريخ الاستحقاق</th>
                    <th class="text-left" style="width: 90px;">مبلغ القسط</th>
                    <th class="text-left" style="width: 90px;">المدفوع</th>
                    <th class="text-left" style="width: 90px;">المتبقي</th>
                    <th class="text-center" style="width: 90px;">الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->installments as $inst)
                    <tr>
                        <td class="text-center num">{{ $inst->installment_number }}</td>
                        <td class="bold">{{ $inst->title }}</td>
                        <td class="text-center num">{{ $inst->due_date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="num text-left">{{ number_format((float) $inst->amount, 2) }}</td>
                        <td class="num text-left num-pos">{{ (float) $inst->paid_amount > 0 ? number_format((float) $inst->paid_amount, 2) : '—' }}</td>
                        <td class="num text-left {{ (float) $inst->remaining_amount > 0.009 ? 'num-neg bold' : 'num-muted' }}">
                            {{ number_format((float) $inst->remaining_amount, 2) }}
                        </td>
                        <td class="text-center">
                            <span class="fin-badge {{ \App\Support\FinancePdfPresenter::installmentStatusBadge($inst->status) }}">
                                {{ \App\Support\FinancePdfPresenter::installmentStatusLabel($inst->status) }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">الإجمالي</td>
                    <td class="num text-left">{{ number_format((float) $invoice->installments->sum('amount'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $invoice->installments->sum('paid_amount'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $invoice->installments->sum('remaining_amount'), 2) }}</td>
                    <td class="text-center">{{ $sym }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
