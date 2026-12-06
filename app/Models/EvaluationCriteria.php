<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationCriteria extends Model
{
    use \App\Traits\LogsActivity;

    protected $table = 'evaluation_criteria';

    protected $fillable = [
        'branch_id',
        'name',
        'target_type',
        'code',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public const DEFAULT_STUDENT_CRITERIA = [
        ['code' => 'homework', 'name' => 'الواجبات', 'sort_order' => 1],
        ['code' => 'oral', 'name' => 'الشفهي', 'sort_order' => 2],
        ['code' => 'behavior', 'name' => 'السلوك', 'sort_order' => 3],
        ['code' => 'scientific_material', 'name' => 'المادة العلمية', 'sort_order' => 4],
    ];

    public const DEFAULT_TEACHER_CRITERIA = [
        ['code' => 'attendance_discipline', 'name' => 'الانضباط الوظيفي', 'sort_order' => 1],
        ['code' => 'classroom_management', 'name' => 'الإدارة الصفية', 'sort_order' => 2],
        ['code' => 'followup_books', 'name' => 'متابعة دفاتر الطلاب ودفاتر المتابعة', 'sort_order' => 3],
        ['code' => 'app_activation', 'name' => 'تفعيل التطبيق', 'sort_order' => 4],
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function weeklyEvaluations(): HasMany
    {
        return $this->hasMany(WeeklyEvaluation::class, 'criteria_id');
    }

    public function teacherEvaluationScores(): HasMany
    {
        return $this->hasMany(TeacherEvaluationScore::class, 'criteria_id');
    }

    public function scopeForTarget($query, string $targetType)
    {
        return $query->where('target_type', $targetType);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForBranch($query, ?int $branchId)
    {
        return $query->when($branchId, function ($q) use ($branchId) {
            $q->where(function ($sub) use ($branchId) {
                $sub->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        });
    }

    /**
     * Ensure default student and teacher criteria exist for the given branch (or globally).
     */
    public static function ensureDefaults(?int $branchId = null): void
    {
        $hasStudent = self::forTarget('student')->forBranch($branchId)->exists();
        if (!$hasStudent) {
            foreach (self::DEFAULT_STUDENT_CRITERIA as $item) {
                self::firstOrCreate(
                    [
                        'branch_id' => $branchId,
                        'target_type' => 'student',
                        'name' => $item['name'],
                    ],
                    [
                        'code' => $item['code'],
                        'sort_order' => $item['sort_order'],
                        'is_active' => true,
                    ]
                );
            }
        }

        $hasTeacher = self::forTarget('teacher')->forBranch($branchId)->exists();
        if (!$hasTeacher) {
            foreach (self::DEFAULT_TEACHER_CRITERIA as $item) {
                self::firstOrCreate(
                    [
                        'branch_id' => $branchId,
                        'target_type' => 'teacher',
                        'name' => $item['name'],
                    ],
                    [
                        'code' => $item['code'],
                        'sort_order' => $item['sort_order'],
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
