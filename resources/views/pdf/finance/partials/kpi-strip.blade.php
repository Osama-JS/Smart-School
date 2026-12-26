@php
    $items = array_values($items ?? []);
    $count = count($items);
    $spacerCount = max($count - 1, 0);
    // Reserve ~1% per spacer column so cards fill 100% evenly in both mPDF & Chromium
    $cardWidth = $count > 0 ? round((100 - ($spacerCount * 1.2)) / $count, 2) . '%' : '100%';
@endphp

@if($count > 0)
    <table class="fin-kpi-table avoid-break">
        <tbody>
            <tr>
                @foreach($items as $idx => $item)
                    @php
                        $tone = $item['tone'] ?? 'brand';
                        $toneClass = 'kpi-' . $tone;
                    @endphp
                    @if($idx > 0)
                        <td class="fin-kpi-spacer" style="width: 1.2%;"></td>
                    @endif
                    <td class="fin-kpi-card {{ $toneClass }}" style="width: {{ $cardWidth }};">
                        <div class="fin-kpi-label">{{ $item['label'] ?? '' }}</div>
                        <div class="fin-kpi-value {{ !empty($item['is_num']) ? 'num' : '' }}">{{ $item['value'] ?? '—' }}</div>
                        @if(!empty($item['sub']))
                            <div class="fin-kpi-sub">{{ $item['sub'] }}</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </tbody>
    </table>
@endif
