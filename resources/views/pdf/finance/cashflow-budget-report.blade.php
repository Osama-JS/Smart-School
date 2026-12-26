@extends('pdf.finance.layouts.report')

@section('title', 'تقرير موازنة التدفقات النقدية الشهرية')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $varTotal = (float) $t['variance_total'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير موازنة التدفقات النقدية الشهرية',
        'subtitle' => 'المقارنة الشهرية والتراكمية بين التدفقات المتوقعة من الأقساط والتحصيل الفعلي',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'filtersSummary' => ["العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'المتوقع تحصيله (الأقساط)', 'value' => \App\Support\FinancePdfPresenter::money($t['expected_total'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'المحصّل الفعلي', 'value' => \App\Support\FinancePdfPresenter::money($t['receipts_total'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الاستردادات', 'value' => \App\Support\FinancePdfPresenter::money($t['refunds_total'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'صافي التدفق الفعلي', 'value' => \App\Support\FinancePdfPresenter::money($t['actual_net_total'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'الفجوة الإجمالية', 'value' => \App\Support\FinancePdfPresenter::money($varTotal, $sym), 'sub' => "التحقق: {$t['achievement_rate']}%", 'tone' => $varTotal >= 0 ? 'emerald' : 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center">الشهر</th>
                <th class="text-center">الأقساط</th>
                <th class="text-left">المتوقع</th>
                <th class="text-center">السندات</th>
                <th class="text-left">المحصّل</th>
                <th class="text-left">الاستردادات</th>
                <th class="text-left">صافي الفعلي</th>
                <th class="text-left">الفجوة الشهرية</th>
                <th class="text-center">نسبة التحقق</th>
                <th class="text-left">المتوقع التراكمي</th>
                <th class="text-left">الفعلي التراكمي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['months'] as $row)
                @php $mv = (float) $row['variance']; @endphp
                <tr>
                    <td class="text-center num bold">{{ $row['month'] }}</td>
                    <td class="text-center num">{{ $row['installments_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['expected_amount'], 2) }}</td>
                    <td class="text-center num">{{ $row['receipts_count'] }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['receipts_amount'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['refunds_amount'] > 0 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row['refunds_amount'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['actual_net'], 2) }}</td>
                    <td class="num text-left bold {{ $mv >= 0 ? 'num-pos' : 'num-neg' }}">{{ number_format($mv, 2) }}</td>
                    <td class="text-center num bold">{{ $row['achievement_rate'] }}%</td>
                    <td class="num text-left">{{ number_format((float) $row['cumulative_expected'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['cumulative_actual'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">لا توجد بيانات شهرية</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">الإجمالي ({{ $sym }})</td>
                <td class="num text-left">{{ number_format((float) $t['expected_total'], 2) }}</td>
                <td class="text-center">—</td>
                <td class="num text-left">{{ number_format((float) $t['receipts_total'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['refunds_total'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['actual_net_total'], 2) }}</td>
                <td class="num text-left {{ $varTotal >= 0 ? 'num-pos' : 'num-neg' }}">{{ number_format($varTotal, 2) }}</td>
                <td class="text-center num">{{ $t['achievement_rate'] }}%</td>
                <td colspan="2" class="text-center">—</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
