<?php

namespace App\Services\Executive;

use Illuminate\Support\Facades\Cache;

class ExecutiveCache
{
    public const BRANCHES_KEY = 'executive.chairman_branches';
    public const DASHBOARD_PERIODS = ['today', 'week', 'month', 'year'];
    public const DASHBOARD_TTL_SECONDS = 300;
    public const BRANCHES_TTL_SECONDS = 600;

    public static function dashboardKey(string $period): string
    {
        return "executive.dashboard.metrics.{$period}";
    }

    public static function academicComparisonKey(string $year, string $term): string
    {
        return 'executive.academic_comparison.' . md5("{$year}|{$term}");
    }

    public static function forgetDashboard(): void
    {
        foreach (self::DASHBOARD_PERIODS as $period) {
            Cache::forget(self::dashboardKey($period));
        }
    }

    public static function forgetBranches(): void
    {
        Cache::forget(self::BRANCHES_KEY);
        self::forgetDashboard();
    }
}
