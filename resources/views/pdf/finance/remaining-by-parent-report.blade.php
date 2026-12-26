@extends('pdf.finance.layouts.report')

@section('title', 'كشف المتبقي من الرسوم حسب ولي الأمر')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $scope = !empty($overdueOnly) ? 'أولياء الأمور ذوو الأقساط المتأخرة فقط' : 'جميع أولياء الأمور ذوي الأرصدة المتبقية على أبنائهم';
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف المتبقي من الرسوم الدراسية حسب ولي الأمر',
        'subtitle' => "نطاق الكشف: {$scope}",
        'filtersSummary' => ["أولياء الأمور: {$t['parents_count']}", "الأبناء: {$t['children_count']}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'أولياء الأمور', 'value' => number_format((int) $t['parents_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'عدد الأبناء', 'value' => number_format((int) $t['children_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المستحق', 'value' => \App\Support\FinancePdfPresenter::money($t['total_billed'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($t['total_paid'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['total_remaining'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المتأخر منها', 'value' => \App\Support\FinancePdfPresenter::money($t['total_overdue'], $sym), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 26px;">#</th>
                <th>ولي الأمر / الجوال</th>
                <th>الأبناء</th>
                <th class="text-left">المستحق</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-left">المتأخر</th>
                <th class="text-left">غير مستحق</th>
                <th class="text-center">أقرب استحقاق</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['parents'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td style="vertical-align: top;">
                        <div class="bold">{{ $row['parent_name'] }}</div>
                        @if($row['parent_phone'])
                            <div class="num" style="font-size: 8px; color: #64748b;">{{ $row['parent_phone'] }}</div>
                        @endif
                    </td>
                    <td style="vertical-align: top;">
                        @foreach($row['children'] as $c)
                            <div style="font-size: 8px; color: #334155; margin-bottom: 1px;">
                                • {{ $c['student_name'] }} ({{ $c['grade_name'] }}) — <span class="num bold">{{ number_format((float) $c['remaining'], 2) }}</span>
                                @if($c['is_result_blocked']) <span class="fin-badge badge-danger">محجوب</span> @endif
                            </div>
                        @endforeach
                    </td>
                    <td class="num text-left">{{ number_format((float) $row['total_billed'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['total_paid'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="num text-left {{ $row['overdue_amount'] > 0 ? 'num-neg bold' : 'num-muted' }}">{{ $row['overdue_amount'] > 0 ? number_format((float) $row['overdue_amount'], 2) : '—' }}</td>
                    <td class="num text-left {{ $row['upcoming_amount'] > 0 ? '' : 'num-muted' }}">{{ $row['upcoming_amount'] > 0 ? number_format((float) $row['upcoming_amount'], 2) : '—' }}</td>
                    <td class="num text-center">{{ $row['next_due_date'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد مبالغ متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['parents']))
            <tfoot>
                <tr>
                    <td colspan="3">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['total_billed'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_paid'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_remaining'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_overdue'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['upcoming_amount'], 2) }}</td>
                    <td class="text-center">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
