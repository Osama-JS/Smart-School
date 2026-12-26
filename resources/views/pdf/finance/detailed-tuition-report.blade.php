@extends('pdf.finance.layouts.report')

@section('title', 'الكشف التفصيلي للرسوم الدراسية')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $colCount = 10 + count($report['fee_columns']);
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'الكشف التفصيلي للرسوم الدراسية',
        'subtitle' => 'تحليل فواتير الطلاب موزّعة حسب كل بند رسوم والخصومات والضرائب والمدفوع والمتبقي',
        'filtersSummary' => ["الفواتير: {$t['invoices_count']}", "الطلاب: {$t['students_count']}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'قبل الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['subtotal'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الخصومات', 'value' => \App\Support\FinancePdfPresenter::money($t['discount_total'], $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'الضريبة', 'value' => \App\Support\FinancePdfPresenter::money($t['tax_total'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الصافي النهائي', 'value' => \App\Support\FinancePdfPresenter::money($t['net_total'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($t['paid_total'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['remaining_balance'], $sym), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 24px;">#</th>
                <th>الفاتورة</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                @foreach($report['fee_columns'] as $col)
                    <th class="text-left">{{ $col['name'] }}</th>
                @endforeach
                <th class="text-left">قبل الخصم</th>
                <th class="text-left">الخصم</th>
                <th class="text-left">الضريبة</th>
                <th class="text-left">الصافي</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="num text-right">{{ $row['invoice_number'] }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    @foreach($report['fee_columns'] as $col)
                        <td class="num text-left {{ ($row['fee_breakdown'][$col['key']] ?? 0) > 0 ? '' : 'num-muted' }}">
                            {{ ($row['fee_breakdown'][$col['key']] ?? 0) > 0 ? number_format((float) $row['fee_breakdown'][$col['key']], 2) : '—' }}
                        </td>
                    @endforeach
                    <td class="num text-left">{{ number_format((float) $row['subtotal'], 2) }}</td>
                    <td class="num text-left {{ $row['discount_total'] > 0 ? 'num-pos' : 'num-muted' }}">{{ $row['discount_total'] > 0 ? number_format((float) $row['discount_total'], 2) : '—' }}</td>
                    <td class="num text-left {{ $row['tax_total'] > 0 ? '' : 'num-muted' }}">{{ $row['tax_total'] > 0 ? number_format((float) $row['tax_total'], 2) : '—' }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['net_total'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['paid_total'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['remaining_balance'] > 0.009 ? 'num-neg bold' : 'num-muted' }}">{{ number_format((float) $row['remaining_balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $colCount }}" class="empty-row">لا توجد فواتير مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['rows']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام ({{ $sym }})</td>
                    @foreach($report['fee_columns'] as $col)
                        <td class="num text-left">{{ number_format((float) ($report['totals']['fee_totals'][$col['key']] ?? 0), 2) }}</td>
                    @endforeach
                    <td class="num text-left">{{ number_format((float) $t['subtotal'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['discount_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['tax_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['net_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['paid_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['remaining_balance'], 2) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
