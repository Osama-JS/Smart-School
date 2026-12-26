@extends('pdf.finance.layouts.report')

@section('title', 'كشف حساب طالب - ' . ($student->user?->name ?? ''))

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $fromFilter = $filters['from_date'] ?? null;
        $toFilter = $filters['to_date'] ?? null;
        $periodLabel = ($fromFilter || $toFilter)
            ? (($fromFilter ?: 'البداية') . ' إلى ' . ($toFilter ?: 'اليوم'))
            : 'كامل الفترة المالية';
        $closingBal = (float) $statement['closing_balance'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف حساب طالب (Statement of Account)',
        'subtitle' => 'حركة الحساب التفصيلية والأرصدة التراكمية للطالب',
        'periodLabel' => $periodLabel,
    ])

    <table class="fin-meta-table">
        <tr>
            <td class="fin-meta-lbl">اسم الطالب</td>
            <td class="fin-meta-val bold">{{ $student->user?->name ?? '—' }}</td>
            <td class="fin-meta-lbl">الرقم الأكاديمي</td>
            <td class="fin-meta-val num text-right">{{ $student->user?->username ?? '—' }}</td>
        </tr>
        <tr>
            <td class="fin-meta-lbl">الصف / الشعبة</td>
            <td class="fin-meta-val">
                {{ $student->currentEnrollment?->division?->grade?->name ?? '—' }}
                @if($student->currentEnrollment?->division?->name)
                    / {{ $student->currentEnrollment->division->name }}
                @endif
            </td>
            <td class="fin-meta-lbl">العملة المعتمدة</td>
            <td class="fin-meta-val">{{ $sym }}</td>
        </tr>
    </table>

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الرصيد الافتتاحي', 'value' => \App\Support\FinancePdfPresenter::money($statement['opening_balance'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدين (+)', 'value' => \App\Support\FinancePdfPresenter::money($statement['total_debit'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي الدائن (-)', 'value' => \App\Support\FinancePdfPresenter::money($statement['total_credit'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الرصيد الختامي', 'value' => \App\Support\FinancePdfPresenter::money($closingBal, $sym), 'tone' => $closingBal > 0.009 ? 'rose' : 'emerald', 'is_num' => true, 'sub' => $closingBal > 0.009 ? 'مستحق على الطالب' : ($closingBal < -0.009 ? 'رصيد دائن للطالب' : 'الحساب مسدّد')],
        ],
    ])

    <div class="fin-section-title">سجل الحركات المالية التفصيلي</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 82px;">التاريخ</th>
                <th class="text-center" style="width: 96px;">نوع الحركة</th>
                <th>البيان</th>
                <th class="text-left" style="width: 88px;">مدين (+)</th>
                <th class="text-left" style="width: 88px;">دائن (-)</th>
                <th class="text-left" style="width: 96px;">الرصيد التراكمي</th>
            </tr>
        </thead>
        <tbody>
            <tr class="opening-row">
                <td colspan="5">الرصيد الافتتاحي قبل الفترة</td>
                <td class="num text-left">{{ number_format((float) $statement['opening_balance'], 2) }}</td>
            </tr>
            @forelse($statement['entries'] as $entry)
                <tr>
                    <td class="text-center num">{{ $entry->entry_date?->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::entryTypeBadge($entry->entry_type) }}">
                            {{ \App\Support\FinancePdfPresenter::entryTypeLabel($entry->entry_type) }}
                        </span>
                    </td>
                    <td>{{ $entry->description }}</td>
                    <td class="num text-left {{ (float) $entry->debit > 0 ? 'num-neg' : 'num-muted' }}">
                        {{ (float) $entry->debit > 0 ? number_format((float) $entry->debit, 2) : '—' }}
                    </td>
                    <td class="num text-left {{ (float) $entry->credit > 0 ? 'num-pos' : 'num-muted' }}">
                        {{ (float) $entry->credit > 0 ? number_format((float) $entry->credit, 2) : '—' }}
                    </td>
                    <td class="num text-left bold">{{ number_format((float) $entry->running_balance, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-row">لا توجد حركات مالية مسجلة ضمن الفترة المحددة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">الإجمالي العام / الرصيد الختامي ({{ $sym }})</td>
                <td class="num text-left">{{ number_format((float) $statement['total_debit'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $statement['total_credit'], 2) }}</td>
                <td class="num text-left">{{ number_format($closingBal, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
