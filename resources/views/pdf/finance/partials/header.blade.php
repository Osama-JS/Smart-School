@php
    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $showHeader = $design['show_header'] ?? true;
    $republic = $design['republic'] ?? 'الجمهورية اليمنية';
    $ministry = $design['ministry'] ?? 'وزارة التربية والتعليم والبحث العلمي';
    $schoolName = $design['school_name'] ?? 'مدارس القيم الأهلية';
    $branchName = $design['branch_name'] ?? 'المركز الرئيسي';
    $department = $department ?? 'الإدارة المالية والحسابات';
    $compact = $compact ?? false;
    $logoSrc = \App\Support\FinancePdfPresenter::resolveLogoSrc($design);
    $docNumber = $docNumber ?? null;
    $academicYearLabel = $academicYearLabel ?? null;
    $periodLabel = $periodLabel ?? null;
    $statusLabel = $statusLabel ?? null;
    $statusBadge = $statusBadge ?? 'badge-neutral';
    $subtitle = $subtitle ?? null;
    $filtersSummary = $filtersSummary ?? [];
    $printDate = $printDate ?? now()->format('Y-m-d H:i');
    $logoHeight = $compact ? 48 : 58;
    $accentOverride = (!empty($brandColor) && strtolower($brandColor) !== '#059669') ? $brandColor : null;

    $docRows = [];
    if ($docNumber) {
        $docRows[] = ['label' => 'رقم الوثيقة:', 'value' => $docNumber, 'type' => 'num'];
    }
    $docRows[] = ['label' => 'تاريخ الطباعة:', 'value' => $printDate, 'type' => 'num'];
    if ($academicYearLabel) {
        $docRows[] = ['label' => 'العام الدراسي:', 'value' => $academicYearLabel, 'type' => 'text'];
    }
    if ($periodLabel) {
        $docRows[] = ['label' => 'الفترة:', 'value' => $periodLabel, 'type' => 'text'];
    }
    if ($statusLabel) {
        $docRows[] = ['label' => 'الحالة:', 'value' => $statusLabel, 'type' => 'badge', 'badge' => $statusBadge];
    }
@endphp

@if($showHeader)
    <div class="fin-top-accent" @if($accentOverride) style="background-color: {{ $accentOverride }};" @endif></div>
    <table class="fin-header-grid {{ $compact ? 'compact' : '' }}" @if($accentOverride) style="border-bottom-color: {{ $accentOverride }};" @endif>
        <tbody>
            <tr>
                <td class="fin-org">
                    <div class="fin-org-line">{{ $republic }}</div>
                    <div class="fin-org-line">{{ $ministry }}</div>
                    <div class="fin-org-school">{{ $schoolName }}</div>
                    <div class="fin-org-branch">{{ $branchName }} &nbsp;|&nbsp; {{ $department }}</div>
                </td>

                <td class="fin-logo-cell">
                    @if($logoSrc)
                        <img src="{{ $logoSrc }}" alt="شعار المدرسة" height="{{ $logoHeight }}" style="height: {{ $logoHeight }}px; width: auto;">
                    @endif
                </td>

                <td class="fin-doc-cell">
                    <table class="fin-doc-box" @if($accentOverride) style="border-top-color: {{ $accentOverride }};" @endif>
                        <tbody>
                            @foreach($docRows as $rIdx => $row)
                                <tr class="{{ $rIdx === count($docRows) - 1 ? 'last-row' : '' }}">
                                    <td class="fin-doc-lbl">{{ $row['label'] }}</td>
                                    <td class="fin-doc-val {{ $row['type'] === 'num' ? 'num' : '' }}">
                                        @if($row['type'] === 'badge')
                                            <span class="fin-badge {{ $row['badge'] }}">{{ $row['value'] }}</span>
                                        @else
                                            {{ $row['value'] }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>
@else
    <div class="fin-letterhead-spacer">
        <table style="width: 100%; border-collapse: collapse; margin-top: 16mm;">
            <tr>
                <td style="font-size: 8.5px; color: #94a3b8;">&nbsp;</td>
                <td style="text-align: left; font-size: 8.5px; color: #64748b;" class="num">
                    @if($docNumber) {{ $docNumber }} | @endif {{ $printDate }}
                </td>
            </tr>
        </table>
    </div>
@endif

@if(!empty($title))
    <table class="fin-title-bar {{ $compact ? 'compact' : '' }}" @if($accentOverride) style="border-right-color: {{ $accentOverride }};" @endif>
        <tbody>
            <tr>
                <td>
                    <div class="fin-title-main">{{ $title }}</div>
                    @if($subtitle)
                        <div class="fin-title-sub">{{ $subtitle }}</div>
                    @endif
                    @if(!empty($filtersSummary))
                        <div style="margin-top: 4px;">
                            @foreach($filtersSummary as $chip)
                                <span class="fin-chip">{{ $chip }}</span>
                            @endforeach
                        </div>
                    @endif
                </td>
                @if(!$showHeader && $statusLabel)
                    <td class="text-left" style="width: 130px;">
                        <span class="fin-badge {{ $statusBadge }}">{{ $statusLabel }}</span>
                    </td>
                @endif
            </tr>
        </tbody>
    </table>
@endif
