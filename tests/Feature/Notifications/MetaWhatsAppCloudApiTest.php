<?php

namespace Tests\Feature\Notifications;

use App\Channels\WhatsAppChannel;
use App\Models\Branch;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\CampaignDeliveryService;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaWhatsAppCloudApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_normalizes_yemeni_saudi_and_international_phone_numbers(): void
    {
        Config::set('services.whatsapp.default_country_code', '967');
        $service = app(WhatsAppService::class);

        $this->assertSame('967771234567', $service->normalizePhone('771234567'));
        $this->assertSame('967771234567', $service->normalizePhone('0771234567'));
        $this->assertSame('967731234567', $service->normalizePhone('+967 73 123 4567'));
        $this->assertSame('967711234567', $service->normalizePhone('00967711234567'));
        $this->assertSame('966501234567', $service->normalizePhone('0501234567'));
        $this->assertNull($service->normalizePhone('12345'));
        $this->assertNull($service->normalizePhone(''));
        $this->assertNull($service->normalizePhone(null));
    }

    public function test_meta_template_send_uses_official_endpoint_and_sanitizes_newlines(): void
    {
        Config::set('services.whatsapp.driver', 'meta');
        Config::set('services.whatsapp.meta.access_token', 'meta-test-token');
        Config::set('services.whatsapp.meta.phone_number_id', '1234567890');
        Config::set('services.whatsapp.meta.api_version', 'v21.0');
        Config::set('services.whatsapp.meta.default_template', 'school_notification');
        Config::set('services.whatsapp.meta.default_language', 'ar');

        Http::fake([
            'https://graph.facebook.com/v21.0/1234567890/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.TEST123']],
            ], 200),
        ]);

        $service = app(WhatsAppService::class);
        $result = $service->sendMessage('0771234567', "السطر الأول\n\nالسطر الثاني\t  النهاية", 'أحمد علي');

        $this->assertTrue($result['success']);
        $this->assertSame('meta', $result['driver']);
        $this->assertSame('967771234567', $result['to']);
        $this->assertSame('wamid.TEST123', $result['message_id']);

        Http::assertSent(function ($request) {
            $body = $request->data();
            $param = $body['template']['components'][0]['parameters'][1]['text'] ?? '';

            return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
                && $request->hasHeader('Authorization', 'Bearer meta-test-token')
                && ($body['to'] ?? null) === '967771234567'
                && ($body['type'] ?? null) === 'template'
                && ($body['template']['name'] ?? null) === 'school_notification'
                && ($body['template']['language']['code'] ?? null) === 'ar'
                && !str_contains($param, "\n")
                && !str_contains($param, "\t");
        });
    }

    public function test_meta_error_response_returns_error_code_and_message(): void
    {
        Config::set('services.whatsapp.driver', 'meta');
        Config::set('services.whatsapp.meta.access_token', 'meta-test-token');
        Config::set('services.whatsapp.meta.phone_number_id', '1234567890');

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'error' => [
                    'code' => 131026,
                    'message' => 'Message undeliverable',
                ],
            ], 400),
        ]);

        $result = app(WhatsAppService::class)->sendTemplate('771234567', 'school_notification', ['أحمد', 'اختبار']);

        $this->assertFalse($result['success']);
        $this->assertSame(131026, $result['error_code']);
        $this->assertSame('Message undeliverable', $result['error']);
    }

    public function test_log_driver_succeeds_without_http_calls(): void
    {
        Config::set('services.whatsapp.driver', 'log');
        Http::fake();

        $service = app(WhatsAppService::class);
        $this->assertTrue($service->isConfigured());

        $result = $service->sendMessage('771234567', 'رسالة اختبارية آمنة', 'ولي أمر');

        $this->assertTrue($result['success']);
        $this->assertSame('log', $result['driver']);
        $this->assertStringStartsWith('log-', (string) $result['message_id']);
        Http::assertNothingSent();
    }

    public function test_ultramsg_driver_backward_compatibility(): void
    {
        Config::set('services.whatsapp.driver', 'ultramsg');
        Config::set('services.ultramsg.instance_id', 'instance99');
        Config::set('services.ultramsg.token', 'ultra-secret');

        Http::fake([
            'https://api.ultramsg.com/instance99/messages/chat' => Http::response([
                'sent' => 'true',
                'id' => '9988',
            ], 200),
        ]);

        $result = app(WhatsAppService::class)->sendMessage('771234567', 'رسالة توافقية');

        $this->assertTrue($result['success']);
        $this->assertSame('ultramsg', $result['driver']);
        $this->assertSame('9988', $result['message_id']);
    }

    public function test_campaign_delivery_records_detailed_whatsapp_error_and_whatsapp_channel_uses_service(): void
    {
        Config::set('services.whatsapp.driver', 'meta');
        Config::set('services.whatsapp.meta.access_token', 'meta-test-token');
        Config::set('services.whatsapp.meta.phone_number_id', '1234567890');

        Http::fake([
            'https://graph.facebook.com/*' => Http::sequence()
                ->push(['error' => ['code' => 131026, 'message' => 'Recipient not on WhatsApp']], 400)
                ->push(['messages' => [['id' => 'wamid.CH1']]], 200),
        ]);

        $branch = Branch::first() ?? Branch::create(['name' => 'فرع اختبار واتساب']);
        $role = Role::first() ?? Role::create(['name' => 'ولي أمر اختبار']);

        $user = User::create([
            'name' => 'ولي أمر اختبار',
            'username' => 'wa_test_' . uniqid(),
            'email' => 'wa_test_' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
            'phone' => '771234567',
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        $campaign = NotificationCampaign::create([
            'branch_id' => $branch->id,
            'created_by' => $user->id,
            'source' => NotificationCampaign::SOURCE_MANUAL,
            'title' => 'إشعار تجريبي',
            'message' => 'محتوى الحملة التجريبية',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$user->id]],
            'channels' => ['whatsapp' => true],
            'status' => NotificationCampaign::STATUS_SENDING,
        ]);

        $stats = app(CampaignDeliveryService::class)->processChannelBatch($campaign->id, 'whatsapp', [$user->id]);
        $this->assertSame(1, $stats['failed']);

        $delivery = NotificationDelivery::where('campaign_id', $campaign->id)
            ->where('user_id', $user->id)
            ->where('channel', 'whatsapp')
            ->first();

        $this->assertNotNull($delivery);
        $this->assertSame(NotificationDelivery::STATUS_FAILED, $delivery->status);
        $this->assertSame('Recipient not on WhatsApp', $delivery->error);

        // WhatsAppChannel integration
        $notification = new class extends Notification {
            public function toWhatsApp($notifiable): string
            {
                return 'رسالة عبر WhatsAppChannel';
            }
        };

        (new WhatsAppChannel())->send($user, $notification);
        Http::assertSentCount(2);
    }

    public function test_webhook_verification_and_signature_validation(): void
    {
        Config::set('services.whatsapp.meta.verify_token', 'my-verify-token');
        Config::set('services.whatsapp.meta.app_secret', 'my-app-secret');

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=my-verify-token&hub.challenge=123456')
            ->assertOk()
            ->assertSee('123456');

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=123456')
            ->assertStatus(403);

        $payload = json_encode([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'statuses' => [[
                            'id' => 'wamid.STATUS1',
                            'recipient_id' => '967771234567',
                            'status' => 'delivered',
                            'timestamp' => '1735300000',
                        ]],
                    ],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);

        $validSignature = 'sha256=' . hash_hmac('sha256', $payload, 'my-app-secret');

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSignature,
        ], $payload)->assertOk()->assertJson(['status' => 'received']);

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
        ], $payload)->assertStatus(403);
    }

    public function test_encrypted_database_settings_override_env_config(): void
    {
        Config::set('services.whatsapp.driver', 'log');
        Config::set('services.whatsapp.meta.access_token', 'env-fallback-token');
        Config::set('services.whatsapp.meta.phone_number_id', '000000');

        \App\Models\Setting::set('whatsapp_driver', 'meta', 'string');
        \App\Models\Setting::set('whatsapp_meta_phone_number_id', '999888777', 'string');
        \App\Models\Setting::set('whatsapp_meta_access_token', WhatsAppService::encryptSecret('db-secret-token'), 'string');

        $service = app(WhatsAppService::class);

        $this->assertSame('meta', $service->driver());
        $this->assertSame('999888777', $service->metaPhoneNumberId());
        $this->assertSame('db-secret-token', $service->metaAccessToken());
    }

    public function test_admin_settings_test_whatsapp_endpoint_in_log_and_meta_modes(): void
    {
        Config::set('services.whatsapp.driver', 'log');

        $request = \Illuminate\Http\Request::create('/admin/settings/test-whatsapp', 'POST', [
            'phone' => '771234567',
            'mode' => 'text',
            'message' => 'اختبار من الإعدادات',
        ]);

        $response = app(\App\Http\Controllers\Admin\SettingsController::class)->testWhatsAppConnection($request);
        $this->assertSame(200, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertTrue($data['success']);
        $this->assertSame('log', $data['driver']);

        Config::set('services.whatsapp.driver', 'meta');
        Config::set('services.whatsapp.meta.access_token', 'meta-test-token');
        Config::set('services.whatsapp.meta.phone_number_id', '1234567890');

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.ADMIN_TEST']],
            ], 200),
        ]);

        $metaRequest = \Illuminate\Http\Request::create('/admin/settings/test-whatsapp', 'POST', [
            'phone' => '771234567',
            'mode' => 'template',
            'template' => 'hello_world',
            'language' => 'en_US',
        ]);

        $metaResponse = app(\App\Http\Controllers\Admin\SettingsController::class)->testWhatsAppConnection($metaRequest);
        $this->assertSame(200, $metaResponse->getStatusCode());
        $metaData = $metaResponse->getData(true);
        $this->assertTrue($metaData['success']);
        $this->assertSame('wamid.ADMIN_TEST', $metaData['message_id']);
    }
}
