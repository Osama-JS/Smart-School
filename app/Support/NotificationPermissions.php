<?php

namespace App\Support;

class NotificationPermissions
{
    public const MODULE = 'notifications';
    public const MODULE_LABEL = 'الإشعارات والاعتمادات';

    // الإنشاء والإرسال
    public const CREATE = 'إنشاء إشعار';
    public const SEND_DIRECT = 'إرسال إشعار مباشر';
    public const SEND_EMERGENCY = 'إرسال إشعار طارئ';
    public const SCHEDULE = 'جدولة إشعار';

    // نطاق الجمهور
    public const TARGET_ALL = 'الإرسال لجميع الفرع';
    public const TARGET_ROLE = 'الإرسال حسب الدور';
    public const TARGET_USERS = 'الإرسال لمستخدمين محددين';
    public const TARGET_PARENTS = 'الإرسال لأولياء الأمور';
    public const TARGET_STUDENTS = 'الإرسال للطلاب';
    public const TARGET_MULTI_BRANCH = 'الإرسال لعدة فروع';

    // القنوات
    public const CHANNEL_EMAIL = 'استخدام قناة البريد';
    public const CHANNEL_FIREBASE = 'استخدام قناة Firebase';
    public const CHANNEL_WHATSAPP = 'استخدام قناة واتساب';
    public const CHANNEL_SMS = 'إرسال إشعارات SMS';

    // الأولوية
    public const PRIORITY_HIGH = 'إرسال إشعار هام أو تحذيري';

    // الاعتماد
    public const APPROVE = 'اعتماد الإشعارات';
    public const FINAL_APPROVE = 'الاعتماد النهائي للإشعارات';
    public const DELEGATE_APPROVAL = 'تفويض صلاحية الاعتماد';

    // الإدارة والمراقبة
    public const VIEW_SENT = 'عرض الإشعارات المرسلة';
    public const VIEW_MONITOR = 'مراقبة الإشعارات الشاملة';
    public const RECALL = 'سحب إشعار';
    public const RESEND = 'إعادة إرسال إشعار';
    public const MANAGE_SETTINGS = 'إدارة إعدادات الإشعارات التلقائية';
    public const MANAGE_POLICIES = 'إدارة سياسات الاعتماد';
    public const MANAGE_TEMPLATES = 'إدارة قوالب الإشعارات';

    /**
     * جميع صلاحيات وحدة الإشعارات والاعتمادات (24 صلاحية)
     */
    public static function all(): array
    {
        return array_map(
            fn (string $name) => ['name' => $name, 'module' => self::MODULE],
            [
                self::CREATE,
                self::SEND_DIRECT,
                self::SEND_EMERGENCY,
                self::SCHEDULE,
                self::TARGET_ALL,
                self::TARGET_ROLE,
                self::TARGET_USERS,
                self::TARGET_PARENTS,
                self::TARGET_STUDENTS,
                self::TARGET_MULTI_BRANCH,
                self::CHANNEL_EMAIL,
                self::CHANNEL_FIREBASE,
                self::CHANNEL_WHATSAPP,
                self::CHANNEL_SMS,
                self::PRIORITY_HIGH,
                self::APPROVE,
                self::FINAL_APPROVE,
                self::DELEGATE_APPROVAL,
                self::VIEW_SENT,
                self::VIEW_MONITOR,
                self::RECALL,
                self::RESEND,
                self::MANAGE_SETTINGS,
                self::MANAGE_POLICIES,
                self::MANAGE_TEMPLATES,
            ]
        );
    }

    /**
     * الصلاحيات الافتراضية لمدير الفرع (20 صلاحية)
     */
    public static function branchManagerDefaults(): array
    {
        $excluded = [
            self::TARGET_MULTI_BRANCH,
            self::FINAL_APPROVE,
            self::MANAGE_SETTINGS,
            self::MANAGE_POLICIES,
        ];

        return array_values(array_filter(
            array_column(self::all(), 'name'),
            fn (string $name) => !in_array($name, $excluded, true)
        ));
    }

    /**
     * الصلاحيات الافتراضية للموجه
     */
    public static function supervisorDefaults(): array
    {
        return [
            self::CREATE,
            self::TARGET_ROLE,
            self::TARGET_USERS,
            self::TARGET_PARENTS,
            self::TARGET_STUDENTS,
            self::CHANNEL_FIREBASE,
            self::VIEW_SENT,
            self::APPROVE,
        ];
    }

    /**
     * الصلاحيات الافتراضية للإداري
     */
    public static function adminStaffDefaults(): array
    {
        return [
            self::CREATE,
            self::TARGET_ROLE,
            self::TARGET_USERS,
            self::TARGET_PARENTS,
            self::TARGET_STUDENTS,
            self::CHANNEL_FIREBASE,
            self::VIEW_SENT,
        ];
    }

    /**
     * الصلاحيات الافتراضية للمعلم
     */
    public static function teacherDefaults(): array
    {
        return [
            self::CREATE,
            self::TARGET_PARENTS,
            self::CHANNEL_FIREBASE,
            self::VIEW_SENT,
        ];
    }

    /**
     * الصلاحيات المستخدمة في تطبيق الجوال
     */
    public static function mobileDefaults(): array
    {
        return [
            ['name' => self::CREATE, 'module' => self::MODULE],
            ['name' => self::APPROVE, 'module' => self::MODULE],
            ['name' => self::FINAL_APPROVE, 'module' => self::MODULE],
            ['name' => self::VIEW_SENT, 'module' => self::MODULE],
        ];
    }
}
