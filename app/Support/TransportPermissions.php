<?php

namespace App\Support;

class TransportPermissions
{
    public const MODULE = 'transport';
    public const MODULE_LABEL = 'النقل والمواصلات';

    // ── 1. لوحة القيادة والإعدادات الأساسية (4) ──
    public const VIEW_DASHBOARD = 'عرض لوحة النقل';
    public const MANAGE_ZONES = 'إدارة مناطق النقل';
    public const MANAGE_VEHICLES = 'إدارة الحافلات';
    public const MANAGE_STAFF = 'إدارة السائقين والمشرفين';

    // ── 2. المسارات والاشتراكات (2) ──
    public const MANAGE_ROUTES = 'إدارة المسارات والمحطات';
    public const MANAGE_SUBSCRIPTIONS = 'إدارة اشتراكات النقل';

    // ── 3. الرحلات والتحضير (1) ──
    public const MANAGE_TRIPS = 'إدارة الرحلات والتحضير';

    // ── 4. التقارير وبوابة المستفيد (3) ──
    public const VIEW_REPORTS = 'عرض تقارير النقل';
    public const EXPORT_REPORTS = 'تصدير تقارير النقل';
    public const VIEW_OWN_TRANSPORT = 'عرض بيانات النقل';

    /**
     * تقسيم صلاحيات نظام النقل والمواصلات إلى 4 مجموعات منظمة
     */
    public static function groups(): array
    {
        return [
            [
                'key' => 'overview_setup',
                'title' => 'لوحة القيادة والإعدادات الأساسية',
                'permissions' => [
                    self::VIEW_DASHBOARD,
                    self::MANAGE_ZONES,
                    self::MANAGE_VEHICLES,
                    self::MANAGE_STAFF,
                ],
            ],
            [
                'key' => 'routes_subscriptions',
                'title' => 'المسارات والاشتراكات',
                'permissions' => [
                    self::MANAGE_ROUTES,
                    self::MANAGE_SUBSCRIPTIONS,
                ],
            ],
            [
                'key' => 'trips_attendance',
                'title' => 'الرحلات والتحضير',
                'permissions' => [
                    self::MANAGE_TRIPS,
                ],
            ],
            [
                'key' => 'reports_portal',
                'title' => 'التقارير وبوابة المستفيد',
                'permissions' => [
                    self::VIEW_REPORTS,
                    self::EXPORT_REPORTS,
                    self::VIEW_OWN_TRANSPORT,
                ],
            ],
        ];
    }

    /**
     * أسماء جميع صلاحيات النقل والمواصلات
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
     * الصلاحيات الافتراضية لمدير الفرع
     */
    public static function branchManagerDefaults(): array
    {
        return array_values(array_filter(
            self::names(),
            fn (string $name) => $name !== self::VIEW_OWN_TRANSPORT
        ));
    }

    /**
     * الصلاحيات الافتراضية لمشرف النقل
     */
    public static function transportSupervisorDefaults(): array
    {
        return [
            self::VIEW_DASHBOARD,
            self::MANAGE_ZONES,
            self::MANAGE_VEHICLES,
            self::MANAGE_STAFF,
            self::MANAGE_ROUTES,
            self::MANAGE_SUBSCRIPTIONS,
            self::MANAGE_TRIPS,
            self::VIEW_REPORTS,
            self::EXPORT_REPORTS,
        ];
    }

    /**
     * الصلاحيات الافتراضية للسائق أو مشرف الحافلة
     */
    public static function driverOrAttendantDefaults(): array
    {
        return [
            self::MANAGE_TRIPS,
        ];
    }

    /**
     * الصلاحيات الافتراضية للطالب وولي الأمر
     */
    public static function portalDefaults(): array
    {
        return [
            self::VIEW_OWN_TRANSPORT,
        ];
    }

    /**
     * الصلاحيات المستخدمة في تطبيق الجوال
     */
    public static function mobileDefaults(): array
    {
        return [
            ['name' => self::MANAGE_TRIPS, 'module' => self::MODULE],
            ['name' => self::VIEW_OWN_TRANSPORT, 'module' => self::MODULE],
        ];
    }
}
