@extends('pdf.finance.layouts.report')

@section('title', 'كشف دفعة إنزال الرسوم - ' . $batch->batch_number)

@section('content')
    @php
        $symbol = $setting->currency_symbol ?? 'ريال';
        $modeLabel = $batch->mode === 'annual' ? 'إنزال رسوم أساسية' : 'إنزال بند إضافي (' . ($batch->feeType?->name ?? '') . ')';
        $statusMap = [
            'completed' => 'مكتملة',
            'partially_reversed' => 'تراجع جزئي',
            'reversed' => 'متراجع عنها',
        ];
        $statusBadges = [
            'completed' => 'badge-success',
            'partially_reversed' => 'badge-warning',
            'reversed' => 'badge-danger',
        ];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف دفعة إنزال الرسوم الدراسية',
        'subtitle' => $modeLabel,
        'docNumber' => $batch->batch_number,
        'academicYearLabel' => $batch->academicYear?->name ?? '—',
        'statusLabel' => $statusMap[$batch->status] ?? $batch->status,
        'statusBadge' => $statusBadges[$batch->status] ?? 'badge-neutral',
        'compact' => true,
    ])

    @if($batch->reversal_reason)
        <div class="fin-callout-danger">
            <strong>سبب التراجع:</strong> {{ $batch->reversal_reason }}
            ({{ $batch->reversedBy?->name ?? '' }} — <span class="num">{{ $batch->reversed_at?->format('Y-m-d H:i') }}</span>)
        </div>
    @endif

    <table class="fin-meta-table">
        <tr>
            <td class="fin-meta-lbl">تاريخ الإصدار</td>
            <td class="fin-meta-val num text-right">{{ $batch->issue_date?->format('Y-m-d') ?? '—' }}</td>
            <td class="fin-meta-lbl">نسبة الاحتساب</td>
            <td class="fin-meta-val num text-right bold">{{ number_format((float) $batch->proration_percent, 0) }}%</td>
        </tr>
        <tr>
            <td class="fin-meta-lbl">النطاق</td>
            <td class="fin-meta-val">{{ $batch->scope_summary ?? '—' }}</td>
            <td class="fin-meta-lbl">المنفّذ</td>
            <td class="fin-meta-val">{{ $batch->creator?->name ?? '—' }}</td>
        </tr>
    </table>

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الطلاب المستهدفون', 'value' => number_format((int) $batch->target_count), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الفواتير المُصدرة', 'value' => number_format((int) $batch->created_count), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الفواتير المُحدَّثة', 'value' => number_format((int) $batch->updated_count), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'المتخطون', 'value' => number_format((int) $batch->skipped_count), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الدفعة', 'value' => \App\Support\FinancePdfPresenter::money($batch->total_amount, $symbol), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 26px;">#</th>
                <th>رقم الفاتورة</th>
                <th>اسم الطالب</th>
                <th>الصف / الشعبة</th>
                <th class="text-left">قبل الخصم</th>
                <th class="text-left">الخصومات</th>
                <th class="text-left">الضريبة</th>
                <th class="text-left">الصافي</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($batch->invoices as $idx => $inv)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="num text-right bold">{{ $inv->invoice_number }}</td>
                    <td class="bold">{{ $inv->student?->user?->name ?? ('طالب #' . $inv->student_id) }}</td>
                    <td>{{ $inv->enrollment?->division?->grade?->name ?? '—' }} / {{ $inv->enrollment?->division?->name ?? '—' }}</td>
                    <td class="num text-left">{{ number_format((float) $inv->subtotal, 2) }}</td>
                    <td class="num text-left {{ (float) $inv->discount_total > 0 ? 'num-pos' : 'num-muted' }}">{{ number_format((float) $inv->discount_total, 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $inv->tax_total, 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $inv->net_total, 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $inv->paid_total, 2) }}</td>
                    <td class="num text-left {{ (float) $inv->remaining_balance > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $inv->remaining_balance, 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::invoiceStatusBadge($inv->status) }}">
                            {{ \App\Support\FinancePdfPresenter::invoiceStatusLabel($inv->status) }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="empty-row">لا توجد فواتير مستقلة مرتبطة بهذه الدفعة (قد تكون بنوداً مضافة على فواتير قائمة).</td>
                </tr>
            @endforelse
        </tbody>
        @if($batch->invoices->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي الكلي للفواتير</td>
                    <td class="num text-left">{{ number_format((float) $batch->invoices->sum('subtotal'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $batch->invoices->sum('discount_total'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $batch->invoices->sum('tax_total'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $batch->invoices->sum('net_total'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $batch->invoices->sum('paid_total'), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $batch->invoices->sum('remaining_balance'), 2) }}</td>
                    <td class="text-center">{{ $symbol }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', [
        'design' => $design,
        'signatures' => [
            ['title' => 'المحاسب / منفذ الإنزال', 'name' => $batch->creator?->name ?? ''],
            ['title' => 'المدير المالي', 'name' => ''],
            ['title' => 'اعتماد الإدارة والختم', 'name' => '', 'is_stamp_box' => true],
        ],
    ])
@endsection
