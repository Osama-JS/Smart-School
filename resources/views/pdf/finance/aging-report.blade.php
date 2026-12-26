@extends('pdf.finance.layouts.report')

@section('title', 'تقرير أعمار الديون والمتأخرات')

@section('content')
    @php
        $sym = $setting->currency_symbol ?? 'ريال';
        $t = $report['totals'];
        $studentsCount = is_countable($report['students']) ? count($report['students']) : 0;
    @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'تقرير أعمار الديون والمتأخرات',
        'subtitle' => 'توزيع المتأخرات المالية المستحقة حسب فئات التأخير الزمني',
        'filtersSummary' => ["عدد الطلاب: {$studentsCount}", "العملة: {$sym}"],
        'brandColor' => '#cc2b2b',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => '0 - 30 يوم', 'value' => \App\Support\FinancePdfPresenter::money($t['bucket_0_30'], $sym), 'tone' => 'slate', 'is_num' => true],
            ['label' => '31 - 60 يوم', 'value' => \App\Support\FinancePdfPresenter::money($t['bucket_31_60'], $sym), 'tone' => 'amber', 'is_num' => true],
            ['label' => '61 - 90 يوم', 'value' => \App\Support\FinancePdfPresenter::money($t['bucket_61_90'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'أكثر من 90 يوم', 'value' => \App\Support\FinancePdfPresenter::money($t['bucket_over_90'], $sym), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'إجمالي المتأخرات', 'value' => \App\Support\FinancePdfPresenter::money($t['total_overdue'], $sym), 'tone' => 'rose', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 32px;">#</th>
                <th>الطالب</th>
                <th style="width: 120px;">الصف</th>
                <th class="text-left" style="width: 88px;">0-30 يوم</th>
                <th class="text-left" style="width: 88px;">31-60 يوم</th>
                <th class="text-left" style="width: 88px;">61-90 يوم</th>
                <th class="text-left" style="width: 88px;">+90 يوم</th>
                <th class="text-left" style="width: 100px;">إجمالي المتأخرات</th>
                <th class="text-center" style="width: 80px;">أقصى تأخير</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['students'] as $idx => $row)
                @php $maxDays = (int) $row['max_days_overdue']; @endphp
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td>{{ $row['grade_name'] }}</td>
                    <td class="num text-left {{ (float) $row['bucket_0_30'] > 0 ? '' : 'num-muted' }}">{{ number_format((float) $row['bucket_0_30'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['bucket_31_60'] > 0 ? 'bold' : 'num-muted' }}" style="{{ (float) $row['bucket_31_60'] > 0 ? 'color: #b45309;' : '' }}">{{ number_format((float) $row['bucket_31_60'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['bucket_61_90'] > 0 ? 'num-neg bold' : 'num-muted' }}">{{ number_format((float) $row['bucket_61_90'], 2) }}</td>
                    <td class="num text-left {{ (float) $row['bucket_over_90'] > 0 ? 'num-neg bold' : 'num-muted' }}">{{ number_format((float) $row['bucket_over_90'], 2) }}</td>
                    <td class="num text-left num-neg bold">{{ number_format((float) $row['total_overdue'], 2) }}</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $maxDays > 60 ? 'badge-danger' : ($maxDays > 30 ? 'badge-warning' : 'badge-neutral') }}">
                            {{ $maxDays }} يوم
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد متأخرات مالية حالياً</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">الإجمالي العام ({{ $sym }})</td>
                <td class="num text-left">{{ number_format((float) $t['bucket_0_30'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['bucket_31_60'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['bucket_61_90'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['bucket_over_90'], 2) }}</td>
                <td class="num text-left">{{ number_format((float) $t['total_overdue'], 2) }}</td>
                <td class="text-center">—</td>
            </tr>
        </tfoot>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
