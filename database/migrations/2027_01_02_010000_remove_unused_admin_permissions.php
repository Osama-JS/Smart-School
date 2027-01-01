<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exact 28 unused `admin` permissions removed from the system:
     * - 16 unbuilt advanced modules (Archiving, Assets/Maintenance except 'اعتماد طلبات الصيانة', Automated Workflows)
     * - 11 role-middleware-protected (SystemAdminOnly / BranchManagementAccess)
     * - 1 duplicate ('إدارة المهام' — system checks 'إدارة المهام السريعة')
     */
    private array $unusedPermissions = [
        // Archiving (6)
        'إدارة الأرشفة المتقدمة',
        'عرض الأرشيف',
        'إضافة مستند للأرشيف',
        'تعديل مستند أرشيفي',
        'حذف مستند أرشيفي',
        'صلاحية الوصول السري للأرشيف',

        // Assets & Maintenance (5) — keeping 'اعتماد طلبات الصيانة'
        'إدارة الأصول والصيانة',
        'عرض الأصول',
        'إضافة أصل جديد',
        'تتبع حالة الأصول',
        'طلب صيانة',

        // Automated Workflows (5)
        'إدارة سير العمل المؤتمت',
        'عرض مسارات سير العمل',
        'إنشاء مسار سير عمل',
        'تعديل مسار سير عمل',
        'إيقاف مسار سير عمل',

        // Permissions & Settings (6) — protected by SystemAdminOnly
        'إدارة الصلاحيات',
        'عرض الصلاحيات',
        'إضافة صلاحية',
        'تعديل صلاحية',
        'حذف صلاحية',
        'إعدادات النظام',

        // Branches (5) — protected by BranchManagementAccess
        'إدارة الفروع',
        'عرض الفروع',
        'إضافة فرع',
        'تعديل فرع',
        'حذف فرع',

        // Duplicate (1) — system checks 'إدارة المهام السريعة'
        'إدارة المهام',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')
            ->whereIn('name', $this->unusedPermissions)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('permission_role')) {
            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        foreach ($this->unusedPermissions as $name) {
            DB::table('permissions')->insertOrIgnore([
                'name'       => $name,
                'module'     => 'admin',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
