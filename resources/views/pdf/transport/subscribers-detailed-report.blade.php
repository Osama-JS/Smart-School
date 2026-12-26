@extends('pdf.transport.layouts.report')

@section('title', 'كشف المشتركين بالباصات (تفصيلي)')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;
        $grouped = $subscriptions->groupBy('route_id');
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'compact' => true,
        'title' => 'كشف المشتركين بالباصات (تفصيلي)',
        'subtitle' => 'البيانات الكاملة للمسارات والمركبات والطاقم والطلبة وأولياء الأمور والرسوم',
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي المسارات', 'value' => $grouped->count(), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المشتركين', 'value' => $subscriptions->count(), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي الرسوم المتفق عليها', 'value' => T::money($totalFee ?? 0, $currencySymbol ?? 'ريال'), 'tone' => 'emerald', 'is_num' => true],
        ],
    ])

    @forelse($grouped as $routeId => $items)
        @php
            $first = $items->first();
            $route = $first->route;
            $veh = $route?->vehicle;
            $subTotal = (float) $items->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
            $drvPhone = $route?->driver?->emergency_phone ?: ($route?->driver?->employee?->user?->phone ?? '');
            $attPhone = $route?->attendant?->emergency_phone ?: ($route?->attendant?->employee?->user?->phone ?? '');
        @endphp
        <table class="trp-meta-table" style="margin-top: 8px; margin-bottom: 0;">
            <tbody>
                <tr>
                    <td class="trp-meta-lbl" style="width: 9%;">المسار</td>
                    <td class="trp-meta-val bold" style="width: 21%;">{{ $route?->name ?? 'مسار #' . $routeId }}</td>
                    <td class="trp-meta-lbl" style="width: 9%;">المنطقة</td>
                    <td class="trp-meta-val" style="width: 15%;">{{ $route?->zone?->name ?? '—' }}</td>
                    <td class="trp-meta-lbl" style="width: 9%;">الحافلة</td>
                    <td class="trp-meta-val" style="width: 21%;">
                        {{ $veh?->bus_number ?? '—' }}@if($veh?->school_bus_number) ({{ $veh->school_bus_number }})@endif — {{ $veh?->plate_number ?? '—' }}
                    </td>
                    <td class="trp-meta-lbl" style="width: 9%;">الإشغال</td>
                    <td class="trp-meta-val num bold text-center" style="width: 7%;">{{ $items->count() }} / {{ $veh?->capacity ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="trp-meta-lbl">السائق</td>
                    <td class="trp-meta-val" colspan="3">
                        {{ $route?->driver?->employee?->user?->name ?? '—' }}
                        @if($drvPhone) <span class="muted num">— {{ $drvPhone }}</span> @endif
                    </td>
                    <td class="trp-meta-lbl">المشرف</td>
                    <td class="trp-meta-val" colspan="3">
                        {{ $route?->attendant?->employee?->user?->name ?? '—' }}
                        @if($attPhone) <span class="muted num">— {{ $attPhone }}</span> @endif
                    </td>
                </tr>
            </tbody>
        </table>
        <table class="trp-table compact">
            <thead>
                <tr>
                    <th style="width: 3%;" class="text-center">#</th>
                    <th style="width: 13%;">الطالب / الهاتف</th>
                    <th style="width: 12%;">ولي الأمر / الهاتف</th>
                    <th style="width: 12%;">المرحلة / الصف / الشعبة</th>
                    <th style="width: 7%;" class="text-center">الاتجاه</th>
                    <th style="width: 10%;">الصعود (الوقت)</th>
                    <th style="width: 10%;">النزول (الوقت)</th>
                    <th style="width: 4%;" class="text-center">المقعد</th>
                    <th style="width: 7%;" class="text-left">الرسوم</th>
                    <th style="width: 8%;" class="text-center">البدء / الانتهاء</th>
                    <th style="width: 5%;" class="text-center">الحالة</th>
                    <th style="width: 9%;">ملاحظات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items->values() as $i => $sub)
                    @php
                        $div = $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
                        $gradeLabel = trim(implode(' - ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                        $parent = $sub->student?->parents?->first();
                        $pickupTime = $sub->pickupStop?->morning_time ? substr($sub->pickupStop->morning_time, 0, 5) : null;
                        $dropoffTime = $sub->dropoffStop?->evening_time ? substr($sub->dropoffStop->evening_time, 0, 5) : null;
                    @endphp
                    <tr>
                        <td class="text-center num">{{ $i + 1 }}</td>
                        <td>
                            <span class="bold">{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</span>
                            @if($sub->student?->user?->phone)<div class="muted num">{{ $sub->student->user->phone }}</div>@endif
                        </td>
                        <td>
                            {{ $parent?->name ?? '—' }}
                            @if($parent?->phone)<div class="muted num">{{ $parent->phone }}</div>@endif
                        </td>
                        <td>{{ $gradeLabel }}</td>
                        <td class="text-center"><span class="trp-badge {{ T::directionBadge($sub->direction) }}">{{ T::directionLabel($sub->direction) }}</span></td>
                        <td>
                            {{ $sub->pickupStop?->name ?? '—' }}
                            @if($pickupTime)<div class="muted num">{{ $pickupTime }}</div>@endif
                        </td>
                        <td>
                            {{ $sub->dropoffStop?->name ?? '—' }}
                            @if($dropoffTime)<div class="muted num">{{ $dropoffTime }}</div>@endif
                        </td>
                        <td class="text-center num bold">{{ $sub->seat_number ?? '—' }}</td>
                        <td class="text-left num bold">{{ number_format((float) ($sub->agreed_fee ?? 0), 2) }}</td>
                        <td class="text-center num">
                            {{ optional($sub->start_date)->format('Y-m-d') ?? '—' }}
                            @if($sub->end_date)<div class="muted num">{{ $sub->end_date->format('Y-m-d') }}</div>@endif
                        </td>
                        <td class="text-center"><span class="trp-badge {{ T::subscriptionStatusBadge($sub->status) }}">{{ T::subscriptionStatusLabel($sub->status) }}</span></td>
                        <td>{{ $sub->notes ?? '' }}</td>
                    </tr>
                @endforeach
                <tr class="subtotal-row">
                    <td colspan="8" class="text-left">إجمالي المسار ({{ $items->count() }} طالب):</td>
                    <td colspan="4" class="text-left num">{{ number_format($subTotal, 2) }} {{ $currencySymbol }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <table class="trp-table"><tr><td class="empty-row">لا يوجد مشتركون مطابقون للتصفية</td></tr></table>
    @endforelse

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
