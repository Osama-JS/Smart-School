@extends('pdf.finance.layouts.report')

@section('title', 'كشف الطلاب حسب المبلغ المدفوع')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الطلاب حسب المبلغ المدفوع',
        'subtitle' => 'تصنيف الطلاب حسب حالة ونسبة السداد مقارنة بإجمالي الرسوم المستحقة',
        'filtersSummary' => [
            "عدد الطلاب: {$t['students_count']}",
            "سداد كامل: {$t['full_count']}",
            "سداد جزئي: {$t['partial_count']}",
            "لم يدفع: {$t['none_count']}",
        ],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المستحق', 'value' => \App\Support\FinancePdfPresenter::money($t['total_billed'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($t['total_paid'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['total_remaining'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'نسبة التحصيل', 'value' => number_format((float) $t['collection_rate'], 1) . '%', 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">#</th>
                <th>الطالب</th>
                <th class="text-center">الرقم</th>
                <th>الصف / الشعبة</th>
                <th class="text-left">المستحق</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">النسبة</th>
                <th class="text-center">الحالة</th>
                <th class="text-center">السندات</th>
                <th class="text-center">آخر سداد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="text-center num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['total_billed'], 2) }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $row['total_paid'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['total_remaining'] > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row['total_remaining'], 2) }}</td>
                    <td class="text-center num bold">{{ number_format((float) $row['paid_percent'], 1) }}%</td>
                    <td class="text-center">
                        @if($row['payment_status'] === 'full')
                            <span class="fin-badge badge-success">سداد كامل</span>
                        @elseif($row['payment_status'] === 'partial')
                            <span class="fin-badge badge-warning">سداد جزئي</span>
                        @else
                            <span class="fin-badge badge-danger">لم يدفع</span>
                        @endif
                    </td>
                    <td class="text-center num">{{ $row['payments_count'] }}</td>
                    <td class="text-center num">{{ $row['last_payment_date'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">لا توجد بيانات مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['total_billed'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_paid'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_remaining'], 2) }}</td>
                    <td class="text-center num">{{ number_format((float) $t['collection_rate'], 1) }}%</td>
                    <td colspan="3" class="text-center">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
