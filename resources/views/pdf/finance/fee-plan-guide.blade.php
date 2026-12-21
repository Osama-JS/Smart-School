<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>دليل وخطة الرسوم الدراسية - {{ $year?->name ?? '' }}</title>
    <style>
        body { font-family: 'DejaVu Sans', 'Tajawal', sans-serif; direction: rtl; color: #1e293b; font-size: 11px; margin: 0; padding: 14px; }
        .title { background: {{ $design['default_brand_color'] ?? '#059669' }}; color: #fff; text-align: center; padding: 9px; border-radius: 6px; font-size: 15px; font-weight: bold; margin-bottom: 12px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.data th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px; text-align: center; font-size: 10.5px; }
        table.data td { border: 1px solid #e2e8f0; padding: 5px 6px; text-align: center; font-size: 10.5px; }
        table.data td.grade { text-align: right; font-weight: bold; }
        .section-title { font-weight: bold; font-size: 12px; margin: 12px 0 6px; color: #0f172a; }
        .footer { margin-top: 16px; text-align: center; font-size: 10px; color: #64748b; }
    </style>
</head>
<body>
    <div class="title">دليل وخطة الرسوم الدراسية — {{ $design['school_name'] ?? '' }} / {{ $design['branch_name'] ?? '' }} ({{ $year?->name ?? '' }})</div>

    <div class="section-title">1. جدول تسعيرة الصفوف حسب بنود الرسوم ({{ $setting->currency_symbol }})</div>
    <table class="data">
        <thead>
            <tr>
                <th>الصف الدراسي</th>
                @foreach($feeTypes as $ft)
                    <th>
                        {{ $ft->name }}
                        <div style="font-size:8.5px;font-weight:normal;color:#64748b;">
                            {{ $ft->is_discountable ? 'قابل للخصم' : 'غير قابل للخصم' }}
                            @if($ft->student_scope === 'new_only') • مستجد فقط @endif
                            @if($ft->student_scope === 'transport_only') • مشترك نقل @endif
                        </div>
                    </th>
                @endforeach
                <th>الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($grades as $grade)
                @php $rowSum = 0; @endphp
                <tr>
                    <td class="grade">{{ $grade->name }} <span style="font-weight:normal;color:#64748b;font-size:9px;">({{ $grade->section?->name ?? '' }})</span></td>
                    @foreach($feeTypes as $ft)
                        @php
                            $val = (float) ($matrix[$grade->id][$ft->id] ?? 0);
                            $rowSum += $val;
                        @endphp
                        <td>{{ $val > 0 ? number_format($val, 2) : '—' }}</td>
                    @endforeach
                    <td><strong>{{ number_format($rowSum, 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($installmentPlans->isNotEmpty())
        <div class="section-title">2. خطط التقسيط ومواعيد الاستحقاق</div>
        <table class="data">
            <thead>
                <tr>
                    <th>الخطة</th>
                    <th>الأقساط والنسب ومواعيد الاستحقاق</th>
                </tr>
            </thead>
            <tbody>
                @foreach($installmentPlans as $plan)
                    <tr>
                        <td class="grade">{{ $plan->name }} {{ $plan->is_default ? '(افتراضية)' : '' }}</td>
                        <td style="text-align:right;">
                            @foreach($plan->items as $item)
                                {{ $item->installment_number }}. {{ $item->title }}: <strong>{{ $item->percentage }}%</strong>
                                ({{ $item->due_date?->format('Y-m-d') ?? 'حسب تاريخ الإصدار' }})@if(!$loop->last) — @endif
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($discountRules->isNotEmpty())
        <div class="section-title">3. سياسات الخصومات والمنح</div>
        <table class="data">
            <thead>
                <tr><th>الخصم</th><th>النوع</th><th>القيمة</th><th>ملاحظة</th></tr>
            </thead>
            <tbody>
                @foreach($discountRules as $rule)
                    <tr>
                        <td class="grade">{{ $rule->name }}</td>
                        <td>{{ $rule->rule_kind }}</td>
                        <td><strong>{{ $rule->value }} {{ $rule->type === 'percentage' ? '%' : $setting->currency_symbol }}</strong></td>
                        <td>يُطبق على البنود القابلة للخصم فقط</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">{{ $design['footer_notice'] ?? '' }} — طُبع بتاريخ {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
