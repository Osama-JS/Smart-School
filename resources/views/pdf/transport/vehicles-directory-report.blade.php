@extends('pdf.transport.layouts.report')

@section('title', 'كشف بيانات الباصات والسائقين')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;

        $totalVehicles = $vehicles->count();
        $activeCount = $vehicles->where('status', 'active')->count();
        $inactiveCount = $totalVehicles - $activeCount;
        $totalCap = (int) $vehicles->sum('capacity');
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'compact' => true,
        'title' => 'كشف بيانات الباصات والسائقين',
        'subtitle' => 'دليل الأسطول المدرسي الشامل مع بيانات الكروت والرخص والتأمين والطاقم التشغيلي',
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي الحافلات', 'value' => $totalVehicles, 'sub' => 'مركبة', 'tone' => 'brand', 'is_num' => true],
            ['label' => 'حافلات نشطة', 'value' => $activeCount, 'sub' => 'في الخدمة', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'متوقفة / صيانة', 'value' => $inactiveCount, 'sub' => 'خارج الخدمة', 'tone' => $inactiveCount > 0 ? 'amber' : 'slate', 'is_num' => true],
            ['label' => 'إجمالي السعة', 'value' => $totalCap, 'sub' => 'مقعد', 'tone' => 'slate', 'is_num' => true],
        ],
    ])

    <table class="trp-table compact">
        <thead>
            <tr>
                <th style="width: 3%;" class="text-center">#</th>
                <th style="width: 6%;" class="text-center">الحافلة</th>
                <th style="width: 6%;" class="text-center">المدرسي</th>
                <th style="width: 8%;" class="text-center">اللوحة</th>
                <th style="width: 9%;">الموديل / الصنع</th>
                <th style="width: 4%;" class="text-center">السعة</th>
                <th style="width: 9%;">رقم الكرت / الإصدار</th>
                <th style="width: 7%;" class="text-center">انتهاء الكرت</th>
                <th style="width: 7%;" class="text-center">انتهاء الرخصة</th>
                <th style="width: 7%;" class="text-center">انتهاء التأمين</th>
                <th style="width: 13%;">السائق / الدرجة</th>
                <th style="width: 8%;" class="text-center">رخصة القيادة</th>
                <th style="width: 8%;">المسارات</th>
                <th style="width: 5%;" class="text-center">الحالة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($vehicles as $i => $v)
                <tr>
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="text-center num bold">{{ $v->bus_number }}</td>
                    <td class="text-center num">{{ $v->school_bus_number ?? '—' }}</td>
                    <td class="text-center">{{ $v->plate_number ?? '—' }}</td>
                    <td>{{ trim(($v->model ?? '') . ($v->manufacture_year ? ' (' . $v->manufacture_year . ')' : '')) ?: '—' }}</td>
                    <td class="text-center num bold">{{ $v->capacity }}</td>
                    <td>
                        <span class="num">{{ $v->card_number ?? '—' }}</span>
                        @if($v->card_issue_place)<div class="muted">{{ $v->card_issue_place }}</div>@endif
                    </td>
                    <td class="text-center num {{ T::dateExpiryClass($v->card_expiry_date) }}">{{ optional($v->card_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center num {{ T::dateExpiryClass($v->license_expiry_date) }}">{{ optional($v->license_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center num {{ T::dateExpiryClass($v->insurance_expiry_date) }}">{{ optional($v->insurance_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>
                        <span class="bold">{{ $v->driver?->employee?->user?->name ?? '—' }}</span>
                        @if($v->driver?->employee?->jobGrade?->name)<div class="muted">{{ $v->driver->employee->jobGrade->name }}</div>@endif
                        @if($v->driver?->emergency_phone || $v->driver?->employee?->user?->phone)
                            <div class="muted num">{{ $v->driver->emergency_phone ?: $v->driver->employee->user->phone }}</div>
                        @endif
                    </td>
                    <td class="text-center">
                        <span class="num">{{ $v->driver?->license_number ?? '—' }}</span>
                        @if($v->driver?->license_expiry_date)
                            <div class="num {{ T::dateExpiryClass($v->driver->license_expiry_date) }}" style="font-size: 7px;">{{ $v->driver->license_expiry_date->format('Y-m-d') }}</div>
                        @endif
                    </td>
                    <td>{{ $v->routes->pluck('name')->implode('، ') ?: '—' }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ T::vehicleStatusBadge($v->status) }}">{{ T::vehicleStatusLabel($v->status) }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="14" class="empty-row">لا توجد حافلات مطابقة للتصفية</td></tr>
            @endforelse
        </tbody>
        @if($totalVehicles > 0)
            <tfoot>
                <tr>
                    <td colspan="5">الإجمالي: <span class="num">{{ $totalVehicles }}</span> حافلة (نشطة: <span class="num">{{ $activeCount }}</span> | متوقفة: <span class="num">{{ $inactiveCount }}</span>)</td>
                    <td class="text-center num">{{ $totalCap }}</td>
                    <td colspan="8" class="muted">التواريخ الحمراء منتهية الصلاحية، والعنبرية تنتهي خلال 30 يوماً.</td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
