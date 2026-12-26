@extends('pdf.finance.layouts.report')

@section('title', 'تقرير السندات الملغاة والمستردات')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير السندات الملغاة والمستردات',
        'subtitle' => 'تقرير رقابي للسندات الملغاة ومبالغ الاسترداد السارية وأثرها المالي',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'brandColor' => '#cc2b2b',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي السجلات', 'value' => number_format((int) ($s['total_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'السندات الملغاة', 'value' => \App\Support\FinancePdfPresenter::money($s['voided_amount'] ?? 0, $sym), 'sub' => ($s['voided_count'] ?? 0) . ' سند', 'tone' => 'rose', 'is_num' => true],
            ['label' => 'المستردات السارية', 'value' => \App\Support\FinancePdfPresenter::money($s['refund_amount'] ?? 0, $sym), 'sub' => ($s['refund_count'] ?? 0) . ' سند', 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي الأثر الرقابي', 'value' => \App\Support\FinancePdfPresenter::money($s['total_impact_amount'] ?? 0, $sym), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب</th>
                <th class="text-center">النوع</th>
                <th class="text-center">الحالة</th>
                <th class="text-center">طريقة الدفع</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
                <th class="text-center">تاريخ السند</th>
                <th>المحصّل</th>
                <th>ألغي بواسطة</th>
                <th>السبب</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="num text-right bold">{{ $row['receipt_number'] }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentDirectionBadge($row['direction']) }}">
                            {{ \App\Support\FinancePdfPresenter::paymentDirectionLabel($row['direction']) }}
                        </span>
                    </td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentStatusBadge($row['status']) }}">
                            {{ \App\Support\FinancePdfPresenter::paymentStatusLabel($row['status']) }}
                        </span>
                    </td>
                    <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($row['payment_method']) }}</td>
                    <td class="num text-left bold num-neg">{{ number_format((float) $row['amount'], 2) }}</td>
                    <td class="num text-center">{{ $row['payment_date'] }}</td>
                    <td>{{ $row['received_by_name'] }}</td>
                    <td>{{ $row['voided_by_name'] }}</td>
                    <td>{{ $row['void_reason'] ?: ($row['notes'] ?: '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد سندات ملغاة أو مستردة مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
