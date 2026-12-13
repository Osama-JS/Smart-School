<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeRequestStep extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_request_id',
        'stage',
        'actor_id',
        'decision',
        'notes',
        'signature',
        'decided_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
    ];

    protected $appends = [
        'signature_url',
        'stage_label',
        'decision_label',
    ];

    public function employeeRequest(): BelongsTo
    {
        return $this->belongsTo(EmployeeRequest::class, 'employee_request_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function getSignatureUrlAttribute(): ?string
    {
        return $this->signature ? asset('storage/' . $this->signature) : null;
    }

    public function getStageLabelAttribute(): string
    {
        return EmployeeRequest::STAGE_ACTOR_LABELS[$this->stage] ?? $this->stage;
    }

    public function getDecisionLabelAttribute(): string
    {
        return $this->decision === 'approved' ? 'موافقة' : 'رفض';
    }
}
