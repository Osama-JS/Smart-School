<?php

namespace App\Jobs\Notifications;

use App\Models\NotificationCampaign;
use App\Services\Notifications\CampaignDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DispatchCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [30, 120, 300];
    public int $timeout = 300;

    public function __construct(public int $campaignId)
    {
    }

    public function handle(CampaignDeliveryService $deliveryService): void
    {
        $campaign = NotificationCampaign::find($this->campaignId);
        if (!$campaign) {
            return;
        }

        $deliveryService->prepareAndDispatch($campaign);
    }
}
