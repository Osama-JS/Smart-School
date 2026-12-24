<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportTripAttendance extends Model
{
    use LogsActivity;

    public const STATUS_PENDING = 'pending';
    public const STATUS_BOARDED = 'boarded';
    public const STATUS_DROPPED_OFF = 'dropped_off';
    public const STATUS_ABSENT = 'absent';

    protected $fillable = [
        'trip_id',
        'student_id',
        'subscription_id',
        'stop_id',
        'status',
        'boarded_at',
        'dropped_at',
        'recorded_by',
        'notes',
    ];

    protected $casts = [
        'boarded_at' => 'datetime',
        'dropped_at' => 'datetime',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TransportTrip::class, 'trip_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(StudentTransportSubscription::class, 'subscription_id');
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TransportStop::class, 'stop_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
