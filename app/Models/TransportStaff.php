<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportStaff extends Model
{
    use BelongsToBranch, LogsActivity;

    public const ROLE_DRIVER = 'driver';
    public const ROLE_ATTENDANT = 'attendant';

    public const LICENSE_VALID = 'valid';
    public const LICENSE_EXPIRING_SOON = 'expiring_soon';
    public const LICENSE_EXPIRED = 'expired';
    public const LICENSE_MISSING = 'missing';

    protected $fillable = [
        'branch_id',
        'employee_id',
        'role_type',
        'license_number',
        'license_expiry_date',
        'emergency_phone',
        'is_active',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'license_expiry_date' => 'date',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'license_status',
        'days_until_license_expiry',
    ];

    public function getLicenseStatusAttribute(): string
    {
        if (!$this->license_expiry_date) {
            return self::LICENSE_MISSING;
        }

        $expiry = $this->license_expiry_date->copy()->startOfDay();
        $today = Carbon::today();

        if ($expiry->lt($today)) {
            return self::LICENSE_EXPIRED;
        }

        if ($expiry->lte($today->copy()->addDays(30))) {
            return self::LICENSE_EXPIRING_SOON;
        }

        return self::LICENSE_VALID;
    }

    public function getDaysUntilLicenseExpiryAttribute(): ?int
    {
        if (!$this->license_expiry_date) {
            return null;
        }

        return (int) Carbon::today()->diffInDays($this->license_expiry_date->copy()->startOfDay(), false);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function driverRoutes(): HasMany
    {
        return $this->hasMany(TransportRoute::class, 'driver_id');
    }

    public function attendantRoutes(): HasMany
    {
        return $this->hasMany(TransportRoute::class, 'attendant_id');
    }

    public function driverTrips(): HasMany
    {
        return $this->hasMany(TransportTrip::class, 'driver_id');
    }

    public function attendantTrips(): HasMany
    {
        return $this->hasMany(TransportTrip::class, 'attendant_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
