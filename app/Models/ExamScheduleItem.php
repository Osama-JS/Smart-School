<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamScheduleItem extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'schedule_id',
        'division_id',
        'subject_id',
        'exam_date',
        'start_time',
        'end_time',
        'room',
        'syllabus'
    ];

    protected $casts = ['exam_date' => 'date'];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ExamSchedule::class, 'schedule_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** المراقبون المعينون لهذا الاختبار */
    public function proctors(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'exam_schedule_item_user');
    }

    /** القاعات المخصصة لهذا الاختبار (يدعم تعدد القاعات والقاعات المشتركة) */
    public function hallAllocations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExamScheduleItemHall::class, 'schedule_item_id');
    }

    public function halls(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(ExamHall::class, 'exam_schedule_item_halls', 'schedule_item_id', 'hall_id')
            ->withPivot('allocated_seats')
            ->withTimestamps();
    }
}
