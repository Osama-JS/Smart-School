<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherEvaluationScore extends Model
{
    protected $fillable = [
        'teacher_evaluation_id',
        'criteria_id',
        'rating',
        'grade',
        'note',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(TeacherEvaluation::class, 'teacher_evaluation_id');
    }

    public function criteria(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriteria::class, 'criteria_id');
    }
}
