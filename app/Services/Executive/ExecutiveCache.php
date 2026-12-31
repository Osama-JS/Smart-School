<?php

namespace App\Services\Executive;

use Illuminate\Support\Facades\Cache;

class ExecutiveCache
{
    public const BRANCHES_KEY = 'executive.chairman_branches';
    public const ACADEMIC_VERSION_KEY = 'executive.academic_comparison.version';
    public const DASHBOARD_PERIODS = ['today', 'week', 'month', 'year'];
    public const DASHBOARD_TTL_SECONDS = 300;
    public const BRANCHES_TTL_SECONDS = 600;

    public static function dashboardKey(string $period): string
    {
        return "executive.dashboard.metrics.{$period}";
    }

    public static function academicComparisonKey(string $year, string $term): string
    {
        $version = 1;
        try {
            $version = (int) Cache::get(self::ACADEMIC_VERSION_KEY, 1);
        } catch (\Throwable) {
            $version = 1;
        }

        return "executive.academic_comparison.v{$version}." . md5("{$year}|{$term}");
    }

    public static function forgetDashboard(): void
    {
        try {
            foreach (self::DASHBOARD_PERIODS as $period) {
                Cache::forget(self::dashboardKey($period));
            }
        } catch (\Throwable) {
            // Non-blocking when cache store is unavailable during CLI/migrations
        }
    }

    public static function forgetAcademicComparison(): void
    {
        try {
            $next = ((int) Cache::get(self::ACADEMIC_VERSION_KEY, 1)) + 1;
            Cache::forever(self::ACADEMIC_VERSION_KEY, $next);
        } catch (\Throwable) {
            // Non-blocking when cache store is unavailable during CLI/migrations
        }
    }

    public static function forgetBranches(): void
    {
        try {
            Cache::forget(self::BRANCHES_KEY);
        } catch (\Throwable) {
            // Non-blocking when cache store is unavailable during CLI/migrations
        }
        self::forgetDashboard();
    }

    public static function forgetAll(): void
    {
        self::forgetDashboard();
        self::forgetAcademicComparison();
    }
}
