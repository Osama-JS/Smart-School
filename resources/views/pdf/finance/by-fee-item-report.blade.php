@extends('pdf.finance.layouts.report')

@section('title', 'كشف الرسوم حسب البند')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الرسوم حسب البند',
        'subtitle' => 'ملخص وتفصيل بنود الرسوم والخصومات والضرائب المفوترة للطلاب',
        'filtersSummary' => [
            'البند: ' . ($selectedFeeTypeName ?: 'جميع البنود'),
            "عدد البنود: {$t['fee_types_count']}",
            "السجلات: {$t['items_count']}",
            "الطلاب: {$t['students_count']}",
        ],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الإجمالي قبل الخصم', 'value' => \App\Support\FinancePdfPresenter::money($t['gross_total'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الخصومات', 'value' => \App\Support\FinancePdfPresenter::money($t['discount_total'], $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي الضريبة', 'value' => \App\Support\FinancePdfPresenter::money($t['tax_total'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الصافي النهائي', 'value' => \App\Support\FinancePdfPresenter::money($t['net_total'], $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: ملخص حسب بند الرسم</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>البند</th>
                <th class="text-center">الطلاب</th>
                <th class="text-center">عدد السجلات</th>
                <th class="text-left">قبل الخصم</th>
                <th class="text-left">الخصم</th>
                <th class="text-left">الضريبة</th>
                <th class="text-left">الصافي</th>
                <th class="text-center">النسبة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['summary'] as $row)
                <tr>
                    <td class="bold">{{ $row['fee_type_name'] }}</td>
                    <td class="text-center num">{{ $row['students_count'] }}</td>
                    <td class="text-center num">{{ $row['items_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['gross_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['discount_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['tax_total'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['net_total'], 2) }}</td>
                    <td class="text-center num">{{ number_format((float) $row['share_percent'], 1) }}%</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد بنود مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: تفاصيل الطلاب والبنود</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">#</th>
                <th>البند</th>
                <th style="width: 96px;">رقم الفاتورة</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th class="text-center">الكمية</th>
                <th class="text-left">قبل الخصم</th>
                <th class="text-left">الخصم</th>
                <th class="text-left">الضريبة</th>
                <th class="text-left">الصافي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['details'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td>{{ $row['fee_type_name'] }}</td>
                    <td class="num text-right">{{ $row['invoice_number'] }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="text-center num">{{ number_format((float) $row['quantity'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['gross_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['discount_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['tax_amount'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['line_total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد تفاصيل</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['details']))
            <tfoot>
                <tr>
                    <td colspan="6">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['gross_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['discount_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['tax_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['net_total'], 2) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
