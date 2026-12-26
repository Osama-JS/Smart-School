@php
    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $showFooter = $design['show_footer'] ?? true;
    $showSignatures = $showSignatures ?? ($design['show_signatures'] ?? true);
    $showStamp = $design['show_stamp'] ?? true;
    $stampSrc = $showStamp ? \App\Support\FinancePdfPresenter::resolveStampSrc($design) : null;
    $footerNotice = $design['footer_notice'] ?? 'وثيقة رسمية صادرة آلياً من نظام مدارك الذكي - مدارس القيم الأهلية';
    $extraNotice = $extraNotice ?? null;

    $defaultSignatures = [
        [
            'title' => 'المحاسب / إعداد',
            'name' => $design['sig1_name'] ?? '',
            'active' => $design['sig1_active'] ?? true,
        ],
        [
            'title' => 'المراجع المالي',
            'name' => $design['sig2_name'] ?? '',
            'active' => $design['sig2_active'] ?? true,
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
    <div class="fin-footer-wrap">
        @if($showSignatures && !empty($sigList))
            <table class="fin-signatures">
                <tbody>
                    <tr>
                        @foreach($sigList as $idx => $sig)
                            @php
                                $isStampBox = $sig['is_stamp_box'] ?? ($idx === count($sigList) - 1);
                                $isActive = $sig['active'] ?? true;
                            @endphp
                            @if($idx > 0)
                                <td class="fin-sig-spacer" style="width: 2%;"></td>
                            @endif
                            <td class="fin-sig-box" style="width: {{ $sigWidth }};">
                                @if($isActive)
                                    <div class="fin-sig-title">{{ $sig['title'] ?? '' }}</div>
                                    <div class="fin-sig-space">
                                        @if($isStampBox && $stampSrc)
                                            <img src="{{ $stampSrc }}" alt="ختم رسمي" height="42" style="height: 42px; width: auto; opacity: 0.85;">
                                        @else
                                            <div class="fin-sig-line"></div>
                                        @endif
                                    </div>
                                    @if(!empty($sig['name']))
                                        <div class="fin-sig-name">{{ $sig['name'] }}</div>
                                    @endif
                                @endif
                            </td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        @endif

        <table class="fin-audit-footer">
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
