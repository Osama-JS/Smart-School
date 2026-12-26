<?php

namespace App\Console\Commands;

use App\Jobs\Notifications\DispatchCampaignJob;
use App\Models\NotificationApprovalRuleStep;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Services\NotificationService;
use App\Services\Notifications\ApprovalRuleEngine;
use App\Services\Notifications\CampaignWorkflowService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EscalateOverdueApprovals extends Command
{
    protected $signature = 'notifications:escalate-overdue';

    protected $description = 'Process overdue notification approval steps according to SLA timeout rules';

    public function handle(
        ApprovalRuleEngine $ruleEngine,
        NotificationService $notificationService,
        CampaignWorkflowService $workflowService
    ): int {
        $overdueSteps = NotificationApprovalStep::overdue()
            ->whereNull('escalated_at')
            ->with(['campaign.approvalRule.steps', 'campaign.creator'])
            ->get();

        $processed = 0;

        foreach ($overdueSteps as $step) {
            $campaign = $step->campaign;
            if (!$campaign || $campaign->status !== NotificationCampaign::STATUS_PENDING_APPROVAL) {
                continue;
            }

            $ruleStep = $campaign->approvalRule?->steps->firstWhere('step_order', $step->step_order);
            $timeoutAction = $ruleStep?->timeout_action ?? NotificationApprovalRuleStep::TIMEOUT_ESCALATE;

            DB::transaction(function () use ($step, $campaign, $ruleStep, $timeoutAction, $ruleEngine, $notificationService, $workflowService, &$processed) {
                /** @var NotificationApprovalStep|null $lockedStep */
                $lockedStep = NotificationApprovalStep::whereKey($step->id)->lockForUpdate()->first();
                /** @var NotificationCampaign|null $lockedCampaign */
                $lockedCampaign = NotificationCampaign::whereKey($campaign->id)->lockForUpdate()->first();

                if (
                    !$lockedStep ||
                    !$lockedCampaign ||
                    $lockedStep->status !== NotificationApprovalStep::STATUS_PENDING ||
                    $lockedStep->escalated_at !== null ||
                    $lockedCampaign->status !== NotificationCampaign::STATUS_PENDING_APPROVAL
                ) {
                    return;
                }

                $now = now();

                if ($timeoutAction === NotificationApprovalRuleStep::TIMEOUT_ESCALATE) {
                    $lockedStep->update([
                        'status' => NotificationApprovalStep::STATUS_ESCALATED,
                        'escalated_at' => $now,
                        'comment' => 'تم التصعيد تلقائياً لتجاوز مهلة الاعتماد (SLA)',
                    ]);

                    $escalateType = $ruleStep?->escalate_to_type ?: NotificationApprovalRuleStep::TYPE_ROLE;
                    $escalateValue = $ruleStep?->escalate_to_value ?: 'رئيس مجلس الإدارة';
                    $slaHours = (int) ($ruleStep?->sla_hours ?: 24);

                    $replacement = NotificationApprovalStep::create([
                        'campaign_id' => $lockedCampaign->id,
                        'step_order' => $lockedStep->step_order,
                        'title' => '[مصعّد] ' . ($lockedStep->title ?: "المرحلة {$lockedStep->step_order}"),
                        'approver_type' => $escalateType,
                        'approver_value' => $escalateValue,
                        'decision_mode' => $lockedStep->decision_mode,
                        'status' => NotificationApprovalStep::STATUS_PENDING,
                        'due_at' => $now->copy()->addHours($slaHours),
                        'escalated_at' => $now,
                    ]);

                    $workflowService->logAudit(
                        $lockedCampaign,
                        null,
                        NotificationAuditLog::ACTION_ESCALATED,
                        NotificationCampaign::STATUS_PENDING_APPROVAL,
                        NotificationCampaign::STATUS_PENDING_APPROVAL,
                        [
                            'step_order' => $lockedStep->step_order,
                            'escalated_to_type' => $escalateType,
                            'escalated_to_value' => $escalateValue,
                        ]
                    );

                    $this->notifyApproversSafe(
                        $ruleEngine,
                        $notificationService,
                        $replacement,
                        $lockedCampaign,
                        'طلب اعتماد إشعار مصعّد',
                        "تم تصعيد طلب اعتماد الإشعار \"{$lockedCampaign->title}\" إليك لتجاوز المهلة المحددة."
                    );

                    $processed++;
                    return;
                }

                if ($timeoutAction === NotificationApprovalRuleStep::TIMEOUT_AUTO_APPROVE) {
                    $lockedStep->update([
                        'status' => NotificationApprovalStep::STATUS_APPROVED,
                        'comment' => 'اعتماد تلقائي بعد انتهاء مهلة SLA',
                        'decided_at' => $now,
                        'escalated_at' => $now,
                    ]);

                    $nextStep = NotificationApprovalStep::where('campaign_id', $lockedCampaign->id)
                        ->where('step_order', '>', $lockedStep->step_order)
                        ->where('status', NotificationApprovalStep::STATUS_WAITING)
                        ->orderBy('step_order')
                        ->first();

                    if ($nextStep) {
                        $nextSla = $lockedCampaign->approvalRule?->steps()
                            ->where('step_order', $nextStep->step_order)
                            ->value('sla_hours');

                        $nextStep->update([
                            'status' => NotificationApprovalStep::STATUS_PENDING,
                            'due_at' => $nextSla ? $now->copy()->addHours((int) $nextSla) : null,
                        ]);

                        $lockedCampaign->current_step = $nextStep->step_order;
                        $lockedCampaign->save();

                        $workflowService->logAudit(
                            $lockedCampaign,
                            null,
                            NotificationAuditLog::ACTION_AUTO_APPROVED,
                            NotificationCampaign::STATUS_PENDING_APPROVAL,
                            NotificationCampaign::STATUS_PENDING_APPROVAL,
                            ['step_order' => $lockedStep->step_order, 'next_step_order' => $nextStep->step_order]
                        );

                        $this->notifyApproversSafe(
                            $ruleEngine,
                            $notificationService,
                            $nextStep,
                            $lockedCampaign,
                            'طلب اعتماد إشعار جديد',
                            "يوجد إشعار بعنوان \"{$lockedCampaign->title}\" بانتظار اعتمادك."
                        );
                    } else {
                        $targetStatus = ($lockedCampaign->scheduled_at && $lockedCampaign->scheduled_at->isFuture())
                            ? NotificationCampaign::STATUS_SCHEDULED
                            : NotificationCampaign::STATUS_APPROVED;

                        $lockedCampaign->approved_at = $now;
                        $lockedCampaign->current_step = null;
                        $lockedCampaign->status = $targetStatus;
                        $lockedCampaign->save();

                        $workflowService->logAudit(
                            $lockedCampaign,
                            null,
                            NotificationAuditLog::ACTION_AUTO_APPROVED,
                            NotificationCampaign::STATUS_PENDING_APPROVAL,
                            $targetStatus,
                            ['step_order' => $lockedStep->step_order]
                        );

                        if ($targetStatus === NotificationCampaign::STATUS_APPROVED) {
                            $campaignId = (int) $lockedCampaign->id;
                            DB::afterCommit(function () use ($campaignId) {
                                DispatchCampaignJob::dispatch($campaignId);
                            });
                        }
                    }

                    $processed++;
                    return;
                }

                if ($timeoutAction === NotificationApprovalRuleStep::TIMEOUT_AUTO_REJECT) {
                    $lockedStep->update([
                        'status' => NotificationApprovalStep::STATUS_REJECTED,
                        'comment' => 'رفض تلقائي بعد انتهاء مهلة SLA',
                        'decided_at' => $now,
                        'escalated_at' => $now,
                    ]);

                    NotificationApprovalStep::where('campaign_id', $lockedCampaign->id)
                        ->where('status', NotificationApprovalStep::STATUS_WAITING)
                        ->update(['status' => NotificationApprovalStep::STATUS_SKIPPED]);

                    $lockedCampaign->status = NotificationCampaign::STATUS_REJECTED;
                    $lockedCampaign->current_step = null;
                    $lockedCampaign->save();

                    $workflowService->logAudit(
                        $lockedCampaign,
                        null,
                        NotificationAuditLog::ACTION_REJECTED,
                        NotificationCampaign::STATUS_PENDING_APPROVAL,
                        NotificationCampaign::STATUS_REJECTED,
                        ['reason' => 'انتهاء مهلة الاعتماد (SLA)', 'step_order' => $lockedStep->step_order]
                    );

                    try {
                        $notificationService->sendInternalNotification(
                            (int) $lockedCampaign->created_by,
                            'رفض تلقائي للإشعار',
                            "تم رفض الإشعار \"{$lockedCampaign->title}\" تلقائياً لتجاوز مهلة الاعتماد.",
                            'warning',
                            null
                        );
                    } catch (\Throwable $e) {
                        Log::warning('EscalateOverdueApprovals auto_reject notify failed: ' . $e->getMessage());
                    }

                    $processed++;
                    return;
                }

                // 'none': تذكير المعتمدين دون تغيير الحالة
                $lockedStep->update(['escalated_at' => $now]);

                $this->notifyApproversSafe(
                    $ruleEngine,
                    $notificationService,
                    $lockedStep,
                    $lockedCampaign,
                    'تذكير باعتماد إشعار متأخر',
                    "الإشعار \"{$lockedCampaign->title}\" تجاوز المهلة المحددة وبانتظار قرارك."
                );

                $processed++;
            });
        }

        $this->info("Processed {$processed} overdue approval step(s).");

        return self::SUCCESS;
    }

    private function notifyApproversSafe(
        ApprovalRuleEngine $ruleEngine,
        NotificationService $notificationService,
        NotificationApprovalStep $step,
        NotificationCampaign $campaign,
        string $title,
        string $body
    ): void {
        try {
            foreach ($ruleEngine->resolveEligibleApprovers($step, $campaign) as $approver) {
                $notificationService->sendInternalNotification(
                    (int) $approver->id,
                    $title,
                    $body,
                    'important',
                    $campaign->created_by
                );

                if (!empty($approver->allFcmTokens())) {
                    $notificationService->sendFirebaseNotification(
                        $approver,
                        $title,
                        $body,
                        [
                            'type' => 'important',
                            'event' => 'notification_approval_escalated',
                            'campaign_id' => $campaign->id,
                            'step_id' => $step->id,
                        ]
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::warning('EscalateOverdueApprovals::notifyApproversSafe failed: ' . $e->getMessage());
        }
    }
}
