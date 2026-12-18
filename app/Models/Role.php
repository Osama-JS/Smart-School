<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

class Role extends Model
{
    use \App\Traits\LogsActivity;
    use HasFactory;

    public const CHAIRMAN_NAMES = ['رئيس مجلس الإدارة', 'رئيس مجلس الأدارة'];
    public const SYSTEM_ADMIN_NAMES = ['مدير النظام'];
    public const BRANCH_MANAGER_NAMES = ['مدير الفرع', 'مدير فرع'];
    public const GENERAL_SUPERVISOR_NAMES = ['مشرف عام', 'المشرف العام'];
    public const HEAD_OF_GUIDANCE_NAMES = ['رئيس قسم التوجيه', 'رئيس قسم التوجية', 'رئيس التوجيه', 'رئيس التوجية'];
    public const VICE_PRINCIPAL_NAMES = [
        'وكيل', 'الوكيل', 'وكيل مدرسة', 'وكيل المدرسة',
        'وكيل مرحلة', 'وكيل المرحلة', 'وكيل شؤون الطلاب',
        'وكيل قسم الأساسي', 'وكيل قسم الاساسي', 'وكيل قسم الثانوية',
        'وكيل القسم الأساسي', 'وكيل القسم الثانوي',
    ];
    public const ADMIN_SUPERVISOR_NAMES = [
        'مشرف إداري', 'مشرف اداري', 'المشرف الإداري', 'المشرف الاداري',
        'مشرف دور', 'مشرف مرحلة',
    ];
    public const ACADEMIC_MENTOR_NAMES = ['موجه', 'الموجه', 'موجه تربوي', 'مشرف تربوي'];
    public const LEADERSHIP_NAMES = ['مدير الفرع', 'مدير فرع', 'وكيل', 'مدير تنفيذي'];
    public const TEACHER_NAMES = ['معلم'];
    public const STUDENT_NAMES = ['طالب'];
    public const NON_STAFF_NAMES = ['طالب', 'ولي أمر', 'ولي امر'];

    public const HR_SPECIALIST_NAMES = ['شؤون الموظفين', 'مدير الموارد البشرية', 'مسؤول الموارد البشرية'];
    public const MAINTENANCE_SPECIALIST_NAMES = ['مسؤول الصيانة', 'مشرف الصيانة', 'الصيانة'];
    public const PURCHASING_SPECIALIST_NAMES = ['المشتريات', 'مسؤول المشتريات'];
    public const ACCOUNTING_SPECIALIST_NAMES = ['الحسابات', 'مدير الحسابات', 'محاسب', 'المحاسب', 'المدير المالي'];

    protected $fillable = ['name', 'is_system_role', 'access_type'];

    public static function idsFor(array $names): Collection
    {
        return static::whereIn('name', $names)->pluck('id');
    }

    public static function studentIds(): Collection
    {
        return static::idsFor(self::STUDENT_NAMES);
    }

    public static function teacherIds(): Collection
    {
        return static::idsFor(self::TEACHER_NAMES);
    }

    public static function branchManagerIds(): Collection
    {
        return static::idsFor(self::BRANCH_MANAGER_NAMES);
    }

    public static function leadershipIds(): Collection
    {
        return static::idsFor(self::LEADERSHIP_NAMES);
    }

    public static function nonStaffIds(): Collection
    {
        return static::idsFor(self::NON_STAFF_NAMES);
    }

    /**
     * جلب المستخدمين الذين يحملون هذا الدور
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * الصلاحيات الممنوحة لهذا الدور
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role')
                    ->withTimestamps();
    }
}
