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

    public const SUPERVISION_MODES = ['none', 'branch_wide', 'scoped'];
    public const SCOPE_CATEGORIES = ['academic_leadership', 'academic_guidance', 'admin_supervision', 'custom'];
    public const SCOPE_DIMENSIONS = ['sections', 'grades', 'divisions', 'subjects', 'teachers'];
    public const EMPTY_SCOPE_POLICIES = ['strict_empty', 'branch_fallback'];

    protected $fillable = [
        'name',
        'is_system_role',
        'access_type',
        'supervision_mode',
        'scope_category',
        'scope_dimensions',
        'empty_scope_policy',
    ];

    protected $casts = [
        'is_system_role'   => 'boolean',
        'scope_dimensions' => 'array',
    ];

    /**
     * Resolve effective supervision configuration dynamically from DB columns,
     * falling back to legacy role-name constants when a role was created without explicit config.
     *
     * @return array{supervision_mode: string, scope_category: ?string, scope_dimensions: string[], empty_scope_policy: string}
     */
    public function getEffectiveSupervisionConfig(): array
    {
        $rawMode = (string) ($this->attributes['supervision_mode'] ?? 'none');
        if (in_array($rawMode, ['branch_wide', 'scoped'], true)) {
            $dims = is_array($this->scope_dimensions) ? $this->scope_dimensions : [];
            $dims = array_values(array_intersect($dims, self::SCOPE_DIMENSIONS));
            $category = $this->scope_category && in_array($this->scope_category, self::SCOPE_CATEGORIES, true)
                ? $this->scope_category
                : ($rawMode === 'scoped' ? 'custom' : null);
            $emptyPolicy = in_array($this->empty_scope_policy, self::EMPTY_SCOPE_POLICIES, true)
                ? $this->empty_scope_policy
                : ($rawMode === 'branch_wide' ? 'branch_fallback' : 'strict_empty');

            return [
                'supervision_mode'   => $rawMode,
                'scope_category'     => $category,
                'scope_dimensions'   => $dims,
                'empty_scope_policy' => $emptyPolicy,
            ];
        }

        return self::inferLegacySupervisionConfig((string) $this->name);
    }

    /**
     * @return array{supervision_mode: string, scope_category: ?string, scope_dimensions: string[], empty_scope_policy: string}
     */
    public static function inferLegacySupervisionConfig(string $roleName): array
    {
        $name = trim($roleName);

        $branchWide = array_merge(
            self::SYSTEM_ADMIN_NAMES,
            self::CHAIRMAN_NAMES,
            self::BRANCH_MANAGER_NAMES,
            ['مدير عام', 'المدير التنفيذي', 'مدير تنفيذي'],
            self::GENERAL_SUPERVISOR_NAMES,
            self::HEAD_OF_GUIDANCE_NAMES
        );

        if (in_array($name, $branchWide, true)) {
            return [
                'supervision_mode'   => 'branch_wide',
                'scope_category'     => null,
                'scope_dimensions'   => [],
                'empty_scope_policy' => 'branch_fallback',
            ];
        }

        if (
            in_array($name, self::VICE_PRINCIPAL_NAMES, true)
            || (str_contains($name, 'وكيل') && !str_contains($name, 'ولي') && !str_contains($name, 'طالب'))
        ) {
            return [
                'supervision_mode'   => 'scoped',
                'scope_category'     => 'academic_leadership',
                'scope_dimensions'   => ['sections', 'grades', 'divisions', 'teachers'],
                'empty_scope_policy' => 'branch_fallback',
            ];
        }

        if (in_array($name, self::ACADEMIC_MENTOR_NAMES, true)) {
            return [
                'supervision_mode'   => 'scoped',
                'scope_category'     => 'academic_guidance',
                'scope_dimensions'   => ['subjects', 'sections', 'grades', 'teachers'],
                'empty_scope_policy' => 'strict_empty',
            ];
        }

        if (in_array($name, self::ADMIN_SUPERVISOR_NAMES, true)) {
            return [
                'supervision_mode'   => 'scoped',
                'scope_category'     => 'admin_supervision',
                'scope_dimensions'   => ['teachers', 'sections', 'grades', 'divisions'],
                'empty_scope_policy' => 'strict_empty',
            ];
        }

        return [
            'supervision_mode'   => 'none',
            'scope_category'     => null,
            'scope_dimensions'   => [],
            'empty_scope_policy' => 'strict_empty',
        ];
    }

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
