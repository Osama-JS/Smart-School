<?php

namespace App\Jobs\Executive;

use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendChairmanCircularPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    /**
     * @param array<int, string> $tokens
     */
    public function __construct(
        public array $tokens,
        public string $title,
        public string $body
    ) {}

    public function handle(NotificationService $notificationService): void
    {
        foreach ($this->tokens as $token) {
            if (empty($token)) {
                continue;
            }

            try {
                $notificationService->sendFirebaseNotification($token, $this->title, $this->body);
            } catch (\Throwable $e) {
                Log::warning('Chairman circular push failed', ['error' => $e->getMessage()]);
            }
        }
    }
}
