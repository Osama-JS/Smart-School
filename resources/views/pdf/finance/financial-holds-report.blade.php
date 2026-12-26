@extends('pdf.finance.layouts.report')

@section('title', 'تقرير الحجب المالي والاستثناءات')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
        $statusLabels = [
            'blocked' => 'محجوب حالياً',
            'active_override' => 'استثناء ساري',
            'expired_override' => 'استثناء منتهي',
        ];
        $statusBadges = [
            'blocked' => 'badge-danger',
            'active_override' => 'badge-success',
            'expired_override' => 'badge-warning',
        ];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير الحجب المالي والاستثناءات',
        'subtitle' => 'حصر الطلاب المحجوبين مالياً وأصحاب الاستثناءات السارية والمنتهية',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'filtersSummary' => ['إجمالي السجلات: ' . ($s['total_count'] ?? 0), "العملة: {$sym}"],
        'brandColor' => '#cc2b2b',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'محجوبون حالياً', 'value' => number_format((int) ($s['blocked_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'استثناءات سارية', 'value' => number_format((int) ($s['active_override_count'] ?? 0)), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'استثناءات منتهية', 'value' => number_format((int) ($s['expired_override_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي المتأخر', 'value' => \App\Support\FinancePdfPresenter::money($s['total_overdue_amount'] ?? 0, $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($s['total_remaining_balance'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th class="text-center">الحالة</th>
                <th class="text-left">المتأخر</th>
                <th class="text-left">المتبقي الكلي</th>
                <th>مانح الاستثناء</th>
                <th class="text-center">انتهاء الاستثناء</th>
                <th>السبب</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} @if($row['parent_phone']) (<span class="num">{{ $row['parent_phone'] }}</span>)@endif</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $statusBadges[$row['hold_status']] ?? 'badge-neutral' }}">
                            {{ $statusLabels[$row['hold_status']] ?? $row['hold_status'] }}
                        </span>
                    </td>
                    <td class="num text-left bold num-neg">{{ number_format((float) $row['overdue_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['remaining_balance'], 2) }}</td>
                    <td>{{ $row['override_by_name'] }}</td>
                    <td class="num text-center">{{ $row['override_until'] }}</td>
                    <td>{{ $row['override_reason'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد حالات حجب أو استثناءات مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
