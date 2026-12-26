@extends('pdf.transport.layouts.report')

@section('title', 'كشف المشتركين في الباصات حسب الصف والشعبة')

@section('content')
    @php use App\Support\TransportPdfPresenter as T; @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'title' => 'كشف المشتركين في الباصات حسب المرحلة والصف والشعبة',
        'subtitle' => 'توزيع طلبة النقل المدرسي مجمّعاً حسب الفصول الدراسية',
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'عدد المجموعات (صف/شعبة)', 'value' => $grouped->count(), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المشتركين', 'value' => $totalCount ?? 0, 'sub' => 'طالب مشترك', 'tone' => 'brand', 'is_num' => true],
        ],
    ])

    @forelse($grouped as $groupLabel => $items)
        <div class="trp-group-banner">
            {{ $groupLabel }}
            <span class="trp-group-meta">&nbsp;|&nbsp; {{ $items->count() }} طالب مشترك</span>
        </div>
        <table class="trp-table">
            <thead>
                <tr>
                    <th style="width: 4%;" class="text-center">#</th>
                    <th style="width: 22%;">اسم الطالب</th>
                    <th style="width: 11%;" class="text-center">الهاتف</th>
                    <th style="width: 15%;">المسار</th>
                    <th style="width: 7%;" class="text-center">الحافلة</th>
                    <th style="width: 11%;" class="text-center">الاتجاه</th>
                    <th style="width: 12%;">محطة الصعود</th>
                    <th style="width: 12%;">محطة النزول</th>
                    <th style="width: 6%;" class="text-center">المقعد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items->values() as $i => $sub)
                    <tr>
                        <td class="text-center num">{{ $i + 1 }}</td>
                        <td class="bold">{{ $sub->student?->user?->name ?? '#' . $sub->student_id }}</td>
                        <td class="text-center num">{{ $sub->student?->user?->phone ?? '—' }}</td>
                        <td>{{ $sub->route?->name ?? '—' }}</td>
                        <td class="text-center num">{{ $sub->route?->vehicle?->bus_number ?? '—' }}</td>
                        <td class="text-center"><span class="trp-badge {{ T::directionBadge($sub->direction) }}">{{ T::directionLabel($sub->direction) }}</span></td>
                        <td>{{ $sub->pickupStop?->name ?? '—' }}</td>
                        <td>{{ $sub->dropoffStop?->name ?? '—' }}</td>
                        <td class="text-center num bold">{{ $sub->seat_number ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <table class="trp-table"><tr><td class="empty-row">لا يوجد مشتركون مطابقون للتصفية</td></tr></table>
    @endforelse

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
