<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamHallProctor extends Model
{
    protected $fillable = [
        'schedule_id',
        'hall_id',
        'exam_date',
        'start_time',
        'end_time',
        'user_id',
    ];

    protected $casts = ['exam_date' => 'date:Y-m-d'];

    public function schedule(): BelongsTo { return $this->belongsTo(ExamSchedule::class, 'schedule_id'); }
    public function hall(): BelongsTo { return $this->belongsTo(ExamHall::class, 'hall_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
