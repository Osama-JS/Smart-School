<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeRequest extends Model
{
    use HasFactory;
    use \App\Traits\LogsActivity;

    protected $fillable = [
        'employee_id',
        'branch_id',
        'type',
        'status',
        'current_stage',
        'details',
        'employee_notes',
        'employee_signature',
        'manager_id',
        'manager_signature',
        'manager_notes',
        'reviewed_at',
    ];

    protected $casts = [
        'details'     => 'array',
        'reviewed_at' => 'datetime',
    ];

    protected $appends = [
        'employee_signature_url',
        'manager_signature_url',
        'type_label',
        'status_label',
        'current_stage_label',
        'workflow_steps',
    ];

    public const STAGE_DIRECT_MANAGER = 'pending_direct_manager';
    public const STAGE_HR             = 'pending_hr';
    public const STAGE_MAINTENANCE    = 'pending_maintenance';
    public const STAGE_PURCHASING     = 'pending_purchasing';
    public const STAGE_ACCOUNTING     = 'pending_accounting';
    public const STAGE_COMPLETED      = 'completed';

    public const STAGES = [
        self::STAGE_DIRECT_MANAGER => 'بانتظار المدير المباشر',
        self::STAGE_HR             => 'بانتظار شؤون الموظفين',
        self::STAGE_MAINTENANCE    => 'بانتظار مسؤول الصيانة',
        self::STAGE_PURCHASING     => 'بانتظار المشتريات',
        self::STAGE_ACCOUNTING     => 'بانتظار الحسابات',
        self::STAGE_COMPLETED      => 'مكتمل',
    ];

    public const STAGE_ACTOR_LABELS = [
        self::STAGE_DIRECT_MANAGER => 'المدير المباشر',
        self::STAGE_HR             => 'شؤون الموظفين',
        self::STAGE_MAINTENANCE    => 'مسؤول الصيانة',
        self::STAGE_PURCHASING     => 'المشتريات',
        self::STAGE_ACCOUNTING     => 'الحسابات',
        'executive_override'       => 'رئيس مجلس الإدارة',
    ];

    const TYPES = [
        'leave'       => 'طلب إجازة',
        'permission'  => 'طلب استئذان',
        'loan'        => 'طلب سلفة',
        'maintenance' => 'طلب صيانة',
        'supplies'    => 'طلب مستلزمات / عهدة',
        'certificate' => 'طلب شهادة راتب / إفادة',
    ];

    const STATUSES = [
        'pending'  => 'معلق',
        'approved' => 'معتمد',
        'rejected' => 'مرفوض',
    ];

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getEmployeeSignatureUrlAttribute(): ?string
    {
        return $this->employee_signature ? asset('storage/' . $this->employee_signature) : null;
    }

    public function getManagerSignatureUrlAttribute(): ?string
    {
        return $this->manager_signature ? asset('storage/' . $this->manager_signature) : null;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function steps()
    {
        return $this->hasMany(EmployeeRequestStep::class, 'employee_request_id')->orderBy('id');
    }

    public function getCurrentStageLabelAttribute(): string
    {
        if ($this->status === 'approved') {
            return 'معتمد نهائياً';
        }

        if ($this->status === 'rejected') {
            return 'مرفوض';
        }

        return self::STAGES[$this->current_stage] ?? 'قيد المراجعة';
    }

    public function getWorkflowStepsAttribute(): array
    {
        $recordedSteps = $this->relationLoaded('steps') ? $this->steps : collect();
        $hasDirectManagerStep = $this->current_stage === self::STAGE_DIRECT_MANAGER
            || $recordedSteps->contains('stage', self::STAGE_DIRECT_MANAGER);

        $expectedStages = match ($this->type) {
            'leave', 'permission' => $hasDirectManagerStep
                ? [self::STAGE_DIRECT_MANAGER, self::STAGE_HR]
                : [self::STAGE_HR],
            'maintenance' => [self::STAGE_MAINTENANCE],
            'supplies'    => [self::STAGE_PURCHASING],
            'loan', 'certificate' => [self::STAGE_ACCOUNTING],
            default       => [self::STAGE_HR],
        };

        $overrideStep = $recordedSteps->firstWhere('stage', 'executive_override');
        $result = [];

        foreach ($expectedStages as $stageKey) {
            $stepRecord = $recordedSteps->firstWhere('stage', $stageKey);
            if ($stepRecord) {
                $state = $stepRecord->decision === 'approved' ? 'approved' : 'rejected';
            } elseif ($overrideStep) {
                $state = $overrideStep->decision === 'approved' ? 'approved' : 'rejected';
                $stepRecord = $overrideStep;
            } elseif ($this->status === 'pending' && $this->current_stage === $stageKey) {
                $state = 'current';
            } elseif ($this->status === 'approved') {
                $state = 'approved';
            } else {
                $state = 'upcoming';
            }

            $result[] = [
                'stage'      => $stageKey,
                'label'      => self::STAGE_ACTOR_LABELS[$stageKey] ?? $stageKey,
                'state'      => $state,
                'actor_name' => $stepRecord?->actor?->name,
                'decided_at' => $stepRecord?->decided_at?->toIso8601String(),
                'notes'      => $stepRecord?->notes,
            ];
        }

        return $result;
    }
}
