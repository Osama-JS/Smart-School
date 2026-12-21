<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>لائحة وخطة التخفيضات - {{ $year?->name ?? '' }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 15px; font-weight: bold; margin-bottom: 12px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: center; font-size: 10px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; text-align: center; font-size: 10px; }
        table.data td.right { text-align: right; }
        .section-title { font-weight: bold; font-size: 12px; margin: 12px 0 6px; color: #0f172a; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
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

    <div class="title">
        لائحة وخطة التخفيضات والمنح — {{ $design['school_name'] ?? '' }} / {{ $design['branch_name'] ?? '' }} ({{ $year?->name ?? '' }})
    </div>

    @if($discountPlans->isNotEmpty())
        <div class="section-title">1. خطط وسياسات التخفيضات المعتمدة</div>
        <table class="data">
            <thead>
                <tr>
                    <th>الخطة</th>
                    <th>سياسة التراكم</th>
                    <th>سقف الطالب</th>
                    <th>الميزانية السنوية</th>
                    <th>المستهلك</th>
                    <th>المتبقي</th>
                    <th>البنود المرتبطة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($discountPlans as $plan)
                    @php $usage = $budgetUsages[$plan->id] ?? []; @endphp
                    <tr>
                        <td class="right"><strong>{{ $plan->name }}</strong> {{ $plan->is_default ? '(افتراضية)' : '' }}</td>
                        <td>{{ $stackLabels[$plan->stacking_policy] ?? $plan->stacking_policy }}</td>
                        <td>
                            @if($plan->max_total_discount_percent) {{ $plan->max_total_discount_percent }}% @endif
                            @if($plan->max_total_discount_amount) / {{ number_format((float)$plan->max_total_discount_amount, 2) }} {{ $symbol }} @endif
                            @if(!$plan->max_total_discount_percent && !$plan->max_total_discount_amount) غير محدد @endif
                        </td>
                        <td>{{ $plan->budget_cap ? number_format((float)$plan->budget_cap, 2) . ' ' . $symbol : 'مفتوحة' }}</td>
                        <td>{{ number_format((float)($usage['approved_used'] ?? 0), 2) }}</td>
                        <td>{{ isset($usage['remaining']) && $usage['remaining'] !== null ? number_format((float)$usage['remaining'], 2) : '—' }}</td>
                        <td class="right">
                            @foreach($plan->planRules as $pr)
                                {{ $pr->discountRule?->name }}
                                @if($pr->override_value !== null)
                                    ({{ $pr->override_value }})
                                @endif
                                @if(!$loop->last) ، @endif
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-title">2. دليل بنود التخفيضات وشرائح الإخوة</div>
    <table class="data">
        <thead>
            <tr>
                <th>البند</th>
                <th>الفئة</th>
                <th>القيمة / الشرائح</th>
                <th>الرسوم المستهدفة</th>
                <th>فترة الصلاحية</th>
                <th>التطبيق / التراكم</th>
                <th>يتطلب اعتماداً</th>
            </tr>
        </thead>
        <tbody>
            @foreach($discountRules as $rule)
                <tr>
                    <td class="right"><strong>{{ $rule->name }}</strong></td>
                    <td>{{ $kindLabels[$rule->rule_kind] ?? $rule->rule_kind }}</td>
                    <td>
                        @if(!empty($rule->sibling_tiers))
                            @foreach($rule->sibling_tiers as $t)
                                الأخ {{ $t['rank'] }}: <strong>{{ $t['value'] }}%</strong>
                                @if(!$loop->last) | @endif
                            @endforeach
                        @else
                            <strong>{{ $rule->value }} {{ $rule->type === 'percentage' ? '%' : $symbol }}</strong>
                        @endif
                    </td>
                    <td>
                        @if(!empty($rule->applicable_fee_type_ids))
                            {{ implode('، ', array_filter(array_map(fn($id) => $feeTypesMap[$id] ?? null, $rule->applicable_fee_type_ids))) }}
                        @else
                            كل البنود القابلة للخصم
                        @endif
                    </td>
                    <td>
                        @if($rule->valid_from || $rule->valid_until)
                            {{ $rule->valid_from?->format('Y-m-d') ?? '…' }} إلى {{ $rule->valid_until?->format('Y-m-d') ?? '…' }}
                        @else
                            طوال العام
                        @endif
                    </td>
                    <td>{{ $rule->auto_apply ? 'تلقائي' : 'يدوي' }} / {{ $rule->is_stackable ? 'قابل للجمع' : 'منفرد' }}</td>
                    <td>{{ $rule->requires_approval ? 'نعم' : 'لا' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
