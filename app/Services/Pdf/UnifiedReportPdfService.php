<?php

namespace App\Services\Pdf;

use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use Spatie\LaravelPdf\Enums\Format;
use Spatie\LaravelPdf\Facades\Pdf;

class UnifiedReportPdfService
{
    /**
     * Build and download a standardized PDF report via SmartPdfDriver (Browsershot -> mPDF fallback).
     * Eliminates duplicated footerHtml/margin/browsershot boilerplate and avoids arbitrary 2-second delays.
     */
    public static function download(
        string $view,
        array $data,
        string $filename,
        ?Request $request = null,
        array $overrides = []
    ) {
        $printSettings = $overrides;
        if ($request && $request->filled('printSettings')) {
            $decoded = json_decode($request->input('printSettings', '{}'), true);
            if (is_array($decoded)) {
                $printSettings = array_merge($decoded, $overrides);
            }
        }

        $branchId = $data['branchId'] ?? auth()->user()?->branch_id;
        $design = ReportDesignService::getDesignConfig($branchId);

        $paperSize = $printSettings['paperSize'] ?? 'A4';
        $brandColor = $printSettings['brandColor'] ?? ($design['default_brand_color'] ?? '#15623d');
        $orientation = $printSettings['orientation'] ?? 'portrait';
        $marginSetting = $printSettings['margins'] ?? 'normal';

        $margins = match ($marginSetting) {
            'none' => [4, 4, 4, 4],
            '1cm'  => [10, 10, 10, 10],
            '2cm'  => [20, 20, 20, 20],
            default => [14, 14, 14, 14],
        };

        $resolvedFormat = Format::tryFrom(strtolower((string) $paperSize)) ?? Format::A4;

        $data['reportDesign'] = $design;
        $data['printSettings'] = $printSettings;
        $data['brandColor'] = $brandColor;
        $data['watermark'] = $printSettings['watermark'] ?? 'none';
        $data['orientation'] = $orientation;

        $showPageNumber = $design['show_page_number'] ?? true;
        $schoolLabel = e($design['school_name'] ?? 'مدارس القيم الأهلية');
        $safeBrandColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $brandColor) ? $brandColor : '#15623d';

        $pageCounterHtml = $showPageNumber
            ? '<span style="background-color:#f1f5f9;padding:3px 9px;border-radius:6px;font-weight:700;color:#475569;display:inline-block;">صفحة <span class="pageNumber"></span> / <span class="totalPages"></span></span>'
            : '';

        $footerHtml = '
            <div style="width:100%;padding:0 36px 8px 36px;margin:0;font-family:Tajawal,Tahoma,Arial,sans-serif;direction:rtl;box-sizing:border-box;">
                <div style="border-top:1px solid #e2e8f0;padding-top:6px;display:flex;justify-content:space-between;align-items:center;width:100%;font-size:9px;color:#64748b;">
                    <div style="width:36%;text-align:right;">
                        <strong style="color:' . $safeBrandColor . ';">' . $schoolLabel . '</strong>
                    </div>
                    <div style="width:32%;text-align:center;color:#94a3b8;">
                        طُبع بتاريخ: ' . now()->format('Y-m-d H:i') . '
                    </div>
                    <div style="width:32%;text-align:left;">' . $pageCounterHtml . '</div>
                </div>
            </div>
        ';

        $pdf = Pdf::view($view, $data)
            ->format($resolvedFormat)
            ->margins($margins[0], $margins[1], $margins[2] + 12, $margins[3])
            ->footerHtml($footerHtml);

        if ($orientation === 'landscape') {
            $pdf->landscape();
        }

        return $pdf->withBrowsershot(function ($browsershot) {
            $browsershot->noSandbox()
                ->showBackground()
                ->waitUntilNetworkIdle();
        })->download($filename);
    }
}
