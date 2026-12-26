<?php

namespace App\Services\Notifications;

use App\Jobs\Notifications\DispatchCampaignJob;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\NotificationPermissions as NP;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CampaignWorkflowService
{
    public function __construct(
        private AudienceResolver $audienceResolver,
        private SenderPolicyGuard $policyGuard,
        private ApprovalRuleEngine $ruleEngine,
        private NotificationService $notificationService
    ) {
    }

    public function createDraft(User $creator, array $data): NotificationCampaign
    {
        $source = (string) ($data['source'] ?? NotificationCampaign::SOURCE_MANUAL);
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : ($creator->branch_id !== null ? (int) $creator->branch_id : null);
        $targetType = (string) ($data['target_type'] ?? 'all');
        $targetRole = $data['target_role'] ?? null;
        $targetPayload = is_array($data['target_payload'] ?? null) ? $data['target_payload'] : [];

        if ($source === NotificationCampaign::SOURCE_MANUAL) {
            $estimatedRecipients = $this->audienceResolver->count(
                $creator,
                $targetType,
                $targetPayload,
                $targetRole,
                null,
                $branchId
            );
            $this->policyGuard->assertAllowed($creator, $data, $estimatedRecipients);
        } else {
            $estimatedRecipients = count((array) ($targetPayload['user_ids'] ?? []));
        }

        return DB::transaction(function () use ($creator, $data, $source, $branchId, $targetType, $targetRole, $targetPayload, $estimatedRecipients) {
            $campaign = new NotificationCampaign([
                'branch_id' => $branchId,
                'created_by' => $creator->id,
                'source' => $source,
                'auto_type_key' => $data['auto_type_key'] ?? null,
                'template_id' => $data['template_id'] ?? null,
                'title' => (string) $data['title'],
                'message' => (string) $data['message'],
                'type' => (string) ($data['type'] ?? 'general'),
                'target_type' => $targetType,
                'target_role' => $targetRole,
                'target_payload' => $targetPayload,
                'channels' => is_array($data['channels'] ?? null) ? $data['channels'] : ['in_app' => true],
                'status' => NotificationCampaign::STATUS_DRAFT,
                'estimated_recipients' => $estimatedRecipients,
                'is_emergency' => !empty($data['is_emergency']),
                'emergency_reason' => $data['emergency_reason'] ?? null,
                'scheduled_at' => !empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null,
            ]);

            $campaign->content_hash = $campaign->computeContentHash();
            $campaign->save();

            $this->logAudit(
                $campaign,
                $creator,
                NotificationAuditLog::ACTION_CREATED,
                null,
                NotificationCampaign::STATUS_DRAFT,
                ['estimated_recipients' => $estimatedRecipients]
            );

            return $campaign;
        });
    }

    public function updateCampaign(NotificationCampaign $campaign, User $editor, array $data): NotificationCampaign
    {
        return DB::transaction(function () use ($campaign, $editor, $data) {
            /** @var NotificationCampaign $locked */
            $locked = NotificationCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            $isCreator = (int) $editor->id === (int) $locked->created_by;
            $editableByCreator = $isCreator && in_array($locked->status, [
                NotificationCampaign::STATUS_DRAFT,
                NotificationCampaign::STATUS_RETURNED,
                NotificationCampaign::STATUS_PENDING_APPROVAL,
            ], true);

            $currentStep = null;
            $isActiveApprover = false;
            if (!$isCreator && $locked->status === NotificationCampaign::STATUS_PENDING_APPROVAL) {
                $currentStep = $locked->approvalSteps()
                    ->where('step_order', $locked->current_step)
                    ->where('status', NotificationApprovalStep::STATUS_PENDING)
                    ->first();

                if ($currentStep) {
                    $check = $this->ruleEngine->canUserActOnStep($editor, $currentStep, $locked);
                    $isActiveApprover = $check['allowed'];
                }
            }

            if (!$editableByCreator && !$isActiveApprover) {
                throw new AuthorizationException('غير مصرح لك بتعديل هذا الإشعار في حالته الحالية.');
            }

            $fields = ['title', 'message', 'type', 'target_type', 'target_role', 'target_payload', 'channels', 'scheduled_at'];
            $before = [];
            foreach ($fields as $f) {
                $before[$f] = $f === 'scheduled_at' ? $locked->scheduled_at?->toIso8601String() : $locked->{$f};
            }

            $oldHash = $locked->content_hash ?? $locked->computeContentHash();
            $fromStatus = $locked->status;

            if (array_key_exists('title', $data)) {
                $locked->title = (string) $data['title'];
            }
            if (array_key_exists('message', $data)) {
                $locked->message = (string) $data['message'];
            }
            if (array_key_exists('type', $data)) {
                $locked->type = (string) $data['type'];
            }
            if (array_key_exists('target_type', $data)) {
                $locked->target_type = (string) $data['target_type'];
            }
            if (array_key_exists('target_role', $data)) {
                $locked->target_role = $data['target_role'];
            }
            if (array_key_exists('target_payload', $data)) {
                $locked->target_payload = is_array($data['target_payload']) ? $data['target_payload'] : [];
            }
            if (array_key_exists('channels', $data)) {
                $locked->channels = is_array($data['channels']) ? $data['channels'] : $locked->channels;
            }
            if (array_key_exists('scheduled_at', $data)) {
                $locked->scheduled_at = !empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null;
            }

            $creator = $locked->creator()->first() ?? $editor;
            if ($locked->source === NotificationCampaign::SOURCE_MANUAL) {
                $estimatedRecipients = $this->audienceResolver->count(
                    $creator,
                    $locked->target_type,
                    $locked->target_payload ?? [],
                    $locked->target_role,
                    null,
                    $locked->branch_id !== null ? (int) $locked->branch_id : null
                );

                if ($isCreator) {
                    $this->policyGuard->assertAllowed($creator, [
                        'type' => $locked->type,
                        'target_type' => $locked->target_type,
                        'target_role' => $locked->target_role,
                        'target_payload' => $locked->target_payload ?? [],
                        'channels' => $locked->channels ?? [],
                        'is_emergency' => $locked->is_emergency,
                        'emergency_reason' => $locked->emergency_reason,
                        'scheduled_at' => $locked->scheduled_at,
                    ], $estimatedRecipients);
                }

                $locked->estimated_recipients = $estimatedRecipients;
            }

            $newHash = $locked->computeContentHash();
            $locked->content_hash = $newHash;

            $after = [];
            foreach ($fields as $f) {
                $after[$f] = $f === 'scheduled_at' ? $locked->scheduled_at?->toIso8601String() : $locked->{$f};
            }

            if ($fromStatus === NotificationCampaign::STATUS_PENDING_APPROVAL && $oldHash !== $newHash) {
                if ($isCreator) {
                    $locked->approvalSteps()
                        ->whereIn('status', [NotificationApprovalStep::STATUS_PENDING, NotificationApprovalStep::STATUS_WAITING])
                        ->update(['status' => NotificationApprovalStep::STATUS_SKIPPED]);

                    $locked->status = NotificationCampaign::STATUS_DRAFT;
                    $locked->current_step = null;
                    $locked->approval_rule_id = null;
                    $locked->save();

                    $this->logAudit(
                        $locked,
                        $editor,
                        NotificationAuditLog::ACTION_APPROVAL_INVALIDATED,
                        $fromStatus,
                        NotificationCampaign::STATUS_DRAFT,
                        ['reason' => 'تم تعديل المحتوى بعد التقديم للاعتماد']
                    );
                } else {
                    $locked->save();

                    $this->logAudit(
                        $locked,
                        $editor,
                        NotificationAuditLog::ACTION_CONTENT_EDITED_BY_APPROVER,
                        $fromStatus,
                        $fromStatus,
                        ['before' => $before, 'after' => $after]
                    );

                    $this->safeInternalNotify(
                        (int) $locked->created_by,
                        'تم تعديل إشعارك من قِبل المعتمِد',
                        "قام {$editor->name} بتعديل محتوى الإشعار \"{$locked->title}\" أثناء مراجعة الاعتماد.",
                        'general',
                        $editor->id,
                        ['event' => 'notification_campaign_edited', 'campaign_id' => $locked->id]
                    );
                }
            } else {
                $locked->save();
                $this->logAudit($locked, $editor, NotificationAuditLog::ACTION_UPDATED, $fromStatus, $locked->status);
            }

            return $locked->fresh();
        });
    }

    public function submit(NotificationCampaign $campaign, User $actor): NotificationCampaign
    {
        return DB::transaction(function () use ($campaign, $actor) {
            /** @var NotificationCampaign $locked */
            $locked = NotificationCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if (!in_array($locked->status, [NotificationCampaign::STATUS_DRAFT, NotificationCampaign::STATUS_RETURNED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'يمكن تقديم المسودات أو الطلبات المعادة للتعديل فقط.',
                ]);
            }

            $fromStatus = $locked->status;
            $policy = null;

            if ($locked->source === NotificationCampaign::SOURCE_MANUAL) {
                $estimatedRecipients = $this->audienceResolver->count(
                    $actor,
                    $locked->target_type,
                    $locked->target_payload ?? [],
                    $locked->target_role,
                    null,
                    $locked->branch_id !== null ? (int) $locked->branch_id : null
                );

                if ($estimatedRecipients === 0) {
                    throw ValidationException::withMessages([
                        'target_payload' => 'لا يوجد مستخدمون نشطون يطابقون معايير الاستهداف.',
                    ]);
                }

                $policy = $this->policyGuard->assertAllowed($actor, [
                    'type' => $locked->type,
                    'target_type' => $locked->target_type,
                    'target_role' => $locked->target_role,
                    'target_payload' => $locked->target_payload ?? [],
                    'channels' => $locked->channels ?? [],
                    'is_emergency' => $locked->is_emergency,
                    'emergency_reason' => $locked->emergency_reason,
                    'scheduled_at' => $locked->scheduled_at,
                ], $estimatedRecipients);

                $locked->estimated_recipients = $estimatedRecipients;
            } elseif ($locked->estimated_recipients === 0) {
                $locked->estimated_recipients = count((array) ($locked->target_payload['user_ids'] ?? []));
            }

            $locked->content_hash = $locked->computeContentHash();
            $locked->submitted_at = now();

            $decision = $this->ruleEngine->evaluate($locked, $actor, $policy);

            if (!$decision['requires_approval']) {
                $targetStatus = ($locked->scheduled_at && $locked->scheduled_at->isFuture())
                    ? NotificationCampaign::STATUS_SCHEDULED
                    : NotificationCampaign::STATUS_APPROVED;

                $locked->approval_rule_id = $decision['matched_rule']?->id;
                $locked->current_step = null;
                $locked->approved_at = now();
                $locked->status = $targetStatus;
                $locked->save();

                $action = $locked->is_emergency
                    ? NotificationAuditLog::ACTION_EMERGENCY_SENT
                    : ($targetStatus === NotificationCampaign::STATUS_SCHEDULED
                        ? NotificationAuditLog::ACTION_SCHEDULED
                        : NotificationAuditLog::ACTION_AUTO_APPROVED);

                $this->logAudit($locked, $actor, $action, $fromStatus, $targetStatus, [
                    'reason' => $decision['reason'],
                    'is_emergency' => $locked->is_emergency,
                ]);

                if ($locked->is_emergency) {
                    $this->notifyBranchManagersForEmergency($locked, $actor);
                }

                $this->scheduleDispatchAfterCommit($locked);

                return $locked->fresh();
            }

            // إنشاء مراحل الاعتماد الجديدة
            $locked->approvalSteps()->update(['status' => NotificationApprovalStep::STATUS_SKIPPED]);
            $locked->approvalSteps()->delete();

            $firstStep = null;
            foreach ($decision['steps'] as $index => $stepDef) {
                $isFirst = $index === 0;
                $slaHours = !empty($stepDef['sla_hours']) ? (int) $stepDef['sla_hours'] : null;

                $step = NotificationApprovalStep::create([
                    'campaign_id' => $locked->id,
                    'step_order' => (int) ($stepDef['step_order'] ?? ($index + 1)),
                    'title' => $stepDef['title'] ?? null,
                    'approver_type' => $stepDef['approver_type'],
                    'approver_value' => $stepDef['approver_value'] ?? null,
                    'decision_mode' => $stepDef['decision_mode'] ?? 'any',
                    'status' => $isFirst ? NotificationApprovalStep::STATUS_PENDING : NotificationApprovalStep::STATUS_WAITING,
                    'due_at' => ($isFirst && $slaHours) ? now()->addHours($slaHours) : null,
                ]);

                if ($isFirst) {
                    $firstStep = $step;
                }
            }

            $locked->approval_rule_id = $decision['matched_rule']?->id;
            $locked->current_step = $firstStep?->step_order ?? 1;
            $locked->status = NotificationCampaign::STATUS_PENDING_APPROVAL;
            $locked->save();

            $this->logAudit($locked, $actor, NotificationAuditLog::ACTION_SUBMITTED, $fromStatus, NotificationCampaign::STATUS_PENDING_APPROVAL, [
                'rule' => $decision['reason'],
                'steps_count' => count($decision['steps']),
            ]);

            if ($firstStep) {
                $this->notifyStepApprovers($firstStep, $locked);
            }

            return $locked->fresh('approvalSteps');
        });
    }

    public function approveStep(NotificationApprovalStep $step, User $approver, ?string $comment = null): NotificationCampaign
    {
        return DB::transaction(function () use ($step, $approver, $comment) {
            /** @var NotificationApprovalStep $lockedStep */
            $lockedStep = NotificationApprovalStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            /** @var NotificationCampaign $campaign */
            $campaign = NotificationCampaign::whereKey($lockedStep->campaign_id)->lockForUpdate()->firstOrFail();

            if ($campaign->status !== NotificationCampaign::STATUS_PENDING_APPROVAL || $lockedStep->status !== NotificationApprovalStep::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'step' => 'هذه المرحلة ليست قيد الانتظار للاعتماد.',
                ]);
            }

            $auth = $this->ruleEngine->canUserActOnStep($approver, $lockedStep, $campaign);
            if (!$auth['allowed']) {
                throw new AuthorizationException($auth['reason'] ?? 'غير مصرح لك باعتماد هذه المرحلة.');
            }

            if ($campaign->content_hash && $campaign->content_hash !== $campaign->computeContentHash()) {
                throw ValidationException::withMessages([
                    'content_hash' => 'تم تعديل محتوى الإشعار بعد تقديمه ويجب إعادة التقديم.',
                ]);
            }

            $lockedStep->update([
                'status' => NotificationApprovalStep::STATUS_APPROVED,
                'decided_by' => $approver->id,
                'on_behalf_of' => $auth['on_behalf_of'],
                'comment' => $comment,
                'decided_at' => now(),
            ]);

            $nextStep = NotificationApprovalStep::where('campaign_id', $campaign->id)
                ->where('step_order', '>', $lockedStep->step_order)
                ->where('status', NotificationApprovalStep::STATUS_WAITING)
                ->orderBy('step_order')
                ->first();

            if ($nextStep) {
                $slaHours = $campaign->approvalRule?->steps()
                    ->where('step_order', $nextStep->step_order)
                    ->value('sla_hours');

                $nextStep->update([
                    'status' => NotificationApprovalStep::STATUS_PENDING,
                    'due_at' => $slaHours ? now()->addHours((int) $slaHours) : null,
                ]);

                $campaign->current_step = $nextStep->step_order;
                $campaign->save();

                $this->logAudit($campaign, $approver, NotificationAuditLog::ACTION_STEP_APPROVED, NotificationCampaign::STATUS_PENDING_APPROVAL, NotificationCampaign::STATUS_PENDING_APPROVAL, [
                    'step_order' => $lockedStep->step_order,
                    'next_step_order' => $nextStep->step_order,
                    'on_behalf_of' => $auth['on_behalf_of'],
                    'executive_override' => $auth['executive_override'],
                    'comment' => $comment,
                ]);

                $this->notifyStepApprovers($nextStep, $campaign);

                return $campaign->fresh('approvalSteps');
            }

            $targetStatus = ($campaign->scheduled_at && $campaign->scheduled_at->isFuture())
                ? NotificationCampaign::STATUS_SCHEDULED
                : NotificationCampaign::STATUS_APPROVED;

            $campaign->approved_at = now();
            $campaign->current_step = null;
            $campaign->status = $targetStatus;
            $campaign->save();

            $this->logAudit($campaign, $approver, NotificationAuditLog::ACTION_APPROVED, NotificationCampaign::STATUS_PENDING_APPROVAL, $targetStatus, [
                'step_order' => $lockedStep->step_order,
                'on_behalf_of' => $auth['on_behalf_of'],
                'executive_override' => $auth['executive_override'],
                'comment' => $comment,
            ]);

            $this->safeInternalNotify(
                (int) $campaign->created_by,
                'تم اعتماد إشعارك',
                "تم الاعتماد النهائي للإشعار \"{$campaign->title}\" من قِبل {$approver->name}.",
                'general',
                $approver->id,
                ['event' => 'notification_campaign_approved', 'campaign_id' => $campaign->id, 'status' => $campaign->status]
            );

            $this->scheduleDispatchAfterCommit($campaign);

            return $campaign->fresh('approvalSteps');
        });
    }

    public function rejectStep(NotificationApprovalStep $step, User $approver, string $reason): NotificationCampaign
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'يجب ذكر سبب الرفض.',
            ]);
        }

        return DB::transaction(function () use ($step, $approver, $reason) {
            /** @var NotificationApprovalStep $lockedStep */
            $lockedStep = NotificationApprovalStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            /** @var NotificationCampaign $campaign */
            $campaign = NotificationCampaign::whereKey($lockedStep->campaign_id)->lockForUpdate()->firstOrFail();

            if ($campaign->status !== NotificationCampaign::STATUS_PENDING_APPROVAL || $lockedStep->status !== NotificationApprovalStep::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'step' => 'هذه المرحلة ليست قيد الانتظار لاتخاذ قرار.',
                ]);
            }

            $auth = $this->ruleEngine->canUserActOnStep($approver, $lockedStep, $campaign);
            if (!$auth['allowed']) {
                throw new AuthorizationException($auth['reason'] ?? 'غير مصرح لك برفض هذه المرحلة.');
            }

            $lockedStep->update([
                'status' => NotificationApprovalStep::STATUS_REJECTED,
                'decided_by' => $approver->id,
                'on_behalf_of' => $auth['on_behalf_of'],
                'comment' => $reason,
                'decided_at' => now(),
            ]);

            NotificationApprovalStep::where('campaign_id', $campaign->id)
                ->where('status', NotificationApprovalStep::STATUS_WAITING)
                ->update(['status' => NotificationApprovalStep::STATUS_SKIPPED]);

            $campaign->status = NotificationCampaign::STATUS_REJECTED;
            $campaign->current_step = null;
            $campaign->save();

            $this->logAudit($campaign, $approver, NotificationAuditLog::ACTION_REJECTED, NotificationCampaign::STATUS_PENDING_APPROVAL, NotificationCampaign::STATUS_REJECTED, [
                'step_order' => $lockedStep->step_order,
                'on_behalf_of' => $auth['on_behalf_of'],
                'reason' => $reason,
            ]);

            $this->safeInternalNotify(
                (int) $campaign->created_by,
                'تم رفض طلب الإشعار',
                "تم رفض الإشعار \"{$campaign->title}\" من قِبل {$approver->name}. السبب: {$reason}",
                'warning',
                $approver->id,
                ['event' => 'notification_campaign_rejected', 'campaign_id' => $campaign->id]
            );

            return $campaign->fresh('approvalSteps');
        });
    }

    public function returnStep(NotificationApprovalStep $step, User $approver, string $comment): NotificationCampaign
    {
        $comment = trim($comment);
        if ($comment === '') {
            throw ValidationException::withMessages([
                'comment' => 'يجب توضيح الملاحظات المطلوب تعديلها عند إعادة الإشعار.',
            ]);
        }

        return DB::transaction(function () use ($step, $approver, $comment) {
            /** @var NotificationApprovalStep $lockedStep */
            $lockedStep = NotificationApprovalStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            /** @var NotificationCampaign $campaign */
            $campaign = NotificationCampaign::whereKey($lockedStep->campaign_id)->lockForUpdate()->firstOrFail();

            if ($campaign->status !== NotificationCampaign::STATUS_PENDING_APPROVAL || $lockedStep->status !== NotificationApprovalStep::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'step' => 'هذه المرحلة ليست قيد الانتظار لاتخاذ قرار.',
                ]);
            }

            $auth = $this->ruleEngine->canUserActOnStep($approver, $lockedStep, $campaign);
            if (!$auth['allowed']) {
                throw new AuthorizationException($auth['reason'] ?? 'غير مصرح لك بإعادة هذا الطلب.');
            }

            $lockedStep->update([
                'status' => NotificationApprovalStep::STATUS_RETURNED,
                'decided_by' => $approver->id,
                'on_behalf_of' => $auth['on_behalf_of'],
                'comment' => $comment,
                'decided_at' => now(),
            ]);

            NotificationApprovalStep::where('campaign_id', $campaign->id)
                ->where('status', NotificationApprovalStep::STATUS_WAITING)
                ->update(['status' => NotificationApprovalStep::STATUS_SKIPPED]);

            $campaign->status = NotificationCampaign::STATUS_RETURNED;
            $campaign->current_step = null;
            $campaign->save();

            $this->logAudit($campaign, $approver, NotificationAuditLog::ACTION_RETURNED, NotificationCampaign::STATUS_PENDING_APPROVAL, NotificationCampaign::STATUS_RETURNED, [
                'step_order' => $lockedStep->step_order,
                'on_behalf_of' => $auth['on_behalf_of'],
                'comment' => $comment,
            ]);

            $this->safeInternalNotify(
                (int) $campaign->created_by,
                'أُعيد الإشعار للتعديل',
                "أعاد {$approver->name} الإشعار \"{$campaign->title}\" للتعديل. الملاحظات: {$comment}",
                'important',
                $approver->id,
                ['event' => 'notification_campaign_returned', 'campaign_id' => $campaign->id]
            );

            return $campaign->fresh('approvalSteps');
        });
    }

    public function cancel(NotificationCampaign $campaign, User $actor, ?string $reason = null): NotificationCampaign
    {
        return DB::transaction(function () use ($campaign, $actor, $reason) {
            /** @var NotificationCampaign $locked */
            $locked = NotificationCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if (!in_array($locked->status, [
                NotificationCampaign::STATUS_DRAFT,
                NotificationCampaign::STATUS_PENDING_APPROVAL,
                NotificationCampaign::STATUS_RETURNED,
                NotificationCampaign::STATUS_SCHEDULED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن إلغاء الإشعار في هذه المرحلة.',
                ]);
            }

            $fromStatus = $locked->status;

            NotificationApprovalStep::where('campaign_id', $locked->id)
                ->whereIn('status', [NotificationApprovalStep::STATUS_PENDING, NotificationApprovalStep::STATUS_WAITING])
                ->update(['status' => NotificationApprovalStep::STATUS_SKIPPED]);

            $locked->status = NotificationCampaign::STATUS_CANCELLED;
            $locked->current_step = null;
            $locked->save();

            $this->logAudit($locked, $actor, NotificationAuditLog::ACTION_CANCELLED, $fromStatus, NotificationCampaign::STATUS_CANCELLED, [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    public function recall(NotificationCampaign $campaign, User $actor, string $reason): NotificationCampaign
    {
        if (!$actor->hasPermission(NP::RECALL)) {
            throw new AuthorizationException('لا تملك صلاحية سحب الإشعارات.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'يجب توضيح سبب سحب الإشعار.',
            ]);
        }

        return DB::transaction(function () use ($campaign, $actor, $reason) {
            /** @var NotificationCampaign $locked */
            $locked = NotificationCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if (!in_array($locked->status, [
                NotificationCampaign::STATUS_SENT,
                NotificationCampaign::STATUS_PARTIALLY_FAILED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن سحب إلا الإشعارات المرسلة.',
                ]);
            }

            $fromStatus = $locked->status;
            $now = now();

            $locked->publishedNotifications()
                ->whereNull('recalled_at')
                ->update(['recalled_at' => $now]);

            $locked->status = NotificationCampaign::STATUS_RECALLED;
            $locked->recalled_at = $now;
            $locked->recalled_by = $actor->id;
            $locked->recall_reason = $reason;
            $locked->save();

            $this->logAudit($locked, $actor, NotificationAuditLog::ACTION_RECALLED, $fromStatus, NotificationCampaign::STATUS_RECALLED, [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    public function logAudit(
        NotificationCampaign $campaign,
        ?User $user,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        array $meta = []
    ): NotificationAuditLog {
        return NotificationAuditLog::create([
            'campaign_id' => $campaign->id,
            'user_id' => $user?->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'meta' => $meta,
            'ip_address' => app()->runningInConsole() ? null : request()?->ip(),
            'created_at' => now(),
        ]);
    }

    private function notifyStepApprovers(NotificationApprovalStep $step, NotificationCampaign $campaign): void
    {
        try {
            $approvers = $this->ruleEngine->resolveEligibleApprovers($step, $campaign);
            $stepLabel = $step->title ?: "المرحلة {$step->step_order}";

            foreach ($approvers as $approver) {
                $this->safeInternalNotify(
                    (int) $approver->id,
                    'طلب اعتماد إشعار جديد',
                    "يوجد إشعار بعنوان \"{$campaign->title}\" بانتظار اعتمادك ({$stepLabel}).",
                    'important',
                    $campaign->created_by,
                    ['event' => 'notification_approval_request', 'campaign_id' => $campaign->id, 'step_id' => $step->id]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('CampaignWorkflowService::notifyStepApprovers failed: ' . $e->getMessage());
        }
    }

    private function notifyBranchManagersForEmergency(NotificationCampaign $campaign, User $sender): void
    {
        try {
            $managers = User::withoutGlobalScope('branch_isolation')
                ->where('is_active', true)
                ->where('id', '!=', $sender->id)
                ->when($campaign->branch_id !== null, fn ($q) => $q->where('branch_id', $campaign->branch_id))
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['مدير الفرع', 'مدير فرع']))
                ->get();

            foreach ($managers as $manager) {
                $this->safeInternalNotify(
                    (int) $manager->id,
                    'تنبيه مراجعة إرسال طارئ',
                    "أرسل {$sender->name} إشعاراً طارئاً بعنوان \"{$campaign->title}\". المبرر: {$campaign->emergency_reason}",
                    'warning',
                    $sender->id,
                    ['event' => 'notification_emergency_review', 'campaign_id' => $campaign->id]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('CampaignWorkflowService::notifyBranchManagersForEmergency failed: ' . $e->getMessage());
        }
    }

    private function safeInternalNotify(int $userId, string $title, string $message, string $type = 'general', ?int $senderId = null, array $pushData = []): void
    {
        try {
            $this->notificationService->sendInternalNotification($userId, $title, $message, $type, $senderId);

            $recipient = User::withoutGlobalScope('branch_isolation')
                ->with('deviceTokens')
                ->select('id', 'name', 'fcm_token')
                ->find($userId);

            if ($recipient && !empty($recipient->allFcmTokens())) {
                $this->notificationService->sendFirebaseNotification(
                    $recipient,
                    $title,
                    $message,
                    array_merge(['type' => $type], $pushData)
                );
            }
        } catch (\Throwable $e) {
            Log::warning('CampaignWorkflowService::safeInternalNotify failed: ' . $e->getMessage());
        }
    }

    private function scheduleDispatchAfterCommit(NotificationCampaign $campaign): void
    {
        if ($campaign->status === NotificationCampaign::STATUS_APPROVED) {
            $campaignId = (int) $campaign->id;
            DB::afterCommit(function () use ($campaignId) {
                DispatchCampaignJob::dispatch($campaignId);
            });
        }
    }
}
