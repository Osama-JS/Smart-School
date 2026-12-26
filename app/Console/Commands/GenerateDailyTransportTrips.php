<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\TransportTrip;
use App\Services\Transport\TransportTripService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateDailyTransportTrips extends Command
{
    protected $signature = 'transport:generate-daily-trips
                            {--date= : Trip date in YYYY-MM-DD format (defaults to today)}
                            {--branch= : Specific branch ID}
                            {--period= : Specific period (morning or evening)}
                            {--force : Bypass working-days and academic-year date range checks}';

    protected $description = 'Automatically generate daily morning/evening transport trips for active routes on working days';

    /**
     * @var array<string, string[]>
     */
    private const DAY_ALIASES = [
        'Sunday' => ['sunday', 'الأحد', 'الاحد'],
        'Monday' => ['monday', 'الإثنين', 'الاثنين'],
        'Tuesday' => ['tuesday', 'الثلاثاء'],
        'Wednesday' => ['wednesday', 'الأربعاء', 'الاربعاء'],
        'Thursday' => ['thursday', 'الخميس'],
        'Friday' => ['friday', 'الجمعة'],
        'Saturday' => ['saturday', 'السبت'],
    ];

    public function handle(TransportTripService $tripService): int
    {
        $period = $this->option('period');
        if ($period !== null && $period !== '') {
            $period = strtolower(trim((string) $period));
            if (!in_array($period, [TransportTrip::PERIOD_MORNING, TransportTrip::PERIOD_EVENING], true)) {
                $this->error("Invalid --period value '{$period}'. Allowed values: morning, evening.");
                return self::FAILURE;
            }
        } else {
            $period = null;
        }

        $dateOption = $this->option('date');
        try {
            $date = $dateOption ? Carbon::parse((string) $dateOption)->startOfDay() : now()->startOfDay();
        } catch (\Throwable $e) {
            $this->error("Invalid --date value '{$dateOption}'.");
            return self::FAILURE;
        }

        $dateStr = $date->toDateString();
        $englishDay = $date->format('l');
        $force = (bool) $this->option('force');
        $branchId = $this->option('branch');

        $branches = Branch::query()
            ->where('is_active', true)
            ->when($branchId !== null && $branchId !== '', fn ($q) => $q->whereKey((int) $branchId))
            ->get();

        $branchesProcessed = 0;
        $branchesSkipped = 0;
        $totalTrips = 0;

        foreach ($branches as $branch) {
            try {
                $year = AcademicYear::currentForBranch($branch->id);
                if (!$year) {
                    $this->line("Branch #{$branch->id} skipped (no active academic year).");
                    $branchesSkipped++;
                    continue;
                }

                if (!$force) {
                    if ($year->start_date && $date->lt($year->start_date->copy()->startOfDay())) {
                        $this->line("Branch #{$branch->id} skipped ({$dateStr} is before academic year start).");
                        $branchesSkipped++;
                        continue;
                    }

                    if ($year->end_date && $date->gt($year->end_date->copy()->startOfDay())) {
                        $this->line("Branch #{$branch->id} skipped ({$dateStr} is after academic year end).");
                        $branchesSkipped++;
                        continue;
                    }

                    if (!$this->isWorkingDay($englishDay, $year->working_days)) {
                        $this->line("Branch #{$branch->id} skipped ({$englishDay} is not a working day).");
                        $branchesSkipped++;
                        continue;
                    }
                }

                $trips = $tripService->generateDailyTrips(
                    (int) $branch->id,
                    (int) $year->id,
                    $dateStr,
                    $period,
                    null
                );

                $count = $trips->count();
                $totalTrips += $count;
                $branchesProcessed++;
                $this->line("Branch #{$branch->id}: generated/synced {$count} trip(s) for {$dateStr}.");
            } catch (\Throwable $e) {
                Log::error('GenerateDailyTransportTrips failed for branch', [
                    'branch_id' => $branch->id,
                    'date' => $dateStr,
                    'error' => $e->getMessage(),
                ]);
                $this->error("Branch #{$branch->id} failed: {$e->getMessage()}");
                $branchesSkipped++;
            }
        }

        $this->info("Daily transport trips complete for {$dateStr}: {$branchesProcessed} branch(es) processed, {$branchesSkipped} skipped, {$totalTrips} trip(s) generated/synced.");

        return self::SUCCESS;
    }

    private function isWorkingDay(string $englishDay, ?array $workingDays): bool
    {
        $days = !empty($workingDays)
            ? $workingDays
            : ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

        $aliases = self::DAY_ALIASES[$englishDay] ?? [strtolower($englishDay)];

        foreach ($days as $day) {
            if (!is_string($day)) {
                continue;
            }
            $normalized = mb_strtolower(trim($day));
            if (in_array($normalized, $aliases, true)) {
                return true;
            }
        }

        return false;
    }
}
