@extends('pdf.finance.layouts.report')

@section('title', 'تقرير التخفيضات والخصومات')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'] ?? [];
        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];
        $statusBadges = ['approved' => 'badge-success', 'pending' => 'badge-warning', 'rejected' => 'badge-danger'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير التخفيضات والخصومات',
        'subtitle' => 'ملخص وتفصيل جميع التخفيضات المعتمدة والمعلقة والمرفوضة حسب القاعدة والطالب',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'periodLabel' => ($fromDate ?: 'الكل') . ' إلى ' . ($toDate ?: 'الكل'),
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المعتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['approved_amount'] ?? 0, $sym), 'sub' => ($t['approved_count'] ?? 0) . ' خصم', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'بانتظار الاعتماد', 'value' => \App\Support\FinancePdfPresenter::money($t['pending_amount'] ?? 0, $sym), 'sub' => ($t['pending_count'] ?? 0) . ' طلب', 'tone' => 'amber', 'is_num' => true],
            ['label' => 'مرفوض / ملغى', 'value' => \App\Support\FinancePdfPresenter::money($t['rejected_amount'] ?? 0, $sym), 'sub' => ($t['rejected_count'] ?? 0) . ' سجل', 'tone' => 'rose', 'is_num' => true],
            ['label' => 'الطلاب المستفيدون', 'value' => number_format((int) ($t['students_count'] ?? 0)), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'متوسط الخصم المعتمد', 'value' => \App\Support\FinancePdfPresenter::money($t['avg_approved_amount'] ?? 0, $sym), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: ملخص التخفيضات حسب القاعدة / البند</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>القاعدة / البند</th>
                <th class="text-center">إجمالي السجلات</th>
                <th class="text-center">المعتمدة</th>
                <th class="text-left">مبلغ المعتمد</th>
                <th class="text-left">مبلغ المعلق</th>
                <th class="text-center">النسبة من المعتمد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['by_rule'] ?? [] as $r)
                <tr>
                    <td class="bold">{{ $r['rule_name'] }}</td>
                    <td class="text-center num">{{ $r['count'] }}</td>
                    <td class="text-center num">{{ $r['approved_count'] }}</td>
                    <td class="num text-left num-pos bold">{{ number_format((float) $r['approved_amount'], 2) }} {{ $sym }}</td>
                    <td class="num text-left">{{ number_format((float) $r['pending_amount'], 2) }} {{ $sym }}</td>
                    <td class="text-center num">{{ $r['share_percent'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد تخفيضات مطابقة</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: التفاصيل الكاملة للتخفيضات</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>الفاتورة</th>
                <th>القاعدة / العنوان</th>
                <th class="text-center">النوع / القيمة</th>
                <th class="text-left">مبلغ الخصم</th>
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
                    <td>{{ $row['title'] ?: $row['rule_name'] }}</td>
                    <td class="text-center num">{{ $row['value'] }} {{ $row['type'] === 'percentage' ? '%' : $sym }}</td>
                    <td class="num text-left bold">{{ number_format((float) $row['calculated_amount'], 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $statusBadges[$row['status']] ?? 'badge-neutral' }}">
                            {{ $statusLabels[$row['status']] ?? $row['status'] }}
                        </span>
                    </td>
                    <td>{{ $row['reason'] ?: '—' }}</td>
                    <td class="num text-center">{{ $row['date'] }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد سجلات تخفيضات</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
