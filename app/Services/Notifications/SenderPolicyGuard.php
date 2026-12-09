<?php

namespace App\Services\Notifications;

use App\Models\Notification;
use App\Models\NotificationCampaign;
use App\Models\NotificationSenderPolicy;
use App\Models\User;
use App\Support\NotificationPermissions as NP;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SenderPolicyGuard
{
    /**
     * التحقق من صلاحيات المرسل وحدود سياسته
     *
     * @return array{allowed: bool, errors: array<string, string>, policy: ?NotificationSenderPolicy}
     */
    public function validate(User $sender, array $payload, int $estimatedRecipients): array
    {
        $errors = [];
        $policy = NotificationSenderPolicy::forUser($sender);
        $isExecutive = $sender->isChairman() || in_array($sender->role?->name, ['مدير النظام', 'مدير عام'], true);

        $type = (string) ($payload['type'] ?? 'general');
        $targetType = (string) ($payload['target_type'] ?? 'all');
        $targetRole = $payload['target_role'] ?? null;
        $targetPayload = is_array($payload['target_payload'] ?? null) ? $payload['target_payload'] : [];
        $channels = is_array($payload['channels'] ?? null) ? $payload['channels'] : [];
        $isEmergency = !empty($payload['is_emergency']);
        $emergencyReason = trim((string) ($payload['emergency_reason'] ?? ''));
        $scheduledAt = $payload['scheduled_at'] ?? null;

        $enabledChannels = array_keys(array_filter($channels, fn ($v) => (bool) $v));
        if (empty($enabledChannels)) {
            $errors['channels'] = 'يجب اختيار قناة إرسال واحدة على الأقل.';
        }

        if ($isEmergency) {
            if (!$sender->hasPermission(NP::SEND_EMERGENCY)) {
                $errors['is_emergency'] = 'لا تملك صلاحية الإرسال الطارئ.';
            } elseif ($emergencyReason === '') {
                $errors['emergency_reason'] = 'يجب إدخال مبرر واضح للإرسال الطارئ.';
            }
        }

        if (!$isExecutive) {
            $gate = Gate::forUser($sender);

            if (!$gate->allows('create', Notification::class)) {
                $errors['permission'] = 'لا تملك صلاحية إنشاء أو إرسال إشعارات.';
            }

            if (!$gate->allows('usePriorityType', [Notification::class, $type])) {
                $errors['type'] = 'لا تملك صلاحية إرسال إشعار بهذا المستوى من الأهمية.';
            }

            foreach ($enabledChannels as $channel) {
                if (!$gate->allows('useChannel', [Notification::class, $channel])) {
                    $errors['channels'] = "لا تملك صلاحية استخدام قناة ({$channel}).";
                    break;
                }
            }

            if (!empty($scheduledAt) && !$gate->allows('schedule', Notification::class)) {
                $errors['scheduled_at'] = 'لا تملك صلاحية جدولة الإشعارات.';
            }

            if ($targetType === 'own_class_parents') {
                if (!$sender->hasPermission(NP::TARGET_PARENTS)) {
                    $errors['target_type'] = 'لا تملك صلاحية الإرسال لأولياء الأمور.';
                }
            } elseif ($targetType === 'divisions') {
                $audienceGroup = $targetPayload['audience_group'] ?? 'parents';
                if (!$sender->hasPermission(NP::TARGET_PARENTS)) {
                    $errors['target_type'] = 'لا تملك صلاحية الإرسال لأولياء الأمور.';
                } elseif (in_array($audienceGroup, ['students', 'both'], true) && !$sender->hasPermission(NP::TARGET_STUDENTS)) {
                    $errors['target_type'] = 'لا تملك صلاحية الإرسال للطلاب.';
                }
            } elseif ($targetType === 'multi_branch') {
                if (!$sender->hasPermission(NP::TARGET_MULTI_BRANCH)) {
                    $errors['target_type'] = 'لا تملك صلاحية الإرسال لعدة فروع.';
                }
            } elseif ($targetType === 'users' && $policy?->audience_scope === NotificationSenderPolicy::SCOPE_OWN_CLASSES) {
                if (!$sender->hasPermission(NP::TARGET_PARENTS) && !$sender->hasPermission(NP::TARGET_USERS)) {
                    $errors['target_type'] = 'لا تملك صلاحية استهداف هذه الفئة من المستخدمين.';
                }
            } elseif ($targetType === 'all' && $policy?->audience_scope === NotificationSenderPolicy::SCOPE_OWN_SUBORDINATES) {
                if (
                    !$sender->hasPermission(NP::TARGET_USERS)
                    && !$sender->hasPermission(NP::TARGET_ROLE)
                    && !$sender->hasPermission(NP::TARGET_ALL)
                ) {
                    $errors['target_type'] = 'لا تملك صلاحية استهداف التابعين تحت إدارتك.';
                }
            } elseif (!$gate->allows('targetAudience', [Notification::class, $targetType, $targetRole, false])) {
                $errors['target_type'] = 'لا تملك صلاحية استهداف هذه الفئة من المستخدمين.';
            }

            if ($policy) {
                if (!empty($policy->allowed_target_types) && !in_array($targetType, $policy->allowed_target_types, true)) {
                    $errors['target_type'] = 'نوع الجمهور المحدد غير مسموح ضمن سياسة دورك.';
                }

                if ($targetType === 'role' && !empty($policy->allowed_target_roles) && !in_array($targetRole, $policy->allowed_target_roles, true)) {
                    $errors['target_role'] = 'الدور المستهدف غير مسموح ضمن سياسة دورك.';
                }

                if (!empty($policy->allowed_channels)) {
                    foreach ($enabledChannels as $channel) {
                        if (!in_array($channel, $policy->allowed_channels, true)) {
                            $errors['channels'] = "قناة ({$channel}) غير متاحة ضمن سياسة دورك.";
                            break;
                        }
                    }
                }

                if (!empty($policy->allowed_types) && !in_array($type, $policy->allowed_types, true)) {
                    $errors['type'] = 'نوع الإشعار غير مسموح ضمن سياسة دورك.';
                }

                if ($policy->daily_quota !== null && $policy->daily_quota > 0) {
                    $todayCount = NotificationCampaign::where('created_by', $sender->id)
                        ->whereDate('created_at', today())
                        ->whereNotIn('status', [NotificationCampaign::STATUS_DRAFT, NotificationCampaign::STATUS_CANCELLED])
                        ->count();

                    if ($todayCount >= $policy->daily_quota) {
                        $errors['quota'] = "تجاوزت الحد اليومي المسموح لإرسال الإشعارات ({$policy->daily_quota}).";
                    }
                }
            }
        }

        return [
            'allowed' => empty($errors),
            'errors' => $errors,
            'policy' => $policy,
        ];
    }

    public function assertAllowed(User $sender, array $payload, int $estimatedRecipients): ?NotificationSenderPolicy
    {
        $result = $this->validate($sender, $payload, $estimatedRecipients);
        if (!$result['allowed']) {
            throw ValidationException::withMessages($result['errors']);
        }

        return $result['policy'];
    }
}
