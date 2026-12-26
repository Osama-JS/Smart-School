@extends('pdf.finance.layouts.report')

@section('title', 'كشف التخفيضات مختصر')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف التخفيضات مختصر',
        'subtitle' => 'ملخص التخفيضات المقطوعة والنسبية على مستوى الصف الدراسي ولكل طالب',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الرسوم قبل الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['gross_total'] ?? 0, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'مبالغ مقطوعة', 'value' => \App\Support\FinancePdfPresenter::money($t['fixed_total'] ?? 0, $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'تخفيضات نسب', 'value' => \App\Support\FinancePdfPresenter::money($t['percentage_total'] ?? 0, $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي التخفيضات', 'value' => \App\Support\FinancePdfPresenter::money($t['total_discounts'] ?? 0, $sym), 'sub' => ($t['effective_percent'] ?? 0) . '% نسبة فعلية', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الصافي بعد الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['net_total'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: الملخص حسب الصف الدراسي</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الصف الدراسي</th>
                <th class="text-center">عدد الطلاب</th>
                <th class="text-center">عدد التخفيضات</th>
                <th class="text-left">مبالغ مقطوعة</th>
                <th class="text-left">تخفيضات نسب</th>
                <th class="text-left">الإجمالي ({{ $sym }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_grade'] ?? [] as $g)
                <tr>
                    <td class="bold">{{ $g['grade_name'] }}</td>
                    <td class="text-center num">{{ $g['students_count'] }}</td>
                    <td class="text-center num">{{ $g['discounts_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $g['fixed_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $g['percentage_total'], 2) }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $g['total_discounts'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: الملخص لكل طالب</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th class="text-left">قبل الخصم</th>
                <th class="text-left">مبالغ مقطوعة</th>
                <th class="text-left">تخفيضات نسب</th>
                <th class="text-left">إجمالي الخصم</th>
                <th class="text-center">النسبة الفعلية</th>
                <th class="text-left">الصافي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] ?? [] as $s)
                <tr>
                    <td class="bold">{{ $s['student_name'] }}</td>
                    <td>{{ $s['grade_name'] }} / {{ $s['division_name'] }}</td>
                    <td class="num text-left">{{ number_format((float) $s['gross_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $s['fixed_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $s['percentage_total'], 2) }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $s['total_discounts'], 2) }}</td>
                    <td class="text-center num">{{ $s['effective_percent'] }}%</td>
                    <td class="num text-left bold">{{ number_format((float) $s['net_total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد سجلات</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
