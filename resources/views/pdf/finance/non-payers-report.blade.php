@extends('pdf.finance.layouts.report')

@section('title', 'كشف الطلاب الذين لم يدفعوا نهائياً')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $scope = !empty($overdueOnly)
            ? 'الطلاب الذين لم يسددوا أي مبلغ ولديهم أقساط متأخرة فقط'
            : 'جميع الطلاب ذوي الفواتير المستحقة ولم يُسجّل لهم أي سداد';
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الطلاب الذين لم يدفعوا نهائياً',
        'subtitle' => "نطاق الكشف: {$scope}",
        'filtersSummary' => ["العملة: {$sym}"],
        'brandColor' => '#cc2b2b',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'عدد الطلاب', 'value' => number_format((int) $t['students_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المستحق', 'value' => \App\Support\FinancePdfPresenter::money($t['total_billed'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي المتأخر', 'value' => \App\Support\FinancePdfPresenter::money($t['total_overdue'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'المحجوبون مالياً', 'value' => number_format((int) $t['blocked_count']), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 26px;">#</th>
                <th>الطالب</th>
                <th class="text-center">الرقم الأكاديمي</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر</th>
                <th class="text-center">جوال ولي الأمر</th>
                <th class="text-center">الفواتير</th>
                <th class="text-left">إجمالي المستحق</th>
                <th class="text-left">المتأخر</th>
                <th class="text-center">أقرب استحقاق</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="text-center num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }}</td>
                    <td class="text-center num">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="text-center num">{{ $row['invoices_count'] }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['total_billed'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['total_overdue'] > 0 ? 'num-neg bold' : 'num-muted' }}">{{ number_format((float) $row['total_overdue'], 2) }}</td>
                    <td class="text-center num">{{ $row['next_due_date'] ?: '—' }}</td>
                    <td class="text-center">
                        @if($row['is_result_blocked'])
                            <span class="fin-badge badge-danger">محجوب</span>
                        @elseif($row['total_overdue'] > 0)
                            <span class="fin-badge badge-warning">متأخر ({{ $row['max_days_overdue'] }} يوم)</span>
                        @else
                            <span class="fin-badge badge-neutral">غير متأخر</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">لا يوجد طلاب لم يدفعوا نهائياً ضمن المعايير المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
