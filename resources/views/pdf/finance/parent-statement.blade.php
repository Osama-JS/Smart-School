@extends('pdf.finance.layouts.report')

@section('title', 'كشف حساب ولي أمر موحد - ' . ($statement['parent']['name'] ?? ''))

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $periodLabel = ($fromDate ?: 'من البداية') . ' إلى ' . ($toDate ?: 'حتى تاريخه');
        $closingBal = (float) $statement['closing_balance'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف حساب ولي أمر موحد (جميع الأبناء)',
        'subtitle' => 'ملخص أرصدة الأبناء والتسلسل الزمني الموحّد لجميع الحركات المالية',
        'periodLabel' => $periodLabel,
    ])

    <table class="fin-meta-table">
        <tr>
            <td class="fin-meta-lbl">ولي الأمر</td>
            <td class="fin-meta-val bold">{{ $statement['parent']['name'] ?? '—' }}</td>
            <td class="fin-meta-lbl">رقم الجوال</td>
            <td class="fin-meta-val num text-right">{{ $statement['parent']['phone'] ?: '—' }}</td>
        </tr>
        <tr>
            <td class="fin-meta-lbl">عدد الأبناء</td>
            <td class="fin-meta-val num text-right bold">{{ count($statement['children']) }}</td>
            <td class="fin-meta-lbl">العملة المعتمدة</td>
            <td class="fin-meta-val">{{ $sym }}</td>
        </tr>
    </table>

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'الرصيد الافتتاحي', 'value' => \App\Support\FinancePdfPresenter::money($statement['opening_balance'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المدين (+)', 'value' => \App\Support\FinancePdfPresenter::money($statement['total_debit'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي الدائن (-)', 'value' => \App\Support\FinancePdfPresenter::money($statement['total_credit'], $sym), 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'الرصيد الختامي', 'value' => \App\Support\FinancePdfPresenter::money($closingBal, $sym), 'tone' => $closingBal > 0.009 ? 'rose' : 'emerald', 'is_num' => true],
        ],
    ])

    @if(!empty($statement['children']))
        <div class="fin-section-title">ملخص أرصدة الأبناء</div>
        <table class="fin-table">
            <thead>
                <tr>
                    <th>الطالب</th>
                    <th class="text-center" style="width: 82px;">الرقم الأكاديمي</th>
                    <th>الصف / الشعبة</th>
                    <th class="text-left" style="width: 78px;">الرصيد السابق</th>
                    <th class="text-left" style="width: 78px;">المدين</th>
                    <th class="text-left" style="width: 78px;">الدائن</th>
                    <th class="text-left" style="width: 82px;">الرصيد الختامي</th>
                    <th class="text-center" style="width: 48px;">الحركات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($statement['children'] as $child)
                    <tr>
                        <td>
                            <span class="bold">{{ $child['student_name'] }}</span>
                            @if(!empty($child['is_result_blocked']))
                                &nbsp;<span class="fin-badge badge-danger">محجوب</span>
                            @endif
                        </td>
                        <td class="num text-center">{{ $child['username'] }}</td>
                        <td>{{ $child['grade_name'] }} / {{ $child['division_name'] }}</td>
                        <td class="num text-left">{{ number_format((float) $child['opening_balance'], 2) }}</td>
                        <td class="num text-left num-neg">{{ number_format((float) $child['total_debit'], 2) }}</td>
                        <td class="num text-left num-pos">{{ number_format((float) $child['total_credit'], 2) }}</td>
                        <td class="num text-left bold">{{ number_format((float) $child['closing_balance'], 2) }}</td>
                        <td class="num text-center">{{ $child['entries_count'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="fin-section-title">التسلسل الزمني الموحّد للحركات</div>
    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 76px;">التاريخ</th>
                <th style="width: 120px;">الطالب</th>
                <th class="text-center" style="width: 86px;">نوع الحركة</th>
                <th>البيان</th>
                <th class="text-left" style="width: 76px;">مدين (+)</th>
                <th class="text-left" style="width: 76px;">دائن (-)</th>
                <th class="text-left" style="width: 82px;">الرصيد التراكمي</th>
            </tr>
        </thead>
        <tbody>
            <tr class="opening-row">
                <td colspan="6">الرصيد الافتتاحي قبل الفترة</td>
                <td class="num text-left">{{ number_format((float) $statement['opening_balance'], 2) }}</td>
            </tr>
            @forelse($statement['entries'] as $entry)
                <tr>
                    <td class="num text-center">{{ $entry['entry_date'] }}</td>
                    <td class="bold">{{ $entry['student_name'] }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ \App\Support\FinancePdfPresenter::entryTypeBadge($entry['entry_type']) }}">
                            {{ \App\Support\FinancePdfPresenter::entryTypeLabel($entry['entry_type']) }}
                        </span>
                    </td>
                    <td>{{ $entry['description'] }}</td>
                    <td class="num text-left {{ (float) $entry['debit'] > 0 ? 'num-neg' : 'num-muted' }}">
                        {{ (float) $entry['debit'] > 0 ? number_format((float) $entry['debit'], 2) : '—' }}
                    </td>
                    <td class="num text-left {{ (float) $entry['credit'] > 0 ? 'num-pos' : 'num-muted' }}">
                        {{ (float) $entry['credit'] > 0 ? number_format((float) $entry['credit'], 2) : '—' }}
                    </td>
                    <td class="num text-left bold">{{ number_format((float) $entry['running_balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا توجد حركات مالية مسجلة ضمن الفترة المحددة</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">الإجمالي العام / الرصيد الختامي ({{ $sym }})</td>
                <td class="num text-left">{{ number_format((float) $statement['total_debit'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $statement['total_credit'], 2) }}</td>
                <td class="num text-left">{{ number_format($closingBal, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
