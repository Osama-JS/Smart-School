@extends('pdf.finance.layouts.report')

@section('title', 'كشف حساب البنوك والمطابقة البنكية')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $periodLabel = ($fromDate ?: '...') . ' إلى ' . ($toDate ?: '...');
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف حساب البنوك والمطابقة البنكية',
        'subtitle' => 'ملخص الحسابات البنكية والعمليات التفصيلية الواردة والمنصرفة خلال الفترة',
        'periodLabel' => $periodLabel,
        'filtersSummary' => ['البنك: ' . ($bankName ?: 'جميع البنوك'), "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'عدد البنوك', 'value' => number_format((int) $t['banks_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'عدد العمليات', 'value' => number_format((int) $t['transactions_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الوارد', 'value' => \App\Support\FinancePdfPresenter::money($t['inflow_total'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي الاستردادات', 'value' => \App\Support\FinancePdfPresenter::money($t['outflow_total'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'الصافي البنكي', 'value' => \App\Support\FinancePdfPresenter::money($t['net_total'], $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: ملخص الحسابات البنكية</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>اسم البنك</th>
                <th class="text-center" style="width: 82px;">عدد العمليات</th>
                <th class="text-left" style="width: 112px;">إجمالي الوارد</th>
                <th class="text-left" style="width: 112px;">الاستردادات</th>
                <th class="text-left" style="width: 112px;">الصافي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['banks'] as $b)
                <tr>
                    <td class="bold">{{ $b['bank_name'] }}</td>
                    <td class="text-center num">{{ $b['transactions_count'] }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $b['inflow_total'], 2) }}</td>
                    <td class="num text-left {{ (float) $b['outflow_total'] > 0 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $b['outflow_total'], 2) }}</td>
                    <td class="num text-left bold">{{ number_format((float) $b['net_total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-row">لا توجد عمليات بنكية في الفترة المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: العمليات البنكية التفصيلية</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 78px;">التاريخ</th>
                <th style="width: 102px;">رقم السند</th>
                <th>الطالب</th>
                <th>البنك</th>
                <th class="text-center" style="width: 90px;">الطريقة</th>
                <th style="width: 90px;">رقم المرجع</th>
                <th class="text-left" style="width: 94px;">المبلغ ({{ $sym }})</th>
                <th class="text-center" style="width: 70px;">الترحيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['transactions'] as $tr)
                <tr>
                    <td class="text-center num">{{ $tr['payment_date'] }}</td>
                    <td class="num text-right bold">{{ $tr['receipt_number'] }}</td>
                    <td>{{ $tr['student_name'] }}</td>
                    <td>{{ $tr['bank_name'] }}</td>
                    <td class="text-center">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($tr['payment_method']) }}</td>
                    <td class="num text-right">{{ $tr['reference_no'] }}</td>
                    <td class="num text-left bold">{{ number_format((float) $tr['amount'], 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $tr['is_posted'] ? 'badge-success' : 'badge-warning' }}">
                            {{ $tr['is_posted'] ? 'مرحّل' : 'مفتوح' }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد عمليات تفصيلية</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
