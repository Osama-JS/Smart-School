<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportStop extends Model
{
    use LogsActivity;

    protected $fillable = [
        'route_id',
        'name',
        'address',
        'sort_order',
        'morning_time',
        'evening_time',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }

    public function pickupSubscriptions(): HasMany
    {
        return $this->hasMany(StudentTransportSubscription::class, 'pickup_stop_id');
    }

    public function dropoffSubscriptions(): HasMany
    {
        return $this->hasMany(StudentTransportSubscription::class, 'dropoff_stop_id');
    }
}
