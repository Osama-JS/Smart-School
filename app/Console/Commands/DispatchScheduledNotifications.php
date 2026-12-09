<?php

namespace App\Console\Commands;

use App\Jobs\Notifications\DispatchCampaignJob;
use App\Models\NotificationCampaign;
use Illuminate\Console\Command;

class DispatchScheduledNotifications extends Command
{
    protected $signature = 'notifications:dispatch-scheduled';

    protected $description = 'Dispatch approved notifications whose scheduled time has arrived';

    public function handle(): int
    {
        $campaignIds = NotificationCampaign::dueToSend()->pluck('id');

        $count = 0;
        foreach ($campaignIds as $id) {
            DispatchCampaignJob::dispatch((int) $id);
            $count++;
        }

        $this->info("Dispatched {$count} scheduled notification campaign(s).");

        return self::SUCCESS;
    }
}
