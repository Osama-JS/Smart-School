<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;
use App\Support\NotificationPermissions as NP;

class NotificationPolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission(NP::CREATE) || $user->hasPermission(NP::SEND_DIRECT);
    }

    public function sendDirect(User $user): bool
    {
        return $user->hasPermission(NP::SEND_DIRECT);
    }

    public function sendEmergency(User $user): bool
    {
        return $user->hasPermission(NP::SEND_EMERGENCY);
    }

    public function schedule(User $user): bool
    {
        return $user->hasPermission(NP::SCHEDULE);
    }

    public function targetAudience(User $user, string $targetType, ?string $targetRole = null, bool $multiBranch = false): bool
    {
        if ($multiBranch && !$user->hasPermission(NP::TARGET_MULTI_BRANCH)) {
            return false;
        }

        if ($targetType === 'all') {
            return $user->hasPermission(NP::TARGET_ALL);
        }

        if ($targetType === 'role') {
            if (!$user->hasPermission(NP::TARGET_ROLE)) {
                return false;
            }

            if ($targetRole === 'ولي أمر' && !$user->hasPermission(NP::TARGET_PARENTS)) {
                return false;
            }

            if ($targetRole === 'طالب' && !$user->hasPermission(NP::TARGET_STUDENTS)) {
                return false;
            }

            return true;
        }

        if ($targetType === 'users') {
            return $user->hasPermission(NP::TARGET_USERS);
        }

        return false;
    }

    public function useChannel(User $user, string $channel): bool
    {
        return match ($channel) {
            'in_app' => true,
            'email' => $user->hasPermission(NP::CHANNEL_EMAIL),
            'firebase' => $user->hasPermission(NP::CHANNEL_FIREBASE),
            'whatsapp' => $user->hasPermission(NP::CHANNEL_WHATSAPP),
            'sms' => $user->hasPermission(NP::CHANNEL_SMS) || $user->hasPermission(NP::CHANNEL_WHATSAPP),
            default => false,
        };
    }

    public function usePriorityType(User $user, string $type): bool
    {
        return match ($type) {
            'general' => true,
            'important', 'warning' => $user->hasPermission(NP::PRIORITY_HIGH),
            default => false,
        };
    }

    public function approve(User $user): bool
    {
        return $user->hasPermission(NP::APPROVE) || $user->hasPermission(NP::FINAL_APPROVE);
    }

    public function finalApprove(User $user): bool
    {
        return $user->hasPermission(NP::FINAL_APPROVE);
    }

    public function delegateApproval(User $user): bool
    {
        return $user->hasPermission(NP::DELEGATE_APPROVAL);
    }

    public function viewSentLogs(User $user): bool
    {
        return $user->hasPermission(NP::VIEW_SENT)
            || $user->hasPermission(NP::SEND_DIRECT)
            || $user->hasPermission(NP::VIEW_MONITOR);
    }

    public function viewMonitor(User $user): bool
    {
        return $user->hasPermission(NP::VIEW_MONITOR);
    }

    public function viewDetails(User $user, Notification $notification): bool
    {
        return $this->viewMonitor($user) && $this->withinBranchScope($user, $notification);
    }

    public function recall(User $user, Notification $notification): bool
    {
        return $user->hasPermission(NP::RECALL) && $this->withinBranchScope($user, $notification);
    }

    public function resend(User $user, Notification $notification): bool
    {
        return $user->hasPermission(NP::RESEND) && $this->withinBranchScope($user, $notification);
    }

    public function manageSettings(User $user): bool
    {
        return $user->hasPermission(NP::MANAGE_SETTINGS);
    }

    public function managePolicies(User $user): bool
    {
        return $user->hasPermission(NP::MANAGE_POLICIES);
    }

    public function manageTemplates(User $user): bool
    {
        return $user->hasPermission(NP::MANAGE_TEMPLATES);
    }

    private function withinBranchScope(User $user, Notification $notification): bool
    {
        if ($user->isChairman() || in_array($user->role?->name, ['مدير النظام', 'مدير عام'], true)) {
            return true;
        }

        $notification->loadMissing(['user:id,branch_id', 'sender:id,branch_id']);

        return ($notification->branch_id !== null && (int) $notification->branch_id === (int) $user->branch_id)
            || ($notification->branch_id === null && (
                (int) ($notification->user?->branch_id) === (int) $user->branch_id
                || (int) ($notification->sender?->branch_id) === (int) $user->branch_id
            ));
    }
}
