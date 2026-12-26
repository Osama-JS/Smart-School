<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDeviceToken extends Model
{
    protected $fillable = [
        'user_id',
        'token',
        'token_hash',
        'platform',
        'device_id',
        'device_name',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }

    /**
     * Register or update a device token for the given user.
     * Reassigns ownership if another user previously used the same physical device token.
     */
    public static function registerForUser(int $userId, string $token, array $meta = []): self
    {
        $trimmed = trim($token);
        $hash = self::hashToken($trimmed);

        $attributes = [
            'user_id' => $userId,
            'token' => $trimmed,
            'last_used_at' => now(),
        ];

        foreach (['platform', 'device_id', 'device_name'] as $field) {
            if (array_key_exists($field, $meta) && $meta[$field] !== null && $meta[$field] !== '') {
                $attributes[$field] = is_string($meta[$field]) ? mb_substr(trim($meta[$field]), 0, $field === 'platform' ? 20 : 191) : $meta[$field];
            }
        }

        return self::updateOrCreate(
            ['token_hash' => $hash],
            $attributes
        );
    }

    /**
     * Remove a dead/unregistered token from user_device_tokens and clear matching users.fcm_token.
     */
    public static function pruneToken(string $token): void
    {
        $trimmed = trim($token);
        if ($trimmed === '') {
            return;
        }

        self::where('token_hash', self::hashToken($trimmed))->delete();

        User::withoutGlobalScope('branch_isolation')
            ->where('fcm_token', $trimmed)
            ->update([
                'fcm_token' => null,
                'fcm_token_updated_at' => now(),
            ]);
    }
}
