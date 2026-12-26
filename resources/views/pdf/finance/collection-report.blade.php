@extends('pdf.finance.layouts.report')

@section('title', 'تقرير التحصيل المالي')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $periodLabel = ($fromDate ?: 'البداية') . ' إلى ' . ($toDate ?: 'اليوم');
        $paymentsCount = is_countable($report['payments']) ? count($report['payments']) : 0;
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير التحصيل المالي',
        'subtitle' => 'كشف تفصيلي بسندات القبض والاسترداد وإشعارات الدائن ضمن الفترة المحددة',
        'periodLabel' => $periodLabel,
        'filtersSummary' => ["عدد السندات: {$paymentsCount}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المقبوضات', 'value' => \App\Support\FinancePdfPresenter::money($report['total_receipts'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي الاستردادات', 'value' => \App\Support\FinancePdfPresenter::money($report['total_refunds'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إشعارات الدائن', 'value' => \App\Support\FinancePdfPresenter::money($report['total_credit_notes'], $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'صافي التحصيل', 'value' => \App\Support\FinancePdfPresenter::money($report['net_collected'], $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 32px;">#</th>
                <th style="width: 108px;">رقم السند</th>
                <th class="text-center" style="width: 78px;">التاريخ</th>
                <th>الطالب</th>
                <th class="text-center" style="width: 82px;">نوع السند</th>
                <th class="text-center" style="width: 96px;">طريقة الدفع</th>
                <th style="width: 92px;">المرجع</th>
                <th style="width: 118px;">المحصّل</th>
                <th class="text-left" style="width: 94px;">المبلغ ({{ $sym }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['payments'] as $idx => $p)
                @php $isRefund = strtolower((string) $p->direction) === 'refund'; @endphp
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="num text-right bold">{{ $p->receipt_number }}</td>
                    <td class="text-center num">{{ $p->payment_date?->format('Y-m-d') ?? '—' }}</td>
                    <td class="bold">{{ $p->student?->user?->name ?? '—' }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentDirectionBadge($p->direction) }}">
                            {{ \App\Support\FinancePdfPresenter::paymentDirectionLabel($p->direction) }}
                        </span>
                    </td>
                    <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($p->payment_method) }}</td>
                    <td class="num text-right">{{ $p->reference_no ?? '—' }}</td>
                    <td>{{ $p->receivedBy?->name ?? '—' }}</td>
                    <td class="num text-left bold {{ $isRefund ? 'num-neg' : 'num-pos' }}">
                        {{ $isRefund ? '-' : '' }}{{ number_format((float) $p->amount, 2) }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد سندات ضمن الفترة المحددة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="8">صافي التحصيل خلال الفترة ({{ $paymentsCount }} سند)</td>
                <td class="num text-left">{{ \App\Support\FinancePdfPresenter::money($report['net_collected'], $sym) }}</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
