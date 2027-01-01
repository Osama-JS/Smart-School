<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamSchedule extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'period_id',
        'title',
        'exam_kind',
        'seat_mode',
        'card_theme',
        'details',
        'status',
        'published_at',
        'published_by',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'card_theme'   => 'array',
    ];

    public function period(): BelongsTo { return $this->belongsTo(ResultPeriod::class, 'period_id'); }
    public function items(): HasMany { return $this->hasMany(ExamScheduleItem::class, 'schedule_id'); }
    public function publisher(): BelongsTo { return $this->belongsTo(User::class, 'published_by'); }
    public function seatAssignments(): HasMany { return $this->hasMany(StudentSeatAssignment::class, 'exam_schedule_id'); }
    public function hallProctors(): HasMany { return $this->hasMany(ExamHallProctor::class, 'schedule_id'); }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }
}
