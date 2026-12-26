@php
    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig($branchId ?? null);
    $rawBrandColor = $brandColor ?? ($design['default_brand_color'] ?? null);
    $brandColor = (empty($rawBrandColor) || strtolower($rawBrandColor) === '#059669')
        ? '#558a2a'
        : $rawBrandColor;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'تقرير النقل والمواصلات')</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'xbriyaz', 'Tajawal', 'Segoe UI', 'Tahoma', sans-serif;
            direction: rtl;
            color: #0f1419;
            font-size: 9.8px;
            line-height: 1.45;
            margin: 0;
            padding: 0;
            background: #ffffff;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* ── Letterhead Header ── */
        .trp-top-accent {
            width: 100%;
            height: 4px;
            background-color: {{ $brandColor }};
            margin-bottom: 7px;
        }
        table.trp-header-grid {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid {{ $brandColor }};
            margin-bottom: 10px;
        }
        table.trp-header-grid.compact {
            margin-bottom: 7px;
        }
        table.trp-header-grid > tbody > tr > td {
            vertical-align: middle;
            padding-bottom: 8px;
        }
        table.trp-header-grid.compact > tbody > tr > td {
            padding-bottom: 5px;
        }
        .trp-org {
            width: 40%;
            text-align: right;
            vertical-align: top;
        }
        .trp-org-line {
            font-size: 8.8px;
            color: #495057;
            font-weight: bold;
            line-height: 1.45;
        }
        .trp-org-school {
            font-size: 14px;
            font-weight: bold;
            color: #0f1419;
            margin-top: 2px;
            line-height: 1.3;
        }
        .trp-org-branch {
            font-size: 8.8px;
            color: #343a40;
            margin-top: 2px;
        }
        .trp-logo-cell {
            width: 20%;
            text-align: center;
            vertical-align: middle;
        }
        .trp-doc-cell {
            width: 40%;
            text-align: left;
            vertical-align: top;
        }
        table.trp-doc-box {
            width: 100%;
            border-collapse: collapse;
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-top: 3px solid {{ $brandColor }};
        }
        table.trp-doc-box td {
            padding: 3px 7px;
            font-size: 8.5px;
            border-bottom: 1px solid #e4eedc;
            vertical-align: middle;
        }
        table.trp-doc-box tr.last-row td {
            border-bottom: none;
        }
        .trp-doc-lbl {
            color: #495057;
            font-weight: bold;
            width: 42%;
            text-align: right;
        }
        .trp-doc-val {
            color: #0f1419;
            font-weight: bold;
            text-align: left;
            width: 58%;
        }
        .trp-letterhead-spacer {
            height: 24mm;
            border-bottom: 1px dashed #c9dbb9;
            margin-bottom: 10px;
        }

        /* ── Title & Filter Bar ── */
        table.trp-title-bar {
            width: 100%;
            border-collapse: collapse;
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-right: 4px solid {{ $brandColor }};
            margin-bottom: 10px;
        }
        table.trp-title-bar.compact {
            margin-bottom: 7px;
        }
        table.trp-title-bar td {
            padding: 6px 10px;
            vertical-align: middle;
        }
        table.trp-title-bar.compact td {
            padding: 4px 8px;
        }
        .trp-title-main {
            font-size: 13px;
            font-weight: bold;
            color: #0f1419;
            line-height: 1.3;
        }
        table.trp-title-bar.compact .trp-title-main {
            font-size: 11.8px;
        }
        .trp-title-sub {
            font-size: 8.6px;
            color: #495057;
            margin-top: 2px;
        }
        .trp-chip {
            display: inline-block;
            background-color: #ffffff;
            border: 1px solid #c9dbb9;
            color: #325518;
            font-size: 7.8px;
            padding: 1px 6px;
            margin-left: 4px;
        }

        /* ── KPI Strip ── */
        table.trp-kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 9px;
        }
        table.trp-kpi-table td.trp-kpi-spacer {
            width: 8px;
            padding: 0;
            border: none;
            background: transparent;
        }
        table.trp-kpi-table td.trp-kpi-card {
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-top: 3px solid #343a40;
            padding: 6px 6px;
            text-align: center;
            vertical-align: top;
        }
        table.trp-kpi-table td.kpi-brand {
            border-top: 3px solid {{ $brandColor }};
            background-color: #f7faf4;
        }
        table.trp-kpi-table td.kpi-emerald {
            border: 1px solid #b9dfa3;
            border-top: 3px solid #437020;
            background-color: #f0f7eb;
        }
        table.trp-kpi-table td.kpi-rose {
            border: 1px solid #fecaca;
            border-top: 3px solid #cc2b2b;
            background-color: #fef2f2;
        }
        table.trp-kpi-table td.kpi-amber {
            border: 1px solid #fde68a;
            border-top: 3px solid #b45309;
            background-color: #fffbeb;
        }
        table.trp-kpi-table td.kpi-slate {
            border: 1px solid #ced4da;
            border-top: 3px solid #343a40;
            background-color: #f8f9fa;
        }
        .trp-kpi-label {
            font-size: 8.2px;
            color: #495057;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .trp-kpi-value {
            font-size: 12px;
            font-weight: bold;
            color: #0f1419;
            line-height: 1.3;
        }
        .kpi-emerald .trp-kpi-value { color: #325518; }
        .kpi-rose .trp-kpi-value { color: #991b1b; }
        .kpi-amber .trp-kpi-value { color: #92400e; }
        .trp-kpi-sub {
            font-size: 7.6px;
            color: #6c757d;
            margin-top: 1px;
        }

        /* ── Meta Info Grid ── */
        table.trp-meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 9px;
        }
        table.trp-meta-table td {
            border: 1px solid #c9dbb9;
            padding: 4.5px 7px;
            font-size: 8.8px;
            vertical-align: middle;
        }
        table.trp-meta-table td.trp-meta-lbl {
            background-color: #eef5e8;
            color: #1e3a0e;
            font-weight: bold;
            width: 14%;
            white-space: nowrap;
        }
        table.trp-meta-table td.trp-meta-val {
            background-color: #ffffff;
            color: #0f1419;
        }

        /* ── Group Banner ── */
        .trp-group-banner {
            background-color: #eef5e8;
            border: 1px solid #c9dbb9;
            border-right: 4px solid #1e3a0e;
            color: #1e3a0e;
            padding: 5px 9px;
            font-size: 9.5px;
            font-weight: bold;
            margin-top: 10px;
            page-break-after: avoid;
        }
        .trp-group-meta {
            color: #495057;
            font-size: 8.5px;
            font-weight: normal;
        }

        /* ── Section Heading ── */
        .trp-section-title {
            font-size: 10px;
            font-weight: bold;
            color: #1e3a0e;
            border-right: 3px solid {{ $brandColor }};
            padding-right: 7px;
            margin: 9px 0 5px 0;
            line-height: 1.35;
        }

        /* ── Data Tables ── */
        table.trp-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 9px;
        }
        table.trp-table.compact th {
            padding: 4px 3px;
            font-size: 7.5px;
        }
        table.trp-table.compact td {
            padding: 3.5px 3px;
            font-size: 7.5px;
            vertical-align: top;
        }
        table.trp-table thead {
            display: table-header-group;
        }
        table.trp-table tfoot {
            display: table-footer-group;
        }
        table.trp-table th {
            background-color: #1e3a0e;
            color: #ffffff;
            border: 1px solid #1e3a0e;
            padding: 5px 5px;
            font-size: 8.6px;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
        }
        table.trp-table td {
            border: 1px solid #d6e2cd;
            padding: 4.5px 5px;
            font-size: 8.6px;
            color: #0f1419;
            vertical-align: middle;
        }
        table.trp-table tbody tr:nth-child(even) td {
            background-color: #f7faf4;
        }
        table.trp-table tbody tr.row-full td {
            background-color: #fef2f2;
            color: #991b1b;
        }
        table.trp-table tbody tr.row-near-full td {
            background-color: #fffbeb;
            color: #92400e;
        }
        table.trp-table tbody tr.subtotal-row td {
            background-color: #f0f7eb;
            border-top: 1.5px solid #558a2a;
            font-weight: bold;
            color: #1e3a0e;
        }
        table.trp-table tfoot td {
            background-color: #eef5e8;
            border: 1px solid #c9dbb9;
            border-top: 2px solid #325518;
            padding: 5.5px 6px;
            font-size: 8.8px;
            font-weight: bold;
            color: #1e3a0e;
        }
        table.trp-table td.empty-row {
            text-align: center;
            color: #6c757d;
            padding: 16px;
            background-color: #ffffff;
            font-size: 9.2px;
        }

        /* ── Badges (explicit borders for mPDF — never use transparent!) ── */
        .trp-badge {
            padding: 1.5px 5.5px;
            font-size: 7.6px;
            font-weight: bold;
            white-space: nowrap;
        }
        .badge-success { background-color: #f0f7eb; color: #325518; border: 1px solid #b9dfa3; }
        .badge-danger  { background-color: #fef2f2; color: #cc2b2b; border: 1px solid #fecaca; }
        .badge-warning { background-color: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .badge-info    { background-color: #eef5e8; color: #1e3a0e; border: 1px solid #c9dbb9; }
        .badge-neutral { background-color: #f8f9fa; color: #343a40; border: 1px solid #ced4da; }

        /* ── Callouts ── */
        .trp-callout {
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-right: 3px solid {{ $brandColor }};
            padding: 6px 10px;
            font-size: 8.8px;
            color: #343a40;
            margin-top: 6px;
            margin-bottom: 8px;
        }
        .trp-callout-danger {
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            border-right: 3px solid #cc2b2b;
            padding: 6px 10px;
            font-size: 8.8px;
            color: #991b1b;
            margin-bottom: 8px;
        }

        /* ── Signatures & Audit Footer ── */
        .trp-footer-wrap {
            margin-top: 12px;
            page-break-inside: avoid;
        }
        table.trp-signatures {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 7px;
        }
        table.trp-signatures td.trp-sig-spacer {
            width: 10px;
            border: none;
            padding: 0;
            background: transparent;
        }
        table.trp-signatures td.trp-sig-box {
            border: 1px solid #c9dbb9;
            background-color: #f7faf4;
            padding: 6px 8px;
            text-align: center;
            vertical-align: top;
        }
        .trp-sig-title {
            font-size: 8.8px;
            font-weight: bold;
            color: #1e3a0e;
            border-bottom: 1px solid #c9dbb9;
            padding-bottom: 3px;
            margin-bottom: 5px;
        }
        .trp-sig-space {
            height: 32px;
            text-align: center;
        }
        .trp-sig-name {
            font-size: 8.2px;
            color: #495057;
            margin-top: 3px;
        }
        .trp-sig-line {
            border-top: 1px dotted #adb5bd;
            width: 72%;
            margin: 24px auto 0 auto;
        }
        table.trp-audit-footer {
            width: 100%;
            border-collapse: collapse;
            border-top: 1px solid #c9dbb9;
            margin-top: 3px;
        }
        table.trp-audit-footer td {
            padding-top: 4px;
            font-size: 7.8px;
            color: #6c757d;
            vertical-align: middle;
        }

        /* ── Utilities ── */
        .num {
            direction: ltr;
            white-space: nowrap;
        }
        .text-left { text-align: left; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .num-pos { color: #437020; }
        .num-neg { color: #cc2b2b; }
        .num-warn { color: #b45309; }
        .num-muted { color: #6c757d; }
        .muted { color: #6c757d; font-size: 7.5px; }
        .bold { font-weight: bold; }
        .avoid-break {
            page-break-inside: avoid;
        }
        .page-break {
            page-break-after: always;
        }
        .page-break:last-child {
            page-break-after: auto;
        }
        tr {
            page-break-inside: avoid;
        }

        @yield('extra_styles')
    </style>
</head>
<body>
    @yield('content')
</body>
</html>
