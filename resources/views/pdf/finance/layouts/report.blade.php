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
    <title>@yield('title', 'تقرير مالي')</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'xbriyaz', 'Tajawal', 'Segoe UI', 'Tahoma', sans-serif;
            direction: rtl;
            color: #0f1419;
            font-size: 10px;
            line-height: 1.45;
            margin: 0;
            padding: 0;
            background: #ffffff;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* ── Letterhead Header ── */
        .fin-top-accent {
            width: 100%;
            height: 4px;
            background-color: {{ $brandColor }};
            margin-bottom: 7px;
        }
        table.fin-header-grid {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid {{ $brandColor }};
            margin-bottom: 10px;
        }
        table.fin-header-grid.compact {
            margin-bottom: 7px;
        }
        table.fin-header-grid > tbody > tr > td {
            vertical-align: middle;
            padding-bottom: 8px;
        }
        table.fin-header-grid.compact > tbody > tr > td {
            padding-bottom: 5px;
        }
        .fin-org {
            width: 40%;
            text-align: right;
            vertical-align: top;
        }
        .fin-org-line {
            font-size: 9px;
            color: #495057;
            font-weight: bold;
            line-height: 1.45;
        }
        .fin-org-school {
            font-size: 14px;
            font-weight: bold;
            color: #0f1419;
            margin-top: 2px;
            line-height: 1.3;
        }
        .fin-org-branch {
            font-size: 9px;
            color: #343a40;
            margin-top: 2px;
        }
        .fin-logo-cell {
            width: 20%;
            text-align: center;
            vertical-align: middle;
        }
        .fin-doc-cell {
            width: 40%;
            text-align: left;
            vertical-align: top;
        }
        table.fin-doc-box {
            width: 100%;
            border-collapse: collapse;
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-top: 3px solid {{ $brandColor }};
        }
        table.fin-doc-box td {
            padding: 3px 7px;
            font-size: 8.8px;
            border-bottom: 1px solid #e4eedc;
            vertical-align: middle;
        }
        table.fin-doc-box tr.last-row td {
            border-bottom: none;
        }
        .fin-doc-lbl {
            color: #495057;
            font-weight: bold;
            width: 42%;
            text-align: right;
        }
        .fin-doc-val {
            color: #0f1419;
            font-weight: bold;
            text-align: left;
            width: 58%;
        }
        .fin-letterhead-spacer {
            height: 24mm;
            border-bottom: 1px dashed #c9dbb9;
            margin-bottom: 10px;
        }

        /* ── Title & Filter Bar ── */
        table.fin-title-bar {
            width: 100%;
            border-collapse: collapse;
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-right: 4px solid {{ $brandColor }};
            margin-bottom: 10px;
        }
        table.fin-title-bar.compact {
            margin-bottom: 7px;
        }
        table.fin-title-bar td {
            padding: 6px 10px;
            vertical-align: middle;
        }
        table.fin-title-bar.compact td {
            padding: 5px 9px;
        }
        .fin-title-main {
            font-size: 13px;
            font-weight: bold;
            color: #0f1419;
            line-height: 1.3;
        }
        table.fin-title-bar.compact .fin-title-main {
            font-size: 12px;
        }
        .fin-title-sub {
            font-size: 8.8px;
            color: #495057;
            margin-top: 2px;
        }
        .fin-chip {
            display: inline-block;
            background-color: #ffffff;
            border: 1px solid #c9dbb9;
            color: #325518;
            font-size: 8px;
            padding: 1px 6px;
            margin-left: 4px;
        }

        /* ── KPI Strip ── */
        table.fin-kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.fin-kpi-table td.fin-kpi-spacer {
            width: 8px;
            padding: 0;
            border: none;
            background: transparent;
        }
        table.fin-kpi-table td.fin-kpi-card {
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-top: 3px solid #343a40;
            padding: 7px 6px;
            text-align: center;
            vertical-align: top;
        }
        table.fin-kpi-table td.kpi-brand {
            border-top: 3px solid {{ $brandColor }};
            background-color: #f7faf4;
        }
        table.fin-kpi-table td.kpi-emerald {
            border: 1px solid #b9dfa3;
            border-top: 3px solid #437020;
            background-color: #f0f7eb;
        }
        table.fin-kpi-table td.kpi-rose {
            border: 1px solid #fecaca;
            border-top: 3px solid #cc2b2b;
            background-color: #fef2f2;
        }
        table.fin-kpi-table td.kpi-amber {
            border: 1px solid #fde68a;
            border-top: 3px solid #b45309;
            background-color: #fffbeb;
        }
        table.fin-kpi-table td.kpi-slate {
            border: 1px solid #ced4da;
            border-top: 3px solid #343a40;
            background-color: #f8f9fa;
        }
        .fin-kpi-label {
            font-size: 8.5px;
            color: #495057;
            font-weight: bold;
            margin-bottom: 3px;
        }
        .fin-kpi-value {
            font-size: 12.5px;
            font-weight: bold;
            color: #0f1419;
            line-height: 1.3;
        }
        .kpi-emerald .fin-kpi-value { color: #325518; }
        .kpi-rose .fin-kpi-value { color: #991b1b; }
        .kpi-amber .fin-kpi-value { color: #92400e; }
        .fin-kpi-sub {
            font-size: 7.8px;
            color: #6c757d;
            margin-top: 2px;
        }

        /* ── Meta Info Grid ── */
        table.fin-meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.fin-meta-table td {
            border: 1px solid #c9dbb9;
            padding: 5px 8px;
            font-size: 9.2px;
            vertical-align: middle;
        }
        table.fin-meta-table td.fin-meta-lbl {
            background-color: #eef5e8;
            color: #1e3a0e;
            font-weight: bold;
            width: 18%;
            white-space: nowrap;
        }
        table.fin-meta-table td.fin-meta-val {
            background-color: #ffffff;
            color: #0f1419;
            width: 32%;
        }

        /* ── Section Heading ── */
        .fin-section-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #1e3a0e;
            border-right: 3px solid {{ $brandColor }};
            padding-right: 7px;
            margin: 10px 0 5px 0;
            line-height: 1.35;
        }

        /* ── Data Tables ── */
        table.fin-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.fin-table thead {
            display: table-header-group;
        }
        table.fin-table tfoot {
            display: table-footer-group;
        }
        table.fin-table th {
            background-color: #1e3a0e;
            color: #ffffff;
            border: 1px solid #1e3a0e;
            padding: 6px 6px;
            font-size: 9px;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
        }
        table.fin-table td {
            border: 1px solid #d6e2cd;
            padding: 5px 6px;
            font-size: 9px;
            color: #0f1419;
            vertical-align: middle;
        }
        table.fin-table tbody tr:nth-child(even) td {
            background-color: #f7faf4;
        }
        table.fin-table tbody tr.opening-row td {
            background-color: #f0f7eb;
            font-weight: bold;
            color: #1e3a0e;
        }
        table.fin-table tfoot td {
            background-color: #eef5e8;
            border: 1px solid #c9dbb9;
            border-top: 2px solid #325518;
            padding: 6px;
            font-size: 9.2px;
            font-weight: bold;
            color: #1e3a0e;
        }
        table.fin-table td.empty-row {
            text-align: center;
            color: #6c757d;
            padding: 16px;
            background-color: #ffffff;
            font-size: 9.5px;
        }

        /* ── Totals Box ── */
        table.fin-summary-split {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            margin-bottom: 10px;
        }
        table.fin-summary-split > tbody > tr > td {
            vertical-align: top;
            padding: 0;
        }
        table.fin-totals-box {
            width: 100%;
            border-collapse: collapse;
        }
        table.fin-totals-box td {
            border: 1px solid #c9dbb9;
            padding: 5px 8px;
            font-size: 9.2px;
        }
        table.fin-totals-box td.tot-lbl {
            background-color: #f7faf4;
            color: #343a40;
            font-weight: bold;
            width: 52%;
        }
        table.fin-totals-box td.tot-val {
            background-color: #ffffff;
            text-align: left;
            font-weight: bold;
            color: #0f1419;
        }
        table.fin-totals-box tr.grand-row td {
            background-color: #f0f7eb;
            border-top: 2px solid {{ $brandColor }};
            border-bottom: 2px solid {{ $brandColor }};
            color: #1e3a0e;
            font-size: 10.5px;
            font-weight: bold;
        }
        table.fin-totals-box tr.remaining-row td {
            background-color: #fef2f2;
            color: #991b1b;
            font-size: 10px;
            font-weight: bold;
        }
        table.fin-totals-box tr.settled-row td {
            background-color: #f0f7eb;
            color: #325518;
            font-size: 9.8px;
            font-weight: bold;
        }

        /* ── Voucher / Receipt Frame ── */
        .fin-voucher-frame {
            border: 1.5px solid #1e3a0e;
            border-top: 4px solid {{ $brandColor }};
            padding: 12px 14px;
            background-color: #ffffff;
        }
        table.fin-amount-box {
            width: 100%;
            border-collapse: collapse;
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-right: 4px solid {{ $brandColor }};
            margin: 8px 0 10px 0;
        }
        table.fin-amount-box.is-refund {
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            border-right: 4px solid #cc2b2b;
        }
        table.fin-amount-box td {
            padding: 9px 12px;
            vertical-align: middle;
        }
        .fin-amount-value {
            font-size: 16px;
            font-weight: bold;
            color: #1e3a0e;
            white-space: nowrap;
        }
        .is-refund .fin-amount-value {
            color: #991b1b;
        }
        .fin-amount-words-lbl {
            font-size: 8.2px;
            color: #495057;
            font-weight: bold;
        }
        .fin-amount-words {
            font-size: 10px;
            font-weight: bold;
            color: #0f1419;
            margin-top: 2px;
        }
        .fin-watermark-void {
            position: fixed;
            top: 40%;
            left: 25%;
            width: 50%;
            text-align: center;
            font-size: 42px;
            font-weight: bold;
            color: rgba(204, 43, 43, 0.14);
            border: 4px solid rgba(204, 43, 43, 0.18);
            padding: 8px 16px;
        }

        /* ── Badges (explicit borders for mPDF — never use transparent!) ── */
        .fin-badge {
            padding: 1.5px 6px;
            font-size: 8px;
            font-weight: bold;
            white-space: nowrap;
        }
        .badge-success { background-color: #f0f7eb; color: #325518; border: 1px solid #b9dfa3; }
        .badge-danger  { background-color: #fef2f2; color: #cc2b2b; border: 1px solid #fecaca; }
        .badge-warning { background-color: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .badge-info    { background-color: #eef5e8; color: #1e3a0e; border: 1px solid #c9dbb9; }
        .badge-neutral { background-color: #f8f9fa; color: #343a40; border: 1px solid #ced4da; }

        /* ── Callouts & QR Strip ── */
        .fin-callout {
            background-color: #f7faf4;
            border: 1px solid #c9dbb9;
            border-right: 3px solid {{ $brandColor }};
            padding: 7px 10px;
            font-size: 9px;
            color: #343a40;
            margin-top: 8px;
        }
        .fin-callout-danger {
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            border-right: 3px solid #cc2b2b;
            padding: 7px 10px;
            font-size: 9.2px;
            color: #991b1b;
            margin-bottom: 10px;
        }
        .fin-qr-box {
            border: 1px solid #c9dbb9;
            background-color: #ffffff;
            padding: 4px;
            text-align: center;
        }
        .fin-qr-caption {
            font-size: 7.5px;
            color: #6c757d;
            margin-top: 2px;
            white-space: nowrap;
        }

        /* ── Signatures & Audit Footer ── */
        .fin-footer-wrap {
            margin-top: 14px;
            page-break-inside: avoid;
        }
        table.fin-signatures {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        table.fin-signatures td.fin-sig-spacer {
            width: 10px;
            border: none;
            padding: 0;
            background: transparent;
        }
        table.fin-signatures td.fin-sig-box {
            border: 1px solid #c9dbb9;
            background-color: #f7faf4;
            padding: 7px 8px;
            text-align: center;
            vertical-align: top;
        }
        .fin-sig-title {
            font-size: 9px;
            font-weight: bold;
            color: #1e3a0e;
            border-bottom: 1px solid #c9dbb9;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        .fin-sig-space {
            height: 36px;
            text-align: center;
        }
        .fin-sig-name {
            font-size: 8.5px;
            color: #495057;
            margin-top: 4px;
        }
        .fin-sig-line {
            border-top: 1px dotted #adb5bd;
            width: 72%;
            margin: 26px auto 0 auto;
        }
        table.fin-audit-footer {
            width: 100%;
            border-collapse: collapse;
            border-top: 1px solid #c9dbb9;
            margin-top: 4px;
        }
        table.fin-audit-footer td {
            padding-top: 5px;
            font-size: 8px;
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
        .num-muted { color: #6c757d; }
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
