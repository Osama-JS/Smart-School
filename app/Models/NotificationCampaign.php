<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationCampaign extends Model
{
    use \App\Traits\LogsActivity;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT = 'sent';
    public const STATUS_PARTIALLY_FAILED = 'partially_failed';
    public const STATUS_RECALLED = 'recalled';
    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AUTOMATIC = 'automatic';

    protected $fillable = [
        'branch_id',
        'created_by',
        'source',
        'auto_type_key',
        'template_id',
        'title',
        'message',
        'type',
        'target_type',
        'target_role',
        'target_payload',
        'channels',
        'status',
        'estimated_recipients',
        'content_hash',
        'approval_rule_id',
        'current_step',
        'is_emergency',
        'emergency_reason',
        'emergency_reviewed_by',
        'emergency_reviewed_at',
        'scheduled_at',
        'submitted_at',
        'approved_at',
        'sent_at',
        'recalled_at',
        'recalled_by',
        'recall_reason',
    ];

    protected $casts = [
        'target_payload' => 'array',
        'channels' => 'array',
        'estimated_recipients' => 'integer',
        'current_step' => 'integer',
        'is_emergency' => 'boolean',
        'emergency_reviewed_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'recalled_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_id');
    }

    public function approvalRule(): BelongsTo
    {
        return $this->belongsTo(NotificationApprovalRule::class, 'approval_rule_id');
    }

    public function approvalSteps(): HasMany
    {
        return $this->hasMany(NotificationApprovalStep::class, 'campaign_id')
            ->orderBy('step_order');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(NotificationAuditLog::class, 'campaign_id')
            ->orderBy('id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'campaign_id');
    }

    public function publishedNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'campaign_id');
    }

    public function recalledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recalled_by');
    }

    public function emergencyReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emergency_reviewed_by');
    }

    /**
     * بصمة محتوى حتمية لاكتشاف أي تعديل بعد تقديم الطلب للاعتماد
     */
    public function computeContentHash(): string
    {
        $payload = $this->target_payload ?? [];
        if (is_array($payload)) {
            ksort($payload);
        }

        $channels = $this->channels ?? [];
        if (is_array($channels)) {
            ksort($channels);
        }

        $normalized = [
            'title' => (string) $this->title,
            'message' => (string) $this->message,
            'type' => (string) $this->type,
            'target_type' => (string) $this->target_type,
            'target_role' => $this->target_role !== null ? (string) $this->target_role : null,
            'target_payload' => $payload,
            'channels' => $channels,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
        ];

        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function scopeForBranch(Builder $query, ?int $branchId): Builder
    {
        return $branchId !== null ? $query->where('branch_id', $branchId) : $query;
    }

    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_APPROVAL);
    }

    public function scopeDueToSend(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now());
    }
}
