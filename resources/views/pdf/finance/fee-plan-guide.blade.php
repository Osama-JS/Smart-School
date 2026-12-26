@extends('pdf.finance.layouts.report')

@section('title', 'دليل وخطة الرسوم الدراسية - ' . ($year?->name ?? ''))

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $kindLabels = [
            'manual' => 'يدوي',
            'sibling' => 'إخوة',
            'staff_child' => 'أبناء الموظفين',
            'merit' => 'تفوق دراسي',
            'early_payment' => 'سداد مبكر',
        ];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'دليل وخطة الرسوم الدراسية',
        'subtitle' => 'تسعيرة الصفوف حسب بنود الرسوم وخطط التقسيط وسياسات الخصومات المعتمدة',
        'academicYearLabel' => $year?->name ?? '—',
        'filtersSummary' => ["العملة: {$sym}"],
        'compact' => true,
    ])

    <div class="fin-section-title">أولاً: جدول تسعيرة الصفوف حسب بنود الرسوم ({{ $sym }})</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الصف الدراسي</th>
                @foreach($feeTypes as $ft)
                    <th class="text-center">
                        {{ $ft->name }}
                        <div style="font-size: 7px; font-weight: normal; color: #cbd5e1; margin-top: 1px;">
                            {{ $ft->is_discountable ? 'قابل للخصم' : 'غير قابل للخصم' }}
                            @if($ft->student_scope === 'new_only') • مستجد @endif
                            @if($ft->student_scope === 'transport_only') • نقل @endif
                        </div>
                    </th>
                @endforeach
                <th class="text-left">الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($grades as $grade)
                @php $rowSum = 0; @endphp
                <tr>
                    <td>
                        <span class="bold">{{ $grade->name }}</span>
                        @if($grade->section?->name)
                            <span style="color: #64748b; font-size: 8px;">({{ $grade->section->name }})</span>
                        @endif
                    </td>
                    @foreach($feeTypes as $ft)
                        @php
                            $val = (float) ($matrix[$grade->id][$ft->id] ?? 0);
                            $rowSum += $val;
                        @endphp
                        <td class="num text-center {{ $val > 0 ? '' : 'num-muted' }}">{{ $val > 0 ? number_format($val, 2) : '—' }}</td>
                    @endforeach
                    <td class="num text-left bold">{{ number_format($rowSum, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($installmentPlans->isNotEmpty())
        <div class="fin-section-title">ثانياً: خطط التقسيط ومواعيد الاستحقاق</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th style="width: 24%;">الخطة</th>
                    <th>الأقساط والنسب ومواعيد الاستحقاق</th>
                </tr>
            </thead>
            <tbody>
                @foreach($installmentPlans as $plan)
                    <tr>
                        <td>
                            <span class="bold">{{ $plan->name }}</span>
                            @if($plan->is_default)
                                &nbsp;<span class="fin-badge badge-success">افتراضية</span>
                            @endif
                        </td>
                        <td>
                            @foreach($plan->items as $item)
                                {{ $item->installment_number }}. {{ $item->title }}: <strong class="num">{{ $item->percentage }}%</strong>
                                (<span class="num">{{ $item->due_date?->format('Y-m-d') ?? 'حسب تاريخ الإصدار' }}</span>)@if(!$loop->last) — @endif
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($discountRules->isNotEmpty())
        <div class="fin-section-title">ثالثاً: سياسات الخصومات والمنح</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th>الخصم</th>
                    <th class="text-center">الفئة</th>
                    <th class="text-center">القيمة</th>
                    <th>ملاحظة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($discountRules as $rule)
                    <tr>
                        <td class="bold">{{ $rule->name }}</td>
                        <td class="text-center"><span class="fin-badge badge-info">{{ $kindLabels[$rule->rule_kind] ?? $rule->rule_kind }}</span></td>
                        <td class="text-center num bold">{{ $rule->value }} {{ $rule->type === 'percentage' ? '%' : $sym }}</td>
                        <td>يُطبق على البنود القابلة للخصم فقط</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
