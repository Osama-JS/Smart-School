<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamHall extends Model
{
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'building',
        'floor',
        'capacity',
        'effective_capacity',
        'gender_scope',
        'allow_mixed_grades',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'capacity'           => 'integer',
        'effective_capacity' => 'integer',
        'allow_mixed_grades' => 'boolean',
        'is_active'          => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function itemAllocations(): HasMany
    {
        return $this->hasMany(ExamScheduleItemHall::class, 'hall_id');
    }

    public function seatAssignments(): HasMany
    {
        return $this->hasMany(StudentSeatAssignment::class, 'hall_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getUsableCapacityAttribute(): int
    {
        return $this->effective_capacity > 0 ? $this->effective_capacity : $this->capacity;
    }
}
