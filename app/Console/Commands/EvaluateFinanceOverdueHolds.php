<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Services\AutomaticNotificationService;
use App\Services\Finance\FinancialHoldService;
use Illuminate\Console\Command;

class EvaluateFinanceOverdueHolds extends Command
{
    protected $signature = 'finance:evaluate-overdue-holds';

    protected $description = 'تقييم الأقساط المتأخرة وتحديث الحجب المالي التلقائي للنتائج وإرسال تنبيهات التأخير';

    public function handle(
        FinancialHoldService $holdService,
        AutomaticNotificationService $autoNotify
    ): int {
        $branches = Branch::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->get();

        $totalEvaluated = 0;
        $totalBlocked = 0;
        $totalUnblocked = 0;
        $totalNotified = 0;

        foreach ($branches as $branch) {
            $result = $holdService->evaluateBranchHolds($branch->id);
            $totalEvaluated += $result['evaluated'];
            $totalBlocked += $result['blocked'];
            $totalUnblocked += $result['unblocked'];

            $newlyOverdue = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branch->id)
                ->where('status', StudentInstallment::STATUS_OVERDUE)
                ->where('remaining_amount', '>', 0)
                ->whereNull('overdue_notified_at')
                ->whereHas('invoice', fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED))
                ->get();

            foreach ($newlyOverdue as $installment) {
                $autoNotify->notifyInstallmentOverdue($installment);
                $installment->update(['overdue_notified_at' => now()]);
                $totalNotified++;
            }
        }

        $this->info("تم تقييم {$totalEvaluated} طالباً (حجب: {$totalBlocked}، فك حجب: {$totalUnblocked}، تنبيهات تأخير: {$totalNotified}).");

        return self::SUCCESS;
    }
}
