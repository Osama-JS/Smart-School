<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\LogsActivity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportVehicle extends Model
{
    use BelongsToBranch, LogsActivity;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    public const DOC_VALID = 'valid';
    public const DOC_EXPIRING_SOON = 'expiring_soon';
    public const DOC_EXPIRED = 'expired';
    public const DOC_MISSING = 'missing';

    protected $fillable = [
        'branch_id',
        'driver_id',
        'bus_number',
        'school_bus_number',
        'plate_number',
        'card_number',
        'card_issue_place',
        'card_issue_date',
        'card_expiry_date',
        'model',
        'manufacture_year',
        'capacity',
        'status',
        'license_expiry_date',
        'insurance_expiry_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'manufacture_year' => 'integer',
        'capacity' => 'integer',
        'card_issue_date' => 'date',
        'card_expiry_date' => 'date',
        'license_expiry_date' => 'date',
        'insurance_expiry_date' => 'date',
    ];

    protected $appends = [
        'card_status',
        'license_status',
        'insurance_status',
        'documents_alert_status',
    ];

    private function evaluateDateStatus(?Carbon $date): string
    {
        if (!$date) {
            return self::DOC_MISSING;
        }

        $target = $date->copy()->startOfDay();
        $today = Carbon::today();

        if ($target->lt($today)) {
            return self::DOC_EXPIRED;
        }

        if ($target->lte($today->copy()->addDays(30))) {
            return self::DOC_EXPIRING_SOON;
        }

        return self::DOC_VALID;
    }

    public function getCardStatusAttribute(): string
    {
        return $this->evaluateDateStatus($this->card_expiry_date);
    }

    public function getLicenseStatusAttribute(): string
    {
        return $this->evaluateDateStatus($this->license_expiry_date);
    }

    public function getInsuranceStatusAttribute(): string
    {
        return $this->evaluateDateStatus($this->insurance_expiry_date);
    }

    public function getDocumentsAlertStatusAttribute(): string
    {
        $statuses = [
            $this->card_status,
            $this->license_status,
            $this->insurance_status,
        ];

        if ($this->relationLoaded('driver') && $this->driver) {
            $statuses[] = $this->driver->license_status;
        }

        if (in_array(self::DOC_EXPIRED, $statuses, true)) {
            return self::DOC_EXPIRED;
        }

        if (in_array(self::DOC_EXPIRING_SOON, $statuses, true)) {
            return self::DOC_EXPIRING_SOON;
        }

        if (in_array(self::DOC_VALID, $statuses, true)) {
            return self::DOC_VALID;
        }

        return self::DOC_MISSING;
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(TransportStaff::class, 'driver_id');
    }

    public function routes(): HasMany
    {
        return $this->hasMany(TransportRoute::class, 'vehicle_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TransportTrip::class, 'vehicle_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
