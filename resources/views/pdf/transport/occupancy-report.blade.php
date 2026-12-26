@extends('pdf.transport.layouts.report')

@section('title', 'تقرير إشغال الحافلات والمسارات')

@section('content')
    @php
        $totalCap = (int) $routes->sum(fn ($r) => (int) ($r->vehicle?->capacity ?? 0));
        $totalSub = (int) $routes->sum(fn ($r) => (int) $r->active_subscriptions_count);
        $totalRem = $totalCap > 0 ? max(0, $totalCap - $totalSub) : 0;
        $overallPct = $totalCap > 0 ? round(($totalSub / $totalCap) * 100, 1) : 0;
        $fullCount = $routes->filter(fn ($r) => ($r->vehicle?->capacity ?? 0) > 0 && ($r->active_subscriptions_count / $r->vehicle->capacity) >= 1)->count();
        $nearFullCount = $routes->filter(function ($r) {
            $c = (int) ($r->vehicle?->capacity ?? 0);
            if ($c <= 0) return false;
            $p = ($r->active_subscriptions_count / $c) * 100;
            return $p >= 90 && $p < 100;
        })->count();
    @endphp

    @include('pdf.transport.partials.header', [
        'design' => $design ?? null,
        'title' => 'تقرير إشغال الحافلات والمسارات',
        'subtitle' => 'تحليل الطاقة الاستيعابية والمقاعد المشغولة والشاغرة لكل مسار وحافلة',
        'filtersSummary' => array_filter([
            'عدد المسارات: ' . $routes->count(),
            $fullCount > 0 ? 'مكتملة: ' . $fullCount : null,
            $nearFullCount > 0 ? 'قريبة الامتلاء: ' . $nearFullCount : null,
        ]),
    ])

    @include('pdf.transport.partials.kpi-strip', [
        'items' => [
            ['label' => 'إجمالي السعة', 'value' => $totalCap, 'sub' => 'مقعد', 'tone' => 'slate', 'is_num' => true],
            ['label' => 'إجمالي المشتركين', 'value' => $totalSub, 'sub' => 'طالب نشط', 'tone' => 'brand', 'is_num' => true],
            ['label' => 'المقاعد المتبقية', 'value' => $totalRem, 'sub' => 'شاغر متاح', 'tone' => 'emerald', 'is_num' => true],
            ['label' => 'نسبة الإشغال العامة', 'value' => $overallPct . '%', 'sub' => $fullCount > 0 ? $fullCount . ' حافلة مكتملة' : 'توزيع متوازن', 'tone' => $overallPct >= 95 ? 'rose' : ($overallPct >= 85 ? 'amber' : 'emerald'), 'is_num' => true],
        ],
    ])

    <table class="trp-table">
        <thead>
            <tr>
                <th style="width: 4%;" class="text-center">#</th>
                <th style="width: 22%;">المسار</th>
                <th style="width: 14%;">المنطقة</th>
                <th style="width: 10%;" class="text-center">الحافلة</th>
                <th style="width: 18%;">السائق</th>
                <th style="width: 7%;" class="text-center">السعة</th>
                <th style="width: 8%;" class="text-center">المشتركون</th>
                <th style="width: 7%;" class="text-center">المتبقي</th>
                <th style="width: 10%;" class="text-center">الإشغال</th>
            </tr>
        </thead>
        <tbody>
            @forelse($routes as $i => $route)
                @php
                    $cap = (int) ($route->vehicle?->capacity ?? 0);
                    $cnt = (int) $route->active_subscriptions_count;
                    $rem = $cap > 0 ? max(0, $cap - $cnt) : 0;
                    $pct = $cap > 0 ? round(($cnt / $cap) * 100, 1) : 0;
                    $rowClass = $pct >= 100 ? 'row-full' : ($pct >= 90 ? 'row-near-full' : '');
                    $badgeClass = $pct >= 100 ? 'badge-danger' : ($pct >= 90 ? 'badge-warning' : 'badge-success');
                @endphp
                <tr class="{{ $rowClass }}">
                    <td class="text-center num">{{ $i + 1 }}</td>
                    <td class="bold">{{ $route->name }}</td>
                    <td>{{ $route->zone?->name ?? '—' }}</td>
                    <td class="text-center num">{{ $route->vehicle?->bus_number ?? '—' }}</td>
                    <td>{{ $route->driver?->employee?->user?->name ?? '—' }}</td>
                    <td class="text-center num">{{ $cap }}</td>
                    <td class="text-center num bold">{{ $cnt }}</td>
                    <td class="text-center num">{{ $rem }}</td>
                    <td class="text-center">
                        <span class="trp-badge {{ $badgeClass }} num">{{ $pct }}%</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد مسارات مطابقة</td></tr>
            @endforelse
        </tbody>
        @if($routes->count() > 0)
            <tfoot>
                <tr>
                    <td colspan="5">الإجمالي العام ({{ $routes->count() }} مسار)</td>
                    <td class="text-center num">{{ $totalCap }}</td>
                    <td class="text-center num">{{ $totalSub }}</td>
                    <td class="text-center num">{{ $totalRem }}</td>
                    <td class="text-center num">{{ $overallPct }}%</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="trp-callout">
        <strong>ملاحظة التلوين:</strong>
        الصفوف باللون القرمزي تشير إلى اكتمال أو تجاوز السعة (100% فأكثر)، والصفوف باللون العنبري تشير إلى اقتراب الامتلاء (90% – 99%).
    </div>

    @include('pdf.transport.partials.footer', ['design' => $design ?? null])
@endsection
