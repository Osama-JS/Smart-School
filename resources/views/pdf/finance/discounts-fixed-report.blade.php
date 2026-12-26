@extends('pdf.finance.layouts.report')

@section('title', 'كشف تفصيلي بتخفيضات المبالغ المقطوعة')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];
        $statusBadges = ['approved' => 'badge-success', 'pending' => 'badge-warning', 'rejected' => 'badge-danger'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف تفصيلي بتخفيضات المبالغ المقطوعة',
        'subtitle' => 'حصر جميع التخفيضات ذات القيمة الثابتة المقطوعة ومقارنتها بنسبة الفاتورة',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المعتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['approved_amount'] ?? 0, $sym), 'sub' => ($t['approved_count'] ?? 0) . ' خصم', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'بانتظار الاعتماد', 'value' => \App\Support\FinancePdfPresenter::money($t['pending_amount'] ?? 0, $sym), 'sub' => ($t['pending_count'] ?? 0) . ' طلب', 'tone' => 'amber', 'is_num' => true],
            ['label' => 'مرفوض / ملغى', 'value' => number_format((int) ($t['rejected_count'] ?? 0)), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'عدد الطلاب', 'value' => number_format((int) ($t['students_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'متوسط المبلغ المقطوع', 'value' => \App\Support\FinancePdfPresenter::money($t['avg_amount'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>الفاتورة</th>
                <th class="text-left">قبل الخصم</th>
                <th>القاعدة / العنوان</th>
                <th class="text-left">المبلغ المقطوع</th>
                <th class="text-center">النسبة المكافئة</th>
                <th class="text-center">الحالة</th>
                <th>السبب</th>
                <th class="text-center">التاريخ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num text-right">{{ $row['invoice_number'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['invoice_subtotal'], 2) }}</td>
                    <td>{{ $row['rule_name'] }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $row['fixed_amount'], 2) }}</td>
                    <td class="text-center num">{{ $row['effective_percent'] }}%</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $statusBadges[$row['status']] ?? 'badge-neutral' }}">
                            {{ $statusLabels[$row['status']] ?? $row['status'] }}
                        </span>
                    </td>
                    <td>{{ $row['reason'] ?: '—' }}</td>
                    <td class="num text-center">{{ $row['date'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد تخفيضات مبالغ مقطوعة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
