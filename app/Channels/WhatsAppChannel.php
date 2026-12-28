<?php

namespace App\Channels;

use App\Services\WhatsAppService;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class WhatsAppChannel
{
    /**
     * Send the given notification.
     *
     * @param  mixed  $notifiable
     * @param  \Illuminate\Notifications\Notification  $notification
     * @return void
     */
    public function send($notifiable, Notification $notification)
    {
        $hasTemplate = method_exists($notification, 'toWhatsAppTemplate');
        $hasText = method_exists($notification, 'toWhatsApp');

        if (!$hasTemplate && !$hasText) {
            return;
        }

        if (!$to = $notifiable->routeNotificationFor('WhatsApp')) {
            return;
        }

        $whatsApp = app(WhatsAppService::class);
        if (!$whatsApp->isConfigured()) {
            Log::warning("WhatsApp notifications skipped: driver [{$whatsApp->driver()}] configuration is missing.");
            return;
        }

        if ($hasTemplate) {
            $templateData = $notification->toWhatsAppTemplate($notifiable);
            if (is_array($templateData) && !empty($templateData['name'])) {
                $result = $whatsApp->sendTemplate(
                    $to,
                    (string) $templateData['name'],
                    (array) ($templateData['parameters'] ?? []),
                    isset($templateData['language']) ? (string) $templateData['language'] : null
                );

                if (!$result['success']) {
                    Log::error("Failed to send WhatsApp template to {$to}: " . ($result['error'] ?? 'Unknown error'));
                }

                return;
            }
        }

        if (!$hasText) {
            return;
        }

        $message = (string) $notification->toWhatsApp($notifiable);
        $recipientName = is_object($notifiable) ? ($notifiable->name ?? null) : null;

        $result = $whatsApp->sendMessage($to, $message, $recipientName);
        if (!$result['success']) {
            Log::error("Failed to send WhatsApp message to {$to}: " . ($result['error'] ?? 'Unknown error'));
        }
    }
}
