@extends('pdf.finance.layouts.report')

@section('title', 'خلاصة التخفيضات مختصر')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
        $stLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];
        $stBadges = ['approved' => 'badge-success', 'pending' => 'badge-warning', 'rejected' => 'badge-danger'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'خلاصة التخفيضات مختصر',
        'subtitle' => 'توزيع إجمالي التخفيضات حسب التصنيف والحالة ونوع الخصم',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الفواتير قبل الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['branch_gross_total'] ?? 0, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المعتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['approved_total'] ?? 0, $sym), 'sub' => ($t['discount_of_gross_percent'] ?? 0) . '% من الإجمالي', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'تغطية الطلاب', 'value' => ($t['discounted_students_count'] ?? 0) . ' / ' . ($t['billed_students_count'] ?? 0), 'sub' => ($t['coverage_percent'] ?? 0) . '%', 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المعلق', 'value' => \App\Support\FinancePdfPresenter::money($t['pending_total'] ?? 0, $sym), 'tone' => 'amber', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: الخلاصة حسب تصنيف الخصم</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>التصنيف</th>
                <th class="text-center">الطلاب</th>
                <th class="text-center">العدد</th>
                <th class="text-left">مبالغ مقطوعة</th>
                <th class="text-left">تخفيضات نسب</th>
                <th class="text-left">إجمالي المعتمد</th>
                <th class="text-left">المعلق</th>
                <th class="text-center">الحصة %</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_kind'] ?? [] as $k)
                <tr>
                    <td class="bold">{{ $k['kind_label'] }}</td>
                    <td class="text-center num">{{ $k['students_count'] }}</td>
                    <td class="text-center num">{{ $k['discounts_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $k['fixed_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $k['percentage_amount'], 2) }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $k['approved_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $k['pending_amount'], 2) }}</td>
                    <td class="text-center num">{{ $k['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: الخلاصة حسب الحالة والنوع</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الحالة</th>
                <th class="text-center">عدد المقطوع</th>
                <th class="text-left">مبلغ المقطوع</th>
                <th class="text-center">عدد النسبي</th>
                <th class="text-left">مبلغ النسبي</th>
                <th class="text-center">إجمالي العدد</th>
                <th class="text-left">الإجمالي ({{ $sym }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['by_status_type'] ?? [] as $s)
                <tr>
                    <td>
                        <span class="fin-badge {{ $stBadges[$s['status']] ?? 'badge-neutral' }}">
                            {{ $stLabels[$s['status']] ?? $s['status'] }}
                        </span>
                    </td>
                    <td class="text-center num">{{ $s['fixed_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $s['fixed_amount'], 2) }}</td>
                    <td class="text-center num">{{ $s['percentage_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $s['percentage_amount'], 2) }}</td>
                    <td class="text-center num">{{ $s['total_count'] }}</td>
                    <td class="num text-left bold">{{ number_format((float) $s['total_amount'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
