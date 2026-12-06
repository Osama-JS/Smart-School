<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyEvaluation extends Model
{
    use \App\Traits\LogsActivity;

    public const RATING_LABELS = [
        4 => 'ممتاز',
        3 => 'جيد جداً',
        2 => 'جيد',
        1 => 'ضعيف',
    ];

    protected $fillable = [
        'branch_id',
        'teacher_id',
        'enrollment_id',
        'division_id',
        'academic_year_id',
        'semester_id',
        'criteria_id',
        'subject_id',
        'week_name',
        'period_start',
        'grade',
        'rating',
        'notes',
    ];

    protected $casts = [
        'period_start' => 'date:Y-m-d',
        'rating' => 'integer',
    ];

    public static function ratingFromGrade(?string $grade): ?int
    {
        $normalized = trim((string) $grade);
        return match ($normalized) {
            'ممتاز' => 4,
            'جيد جداً', 'جيد جدا' => 3,
            'جيد' => 2,
            'ضعيف', 'مقبول' => 1,
            default => null,
        };
    }

    public static function gradeFromRating(int $rating, ?array $customLabels = null): string
    {
        if ($customLabels && isset($customLabels[(string) $rating])) {
            return $customLabels[(string) $rating];
        }
        return self::RATING_LABELS[$rating] ?? 'جيد';
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(User::class, 'teacher_id'); }
    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function division(): BelongsTo { return $this->belongsTo(Division::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function semester(): BelongsTo { return $this->belongsTo(Semester::class); }
    public function criteria(): BelongsTo { return $this->belongsTo(EvaluationCriteria::class, 'criteria_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
}
