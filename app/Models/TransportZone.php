<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class TransportZone extends Model
{
    use BelongsToBranch, LogsActivity;

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'round_trip_fee',
        'one_way_fee',
        'is_active',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'round_trip_fee' => 'decimal:2',
        'one_way_fee' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function routes(): HasMany
    {
        return $this->hasMany(TransportRoute::class, 'transport_zone_id');
    }

    public function activeRoutes(): HasMany
    {
        return $this->hasMany(TransportRoute::class, 'transport_zone_id')
            ->where('is_active', true);
    }

    public function subscriptions(): HasManyThrough
    {
        return $this->hasManyThrough(
            StudentTransportSubscription::class,
            TransportRoute::class,
            'transport_zone_id',
            'route_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
