<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrollment extends Model
{
    use \App\Traits\LogsActivity;

    /**
     * academic_year_id بدلاً من academic_year (string)
     * status: active | transferred | withdrawn | graduated
     */
    protected $fillable = [
        'student_id', 'division_id', 'academic_year_id',
        'is_result_blocked', 'financial_block_override',
        'financial_block_override_until', 'financial_block_override_reason',
        'financial_block_override_by', 'status'
    ];

    protected $casts = [
        'is_result_blocked' => 'boolean',
        'financial_block_override' => 'boolean',
        'financial_block_override_until' => 'date',
    ];

    // ── العلاقات ──

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** السنة الدراسية لهذا التسجيل */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** درجات الطالب الشهرية لهذا التسجيل */
    public function monthlyGrades(): HasMany
    {
        return $this->hasMany(MonthlyGrade::class);
    }

    /** التقييمات الأسبوعية */
    public function weeklyEvaluations(): HasMany
    {
        return $this->hasMany(WeeklyEvaluation::class);
    }

    /** نتائج الفصل الدراسي */
    public function semesterResults(): HasMany
    {
        return $this->hasMany(SemesterResult::class);
    }

    /** فواتير الطالب المرتبطة بهذا التسجيل */
    public function invoices(): HasMany
    {
        return $this->hasMany(StudentInvoice::class);
    }

    /** المستخدم الذي منح استثناء فك الحجب المالي */
    public function financialBlockOverrideBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'financial_block_override_by');
    }

    /** التحقق مما إذا كان استثناء الحجب المالي سارياً حالياً */
    public function hasActiveFinancialOverride(): bool
    {
        if (!$this->financial_block_override) {
            return false;
        }

        if ($this->financial_block_override_until === null) {
            return true;
        }

        return $this->financial_block_override_until->endOfDay()->gte(now());
    }

    // ── Scopes ──

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeForYear($query, $academicYearId)
    {
        return $query->where('academic_year_id', $academicYearId);
    }
}
