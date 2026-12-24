<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use App\Support\FinancePermissions;
use App\Support\NotificationPermissions;
use App\Support\TransportPermissions;

class MobileAppPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            // ── صلاحية إدارة النظام (مستخدمة في فحوصات API تطبيق الموبايل) ──
            ['name' => 'إدارة النظام', 'module' => 'admin'],

            // ── الحضور والانصراف في تطبيق الموبايل ──
            ['name' => 'مراجعة الحضور والانصراف', 'module' => 'hr'],
            ['name' => 'تسجيل حضور', 'module' => 'hr'],

            // ── الطلبات الإدارية للموظف في تطبيق الموبايل ──
            ['name' => 'عرض الطلبات الإدارية', 'module' => 'hr'],
            ['name' => 'إضافة طلب إداري', 'module' => 'hr'],

            // ── عرض الإنجازات الذاتية وأرصدة الإجازات للموظفين ──
            ['name' => 'عرض إنجازاتي', 'module' => 'hr'],
            ['name' => 'عرض أرصدة الإجازات', 'module' => 'hr'],

            // ── رصد الدرجات الشهرية من تطبيق الموبايل ──
            ['name' => 'إدخال درجات الطلاب', 'module' => 'academic'],

            // ── صلاحيات الإشعارات والاعتمادات في تطبيق الموبايل ──
            ...NotificationPermissions::mobileDefaults(),

            // ── صلاحيات النظام المالي للطلاب في تطبيق الموبايل ──
            ...FinancePermissions::mobileDefaults(),

            // ── صلاحيات النقل والمواصلات في تطبيق الموبايل ──
            ...TransportPermissions::mobileDefaults(),
        ];

        foreach ($permissions as $permData) {
            Permission::firstOrCreate(
                ['name' => $permData['name']],
                ['module' => $permData['module']]
            );
            $this->command?->info("تم التأكد من وجود الصلاحية: {$permData['name']}");
        }

        // إسناد جميع الصلاحيات لمدير النظام تلقائياً بدون حذف أي صلاحيات قائمة
        $adminRole = Role::where('name', 'مدير النظام')->first();
        if ($adminRole) {
            $allPermissionIds = Permission::pluck('id')->toArray();
            $adminRole->permissions()->syncWithoutDetaching($allPermissionIds);
            $this->command?->info('تم مزامنة جميع الصلاحيات لمدير النظام بنجاح.');
        }
    }
}