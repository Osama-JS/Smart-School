<?php

namespace App\Services\Notifications;

use App\Jobs\Notifications\SendChannelBatchJob;
use App\Models\Notification;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\NotificationSenderPolicy;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CampaignDeliveryService
{
    public function __construct(
        private AudienceResolver $audienceResolver,
        private NotificationService $notificationService
    ) {
    }

    public function prepareAndDispatch(NotificationCampaign $campaign): void
    {
        $locked = DB::transaction(function () use ($campaign) {
            /** @var NotificationCampaign|null $row */
            $row = NotificationCampaign::whereKey($campaign->id)->lockForUpdate()->first();
            if (!$row || !in_array($row->status, [NotificationCampaign::STATUS_APPROVED, NotificationCampaign::STATUS_SCHEDULED], true)) {
                return null;
            }

            $fromStatus = $row->status;
            $row->status = NotificationCampaign::STATUS_SENDING;
            $row->save();

            NotificationAuditLog::create([
                'campaign_id' => $row->id,
                'user_id' => null,
                'action' => NotificationAuditLog::ACTION_DISPATCHED,
                'from_status' => $fromStatus,
                'to_status' => NotificationCampaign::STATUS_SENDING,
                'meta' => ['channels' => $row->channels],
                'ip_address' => null,
                'created_at' => now(),
            ]);

            return $row;
        });

        if (!$locked) {
            return;
        }

        $effectiveScope = null;
        if ($locked->source === NotificationCampaign::SOURCE_AUTOMATIC) {
            $rawIds = array_values(array_unique(array_filter(array_map('intval', (array) ($locked->target_payload['user_ids'] ?? [])))));
            $userIds = empty($rawIds)
                ? []
                : User::withoutGlobalScope('branch_isolation')
                    ->where('is_active', true)
                    ->whereIn('id', $rawIds)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();
        } else {
            $creator = User::withoutGlobalScope('branch_isolation')->find($locked->created_by);
            if (!$creator) {
                $this->finalizeCampaignStatus($locked->id);
                return;
            }

            $effectiveScope = $this->audienceResolver->determineEffectiveScope($creator);
            $userIds = $this->audienceResolver->resolveUserIds(
                $creator,
                $locked->target_type,
                $locked->target_payload ?? [],
                $locked->target_role,
                null,
                $locked->branch_id !== null ? (int) $locked->branch_id : null
            );
        }

        $locked->update(['estimated_recipients' => count($userIds)]);

        if (empty($userIds)) {
            $this->finalizeCampaignStatus($locked->id);
            return;
        }

        $channels = is_array($locked->channels) ? $locked->channels : [];
        $now = now();

        // 1. قناة الإشعار الداخلي (In-App)
        if (!empty($channels['in_app'])) {
            $this->publishInAppNotifications($locked, $userIds, $effectiveScope);

            $inAppRows = array_map(fn (int $uid) => [
                'campaign_id' => $locked->id,
                'user_id' => $uid,
                'channel' => 'in_app',
                'status' => NotificationDelivery::STATUS_SENT,
                'error' => null,
                'attempts' => 1,
                'sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], $userIds);

            foreach (array_chunk($inAppRows, 500) as $chunk) {
                DB::table('notification_deliveries')->insert($chunk);
            }
        }

        // 2. تجهيز صفوف التسليم للقنوات الخارجية أولاً ثم جدولة الدفعات
        $externalDispatches = [];
        foreach (['firebase', 'email', 'whatsapp', 'sms'] as $channel) {
            if (empty($channels[$channel])) {
                continue;
            }

            $pendingRows = array_map(fn (int $uid) => [
                'campaign_id' => $locked->id,
                'user_id' => $uid,
                'channel' => $channel,
                'status' => NotificationDelivery::STATUS_PENDING,
                'error' => null,
                'attempts' => 0,
                'sent_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $userIds);

            foreach (array_chunk($pendingRows, 500) as $chunk) {
                DB::table('notification_deliveries')->insert($chunk);
            }

            $chunkSize = $channel === 'sms' ? 25 : 100;
            foreach (array_chunk($userIds, $chunkSize) as $batchIds) {
                $externalDispatches[] = [$channel, $batchIds];
            }
        }

        if (empty($externalDispatches)) {
            $this->finalizeCampaignStatus($locked->id);
            return;
        }

        foreach ($externalDispatches as [$channel, $batchIds]) {
            SendChannelBatchJob::dispatch($locked->id, $channel, $batchIds);
        }
    }

    /**
     * @param int[] $userIds
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function processChannelBatch(int $campaignId, string $channel, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (empty($userIds)) {
            $this->finalizeCampaignStatus($campaignId);
            return ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        }

        $campaign = NotificationCampaign::find($campaignId);
        if (!$campaign || in_array($campaign->status, [NotificationCampaign::STATUS_RECALLED, NotificationCampaign::STATUS_CANCELLED], true)) {
            NotificationDelivery::where('campaign_id', $campaignId)
                ->where('channel', $channel)
                ->whereIn('user_id', $userIds)
                ->where('status', NotificationDelivery::STATUS_PENDING)
                ->update([
                    'status' => NotificationDelivery::STATUS_SKIPPED,
                    'error' => 'تم إلغاء أو سحب الحملة قبل الإرسال',
                    'updated_at' => now(),
                ]);

            $this->finalizeCampaignStatus($campaignId);

            return ['sent' => 0, 'failed' => 0, 'skipped' => count($userIds)];
        }

        $users = User::withoutGlobalScope('branch_isolation')
            ->with('deviceTokens')
            ->whereIn('id', $userIds)
            ->get()
            ->keyBy('id');

        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $sentSmsPhones = [];
        $smsService = $channel === 'sms' ? app(\App\Services\SmsService::class) : null;
        $smsThrottleSeconds = ($smsService && $smsService->driver() !== 'log') ? $smsService->throttleSeconds() : 0;
        $smsAttemptsSent = 0;

        foreach ($userIds as $uid) {
            $delivery = NotificationDelivery::firstOrNew([
                'campaign_id' => $campaignId,
                'user_id' => $uid,
                'channel' => $channel,
            ]);

            if ($delivery->exists && $delivery->status === NotificationDelivery::STATUS_SENT) {
                continue;
            }

            /** @var User|null $user */
            $user = $users->get($uid);
            if (!$user || !$user->is_active) {
                $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                $delivery->error = 'المستخدم غير موجود أو غير نشط';
                $delivery->save();
                $counts['skipped']++;
                continue;
            }

            $delivery->attempts = ((int) $delivery->attempts) + 1;

            try {
                if ($channel === 'firebase') {
                    if (empty($user->allFcmTokens())) {
                        $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                        $delivery->error = 'لا يوجد رمز جهاز FCM';
                        $counts['skipped']++;
                    } else {
                        $ok = $this->notificationService->sendFirebaseNotification(
                            $user,
                            $campaign->title,
                            $campaign->message,
                            ['type' => $campaign->type, 'campaign_id' => $campaign->id]
                        );
                        if ($ok) {
                            $delivery->status = NotificationDelivery::STATUS_SENT;
                            $delivery->error = null;
                            $delivery->sent_at = now();
                            $counts['sent']++;
                        } else {
                            $delivery->status = NotificationDelivery::STATUS_FAILED;
                            $delivery->error = 'فشل إرسال إشعار Firebase';
                            $counts['failed']++;
                        }
                    }
                } elseif ($channel === 'email') {
                    if (empty($user->email)) {
                        $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                        $delivery->error = 'لا يوجد بريد إلكتروني';
                        $counts['skipped']++;
                    } else {
                        $ok = $this->notificationService->sendEmailNotification(
                            $user,
                            $campaign->title,
                            $campaign->message
                        );
                        if ($ok) {
                            $delivery->status = NotificationDelivery::STATUS_SENT;
                            $delivery->error = null;
                            $delivery->sent_at = now();
                            $counts['sent']++;
                        } else {
                            $delivery->status = NotificationDelivery::STATUS_FAILED;
                            $delivery->error = 'فشل إرسال البريد الإلكتروني';
                            $counts['failed']++;
                        }
                    }
                } elseif ($channel === 'whatsapp') {
                    if (empty($user->phone)) {
                        $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                        $delivery->error = 'لا يوجد رقم هاتف';
                        $counts['skipped']++;
                    } else {
                        $result = $this->notificationService->sendWhatsappDetailed(
                            $user,
                            $campaign->title . "\n" . $campaign->message
                        );
                        if (!empty($result['success'])) {
                            $delivery->status = NotificationDelivery::STATUS_SENT;
                            $delivery->error = null;
                            $delivery->sent_at = now();
                            $counts['sent']++;
                        } else {
                            $delivery->status = NotificationDelivery::STATUS_FAILED;
                            $delivery->error = $result['error'] ?? 'فشل إرسال رسالة واتساب';
                            $counts['failed']++;
                        }
                    }
                } elseif ($channel === 'sms') {
                    $normalizedSmsPhone = $smsService?->normalizePhone($user->phone);
                    if (empty($user->phone) || $normalizedSmsPhone === null) {
                        $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                        $delivery->error = empty($user->phone) ? 'لا يوجد رقم هاتف' : 'رقم الهاتف غير صالح';
                        $counts['skipped']++;
                    } elseif (isset($sentSmsPhones[$normalizedSmsPhone])) {
                        $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                        $delivery->error = 'تم إرسال الرسالة مسبقاً لنفس الرقم في هذه الحملة';
                        $counts['skipped']++;
                    } else {
                        if ($smsThrottleSeconds > 0 && $smsAttemptsSent > 0) {
                            usleep($smsThrottleSeconds * 1_000_000);
                        }

                        $result = $this->notificationService->sendSmsDetailed(
                            $user,
                            $campaign->title . "\n" . $campaign->message
                        );
                        $smsAttemptsSent++;

                        if (!empty($result['success'])) {
                            $sentSmsPhones[$normalizedSmsPhone] = true;
                            $delivery->status = NotificationDelivery::STATUS_SENT;
                            $delivery->error = null;
                            $delivery->sent_at = now();
                            $counts['sent']++;
                        } else {
                            $delivery->status = NotificationDelivery::STATUS_FAILED;
                            $delivery->error = $result['error'] ?? 'فشل إرسال رسالة SMS';
                            $counts['failed']++;
                        }
                    }
                } else {
                    $delivery->status = NotificationDelivery::STATUS_SKIPPED;
                    $delivery->error = "قناة غير مدعومة: {$channel}";
                    $counts['skipped']++;
                }
            } catch (\Throwable $e) {
                Log::error("CampaignDeliveryService::processChannelBatch error (campaign={$campaignId}, channel={$channel}, user={$uid}): " . $e->getMessage());
                $delivery->status = NotificationDelivery::STATUS_FAILED;
                $delivery->error = $e->getMessage();
                $counts['failed']++;
            }

            $delivery->save();
        }

        $this->finalizeCampaignStatus($campaignId);

        return $counts;
    }

    public function finalizeCampaignStatus(int $campaignId): void
    {
        DB::transaction(function () use ($campaignId) {
            /** @var NotificationCampaign|null $locked */
            $locked = NotificationCampaign::whereKey($campaignId)->lockForUpdate()->first();
            if (!$locked || $locked->status !== NotificationCampaign::STATUS_SENDING) {
                return;
            }

            $hasPending = NotificationDelivery::where('campaign_id', $campaignId)
                ->where('status', NotificationDelivery::STATUS_PENDING)
                ->exists();

            if ($hasPending) {
                return;
            }

            $stats = NotificationDelivery::where('campaign_id', $campaignId)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $sent = (int) ($stats[NotificationDelivery::STATUS_SENT] ?? 0);
            $failed = (int) ($stats[NotificationDelivery::STATUS_FAILED] ?? 0);
            $skipped = (int) ($stats[NotificationDelivery::STATUS_SKIPPED] ?? 0);

            $targetStatus = $failed > 0
                ? NotificationCampaign::STATUS_PARTIALLY_FAILED
                : NotificationCampaign::STATUS_SENT;

            $locked->status = $targetStatus;
            $locked->sent_at = now();
            $locked->save();

            NotificationAuditLog::create([
                'campaign_id' => $locked->id,
                'user_id' => null,
                'action' => NotificationAuditLog::ACTION_SENT,
                'from_status' => NotificationCampaign::STATUS_SENDING,
                'to_status' => $targetStatus,
                'meta' => [
                    'sent' => $sent,
                    'failed' => $failed,
                    'skipped' => $skipped,
                ],
                'ip_address' => null,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * @param int[] $userIds
     */
    private function publishInAppNotifications(NotificationCampaign $campaign, array $userIds, ?string $effectiveScope = null): void
    {
        if ($campaign->target_type === 'multi_branch') {
            $groupedByBranch = User::withoutGlobalScope('branch_isolation')
                ->whereIn('id', $userIds)
                ->select('id', 'branch_id')
                ->get()
                ->groupBy('branch_id');

            foreach ($groupedByBranch as $branchId => $branchUsers) {
                Notification::create([
                    'user_id' => null,
                    'sender_id' => $campaign->created_by,
                    'branch_id' => $branchId !== '' ? (int) $branchId : null,
                    'campaign_id' => $campaign->id,
                    'title' => $campaign->title,
                    'message' => $campaign->message,
                    'type' => $campaign->type,
                    'target_type' => 'users',
                    'target_role' => null,
                    'target_users' => $branchUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'is_read' => false,
                ]);
            }
            return;
        }

        $isRestrictedScope = in_array($effectiveScope, [
            NotificationSenderPolicy::SCOPE_OWN_SUBORDINATES,
            NotificationSenderPolicy::SCOPE_OWN_DEPARTMENT,
            NotificationSenderPolicy::SCOPE_OWN_CLASSES,
        ], true);

        if (
            !$isRestrictedScope
            && $campaign->branch_id !== null
            && in_array($campaign->target_type, ['all', 'role'], true)
            && $campaign->source === NotificationCampaign::SOURCE_MANUAL
        ) {
            Notification::create([
                'user_id' => null,
                'sender_id' => $campaign->created_by,
                'branch_id' => $campaign->branch_id,
                'campaign_id' => $campaign->id,
                'title' => $campaign->title,
                'message' => $campaign->message,
                'type' => $campaign->type,
                'target_type' => $campaign->target_type,
                'target_role' => $campaign->target_role,
                'target_users' => null,
                'is_read' => false,
            ]);
            return;
        }

        Notification::create([
            'user_id' => null,
            'sender_id' => $campaign->created_by,
            'branch_id' => $campaign->branch_id,
            'campaign_id' => $campaign->id,
            'title' => $campaign->title,
            'message' => $campaign->message,
            'type' => $campaign->type,
            'target_type' => 'users',
            'target_role' => null,
            'target_users' => $userIds,
            'is_read' => false,
        ]);
    }
}
