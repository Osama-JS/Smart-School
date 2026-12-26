@extends('pdf.finance.layouts.report')

@section('title', 'كشف الطلاب بدون بنود الرسوم الدراسية')

@section('content')
    @php $t = $report['totals']; @endphp

    @include('pdf.finance.partials.header', [
        'design' => $design,
        'title' => 'كشف الطلاب بدون بنود الرسوم الدراسية',
        'subtitle' => 'تقرير رقابي للطلاب المقيدين الذين لم تُفوتر لهم الرسوم أو ينقصهم بند محدد',
        'filtersSummary' => ['البند المفحوص: ' . ($t['target_fee_type_name'] ?? 'أي بند رسوم')],
        'brandColor' => '#325518',
        'compact' => true,
    ])

    @include('pdf.finance.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي الطلاب المقيدين', 'value' => number_format((int) $t['total_enrolled']), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'بدون البند / الرسوم', 'value' => number_format((int) $t['students_count']), 'tone' => 'amber', 'is_num' => true],
            ['label' => 'بدون أي فاتورة', 'value' => number_format((int) $t['no_invoice_count']), 'tone' => 'rose', 'is_num' => true],
            ['label' => 'فاتورة بدون البند', 'value' => number_format((int) $t['missing_item_count']), 'tone' => 'amber', 'is_num' => true],
        ],
    ])

    <table class="fin-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 28px;">#</th>
                <th>الطالب</th>
                <th class="text-center">الرقم الأكاديمي</th>
                <th>الصف / الشعبة</th>
                <th>ولي الأمر / الجوال</th>
                <th class="text-center">النقل</th>
                <th class="text-center">رقم الفاتورة</th>
                <th class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $idx => $row)
                <tr>
                    <td class="text-center num">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $row['student_name'] }}</td>
                    <td class="text-center num">{{ $row['username'] }}</td>
                    <td>{{ $row['grade_name'] }} / {{ $row['division_name'] }}</td>
                    <td>{{ $row['parent_name'] }} @if($row['parent_phone']) — <span class="num">{{ $row['parent_phone'] }}</span>@endif</td>
                    <td class="text-center">
                        <span class="fin-badge {{ $row['transport_subscription'] ? 'badge-info' : 'badge-neutral' }}">
                            {{ $row['transport_subscription'] ? 'مشترك' : 'لا' }}
                        </span>
                    </td>
                    <td class="text-center num">{{ $row['invoice_number'] ?: '—' }}</td>
                    <td class="text-center">
                        @if($row['missing_reason'] === 'no_invoice')
                            <span class="fin-badge badge-danger">بدون أي فاتورة</span>
                        @else
                            <span class="fin-badge badge-warning">فاتورة بدون البند</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">ممتاز! جميع الطلاب المقيدين لديهم بنود الرسوم المحددة</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.finance.partials.footer', ['design' => $design])
@endsection
