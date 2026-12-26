@extends('pdf.finance.layouts.report')

@section('title', 'كشف الطلاب الذين ليس لديهم تخفيضات')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الطلاب الذين ليس لديهم تخفيضات',
        'subtitle' => 'حصر الطلاب المفوترين بدون أي تخفيض معتمد ومقارنة أرصدتهم',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'filtersSummary' => ['استبعاد المعلقين: ' . (!empty($excludePending) ? 'نعم' : 'لا'), "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الطلاب بدون تخفيض', 'value' => ($t['without_discounts_count'] ?? 0) . ' / ' . ($t['total_billed_students'] ?? 0), 'sub' => ($t['without_discounts_percent'] ?? 0) . '%', 'tone' => 'brand', 'is_num' => true],
            ['label' => 'لديهم طلب معلق فقط', 'value' => number_format((int) ($t['pending_only_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي الرسوم', 'value' => \App\Support\FinancePdfPresenter::money($t['gross_total'] ?? 0, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($t['paid_total'] ?? 0, $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['remaining_total'] ?? 0, $sym), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر</th>
                <th class="text-center">الجوال</th>
                <th class="text-center">الفواتير</th>
                <th class="text-left">الإجمالي</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">طلب معلق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }}</td>
                    <td class="num text-center">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="num text-center">{{ $row['invoice_numbers'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['gross_total'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['paid_total'], 2) }}</td>
                    <td class="num text-left bold {{ (float) $row['remaining_balance'] > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row['remaining_balance'], 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $row['has_pending_discount'] ? 'badge-warning' : 'badge-neutral' }}">
                            {{ $row['has_pending_discount'] ? 'نعم' : 'لا' }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">جميع الطلاب المفوترين لديهم تخفيضات معتمدة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
