<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WhatsAppService
{
    public static function encryptSecret(string $plain): string
    {
        return Crypt::encryptString(trim($plain));
    }

    protected function settingValue(string $key, mixed $default = null, bool $encrypted = false): mixed
    {
        try {
            $value = Setting::get($key);
        } catch (\Throwable) {
            return $default;
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return $default;
        }

        if ($encrypted && is_string($value)) {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return $value;
            }
        }

        return $value;
    }

    public function driver(): string
    {
        $raw = $this->settingValue('whatsapp_driver', config('services.whatsapp.driver', 'log'));
        $driver = strtolower(trim((string) $raw));

        return in_array($driver, ['meta', 'ultramsg', 'log'], true) ? $driver : 'log';
    }

    public function defaultCountryCode(): string
    {
        $raw = (string) $this->settingValue(
            'whatsapp_default_country_code',
            config('services.whatsapp.default_country_code', '967')
        );

        return preg_replace('/\D+/', '', $raw) ?: '967';
    }

    public function metaAccessToken(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_access_token',
            config('services.whatsapp.meta.access_token'),
            true
        ));
    }

    public function metaPhoneNumberId(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_phone_number_id',
            config('services.whatsapp.meta.phone_number_id')
        ));
    }

    public function metaApiVersion(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_api_version',
            config('services.whatsapp.meta.api_version', 'v21.0')
        )) ?: 'v21.0';
    }

    public function metaDefaultTemplate(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_default_template',
            config('services.whatsapp.meta.default_template', 'school_notification')
        ));
    }

    public function metaDefaultLanguage(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_default_lang',
            config('services.whatsapp.meta.default_language', 'ar')
        )) ?: 'ar';
    }

    public function metaVerifyToken(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_verify_token',
            config('services.whatsapp.meta.verify_token')
        ));
    }

    public function metaAppSecret(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_meta_app_secret',
            config('services.whatsapp.meta.app_secret'),
            true
        ));
    }

    public function ultraMsgInstanceId(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_ultramsg_instance_id',
            config('services.ultramsg.instance_id')
        ));
    }

    public function ultraMsgToken(): string
    {
        return trim((string) $this->settingValue(
            'whatsapp_ultramsg_token',
            config('services.ultramsg.token'),
            true
        ));
    }

    public function isConfigured(?string $driver = null): bool
    {
        $activeDriver = $driver !== null ? strtolower(trim($driver)) : $this->driver();

        return match ($activeDriver) {
            'log' => true,
            'meta' => $this->metaAccessToken() !== '' && $this->metaPhoneNumberId() !== '',
            'ultramsg' => $this->ultraMsgInstanceId() !== '' && $this->ultraMsgToken() !== '',
            default => false,
        };
    }

    /**
     * توحيد رقم الهاتف للصيغة الدولية بدون "+" (يدعم اليمنية 967 والسعودية 966 والدولية).
     */
    public function normalizePhone(?string $rawPhone): ?string
    {
        if ($rawPhone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $rawPhone);
        if (!is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        $defaultCountryCode = $this->defaultCountryCode();

        if (preg_match('/^7[01378]\d{7}$/', $digits)) {
            $digits = ($defaultCountryCode === '967' ? '967' : $defaultCountryCode) . $digits;
        } elseif (preg_match('/^07[01378]\d{7}$/', $digits)) {
            $digits = ($defaultCountryCode === '967' ? '967' : $defaultCountryCode) . substr($digits, 1);
        } elseif (preg_match('/^05\d{8}$/', $digits)) {
            $digits = '966' . substr($digits, 1);
        }

        $length = strlen($digits);
        if ($length < 9 || $length > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * تنظيف معاملات القوالب النصية وفق قيود Meta Cloud API (يمنع الأسطر الجديدة والتاب والمسافات الطويلة).
     */
    public function sanitizeTemplateParam(string $value): string
    {
        $cleaned = preg_replace('/[\r\n\t]+/u', ' ', $value) ?? $value;
        $cleaned = preg_replace('/ {2,}/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned);

        return mb_substr($cleaned, 0, 1000);
    }

    /**
     * إرسال رسالة قالب معتمد (مطلوب لبدء المحادثات عبر Meta Cloud API خارج نافذة 24 ساعة).
     *
     * @param array<int, mixed> $bodyParams
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    public function sendTemplate(string $rawPhone, string $templateName, array $bodyParams = [], ?string $language = null): array
    {
        $driver = $this->driver();
        $to = $this->normalizePhone($rawPhone);

        if ($to === null) {
            return $this->result(false, $driver, null, null, 'رقم الهاتف غير صالح', null);
        }

        $templateName = trim($templateName);
        if ($templateName === '') {
            return $this->result(false, $driver, $to, null, 'اسم قالب الواتساب غير محدد', null);
        }

        $lang = trim((string) ($language ?: $this->metaDefaultLanguage()));
        $sanitizedParams = array_map(
            fn ($v) => $this->sanitizeTemplateParam((string) $v),
            array_values($bodyParams)
        );

        if ($driver === 'log') {
            $messageId = 'log-' . Str::uuid()->toString();
            Log::info('[WHATSAPP LOG][TEMPLATE]', [
                'to' => $to,
                'template' => $templateName,
                'language' => $lang,
                'parameters' => $sanitizedParams,
                'message_id' => $messageId,
            ]);

            return $this->result(true, 'log', $to, $messageId, null, null);
        }

        if ($driver === 'ultramsg') {
            $fallbackText = trim($templateName . (!empty($sanitizedParams) ? ': ' . implode(' - ', $sanitizedParams) : ''));

            return $this->sendViaUltraMsg($to, $fallbackText);
        }

        return $this->sendTemplateViaMeta($to, $templateName, $sanitizedParams, $lang);
    }

    /**
     * إرسال رسالة نصية مباشرة (تعمل داخل نافذة 24 ساعة في Meta، أو عبر UltraMsg/Log).
     *
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    public function sendText(string $rawPhone, string $message): array
    {
        $driver = $this->driver();
        $to = $this->normalizePhone($rawPhone);

        if ($to === null) {
            return $this->result(false, $driver, null, null, 'رقم الهاتف غير صالح', null);
        }

        $body = trim($message);
        if ($body === '') {
            return $this->result(false, $driver, $to, null, 'نص رسالة الواتساب فارغ', null);
        }

        if ($driver === 'log') {
            $messageId = 'log-' . Str::uuid()->toString();
            Log::info('[WHATSAPP LOG][TEXT]', [
                'to' => $to,
                'message' => $body,
                'message_id' => $messageId,
            ]);

            return $this->result(true, 'log', $to, $messageId, null, null);
        }

        if ($driver === 'ultramsg') {
            return $this->sendViaUltraMsg($to, $body);
        }

        return $this->sendTextViaMeta($to, $body);
    }

    /**
     * الواجهة الموحدة للاستخدام في الخدمات والحملات والقنوات.
     *
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    public function sendMessage(
        string $rawPhone,
        string $message,
        ?string $recipientName = null,
        ?string $templateName = null,
        bool $forceText = false
    ): array {
        $driver = $this->driver();

        if ($driver === 'meta' && !$forceText) {
            $resolvedTemplate = trim((string) ($templateName ?: $this->metaDefaultTemplate()));
            if ($resolvedTemplate !== '') {
                $nameParam = trim((string) ($recipientName ?: 'ولي الأمر / الموظف'));

                return $this->sendTemplate($rawPhone, $resolvedTemplate, [$nameParam, $message]);
            }
        }

        return $this->sendText($rawPhone, $message);
    }

    /**
     * @param array<int, string> $sanitizedParams
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    private function sendTemplateViaMeta(string $to, string $templateName, array $sanitizedParams, string $language): array
    {
        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];

        if (!empty($sanitizedParams)) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    fn (string $value) => ['type' => 'text', 'text' => $value],
                    $sanitizedParams
                ),
            ]];
        }

        return $this->postToMeta($to, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ]);
    }

    /**
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    private function sendTextViaMeta(string $to, string $message): array
    {
        return $this->postToMeta($to, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => mb_substr($message, 0, 4096),
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    private function postToMeta(string $to, array $payload): array
    {
        if (!$this->isConfigured('meta')) {
            return $this->result(false, 'meta', $to, null, 'إعدادات Meta WhatsApp Cloud API غير مكتملة', null);
        }

        $accessToken = $this->metaAccessToken();
        $phoneNumberId = $this->metaPhoneNumberId();
        $apiVersion = $this->metaApiVersion();
        $timeout = max(5, (int) config('services.whatsapp.timeout', 15));

        $url = "https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}/messages";

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout($timeout)
                ->post($url, $payload);

            $data = $response->json();

            if ($response->successful()) {
                $messageId = is_array($data) ? ($data['messages'][0]['id'] ?? null) : null;

                return $this->result(true, 'meta', $to, is_string($messageId) ? $messageId : null, null, null);
            }

            $errorCode = is_array($data) && isset($data['error']['code']) ? (int) $data['error']['code'] : null;
            $errorMessage = is_array($data) && isset($data['error']['message'])
                ? (string) $data['error']['message']
                : ('HTTP ' . $response->status() . ': ' . $response->body());

            Log::error('Meta WhatsApp Cloud API failed', [
                'to' => $to,
                'status' => $response->status(),
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
            ]);

            return $this->result(false, 'meta', $to, null, $errorMessage, $errorCode);
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp Cloud API exception', [
                'to' => $to,
                'exception' => $e->getMessage(),
            ]);

            return $this->result(false, 'meta', $to, null, $e->getMessage(), null);
        }
    }

    /**
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    private function sendViaUltraMsg(string $to, string $message): array
    {
        if (!$this->isConfigured('ultramsg')) {
            return $this->result(false, 'ultramsg', $to, null, 'إعدادات UltraMsg غير مكتملة', null);
        }

        $instanceId = $this->ultraMsgInstanceId();
        $token = $this->ultraMsgToken();
        $timeout = max(5, (int) config('services.whatsapp.timeout', 15));
        $apiUrl = "https://api.ultramsg.com/{$instanceId}/messages/chat";

        try {
            $response = Http::timeout($timeout)->post($apiUrl, [
                'token' => $token,
                'to' => $to,
                'body' => $message,
            ]);

            $data = $response->json();

            if ($response->successful()) {
                $messageId = is_array($data) && isset($data['id']) ? (string) $data['id'] : null;

                return $this->result(true, 'ultramsg', $to, $messageId, null, null);
            }

            $errorMessage = is_array($data) && isset($data['error'])
                ? (is_string($data['error']) ? $data['error'] : json_encode($data['error'], JSON_UNESCAPED_UNICODE))
                : ('HTTP ' . $response->status() . ': ' . $response->body());

            Log::error('UltraMsg WhatsApp API failed', [
                'to' => $to,
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);

            return $this->result(false, 'ultramsg', $to, null, $errorMessage, null);
        } catch (\Throwable $e) {
            Log::error('UltraMsg WhatsApp API exception', [
                'to' => $to,
                'exception' => $e->getMessage(),
            ]);

            return $this->result(false, 'ultramsg', $to, null, $e->getMessage(), null);
        }
    }

    /**
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    private function result(
        bool $success,
        string $driver,
        ?string $to,
        ?string $messageId,
        ?string $error,
        ?int $errorCode
    ): array {
        return [
            'success' => $success,
            'driver' => $driver,
            'to' => $to,
            'message_id' => $messageId,
            'error' => $error,
            'error_code' => $errorCode,
        ];
    }
}
