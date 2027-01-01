<?php

namespace App\Support;

use App\Models\User;

class ReportCenterPermissions
{
    public const MODULE = 'report_center';
    public const MODULE_LABEL = 'مركز التقارير';

    // ── 1. الدخول والأدوات المركزية (4) ──
    public const VIEW_CENTER = 'عرض مركز التقارير';
    public const VIEW_KPIS = 'عرض مؤشرات الأداء في مركز التقارير';
    public const USE_CUSTOM_BUILDER = 'استخدام منشئ التقارير المخصصة';
    public const MANAGE_DESIGN = 'إدارة تصميم التقارير الرسمية';

    // ── 2. صلاحيات مجموعات التقارير حسب الاختصاص (8 جديدة + 2 قائمة) ──
    public const CAT_HR = 'تقارير شؤون الموظفين والـ HR';
    public const CAT_SUPERVISION = 'تقارير الإشراف الأكاديمي';
    public const CAT_STUDENTS_ATTENDANCE = 'تقارير الطلاب والحضور';
    public const CAT_CLINIC = 'تقارير العيادة المدرسية';
    public const CAT_GUIDANCE = 'تقارير التوجيه والإرشاد';
    public const CAT_EXAMS_GRADES = 'تقارير الاختبارات والنتائج';
    public const CAT_TIMETABLE_COVERAGE = 'تقارير الجداول والاحتياط';
    public const CAT_MEETINGS = 'تقارير الاجتماعات والمجالس';

    // إعادة استخدام صلاحيتي المالية والنقل القائمتين لمنع التكرار
    public const CAT_FINANCE = FinancePermissions::VIEW_REPORTS;
    public const CAT_TRANSPORT = TransportPermissions::VIEW_REPORTS;

    /**
     * تقسيم صلاحيات وحدة مركز التقارير الجديدة إلى مجموعتين منظمتين لواجهة الصلاحيات
     */
    public static function groups(): array
    {
        return [
            [
                'key' => 'core_tools',
                'title' => 'الأدوات المركزية والدخول',
                'permissions' => [
                    self::VIEW_CENTER,
                    self::VIEW_KPIS,
                    self::USE_CUSTOM_BUILDER,
                    self::MANAGE_DESIGN,
                ],
            ],
            [
                'key' => 'specialty_categories',
                'title' => 'مجموعات التقارير حسب الاختصاص',
                'permissions' => [
                    self::CAT_HR,
                    self::CAT_SUPERVISION,
                    self::CAT_STUDENTS_ATTENDANCE,
                    self::CAT_CLINIC,
                    self::CAT_GUIDANCE,
                    self::CAT_EXAMS_GRADES,
                    self::CAT_TIMETABLE_COVERAGE,
                    self::CAT_MEETINGS,
                ],
            ],
        ];
    }

    /**
     * أسماء الصلاحيات الجديدة فقط (12 صلاحية)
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
     * مصفوفة الصلاحيات بصيغة السيدر
     */
    public static function all(): array
    {
        return array_map(
            fn (string $name) => ['name' => $name, 'module' => self::MODULE],
            self::names()
        );
    }

    /**
     * جميع صلاحيات مجموعات التقارير الـ 10 (8 جديدة + المالية + النقل)
     */
    public static function categoryPermissions(): array
    {
        return [
            self::CAT_HR,
            self::CAT_SUPERVISION,
            self::CAT_STUDENTS_ATTENDANCE,
            self::CAT_CLINIC,
            self::CAT_GUIDANCE,
            self::CAT_EXAMS_GRADES,
            self::CAT_TIMETABLE_COVERAGE,
            self::CAT_MEETINGS,
            self::CAT_FINANCE,
            self::CAT_TRANSPORT,
        ];
    }

    /**
     * أي صلاحية تسمح بفتح صفحة مركز التقارير الرئيسية
     */
    public static function anyCenterAccessPermissions(): array
    {
        return array_values(array_unique([
            self::VIEW_CENTER,
            ...self::categoryPermissions(),
            self::VIEW_KPIS,
            self::USE_CUSTOM_BUILDER,
            self::MANAGE_DESIGN,
        ]));
    }

