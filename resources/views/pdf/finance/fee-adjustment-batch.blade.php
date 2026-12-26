@extends('pdf.finance.layouts.report')

@section('title', 'قرار رفع/خفض الرسوم - ' . $batch->batch_number)

@section('content')
    @php
        $symbol = $setting->currency_symbol ?? 'ريال';
        $dirLabel = $batch->direction === 'increase' ? 'رفع الرسوم' : 'خفض الرسوم';
        $valLabel = $batch->value . ' ' . ($batch->adjustment_type === 'percentage' ? '%' : $symbol);
        $scopeLabels = [
            'structures' => 'التسعيرات والخطط فقط',
            'invoices' => 'الفواتير الصادرة فقط',
            'both' => 'التسعيرات والفواتير معاً',
        ];
        $typeLabels = [
            'fee_structure' => 'تسعيرة صف',
            'fee_plan_item' => 'بند خطة رسوم',
            'student_invoice' => 'فاتورة طالب',
        ];
        $isReversed = $batch->status === 'reversed';
    @endphp

    @if($isReversed)
        <div class="fin-watermark-void">دفعة ملغاة</div>
    @endif

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => "قرار {$dirLabel} الدراسية",
        'subtitle' => "القيمة المعتمدة: {$valLabel}",
        'docNumber' => $batch->batch_number,
        'academicYearLabel' => $batch->academicYear?->name ?? '—',
        'statusLabel' => $isReversed ? 'متراجع عنها' : 'منفذة',
        'statusBadge' => $isReversed ? 'badge-danger' : 'badge-success',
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
            <td class="fin-meta-lbl">رقم القرار الإداري</td>
            <td class="fin-meta-val num text-right bold">{{ $batch->decision_ref ?? '—' }}</td>
            <td class="fin-meta-lbl">تاريخ السريان</td>
            <td class="fin-meta-val num text-right">{{ $batch->effective_date?->format('Y-m-d') ?? '—' }}</td>
        </tr>
        <tr>
            <td class="fin-meta-lbl">الهدف / النطاق</td>
            <td class="fin-meta-val">{{ $scopeLabels[$batch->target_scope] ?? $batch->target_scope }}</td>
            <td class="fin-meta-lbl">المنفّذ</td>
            <td class="fin-meta-val">{{ $batch->creator?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td class="fin-meta-lbl">السبب</td>
            <td class="fin-meta-val" colspan="3">{{ $batch->reason }}</td>
        </tr>
    </table>

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الإجمالي قبل التعديل', 'value' => \App\Support\FinancePdfPresenter::money($batch->total_before, $symbol), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الإجمالي بعد التعديل', 'value' => \App\Support\FinancePdfPresenter::money($batch->total_after, $symbol), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'صافي الفرق', 'value' => ((float) $batch->total_delta >= 0 ? '+' : '') . \App\Support\FinancePdfPresenter::money($batch->total_delta, $symbol), 'tone' => (float) $batch->total_delta >= 0 ? 'amber' : 'emerald', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">#</th>
                <th class="text-center" style="width: 110px;">نوع السجل</th>
                <th>الوصف</th>
                <th class="text-left" style="width: 100px;">المبلغ القديم</th>
                <th class="text-left" style="width: 100px;">المبلغ الجديد</th>
                <th class="text-left" style="width: 96px;">الفرق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($batch->items as $idx => $item)
                @php $delta = (float) $item->delta_amount; @endphp
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="text-center"><span class="fin-badge badge-info">{{ $typeLabels[$item->item_type] ?? $item->item_type }}</span></td>
                    <td>{{ $item->label }}</td>
                    <td class="num text-left">{{ number_format((float) $item->old_amount, 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $item->new_amount, 2) }}</td>
                    <td class="num text-left bold {{ $delta >= 0 ? 'num-neg' : 'num-pos' }}">
                        {{ $delta >= 0 ? '+' : '' }}{{ number_format($delta, 2) }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد بنود متأثرة.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', [
        'design' => $design,
        'signatures' => [
            ['title' => 'المحاسب / معدّ القرار', 'name' => $batch->creator?->name ?? ''],
            ['title' => 'المدير المالي', 'name' => ''],
            ['title' => 'اعتماد الإدارة العليا والختم', 'name' => '', 'is_stamp_box' => true],
        ],
    ])
@endsection
