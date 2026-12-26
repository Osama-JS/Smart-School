<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\TransportStaff;
use App\Models\TransportVehicle;
use App\Services\AutomaticNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CheckTransportDocumentExpiries extends Command
{
    protected $signature = 'transport:check-expiries
                            {--branch= : Specific branch ID to check}
                            {--force : Bypass daily deduplication cache}';

    protected $description = 'Check expiring/expired transport vehicle licenses, insurance, and driver licenses and notify branch admins';

    public function handle(AutomaticNotificationService $notifications): int
    {
        $branchId = $this->option('branch');
        $force = (bool) $this->option('force');

        $branches = Branch::query()
            ->where('is_active', true)
            ->when($branchId !== null && $branchId !== '', fn ($q) => $q->whereKey((int) $branchId))
            ->get();

        $branchesNotified = 0;
        $totalRecipients = 0;

        foreach ($branches as $branch) {
            $cacheKey = "transport_expiry_alert:{$branch->id}:" . now()->toDateString();
            if (!$force && Cache::has($cacheKey)) {
                $this->line("Branch #{$branch->id} skipped (already notified today).");
                continue;
            }

            $expiredVehicles = [];
            $expiringVehicles = [];

            $vehicles = TransportVehicle::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branch->id)
                ->where('status', TransportVehicle::STATUS_ACTIVE)
                ->get();

            foreach ($vehicles as $vehicle) {
                $busLabel = $vehicle->bus_number ?: $vehicle->school_bus_number ?: "#{$vehicle->id}";
                $plate = $vehicle->plate_number ? " ({$vehicle->plate_number})" : '';

                if ($vehicle->license_status === TransportVehicle::DOC_EXPIRED) {
                    $expiredVehicles[] = "حافلة {$busLabel}{$plate} — الترخيص منتهي";
                } elseif ($vehicle->license_status === TransportVehicle::DOC_EXPIRING_SOON) {
                    $expiringVehicles[] = "حافلة {$busLabel}{$plate} — الترخيص ينتهي {$vehicle->license_expiry_date?->toDateString()}";
                }

                if ($vehicle->insurance_status === TransportVehicle::DOC_EXPIRED) {
                    $expiredVehicles[] = "حافلة {$busLabel}{$plate} — التأمين منتهي";
                } elseif ($vehicle->insurance_status === TransportVehicle::DOC_EXPIRING_SOON) {
                    $expiringVehicles[] = "حافلة {$busLabel}{$plate} — التأمين ينتهي {$vehicle->insurance_expiry_date?->toDateString()}";
                }
            }

            $expiredDrivers = [];
            $expiringDrivers = [];

            $drivers = TransportStaff::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branch->id)
                ->where('role_type', TransportStaff::ROLE_DRIVER)
                ->where('is_active', true)
                ->with('employee.user:id,name')
                ->get();

            foreach ($drivers as $driver) {
                $driverName = $driver->employee?->user?->name ?? "سائق #{$driver->id}";
                if ($driver->license_status === TransportStaff::LICENSE_EXPIRED) {
                    $expiredDrivers[] = "{$driverName} — رخصة القيادة منتهية ({$driver->license_expiry_date?->toDateString()})";
                } elseif ($driver->license_status === TransportStaff::LICENSE_EXPIRING_SOON) {
                    $expiringDrivers[] = "{$driverName} — رخصة القيادة تنتهي {$driver->license_expiry_date?->toDateString()}";
                }
            }

            if (empty($expiredVehicles) && empty($expiringVehicles) && empty($expiredDrivers) && empty($expiringDrivers)) {
                continue;
            }

            $notified = $notifications->notifyTransportDocumentExpiry((int) $branch->id, [
                'expired_vehicles' => $expiredVehicles,
                'expiring_vehicles' => $expiringVehicles,
                'expired_drivers' => $expiredDrivers,
                'expiring_drivers' => $expiringDrivers,
            ]);

            if ($notified > 0) {
                Cache::put($cacheKey, true, now()->endOfDay());
                $branchesNotified++;
                $totalRecipients += $notified;
            }
        }

        $this->info("Transport expiry check complete: {$branchesNotified} branch(es) notified, {$totalRecipients} recipient(s).");

        return self::SUCCESS;
    }
}
