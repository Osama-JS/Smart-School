@extends('pdf.finance.layouts.report')

@section('title', 'تقرير سندات التحويل')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
        $typeLabels = ['remaining_fees' => 'رسوم متبقية', 'paid_amount' => 'مبلغ مدفوع'];
        $reviewLabels = ['unreviewed' => 'غير مراجع', 'reviewed' => 'مراجع', 'flagged' => 'معلّم'];
        $reviewBadges = ['unreviewed' => 'badge-neutral', 'reviewed' => 'badge-success', 'flagged' => 'badge-warning'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير سندات التحويل الداخلي',
        'subtitle' => 'حصر سندات تحويل الرسوم المتبقية والمبالغ المدفوعة وحالة مراجعتها وعكسها',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي السندات', 'value' => number_format((int) ($s['total_count'] ?? 0)), 'sub' => 'معكوس: ' . ($s['reversed_count'] ?? 0), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'تحويل رسوم متبقية', 'value' => \App\Support\FinancePdfPresenter::money($s['remaining_fees_amount'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'تحويل مبالغ مدفوعة', 'value' => \App\Support\FinancePdfPresenter::money($s['paid_amount_total'] ?? 0, $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'غير مراجعة / معلّمة', 'value' => ($s['unreviewed_count'] ?? 0) . ' / ' . ($s['flagged_count'] ?? 0), 'tone' => 'amber', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th class="text-center">النوع</th>
                <th class="text-center">التاريخ</th>
                <th>من الطالب (الفاتورة)</th>
                <th>إلى الطالب (الفاتورة)</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
                <th class="text-center">الحالة</th>
                <th class="text-center">المراجعة</th>
                <th>المنشئ</th>
                <th>السبب</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="num text-right bold">{{ $row['voucher_number'] }}</td>
                    <td class="text-center">{{ $typeLabels[$row['transfer_type']] ?? $row['transfer_type'] }}</td>
                    <td class="num text-center">{{ $row['transfer_date'] }}</td>
                    <td>{{ $row['source_student_name'] }} (<span class="num">{{ $row['source_invoice_number'] }}</span>)</td>
                    <td>{{ $row['target_student_name'] }} (<span class="num">{{ $row['target_invoice_number'] }}</span>)</td>
                    <td class="num text-left bold">{{ number_format((float) $row['amount'], 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::transferStatusBadge($row['status']) }}">
                            {{ \App\Support\FinancePdfPresenter::transferStatusLabel($row['status']) }}
                        </span>
                    </td>
                    <td class="text-center">
                        <span class="fin-badge {{ $reviewBadges[$row['review_status']] ?? 'badge-neutral' }}">
                            {{ $reviewLabels[$row['review_status']] ?? $row['review_status'] }}
                        </span>
                    </td>
                    <td>{{ $row['created_by_name'] }}</td>
                    <td>{{ $row['status'] === 'reversed' && $row['reversal_reason'] ? $row['reversal_reason'] : ($row['reason'] ?: '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد سندات تحويل مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
