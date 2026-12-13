<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AcademicYear extends Model
{
    use \App\Traits\LogsActivity;
    use HasFactory;

    protected $fillable = [
        'branch_id', 'name', 'start_date', 'end_date', 'working_days', 'is_active', 'notes'
    ];

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'working_days' => 'array',
        'is_active'    => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $academicYear) {
            if ($academicYear->is_active) {
                try {
                    app(\App\Services\HR\LeavePolicyService::class)->ensureBranchBalancesForYear($academicYear);
                } catch (\Throwable $e) {
                    // Skip silently if tables/columns aren't migrated yet during setup
                }
            }
        });
    }

    // ── العلاقات ──

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function semesters()
    {
        return $this->hasMany(Semester::class)->orderBy('term_number');
    }

    public function activeSemester()
    {
        return $this->hasOne(Semester::class)->where('is_active', true);
    }

    public function divisions()
    {
        return $this->hasMany(Division::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    // ── Scopes ──

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    // ── Helpers ──

    /**
     * جلب السنة الدراسية النشطة للفرع الحالي
     */
    public static function currentForBranch($branchId): ?self
    {
        return static::where('branch_id', $branchId)->where('is_active', true)->first();
    }
}
