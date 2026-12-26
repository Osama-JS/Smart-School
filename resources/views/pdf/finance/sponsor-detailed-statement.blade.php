@extends('pdf.finance.layouts.report')

@section('title', 'كشف حساب الجهة المانحة التفصيلي - ' . ($statement['sponsor']->name ?? ''))

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $sp = $statement['sponsor'];
        $s = $statement['summary'];
        $statusLabels = ['active' => 'نشطة', 'suspended' => 'معلقة', 'completed' => 'مسددة', 'cancelled' => 'ملغاة'];
        $statusBadges = ['active' => 'badge-success', 'suspended' => 'badge-warning', 'completed' => 'badge-info', 'cancelled' => 'badge-danger'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف حساب تفصيلي للجهة المانحة',
        'subtitle' => $sp->name . ($sp->code ? " ({$sp->code})" : ''),
        'filtersSummary' => ["الطلاب المكفولون: {$s['students_count']}", "العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الرصيد الافتتاحي', 'value' => \App\Support\FinancePdfPresenter::money($s['opening_balance'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدين (كفالات)', 'value' => \App\Support\FinancePdfPresenter::money($s['total_debit'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي الدائن (دفعات)', 'value' => \App\Support\FinancePdfPresenter::money($s['total_credit'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الرصيد المتبقي المستحق', 'value' => \App\Support\FinancePdfPresenter::money($s['closing_balance'], $sym), 'tone' => (float) $s['closing_balance'] > 0.009 ? 'rose' : 'emerald', 'is_num' => true],
            ['label' => 'الطلاب المكفولون', 'value' => number_format((int) $s['students_count']), 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    <div class="fin-section-title">أولاً: الطلاب المكفولون</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th>الطالب</th>
                <th>الفاتورة</th>
                <th class="text-center">التغطية</th>
                <th class="text-left">المبلغ المكفول</th>
                <th class="text-left">المدفوع</th>
                <th class="text-left">المتبقي</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['sponsorships'] as $row)
                <tr>
                    <td class="bold">{{ $row->student?->user?->name ?? '—' }}</td>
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
                <tr><td colspan="7" class="empty-row">لا توجد كفالات طلاب</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="fin-section-title">ثانياً: حركة الحساب التفصيلية (دفتر الأستاذ)</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 82px;">التاريخ</th>
                <th>البيان</th>
                <th>الطالب</th>
                <th class="text-left" style="width: 88px;">مدين</th>
                <th class="text-left" style="width: 88px;">دائن</th>
                <th class="text-left" style="width: 96px;">الرصيد التراكمي</th>
            </tr>
        </thead>
        <tbody>
            @forelse($statement['entries'] as $e)
                <tr>
                    <td class="num text-center">{{ $e->entry_date?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $e->description }}</td>
                    <td>{{ $e->student?->user?->name ?? '—' }}</td>
                    <td class="num text-left {{ (float) $e->debit > 0 ? 'num-neg' : 'num-muted' }}">{{ (float) $e->debit > 0 ? number_format((float) $e->debit, 2) : '—' }}</td>
                    <td class="num text-left {{ (float) $e->credit > 0 ? 'num-pos' : 'num-muted' }}">{{ (float) $e->credit > 0 ? number_format((float) $e->credit, 2) : '—' }}</td>
                    <td class="num text-left bold">{{ number_format((float) $e->running_balance, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد حركات مالية</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
