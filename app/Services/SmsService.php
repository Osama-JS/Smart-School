<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SmsService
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
        $raw = $this->settingValue('sms_driver', config('services.sms.driver', 'log'));
        $driver = strtolower(trim((string) $raw));

        return in_array($driver, ['log', 'android_gateway', 'traccar', 'generic_http'], true) ? $driver : 'log';
    }

    public function defaultCountryCode(): string
    {
        $raw = (string) $this->settingValue(
            'sms_default_country_code',
            config('services.sms.default_country_code', '967')
        );

        return preg_replace('/\D+/', '', $raw) ?: '967';
    }

    public function dailyLimit(): int
    {
        $raw = $this->settingValue('sms_daily_limit', config('services.sms.daily_limit', 200));

        return max(0, (int) $raw);
    }

    public function throttleSeconds(): int
    {
        $raw = $this->settingValue('sms_throttle_seconds', config('services.sms.throttle_seconds', 4));

        return max(0, min(60, (int) $raw));
    }

    public function androidGatewayUrl(): string
    {
        return trim((string) $this->settingValue(
            'sms_android_gateway_url',
            config('services.sms.android_gateway.url')
        ));
    }

    public function androidGatewayUsername(): string
    {
        return trim((string) $this->settingValue(
            'sms_android_gateway_username',
            config('services.sms.android_gateway.username')
        ));
    }

    public function androidGatewayPassword(): string
    {
        return trim((string) $this->settingValue(
            'sms_android_gateway_password',
            config('services.sms.android_gateway.password'),
            true
        ));
    }

    public function traccarUrl(): string
    {
        return trim((string) $this->settingValue(
            'sms_traccar_url',
            config('services.sms.traccar.url')
        ));
    }

    public function traccarToken(): string
    {
        return trim((string) $this->settingValue(
            'sms_traccar_token',
            config('services.sms.traccar.token'),
            true
        ));
    }

    public function genericGatewayUrl(): string
    {
        return trim((string) $this->settingValue(
            'sms_gateway_url',
            config('services.sms.gateway_url')
        ));
    }

    public function genericApiKey(): string
    {
        return trim((string) $this->settingValue(
            'sms_api_key',
            config('services.sms.api_key'),
            true
        ));
    }

    public function senderId(): string
    {
        return trim((string) $this->settingValue(
            'sms_sender_id',
            config('services.sms.sender_id', 'Alqiam')
        ));
    }

    public function isConfigured(?string $driver = null): bool
    {
        $activeDriver = $driver !== null ? strtolower(trim($driver)) : $this->driver();

        return match ($activeDriver) {
            'log' => true,
            'android_gateway' => $this->androidGatewayUrl() !== ''
                && $this->androidGatewayUsername() !== ''
                && $this->androidGatewayPassword() !== '',
            'traccar' => $this->traccarUrl() !== '' && $this->traccarToken() !== '',
            'generic_http' => $this->genericGatewayUrl() !== '',
            default => false,
        };
    }

    /**
     * توحيد رقم الهاتف للصيغة الدولية المسبوقة بـ "+" (مثلاً +967771234567).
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

        return '+' . $digits;
    }

    /**
     * حساب عدد الحروف والأجزاء (Segments) بدقة للرسائل العربية (UCS-2) والإنجليزية (GSM-7).
     *
     * @return array{length: int, segments: int, encoding: string, max_single: int, max_multi: int}
     */
    public function calculateSegments(string $message): array
    {
        $length = mb_strlen($message, 'UTF-8');
        // أي حرف غير قياسي ضمن مجموعة ASCII/GSM-7 الأساسية يُعامل كـ UCS-2 (العربية وغيرها)
        $isUnicode = preg_match('/[^\x20-\x7E\r\n]/u', $message) === 1;

        if ($isUnicode) {
            $maxSingle = 70;
            $maxMulti = 67;
            $encoding = 'UCS-2';
        } else {
            $maxSingle = 160;
            $maxMulti = 153;
            $encoding = 'GSM-7';
        }

        $segments = $length === 0
            ? 0
            : ($length <= $maxSingle ? 1 : (int) ceil($length / $maxMulti));

        return [
            'length' => $length,
            'segments' => $segments,
            'encoding' => $encoding,
            'max_single' => $maxSingle,
            'max_multi' => $maxMulti,
        ];
    }

    public function dailyUsageCacheKey(): string
    {
        return 'sms_daily_usage_' . now()->format('Y-m-d');
    }

    public function dailyUsage(): int
    {
        try {
            return max(0, (int) Cache::get($this->dailyUsageCacheKey(), 0));
        } catch (\Throwable) {
            return 0;
        }
    }

    public function remainingDailyQuota(): ?int
    {
        $limit = $this->dailyLimit();
        if ($limit === 0) {
            return null;
        }

        return max(0, $limit - $this->dailyUsage());
    }

    public function incrementDailyUsage(int $amount = 1): int
    {
        $amount = max(1, $amount);
        $key = $this->dailyUsageCacheKey();
        $expiresAt = now()->endOfDay()->addHour();

        try {
            $current = max(0, (int) Cache::get($key, 0));
            $next = $current + $amount;
            Cache::put($key, $next, $expiresAt);

            return $next;
        } catch (\Throwable) {
            return 0;
        }
    }

    public function resetDailyUsage(): void
    {
        try {
            Cache::forget($this->dailyUsageCacheKey());
        } catch (\Throwable) {
        }
    }

    /**
     * إرسال رسالة SMS عبر المزوّد المفعّل مع حماية السقف اليومي للشريحة.
     *
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    public function send(string $rawPhone, string $message, bool $respectDailyLimit = true): array
    {
        $driver = $this->driver();
        $to = $this->normalizePhone($rawPhone);
        $body = trim($message);
        $stats = $this->calculateSegments($body);

        if ($to === null) {
            return $this->result(false, $driver, null, null, $stats, 'رقم الهاتف غير صالح', false);
        }

        if ($body === '') {
            return $this->result(false, $driver, $to, null, $stats, 'نص رسالة SMS فارغ', false);
        }

        $dailyLimit = $this->dailyLimit();
        if ($respectDailyLimit && $dailyLimit > 0 && $this->dailyUsage() >= $dailyLimit) {
            Log::warning('SMS daily limit reached', [
                'driver' => $driver,
                'to' => $to,
                'daily_limit' => $dailyLimit,
                'daily_usage' => $this->dailyUsage(),
            ]);

            return $this->result(
                false,
                $driver,
                $to,
                null,
                $stats,
                'تم بلوغ السقف اليومي لرسائل SMS لحماية الشريحة',
                true
            );
        }

        if (!$this->isConfigured($driver)) {
            return $this->result(
                false,
                $driver,
                $to,
                null,
                $stats,
                "إعدادات مزوّد SMS ({$driver}) غير مكتملة",
                false
            );
        }

        $response = match ($driver) {
            'log' => $this->sendViaLog($to, $body, $stats),
            'android_gateway' => $this->sendViaAndroidGateway($to, $body, $stats),
            'traccar' => $this->sendViaTraccar($to, $body, $stats),
            'generic_http' => $this->sendViaGenericHttp($to, $body, $stats),
            default => $this->result(false, $driver, $to, null, $stats, "مزوّد SMS غير مدعوم: {$driver}", false),
        };

        if (!empty($response['success'])) {
            $this->incrementDailyUsage(1);
        }

        return $response;
    }

    /**
     * @param array{length: int, segments: int, encoding: string, max_single: int, max_multi: int} $stats
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    private function sendViaLog(string $to, string $body, array $stats): array
    {
        $messageId = 'sms-log-' . Str::uuid()->toString();
        Log::info('[SMS LOG]', [
            'to' => $to,
            'message' => $body,
            'segments' => $stats['segments'],
            'encoding' => $stats['encoding'],
            'message_id' => $messageId,
        ]);

        return $this->result(true, 'log', $to, $messageId, $stats, null, false);
    }

    /**
     * إرسال عبر تطبيق SMS Gateway for Android (capcom6).
     *
     * @param array{length: int, segments: int, encoding: string, max_single: int, max_multi: int} $stats
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    private function sendViaAndroidGateway(string $to, string $body, array $stats): array
    {
        $baseUrl = rtrim($this->androidGatewayUrl(), '/');
        if (str_ends_with($baseUrl, '/message') || str_ends_with($baseUrl, '/messages')) {
            $endpoint = $baseUrl;
        } else {
            $endpoint = $baseUrl . '/messages';
        }

        $username = $this->androidGatewayUsername();
        $password = $this->androidGatewayPassword();
        $timeout = max(5, (int) config('services.sms.timeout', 15));

        try {
            $response = Http::withBasicAuth($username, $password)
                ->acceptJson()
                ->timeout($timeout)
                ->post($endpoint, [
                    'message' => $body,
                    'phoneNumbers' => [$to],
                ]);

            $data = $response->json();

            if ($response->successful()) {
                $messageId = is_array($data) && isset($data['id']) ? (string) $data['id'] : null;

                return $this->result(true, 'android_gateway', $to, $messageId, $stats, null, false);
            }

            $errorMessage = is_array($data) && isset($data['message'])
                ? (string) $data['message']
                : ('HTTP ' . $response->status() . ': ' . $response->body());

            Log::error('Android SMS Gateway failed', [
                'to' => $to,
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);

            return $this->result(false, 'android_gateway', $to, null, $stats, $errorMessage, false);
        } catch (\Throwable $e) {
            Log::error('Android SMS Gateway exception', [
                'to' => $to,
                'exception' => $e->getMessage(),
            ]);

            return $this->result(false, 'android_gateway', $to, null, $stats, $e->getMessage(), false);
        }
    }

    /**
     * إرسال عبر تطبيق Traccar SMS Gateway.
     *
     * @param array{length: int, segments: int, encoding: string, max_single: int, max_multi: int} $stats
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    private function sendViaTraccar(string $to, string $body, array $stats): array
    {
        $url = $this->traccarUrl();
        $token = $this->traccarToken();
        $timeout = max(5, (int) config('services.sms.timeout', 15));

        try {
            $response = Http::withHeaders(['Authorization' => $token])
                ->acceptJson()
                ->timeout($timeout)
                ->post($url, [
                    'to' => $to,
                    'message' => $body,
                ]);

            $data = $response->json();

            if ($response->successful()) {
                $messageId = is_array($data) && isset($data['id']) ? (string) $data['id'] : null;

                return $this->result(true, 'traccar', $to, $messageId, $stats, null, false);
            }

            $errorMessage = is_array($data) && isset($data['message'])
                ? (string) $data['message']
                : ('HTTP ' . $response->status() . ': ' . $response->body());

            Log::error('Traccar SMS Gateway failed', [
                'to' => $to,
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);

            return $this->result(false, 'traccar', $to, null, $stats, $errorMessage, false);
        } catch (\Throwable $e) {
            Log::error('Traccar SMS Gateway exception', [
                'to' => $to,
                'exception' => $e->getMessage(),
            ]);

            return $this->result(false, 'traccar', $to, null, $stats, $e->getMessage(), false);
        }
    }

    /**
     * إرسال عبر أي مزوّد SMS HTTP محلي عام.
     *
     * @param array{length: int, segments: int, encoding: string, max_single: int, max_multi: int} $stats
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    private function sendViaGenericHttp(string $to, string $body, array $stats): array
    {
        $url = $this->genericGatewayUrl();
        $apiKey = $this->genericApiKey();
        $senderId = $this->senderId();
        $timeout = max(5, (int) config('services.sms.timeout', 15));

        $headers = [];
        if ($apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }

        try {
            $response = Http::withHeaders($headers)
                ->acceptJson()
                ->timeout($timeout)
                ->post($url, array_filter([
                    'to' => $to,
                    'message' => $body,
                    'sender_id' => $senderId !== '' ? $senderId : null,
                    'api_key' => $apiKey !== '' ? $apiKey : null,
                ], fn ($v) => $v !== null));

            $data = $response->json();

            if ($response->successful()) {
                $messageId = is_array($data)
                    ? (isset($data['message_id']) ? (string) $data['message_id'] : (isset($data['id']) ? (string) $data['id'] : null))
                    : null;

                return $this->result(true, 'generic_http', $to, $messageId, $stats, null, false);
            }

            $errorMessage = is_array($data) && isset($data['message'])
                ? (string) $data['message']
                : ('HTTP ' . $response->status() . ': ' . $response->body());

            Log::error('Generic HTTP SMS Gateway failed', [
                'to' => $to,
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);

            return $this->result(false, 'generic_http', $to, null, $stats, $errorMessage, false);
        } catch (\Throwable $e) {
            Log::error('Generic HTTP SMS Gateway exception', [
                'to' => $to,
                'exception' => $e->getMessage(),
            ]);

            return $this->result(false, 'generic_http', $to, null, $stats, $e->getMessage(), false);
        }
    }

    /**
     * @param array{length: int, segments: int, encoding: string, max_single: int, max_multi: int} $stats
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    private function result(
        bool $success,
        string $driver,
        ?string $to,
        ?string $messageId,
        array $stats,
        ?string $error,
        bool $limitReached
    ): array {
        return [
            'success' => $success,
            'driver' => $driver,
            'to' => $to,
            'message_id' => $messageId,
            'segments' => $stats['segments'],
            'encoding' => $stats['encoding'],
            'error' => $error,
            'limit_reached' => $limitReached,
        ];
    }
}