    public static function anyCenterAccessMiddleware(): string
    {
        return 'permission:' . implode('|', self::anyCenterAccessPermissions());
    }

    /**
     * الكيانات المسموح بها في منشئ التقارير المخصصة حسب اختصاص المستخدم
     */
    public static function allowedCustomEntitiesFor(User $user): array
    {
        if ($user->isSystemAdmin() || $user->isChairman()) {
            return ['teachers', 'employees', 'supervisors', 'students'];
        }

        $allowed = [];

        if ($user->hasPermission(self::CAT_HR) || $user->hasPermission(self::CAT_SUPERVISION)) {
            $allowed[] = 'teachers';
        }

        if ($user->hasPermission(self::CAT_HR)) {
            $allowed[] = 'employees';
        }

        if ($user->hasPermission(self::CAT_HR) || $user->hasPermission(self::CAT_SUPERVISION)) {
            $allowed[] = 'supervisors';
        }

        if (
            $user->hasPermission(self::CAT_STUDENTS_ATTENDANCE)
            || $user->hasPermission(self::CAT_GUIDANCE)
            || $user->hasPermission(self::CAT_EXAMS_GRADES)
            || $user->hasPermission(self::CAT_CLINIC)
        ) {
            $allowed[] = 'students';
        }

        return $allowed;
    }

    /**
     * الصلاحيات الافتراضية لمدير الفرع (12 صلاحية جديدة + المالية والنقل من وحداتهما)
     */
    public static function branchManagerDefaults(): array
    {
        return self::names();
    }

    /**
     * الصلاحيات الافتراضية للوكيل
     */
    public static function vicePrincipalDefaults(): array
    {
        return [
            self::VIEW_CENTER,
            self::VIEW_KPIS,
            self::USE_CUSTOM_BUILDER,
            self::CAT_HR,
            self::CAT_SUPERVISION,
            self::CAT_STUDENTS_ATTENDANCE,
            self::CAT_GUIDANCE,
            self::CAT_EXAMS_GRADES,
            self::CAT_TIMETABLE_COVERAGE,
            self::CAT_MEETINGS,
        ];
    }

    /**
     * الصلاحيات الافتراضية للمشرفين والموجهين
     */
    public static function supervisorDefaults(): array
    {
        return [
            self::VIEW_CENTER,
            self::VIEW_KPIS,
            self::USE_CUSTOM_BUILDER,
            self::CAT_SUPERVISION,
            self::CAT_STUDENTS_ATTENDANCE,
            self::CAT_GUIDANCE,
            self::CAT_EXAMS_GRADES,
            self::CAT_TIMETABLE_COVERAGE,
            self::CAT_MEETINGS,
        ];
    }

    /**
     * الصلاحيات الافتراضية لموظفي شؤون الموظفين (HR)
     */
    public static function hrStaffDefaults(): array
    {
        return [
            self::VIEW_CENTER,
            self::USE_CUSTOM_BUILDER,
            self::CAT_HR,
            self::CAT_MEETINGS,
        ];
    }

    /**
     * الصلاحيات الافتراضية للإداريين (شؤون الطلاب)
     */
    public static function adminStaffDefaults(): array
    {
        return [
            self::VIEW_CENTER,
            self::CAT_STUDENTS_ATTENDANCE,
            self::CAT_GUIDANCE,
            self::CAT_EXAMS_GRADES,
        ];
    }

    /**
     * الصلاحيات الافتراضية للمالية (تُجمع مع عرض التقارير المالية القائمة)
     */
    public static function financeDefaults(): array
    {
        return [
            self::VIEW_CENTER,
        ];
    }

    /**
     * الصلاحيات الافتراضية لمشرف النقل (تُجمع مع عرض تقارير النقل القائمة)
     */
    public static function transportSupervisorDefaults(): array
    {
        return [
            self::VIEW_CENTER,
        ];
    }
}
