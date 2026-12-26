@php
    $items = array_values($items ?? []);
    $count = count($items);
    $spacerCount = max($count - 1, 0);
    $cardWidth = $count > 0 ? round((100 - ($spacerCount * 1.2)) / $count, 2) . '%' : '100%';
@endphp

@if($count > 0)
    <table class="trp-kpi-table avoid-break">
        <tbody>
            <tr>
                @foreach($items as $idx => $item)
                    @php
                        $tone = $item['tone'] ?? 'brand';
                        $toneClass = 'kpi-' . $tone;
                    @endphp
                    @if($idx > 0)
                        <td class="trp-kpi-spacer" style="width: 1.2%;"></td>
                    @endif
                    <td class="trp-kpi-card {{ $toneClass }}" style="width: {{ $cardWidth }};">
                        <div class="trp-kpi-label">{{ $item['label'] ?? '' }}</div>
                        <div class="trp-kpi-value {{ !empty($item['is_num']) ? 'num' : '' }}">{{ $item['value'] ?? '—' }}</div>
                        @if(!empty($item['sub']))
                            <div class="trp-kpi-sub">{{ $item['sub'] }}</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </tbody>
    </table>
@endif
