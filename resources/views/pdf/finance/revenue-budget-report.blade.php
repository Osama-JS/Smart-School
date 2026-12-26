@extends('pdf.finance.layouts.report')

@section('title', 'تقرير موازنة الإيرادات (المخطط مقابل الفعلي)')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $varTotal = (float) $t['variance_total'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير موازنة الإيرادات (المخطط مقابل الفعلي)',
        'subtitle' => 'مقارنة المستهدف السنوي بالمفوتر والمحصّل فعلياً ونسب التحقق لكل بند رسوم',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'filtersSummary' => ["العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'المستهدف (الموازنة)', 'value' => \App\Support\FinancePdfPresenter::money($t['target_total'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'المفوتر فعلياً', 'value' => \App\Support\FinancePdfPresenter::money($t['billed_total'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المحصّل فعلياً', 'value' => \App\Support\FinancePdfPresenter::money($t['collected_total'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الانحراف عن المستهدف', 'value' => \App\Support\FinancePdfPresenter::money($varTotal, $sym), 'tone' => $varTotal >= 0 ? 'emerald' : 'rose', 'is_num' => true],
            ['label' => 'نسبة التحقق', 'value' => $t['achievement_rate'] . '%', 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>بند الرسوم</th>
                <th class="text-center" style="width: 72px;">الكود</th>
                <th class="text-left" style="width: 100px;">المستهدف (الموازنة)</th>
                <th class="text-left" style="width: 96px;">المفوتر فعلياً</th>
                <th class="text-left" style="width: 96px;">المحصّل فعلياً</th>
                <th class="text-left" style="width: 96px;">الانحراف</th>
                <th class="text-center" style="width: 72px;">نسبة التحقق</th>
                <th>ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $row)
                @php $rv = (float) $row['variance_vs_target']; @endphp
                <tr>
                    <td class="bold">{{ $row['fee_type_name'] }}</td>
                    <td class="text-center num">{{ $row['fee_type_code'] ?: '—' }}</td>
                    <td class="num text-left">{{ number_format((float) $row['target_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['billed_amount'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['collected_amount'], 2) }}</td>
                    <td class="num text-left bold {{ $rv >= 0 ? 'num-pos' : 'num-neg' }}">{{ number_format($rv, 2) }}</td>
                    <td class="text-center num bold">{{ $row['achievement_rate'] }}%</td>
                    <td>{{ $row['notes'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">الإجمالي العام ({{ $sym }})</td>
                <td class="num text-left">{{ number_format((float) $t['target_total'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['billed_total'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['collected_total'], 2) }}</td>
                <td class="num text-left {{ $varTotal >= 0 ? 'num-pos' : 'num-neg' }}">{{ number_format($varTotal, 2) }}</td>
                <td class="text-center num">{{ $t['achievement_rate'] }}%</td>
                <td>—</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
