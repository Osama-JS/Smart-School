<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Setting;

class ReportDesignService
{
    /**
     * Resolve a per-branch setting key first, falling back to the global key and default.
     */
    public static function getBranchSetting(string $key, ?int $branchId, $default = null)
    {
        if ($branchId) {
            $branchKey = "branch_{$branchId}_{$key}";
            $branchVal = Setting::get($branchKey, '__MISSING__');
            if ($branchVal !== '__MISSING__' && $branchVal !== null && $branchVal !== '') {
                return $branchVal;
            }
        }

        return Setting::get($key, $default);
    }

    /**
     * Store a setting scoped to a branch (or globally when branchId is null).
     */
    public static function setBranchSetting(string $key, $value, ?int $branchId, string $type = 'string'): void
    {
        $finalKey = $branchId ? "branch_{$branchId}_{$key}" : $key;
        Setting::set($finalKey, $value, $type);
    }

    /**
     * Get design configuration for reports, isolated per branch with global fallback.
     */
    public static function getDesignConfig(?int $branchId = null): array
    {
        $resolvedBranchId = $branchId;
        if ($resolvedBranchId === null && auth()->check() && auth()->user()->branch_id) {
            $resolvedBranchId = (int) auth()->user()->branch_id;
        }

        $branch = $resolvedBranchId ? Branch::find($resolvedBranchId) : null;
        $branchName = $branch ? $branch->name : 'المركز الرئيسي';

        $get = fn (string $k, $default = null) => static::getBranchSetting($k, $resolvedBranchId, $default);

        return [
            'branch_id'           => $resolvedBranchId,
            // Header Settings
            'republic'            => $get('report_republic', 'الجمهورية اليمنية'),
            'ministry'            => $get('report_ministry', 'وزارة التربية والتعليم والبحث العلمي'),
            'school_name'         => $get('report_school_name', Setting::get('school_name', 'مدارس القيم الأهلية')),
            'branch_name'         => $get('report_branch_name_override') ?: $branchName,
            'department_name'     => $get('report_department_default', 'الشؤون التعليمية والإدارية'),
            'logo'                => $get('report_logo', Setting::get('logo', null)),
            'show_header'         => filter_var($get('report_show_header', true), FILTER_VALIDATE_BOOLEAN),
            'show_qr_code'        => filter_var($get('report_show_qr_code', true), FILTER_VALIDATE_BOOLEAN),
            'show_barcode'        => filter_var($get('report_show_barcode', true), FILTER_VALIDATE_BOOLEAN),
            'default_brand_color' => $get('report_brand_color', '#059669'),

            // Footer & Signatures Settings
            'show_footer'         => filter_var($get('report_show_footer', true), FILTER_VALIDATE_BOOLEAN),
            'show_signatures'     => filter_var($get('report_show_signatures', true), FILTER_VALIDATE_BOOLEAN),
            'sig1_active'         => filter_var($get('report_sig1_active', true), FILTER_VALIDATE_BOOLEAN),
            'sig1_title'          => $get('report_sig1_title', 'إعداد / المختص'),
            'sig1_name'           => $get('report_sig1_name', ''),

            'sig2_active'         => filter_var($get('report_sig2_active', true), FILTER_VALIDATE_BOOLEAN),
            'sig2_title'          => $get('report_sig2_title', 'مراجعة / وكيل المدرسة'),
            'sig2_name'           => $get('report_sig2_name', ''),

            'sig3_active'         => filter_var($get('report_sig3_active', true), FILTER_VALIDATE_BOOLEAN),
            'sig3_title'          => $get('report_sig3_title', 'اعتماد / مدير الفرع'),
            'sig3_name'           => $get('report_sig3_name', ''),

            'show_stamp'          => filter_var($get('report_show_stamp', true), FILTER_VALIDATE_BOOLEAN),
            'stamp_image'         => $get('report_stamp_image', null),
            'show_page_number'    => filter_var($get('report_show_page_number', true), FILTER_VALIDATE_BOOLEAN),
            'footer_notice'       => $get('report_footer_notice', 'وثيقة رسمية صادرة آلياً من نظام مدارك الذكي - مدارس القيم الأهلية'),
        ];
    }
}
