<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationApprovalRuleStep extends Model
{
    use \App\Traits\LogsActivity;

    public const TYPE_ROLE = 'role';
    public const TYPE_PERMISSION = 'permission';
    public const TYPE_USER = 'user';
    public const TYPE_DIRECT_MANAGER = 'direct_manager';

    public const MODE_ANY = 'any';
    public const MODE_ALL = 'all';

    public const TIMEOUT_ESCALATE = 'escalate';
    public const TIMEOUT_AUTO_APPROVE = 'auto_approve';
    public const TIMEOUT_AUTO_REJECT = 'auto_reject';
    public const TIMEOUT_NONE = 'none';

    protected $fillable = [
        'approval_rule_id',
        'step_order',
        'title',
        'approver_type',
        'approver_value',
        'decision_mode',
        'sla_hours',
        'timeout_action',
        'escalate_to_type',
        'escalate_to_value',
    ];

    protected $casts = [
        'step_order' => 'integer',
        'sla_hours' => 'integer',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(NotificationApprovalRule::class, 'approval_rule_id');
    }
}
