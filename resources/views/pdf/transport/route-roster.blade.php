@extends('pdf.transport.layouts.report')

@section('title', 'كشف ركاب المسار')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;

        $capacity = (int) ($route->vehicle?->capacity ?? 0);
        $passengersCount = $route->activeSubscriptions->count();
        $remaining = $capacity > 0 ? max(0, $capacity - $passengersCount) : 0;
        $pct = $capacity > 0 ? round(($passengersCount / $capacity) * 100, 1) : 0;
        $pctTone = $pct >= 100 ? 'rose' : ($pct >= 90 ? 'amber' : 'emerald');
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'title' => 'كشف ركاب المسار: ' . ($route->name ?? '—'),
        'subtitle' => 'قائمة الطلبة المشتركين النشطين مرتبة حسب تسلسل المحطات وأرقام المقاعد',
        'docNumber' => $route->code ?: ('RT-' . $route->id),
        'filtersSummary' => array_filter([
            $route->zone?->name ? 'المنطقة: ' . $route->zone->name : null,
            $route->route_type ? 'الفترة: ' . T::routeTypeLabel($route->route_type) : null,
            $route->vehicle?->bus_number ? 'حافلة رقم: ' . $route->vehicle->bus_number : null,
        ]),
    ])

    <table class="trp-meta-table">
        <tbody>
            <tr>
                <td class="trp-meta-lbl">المسار</td>
                <td class="trp-meta-val bold" style="width: 36%;">{{ $route->name }}</td>
                <td class="trp-meta-lbl">الحافلة / اللوحة</td>
                <td class="trp-meta-val" style="width: 36%;">
                    {{ $route->vehicle?->bus_number ?? '—' }}
                    @if($route->vehicle?->plate_number) ({{ $route->vehicle->plate_number }}) @endif
                </td>
            </tr>
            <tr>
                <td class="trp-meta-lbl">السائق</td>
                <td class="trp-meta-val">
                    {{ $route->driver?->employee?->user?->name ?? '—' }}
                    @if($route->driver?->emergency_phone || $route->driver?->employee?->user?->phone)
                        <span class="muted num"> — {{ $route->driver->emergency_phone ?: $route->driver->employee->user->phone }}</span>
                    @endif
                </td>
                <td class="trp-meta-lbl">مشرف الحافلة</td>
                <td class="trp-meta-val">
                    {{ $route->attendant?->employee?->user?->name ?? '—' }}
                    @if($route->attendant?->emergency_phone || $route->attendant?->employee?->user?->phone)
                        <span class="muted num"> — {{ $route->attendant->emergency_phone ?: $route->attendant->employee->user->phone }}</span>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'سعة الحافلة', 'value' => $capacity > 0 ? $capacity : '—', 'sub' => 'مقعد', 'tone' => 'slate', 'is_num' => true],
            ['label' => 'الركاب النشطون', 'value' => $passengersCount, 'sub' => 'طالب مسجل', 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المقاعد المتبقية', 'value' => $capacity > 0 ? $remaining : '—', 'sub' => 'شاغر', 'tone' => $remaining === 0 && $capacity > 0 ? 'rose' : 'emerald', 'is_num' => true],
            ['label' => 'نسبة الإشغال', 'value' => $capacity > 0 ? $pct . '%' : '—', 'sub' => $pct >= 100 ? 'مكتملة' : ($pct >= 90 ? 'قريبة من الامتلاء' : 'متاحة'), 'tone' => $pctTone, 'is_num' => true],
        ],
    ])

    <table class="trp-table">
        <thead>
            <tr>
                <th style="width: 5%;" class="text-center">#</th>
                <th style="width: 26%;">اسم الطالب</th>
                <th style="width: 14%;" class="text-center">الهاتف</th>
                <th style="width: 13%;" class="text-center">الاتجاه</th>
                <th style="width: 17%;">محطة الصعود</th>
                <th style="width: 17%;">محطة النزول</th>
                <th style="width: 8%;" class="text-center">المقعد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($route->activeSubscriptions as $i => $sub)
                @php
                    $pTime = $sub->pickupStop?->morning_time ? substr($sub->pickupStop->morning_time, 0, 5) : null;
                    $dTime = $sub->dropoffStop?->evening_time ? substr($sub->dropoffStop->evening_time, 0, 5) : null;
                @endphp
                <tr>
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="bold">{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</td>
                    <td class="text-center num">{{ $sub->student?->user?->phone ?? '—' }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ T::directionBadge($sub->direction) }}">{{ T::directionLabel($sub->direction) }}</span>
                    </td>
                    <td>
                        {{ $sub->pickupStop?->name ?? '—' }}
                        @if($pTime)<div class="muted num">{{ $pTime }}</div>@endif
                    </td>
                    <td>
                        {{ $sub->dropoffStop?->name ?? '—' }}
                        @if($dTime)<div class="muted num">{{ $dTime }}</div>@endif
                    </td>
                    <td class="text-center num bold">{{ $sub->seat_number ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-row">لا يوجد ركاب مسجلون في هذا المسار</td></tr>
            @endforelse
        </tbody>
        @if($passengersCount > 0)
            <tfoot>
                <tr>
                    <td colspan="7">
                        إجمالي الركاب النشطين في المسار: <span class="num">{{ $passengersCount }}</span> طالب
                        @if($capacity > 0) &nbsp;|&nbsp; السعة: <span class="num">{{ $capacity }}</span> &nbsp;|&nbsp; المتبقي: <span class="num">{{ $remaining }}</span> @endif
                    </td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.transport.partials.footer', [
        'design' => $design ?? null,
        'signatures' => [
            ['title' => 'سائق الحافلة', 'name' => $route->driver?->employee?->user?->name ?? '', 'active' => true],
            ['title' => 'مشرف الحافلة', 'name' => $route->attendant?->employee?->user?->name ?? '', 'active' => true],
            ['title' => 'مسؤول النقل والمواصلات', 'name' => '', 'active' => true, 'is_stamp_box' => true],
        ],
    ])
@endsection
