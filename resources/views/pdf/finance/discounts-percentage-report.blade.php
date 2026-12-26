@extends('pdf.finance.layouts.report')

@section('title', 'كشف تفصيلي بالتخفيضات حسب النسب')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];
        $statusBadges = ['approved' => 'badge-success', 'pending' => 'badge-warning', 'rejected' => 'badge-danger'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف تفصيلي بالتخفيضات حسب النسب',
        'subtitle' => 'توزيع شرائح النسب المئوية وتفصيل التخفيضات لكل طالب وفاتورة',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المعتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['approved_amount'] ?? 0, $sym), 'sub' => ($t['approved_count'] ?? 0) . ' خصم', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي السجلات', 'value' => number_format((int) ($t['total_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'عدد الطلاب', 'value' => number_format((int) ($t['students_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'متوسط النسبة', 'value' => ($t['avg_percent'] ?? 0) . '%', 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: توزيع شرائح النسب</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center">الشريحة (%)</th>
                <th class="text-center">العدد</th>
                <th class="text-center">المعتمد</th>
                <th class="text-center">الطلاب</th>
                <th class="text-left">مبلغ المعتمد ({{ $sym }})</th>
                <th class="text-center">النسبة من المعتمد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['tiers'] ?? [] as $tier)
                <tr>
                    <td class="text-center num bold">{{ $tier['percent'] }}%</td>
                    <td class="text-center num">{{ $tier['count'] }}</td>
                    <td class="text-center num">{{ $tier['approved_count'] }}</td>
                    <td class="text-center num">{{ $tier['students_count'] }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $tier['approved_amount'], 2) }}</td>
                    <td class="text-center num">{{ $tier['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد بيانات</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: التفاصيل حسب الطالب</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>الفاتورة</th>
                <th class="text-left">الوعاء الخاضع</th>
                <th class="text-center">النسبة</th>
                <th class="text-left">مبلغ الخصم</th>
                <th class="text-left">الصافي</th>
                <th>القاعدة</th>
                <th class="text-center">الحالة</th>
                <th class="text-center">التاريخ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] ?? [] as $row)
                <tr>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td class="num text-right">{{ $row['invoice_number'] }}</td>
                    <td class="num text-left">{{ number_format((float) $row['base_amount'], 2) }}</td>
                    <td class="text-center num bold">{{ $row['percent'] }}%</td>
                    <td class="num text-left num-pos bold">{{ number_format((float) $row['calculated_amount'], 2) }}</td>
                    <td class="num text-left">{{ number_format((float) $row['invoice_net_total'], 2) }}</td>
                    <td>{{ $row['rule_name'] }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $statusBadges[$row['status']] ?? 'badge-neutral' }}">
                            {{ $statusLabels[$row['status']] ?? $row['status'] }}
                        </span>
                    </td>
                    <td class="num text-center">{{ $row['date'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد تخفيضات نسب</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
