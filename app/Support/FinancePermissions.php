<?php

namespace App\Support;

class FinancePermissions
{
    public const MODULE = 'finance';
    public const MODULE_LABEL = 'النظام المالي للطلاب';

    public const VIEW_DASHBOARD = 'عرض لوحة المالية';
    public const MANAGE_SETTINGS = 'إدارة إعدادات الرسوم والخطط';
    public const VIEW_INVOICES = 'عرض فواتير الطلاب';
    public const MANAGE_INVOICES = 'إصدار وتعديل الفواتير';
    public const ADJUST_FEES = 'رفع وخفض الرسوم الدراسية';
    public const COLLECT_PAYMENTS = 'تحصيل وتسجيل سندات القبض';
    public const POST_VOUCHERS = 'ترحيل السندات وإقفال الصندوق';
    public const MONITOR_VOUCHER_DATES = 'مراقبة وتعديل تواريخ السندات';
    public const VOID_AND_REFUND = 'إلغاء واسترداد السندات';
    public const REVIEW_BANK_TRANSFERS = 'مراجعة واعتماد التحويلات البنكية';
    public const MANAGE_DISCOUNTS = 'إدارة واعتماد الخصومات والمنح';
    public const MANAGE_HOLDS = 'إدارة الحجب المالي للنتائج';
    public const VIEW_REPORTS = 'عرض التقارير المالية';
    public const EXPORT_REPORTS = 'تصدير التقارير المالية';
    public const ALL_BRANCHES = 'الإشراف المالي لجميع الفروع';

    /**
     * جميع صلاحيات وحدة النظام المالي للطلاب (12 صلاحية)
     */
    public static function all(): array
    {
        return array_map(
            fn (string $name) => ['name' => $name, 'module' => self::MODULE],
            self::names()
        );
    }

    /**
     * أسماء جميع صلاحيات النظام المالي
     */
    public static function names(): array
    {
        return [
            self::VIEW_DASHBOARD,
            self::MANAGE_SETTINGS,
            self::VIEW_INVOICES,
            self::MANAGE_INVOICES,
            self::ADJUST_FEES,
            self::COLLECT_PAYMENTS,
            self::POST_VOUCHERS,
            self::MONITOR_VOUCHER_DATES,
            self::VOID_AND_REFUND,
            self::REVIEW_BANK_TRANSFERS,
            self::MANAGE_DISCOUNTS,
            self::MANAGE_HOLDS,
            self::VIEW_REPORTS,
            self::EXPORT_REPORTS,
            self::ALL_BRANCHES,
        ];
    }

    /**
     * الصلاحيات الافتراضية لمدير الفرع (11 صلاحية داخل فرعه فقط)
     */
    public static function branchManagerDefaults(): array
    {
        return array_values(array_filter(
            self::names(),
            fn (string $name) => $name !== self::ALL_BRANCHES
        ));
    }

    /**
     * الصلاحيات الافتراضية للمحاسب / قسم الحسابات (11 صلاحية داخل فرعه فقط)
     */
    public static function accountantDefaults(): array
    {
        return array_values(array_filter(
            self::names(),
            fn (string $name) => !in_array($name, [self::ALL_BRANCHES, self::MONITOR_VOUCHER_DATES, self::ADJUST_FEES], true)
        ));
    }

    /**
     * الصلاحيات المالية المستخدمة في تطبيق الجوال
     */
    public static function mobileDefaults(): array
    {
        return [
            ['name' => self::VIEW_INVOICES, 'module' => self::MODULE],
            ['name' => self::REVIEW_BANK_TRANSFERS, 'module' => self::MODULE],
        ];
    }
}
