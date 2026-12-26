@extends('pdf.finance.layouts.report')

@section('title', 'تقرير موازنة الخصومات والمنح والكفالات')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير موازنة الخصومات والمنح والكفالات',
        'subtitle' => 'تحليل استهلاك سقوف خطط التخفيض وموازنات الجهات المانحة',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'filtersSummary' => [
            'خطة التخفيضات: ' . ($s['discount_plan_name'] ?? 'غير محددة'),
            "العملة: {$sym}",
        ],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الخصومات المعتمدة', 'value' => \App\Support\FinancePdfPresenter::money($s['discounts_total'], $sym), 'sub' => $s['discount_percent_of_gross'] . '% من الإجمالي', 'tone' => 'amber', 'is_num' => true],
            ['label' => 'سقف خطة التخفيضات', 'value' => $s['discount_plan_budget_cap'] ? \App\Support\FinancePdfPresenter::money($s['discount_plan_budget_cap'], $sym) : 'غير محدد', 'tone' => 'slate', 'is_num' => (bool) $s['discount_plan_budget_cap']],
            ['label' => 'سقوف الجهات المانحة', 'value' => \App\Support\FinancePdfPresenter::money($s['sponsors_cap_total'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'الكفالات الممنوحة', 'value' => \App\Support\FinancePdfPresenter::money($s['sponsors_sponsored_total'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'المحصّل من الجهات', 'value' => \App\Support\FinancePdfPresenter::money($s['sponsors_paid_total'], $sym), 'tone' => 'emerald', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: توزيع الخصومات المعتمدة حسب القاعدة</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>قاعدة / عنوان الخصم</th>
                <th class="text-center" style="width: 80px;">العدد</th>
                <th class="text-left" style="width: 120px;">الإجمالي ({{ $sym }})</th>
                <th class="text-center" style="width: 110px;">النسبة من الخصومات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['discounts_by_rule'] as $row)
                <tr>
                    <td class="bold">{{ $row['rule_name'] }}</td>
                    <td class="text-center num">{{ $row['discounts_count'] }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['total_amount'], 2) }}</td>
                    <td class="text-center num">{{ $row['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-row">لا توجد خصومات معتمدة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: موازنة سقوف الجهات المانحة والمنح</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الجهة المانحة</th>
                <th class="text-center" style="width: 62px;">الطلاب</th>
                <th class="text-left">السقف السنوي</th>
                <th class="text-left">الكفالات الممنوحة</th>
                <th class="text-left">المحصّل</th>
                <th class="text-left">المتبقي</th>
                <th class="text-left">المتاح من السقف</th>
                <th class="text-center" style="width: 82px;">نسبة الاستهلاك</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['sponsors'] as $sp)
                <tr>
                    <td class="bold">{{ $sp['name'] }}</td>
                    <td class="text-center num">{{ $sp['students_count'] }}</td>
                    <td class="num text-left">{{ $sp['annual_budget_cap'] !== null ? number_format((float) $sp['annual_budget_cap'], 2) : 'غير محدد' }}</td>
                    <td class="num text-left">{{ number_format((float) $sp['sponsored_amount'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $sp['paid_amount'], 2) }}</td>
                    <td class="num text-left {{ (float) $sp['remaining_amount'] > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $sp['remaining_amount'], 2) }}</td>
                    <td class="num text-left">{{ $sp['budget_remaining'] !== null ? number_format((float) $sp['budget_remaining'], 2) : '—' }}</td>
                    <td class="text-center num bold">{{ $sp['utilization_percent'] !== null ? $sp['utilization_percent'] . '%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد جهات مانحة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
