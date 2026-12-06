<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class EvaluationPermissionsSeeder extends Seeder
{
    private array $permissionsMap = [
        'عرض التقييمات' => [
            'module'   => 'supervision',
            'children' => [
                'إدخال تقييم الطلاب',
                'إدخال تقييم المعلمين',
                'طباعة تقارير التقييم',
                'إدارة معايير التقييم',
                'إدارة إعدادات التقييم',
            ],
        ],
    ];

    private array $fullAccessRoles = [
        'مدير النظام',
        'مدير الفرع',
        'مدير فرع',
        'رئيس مجلس الإدارة',
        'رئيس مجلس الأدارة',
    ];

    private array $supervisorAdminRoles = [
        'اداري',
        'إداري',
        'مشرف إداري',
        'مشرف اداري',
    ];

    private array $supervisorAdminPermissions = [
        'عرض التقييمات',
        'إدخال تقييم المعلمين',
        'إدخال تقييم الطلاب',
        'طباعة تقارير التقييم',
    ];

    public function run(): void
    {
        $createdIds = [];

        foreach ($this->permissionsMap as $parentName => $config) {
            $parent = Permission::firstOrCreate(
                ['name' => $parentName],
                ['module' => $config['module']]
            );
            $createdIds[$parentName] = $parent->id;

            foreach ($config['children'] as $childName) {
                $child = Permission::firstOrCreate(
                    ['name' => $childName],
                    ['module' => $config['module']]
                );
                $createdIds[$childName] = $child->id;
            }
        }

        $evalPermissionIds = array_values($createdIds);

        // Full access for system/branch/executive leadership
        foreach ($this->fullAccessRoles as $roleName) {
            $role = Role::where('name', $roleName)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching($evalPermissionIds);
            }
        }

        // Administrative supervisors: view evaluations, enter teacher & student evaluations, and print reports
        $supIds = array_values(array_intersect_key($createdIds, array_flip($this->supervisorAdminPermissions)));
        foreach ($this->supervisorAdminRoles as $roleName) {
            $role = Role::where('name', $roleName)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching($supIds);
            }
        }

        // Teachers: student evaluation entry only
        $teacherRole = Role::where('name', 'معلم')->first();
        if ($teacherRole && isset($createdIds['إدخال تقييم الطلاب'])) {
            $teacherRole->permissions()->syncWithoutDetaching([$createdIds['إدخال تقييم الطلاب']]);
        }

        // Academic supervisor (موجه): should NOT have teacher/general evaluation view/entry permissions
        $mentorRole = Role::where('name', 'موجه')->first();
        if ($mentorRole && !empty($evalPermissionIds)) {
            $mentorRole->permissions()->detach($evalPermissionIds);
        }

        $this->command?->info('✅ تم إنشاء وإسناد صلاحيات نظام تقييم المعلمين والطلاب بنجاح (بما يتوافق مع المشرف الإداري والمعلم).');
    }
}