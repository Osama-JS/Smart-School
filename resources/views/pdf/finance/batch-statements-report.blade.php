@extends('pdf.finance.layouts.report')

@section('title', 'كشوفات حساب جماعية للطلاب')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $yearLabel = $academicYear?->name ?? 'جميع الأعوام';
    @endphp

    @forelse($report['students'] as $st)
        <div class="page-break">
            @include('pdf.finance.partials.header', [
                'design' => $design,
                'title' => 'كشف حساب طالب ومطالبة بالأقساط المستحقة',
                'academicYearLabel' => $yearLabel,
                'compact' => true,
            ])

            <table class="fin-meta-table">
                <tr>
                    <td class="fin-meta-lbl">اسم الطالب</td>
                    <td class="fin-meta-val bold">{{ $st['student_name'] }} <span class="num" style="font-weight: 400; color: #64748b;">({{ $st['username'] }})</span></td>
                    <td class="fin-meta-lbl">الصف / الشعبة</td>
                    <td class="fin-meta-val">{{ $st['grade_name'] }} / {{ $st['division_name'] }}</td>
                </tr>
                <tr>
                    <td class="fin-meta-lbl">ولي الأمر</td>
                    <td class="fin-meta-val">
                        {{ $st['parent_name'] }}
                        @if(!empty($st['parent_phone']))
                            — <span class="num">{{ $st['parent_phone'] }}</span>
                        @endif
                    </td>
                    <td class="fin-meta-lbl">الفواتير المرتبطة</td>
                    <td class="fin-meta-val num text-right">{{ !empty($st['invoice_numbers']) ? implode('، ', $st['invoice_numbers']) : '—' }}</td>
                </tr>
            </table>

            @include('pdf.finance.partials.kpi-strip', [
                'items' => [
                    ['label' => 'إجمالي الصافي', 'value' => \App\Support\FinancePdfPresenter::money($st['total_net'], $sym), 'tone' => 'brand', 'is_num' => true],
                    ['label' => 'الخصومات', 'value' => \App\Support\FinancePdfPresenter::money($st['total_discount'], $sym), 'tone' => 'slate', 'is_num' => true],
                    ['label' => 'المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($st['total_paid'], $sym), 'tone' => 'emerald', 'is_num' => true],
                    ['label' => 'المتبقي المستحق', 'value' => \App\Support\FinancePdfPresenter::money($st['total_remaining'], $sym), 'tone' => (float) $st['total_remaining'] > 0.009 ? 'rose' : 'emerald', 'is_num' => true],
                ],
            ])

            <div class="fin-section-title">تفاصيل الأقساط</div>
            <table class="fin-table">
                <thead>
                    <tr>
                        <th style="width: 110px;">الفاتورة</th>
                        <th>القسط</th>
                        <th class="text-center" style="width: 84px;">تاريخ الاستحقاق</th>
                        <th class="text-left" style="width: 84px;">المبلغ</th>
                        <th class="text-left" style="width: 84px;">المدفوع</th>
                        <th class="text-left" style="width: 84px;">المتبقي</th>
                        <th class="text-center" style="width: 86px;">الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($st['installments'] as $inst)
                        <tr>
                            <td class="num text-right">{{ $inst['invoice_number'] }}</td>
                            <td class="bold">{{ $inst['installment_number'] }}. {{ $inst['title'] }}</td>
                            <td class="text-center num">{{ $inst['due_date'] }}</td>
                            <td class="num text-left">{{ number_format((float) $inst['amount'], 2) }}</td>
                            <td class="num text-left num-pos">{{ (float) $inst['paid_amount'] > 0 ? number_format((float) $inst['paid_amount'], 2) : '—' }}</td>
                            <td class="num text-left {{ (float) $inst['remaining_amount'] > 0.009 ? 'num-neg bold' : 'num-muted' }}">
                                {{ number_format((float) $inst['remaining_amount'], 2) }}
                            </td>
                            <td class="text-center">
                                <span class="fin-badge {{ \App\Support\FinancePdfPresenter::installmentStatusBadge($inst['status']) }}">
                                    {{ \App\Support\FinancePdfPresenter::installmentStatusLabel($inst['status']) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-row">لا توجد أقساط تفصيلية</td></tr>
                    @endforelse
                </tbody>
            </table>

            <div class="fin-callout">
                يُرجى التكرم بسداد المبالغ المستحقة في المواعيد المحددة ومراجعة قسم الحسابات عند الاستفسار.
            </div>

            @include('pdf.finance.partials.footer', [
                'design' => $design,
                'showSignatures' => false,
            ])
        </div>
    @empty
        @include('pdf.finance.partials.header', [
            'design' => $design,
            'title' => 'كشوفات حساب جماعية للطلاب',
            'academicYearLabel' => $yearLabel,
        ])
        <div class="fin-callout text-center" style="padding: 24px;">
            لا توجد كشوفات طلاب مطابقة للمعايير المحددة.
        </div>
    @endforelse
@endsection
