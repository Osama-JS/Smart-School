<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SemesterSeatNumber extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'semester_id',
        'enrollment_id',
        'hall_id',
        'seat_number',
        'seat_order',
    ];

    protected $casts = ['seat_order' => 'integer'];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function semester(): BelongsTo { return $this->belongsTo(Semester::class); }
    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function hall(): BelongsTo { return $this->belongsTo(ExamHall::class, 'hall_id'); }
}
