@extends('pdf.finance.layouts.report')

@section('title', 'كشف المتبقي من الرسوم (تفصيلي أقساط)')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $scope = !empty($overdueOnly) ? 'الأقساط المتأخرة فقط' : 'جميع الأقساط المفتوحة غير المسددة بالكامل';
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف المتبقي من الرسوم الدراسية (تفصيلي أقساط)',
        'subtitle' => "نطاق الكشف: {$scope}",
        'filtersSummary' => ["الأقساط: {$t['installments_count']}", "الطلاب: {$t['students_count']}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الأقساط المفتوحة', 'value' => number_format((int) $t['installments_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الأقساط المتأخرة', 'value' => number_format((int) $t['overdue_count']), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي قيمة الأقساط', 'value' => \App\Support\FinancePdfPresenter::money($t['total_amount'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدفوع منها', 'value' => \App\Support\FinancePdfPresenter::money($t['total_paid'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($t['total_remaining'], $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 26px;">#</th>
                <th>الفاتورة</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th>القسط</th>
                <th class="text-center">الاستحقاق</th>
                <th class="text-left">القيمة</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="num text-right">{{ $row['invoice_number'] }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} @if($row['parent_phone']) — <span class="num">{{ $row['parent_phone'] }}</span>@endif</td>
                    <td>{{ $row['title'] }}</td>
                    <td class="num text-center">{{ $row['due_date'] ?: '—' }}</td>
                    <td class="num text-left">{{ number_format((float) $row['amount'], 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row['paid_amount'], 2) }}</td>
                    <td class="num text-left bold num-neg">{{ number_format((float) $row['remaining_amount'], 2) }}</td>
                    <td class="text-center">
                        @if($row['is_overdue'])
                            <span class="fin-badge badge-danger">متأخر ({{ $row['days_overdue'] }} يوم)</span>
                        @elseif($row['status'] === 'partial')
                            <span class="fin-badge badge-warning">جزئي</span>
                        @else
                            <span class="fin-badge badge-neutral">قادم</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">لا توجد أقساط متبقية مطابقة للمعايير المحددة</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['rows']))
            <tfoot>
                <tr>
                    <td colspan="7">الإجمالي العام ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['total_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_paid'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $t['total_remaining'], 2) }}</td>
                    <td class="text-center">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
