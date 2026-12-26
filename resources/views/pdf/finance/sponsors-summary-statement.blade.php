@extends('pdf.finance.layouts.report')

@section('title', 'كشف حساب الجهات المانحة المختصر')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $statement['totals'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف حساب الجهات المانحة المختصر',
        'subtitle' => 'ملخص إجمالي الكفالات والتحصيل والأرصدة المتبقية لكل جهة مانحة',
        'filtersSummary' => ["العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'عدد الجهات', 'value' => number_format((int) ($t['sponsors_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الطلاب المكفولون', 'value' => number_format((int) ($t['students_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الكفالات', 'value' => \App\Support\FinancePdfPresenter::money($t['total_sponsored'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($t['total_paid'] ?? 0, $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['total_remaining'] ?? 0, $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'نسبة التحصيل', 'value' => ($t['collection_rate'] ?? 0) . '%', 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>الجهة المانحة</th>
                <th class="text-center">الكود</th>
                <th class="text-center">الهاتف</th>
                <th class="text-center">الطلاب</th>
                <th class="text-left">إجمالي الكفالات</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">نسبة التحصيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['rows'] as $row)
                <tr>
                    <td class="bold">{{ $row['name'] }}</td>
                    <td class="num text-center">{{ $row['code'] ?? '—' }}</td>
                    <td class="num text-center">{{ $row['phone'] ?? '—' }}</td>
                    <td class="num text-center">{{ $row['students_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_sponsored'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['total_paid'], 2) }}</td>
                    <td class="num text-left bold {{ (float) $row['total_remaining'] > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="num text-center bold">{{ $row['collection_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد جهات مانحة مسجلة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($statement['rows']))
            <tfoot>
                <tr>
                    <td colspan="3">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-center">{{ $t['students_count'] ?? 0 }}</td>
                    <td class="num text-left">{{ number_format((float) ($t['total_sponsored'] ?? 0), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) ($t['total_paid'] ?? 0), 2) }}</td>
                    <td class="num text-left">{{ number_format((float) ($t['total_remaining'] ?? 0), 2) }}</td>
                    <td class="num text-center">{{ $t['collection_rate'] ?? 0 }}%</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
