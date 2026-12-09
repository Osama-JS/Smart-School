<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationSenderPolicy extends Model
{
    use \App\Traits\LogsActivity;

    public const SCOPE_BRANCH = 'branch';
    public const SCOPE_OWN_CLASSES = 'own_classes';
    public const SCOPE_OWN_DEPARTMENT = 'own_department';
    public const SCOPE_OWN_SUBORDINATES = 'own_subordinates';
    public const SCOPE_ALL_BRANCHES = 'all_branches';

    public const APPROVAL_ALWAYS = 'always';
    public const APPROVAL_BY_RULES = 'by_rules';
    public const APPROVAL_NEVER = 'never';

    protected $fillable = [
        'role_id',
        'allowed_target_types',
        'allowed_target_roles',
        'audience_scope',
        'allowed_channels',
        'allowed_types',
        'max_recipients_without_approval',
        'daily_quota',
        'requires_approval',
        'is_active',
    ];

    protected $casts = [
        'allowed_target_types' => 'array',
        'allowed_target_roles' => 'array',
        'allowed_channels' => 'array',
        'allowed_types' => 'array',
        'max_recipients_without_approval' => 'integer',
        'daily_quota' => 'integer',
        'is_active' => 'boolean',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public static function forUser(User $user): ?self
    {
        if (!$user->role_id) {
            return null;
        }

        return static::where('role_id', $user->role_id)
            ->where('is_active', true)
            ->first();
    }
}
