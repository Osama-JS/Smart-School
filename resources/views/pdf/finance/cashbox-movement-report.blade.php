@extends('pdf.finance.layouts.report')

@section('title', 'تقرير حركة الصندوق')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $periodLabel = ($fromDate ?: 'من البداية') . ' إلى ' . ($toDate ?: 'حتى تاريخه');
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير حركة الصندوق',
        'subtitle' => 'تفصيل الوارد والمنصرف والأرصدة التراكمية للسندات المرحّلة والمسودات',
        'periodLabel' => $periodLabel,
        'filtersSummary' => [
            "سندات مرحّلة: {$t['posted_count']}",
            "مسودات غير مرحّلة: {$t['draft_count']}",
        ],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الرصيد الافتتاحي', 'value' => \App\Support\FinancePdfPresenter::money($t['opening_balance'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الوارد (قبض)', 'value' => \App\Support\FinancePdfPresenter::money($t['total_inflow'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المنصرف (استرداد)', 'value' => \App\Support\FinancePdfPresenter::money($t['total_outflow'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'صافي الحركة', 'value' => \App\Support\FinancePdfPresenter::money($t['net_movement'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'الرصيد الختامي', 'value' => \App\Support\FinancePdfPresenter::money($t['closing_balance'], $sym), 'tone' => 'slate', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th class="text-center">التاريخ</th>
                <th>الطالب</th>
                <th class="text-center">طريقة الدفع</th>
                <th class="text-center">الحالة</th>
                <th class="text-center">دفعة الإقفال</th>
                <th class="text-left">الوارد</th>
                <th class="text-left">المنصرف</th>
                <th class="text-left">الرصيد التراكمي</th>
                <th>المحصّل</th>
            </tr>
        </thead>
        <tbody>
            <tr class="opening-row">
                <td colspan="8">الرصيد الافتتاحي قبل الفترة</td>
                <td class="num text-left">{{ number_format((float) $t['opening_balance'], 2) }}</td>
                <td class="text-center">—</td>
            </tr>
            @forelse($report['rows'] as $row)
                <tr>
                    <td class="num text-right bold">{{ $row['receipt_number'] }}</td>
                    <td class="num text-center">{{ $row['payment_date'] }}</td>
                    <td>{{ $row['student_name'] }}</td>
                    <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($row['payment_method']) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $row['status'] === 'posted' ? 'badge-success' : 'badge-warning' }}">
                            {{ $row['status'] === 'posted' ? 'مرحّل' : 'مسودة' }}
                        </span>
                    </td>
                    <td class="num text-center">{{ $row['posting_batch_number'] ?: '—' }}</td>
                    <td class="num text-left {{ (float) $row['inflow'] > 0 ? 'num-pos bold' : 'num-muted' }}">
                        {{ (float) $row['inflow'] > 0 ? number_format((float) $row['inflow'], 2) : '—' }}
                    </td>
                    <td class="num text-left {{ (float) $row['outflow'] > 0 ? 'num-neg bold' : 'num-muted' }}">
                        {{ (float) $row['outflow'] > 0 ? number_format((float) $row['outflow'], 2) : '—' }}
                    </td>
                    <td class="num text-left bold">
                        {{ $row['running_balance'] !== null ? number_format((float) $row['running_balance'], 2) : 'مسودة' }}
                    </td>
                    <td>{{ $row['collector_name'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد حركات صندوق في الفترة المحددة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">الإجمالي العام / الرصيد الختامي (للسندات المرحّلة — {{ $sym }})</td>
                <td class="num text-left">{{ number_format((float) $t['total_inflow'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['total_outflow'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['closing_balance'], 2) }}</td>
                <td class="text-center">—</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
