@extends('pdf.finance.layouts.report')

@section('title', 'كشف المتبقي من الرسوم الدراسية')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $scope = !empty($overdueOnly) ? 'الطلاب ذوو الأقساط المتأخرة فقط' : 'جميع الطلاب ذوي الأرصدة المتبقية';
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف المتبقي من الرسوم الدراسية',
        'subtitle' => "نطاق الكشف: {$scope}",
        'filtersSummary' => ["عدد الطلاب: {$t['students_count']}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المستحق', 'value' => \App\Support\FinancePdfPresenter::money($t['total_billed'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($t['total_paid'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['total_remaining'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المتأخر منها', 'value' => \App\Support\FinancePdfPresenter::money($t['total_overdue'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'غير مستحق بعد', 'value' => \App\Support\FinancePdfPresenter::money($t['upcoming_amount'], $sym), 'tone' => 'amber', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 28px;">#</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th class="text-left">المستحق</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-left">المتأخر</th>
                <th class="text-left">غير مستحق</th>
                <th class="text-center">أقرب استحقاق</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} @if($row['parent_phone']) — <span class="num">{{ $row['parent_phone'] }}</span>@endif</td>
                    <td class="num text-left">{{ number_format((float) $row['total_billed'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['total_paid'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="num text-left {{ $row['overdue_amount'] > 0 ? 'num-neg bold' : 'num-muted' }}">{{ $row['overdue_amount'] > 0 ? number_format((float) $row['overdue_amount'], 2) : '—' }}</td>
                    <td class="num text-left {{ $row['upcoming_amount'] > 0 ? '' : 'num-muted' }}">{{ $row['upcoming_amount'] > 0 ? number_format((float) $row['upcoming_amount'], 2) : '—' }}</td>
                    <td class="num text-center">{{ $row['next_due_date'] ?: '—' }}</td>
                    <td class="text-center">
                        @if($row['is_result_blocked'])
                            <span class="fin-badge badge-danger">محجوب</span>
                        @elseif($row['overdue_amount'] > 0)
                            <span class="fin-badge badge-warning">متأخر ({{ $row['max_days_overdue'] }} يوم)</span>
                        @else
                            <span class="fin-badge badge-neutral">غير متأخر</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">ممتاز! لا توجد مبالغ متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['total_billed'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_paid'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_remaining'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_overdue'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['upcoming_amount'], 2) }}</td>
                    <td colspan="2" class="text-center">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
