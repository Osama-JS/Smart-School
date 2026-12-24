<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportTrip extends Model
{
    use BelongsToBranch, LogsActivity;

    public const PERIOD_MORNING = 'morning';
    public const PERIOD_EVENING = 'evening';

    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'route_id',
        'vehicle_id',
        'driver_id',
        'attendant_id',
        'trip_date',
        'period',
        'status',
        'started_at',
        'completed_at',
        'all_students_cleared',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'trip_date' => 'date',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'all_students_cleared' => 'boolean',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(TransportStaff::class, 'driver_id');
    }

    public function attendant(): BelongsTo
    {
        return $this->belongsTo(TransportStaff::class, 'attendant_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(TransportTripAttendance::class, 'trip_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
