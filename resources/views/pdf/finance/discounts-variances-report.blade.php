@extends('pdf.finance.layouts.report')

@section('title', 'كشف فوارق تخفيضات النسب')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف فوارق تخفيضات النسب (تقرير رقابي)',
        'subtitle' => 'رصد أي اختلاف بين النسب المطبقة فعلياً والنسب القياسية في قواعد التخفيض',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'brandColor' => '#325518',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'السجلات المفحوصة', 'value' => number_format((int) ($t['checked_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'حالات الفوارق', 'value' => number_format((int) ($t['variances_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'اختلاف نسبة عن القاعدة', 'value' => number_format((int) ($t['rate_mismatch_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'مقيّد بسقف', 'value' => number_format((int) ($t['cap_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'صافي الفارق', 'value' => \App\Support\FinancePdfPresenter::money($t['net_variance'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الفاتورة</th>
                <th>القاعدة</th>
                <th class="text-left">الوعاء الخاضع</th>
                <th class="text-center">المطبّقة / القياسية</th>
                <th class="text-left">المتوقع</th>
                <th class="text-left">الفعلي</th>
                <th class="text-left">الفارق</th>
                <th class="text-center">التصنيف</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                @php $varAmt = (float) $row['variance_amount']; @endphp
                <tr>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="num text-right">{{ $row['invoice_number'] }}</td>
                    <td>{{ $row['rule_name'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['base_amount'], 2) }}</td>
                    <td class="text-center num">{{ $row['applied_rate'] }}% / {{ $row['rule_rate'] !== null ? $row['rule_rate'] . '%' : '—' }}</td>
                    <td class="num text-left">{{ number_format((float) $row['expected_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['actual_amount'], 2) }}</td>
                    <td class="num text-left bold {{ $varAmt > 0 ? 'num-neg' : ($varAmt < 0 ? 'num-pos' : 'num-muted') }}">{{ number_format($varAmt, 2) }}</td>
                    <td class="text-center"><span class="fin-badge badge-warning">{{ $row['variance_label'] }}</span></td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد فوارق مسجلة — جميع تخفيضات النسب مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
