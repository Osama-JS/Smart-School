<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportRoute extends Model
{
    use BelongsToBranch, LogsActivity;

    public const TYPE_MORNING = 'morning';
    public const TYPE_EVENING = 'evening';
    public const TYPE_BOTH = 'both';

    protected $fillable = [
        'branch_id',
        'academic_year_id',
        'transport_zone_id',
        'vehicle_id',
        'driver_id',
        'attendant_id',
        'name',
        'code',
        'route_type',
        'is_active',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(TransportZone::class, 'transport_zone_id');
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

    public function stops(): HasMany
    {
        return $this->hasMany(TransportStop::class, 'route_id')->orderBy('sort_order');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(StudentTransportSubscription::class, 'route_id');
    }

    public function activeSubscriptions(): HasMany
    {
        return $this->hasMany(StudentTransportSubscription::class, 'route_id')
            ->where('status', StudentTransportSubscription::STATUS_ACTIVE);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TransportTrip::class, 'route_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
