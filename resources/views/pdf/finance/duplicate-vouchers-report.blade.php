@extends('pdf.finance.layouts.report')

@section('title', 'تقرير السندات المكررة')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير البحث عن السندات المكررة',
        'subtitle' => 'كشف مجموعات السندات المشتبه بتكرارها ومستوى الثقة والأثر المالي',
        'brandColor' => '#cc2b2b',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'مجموعات التكرار', 'value' => number_format((int) ($s['groups_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'ثقة عالية', 'value' => number_format((int) ($s['high_confidence_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'ثقة متوسطة', 'value' => number_format((int) ($s['medium_confidence_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'السندات المشتبهة', 'value' => number_format((int) ($s['suspected_vouchers_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي المبالغ', 'value' => \App\Support\FinancePdfPresenter::money($s['suspected_amount_total'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    @forelse($report['groups'] as $g)
        <div class="fin-section-title">
            {{ $g['label'] }}
            &nbsp;<span class="fin-badge {{ $g['confidence'] === 'high' ? 'badge-danger' : 'badge-warning' }}">{{ $g['confidence'] === 'high' ? 'ثقة عالية' : 'ثقة متوسطة' }}</span>
            &nbsp;<span style="font-weight: normal; font-size: 9px; color: #475569;">(العدد: {{ $g['count'] }} — الإجمالي: <span class="num">{{ \App\Support\FinancePdfPresenter::money($g['total_amount'], $sym) }}</span>)</span>
        </div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th>رقم السند</th>
                    <th>الطالب</th>
                    <th class="text-left">المبلغ ({{ $sym }})</th>
                    <th class="text-center">الطريقة</th>
                    <th class="text-center">تاريخ السند</th>
                    <th class="text-center">وقت التسجيل</th>
                    <th>المرجع</th>
                    <th>المحصّل</th>
                    <th class="text-center">الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($g['vouchers'] as $v)
                    <tr>
                        <td class="num text-right bold">{{ $v['receipt_number'] }}</td>
                        <td class="bold">{{ $v['student_name'] }}</td>
                        <td class="num text-left bold">{{ number_format((float) $v['amount'], 2) }}</td>
                        <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($v['payment_method']) }}</td>
                        <td class="num text-center">{{ $v['payment_date'] }}</td>
                        <td class="num text-center">{{ $v['created_at'] }}</td>
                        <td class="num text-right">{{ $v['reference_no'] ?? '—' }}</td>
                        <td>{{ $v['received_by_name'] }}</td>
                        <td class="text-center">
                            <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentStatusBadge($v['status']) }}">
                                {{ \App\Support\FinancePdfPresenter::paymentStatusLabel($v['status']) }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <div class="fin-callout text-center" style="padding: 18px;">
            لا توجد سندات مكررة مطابقة للمعايير المختارة.
        </div>
    @endforelse

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
