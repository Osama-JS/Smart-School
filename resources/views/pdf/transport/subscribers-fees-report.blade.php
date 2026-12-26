@extends('pdf.transport.layouts.report')

@section('title', 'كشف المشتركين في الباصات مع الرسوم')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;
        $grouped = $subscriptions->groupBy('route_id');
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'title' => 'كشف المشتركين في الباصات مع الرسوم',
        'subtitle' => 'توزيع المشتركين والرسوم المتفق عليها مجمّعة حسب المسار والحافلة',
        'filtersSummary' => array_filter([
            !empty($statusFilter) ? 'الحالة: ' . T::subscriptionStatusLabel($statusFilter) : null,
            'العملة: ' . ($currencySymbol ?? 'ريال'),
        ]),
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'عدد المسارات', 'value' => $grouped->count(), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المشتركين', 'value' => $subscriptions->count(), 'tone' => 'brand', 'is_num' => true],
            ['label' => 'إجمالي الرسوم المتفق عليها', 'value' => T::money($totalFee ?? 0, $currencySymbol ?? 'ريال'), 'tone' => 'emerald', 'is_num' => true],
        ],
    ])

    @forelse($grouped as $routeId => $items)
        @php
            $first = $items->first();
            $routeName = $first->route?->name ?? 'مسار #' . $routeId;
            $busNumber = $first->route?->vehicle?->bus_number ?? '—';
            $subTotal = (float) $items->sum(fn ($s) => (float) ($s->agreed_fee ?? 0));
        @endphp
        <div class="trp-group-banner">
            المسار: {{ $routeName }}
            <span class="trp-group-meta">&nbsp;|&nbsp; الحافلة: {{ $busNumber }} &nbsp;|&nbsp; عدد الطلاب: {{ $items->count() }}</span>
        </div>
        <table class="trp-table">
            <thead>
                <tr>
                    <th style="width: 4%;" class="text-center">#</th>
                    <th style="width: 21%;">الطالب</th>
                    <th style="width: 19%;">المرحلة / الصف / الشعبة</th>
                    <th style="width: 11%;" class="text-center">الهاتف</th>
                    <th style="width: 10%;" class="text-center">الاتجاه</th>
                    <th style="width: 13%;">المحطة</th>
                    <th style="width: 6%;" class="text-center">المقعد</th>
                    <th style="width: 9%;" class="text-left">الرسوم ({{ $currencySymbol }})</th>
                    <th style="width: 7%;" class="text-center">الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items->values() as $i => $sub)
                    @php
                        $div = $sub->enrollment?->division ?? $sub->student?->currentEnrollment?->division;
                        $gradeLabel = trim(implode(' - ', array_filter([$div?->grade?->section?->name, $div?->grade?->name, $div?->name]))) ?: '—';
                    @endphp
                    <tr>
                        <td class="text-center num">{{ $i + 1 }}</td>
                        <td class="bold">{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</td>
                        <td>{{ $gradeLabel }}</td>
                        <td class="text-center num">{{ $sub->student?->user?->phone ?? '—' }}</td>
                        <td class="text-center"><span class="trp-badge {{ T::directionBadge($sub->direction) }}">{{ T::directionLabel($sub->direction) }}</span></td>
                        <td>{{ $sub->pickupStop?->name ?? '—' }}</td>
                        <td class="text-center num">{{ $sub->seat_number ?? '—' }}</td>
                        <td class="text-left num bold">{{ number_format((float) ($sub->agreed_fee ?? 0), 2) }}</td>
                        <td class="text-center"><span class="trp-badge {{ T::subscriptionStatusBadge($sub->status) }}">{{ T::subscriptionStatusLabel($sub->status) }}</span></td>
                    </tr>
                @endforeach
                <tr class="subtotal-row">
                    <td colspan="7" class="text-left">إجمالي المسار ({{ $items->count() }} طالب):</td>
                    <td colspan="2" class="text-left num">{{ number_format($subTotal, 2) }} {{ $currencySymbol }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <table class="trp-table"><tr><td class="empty-row">لا يوجد مشتركون مطابقون للتصفية</td></tr></table>
    @endforelse

    @if($subscriptions->count() > 0)
        <div class="trp-callout bold">
            الإجمالي العام: <span class="num">{{ $subscriptions->count() }}</span> طالب &nbsp;|&nbsp;
            إجمالي الرسوم: <span class="num">{{ T::money($totalFee ?? 0, $currencySymbol ?? 'ريال') }}</span>
        </div>
    @endif

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
