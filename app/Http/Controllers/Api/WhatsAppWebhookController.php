<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    /**
     * التحقق من ملكية الـ Webhook عند ربطه في لوحة Meta for Developers (GET).
     */
    public function verify(Request $request): Response
    {
        $configuredToken = app(WhatsAppService::class)->metaVerifyToken();
        $mode = (string) ($request->query('hub_mode') ?? $request->query('hub.mode', ''));
        $verifyToken = (string) ($request->query('hub_verify_token') ?? $request->query('hub.verify_token', ''));
        $challenge = (string) ($request->query('hub_challenge') ?? $request->query('hub.challenge', ''));

        if ($configuredToken === '' || $mode !== 'subscribe' || !hash_equals($configuredToken, $verifyToken)) {
            Log::warning('Meta WhatsApp Webhook verification failed', [
                'mode' => $mode,
                'has_configured_token' => $configuredToken !== '',
            ]);

            return response('Forbidden', 403)->header('Content-Type', 'text/plain');
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * استقبال إشعارات حالات التسليم والرسائل الواردة من Meta WhatsApp Cloud API (POST).
     */
    public function handle(Request $request): JsonResponse
    {
        $appSecret = app(WhatsAppService::class)->metaAppSecret();
        if ($appSecret !== '') {
            $signature = (string) $request->header('X-Hub-Signature-256', '');
            $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $appSecret);

            if ($signature === '' || !hash_equals($expected, $signature)) {
                Log::warning('Meta WhatsApp Webhook signature mismatch');

                return response()->json(['error' => 'Invalid signature'], 403);
            }
        }

        $entries = $request->input('entry', []);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                $changes = $entry['changes'] ?? [];
                if (!is_array($changes)) {
                    continue;
                }

                foreach ($changes as $change) {
                    $statuses = $change['value']['statuses'] ?? [];
                    if (!is_array($statuses)) {
                        continue;
                    }

                    foreach ($statuses as $statusItem) {
                        $status = (string) ($statusItem['status'] ?? 'unknown');
                        $context = [
                            'message_id' => $statusItem['id'] ?? null,
                            'recipient_id' => $statusItem['recipient_id'] ?? null,
                            'status' => $status,
                            'timestamp' => $statusItem['timestamp'] ?? null,
                        ];

                        if ($status === 'failed') {
                            $context['errors'] = $statusItem['errors'] ?? [];
                            Log::warning('Meta WhatsApp delivery failed', $context);
                        } else {
                            Log::info('Meta WhatsApp status update', $context);
                        }
                    }
                }
            }
        }

        return response()->json(['status' => 'received'], 200);
    }
}
