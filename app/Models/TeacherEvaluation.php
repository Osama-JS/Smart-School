<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeacherEvaluation extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'teacher_id',
        'supervisor_id',
        'branch_id',
        'academic_year_id',
        'semester_id',
        'period_key',
        'period_label',
        'period_start',
        'period_end',
        'status',
        'notes',
    ];

    protected $casts = [
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(TeacherEvaluationScore::class, 'teacher_evaluation_id');
    }
}
