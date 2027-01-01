<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentSeatAssignment extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'exam_schedule_id',
        'enrollment_id',
        'hall_id',
        'seat_number',
        'seat_index',
        'is_manual_override',
    ];

    protected $casts = [
        'seat_index'         => 'integer',
        'is_manual_override' => 'boolean',
    ];

    public function schedule(): BelongsTo { return $this->belongsTo(ExamSchedule::class, 'exam_schedule_id'); }
    public function enrollment(): BelongsTo { return $this->belongsTo(Enrollment::class); }
    public function hall(): BelongsTo { return $this->belongsTo(ExamHall::class, 'hall_id'); }
}
