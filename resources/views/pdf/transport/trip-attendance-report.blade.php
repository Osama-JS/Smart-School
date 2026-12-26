@extends('pdf.transport.layouts.report')

@section('title', 'تقرير حضور الرحلة')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;

        $periodLabel = T::periodLabel($trip->period);
        $totalCount = $trip->attendances->count();
        $pendingCount = $trip->attendances->where('status', 'pending')->count();
        $boardedCount = $trip->attendances->where('status', 'boarded')->count();
        $droppedCount = $trip->attendances->where('status', 'dropped_off')->count();
        $absentCount = $trip->attendances->where('status', 'absent')->count();
        $cleared = (bool) $trip->all_students_cleared;
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'title' => 'تقرير حضور الرحلة — ' . ($trip->route?->name ?? '—') . ' (' . $periodLabel . ')',
        'subtitle' => 'سجل الصعود والنزول وتأكيد خلو الحافلة من الطلاب',
        'docNumber' => 'TRP-' . $trip->id,
        'statusLabel' => $cleared ? 'تم تأكيد خلو الحافلة' : 'لم يُؤكَّد الخلو بعد',
        'statusBadge' => $cleared ? 'badge-success' : 'badge-warning',
        'filtersSummary' => array_filter([
            'التاريخ: ' . (optional($trip->trip_date)->format('Y-m-d') ?? '—'),
            'الفترة: ' . $periodLabel,
            $trip->vehicle?->bus_number ? 'الحافلة: ' . $trip->vehicle->bus_number : null,
        ]),
    ])

    <table class="trp-meta-table">
        <tbody>
            <tr>
                <td class="trp-meta-lbl">التاريخ</td>
                <td class="trp-meta-val num" style="width: 19%;">{{ optional($trip->trip_date)->format('Y-m-d') ?? '—' }}</td>
                <td class="trp-meta-lbl">الحافلة</td>
                <td class="trp-meta-val" style="width: 19%;">{{ $trip->vehicle?->bus_number ?? '—' }}</td>
                <td class="trp-meta-lbl">البدء / الإغلاق</td>
                <td class="trp-meta-val num" style="width: 20%;">
                    {{ optional($trip->started_at)->format('H:i') ?? '—' }} / {{ optional($trip->completed_at)->format('H:i') ?? '—' }}
                </td>
            </tr>
            <tr>
                <td class="trp-meta-lbl">السائق</td>
                <td class="trp-meta-val" colspan="2">{{ $trip->driver?->employee?->user?->name ?? '—' }}</td>
                <td class="trp-meta-lbl">مشرف الحافلة</td>
                <td class="trp-meta-val" colspan="2">{{ $trip->attendant?->employee?->user?->name ?? '—' }}</td>
            </tr>
        </tbody>
    </table>

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي الركاب', 'value' => $totalCount, 'tone' => 'brand', 'is_num' => true],
            ['label' => 'نزل بأمان', 'value' => $droppedCount, 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'صعد الحافلة', 'value' => $boardedCount, 'tone' => 'slate', 'is_num' => true],
            ['label' => 'غائب', 'value' => $absentCount, 'tone' => $absentCount > 0 ? 'rose' : 'slate', 'is_num' => true],
            ['label' => 'انتظار', 'value' => $pendingCount, 'tone' => $pendingCount > 0 ? 'amber' : 'slate', 'is_num' => true],
        ],
    ])

    <table class="trp-table">
        <thead>
            <tr>
                <th style="width: 5%;" class="text-center">#</th>
                <th style="width: 26%;">اسم الطالب</th>
                <th style="width: 19%;">المحطة</th>
                <th style="width: 13%;" class="text-center">الحالة</th>
                <th style="width: 10%;" class="text-center">وقت الصعود</th>
                <th style="width: 10%;" class="text-center">وقت النزول</th>
                <th style="width: 17%;">ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($trip->attendances as $i => $att)
                <tr>
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="bold">{{ $att->student?->user?->name ?? '#' . $att->student_id }}</td>
                    <td>{{ $att->stop?->name ?? '—' }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ T::attendanceStatusBadge($att->status) }}">{{ T::attendanceStatusLabel($att->status) }}</span>
                    </td>
                    <td class="text-center num">{{ optional($att->boarded_at)->format('H:i') ?? '—' }}</td>
                    <td class="text-center num">{{ optional($att->dropped_at)->format('H:i') ?? '—' }}</td>
                    <td>{{ $att->notes ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا توجد سجلات حضور مسجلة لهذه الرحلة</td></tr>
            @endforelse
        </tbody>
        @if($totalCount > 0)
            <tfoot>
                <tr>
                    <td colspan="7">
                        إجمالي الركاب: <span class="num">{{ $totalCount }}</span> &nbsp;|&nbsp;
                        نزل بأمان: <span class="num">{{ $droppedCount }}</span> &nbsp;|&nbsp;
                        صعد: <span class="num">{{ $boardedCount }}</span> &nbsp;|&nbsp;
                        غائب: <span class="num">{{ $absentCount }}</span> &nbsp;|&nbsp;
                        انتظار: <span class="num">{{ $pendingCount }}</span>
                    </td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.transport.partials.footer', [
        'design' => $design ?? null,
        'signatures' => [
            ['title' => 'سائق الحافلة', 'name' => $trip->driver?->employee?->user?->name ?? '', 'active' => true],
            ['title' => 'مشرف الحافلة (تأكيد الخلو)', 'name' => $trip->attendant?->employee?->user?->name ?? '', 'active' => true],
            ['title' => 'مسؤول النقل والمواصلات', 'name' => '', 'active' => true, 'is_stamp_box' => true],
        ],
    ])
@endsection
