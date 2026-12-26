@extends('pdf.finance.layouts.report')

@section('title', 'كشف المتبقي من الرسوم حسب ولي الأمر (موزّع على الأقساط)')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $scope = !empty($overdueOnly) ? 'الأقساط المتأخرة فقط' : 'جميع الأقساط المفتوحة';
        $colCount = 7 + count($report['installment_columns']);
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف المتبقي من الرسوم حسب ولي الأمر (موزّع على الأقساط)',
        'subtitle' => "نطاق الكشف: {$scope}",
        'filtersSummary' => ["أولياء الأمور: {$t['parents_count']}", "الأبناء: {$t['children_count']}", "الأقساط المفتوحة: {$t['installments_count']}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['total_remaining'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المتأخر منها', 'value' => \App\Support\FinancePdfPresenter::money($t['total_overdue'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'غير مستحق بعد', 'value' => \App\Support\FinancePdfPresenter::money($t['upcoming_amount'], $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'الأقساط المفتوحة', 'value' => number_format((int) $t['installments_count']), 'tone' => 'slate', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 24px;">#</th>
                <th>ولي الأمر / الجوال</th>
                <th>الأبناء</th>
                @foreach($report['installment_columns'] as $col)
                    <th class="text-left">{{ $col['label'] }}</th>
                @endforeach
                <th class="text-left">إجمالي المتبقي</th>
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
                            <div class="num" style="font-size: 7.8px; color: #64748b;">{{ $row['parent_phone'] }}</div>
                        @endif
                    </td>
                    <td style="vertical-align: top;">
                        @foreach($row['children'] as $c)
                            <div style="font-size: 7.8px; color: #334155;">• {{ $c['student_name'] }} ({{ $c['grade_name'] }})</div>
                        @endforeach
                    </td>
                    @foreach($report['installment_columns'] as $col)
                        <td class="num text-left {{ ($row['installment_breakdown'][$col['key']] ?? 0) > 0 ? '' : 'num-muted' }}">
                            {{ ($row['installment_breakdown'][$col['key']] ?? 0) > 0 ? number_format((float) $row['installment_breakdown'][$col['key']], 2) : '—' }}
                        </td>
                    @endforeach
                    <td class="num text-left bold">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="num text-left {{ $row['overdue_amount'] > 0 ? 'num-neg bold' : 'num-muted' }}">{{ $row['overdue_amount'] > 0 ? number_format((float) $row['overdue_amount'], 2) : '—' }}</td>
                    <td class="num text-left {{ $row['upcoming_amount'] > 0 ? '' : 'num-muted' }}">{{ $row['upcoming_amount'] > 0 ? number_format((float) $row['upcoming_amount'], 2) : '—' }}</td>
                    <td class="num text-center">{{ $row['next_due_date'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $colCount }}" class="empty-row">لا توجد أقساط متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['parents']))
            <tfoot>
                <tr>
                    <td colspan="3">الإجمالي العام ({{ $sym }})</td>
                    @foreach($report['installment_columns'] as $col)
                        <td class="num text-left">{{ number_format((float) ($report['totals']['installment_totals'][$col['key']] ?? 0), 2) }}</td>
                    @endforeach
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
