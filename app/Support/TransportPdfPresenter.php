<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class TransportPdfPresenter
{
    public static function directionLabel(?string $direction): string
    {
        return match (strtolower(trim((string) $direction))) {
            'round_trip' => 'ذهاب وعودة',
            'pickup_only' => 'ذهاب فقط',
            'dropoff_only' => 'عودة فقط',
            default => $direction ? $direction : '—',
        };
    }

    public static function directionBadge(?string $direction): string
    {
        return match (strtolower(trim((string) $direction))) {
            'round_trip' => 'badge-info',
            'pickup_only' => 'badge-success',
            'dropoff_only' => 'badge-warning',
            default => 'badge-neutral',
        };
    }

    public static function periodLabel(?string $period): string
    {
        return match (strtolower(trim((string) $period))) {
            'morning' => 'صباحي',
            'evening' => 'مسائي',
            default => $period ? $period : '—',
        };
    }

    public static function routeTypeLabel(?string $type): string
    {
        return match (strtolower(trim((string) $type))) {
            'morning' => 'صباحي فقط',
            'evening' => 'مسائي فقط',
            'both' => 'صباحي ومسائي',
            default => $type ? $type : '—',
        };
    }

    public static function attendanceStatusLabel(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'pending' => 'انتظار',
            'boarded' => 'صعد الحافلة',
            'dropped_off' => 'نزل بأمان',
            'absent' => 'غائب',
            default => $status ? $status : '—',
        };
    }

    public static function attendanceStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'dropped_off' => 'badge-success',
            'boarded' => 'badge-info',
            'absent' => 'badge-danger',
            'pending' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function docStatusLabel(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'valid' => 'سارية',
            'expiring_soon' => 'قريبة الانتهاء',
            'expired' => 'منتهية',
            'missing' => 'غير محدد',
            default => $status ? $status : '—',
        };
    }

    public static function docStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'valid' => 'badge-success',
            'expiring_soon' => 'badge-warning',
            'expired' => 'badge-danger',
            'missing' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function vehicleStatusLabel(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'active' => 'نشطة',
            'inactive' => 'متوقفة',
            'maintenance' => 'صيانة',
            default => $status ? $status : '—',
        };
    }

    public static function vehicleStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'active' => 'badge-success',
            'maintenance' => 'badge-warning',
            'inactive' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function subscriptionStatusLabel(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'active' => 'نشط',
            'suspended' => 'معلق',
            'cancelled' => 'ملغي',
            default => $status ? $status : '—',
        };
    }

    public static function subscriptionStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'active' => 'badge-success',
            'suspended' => 'badge-warning',
            'cancelled' => 'badge-danger',
            default => 'badge-neutral',
        };
    }

    public static function dateExpiryClass($date): string
    {
        if (empty($date)) {
            return 'num-muted';
        }

        try {
            $carbon = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        } catch (\Throwable) {
            return '';
        }

        $today = Carbon::today();
        if ($carbon->lt($today)) {
            return 'num-neg bold';
        }
        if ($carbon->lte($today->copy()->addDays(30))) {
            return 'num-warn bold';
        }

        return '';
    }

    public static function money($amount, string $currency = 'ريال'): string
    {
        return number_format((float) ($amount ?? 0), 2) . ($currency !== '' ? ' ' . $currency : '');
    }

    public static function resolveLogoSrc(array $design): ?string
    {
        return FinancePdfPresenter::resolveLogoSrc($design);
    }

    public static function resolveStampSrc(array $design): ?string
    {
        return FinancePdfPresenter::resolveStampSrc($design);
    }
}
