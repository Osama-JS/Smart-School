@extends('pdf.finance.layouts.report')

@section('title', 'كشف حساب المحصّل وعهدة أمين الصندوق')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $periodLabel = ($fromDate ?: '...') . ' إلى ' . ($toDate ?: '...');
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف حساب المحصّل وعهدة أمين الصندوق',
        'subtitle' => 'تصفية عهدة المحصلين ومقارنة المبالغ المرحّلة للصندوق والمفتوحة غير المرحلة',
        'periodLabel' => $periodLabel,
        'filtersSummary' => ['المحصّل: ' . ($collector?->name ?? 'جميع المحصلين'), "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المقبوضات', 'value' => \App\Support\FinancePdfPresenter::money($t['total_receipts'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'المقبوضات النقدية', 'value' => \App\Support\FinancePdfPresenter::money($t['cash_receipts'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'الاستردادات', 'value' => \App\Support\FinancePdfPresenter::money($t['total_refunds'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'المرحّل للصندوق', 'value' => \App\Support\FinancePdfPresenter::money($t['posted_amount'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'العهدة المفتوحة', 'value' => \App\Support\FinancePdfPresenter::money($t['open_custody_amount'], $sym), 'tone' => (float) $t['open_custody_amount'] > 0.009 ? 'rose' : 'emerald', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: ملخص عهدة المحصلين</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>المحصّل</th>
                <th class="text-center">السندات</th>
                <th class="text-left">نقدي</th>
                <th class="text-left">غير نقدي</th>
                <th class="text-left">إجمالي المقبوضات</th>
                <th class="text-left">الاستردادات</th>
                <th class="text-left">الصافي</th>
                <th class="text-left">المرحّل</th>
                <th class="text-left">العهدة المفتوحة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['collectors'] as $c)
                <tr>
                    <td class="bold">{{ $c['collector_name'] }}</td>
                    <td class="text-center num">{{ $c['vouchers_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $c['cash_receipts'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $c['non_cash_receipts'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $c['total_receipts'], 2) }}</td>
                    <td class="num text-left {{ (float) $c['total_refunds'] > 0 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $c['total_refunds'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $c['net_total'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $c['posted_amount'], 2) }}</td>
                    <td class="num text-left bold {{ (float) $c['open_custody_amount'] > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $c['open_custody_amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد بيانات في الفترة المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: السندات التفصيلية</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>رقم السند</th>
                <th class="text-center">التاريخ</th>
                <th>المحصّل</th>
                <th>الطالب</th>
                <th class="text-center">النوع</th>
                <th class="text-center">طريقة الدفع</th>
                <th class="text-left">المبلغ ({{ $sym }})</th>
                <th class="text-center">حالة الترحيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['vouchers'] as $v)
                <tr>
                    <td class="num text-right bold">{{ $v['receipt_number'] }}</td>
                    <td class="text-center num">{{ $v['payment_date'] }}</td>
                    <td>{{ $v['collector_name'] }}</td>
                    <td>{{ $v['student_name'] }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::paymentDirectionBadge($v['direction']) }}">
                            {{ \App\Support\FinancePdfPresenter::paymentDirectionLabel($v['direction']) }}
                        </span>
                    </td>
                    <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($v['payment_method']) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $v['amount'], 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $v['is_posted'] ? 'badge-success' : 'badge-warning' }}">
                            {{ $v['is_posted'] ? 'مرحّل للصندوق' : 'بعهدة المحصل' }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد سندات</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', [
        'design' => $design,
        'signatures' => [
            ['title' => 'توقيع المحصّل / أمين الصندوق', 'name' => $collector?->name ?? ''],
            ['title' => 'توقيع المراجع المالي', 'name' => ''],
            ['title' => 'اعتماد المدير المالي والختم', 'name' => '', 'is_stamp_box' => true],
        ],
    ])
@endsection
