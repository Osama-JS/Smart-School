<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PruneSystemLogs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'logs:prune {--dry-run : عرض عدد السجلات التي سيتم حذفها بدون تنفيذ الحذف}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'أرشفة وتنظيف سجلات النظام القديمة (activity_logs, user_login_logs, sync_logs, slow_queries) بدفعات آمنة';

    /**
     * Return current log retention settings with safe defaults.
     *
     * @return array{
     *     log_retention_activity_days: int,
     *     log_retention_login_days: int,
     *     log_retention_sync_days: int,
     *     log_retention_slow_query_days: int,
     *     log_archive_before_prune: bool,
     *     log_last_pruned_at: ?string,
     *     log_last_pruned_summary: ?array,
     * }
     */
    public static function getRetentionSettings(): array
    {
        try {
            $activityDays = (int) Setting::get('log_retention_activity_days', 180);
            $loginDays = (int) Setting::get('log_retention_login_days', 180);
            $syncDays = (int) Setting::get('log_retention_sync_days', 60);
            $slowQueryDays = (int) Setting::get('log_retention_slow_query_days', 30);
            $archiveBefore = (bool) Setting::get('log_archive_before_prune', true);
            $lastPrunedAt = Setting::get('log_last_pruned_at', null);
            $rawSummary = Setting::get('log_last_pruned_summary', null);
        } catch (\Throwable $e) {
            $activityDays = 180;
            $loginDays = 180;
            $syncDays = 60;
            $slowQueryDays = 30;
            $archiveBefore = true;
            $lastPrunedAt = null;
            $rawSummary = null;
        }

        $decodedSummary = null;
        if (is_string($rawSummary) && $rawSummary !== '') {
            $parsed = json_decode($rawSummary, true);
            $decodedSummary = is_array($parsed) ? $parsed : null;
        }

        return [
            'log_retention_activity_days' => max(7, min(3650, $activityDays)),
            'log_retention_login_days' => max(7, min(3650, $loginDays)),
            'log_retention_sync_days' => max(7, min(3650, $syncDays)),
            'log_retention_slow_query_days' => max(7, min(3650, $slowQueryDays)),
            'log_archive_before_prune' => $archiveBefore,
            'log_last_pruned_at' => $lastPrunedAt ?: null,
            'log_last_pruned_summary' => $decodedSummary,
        ];
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $settings = self::getRetentionSettings();

        $targets = [
            'activity_logs' => $settings['log_retention_activity_days'],
            'user_login_logs' => $settings['log_retention_login_days'],
            'sync_logs' => $settings['log_retention_sync_days'],
            'slow_queries' => $settings['log_retention_slow_query_days'],
        ];

        $summary = [
            'dry_run' => $dryRun,
            'archive_file' => null,
            'tables' => [],
        ];

        foreach ($targets as $table => $days) {
            if (!Schema::hasTable($table)) {
                $summary['tables'][$table] = 0;
                continue;
            }

            $cutoff = now()->subDays($days);

            if ($dryRun) {
                $count = DB::table($table)->where('created_at', '<', $cutoff)->count();
                $summary['tables'][$table] = $count;
                $this->line("[dry-run] {$table}: سيتم حذف {$count} سجل أقدم من {$days} يوماً.");
                continue;
            }

            if ($table === 'activity_logs' && $settings['log_archive_before_prune']) {
                $archiveFile = $this->archiveActivityLogs($cutoff);
                if ($archiveFile !== null) {
                    $summary['archive_file'] = $archiveFile;
                    $this->info("تمت أرشفة سجلات activity_logs القديمة في: {$archiveFile}");
                }
            }

            // Use DB query builder directly (never Eloquent delete) to bypass BelongsToBranch & LogsActivity hooks
            $deletedTotal = 0;
            do {
                $ids = DB::table($table)
                    ->where('created_at', '<', $cutoff)
                    ->orderBy('id')
                    ->limit(1000)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    break;
                }

                $deletedTotal += DB::table($table)->whereIn('id', $ids->all())->delete();
            } while ($ids->count() === 1000);

            $summary['tables'][$table] = $deletedTotal;
            $this->info("{$table}: تم حذف {$deletedTotal} سجل أقدم من {$days} يوماً.");
        }

        if (!$dryRun) {
            Setting::set('log_last_pruned_at', now()->toDateTimeString(), 'string');
            Setting::set('log_last_pruned_summary', json_encode($summary, JSON_UNESCAPED_UNICODE), 'string');

            Log::info('System logs pruned', $summary);
        }

        return self::SUCCESS;
    }

    /**
     * Stream old activity_logs rows into a compressed NDJSON archive (.jsonl.gz).
     */
    private function archiveActivityLogs(\DateTimeInterface $cutoff): ?string
    {
        $hasRows = DB::table('activity_logs')->where('created_at', '<', $cutoff)->exists();
        if (!$hasRows) {
            return null;
        }

        $archiveDir = storage_path('app/archives/logs');
        if (!File::exists($archiveDir)) {
            File::makeDirectory($archiveDir, 0755, true);
        }

        $filename = 'activity_logs_archive_' . date('Y-m-d_H-i-s') . '.jsonl.gz';
        $fullPath = $archiveDir . '/' . $filename;

        if (!function_exists('gzopen')) {
            Log::warning('Cannot archive activity_logs: zlib extension is not enabled.');
            return null;
        }

        $gz = @gzopen($fullPath, 'wb9');
        if ($gz === false) {
            throw new \RuntimeException('تعذر إنشاء ملف أرشيف سجل الأنشطة.');
        }

        try {
            $written = 0;
            DB::table('activity_logs')
                ->where('created_at', '<', $cutoff)
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($gz, &$written) {
                    foreach ($rows as $row) {
                        $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
                        gzwrite($gz, $line);
                        $written++;
                    }
                });
        } finally {
            gzclose($gz);
        }

        if ($written === 0) {
            File::delete($fullPath);
            return null;
        }

        return $filename;
    }
}
