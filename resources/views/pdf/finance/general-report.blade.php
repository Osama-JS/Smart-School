@extends('pdf.finance.layouts.report')

@section('title', 'التقرير المالي العام')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $s = $report['summary'];
        $periodLabel = ($fromDate || $toDate)
            ? (($fromDate ?: 'البداية') . ' إلى ' . ($toDate ?: 'اليوم'))
            : 'كامل العام الدراسي';
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'التقرير المالي العام',
        'subtitle' => 'ملخص تنفيذي للرسوم والخصومات والتحصيل والمتأخرات حسب الصفوف وطرق الدفع والبنود',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => $periodLabel,
        'filtersSummary' => ["العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي الصافي المفوتر', 'value' => \App\Support\FinancePdfPresenter::money($s['total_net'], $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'الخصومات المعتمدة', 'value' => \App\Support\FinancePdfPresenter::money($s['approved_discounts_total'], $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي المحصّل', 'value' => \App\Support\FinancePdfPresenter::money($s['total_paid'], $sym), 'sub' => "نسبة التحصيل: {$s['collection_rate']}%", 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'المتبقي للتحصيل', 'value' => \App\Support\FinancePdfPresenter::money($s['total_remaining'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المتأخرات', 'value' => \App\Support\FinancePdfPresenter::money($s['overdue_amount'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'كفالات الجهات المانحة', 'value' => \App\Support\FinancePdfPresenter::money($s['sponsored_total'], $sym), 'tone' => 'slate', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: ملخص الرسوم والتحصيل حسب الصفوف الدراسية</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الصف الدراسي</th>
                <th class="text-center" style="width: 72px;">الفواتير</th>
                <th class="text-left" style="width: 96px;">إجمالي الصافي</th>
                <th class="text-left" style="width: 88px;">الخصومات</th>
                <th class="text-left" style="width: 96px;">المحصّل</th>
                <th class="text-left" style="width: 96px;">المتبقي</th>
                <th class="text-center" style="width: 80px;">نسبة التحصيل</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_grade'] as $row)
                <tr>
                    <td class="bold">{{ $row['grade_name'] }}</td>
                    <td class="text-center num">{{ $row['invoices_count'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_net'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_discount'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['total_paid'], 2) }}</td>
                    <td class="num text-left bold {{ (float) $row['total_remaining'] > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="text-center num bold">{{ $row['collection_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: 49%; vertical-align: top; padding: 0;">
                <div class="fin-section-title">ثانياً: التحصيل حسب طريقة الدفع (خلال الفترة)</div>
                <table class="fin-table">
                    <thead>
                        <tr>
                            <th>طريقة الدفع</th>
                            <th class="text-center" style="width: 60px;">السندات</th>
                            <th class="text-left" style="width: 90px;">الإجمالي</th>
                            <th class="text-center" style="width: 58px;">النسبة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['by_method'] as $row)
                            <tr>
                                <td class="bold">{{ \App\Support\FinancePdfPresenter::paymentMethodLabel($row['payment_method']) }}</td>
                                <td class="text-center num">{{ $row['count'] }}</td>
                                <td class="num text-left bold">{{ number_format((float) $row['total'], 2) }}</td>
                                <td class="text-center num">{{ $row['share_percent'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty-row">لا توجد سندات في الفترة</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%; vertical-align: top; padding: 0;">
                <div class="fin-section-title">ثالثاً: ملخص بنود الرسوم</div>
                <table class="fin-table">
                    <thead>
                        <tr>
                            <th>بند الرسوم</th>
                            <th class="text-center" style="width: 60px;">العدد</th>
                            <th class="text-left" style="width: 90px;">الإجمالي</th>
                            <th class="text-center" style="width: 58px;">النسبة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['by_fee_item'] as $row)
                            <tr>
                                <td class="bold">{{ $row['fee_type_name'] }}</td>
                                <td class="text-center num">{{ $row['items_count'] }}</td>
                                <td class="num text-left bold">{{ number_format((float) $row['total_amount'], 2) }}</td>
                                <td class="text-center num">{{ $row['share_percent'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty-row">لا توجد بنود</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
