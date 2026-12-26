@extends('pdf.finance.layouts.report')

@section('title', 'خلاصة التخفيضات تفصيلي')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'خلاصة التخفيضات تفصيلي',
        'subtitle' => 'تحليل التخفيضات المقطوعة والنسبية على مستوى الصف والشعبة وتوزيع القواعد',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الفواتير قبل الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['gross_billed'] ?? 0, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'مقطوع معتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['fixed_approved'] ?? 0, $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'نسب معتمدة', 'value' => \App\Support\FinancePdfPresenter::money($t['percentage_approved'] ?? 0, $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي المعتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['approved_total'] ?? 0, $sym), 'sub' => ($t['effective_percent'] ?? 0) . '%', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الصافي بعد الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['net_after_discounts'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: التفصيل حسب الصف والشعبة</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الصف / الشعبة</th>
                <th class="text-center">المفوترون</th>
                <th class="text-center">المخفضون</th>
                <th class="text-center">التغطية %</th>
                <th class="text-left">قبل الخصم</th>
                <th class="text-left">مقطوع</th>
                <th class="text-left">نسب</th>
                <th class="text-left">إجمالي المعتمد</th>
                <th class="text-left">الصافي</th>
                <th class="text-center">نسبة الخصم</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_division'] ?? [] as $row)
                <tr>
                    <td class="bold">{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="text-center num">{{ $row['billed_students_count'] }}</td>
                    <td class="text-center num">{{ $row['discounted_students_count'] }}</td>
                    <td class="text-center num">{{ $row['coverage_percent'] }}%</td>
                    <td class="num text-left">{{ number_format((float) $row['gross_billed'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['fixed_approved'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['percentage_approved'], 2) }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $row['approved_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['net_after_discounts'], 2) }}</td>
                    <td class="text-center num">{{ $row['effective_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: توزيع القواعد على الصفوف</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>قاعدة / بند الخصم</th>
                <th>الصف</th>
                <th class="text-center">الطلاب</th>
                <th class="text-center">العدد</th>
                <th class="text-left">المعتمد ({{ $sym }})</th>
                <th class="text-left">المعلق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_rule_grade'] ?? [] as $rg)
                <tr>
                    <td class="bold">{{ $rg['rule_name'] }}</td>
                    <td>{{ $rg['grade_name'] }}</td>
                    <td class="text-center num">{{ $rg['students_count'] }}</td>
                    <td class="text-center num">{{ $rg['discounts_count'] }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $rg['approved_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $rg['pending_amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
