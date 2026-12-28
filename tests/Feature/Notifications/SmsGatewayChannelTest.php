<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\Admin\SettingsController;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsGatewayChannelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(SmsService::class)->resetDailyUsage();
    }

    public function test_normalizes_yemeni_saudi_and_international_phones_with_plus_prefix(): void
    {
        Config::set('services.sms.default_country_code', '967');
        $sms = app(SmsService::class);

        $this->assertSame('+967771234567', $sms->normalizePhone('771234567'));
        $this->assertSame('+967771234567', $sms->normalizePhone('0771234567'));
        $this->assertSame('+967731234567', $sms->normalizePhone('+967 73 123 4567'));
        $this->assertSame('+967711234567', $sms->normalizePhone('00967711234567'));
        $this->assertSame('+966501234567', $sms->normalizePhone('0501234567'));
        $this->assertNull($sms->normalizePhone('12345'));
        $this->assertNull($sms->normalizePhone(''));
    }

    public function test_calculates_arabic_and_english_segments_accurately(): void
    {
        $sms = app(SmsService::class);

        $arSingle = $sms->calculateSegments(str_repeat('أ', 70));
        $this->assertSame('UCS-2', $arSingle['encoding']);
        $this->assertSame(1, $arSingle['segments']);

        $arMulti = $sms->calculateSegments(str_repeat('أ', 71));
        $this->assertSame('UCS-2', $arMulti['encoding']);
        $this->assertSame(2, $arMulti['segments']);

        $enSingle = $sms->calculateSegments(str_repeat('A', 160));
        $this->assertSame('GSM-7', $enSingle['encoding']);
        $this->assertSame(1, $enSingle['segments']);

        $enMulti = $sms->calculateSegments(str_repeat('A', 161));
        $this->assertSame('GSM-7', $enMulti['encoding']);
        $this->assertSame(2, $enMulti['segments']);
    }

    public function test_android_gateway_driver_uses_basic_auth_and_phone_numbers_array(): void
    {
        Config::set('services.sms.driver', 'android_gateway');
        Config::set('services.sms.android_gateway.url', 'http://192.168.1.50:8080');
        Config::set('services.sms.android_gateway.username', 'smsuser');
        Config::set('services.sms.android_gateway.password', 'smspass');
        Config::set('services.sms.daily_limit', 200);

        Http::fake([
            'http://192.168.1.50:8080/messages' => Http::response(['id' => 'ag-msg-1'], 200),
        ]);

        $res = app(SmsService::class)->send('771234567', 'غياب الطالب أحمد اليوم');

        $this->assertTrue($res['success']);
        $this->assertSame('android_gateway', $res['driver']);
        $this->assertSame('ag-msg-1', $res['message_id']);
        $this->assertSame('+967771234567', $res['to']);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://192.168.1.50:8080/messages'
                && str_starts_with($request->header('Authorization')[0] ?? '', 'Basic ')
                && ($request->data()['phoneNumbers'] ?? null) === ['+967771234567']
                && ($request->data()['message'] ?? null) === 'غياب الطالب أحمد اليوم';
        });
    }

    public function test_traccar_driver_sends_authorization_token(): void
    {
        Config::set('services.sms.driver', 'traccar');
        Config::set('services.sms.traccar.url', 'http://192.168.1.50:8082');
        Config::set('services.sms.traccar.token', 'traccar-secret');

        Http::fake([
            'http://192.168.1.50:8082' => Http::response(['id' => 'tr-1'], 200),
        ]);

        $res = app(SmsService::class)->send('771234567', 'تنبيه عاجل');

        $this->assertTrue($res['success']);
        $this->assertSame('traccar', $res['driver']);
        Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'traccar-secret')
            && ($req->data()['to'] ?? null) === '+967771234567');
    }

    public function test_generic_http_driver_sends_bearer_token_and_sender_id(): void
    {
        Config::set('services.sms.driver', 'generic_http');
        Config::set('services.sms.gateway_url', 'https://sms.example.ye/send');
        Config::set('services.sms.api_key', 'gen-key');
        Config::set('services.sms.sender_id', 'Alqiam');

        Http::fake([
            'https://sms.example.ye/send' => Http::response(['message_id' => 'gen-99'], 200),
        ]);

        $res = app(SmsService::class)->send('771234567', 'اختبار مزود محلي');

        $this->assertTrue($res['success']);
        $this->assertSame('generic_http', $res['driver']);
        $this->assertSame('gen-99', $res['message_id']);
    }

    public function test_daily_limit_protects_sim_and_stops_sending(): void
    {
        Config::set('services.sms.driver', 'log');
        Config::set('services.sms.daily_limit', 2);

        $sms = app(SmsService::class);
        $this->assertTrue($sms->send('771234567', 'رسالة 1')['success']);
        $this->assertTrue($sms->send('771234567', 'رسالة 2')['success']);

        $blocked = $sms->send('771234567', 'رسالة 3');
        $this->assertFalse($blocked['success']);
        $this->assertTrue($blocked['limit_reached']);
        $this->assertSame(2, $sms->dailyUsage());
    }

    public function test_encrypt_secret_and_settings_test_sms_endpoint_and_notification_service(): void
    {
        $cipher = SmsService::encryptSecret('my-sim-password');
        $this->assertNotSame('my-sim-password', $cipher);
        $this->assertSame('my-sim-password', Crypt::decryptString($cipher));

        Config::set('services.sms.driver', 'log');
        Config::set('services.sms.daily_limit', 200);

        $user = new User(['name' => 'ولي أمر', 'phone' => '771234567']);
        $detailed = app(NotificationService::class)->sendSmsDetailed($user, 'تنبيه غياب');
        $this->assertTrue($detailed['success']);
        $this->assertSame('log', $detailed['driver']);

        $request = Request::create('/admin/settings/test-sms', 'POST', [
            'phone' => '771234567',
            'message' => 'رسالة اختبارية',
        ]);
        $response = app(SettingsController::class)->testSmsConnection($request);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['success']);
    }
}
