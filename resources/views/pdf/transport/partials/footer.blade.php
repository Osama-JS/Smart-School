@php
    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $showFooter = $design['show_footer'] ?? true;
    $showSignatures = $showSignatures ?? ($design['show_signatures'] ?? true);
    $showStamp = $design['show_stamp'] ?? true;
    $stampSrc = $showStamp ? \App\Support\TransportPdfPresenter::resolveStampSrc($design) : null;
    $footerNotice = $design['footer_notice'] ?? 'وثيقة رسمية صادرة آلياً من نظام مدارك الذكي - مدارس القيم الأهلية';
    $extraNotice = $extraNotice ?? null;

    $defaultSignatures = [
        [
            'title' => 'مسؤول النقل والمواصلات',
            'name' => '',
            'active' => true,
        ],
        [
            'title' => 'مشرف الحركة / المراجعة',
            'name' => '',
            'active' => true,
        ],
        [
            'title' => $design['sig3_title'] ?? 'اعتماد / مدير الفرع',
            'name' => $design['sig3_name'] ?? '',
            'active' => $design['sig3_active'] ?? true,
            'is_stamp_box' => true,
        ],
    ];

    $sigList = array_values($signatures ?? $defaultSignatures);
    $sigCount = max(count($sigList), 1);
    $spacerCount = max($sigCount - 1, 0);
    $sigWidth = round((100 - ($spacerCount * 2)) / $sigCount, 2) . '%';
@endphp

@if($showFooter)
    <div class="trp-footer-wrap">
        @if($showSignatures && !empty($sigList))
            <table class="trp-signatures">
                <tbody>
                    <tr>
                        @foreach($sigList as $idx => $sig)
                            @php
                                $isStampBox = $sig['is_stamp_box'] ?? ($idx === count($sigList) - 1);
                                $isActive = $sig['active'] ?? true;
                            @endphp
                            @if($idx > 0)
                                <td class="trp-sig-spacer" style="width: 2%;"></td>
                            @endif
                            <td class="trp-sig-box" style="width: {{ $sigWidth }};">
                                @if($isActive)
                                    <div class="trp-sig-title">{{ $sig['title'] ?? '' }}</div>
                                    <div class="trp-sig-space">
                                        @if($isStampBox && $stampSrc)
                                            <img src="{{ $stampSrc }}" alt="ختم رسمي" height="38" style="height: 38px; width: auto; opacity: 0.85;">
                                        @else
                                            <div class="trp-sig-line"></div>
                                        @endif
                                    </div>
                                    @if(!empty($sig['name']))
                                        <div class="trp-sig-name">{{ $sig['name'] }}</div>
                                    @endif
                                @endif
                            </td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        @endif

        <table class="trp-audit-footer">
            <tbody>
                <tr>
                    <td class="text-right">
                        {{ $footerNotice }}
                        @if($extraNotice)
                            &nbsp;|&nbsp; {{ $extraNotice }}
                        @endif
                    </td>
                    <td class="text-left num" style="width: 140px;">
                        {{ now()->format('Y-m-d H:i') }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
@endif
