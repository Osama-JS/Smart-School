<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SmsService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use App\Models\Setting;

class SettingsController extends Controller
{
    /**
     * عرض صفحة الإعدادات العامة
     */
    public function index()
    {
        $whatsApp = app(WhatsAppService::class);
        $sms = app(SmsService::class);

        $settings = [
            'school_name'        => Setting::get('school_name', config('app.name', 'مدارس القيم')),
            'academic_year'      => Setting::get('academic_year', '2025/2026'),
            'timezone'           => Setting::get('timezone', config('app.timezone', 'Asia/Riyadh')),
            'locale'             => Setting::get('locale', 'ar'),
            'allow_self_reg'     => Setting::get('allow_self_reg', false),
            'session_timeout'         => Setting::get('session_timeout', 120),
            'max_login_attempts'      => Setting::get('max_login_attempts', 5),
            'max_accounts_per_device' => (int) Setting::get('max_accounts_per_device', 5),
            'logo'               => Setting::get('logo', null),
            'maintenance_mode'   => filter_var(Setting::get('maintenance_mode', false), FILTER_VALIDATE_BOOLEAN),
            'google_play_url'    => Setting::get('google_play_url', ''),
            'app_store_url'      => Setting::get('app_store_url', ''),

            // Mail (SMTP) Settings
            'mail_host'          => Setting::get('mail_host', config('mail.mailers.smtp.host')),
            'mail_port'          => Setting::get('mail_port', config('mail.mailers.smtp.port')),
            'mail_username'      => Setting::get('mail_username', config('mail.mailers.smtp.username')),
            'mail_password'      => Setting::get('mail_password', config('mail.mailers.smtp.password')),
            'mail_encryption'    => Setting::get('mail_encryption', config('mail.mailers.smtp.encryption')),
            'mail_from_address'  => Setting::get('mail_from_address', config('mail.from.address')),

            // SMS Settings (secrets never returned in plain text)
            'sms_driver'                   => $sms->driver(),
            'sms_default_country_code'     => $sms->defaultCountryCode(),
            'sms_daily_limit'              => $sms->dailyLimit(),
            'sms_throttle_seconds'         => $sms->throttleSeconds(),
            'sms_daily_usage'              => $sms->dailyUsage(),
            'sms_android_gateway_url'      => $sms->androidGatewayUrl(),
            'sms_android_gateway_username' => $sms->androidGatewayUsername(),
            'sms_traccar_url'              => $sms->traccarUrl(),
            'sms_gateway_url'              => $sms->genericGatewayUrl(),
            'sms_sender_id'                => $sms->senderId(),
            'has_sms_android_password'     => $sms->androidGatewayPassword() !== '',
            'has_sms_traccar_token'        => $sms->traccarToken() !== '',
            'has_sms_api_key'              => $sms->genericApiKey() !== '',

            // WhatsApp Cloud API Settings (secrets never returned in plain text)
            'whatsapp_driver'                => $whatsApp->driver(),
            'whatsapp_default_country_code'  => $whatsApp->defaultCountryCode(),
            'whatsapp_meta_phone_number_id'  => $whatsApp->metaPhoneNumberId(),
            'whatsapp_meta_api_version'      => $whatsApp->metaApiVersion(),
            'whatsapp_meta_default_template' => $whatsApp->metaDefaultTemplate(),
            'whatsapp_meta_default_lang'     => $whatsApp->metaDefaultLanguage(),
            'whatsapp_meta_verify_token'     => $whatsApp->metaVerifyToken(),
            'whatsapp_ultramsg_instance_id'  => $whatsApp->ultraMsgInstanceId(),
            'whatsapp_webhook_url'           => url('/api/webhooks/whatsapp'),
            'has_whatsapp_meta_access_token' => $whatsApp->metaAccessToken() !== '',
            'has_whatsapp_meta_app_secret'   => $whatsApp->metaAppSecret() !== '',
            'has_whatsapp_ultramsg_token'    => $whatsApp->ultraMsgToken() !== '',

            // Local Server Sync Settings
            'local_server_url'           => Setting::get('local_server_url', ''),
            'local_server_api_key'       => Setting::get('local_server_api_key', ''),
            'local_server_sync_enabled'  => filter_var(Setting::get('local_server_sync_enabled', false), FILTER_VALIDATE_BOOLEAN),
        ];

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
        ]);
    }

    /**
     * حفظ الإعدادات
     */
    public function update(Request $request)
    {
        $request->validate([
            'school_name'        => 'required|string|max:255',
            'academic_year'      => 'required|string|max:20',
            'session_timeout'         => 'required|integer|min:10|max:1440',
            'max_login_attempts'      => 'required|integer|min:3|max:20',
            'max_accounts_per_device' => 'required|integer|min:1|max:20',
            'logo'               => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'maintenance_mode'   => 'nullable|boolean',
            'google_play_url'    => 'nullable|string|url|max:500',
            'app_store_url'      => 'nullable|string|url|max:500',

            'mail_host'          => 'nullable|string|max:255',
            'mail_port'          => 'nullable|string|max:255',
            'mail_username'      => 'nullable|string|max:255',
            'mail_password'      => 'nullable|string|max:255',
            'mail_encryption'    => 'nullable|string|max:255',
            'mail_from_address'  => 'nullable|string|email|max:255',

            'sms_driver'                   => 'nullable|in:log,android_gateway,traccar,generic_http',
            'sms_default_country_code'     => 'nullable|string|max:6',
            'sms_daily_limit'              => 'nullable|integer|min:0|max:50000',
            'sms_throttle_seconds'         => 'nullable|integer|min:0|max:60',
            'sms_android_gateway_url'      => 'nullable|string|url|max:255',
            'sms_android_gateway_username' => 'nullable|string|max:150',
            'sms_android_gateway_password' => 'nullable|string|max:255',
            'sms_traccar_url'              => 'nullable|string|url|max:255',
            'sms_traccar_token'            => 'nullable|string|max:255',
            'sms_gateway_url'              => 'nullable|string|url|max:255',
            'sms_api_key'                  => 'nullable|string|max:255',
            'sms_sender_id'                => 'nullable|string|max:50',

            'whatsapp_driver'                => 'nullable|in:log,meta,ultramsg',
            'whatsapp_default_country_code'  => 'nullable|string|max:6',
            'whatsapp_meta_phone_number_id'  => 'nullable|string|max:100',
            'whatsapp_meta_access_token'     => 'nullable|string|max:1000',
            'whatsapp_meta_api_version'      => 'nullable|string|max:20',
            'whatsapp_meta_default_template' => 'nullable|string|max:150',
            'whatsapp_meta_default_lang'     => 'nullable|string|max:20',
            'whatsapp_meta_verify_token'     => 'nullable|string|max:255',
            'whatsapp_meta_app_secret'       => 'nullable|string|max:255',
            'whatsapp_ultramsg_instance_id'  => 'nullable|string|max:100',
            'whatsapp_ultramsg_token'        => 'nullable|string|max:255',

            'local_server_url'           => 'nullable|string|url|max:255',
            'local_server_api_key'       => 'nullable|string|max:255',
            'local_server_sync_enabled'  => 'nullable|boolean',
        ]);

        if ($request->hasFile('logo')) {
            $logoFile = $request->file('logo');
            // Check if directory exists
            if (!file_exists(public_path('images'))) {
                mkdir(public_path('images'), 0755, true);
            }
            $logoFile->move(public_path('images'), 'logo.png');
            Setting::set('logo', 'images/logo.png', 'string');
        }

        Setting::set('school_name', $request->school_name, 'string');
        Setting::set('academic_year', $request->academic_year, 'string');
        Setting::set('session_timeout', $request->session_timeout, 'integer');
        Setting::set('max_login_attempts', $request->max_login_attempts, 'integer');
        Setting::set('max_accounts_per_device', $request->max_accounts_per_device, 'integer');
        Setting::set('maintenance_mode', $request->boolean('maintenance_mode') ? '1' : '0', 'boolean');

        $integrationFields = [
            'google_play_url', 'app_store_url',
            'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_encryption', 'mail_from_address',
            'sms_driver', 'sms_default_country_code', 'sms_daily_limit', 'sms_throttle_seconds',
            'sms_android_gateway_url', 'sms_android_gateway_username', 'sms_traccar_url',
            'sms_gateway_url', 'sms_sender_id',
            'whatsapp_driver', 'whatsapp_default_country_code',
            'whatsapp_meta_phone_number_id', 'whatsapp_meta_api_version',
            'whatsapp_meta_default_template', 'whatsapp_meta_default_lang',
            'whatsapp_meta_verify_token', 'whatsapp_ultramsg_instance_id',
            'local_server_url', 'local_server_api_key'
        ];

        Setting::set('local_server_sync_enabled', $request->boolean('local_server_sync_enabled') ? '1' : '0', 'boolean');

        foreach ($integrationFields as $field) {
            if ($request->has($field)) {
                Setting::set($field, $request->input($field), 'string');
            }
        }

        // Encrypt WhatsApp secrets and preserve previously stored values when left blank
        $whatsappSecrets = [
            'whatsapp_meta_access_token',
            'whatsapp_meta_app_secret',
            'whatsapp_ultramsg_token',
        ];

        foreach ($whatsappSecrets as $secretField) {
            $value = $request->input($secretField);
            if (is_string($value) && trim($value) !== '') {
                Setting::set($secretField, WhatsAppService::encryptSecret($value), 'string');
            }
        }

        // Encrypt SMS secrets and preserve previously stored values when left blank
        $smsSecrets = [
            'sms_android_gateway_password',
            'sms_traccar_token',
            'sms_api_key',
        ];

        foreach ($smsSecrets as $secretField) {
            $value = $request->input($secretField);
            if (is_string($value) && trim($value) !== '') {
                Setting::set($secretField, SmsService::encryptSecret($value), 'string');
            }
        }

        return redirect()->route('admin.settings')->with('success', 'تم حفظ الإعدادات بنجاح');
    }

    /**
     * اختبار إرسال رسالة SMS عبر الإعدادات المحفوظة (Android Gateway / Traccar / Generic HTTP / Log)
     */
    public function testSmsConnection(Request $request)
    {
        $validated = $request->validate([
            'phone'   => 'required|string|max:30',
            'message' => 'nullable|string|max:500',
        ]);

        $sms = app(SmsService::class);
        $driver = $sms->driver();
        $text = trim((string) ($validated['message'] ?? '')) ?: 'رسالة SMS تجريبية من نظام مدارس القيم.';

        $result = $sms->send($validated['phone'], $text);

        if (!empty($result['success'])) {
            $label = $driver === 'log'
                ? 'تم تسجيل رسالة SMS التجريبية في ملف الـ Log بنجاح (وضع التطوير).'
                : "تم إرسال رسالة SMS التجريبية بنجاح عبر ({$driver}).";

            return response()->json([
                'success'     => true,
                'driver'      => $driver,
                'message_id'  => $result['message_id'] ?? null,
                'segments'    => $result['segments'],
                'encoding'    => $result['encoding'],
                'daily_usage' => $sms->dailyUsage(),
                'daily_limit' => $sms->dailyLimit(),
                'message'     => $label,
            ]);
        }

        return response()->json([
            'success'       => false,
            'driver'        => $driver,
            'segments'      => $result['segments'],
            'encoding'      => $result['encoding'],
            'daily_usage'   => $sms->dailyUsage(),
            'daily_limit'   => $sms->dailyLimit(),
            'limit_reached' => $result['limit_reached'] ?? false,
            'message'       => 'فشل الإرسال: ' . ($result['error'] ?? 'خطأ غير معروف'),
        ], 400);
    }

    /**
     * اختبار إرسال رسالة واتساب عبر الإعدادات المحفوظة (Meta / UltraMsg / Log)
     */
    public function testWhatsAppConnection(Request $request)
    {
        $validated = $request->validate([
            'phone'    => 'required|string|max:30',
            'mode'     => 'nullable|in:template,text',
            'template' => 'nullable|string|max:150',
            'language' => 'nullable|string|max:20',
            'message'  => 'nullable|string|max:1000',
        ]);

        $whatsApp = app(WhatsAppService::class);
        $driver = $whatsApp->driver();

        if (!$whatsApp->isConfigured()) {
            return response()->json([
                'success' => false,
                'driver'  => $driver,
                'message' => "إعدادات مزوّد الواتساب ({$driver}) غير مكتملة. يرجى حفظ البيانات أولاً ثم المحاولة.",
            ], 400);
        }

        $mode = $validated['mode'] ?? 'template';
        $phone = $validated['phone'];
        $message = trim((string) ($validated['message'] ?? ''));

        if ($mode === 'text') {
            $result = $whatsApp->sendText($phone, $message !== '' ? $message : 'رسالة تجريبية من لوحة إعدادات مدارس القيم.');
        } else {
            $template = trim((string) ($validated['template'] ?? '')) ?: 'hello_world';
            $language = trim((string) ($validated['language'] ?? '')) ?: 'en_US';
            $params = $message !== '' ? ['اختبار الإعدادات', $message] : [];
            $result = $whatsApp->sendTemplate($phone, $template, $params, $language);
        }

        if (!empty($result['success'])) {
            $label = $driver === 'log'
                ? 'تم تسجيل الرسالة التجريبية في ملف الـ Log بنجاح (وضع التطوير).'
                : "تم إرسال الرسالة التجريبية بنجاح عبر ({$driver}).";

            return response()->json([
                'success'    => true,
                'driver'     => $driver,
                'message_id' => $result['message_id'] ?? null,
                'message'    => $label,
            ]);
        }

        return response()->json([
            'success'    => false,
            'driver'     => $driver,
            'error_code' => $result['error_code'] ?? null,
            'message'    => 'فشل الإرسال: ' . ($result['error'] ?? 'خطأ غير معروف'),
        ], 400);
    }

    /**
     * فحص الاتصال بالخادم المحلي
     */
    public function testLocalServerConnection(Request $request)
    {
        $request->validate([
            'url' => 'required|url',
            'api_key' => 'nullable|string',
        ]);

        $url = rtrim($request->url, '/');

        try {
            // We set a short timeout of 5 seconds for the test
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $request->api_key,
                'Accept' => 'application/json',
            ])->timeout(5)->get($url);

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'message' => 'تم الاتصال بالخادم بنجاح.'
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'فشل الاتصال: ' . $response->status() . ' ' . $response->reason()
            ], 400);

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            return response()->json([
                'success' => false,
                'message' => 'تعذر الاتصال بالخادم (Timeout/Unreachable).'
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'خطأ غير متوقع: ' . $e->getMessage()
            ], 500);
        }
    }
}
