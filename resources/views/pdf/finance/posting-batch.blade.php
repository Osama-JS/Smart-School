@extends('pdf.finance.layouts.report')

@section('title', 'كشف إقفال الصندوق والترحيل - ' . $batch->batch_number)

@section('content')
    @php $sym = $setting->currency_symbol ?? 'ريال'; @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف إقفال الصندوق والترحيل اليومي',
        'subtitle' => 'تصفية وترحيل سندات القبض والاسترداد المعتمدة ضمن دفعة الإقفال',
        'docNumber' => $batch->batch_number,
        'periodLabel' => $batch->batch_date?->format('Y-m-d') ?? '—',
        'filtersSummary' => ["عدد السندات: {$batch->payments_count}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'نقدي', 'value' => \App\Support\FinancePdfPresenter::money($batch->total_cash, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'تحويل بنكي', 'value' => \App\Support\FinancePdfPresenter::money($batch->total_bank_transfer, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'بطاقة / POS', 'value' => \App\Support\FinancePdfPresenter::money($batch->total_pos_card, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الاستردادات', 'value' => '-' . \App\Support\FinancePdfPresenter::money($batch->total_refunds, $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'صافي الإقفال', 'value' => \App\Support\FinancePdfPresenter::money($batch->net_total, $sym), 'tone' => 'emerald', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 28px;">#</th>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th class="text-center">النوع</th>
                <th class="text-center">الطريقة</th>
                <th>المرجع</th>
                <th class="text-center">التاريخ</th>
                <th>المحصّل</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($batch->payments as $idx => $p)
                @php $isRefund = strtolower((string) $p->direction) === 'refund'; @endphp
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="num text-right bold">{{ $p->receipt_number }}</td>
                    <td class="bold">{{ $p->student?->user?->name ?? '—' }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentDirectionBadge($p->direction) }}">
                            {{ \App\Support\FinancePdfPresenter::paymentDirectionLabel($p->direction) }}
                        </span>
                    </td>
                    <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($p->payment_method) }}</td>
                    <td class="num text-right">{{ $p->reference_no ?? '—' }}</td>
                    <td class="num text-center">{{ $p->payment_date?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $p->receivedBy?->name ?? '—' }}</td>
                    <td class="num text-left bold {{ $isRefund ? 'num-neg' : 'num-pos' }}">
                        {{ $isRefund ? '-' : '' }}{{ number_format((float) $p->amount, 2) }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد سندات ضمن دفعة الإقفال</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="8">صافي دفعة الإقفال ({{ $batch->payments_count }} سند)</td>
                <td class="num text-left">{{ \App\Support\FinancePdfPresenter::money($batch->net_total, $sym) }}</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', [
        'design' => $design,
        'signatures' => [
            ['title' => 'أمين الصندوق / المحصّل', 'name' => ''],
            ['title' => 'المراجع المالي', 'name' => $batch->postedBy?->name ?? ''],
            ['title' => 'اعتماد مدير الفرع والختم', 'name' => '', 'is_stamp_box' => true],
        ],
        'extraNotice' => $batch->posted_at ? ('أُقفل بتاريخ ' . $batch->posted_at->format('Y-m-d H:i')) : null,
    ])
@endsection
