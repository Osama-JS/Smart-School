<?php

namespace App\Support;

class FinancePermissions
{
    public const MODULE = 'finance';
    public const MODULE_LABEL = 'النظام المالي للطلاب';

    // ── 1. لوحة القيادة والإشراف العام (3) ──
    public const VIEW_DASHBOARD = 'عرض لوحة المالية';
    public const ALL_BRANCHES = 'الإشراف المالي لجميع الفروع';
    public const VIEW_BRANCHES_COMPARISON = 'عرض مقارنة الفروع التنفيذية';

    // ── 2. الإعدادات والرسوم والخطط والموازنات (8) ──
    public const MANAGE_SETTINGS = 'إدارة إعدادات الرسوم والخطط';
    public const VIEW_SETTINGS = 'عرض إعدادات النظام المالي';
    public const UPDATE_GENERAL_SETTINGS = 'تعديل الإعدادات العامة والبنوك';
    public const MANAGE_FEE_TYPES_AND_STRUCTURES = 'إدارة بنود الرسوم ومصفوفة التسعير';
    public const MANAGE_FEE_AND_INSTALLMENT_PLANS = 'إدارة خطط الرسوم والأقساط';
    public const MANAGE_DISCOUNT_RULES_AND_PLANS = 'إدارة قواعد وخطط الخصومات';
    public const CLONE_ACADEMIC_YEAR_SETTINGS = 'نسخ إعدادات وخطط السنة الدراسية';
    public const MANAGE_REVENUE_BUDGETS = 'إدارة الموازنات التقديرية للإيرادات';

    // ── 3. الفواتير وإنزال الرسوم والزيادة/الخفض (9) ──
    public const VIEW_INVOICES = 'عرض فواتير الطلاب';
    public const MANAGE_INVOICES = 'إصدار وتعديل الفواتير';
    public const CANCEL_INVOICES = 'إلغاء فواتير الطلاب';
    public const EXPORT_INVOICES_AND_STATEMENTS = 'طباعة وتصدير الفواتير وكشف حساب الطالب';
    public const MANAGE_BILLING_BATCHES = 'إنزال الرسوم الدراسية الجماعي';
    public const REVERSE_BILLING_BATCHES = 'عكس دفعات إنزال الرسوم';
    public const NOTIFY_BILLING_BATCHES = 'إرسال إشعارات دفعات الفوترة';
    public const ADJUST_FEES = 'رفع وخفض الرسوم الدراسية';
    public const REVERSE_FEE_ADJUSTMENTS = 'عكس دفعات رفع وخفض الرسوم';

    // ── 4. التحصيل وسندات القبض وإقفال الصندوق (8) ──
    public const COLLECT_PAYMENTS = 'تحصيل وتسجيل سندات القبض';
    public const MANAGE_DRAFT_VOUCHERS = 'تعديل وحذف مسودات السندات';
    public const COLLECT_PARENT_BULK = 'التحصيل الجماعي لولي الأمر';
    public const POST_VOUCHERS = 'ترحيل السندات وإقفال الصندوق';
    public const CLOSE_CASHBOX = 'إقفال الصندوق اليومي';
    public const VOID_AND_REFUND = 'إلغاء واسترداد السندات';
    public const VOID_PAYMENTS = 'إلغاء سندات القبض';
    public const ISSUE_REFUNDS = 'إصدار سندات الاسترداد';

    // ── 5. سندات التحويل ومراقبة التواريخ والمراجعة والتشخيص (8) ──
    public const TRANSFER_REMAINING_FEES = 'إصدار سندات تحويل الرسوم المتبقية';
    public const TRANSFER_PAID_AMOUNTS = 'إصدار سندات تحويل المبالغ المدفوعة';
    public const REVERSE_TRANSFER_VOUCHERS = 'عكس سندات التحويل';
    public const MONITOR_VOUCHER_DATES = 'مراقبة وتعديل تواريخ السندات';
    public const EDIT_VOUCHER_DATES = 'تعديل تواريخ السندات';
    public const REVIEW_VOUCHERS = 'فحص ومراجعة السندات';
    public const RELEASE_VOUCHER_REVIEWS = 'تحرير مراجعة السندات';
    public const VIEW_VOUCHER_DIAGNOSTICS = 'فحص أخطاء وتشخيص السندات';

    // ── 6. الاعتمادات والخصومات (4) ──
    public const REVIEW_BANK_TRANSFERS = 'مراجعة واعتماد التحويلات البنكية';
    public const REQUEST_DISCOUNTS = 'طلب خصم لطالب';
    public const MANAGE_DISCOUNTS = 'إدارة واعتماد الخصومات والمنح';
    public const REVOKE_APPROVED_DISCOUNTS = 'عكس خصم معتمد';

