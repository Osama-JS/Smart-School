@extends('pdf.transport.layouts.report')

@section('title', 'تقرير صلاحية وثائق الحافلات والسائقين')

@section('content')
    @php
        use App\Support\TransportPdfPresenter as T;

        $filterLabels = [
            'issues' => 'المنتهية والقريبة من الانتهاء',
            'expired' => 'المنتهية فقط',
            'expiring_soon' => 'قريبة الانتهاء فقط',
        ];
        $validCount = $vehicles->where('documents_alert_status', 'valid')->count();
        $expiringCount = $vehicles->where('documents_alert_status', 'expiring_soon')->count();
        $expiredCount = $vehicles->where('documents_alert_status', 'expired')->count();
        $isAlert = $expiredCount > 0 || in_array($filterStatus ?? '', ['expired', 'issues'], true);
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'brandColor' => $isAlert ? '#cc2b2b' : null,
        'title' => 'تقرير صلاحية وثائق الحافلات والسائقين',
        'subtitle' => 'متابعة تواريخ انتهاء بطاقات التشغيل، التراخيص، التأمين، ورخص قيادة السائقين',
        'filtersSummary' => array_filter([
            !empty($filterStatus) && isset($filterLabels[$filterStatus]) ? 'التصفية: ' . $filterLabels[$filterStatus] : 'جميع الحافلات',
            $expiredCount > 0 ? 'وثائق منتهية: ' . $expiredCount : null,
        ]),
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي الحافلات', 'value' => $vehicles->count(), 'tone' => 'slate', 'is_num' => true],
            ['label' => 'سارية الصلاحية', 'value' => $validCount, 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'قريبة الانتهاء', 'value' => $expiringCount, 'sub' => 'خلال 30 يوماً', 'tone' => $expiringCount > 0 ? 'amber' : 'slate', 'is_num' => true],
            ['label' => 'منتهية الصلاحية', 'value' => $expiredCount, 'sub' => 'تتطلب تجديداً فورياً', 'tone' => $expiredCount > 0 ? 'rose' : 'slate', 'is_num' => true],
        ],
    ])

    <table class="trp-table">
        <thead>
            <tr>
                <th style="width: 4%;" class="text-center">#</th>
                <th style="width: 8%;" class="text-center">الحافلة</th>
                <th style="width: 9%;" class="text-center">اللوحة</th>
                <th style="width: 10%;" class="text-center">رقم البطاقة</th>
                <th style="width: 10%;" class="text-center">انتهاء البطاقة</th>
                <th style="width: 10%;" class="text-center">انتهاء الرخصة</th>
                <th style="width: 10%;" class="text-center">انتهاء التأمين</th>
                <th style="width: 17%;">السائق</th>
                <th style="width: 11%;" class="text-center">انتهاء رخصة السائق</th>
                <th style="width: 11%;" class="text-center">الحالة العامة</th>
            </tr>
        </thead>
        <tbody>
            @forelse($vehicles as $i => $v)
                @php $st = $v->documents_alert_status ?? 'missing'; @endphp
                <tr class="{{ $st === 'expired' ? 'row-full' : ($st === 'expiring_soon' ? 'row-near-full' : '') }}">
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="text-center num bold">{{ $v->bus_number ?: ($v->school_bus_number ?: '—') }}</td>
                    <td class="text-center">{{ $v->plate_number ?? '—' }}</td>
                    <td class="text-center num">{{ $v->card_number ?? '—' }}</td>
                    <td class="text-center num {{ T::dateExpiryClass($v->card_expiry_date) }}">{{ optional($v->card_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center num {{ T::dateExpiryClass($v->license_expiry_date) }}">{{ optional($v->license_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center num {{ T::dateExpiryClass($v->insurance_expiry_date) }}">{{ optional($v->insurance_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $v->driver?->employee?->user?->name ?? '—' }}</td>
                    <td class="text-center num {{ T::dateExpiryClass($v->driver?->license_expiry_date) }}">{{ optional($v->driver?->license_expiry_date)->format('Y-m-d') ?? '—' }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ T::docStatusBadge($st) }}">{{ T::docStatusLabel($st) }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد حافلات مطابقة للتصفية</td></tr>
            @endforelse
        </tbody>
        @if($vehicles->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="10">
                        إجمالي الحافلات: <span class="num">{{ $vehicles->count() }}</span> &nbsp;|&nbsp;
                        سارية: <span class="num">{{ $validCount }}</span> &nbsp;|&nbsp;
                        قريبة الانتهاء: <span class="num">{{ $expiringCount }}</span> &nbsp;|&nbsp;
                        منتهية: <span class="num">{{ $expiredCount }}</span>
                    </td>
                </tr>
            </tfoot>
        @endif
    </table>

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
