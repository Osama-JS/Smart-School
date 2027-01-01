<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamScheduleItemHall extends Model
{
    protected $fillable = ['schedule_item_id', 'hall_id', 'allocated_seats'];

    protected $casts = ['allocated_seats' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExamScheduleItem::class, 'schedule_item_id');
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(ExamHall::class, 'hall_id');
    }
}
