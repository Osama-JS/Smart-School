<?php

namespace App\Services\HR;

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\EmployeeRequestStep;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Role;
use App\Models\User;
use App\Services\Executive\ExecutiveCache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeRequestWorkflowService
{
    public const STAGE_PERMISSIONS = [
        EmployeeRequest::STAGE_HR          => 'اعتماد طلبات شؤون الموظفين',
        EmployeeRequest::STAGE_MAINTENANCE => 'اعتماد طلبات الصيانة',
        EmployeeRequest::STAGE_PURCHASING  => 'اعتماد طلبات المشتريات',
        EmployeeRequest::STAGE_ACCOUNTING  => 'اعتماد طلبات الحسابات',
    ];

    public const STAGE_ROLE_NAMES = [
        EmployeeRequest::STAGE_HR          => Role::HR_SPECIALIST_NAMES,
        EmployeeRequest::STAGE_MAINTENANCE => Role::MAINTENANCE_SPECIALIST_NAMES,
        EmployeeRequest::STAGE_PURCHASING  => Role::PURCHASING_SPECIALIST_NAMES,
        EmployeeRequest::STAGE_ACCOUNTING  => Role::ACCOUNTING_SPECIALIST_NAMES,
    ];

    /**
     * Determine initial workflow stage when an employee submits a request.
     */
    public function resolveInitialStage(Employee $employee, string $type): string
    {
        return match ($type) {
            'maintenance'                     => EmployeeRequest::STAGE_MAINTENANCE,
            'supplies', 'loan', 'certificate' => EmployeeRequest::STAGE_ACCOUNTING,
            'leave', 'permission'             => $this->hasActiveDirectManager($employee)
                ? EmployeeRequest::STAGE_DIRECT_MANAGER
                : EmployeeRequest::STAGE_HR,
            default                           => EmployeeRequest::STAGE_HR,
        };
    }

    public function hasActiveDirectManager(Employee $employee): bool
    {
        $primaryUserId = $employee->getPrimaryManagerUserId();
        if (! $primaryUserId) {
            return false;
        }

        return User::withoutGlobalScopes()
            ->where('id', $primaryUserId)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Check explicit specialist permission on the user's role without System Admin wildcard bypass.
     */
    public function roleHasExplicitPermission(User $user, string $permissionName): bool
    {
        $user->loadMissing('role');
        if (! $user->role) {
            return false;
        }

        $roleName = trim((string) $user->role->name);
        if (in_array($roleName, Role::SYSTEM_ADMIN_NAMES, true)) {
            return false;
        }

        return $user->role->permissions()->where('name', $permissionName)->exists();
    }

    public function isSpecialistForStage(User $user, string $stage): bool
    {
        $user->loadMissing('role');
        if (! $user->role) {
            return false;
        }

        $roleName = trim((string) $user->role->name);
        if (in_array($roleName, Role::SYSTEM_ADMIN_NAMES, true)) {
            return false;
        }

        $allowedRoles = self::STAGE_ROLE_NAMES[$stage] ?? [];
        if (in_array($roleName, $allowedRoles, true)) {
            return true;
        }

        $perm = self::STAGE_PERMISSIONS[$stage] ?? null;

        return $perm ? $this->roleHasExplicitPermission($user, $perm) : false;
    }

    public function isAnySpecialist(User $user): bool
    {
        foreach (array_keys(self::STAGE_PERMISSIONS) as $stage) {
            if ($this->isSpecialistForStage($user, $stage)) {
                return true;
            }
        }

        return false;
    }

    public function canAccessReviewPage(User $user): bool
    {
        if ($user->isChairman()) {
            return true;
        }

        if ($this->isAnySpecialist($user)) {
            return true;
        }

        $user->loadMissing(['role', 'employee']);

        if ($user->employee && Employee::primaryManagedBy($user->employee->id)->exists()) {
            return true;
        }

        return $user->hasPermission('إدارة طلبات الموظفين') || $user->hasPermission('عرض طلبات الموظفين');
    }

    /**
     * Strictly determine whether $user can approve/reject $request at its current_stage.
     */
    public function canDecideStage(User $user, EmployeeRequest $request): bool
    {
        if ($request->status !== 'pending' || $request->current_stage === EmployeeRequest::STAGE_COMPLETED) {
            return false;
        }

        if ($user->isChairman()) {
            return true;
        }

        $request->loadMissing(['employee.managers']);

        if ($request->employee && (int) $request->employee->user_id === (int) $user->id) {
            return false;
        }

        if ($request->current_stage === EmployeeRequest::STAGE_DIRECT_MANAGER) {
            $user->loadMissing('employee');

            return $user->employee !== null
                && $request->employee !== null
                && $request->employee->isPrimaryManager((int) $user->employee->id);
        }

        if ($request->branch_id && $user->branch_id && (int) $request->branch_id !== (int) $user->branch_id) {
            return false;
        }

        return $this->isSpecialistForStage($user, (string) $request->current_stage);
    }

    /**
     * Scope requests visible to $user on /hr/requests.
     */
    public function scopeVisibleRequests(Builder $query, User $user, ?int $branchId): Builder
    {
        $user->loadMissing(['role', 'employee']);
        $roleName = trim((string) ($user->role?->name ?? ''));
        $isSystemAdmin = in_array($roleName, Role::SYSTEM_ADMIN_NAMES, true);

        if (! $isSystemAdmin && ! $user->isChairman() && $branchId) {
            $query->where('branch_id', $branchId);
        } elseif ($user->isChairman() && $branchId) {
            $query->where('branch_id', $branchId);
        }

        $isBranchManager = in_array($roleName, Role::BRANCH_MANAGER_NAMES, true);
        $isSpecialistRole = $this->hasSpecialistRoleName($roleName);

        if (
            $user->isChairman()
            || $isSystemAdmin
            || $isBranchManager
            || (! $isSpecialistRole && $this->roleHasExplicitPermission($user, 'إدارة طلبات الموظفين'))
        ) {
            return $query;
        }

        $subordinateIds = $user->employee
            ? Employee::primaryManagedBy($user->employee->id)->pluck('id')
            : collect();

        $isHr = $this->isSpecialistForStage($user, EmployeeRequest::STAGE_HR);
        $isMaint = $this->isSpecialistForStage($user, EmployeeRequest::STAGE_MAINTENANCE);
        $isPurch = $this->isSpecialistForStage($user, EmployeeRequest::STAGE_PURCHASING);
        $isAcc = $this->isSpecialistForStage($user, EmployeeRequest::STAGE_ACCOUNTING);

        if ($subordinateIds->isEmpty() && ! $isHr && ! $isMaint && ! $isPurch && ! $isAcc) {
            if ($this->roleHasExplicitPermission($user, 'عرض طلبات الموظفين')) {
                return $query;
            }

            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($subordinateIds, $isHr, $isMaint, $isPurch, $isAcc) {
            if ($subordinateIds->isNotEmpty()) {
                $q->orWhereIn('employee_id', $subordinateIds);
            }

            if ($isHr) {
                $q->orWhere(function (Builder $sq) {
                    $sq->whereIn('type', ['leave', 'permission'])
                        ->where(function (Builder $st) {
                            $st->where('current_stage', EmployeeRequest::STAGE_HR)
                                ->orWhereHas('steps', fn (Builder $stepQ) => $stepQ->where('stage', EmployeeRequest::STAGE_HR));
                        });
                });
            }

            if ($isMaint) {
                $q->orWhere('type', 'maintenance');
            }

            if ($isPurch) {
                $q->orWhere('type', 'supplies');
            }

            if ($isAcc) {
                $q->orWhereIn('type', ['supplies', 'loan', 'certificate']);
            }
        });
    }

    /**
     * Filter query to items currently awaiting $user's decision.
     */
    public function scopeAwaitingUser(Builder $query, User $user): Builder
    {
        $query->where('status', 'pending');

        if ($user->isChairman()) {
            return $query;
        }

        $user->loadMissing(['role', 'employee']);

        $subordinateIds = $user->employee
            ? Employee::primaryManagedBy($user->employee->id)->pluck('id')
            : collect();

        $specialistStages = [];
        foreach (array_keys(self::STAGE_PERMISSIONS) as $stage) {
            if ($this->isSpecialistForStage($user, $stage)) {
                $specialistStages[] = $stage;
            }
        }

        if ($subordinateIds->isEmpty() && empty($specialistStages)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($subordinateIds, $specialistStages, $user) {
            if ($subordinateIds->isNotEmpty()) {
                $q->orWhere(function (Builder $dmQ) use ($subordinateIds, $user) {
                    $dmQ->where('current_stage', EmployeeRequest::STAGE_DIRECT_MANAGER)
                        ->whereIn('employee_id', $subordinateIds);
                    if ($user->employee) {
                        $dmQ->where('employee_id', '!=', $user->employee->id);
                    }
                });
            }

            if (! empty($specialistStages)) {
                $q->orWhere(function (Builder $spQ) use ($specialistStages, $user) {
                    $spQ->whereIn('current_stage', $specialistStages);
                    if ($user->employee) {
                        $spQ->where('employee_id', '!=', $user->employee->id);
                    }
                });
            }
        });
    }

    /**
     * Resolve the active users responsible for the request's current_stage.
     */
    public function resolveStageRecipients(EmployeeRequest $request): Collection
    {
        $request->loadMissing(['employee.managers', 'employee.manager']);

        if ($request->current_stage === EmployeeRequest::STAGE_DIRECT_MANAGER) {
            $primaryUserId = $request->employee ? $request->employee->getPrimaryManagerUserId() : null;
            if (! $primaryUserId) {
                return collect();
            }

            return User::withoutGlobalScopes()
                ->where('id', $primaryUserId)
                ->where('is_active', true)
                ->get();
        }

        $stage = (string) $request->current_stage;
        $roleNames = self::STAGE_ROLE_NAMES[$stage] ?? [];
        $permName = self::STAGE_PERMISSIONS[$stage] ?? null;

        if (empty($roleNames) && ! $permName) {
            return collect();
        }

        $baseMatch = function (Builder $q) use ($roleNames, $permName, $request) {
            $q->where('is_active', true)
                ->when($request->employee?->user_id, fn (Builder $uq) => $uq->where('id', '!=', $request->employee->user_id))
                ->whereHas('role', function (Builder $rq) use ($roleNames, $permName) {
                    $rq->whereNotIn('name', Role::SYSTEM_ADMIN_NAMES)
                        ->where(function (Builder $inner) use ($roleNames, $permName) {
                            if (! empty($roleNames)) {
                                $inner->whereIn('name', $roleNames);
                            }
                            if ($permName) {
                                $inner->orWhereHas('permissions', fn (Builder $pq) => $pq->where('name', $permName));
                            }
                        });
                });
        };

        $recipients = User::withoutGlobalScopes()
            ->where($baseMatch)
            ->when($request->branch_id, fn (Builder $q) => $q->where('branch_id', $request->branch_id))
            ->get();

        if ($recipients->isEmpty() && $request->branch_id) {
            $recipients = User::withoutGlobalScopes()
                ->where($baseMatch)
                ->whereNull('branch_id')
                ->get();
        }

        return $recipients;
    }

    /**
     * Execute a review decision inside a transaction with row locking and step history.
     *
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   outcome?: string,
     *   acted_stage?: string,
     *   acted_stage_label?: string,
     *   next_stage?: string,
     *   next_stage_label?: string,
     *   request?: EmployeeRequest
     * }
     */
    public function decide(
        User $actor,
        EmployeeRequest $employeeRequest,
        string $decision,
        ?string $notes = null,
        ?string $signaturePath = null,
        ?array $updatedDetails = null
    ): array {
        return DB::transaction(function () use ($actor, $employeeRequest, $decision, $notes, $signaturePath, $updatedDetails) {
            $req = EmployeeRequest::with(['employee.user', 'employee.managers'])
                ->lockForUpdate()
                ->findOrFail($employeeRequest->id);

            if ($req->status !== 'pending' || $req->current_stage === EmployeeRequest::STAGE_COMPLETED) {
                return ['ok' => false, 'error' => 'تم البتّ في هذا الطلب مسبقاً ولا يمكن تعديل قراره.'];
            }

            if (! $this->canDecideStage($actor, $req)) {
                return ['ok' => false, 'error' => 'غير مصرح لك بالبتّ في هذا الطلب في مرحلته الحالية (' . $req->current_stage_label . ').'];
            }

            $actedStage = (string) $req->current_stage;
            $actedStageLabel = EmployeeRequest::STAGE_ACTOR_LABELS[$actedStage] ?? 'الإدارة';

            // Case A: Direct Manager approves leave/permission -> advance to HR
            if ($decision === 'approved' && $actedStage === EmployeeRequest::STAGE_DIRECT_MANAGER && ! $actor->isChairman()) {
                EmployeeRequestStep::create([
                    'employee_request_id' => $req->id,
                    'stage'               => $actedStage,
                    'actor_id'            => $actor->id,
                    'decision'            => 'approved',
                    'notes'               => $notes,
                    'signature'           => $signaturePath,
                    'decided_at'          => now(),
                ]);

                $req->current_stage = EmployeeRequest::STAGE_HR;
                $req->save();

                $this->logWorkflowAction(
                    $actor,
                    $req->branch_id,
                    "موافقة المدير المباشر على {$req->type_label} #{$req->id} وإحالته إلى شؤون الموظفين",
                    ['status' => 'pending', 'current_stage' => $actedStage],
                    ['status' => 'pending', 'current_stage' => EmployeeRequest::STAGE_HR, 'notes' => $notes]
                );

                return [
                    'ok'                => true,
                    'outcome'           => 'advanced',
                    'acted_stage'       => $actedStage,
                    'acted_stage_label' => $actedStageLabel,
                    'next_stage'        => EmployeeRequest::STAGE_HR,
                    'next_stage_label'  => EmployeeRequest::STAGE_ACTOR_LABELS[EmployeeRequest::STAGE_HR],
                    'request'           => $req->fresh(['employee.user', 'steps.actor']),
                ];
            }

            // Case B: Final approval (Specialist or Chairman override)
            if ($decision === 'approved') {
                $details = is_array($updatedDetails)
                    ? array_merge($req->details ?? [], $updatedDetails)
                    : ($req->details ?? []);

                if ($req->type === 'leave') {
                    $leaveCheckError = $this->validateAndApplyLeaveApproval($actor, $req, $details);
                    if ($leaveCheckError !== null) {
                        return ['ok' => false, 'error' => $leaveCheckError];
                    }
                }

                $stepStage = ($actor->isChairman() && $actedStage === EmployeeRequest::STAGE_DIRECT_MANAGER)
                    ? 'executive_override'
                    : $actedStage;

                EmployeeRequestStep::create([
                    'employee_request_id' => $req->id,
                    'stage'               => $stepStage,
                    'actor_id'            => $actor->id,
                    'decision'            => 'approved',
                    'notes'               => $notes,
                    'signature'           => $signaturePath,
                    'decided_at'          => now(),
                ]);

                $req->details           = $details;
                $req->status            = 'approved';
                $req->current_stage     = EmployeeRequest::STAGE_COMPLETED;
                $req->manager_id        = $actor->id;
                $req->manager_notes     = $notes;
                $req->manager_signature = $signaturePath ?? $req->manager_signature;
                $req->reviewed_at       = now();
                $req->save();

                $actorLabel = $actor->isChairman() ? 'رئيس مجلس الإدارة' : $actedStageLabel;

                $this->logWorkflowAction(
                    $actor,
                    $req->branch_id,
                    "اعتماد نهائي ({$actorLabel}) لـ {$req->type_label} #{$req->id}",
                    ['status' => 'pending', 'current_stage' => $actedStage],
                    ['status' => 'approved', 'current_stage' => EmployeeRequest::STAGE_COMPLETED, 'notes' => $notes]
                );

                ExecutiveCache::forgetDashboard();

                return [
                    'ok'                => true,
                    'outcome'           => 'approved',
                    'acted_stage'       => $stepStage,
                    'acted_stage_label' => $actorLabel,
                    'request'           => $req->fresh(['employee.user', 'steps.actor']),
                ];
            }

            // Case C: Rejection at any stage
            EmployeeRequestStep::create([
                'employee_request_id' => $req->id,
                'stage'               => $actedStage,
                'actor_id'            => $actor->id,
                'decision'            => 'rejected',
                'notes'               => $notes,
                'signature'           => $signaturePath,
                'decided_at'          => now(),
            ]);

            $req->status            = 'rejected';
            $req->current_stage     = EmployeeRequest::STAGE_COMPLETED;
            $req->manager_id        = $actor->id;
            $req->manager_notes     = $notes;
            $req->manager_signature = $signaturePath ?? $req->manager_signature;
            $req->reviewed_at       = now();
            $req->save();

            $actorLabel = $actor->isChairman() ? 'رئيس مجلس الإدارة' : $actedStageLabel;

            $this->logWorkflowAction(
                $actor,
                $req->branch_id,
                "رفض ({$actorLabel}) لـ {$req->type_label} #{$req->id}",
                ['status' => 'pending', 'current_stage' => $actedStage],
                ['status' => 'rejected', 'current_stage' => EmployeeRequest::STAGE_COMPLETED, 'notes' => $notes]
            );

            ExecutiveCache::forgetDashboard();

            return [
                'ok'                => true,
                'outcome'           => 'rejected',
                'acted_stage'       => $actedStage,
                'acted_stage_label' => $actorLabel,
                'request'           => $req->fresh(['employee.user', 'steps.actor']),
            ];
        });
    }

    private function validateAndApplyLeaveApproval(User $actor, EmployeeRequest $req, array &$details): ?string
    {
        $policyService = app(LeavePolicyService::class);
        $employee = $req->employee ?? Employee::with(['user', 'shifts'])->find($req->employee_id);

        if (! $employee) {
            return 'تعذر العثور على ملف الموظف المرتبط بالطلب.';
        }

        $eval = $policyService->evaluateLeaveRequest(
            $employee,
            $details,
            ignoreRequestId: $req->id,
            isApprovalStage: true,
            isExecutiveOverride: $actor->isChairman()
        );

        if (! $eval['ok']) {
            return $eval['error'] ?? 'تعذر اعتماد طلب الإجازة.';
        }

        $details = $eval['normalized_details'];

        $policyService->createApprovedLeaveAndSyncAttendance(
            $employee,
            $eval['academic_year'],
            $details,
            $req->employee_notes ?: 'طلب إجازة معتمد',
            $req->id,
            $eval['working_dates']
        );

        return null;
    }

    private function hasSpecialistRoleName(string $roleName): bool
    {
        return in_array($roleName, Role::HR_SPECIALIST_NAMES, true)
            || in_array($roleName, Role::MAINTENANCE_SPECIALIST_NAMES, true)
            || in_array($roleName, Role::PURCHASING_SPECIALIST_NAMES, true)
            || in_array($roleName, Role::ACCOUNTING_SPECIALIST_NAMES, true);
    }

    private function logWorkflowAction(User $actor, ?int $branchId, string $action, array $oldValues, array $newValues): void
    {
        ActivityLog::withoutEvents(function () use ($actor, $branchId, $action, $oldValues, $newValues) {
            ActivityLog::create([
                'user_id'    => $actor->id,
                'branch_id'  => $branchId,
                'action'     => $action,
                'table_name' => 'employee_requests',
                'old_values' => $oldValues,
                'new_values' => $newValues,
            ]);
        });
    }
}
