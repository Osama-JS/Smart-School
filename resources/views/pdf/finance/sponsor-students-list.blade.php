@extends('pdf.finance.layouts.report')

@section('title', 'كشف الطلاب المكفولين - ' . $sponsor->name)

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $activeRows = $sponsorships->where('status', '!=', 'cancelled');
        $totalSponsored = (float) $activeRows->sum('sponsored_amount');
        $totalPaid = (float) $activeRows->sum('paid_amount');
        $totalRemaining = (float) $activeRows->sum('remaining_amount');
        $activeStudentsCount = $activeRows->pluck('student_id')->unique()->count();
        $statusLabels = ['active' => 'نشطة', 'suspended' => 'معلقة', 'completed' => 'مسددة', 'cancelled' => 'ملغاة'];
        $statusBadges = ['active' => 'badge-success', 'suspended' => 'badge-warning', 'completed' => 'badge-info', 'cancelled' => 'badge-danger'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الطلاب المكفولين',
        'subtitle' => $sponsor->name . ($sponsor->code ? " ({$sponsor->code})" : ''),
        'academicYearLabel' => $academicYear?->name ?? 'جميع السنوات',
        'filtersSummary' => ["الطلاب (غير الملغاة): {$activeStudentsCount}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الطلاب المكفولون', 'value' => number_format($activeStudentsCount), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الكفالات', 'value' => \App\Support\FinancePdfPresenter::money($totalSponsored, $sym), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي المدفوع', 'value' => \App\Support\FinancePdfPresenter::money($totalPaid, $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'إجمالي المتبقي', 'value' => \App\Support\FinancePdfPresenter::money($totalRemaining, $sym), 'tone' => $totalRemaining > 0.009 ? 'rose' : 'emerald', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 28px;">#</th>
                <th>اسم الطالب</th>
                <th>الصف / الشعبة</th>
                <th>رقم الفاتورة</th>
                <th class="text-center">التغطية</th>
                <th class="text-left">المبلغ المكفول</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sponsorships as $idx => $row)
                @php
                    $grade = $row->student?->currentEnrollment?->division?->grade?->name;
                    $division = $row->student?->currentEnrollment?->division?->name;
                    $gradeLabel = trim(($grade ?? '') . ($division ? ' - ' . $division : '')) ?: '—';
                @endphp
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row->student?->user?->name ?? '—' }}</td>
                    <td>{{ $gradeLabel }}</td>
                    <td class="num text-right">{{ $row->invoice?->invoice_number ?? '—' }}</td>
                    <td class="text-center num">{{ $row->coverage_type === 'percentage' ? $row->coverage_value . '%' : number_format((float) $row->coverage_value, 2) . ' ' . $sym }}</td>
                    <td class="num text-left">{{ number_format((float) $row->sponsored_amount, 2) }}</td>
                    <td class="num text-left num-pos">{{ number_format((float) $row->paid_amount, 2) }}</td>
                    <td class="num text-left bold {{ (float) $row->remaining_amount > 0.009 ? 'num-neg' : 'num-muted' }}">{{ number_format((float) $row->remaining_amount, 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $statusBadges[$row->status] ?? 'badge-neutral' }}">
                            {{ $statusLabels[$row->status] ?? $row->status }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد كفالات طلاب مسجلة لهذه الجهة</td></tr>
            @endforelse
        </tbody>
        @if($sponsorships->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5">الإجمالي (باستثناء الكفالات الملغاة — {{ $sym }})</td>
                    <td class="num text-left">{{ number_format($totalSponsored, 2) }}</td>
                    <td class="num text-left">{{ number_format($totalPaid, 2) }}</td>
                    <td class="num text-left">{{ number_format($totalRemaining, 2) }}</td>
                    <td class="text-center">—</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