    // ── 7. الجهات المانحة والمنح الدراسية (4) ──
    public const VIEW_SPONSORS = 'عرض الجهات المانحة وكشوفاتها';
    public const MANAGE_SPONSORS = 'إدارة الجهات المانحة والمنح الدراسية';
    public const MANAGE_SPONSORSHIPS = 'ربط الطلاب بالمنح وتعليقها وإلغاؤها';
    public const MANAGE_SPONSOR_PAYMENTS = 'تحصيل وإلغاء دفعات الجهات المانحة';

    // ── 8. الحجب المالي والتذكيرات (2) ──
    public const MANAGE_HOLDS = 'إدارة الحجب المالي للنتائج';
    public const SEND_PAYMENT_REMINDERS = 'إرسال تذكيرات السداد للمتأخرين وغير المسددين';

    // ── 9. التقارير المالية حسب الفئة (7) ──
    public const VIEW_REPORTS = 'عرض التقارير المالية';
    public const VIEW_GENERAL_REPORTS = 'عرض التقارير العامة والموازنات';
    public const VIEW_DISCOUNT_REPORTS = 'عرض تقارير التخفيضات';
    public const VIEW_STATEMENT_REPORTS = 'عرض الكشوفات المالية التفصيلية';
    public const VIEW_ACCOUNT_STATEMENT_REPORTS = 'عرض كشوفات الحساب';
    public const VIEW_AUDIT_REPORTS = 'عرض تقارير الرقابة والإشراف';
    public const EXPORT_REPORTS = 'تصدير التقارير المالية';

    /**
     * تقسيم صلاحيات النظام المالي إلى 9 مجموعات منظمة
     */
    public static function groups(): array
    {
        return [
            [
                'key' => 'overview',
                'title' => 'لوحة القيادة والإشراف العام',
                'permissions' => [
                    self::VIEW_DASHBOARD,
                    self::ALL_BRANCHES,
                    self::VIEW_BRANCHES_COMPARISON,
                ],
            ],
            [
                'key' => 'settings',
                'title' => 'الإعدادات والرسوم والخطط والموازنات',
                'permissions' => [
                    self::VIEW_SETTINGS,
                    self::MANAGE_SETTINGS,
                    self::UPDATE_GENERAL_SETTINGS,
                    self::MANAGE_FEE_TYPES_AND_STRUCTURES,
                    self::MANAGE_FEE_AND_INSTALLMENT_PLANS,
                    self::MANAGE_DISCOUNT_RULES_AND_PLANS,
                    self::CLONE_ACADEMIC_YEAR_SETTINGS,
                    self::MANAGE_REVENUE_BUDGETS,
                ],
            ],
            [
                'key' => 'invoices',
                'title' => 'الفواتير وإنزال الرسوم والزيادة والخفض',
                'permissions' => [
                    self::VIEW_INVOICES,
                    self::MANAGE_INVOICES,
                    self::CANCEL_INVOICES,
                    self::EXPORT_INVOICES_AND_STATEMENTS,
                    self::MANAGE_BILLING_BATCHES,
                    self::REVERSE_BILLING_BATCHES,
                    self::NOTIFY_BILLING_BATCHES,
                    self::ADJUST_FEES,
                    self::REVERSE_FEE_ADJUSTMENTS,
                ],
            ],
            [
                'key' => 'payments',
                'title' => 'التحصيل وسندات القبض وإقفال الصندوق',
                'permissions' => [
                    self::COLLECT_PAYMENTS,
                    self::MANAGE_DRAFT_VOUCHERS,
                    self::COLLECT_PARENT_BULK,
                    self::POST_VOUCHERS,
                    self::CLOSE_CASHBOX,
                    self::VOID_AND_REFUND,
                    self::VOID_PAYMENTS,
                    self::ISSUE_REFUNDS,
                ],
            ],
            [
                'key' => 'transfers_audit',
                'title' => 'سندات التحويل ومراقبة التواريخ والمراجعة والتشخيص',
                'permissions' => [
                    self::TRANSFER_REMAINING_FEES,
                    self::TRANSFER_PAID_AMOUNTS,
                    self::REVERSE_TRANSFER_VOUCHERS,
                    self::MONITOR_VOUCHER_DATES,
                    self::EDIT_VOUCHER_DATES,
                    self::REVIEW_VOUCHERS,
                    self::RELEASE_VOUCHER_REVIEWS,
                    self::VIEW_VOUCHER_DIAGNOSTICS,
                ],
            ],
            [
                'key' => 'approvals_discounts',
                'title' => 'الاعتمادات والخصومات',
                'permissions' => [
                    self::REVIEW_BANK_TRANSFERS,
                    self::REQUEST_DISCOUNTS,
                    self::MANAGE_DISCOUNTS,
                    self::REVOKE_APPROVED_DISCOUNTS,
                ],
            ],
            [
                'key' => 'sponsors',
                'title' => 'الجهات المانحة والمنح الدراسية',
                'permissions' => [
                    self::VIEW_SPONSORS,
                    self::MANAGE_SPONSORS,
                    self::MANAGE_SPONSORSHIPS,
                    self::MANAGE_SPONSOR_PAYMENTS,
                ],
            ],
            [
                'key' => 'holds_reminders',
                'title' => 'الحجب المالي والتذكيرات',
                'permissions' => [
                    self::MANAGE_HOLDS,
                    self::SEND_PAYMENT_REMINDERS,
                ],
            ],
            [
                'key' => 'reports',
                'title' => 'التقارير المالية حسب الفئة',
                'permissions' => [
                    self::VIEW_REPORTS,
                    self::VIEW_GENERAL_REPORTS,
                    self::VIEW_DISCOUNT_REPORTS,
                    self::VIEW_STATEMENT_REPORTS,
                    self::VIEW_ACCOUNT_STATEMENT_REPORTS,
                    self::VIEW_AUDIT_REPORTS,
                    self::EXPORT_REPORTS,
                ],
            ],
        ];
    }

