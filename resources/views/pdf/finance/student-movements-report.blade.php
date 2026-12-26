@extends('pdf.finance.layouts.report')

@section('title', 'تقرير إجمالي حركة الطلاب المالية')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $periodLabel = ($fromDate ?: 'من البداية') . ' إلى ' . ($toDate ?: 'حتى تاريخه');
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير إجمالي حركة الطلاب المالية',
        'subtitle' => 'ميزان مراجعة تفصيلي لحركة حسابات الطلاب (الرصيد السابق، المدين، الدائن، والختامي)',
        'periodLabel' => $periodLabel,
        'filtersSummary' => ["عدد الطلاب: {$t['students_count']}", "عدد الحركات: {$t['entries_count']}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الرصيد السابق', 'value' => \App\Support\FinancePdfPresenter::money($t['opening_balance'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدين', 'value' => \App\Support\FinancePdfPresenter::money($t['total_debit'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي الدائن', 'value' => \App\Support\FinancePdfPresenter::money($t['total_credit'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المدفوعات', 'value' => \App\Support\FinancePdfPresenter::money($t['payments_total'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الرصيد الختامي', 'value' => \App\Support\FinancePdfPresenter::money($t['closing_balance'], $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 24px;">#</th>
                <th>الطالب</th>
                <th class="text-center">الرقم</th>
                <th>الصف / الشعبة</th>
                <th class="text-left">السابق</th>
                <th class="text-left">الفواتير</th>
                <th class="text-left">الاستردادات</th>
                <th class="text-left">المدفوعات</th>
                <th class="text-left">الخصومات</th>
                <th class="text-left">المدين</th>
                <th class="text-left">الدائن</th>
                <th class="text-left">الختامي</th>
                <th class="text-center">الحركات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="text-center num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['opening_balance'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['invoices_total'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['refunds_total'] > 0 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row['refunds_total'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['payments_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['discounts_total'], 2) }}</td>
                    <td class="num text-left num-neg">{{ number_format((float) $row['period_debit'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['period_credit'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['closing_balance'], 2) }}</td>
                    <td class="text-center num">{{ $row['entries_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="13" class="empty-row">لا توجد حركات مالية للطلاب ضمن المعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['opening_balance'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['invoices_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['refunds_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['payments_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['discounts_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_debit'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_credit'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['closing_balance'], 2) }}</td>
                    <td class="text-center num">{{ $t['entries_count'] }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
