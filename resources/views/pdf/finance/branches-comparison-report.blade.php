@extends('pdf.finance.layouts.report')

@section('title', 'تقرير مقارنة الفروع التنفيذي')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $gt = $report['grand_totals'] ?? [];
        $branchesCount = count($report['branches'] ?? []);
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير مقارنة الفروع التنفيذي',
        'subtitle' => 'مؤشرات الأداء المالي والتحصيل والمتأخرات والرقابة على مستوى الفروع',
        'academicYearLabel' => $report['academic_year_name'] ?? 'جميع الأعوام',
        'filtersSummary' => ["عدد الفروع: {$branchesCount}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المفوتر', 'value' => \App\Support\FinancePdfPresenter::money($gt['total_billed'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي الخصومات', 'value' => \App\Support\FinancePdfPresenter::money($gt['total_discounts'] ?? 0, $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'إجمالي المحصّل', 'value' => \App\Support\FinancePdfPresenter::money($gt['total_collected'] ?? 0, $sym), 'sub' => ($gt['collection_rate'] ?? 0) . '% نسبة التحصيل', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($gt['total_remaining'] ?? 0, $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المتأخر', 'value' => \App\Support\FinancePdfPresenter::money($gt['total_overdue'] ?? 0, $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'المحجوبون مالياً', 'value' => number_format((int) ($gt['blocked_students_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>الفرع</th>
                <th>السنة المطابقة</th>
                <th class="text-left">المفوتر الصافي</th>
                <th class="text-left">الخصومات</th>
                <th class="text-left">المحصّل</th>
                <th class="text-left">المتبقي</th>
                <th class="text-left">المتأخر</th>
                <th class="text-center">التحصيل %</th>
                <th class="text-center">محجوبون</th>
                <th class="text-center">تحويلات معلقة</th>
                <th class="text-center">خصومات معلقة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['branches'] ?? [] as $row)
                <tr>
                    <td class="bold">{{ $row['branch_name'] }}</td>
                    <td>{{ $row['academic_year_name'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_billed'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_discounts'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['total_collected'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['total_overdue'] > 0.009 ? 'num-neg bold' : 'num-muted' }}">{{ number_format((float) $row['total_overdue'], 2) }}</td>
                    <td class="text-center num bold">{{ number_format((float) $row['collection_rate'], 1) }}%</td>
                    <td class="text-center num">{{ $row['blocked_students_count'] }}</td>
                    <td class="text-center num">{{ $row['pending_transfers_count'] }}</td>
                    <td class="text-center num">{{ $row['pending_discounts_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">لا توجد فروع نشطة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">الإجمالي الكلي</td>
                <td class="num text-left">{{ number_format((float) ($gt['total_billed'] ?? 0), 2) }}</td>
                <td class="num text-left">{{ number_format((float) ($gt['total_discounts'] ?? 0), 2) }}</td>
                <td class="num text-left">{{ number_format((float) ($gt['total_collected'] ?? 0), 2) }}</td>
                <td class="num text-left">{{ number_format((float) ($gt['total_remaining'] ?? 0), 2) }}</td>
                <td class="num text-left">{{ number_format((float) ($gt['total_overdue'] ?? 0), 2) }}</td>
                <td class="text-center num">{{ number_format((float) ($gt['collection_rate'] ?? 0), 1) }}%</td>
                <td class="text-center num">{{ $gt['blocked_students_count'] ?? 0 }}</td>
                <td class="text-center num">{{ $gt['pending_transfers_count'] ?? 0 }}</td>
                <td class="text-center num">{{ $gt['pending_discounts_count'] ?? 0 }}</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
