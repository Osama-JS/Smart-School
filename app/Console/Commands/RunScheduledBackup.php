<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunScheduledBackup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backups:run {--force : تشغيل النسخ الاحتياطي حتى لو كانت الجدولة التلقائية معطّلة}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'إنشاء نسخة احتياطية مجدولة لقاعدة البيانات مع الضغط والتشفير الاختياري والرفع السحابي وتنظيف النسخ القديمة';

    public function handle(DatabaseBackupService $backupService, NotificationService $notificationService): int
    {
        $settings = $backupService->getBackupSettings();

        if (!$this->option('force') && !$settings['backup_auto_enabled']) {
            $this->info('النسخ الاحتياطي التلقائي معطّل في الإعدادات. استخدم --force للتشغيل اليدوي.');
            return self::SUCCESS;
        }

        try {
            $filename = $backupService->createBackup('backups', 'auto_', [
                'compress' => $settings['backup_compress'],
                'encrypt' => $settings['backup_encrypt'],
            ]);

            $this->info("تم إنشاء النسخة الاحتياطية: {$filename}");

            $offsiteMessage = '';
            if ($settings['backup_offsite_enabled']) {
                $backupService->syncToOffsiteDisk($filename, 'backups', $settings['backup_offsite_disk']);
                $prunedRemote = $backupService->pruneOffsiteBackups(
                    $settings['backup_retention_days'],
                    $settings['backup_min_keep'],
                    $settings['backup_offsite_disk']
                );
                $offsiteMessage = " (رُفعت إلى السحابة {$settings['backup_offsite_disk']}، حُذف {$prunedRemote} قديم سحابياً)";
                $this->info("تمت المزامنة السحابية بنجاح{$offsiteMessage}");
            }

            $pruneResult = $backupService->pruneOldBackups(
                $settings['backup_retention_days'],
                $settings['backup_min_keep'],
                'backups'
            );

            $deletedCount = count($pruneResult['deleted']);
            if ($deletedCount > 0) {
                $this->info("تم تنظيف {$deletedCount} نسخة قديمة (تبقى {$pruneResult['kept']} نسخة).");
            }

            Setting::set('backup_last_run_at', now()->toDateTimeString(), 'string');
            Setting::set('backup_last_status', 'success', 'string');
            Setting::set('backup_last_error', '', 'string');

            Log::info('Scheduled backup completed successfully', [
                'filename' => $filename,
                'compressed' => $settings['backup_compress'],
                'encrypted' => $settings['backup_encrypt'],
                'offsite' => $settings['backup_offsite_enabled'],
                'pruned_count' => $deletedCount,
            ]);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $errorMsg = $e->getMessage();

            try {
                Setting::set('backup_last_run_at', now()->toDateTimeString(), 'string');
                Setting::set('backup_last_status', 'failed', 'string');
                Setting::set('backup_last_error', mb_substr($errorMsg, 0, 1000), 'string');
            } catch (\Throwable $ignored) {
                // Keep handling original failure
            }

            Log::error('Scheduled backup failed', [
                'error' => $errorMsg,
            ]);

            $this->notifySystemAdmins($notificationService, $errorMsg);

            $this->error("فشل النسخ الاحتياطي التلقائي: {$errorMsg}");
            return self::FAILURE;
        }
    }

    private function notifySystemAdmins(NotificationService $notificationService, string $errorMsg): void
    {
        try {
            $admins = User::withoutGlobalScope('branch_isolation')
                ->where('is_active', true)
                ->whereHas('role', fn ($q) => $q->where('name', 'مدير النظام'))
                ->get();

            $title = 'تنبيه: فشل النسخ الاحتياطي التلقائي';
            $message = 'تعذّر تنفيذ مهمة النسخ الاحتياطي المجدولة لقاعدة البيانات. السبب: ' . mb_substr($errorMsg, 0, 400);

            foreach ($admins as $admin) {
                $notificationService->sendComprehensiveNotification(
                    $admin,
                    $title,
                    $message,
                    'warning',
                    true
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to notify system admins about backup failure', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