    /**
     * جميع صلاحيات وحدة النظام المالي للطلاب (53 صلاحية: 20 حالية + 33 تفصيلية)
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
        $names = [];
        foreach (self::groups() as $group) {
            foreach ($group['permissions'] as $perm) {
                $names[] = $perm;
            }
        }
        return $names;
    }

    /**
     * الصلاحيات الافتراضية لمدير الفرع (جميع الصلاحيات داخل فرعه فقط)
     */
    public static function branchManagerDefaults(): array
    {
        return array_values(array_filter(
            self::names(),
            fn (string $name) => !in_array($name, [
                self::ALL_BRANCHES,
                self::VIEW_BRANCHES_COMPARISON,
            ], true)
        ));
    }

    /**
     * الصلاحيات الافتراضية للمحاسب / قسم الحسابات
     */
    public static function accountantDefaults(): array
    {
        return array_values(array_filter(
            self::names(),
            fn (string $name) => !in_array($name, [
                self::ALL_BRANCHES,
                self::VIEW_BRANCHES_COMPARISON,
                self::MONITOR_VOUCHER_DATES,
                self::EDIT_VOUCHER_DATES,
                self::ADJUST_FEES,
                self::REVERSE_FEE_ADJUSTMENTS,
                self::RELEASE_VOUCHER_REVIEWS,
                self::REVOKE_APPROVED_DISCOUNTS,
                self::REVERSE_BILLING_BATCHES,
                self::REVERSE_TRANSFER_VOUCHERS,
                self::CANCEL_INVOICES,
                self::CLONE_ACADEMIC_YEAR_SETTINGS,
            ], true)
        ));
    }

    /**
     * قالب افتراضي لأمين الصندوق / المحصّل
     */
    public static function cashierDefaults(): array
    {
        return [
            self::VIEW_DASHBOARD,
            self::VIEW_INVOICES,
            self::EXPORT_INVOICES_AND_STATEMENTS,
            self::COLLECT_PAYMENTS,
            self::MANAGE_DRAFT_VOUCHERS,
            self::COLLECT_PARENT_BULK,
            self::VIEW_REPORTS,
            self::VIEW_ACCOUNT_STATEMENT_REPORTS,
        ];
    }

    /**
     * قالب افتراضي للمدقق / المراجع المالي
     */
    public static function auditorDefaults(): array
    {
        return [
            self::VIEW_DASHBOARD,
            self::VIEW_SETTINGS,
            self::VIEW_INVOICES,
            self::EXPORT_INVOICES_AND_STATEMENTS,
            self::MONITOR_VOUCHER_DATES,
            self::REVIEW_VOUCHERS,
            self::RELEASE_VOUCHER_REVIEWS,
            self::VIEW_VOUCHER_DIAGNOSTICS,
            self::VIEW_SPONSORS,
            self::VIEW_REPORTS,
            self::VIEW_GENERAL_REPORTS,
            self::VIEW_DISCOUNT_REPORTS,
            self::VIEW_STATEMENT_REPORTS,
            self::VIEW_ACCOUNT_STATEMENT_REPORTS,
            self::VIEW_AUDIT_REPORTS,
            self::EXPORT_REPORTS,
        ];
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
