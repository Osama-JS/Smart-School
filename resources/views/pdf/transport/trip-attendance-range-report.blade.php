@extends('pdf.transport.layouts.report')

@section('title', 'كشف الحضور والانصراف للمشتركين في الباصات')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;
        $attPct = (float) ($summary['attendance_pct'] ?? 0);
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'compact' => true,
        'title' => 'كشف الحضور والانصراف للمشتركين في الباصات',
        'subtitle' => 'سجل تفصيلي لعمليات الصعود والنزول خلال الفترة المحددة',
        'periodLabel' => ($dateFrom ?? '—') . ' إلى ' . ($dateTo ?? '—'),
        'filtersSummary' => array_filter([
            'إجمالي السجلات: ' . ($summary['total'] ?? 0),
        ]),
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي السجلات', 'value' => $summary['total'] ?? 0, 'tone' => 'brand', 'is_num' => true],
            ['label' => 'نزل بأمان', 'value' => $summary['dropped_off'] ?? 0, 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'صعد الحافلة', 'value' => $summary['boarded'] ?? 0, 'tone' => 'slate', 'is_num' => true],
            ['label' => 'غائب', 'value' => $summary['absent'] ?? 0, 'tone' => ($summary['absent'] ?? 0) > 0 ? 'rose' : 'slate', 'is_num' => true],
            ['label' => 'نسبة الحضور', 'value' => $attPct . '%', 'tone' => $attPct >= 90 ? 'emerald' : ($attPct >= 75 ? 'amber' : 'rose'), 'is_num' => true],
        ],
    ])

    <table class="trp-table compact">
        <thead>
            <tr>
                <th style="width: 3%;" class="text-center">#</th>
                <th style="width: 8%;" class="text-center">التاريخ</th>
                <th style="width: 6%;" class="text-center">الفترة</th>
                <th style="width: 13%;">المسار</th>
                <th style="width: 6%;" class="text-center">الحافلة</th>
                <th style="width: 16%;">الطالب</th>
                <th style="width: 11%;">المحطة</th>
                <th style="width: 8%;" class="text-center">الحالة</th>
                <th style="width: 10%;" class="text-center">وقت الصعود</th>
                <th style="width: 10%;" class="text-center">وقت النزول</th>
                <th style="width: 9%;">ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="text-center num">{{ optional($row->trip?->trip_date)->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center">{{ T::periodLabel($row->trip?->period) }}</td>
                    <td>{{ $row->trip?->route?->name ?? '—' }}</td>
                    <td class="text-center num">{{ $row->trip?->vehicle?->bus_number ?? '—' }}</td>
                    <td class="bold">{{ $row->student?->user?->name ?? '#' . $row->student_id }}</td>
                    <td>{{ $row->stop?->name ?? '—' }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ T::attendanceStatusBadge($row->status) }}">{{ T::attendanceStatusLabel($row->status) }}</span>
                    </td>
                    <td class="text-center num">{{ optional($row->boarded_at)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="text-center num">{{ optional($row->dropped_at)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>{{ $row->notes ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="empty-row">لا توجد سجلات حضور وانصراف مطابقة للتصفية</td></tr>
            @endforelse
        </tbody>
        @if(($summary['total'] ?? 0) > 0)
            <tfoot>
                <tr>
                    <td colspan="11">
                        إجمالي السجلات: <span class="num">{{ $summary['total'] }}</span> &nbsp;|&nbsp;
                        انتظار: <span class="num">{{ $summary['pending'] ?? 0 }}</span> &nbsp;|&nbsp;
                        نسبة الحضور: <span class="num">{{ $attPct }}%</span>
                    </td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
