@extends('pdf.finance.layouts.report')

@section('title', 'تقرير أخطاء السندات وفجوات التسلسل')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'] ?? [];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف أخطاء السندات وفجوات التسلسل',
        'subtitle' => 'تقرير التشخيص الآلي للأخطاء الحرجة والتحذيرات والفجوات الرقمية في السندات',
        'brandColor' => '#cc2b2b',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'سندات بها أخطاء', 'value' => number_format((int) ($s['total_errors_vouchers'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'أخطاء حرجة', 'value' => number_format((int) ($s['critical_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'تحذيرات', 'value' => number_format((int) ($s['warning_count'] ?? 0)), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'فجوات تسلسل رقمي', 'value' => number_format((int) ($s['sequence_gaps_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    @if(!empty($report['sequence_gaps']))
        <div class="fin-section-title">فجوات التسلسل الرقمي المكتشفة</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th class="text-center">الرقم المفقود</th>
                    <th class="text-center">من رقم</th>
                    <th class="text-center">إلى رقم</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['sequence_gaps'] as $g)
                    <tr>
                        <td class="num text-center bold num-neg">{{ $g['missing_number'] }}</td>
                        <td class="num text-center">{{ $g['between_from'] }}</td>
                        <td class="num text-center">{{ $g['between_to'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="fin-section-title">السندات المتأثرة بالأخطاء والتحذيرات</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th>الطالب / الأطراف</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
                <th class="text-center">التاريخ</th>
                <th class="text-center">الحالة</th>
                <th class="text-center">الخطورة</th>
                <th>الأخطاء والتفاصيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['items'] as $row)
                <tr>
                    <td class="num text-right bold">{{ $row['voucher_number'] }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['amount'], 2) }}</td>
                    <td class="num text-center">{{ $row['voucher_date'] }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentStatusBadge($row['status']) }}">
                            {{ \App\Support\FinancePdfPresenter::paymentStatusLabel($row['status']) }}
                        </span>
                    </td>
                    <td class="text-center">
                        <span class="fin-badge {{ $row['highest_severity'] === 'critical' ? 'badge-danger' : 'badge-warning' }}">
                            {{ $row['highest_severity'] === 'critical' ? 'حرج' : 'تحذير' }}
                        </span>
                    </td>
                    <td style="vertical-align: top; font-size: 8.2px;">
                        @foreach($row['errors'] as $err)
                            <div>• <strong>{{ $err['label'] }}:</strong> {{ $err['detail'] }}</div>
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا توجد أخطاء مكتشفة في السندات</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
