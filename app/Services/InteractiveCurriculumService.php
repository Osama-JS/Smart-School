<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class InteractiveCurriculumService
{
    public function baseUrl(): string
    {
        return rtrim((string) config('interactive_curriculum.base_url'), '/');
    }

    public function apiKey(): string
    {
        return trim((string) config('interactive_curriculum.api_key'));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->apiKey() !== '';
    }

    public function fetchCatalog(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'لم يتم ضبط إعدادات الربط (SMART_ONLINE_SCHOOL_URL و SMART_ONLINE_SCHOOL_API_KEY) في ملف .env بعد.',
                'curricula' => [],
            ];
        }

        try {
            $response = Http::withToken($this->apiKey())
                ->acceptJson()
                ->timeout(15)
                ->get($this->baseUrl() . '/api/partner/v1/catalog');

            $payload = $response->json() ?? [];
            if (!$response->successful() || ($payload['status'] ?? '') !== 'success') {
                return [
                    'ok' => false,
                    'status' => $response->status(),
                    'message' => $payload['message'] ?? 'تعذر جلب كتالوج المناهج التفاعلية.',
                    'curricula' => [],
                ];
            }

            return [
                'ok' => true,
                'status' => 200,
                'partner' => $payload['partner'] ?? null,
                'curricula' => $payload['curricula'] ?? [],
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 502,
                'message' => 'تعذر الاتصال بمنصة المناهج التفاعلية: ' . $e->getMessage(),
                'curricula' => [],
            ];
        }
    }

    public function requestLaunchUrl(string $externalRef, array $context = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'message' => 'إعدادات الربط مع منصة المناهج التفاعلية غير مكتملة.',
                'launch_url' => null,
            ];
        }

        $body = [
            'external_user_id' => $context['external_user_id'] ?? null,
            'external_user_name' => $context['external_user_name'] ?? null,
            'external_role' => $context['external_role'] ?? 'student',
            'embed' => (bool) ($context['embed'] ?? true),
        ];

        if (str_starts_with($externalRef, 'textbook:')) {
            $body['textbook_id'] = (int) substr($externalRef, strlen('textbook:'));
        } else {
            $body['lesson_slug'] = $externalRef;
        }

        try {
            $response = Http::withToken($this->apiKey())
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl() . '/api/partner/v1/launch-token', $body);

            $payload = $response->json() ?? [];
            if (!$response->successful() || empty($payload['launch_url'])) {
                return [
                    'ok' => false,
                    'message' => $payload['message'] ?? 'تعذر الحصول على رابط فتح المنهج التفاعلي.',
                    'launch_url' => null,
                ];
            }

            return [
                'ok' => true,
                'launch_url' => $payload['launch_url'],
                'expires_at' => $payload['expires_at'] ?? null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'خطأ في الاتصال بمنصة المناهج التفاعلية: ' . $e->getMessage(),
                'launch_url' => null,
            ];
        }
    }
}
