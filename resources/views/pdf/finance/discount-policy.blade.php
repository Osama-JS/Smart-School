@extends('pdf.finance.layouts.report')

@section('title', 'لائحة وخطة التخفيضات - ' . ($year?->name ?? ''))

@section('content')
    @php
        $symbol = $setting->currency_symbol ?? 'ريال';
        $stackLabels = [
            'highest_only' => 'الأعلى فقط (بدون جمع)',
            'additive' => 'تراكمي جمعي',
            'compounded' => 'تراكمي متتابع',
        ];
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
        'title' => 'لائحة وخطة التخفيضات والمنح',
        'subtitle' => 'السياسات المعتمدة وسقوف الميزانيات وشرائح الإخوة وبنود الخصومات للعام الدراسي',
        'academicYearLabel' => $year?->name ?? '—',
        'filtersSummary' => ["العملة: {$symbol}"],
        'compact' => true,
    ])

    @if($discountPlans->isNotEmpty())
        <div class="fin-section-title">أولاً: خطط وسياسات التخفيضات المعتمدة</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th>الخطة</th>
                    <th class="text-center">سياسة التراكم</th>
                    <th class="text-center">سقف الطالب</th>
                    <th class="text-left">الميزانية السنوية</th>
                    <th class="text-left">المستهلك</th>
                    <th class="text-left">المتبقي</th>
                    <th>البنود المرتبطة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($discountPlans as $plan)
                    @php $usage = $budgetUsages[$plan->id] ?? []; @endphp
                    <tr>
                        <td>
                            <span class="bold">{{ $plan->name }}</span>
                            @if($plan->is_default)
                                &nbsp;<span class="fin-badge badge-success">افتراضية</span>
                            @endif
                        </td>
                        <td class="text-center">{{ $stackLabels[$plan->stacking_policy] ?? $plan->stacking_policy }}</td>
                        <td class="text-center num">
                            @if($plan->max_total_discount_percent) {{ $plan->max_total_discount_percent }}% @endif
                            @if($plan->max_total_discount_amount) / {{ number_format((float) $plan->max_total_discount_amount, 2) }} {{ $symbol }} @endif
                            @if(!$plan->max_total_discount_percent && !$plan->max_total_discount_amount) غير محدد @endif
                        </td>
                        <td class="num text-left">{{ $plan->budget_cap ? number_format((float) $plan->budget_cap, 2) . ' ' . $symbol : 'مفتوحة' }}</td>
                        <td class="num text-left">{{ number_format((float) ($usage['approved_used'] ?? 0), 2) }}</td>
                        <td class="num text-left bold">{{ isset($usage['remaining']) && $usage['remaining'] !== null ? number_format((float) $usage['remaining'], 2) : '—' }}</td>
                        <td>
                            @foreach($plan->planRules as $pr)
                                {{ $pr->discountRule?->name }}
                                @if($pr->override_value !== null)
                                    (<span class="num">{{ $pr->override_value }}</span>)
                                @endif
                                @if(!$loop->last) ، @endif
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="fin-section-title">ثانياً: دليل بنود التخفيضات وشرائح الإخوة</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>البند</th>
                <th class="text-center">الفئة</th>
                <th class="text-center">القيمة / الشرائح</th>
                <th>الرسوم المستهدفة</th>
                <th class="text-center">فترة الصلاحية</th>
                <th class="text-center">التطبيق / التراكم</th>
                <th class="text-center">يتطلب اعتماداً</th>
            </tr>
        </thead>
        <tbody>
            @foreach($discountRules as $rule)
                <tr>
                    <td class="bold">{{ $rule->name }}</td>
                    <td class="text-center"><span class="fin-badge badge-info">{{ $kindLabels[$rule->rule_kind] ?? $rule->rule_kind }}</span></td>
                    <td class="text-center">
                        @if(!empty($rule->sibling_tiers))
                            @foreach($rule->sibling_tiers as $t)
                                الأخ {{ $t['rank'] }}: <strong class="num">{{ $t['value'] }}%</strong>
                                @if(!$loop->last) | @endif
                            @endforeach
                        @else
                            <strong class="num">{{ $rule->value }} {{ $rule->type === 'percentage' ? '%' : $symbol }}</strong>
                        @endif
                    </td>
                    <td>
                        @if(!empty($rule->applicable_fee_type_ids))
                            {{ implode('، ', array_filter(array_map(fn($id) => $feeTypesMap[$id] ?? null, $rule->applicable_fee_type_ids))) }}
                        @else
                            كل البنود القابلة للخصم
                        @endif
                    </td>
                    <td class="text-center num">
                        @if($rule->valid_from || $rule->valid_until)
                            {{ $rule->valid_from?->format('Y-m-d') ?? '…' }} إلى {{ $rule->valid_until?->format('Y-m-d') ?? '…' }}
                        @else
                            طوال العام
                        @endif
                    </td>
                    <td class="text-center">{{ $rule->auto_apply ? 'تلقائي' : 'يدوي' }} / {{ $rule->is_stackable ? 'قابل للجمع' : 'منفرد' }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $rule->requires_approval ? 'badge-warning' : 'badge-neutral' }}">
                            {{ $rule->requires_approval ? 'نعم' : 'لا' }}
                        </span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
