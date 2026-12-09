<?php

namespace App\Jobs\Notifications;

use App\Models\NotificationDelivery;
use App\Services\Notifications\CampaignDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendChannelBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [30, 120, 300];
    public int $timeout = 300;

    /**
     * @param int[] $userIds
     */
    public function __construct(
        public int $campaignId,
        public string $channel,
        public array $userIds
    ) {
    }

    public function handle(CampaignDeliveryService $deliveryService): void
    {
        $deliveryService->processChannelBatch($this->campaignId, $this->channel, $this->userIds);
    }

    public function failed(\Throwable $e): void
    {
        NotificationDelivery::where('campaign_id', $this->campaignId)
            ->where('channel', $this->channel)
            ->whereIn('user_id', $this->userIds)
            ->where('status', NotificationDelivery::STATUS_PENDING)
            ->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'error' => $e->getMessage(),
                'updated_at' => now(),
            ]);

        app(CampaignDeliveryService::class)->finalizeCampaignStatus($this->campaignId);
    }
}
