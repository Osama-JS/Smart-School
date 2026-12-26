@extends('pdf.finance.layouts.report')

@section('title', 'كشف السندات مختلفة بنود التسديد')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف السندات مختلفة بنود التسديد',
        'subtitle' => 'تدقيق السندات الموزّعة على أكثر من فاتورة أو بند رسوم أو قسط أو سنة دراسية',
        'brandColor' => '#325518',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي السندات', 'value' => number_format((int) ($s['total_vouchers'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المبالغ', 'value' => \App\Support\FinancePdfPresenter::money($s['total_amount'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'تعدد فواتير', 'value' => number_format((int) ($s['multi_invoice_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'تعدد بنود رسوم', 'value' => number_format((int) ($s['multi_fee_type_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'تعدد أقساط', 'value' => number_format((int) ($s['multi_installment_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'اختلاف سنة دراسية', 'value' => number_format((int) ($s['cross_year_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th class="text-center">التاريخ</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
                <th>أسباب الإدراج</th>
                <th>بنود الرسوم</th>
                <th>تفصيل التوزيع</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['items'] as $row)
                <tr>
                    <td class="num text-right bold">{{ $row['receipt_number'] }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="num text-center">{{ $row['payment_date'] }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['amount'], 2) }}</td>
                    <td>{{ implode('، ', array_column($row['reasons'], 'label')) }}</td>
                    <td>{{ implode('، ', array_column($row['fee_types'], 'name')) }}</td>
                    <td style="vertical-align: top; font-size: 8.2px;">
                        @foreach($row['allocations_detail'] as $a)
                            <div>• <span class="num">{{ $a['invoice_number'] }}</span> ({{ $a['installment'] }}): <span class="num bold">{{ number_format((float) $a['allocated_amount'], 2) }}</span></div>
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا توجد سندات مطابقة للمعايير المختارة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
