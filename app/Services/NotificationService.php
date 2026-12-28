<?php

namespace App\Services;

use App\Models\Notification as AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use App\Mail\SystemNotificationMail;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * إرسال إشعار داخلي (يحفظ في قاعدة البيانات)
     */
    public function sendInternalNotification($userId, $title, $message, $type = 'general', $senderId = null)
    {
        return AppNotification::create([
            'user_id'   => $userId,
            'sender_id' => $senderId,
            'title'     => $title,
            'message'   => $message,
            'type'      => $type,
            'is_read'   => false,
        ]);
    }

    /**
     * إرسال إشعار عام (Broadcast)
     */
    public function sendBroadcastNotification($title, $message, $type = 'general', $senderId = null, $branchId = null, $targetType = 'all', $targetRole = null, $targetUsers = null)
    {
        return AppNotification::create([
            'user_id'      => null, // Null means broadcast
            'sender_id'    => $senderId,
            'branch_id'    => $branchId,
            'title'        => $title,
            'message'      => $message,
            'type'         => $type,
            'target_type'  => $targetType,
            'target_role'  => $targetRole,
            'target_users' => $targetUsers, // JSON array of user IDs if target_type == 'users'
            'is_read'      => false,
        ]);
    }

    /**
     * إرسال بريد إلكتروني
     */
    public function sendEmailNotification(User $user, $title, $message, $actionText = null, $actionUrl = null)
    {
        try {
            Mail::to($user->email)->send(new SystemNotificationMail($user, $title, $message, $actionText, $actionUrl));
            return true;
        } catch (\Exception $e) {
            Log::error('فشل إرسال البريد الإلكتروني: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * إرسال إشعار دفع عبر فايربيس (Firebase Cloud Messaging HTTP v1 API)
     * يدعم تمرير كائن User أو FCM Token نصي مباشرة
     */
    public function sendFirebaseNotification($userOrToken, $title, $body, $data = [])
    {
        if (is_string($userOrToken)) {
            $trimmed = trim($userOrToken);
            $tokens = $trimmed !== '' ? [$trimmed] : [];
        } elseif ($userOrToken instanceof User) {
            $tokens = $userOrToken->allFcmTokens();
        } else {
            $legacy = is_object($userOrToken) ? ($userOrToken->fcm_token ?? null) : null;
            $tokens = is_string($legacy) && trim($legacy) !== '' ? [trim($legacy)] : [];
        }

        if (empty($tokens)) {
            return false;
        }

        try {
            // التحقق من وجود ملف حساب الخدمة Service Account JSON
            $credentialsPath = $this->getFirebaseCredentialsPath();
            if (!$credentialsPath || !file_exists($credentialsPath)) {
                Log::warning('ملف إعدادات فايربيس (Service Account JSON) غير موجود في المسارات المحددة.');
                return false;
            }

            $serviceAccount = json_decode(file_get_contents($credentialsPath), true);
            if (!$serviceAccount || empty($serviceAccount['project_id']) || empty($serviceAccount['private_key'])) {
                Log::error('ملف إعدادات فايربيس غير صالح أو تنقصه المفاتيح الأساسية.');
                return false;
            }

            // توليد Google OAuth2 Access Token مرة واحدة لجميع الأجهزة
            $accessToken = $this->getGoogleAccessToken($serviceAccount);
            if (!$accessToken) {
                Log::error('فشل في توليد Google Access Token لفايربيس.');
                return false;
            }

            $projectId = $serviceAccount['project_id'];
            $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            $stringData = [];
            if (!empty($data) && is_array($data)) {
                foreach ($data as $k => $v) {
                    $stringData[(string)$k] = is_array($v) ? json_encode($v) : (string)$v;
                }
            }

            $recipientName = is_object($userOrToken)
                ? ($userOrToken->name . " ({$userOrToken->id})")
                : substr($tokens[0], 0, 15) . '...';

            $anySuccess = false;

            foreach ($tokens as $token) {
                $message = [
                    'token' => (string)$token,
                    'notification' => [
                        'title' => (string)$title,
                        'body'  => (string)$body,
                    ],
                    'android' => [
                        'priority' => 'HIGH',
                        'notification' => [
                            'channel_id' => 'high_importance_channel',
                            'sound' => 'default',
                            'default_vibrate_timings' => true,
                            'default_sound' => true,
                        ],
                    ],
                    'apns' => [
                        'payload' => [
                            'aps' => [
                                'sound' => 'default',
                                'badge' => 1,
                                'content-available' => 1,
                            ],
                        ],
                    ],
                ];

                if (!empty($stringData)) {
                    $message['data'] = $stringData;
                }

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json; UTF-8',
                ]);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['message' => $message]));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

                $response = curl_exec($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode >= 200 && $httpCode < 300) {
                    $anySuccess = true;
                    Log::info("تم إرسال إشعار FCM بنجاح للمستلم: {$recipientName}");
                } else {
                    Log::error("فشل إرسال إشعار FCM (كود: {$httpCode}): " . $response);
                    $this->handleFirebaseErrorResponse((string) $token, $httpCode, is_string($response) ? $response : null);
                }
            }

            return $anySuccess;
        } catch (\Exception $e) {
            Log::error('خطأ أثناء إرسال إشعار فايربيس: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * تنظيف التوكنات المنتهية أو غير الصالحة تلقائياً عند رد خطأ من FCM
     */
    public function handleFirebaseErrorResponse(string $token, int $httpCode, ?string $responseBody): bool
    {
        $shouldPrune = $httpCode === 404;

        if (!$shouldPrune && is_string($responseBody) && $responseBody !== '') {
            $decoded = json_decode($responseBody, true);
            $status = strtoupper((string) ($decoded['error']['status'] ?? ''));
            $message = strtolower((string) ($decoded['error']['message'] ?? $responseBody));

            if (in_array($status, ['UNREGISTERED', 'NOT_FOUND'], true)) {
                $shouldPrune = true;
            } elseif (str_contains($message, 'unregistered') || str_contains($message, 'registration-token-not-registered') || str_contains($message, 'not a valid fcm registration token')) {
                $shouldPrune = true;
            } else {
                foreach (($decoded['error']['details'] ?? []) as $detail) {
                    $code = strtoupper((string) ($detail['errorCode'] ?? ''));
                    if (in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
                        $shouldPrune = true;
                        break;
                    }
                }
            }
        }

        if ($shouldPrune) {
            \App\Models\UserDeviceToken::pruneToken($token);
            Log::info('تم حذف رمز FCM منتهي الصلاحية تلقائياً: ' . substr($token, 0, 15) . '...');
            return true;
        }

        return false;
    }

    /**
     * البحث عن مسار ملف Service Account الخاص بـ Firebase
     */
    private function getFirebaseCredentialsPath()
    {
        $possiblePaths = [
            base_path(env('FIREBASE_CREDENTIALS', 'storage/firebase-service-account.json')),
            storage_path('firebase-service-account.json'),
            storage_path('app/firebase/service_account.json'),
            storage_path('app/firebase/serviceAccountKey.json'),
            base_path('firebase-service-account.json'),
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * توليد Access Token لـ Google API عبر Service Account JWT
     */
    private function getGoogleAccessToken(array $serviceAccount)
    {
        $cacheKey = 'fcm_google_access_token_' . md5($serviceAccount['client_email']);
        $cachedToken = cache($cacheKey);
        if ($cachedToken) {
            return $cachedToken;
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claimSet = $this->base64UrlEncode(json_encode([
            'iss'   => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'exp'   => $now + 3600,
            'iat'   => $now,
        ]));

        $rawHeaderAndPayload = $header . '.' . $claimSet;
        $privateKey = openssl_pkey_get_private($serviceAccount['private_key']);
        if (!$privateKey) {
            return null;
        }

        $signature = '';
        openssl_sign($rawHeaderAndPayload, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        $jwt = $rawHeaderAndPayload . '.' . $this->base64UrlEncode($signature);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $result = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($result, true);
        if (!empty($data['access_token'])) {
            cache([$cacheKey => $data['access_token']], now()->addMinutes(50));
            return $data['access_token'];
        }

        return null;
    }

    /**
     * تشفير Base64URL متوافق مع معايير JWT (RFC 7519)
     */
    private function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * إرسال إشعار شامل (داخلي + فايربيس + إيميل اختياري)
     */
    public function sendComprehensiveNotification(User $user, $title, $message, $type = 'general', $sendEmail = false, $senderId = null)
    {
        // 1. داخلي
        $this->sendInternalNotification($user->id, $title, $message, $type, $senderId);

        // 2. فايربيس
        $this->sendFirebaseNotification($user, $title, $message, ['type' => $type]);

        // 3. إيميل (اختياري)
        if ($sendEmail && $user->email) {
            $this->sendEmailNotification($user, $title, $message);
        }
    }

    /**
     * إرسال رسالة واتساب عبر الخدمة الموحدة (Meta Cloud API / UltraMsg / Log)
     */
    public function sendWhatsappNotification(User $user, $message, ?string $templateName = null): bool
    {
        return (bool) ($this->sendWhatsappDetailed($user, (string) $message, $templateName)['success'] ?? false);
    }

    /**
     * إرسال رسالة واتساب مع إرجاع التفاصيل الكاملة (النجاح، معرف الرسالة، سبب الفشل الدقيق)
     *
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, error: ?string, error_code: ?int}
     */
    public function sendWhatsappDetailed(User $user, string $message, ?string $templateName = null): array
    {
        $whatsApp = app(WhatsAppService::class);
        $phone = (string) ($user->phone ?? '');

        if (trim($phone) === '') {
            return [
                'success' => false,
                'driver' => $whatsApp->driver(),
                'to' => null,
                'message_id' => null,
                'error' => 'لا يوجد رقم هاتف',
                'error_code' => null,
            ];
        }

        return $whatsApp->sendMessage($phone, $message, $user->name ?? null, $templateName);
    }

    /**
     * إرسال رسالة نصية SMS عبر الخدمة الموحدة (Android Gateway / Traccar / Generic HTTP / Log)
     */
    public function sendSmsNotification(User $user, string $message): bool
    {
        return (bool) ($this->sendSmsDetailed($user, $message)['success'] ?? false);
    }

    /**
     * إرسال رسالة SMS مع إرجاع التفاصيل الكاملة (النجاح، معرف الرسالة، الأجزاء، سبب الفشل الدقيق)
     *
     * @return array{success: bool, driver: string, to: ?string, message_id: ?string, segments: int, encoding: string, error: ?string, limit_reached: bool}
     */
    public function sendSmsDetailed(User $user, string $message): array
    {
        $sms = app(SmsService::class);
        $phone = (string) ($user->phone ?? '');

        if (trim($phone) === '') {
            $stats = $sms->calculateSegments($message);

            return [
                'success' => false,
                'driver' => $sms->driver(),
                'to' => null,
                'message_id' => null,
                'segments' => $stats['segments'],
                'encoding' => $stats['encoding'],
                'error' => 'لا يوجد رقم هاتف',
                'limit_reached' => false,
            ];
        }

        return $sms->send($phone, $message);
    }
}
