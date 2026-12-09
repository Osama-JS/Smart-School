<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationAuditLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_SUBMITTED = 'submitted';
    public const ACTION_AUTO_APPROVED = 'auto_approved';
    public const ACTION_STEP_APPROVED = 'step_approved';
    public const ACTION_APPROVED = 'approved';
    public const ACTION_REJECTED = 'rejected';
    public const ACTION_RETURNED = 'returned';
    public const ACTION_ESCALATED = 'escalated';
    public const ACTION_CONTENT_EDITED_BY_APPROVER = 'content_edited_by_approver';
    public const ACTION_APPROVAL_INVALIDATED = 'approval_invalidated';
    public const ACTION_SCHEDULED = 'scheduled';
    public const ACTION_DISPATCHED = 'dispatched';
    public const ACTION_SENT = 'sent';
    public const ACTION_RECALLED = 'recalled';
    public const ACTION_CANCELLED = 'cancelled';
    public const ACTION_EMERGENCY_SENT = 'emergency_sent';

    protected $fillable = [
        'campaign_id',
        'user_id',
        'action',
        'from_status',
        'to_status',
        'meta',
        'ip_address',
        'created_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(NotificationCampaign::class, 'campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
