@extends('pdf.finance.layouts.report')

@section('title', 'كشف الأرصدة الدائنة والفوائض للطلاب')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الأرصدة الدائنة والفوائض للطلاب',
        'subtitle' => 'حصر المبالغ الفائضة والأرصدة الدائنة المستحقة للطلاب بعد تسوية الفواتير',
        'academicYearLabel' => $academicYear?->name ?? 'جميع الأعوام',
        'filtersSummary' => ["العملة: {$sym}"],
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'عدد الطلاب ذوي الفائض', 'value' => number_format((int) $t['students_count']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي الفوائض الدائنة', 'value' => \App\Support\FinancePdfPresenter::money($t['total_credit_balance'], $sym), 'tone' => 'emerald', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 30px;">#</th>
                <th>الطالب</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر</th>
                <th class="text-center">الهاتف</th>
                <th class="text-center">آخر حركة</th>
                <th>آخر بيان</th>
                <th class="text-left">مبلغ الفائض الدائن ({{ $sym }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $i => $row)
                <tr>
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }}</td>
                    <td class="text-center num">{{ $row['parent_phone'] ?: '—' }}</td>
                    <td class="text-center num">{{ $row['last_entry_date'] }}</td>
                    <td>{{ $row['last_description'] }}</td>
                    <td class="num text-left bold num-pos">{{ number_format((float) $row['credit_amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد أرصدة دائنة للطلاب حالياً</td></tr>
            @endforelse
        </tbody>
        @if(!empty($report['students']))
            <tfoot>
                <tr>
                    <td colspan="7">إجمالي الأرصدة الدائنة المستحقة للطلاب ({{ $sym }})</td>
                    <td class="num text-left">{{ number_format((float) $t['total_credit_balance'], 2) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
