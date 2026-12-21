<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Services\AutomaticNotificationService;
use App\Services\Finance\FinanceSettingsService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendFinanceInstallmentReminders extends Command
{
    protected $signature = 'finance:send-installment-reminders';

    protected $description = 'إرسال تذكيرات تلقائية لأولياء الأمور قبل مواعيد استحقاق الأقساط الدراسية';

    public function handle(
        FinanceSettingsService $settingsService,
        AutomaticNotificationService $autoNotify
    ): int {
        $branches = Branch::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->get();

        $totalSent = 0;

        foreach ($branches as $branch) {
            $setting = $settingsService->getForBranch($branch->id);
            $daysList = is_array($setting->reminder_days_before) ? $setting->reminder_days_before : [7, 3];

            foreach ($daysList as $days) {
                $days = (int) $days;
                if ($days < 0) {
                    continue;
                }

                $targetDate = Carbon::today()->addDays($days)->toDateString();

                $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branch->id)
                    ->whereIn('status', [StudentInstallment::STATUS_PENDING, StudentInstallment::STATUS_PARTIAL])
                    ->where('remaining_amount', '>', 0)
                    ->whereDate('due_date', $targetDate)
                    ->where(function ($q) {
                        $q->whereNull('last_reminder_sent_at')
                            ->orWhereDate('last_reminder_sent_at', '<', Carbon::today()->toDateString());
                    })
                    ->whereHas('invoice', fn ($q) => $q->withoutGlobalScope('branch_isolation')
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED))
                    ->get();

                foreach ($installments as $installment) {
                    $autoNotify->notifyInstallmentReminder($installment, $days);
                    $installment->update(['last_reminder_sent_at' => now()]);
                    $totalSent++;
                }
            }
        }

        $this->info("تم إرسال {$totalSent} تذكير استحقاق أقساط بنجاح.");

        return self::SUCCESS;
    }
}
