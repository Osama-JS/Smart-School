<?php

namespace App\Services\Notifications;

use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Enrollment;
use App\Models\MasterTimetable;
use App\Models\Notification;
use App\Models\NotificationSenderPolicy;
use App\Models\Student;
use App\Models\User;
use App\Support\NotificationPermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AudienceResolver
{
    public function determineEffectiveScope(User $sender, ?string $scopeOverride = null): string
    {
        if ($scopeOverride !== null && $scopeOverride !== '') {
            return $scopeOverride;
        }

        $policy = NotificationSenderPolicy::forUser($sender);
        if ($policy && !empty($policy->audience_scope)) {
            return $policy->audience_scope;
        }

        if ($sender->hasPermission(NotificationPermissions::TARGET_MULTI_BRANCH)) {
            return NotificationSenderPolicy::SCOPE_ALL_BRANCHES;
        }

        if ($sender->role?->name === 'معلم') {
            return NotificationSenderPolicy::SCOPE_OWN_CLASSES;
        }

        if ($sender->role?->name === 'موجه') {
            return NotificationSenderPolicy::SCOPE_OWN_SUBORDINATES;
        }

        return NotificationSenderPolicy::SCOPE_BRANCH;
    }

    /**
     * جلب معرفات الشعب الدراسية المرتبطة بالمعلم (مربي صف / مسند مادة / جدول حصص)
     *
     * @return int[]
     */
    public function getTeacherDivisionIds(User $teacher, ?int $branchId = null): array
    {
        $effectiveBranchId = $branchId ?? $teacher->branch_id;
        $activeYear = $effectiveBranchId !== null
            ? AcademicYear::where('branch_id', $effectiveBranchId)->where('is_active', true)->first()
            : null;
        $activeSemesterId = $activeYear?->activeSemester()->value('id');

        $homeroomQuery = Division::where('homeroom_teacher_id', $teacher->id);
        if ($effectiveBranchId !== null) {
            $homeroomQuery->where('branch_id', $effectiveBranchId);
        }
        if ($activeYear) {
            $homeroomQuery->where('academic_year_id', $activeYear->id);
        }
        $homeroomIds = $homeroomQuery->pluck('id')->all();

        $subjectQuery = DivisionSubjectTeacher::where('teacher_id', $teacher->id);
        if ($activeSemesterId) {
            $subjectQuery->where('semester_id', $activeSemesterId);
        } else {
            $subjectQuery->whereHas('division', function (Builder $q) use ($effectiveBranchId, $activeYear) {
                if ($effectiveBranchId !== null) {
                    $q->where('branch_id', $effectiveBranchId);
                }
                if ($activeYear) {
                    $q->where('academic_year_id', $activeYear->id);
                }
            });
        }
        $subjectIds = $subjectQuery->pluck('division_id')->all();

        $timetableQuery = MasterTimetable::where('teacher_id', $teacher->id);
        if ($activeSemesterId) {
            $timetableQuery->where('semester_id', $activeSemesterId);
        } else {
            $timetableQuery->whereHas('division', function (Builder $q) use ($effectiveBranchId, $activeYear) {
                if ($effectiveBranchId !== null) {
                    $q->where('branch_id', $effectiveBranchId);
                }
                if ($activeYear) {
                    $q->where('academic_year_id', $activeYear->id);
                }
            });
        }
        $timetableIds = $timetableQuery->pluck('division_id')->all();

        return array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge($homeroomIds, $subjectIds, $timetableIds)
        ))));
    }

    /**
     * @param int[] $divisionIds
     * @return int[]
     */
    public function getStudentIdsForDivisions(array $divisionIds, ?int $academicYearId = null): array
    {
        $divisionIds = array_values(array_filter(array_map('intval', $divisionIds)));
        if (empty($divisionIds)) {
            return [];
        }

        $query = Enrollment::whereIn('division_id', $divisionIds)
            ->where('status', 'active');

        if ($academicYearId !== null) {
            $query->where('academic_year_id', $academicYearId);
        }

        return $query->distinct()
            ->pluck('student_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param int[] $divisionIds
     * @return int[]
     */
    public function getParentUserIdsForDivisions(array $divisionIds, ?int $academicYearId = null): array
    {
        $studentIds = $this->getStudentIdsForDivisions($divisionIds, $academicYearId);
        if (empty($studentIds)) {
            return [];
        }

        return DB::table('parent_student')
            ->whereIn('student_id', $studentIds)
            ->distinct()
            ->pluck('parent_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param int[] $divisionIds
     * @return int[]
     */
    public function getStudentUserIdsForDivisions(array $divisionIds, ?int $academicYearId = null): array
    {
        $studentIds = $this->getStudentIdsForDivisions($divisionIds, $academicYearId);
        if (empty($studentIds)) {
            return [];
        }

        return Student::whereIn('id', $studentIds)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function resolveQuery(
        User $sender,
        string $targetType,
        array $targetPayload = [],
        ?string $targetRole = null,
        ?string $scopeOverride = null,
        ?int $branchIdOverride = null
    ): Builder {
        $query = User::withoutGlobalScope('branch_isolation')->where('is_active', true);
        $scope = $this->determineEffectiveScope($sender, $scopeOverride);
        $branchId = $branchIdOverride ?? ($sender->branch_id !== null ? (int) $sender->branch_id : null);

        // 1. فرض حدود النطاق أولاً
        if ($scope === NotificationSenderPolicy::SCOPE_ALL_BRANCHES) {
            $branchIds = array_values(array_filter(array_map('intval', $targetPayload['branch_ids'] ?? [])));
            if (!empty($branchIds)) {
                $query->whereIn('branch_id', $branchIds);
            } elseif ($branchIdOverride !== null) {
                $query->where('branch_id', $branchIdOverride);
            }
        } elseif ($scope === NotificationSenderPolicy::SCOPE_BRANCH) {
            if ($branchId === null) {
                return $query->whereRaw('1 = 0');
            }
            $query->where('branch_id', $branchId);
        } elseif ($scope === NotificationSenderPolicy::SCOPE_OWN_DEPARTMENT) {
            $departmentId = $sender->employee?->department_id;
            if ($branchId === null || !$departmentId) {
                return $query->whereRaw('1 = 0');
            }
            $query->where('branch_id', $branchId)
                ->whereHas('employee', function (Builder $eq) use ($departmentId) {
                    $eq->where('department_id', $departmentId);
                });
        } elseif ($scope === NotificationSenderPolicy::SCOPE_OWN_SUBORDINATES) {
            $managerEmployeeId = $sender->employee?->id;
            if (!$managerEmployeeId) {
                return $query->whereRaw('1 = 0');
            }
            if ($branchId !== null) {
                $query->where('branch_id', $branchId);
            }
            $query->where('id', '!=', $sender->id)
                ->whereHas('employee', function (Builder $eq) use ($managerEmployeeId) {
                    $eq->managedBy($managerEmployeeId);
                });
        } elseif ($scope === NotificationSenderPolicy::SCOPE_OWN_CLASSES) {
            $teacherDivisions = $this->getTeacherDivisionIds($sender, $branchId);
            if (empty($teacherDivisions)) {
                return $query->whereRaw('1 = 0');
            }

            $activeYearId = $branchId !== null
                ? AcademicYear::where('branch_id', $branchId)->where('is_active', true)->value('id')
                : null;

            $audienceGroup = $targetPayload['audience_group'] ?? 'parents';
            $eligibleIds = $this->getParentUserIdsForDivisions($teacherDivisions, $activeYearId);
            if ($audienceGroup !== 'parents' && $sender->hasPermission(NotificationPermissions::TARGET_STUDENTS)) {
                $eligibleIds = array_values(array_unique(array_merge(
                    $eligibleIds,
                    $this->getStudentUserIdsForDivisions($teacherDivisions, $activeYearId)
                )));
            }

            if (empty($eligibleIds)) {
                return $query->whereRaw('1 = 0');
            }
            $query->whereIn('id', $eligibleIds);
        } else {
            return $query->whereRaw('1 = 0');
        }

        // 2. تطبيق فلترة نوع الاستهداف
        if ($targetType === 'all') {
            return $query;
        }

        if ($targetType === 'role') {
            if (!$targetRole) {
                return $query->whereRaw('1 = 0');
            }
            return $query->whereHas('role', function (Builder $rq) use ($targetRole) {
                $rq->where('name', $targetRole);
            });
        }

        if ($targetType === 'users') {
            $userIds = array_values(array_filter(array_map('intval', $targetPayload['user_ids'] ?? [])));
            if (empty($userIds)) {
                return $query->whereRaw('1 = 0');
            }
            return $query->whereIn('id', $userIds);
        }

        if ($targetType === 'divisions') {
            $reqDivisions = array_values(array_filter(array_map('intval', $targetPayload['division_ids'] ?? [])));
            if ($scope === NotificationSenderPolicy::SCOPE_OWN_CLASSES) {
                $teacherDivisions = $this->getTeacherDivisionIds($sender, $branchId);
                $reqDivisions = empty($reqDivisions)
                    ? $teacherDivisions
                    : array_values(array_intersect($reqDivisions, $teacherDivisions));
            } elseif ($scope !== NotificationSenderPolicy::SCOPE_ALL_BRANCHES && $branchId !== null && !empty($reqDivisions)) {
                $reqDivisions = Division::whereIn('id', $reqDivisions)
                    ->where('branch_id', $branchId)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }

            if (empty($reqDivisions)) {
                return $query->whereRaw('1 = 0');
            }

            $activeYearId = $branchId !== null
                ? AcademicYear::where('branch_id', $branchId)->where('is_active', true)->value('id')
                : null;

            $audienceGroup = $targetPayload['audience_group'] ?? 'parents';
            $userIds = [];
            if (in_array($audienceGroup, ['parents', 'both'], true)) {
                $userIds = array_merge($userIds, $this->getParentUserIdsForDivisions($reqDivisions, $activeYearId));
            }
            if (in_array($audienceGroup, ['students', 'both'], true) && $sender->hasPermission(NotificationPermissions::TARGET_STUDENTS)) {
                $userIds = array_merge($userIds, $this->getStudentUserIdsForDivisions($reqDivisions, $activeYearId));
            }

            $userIds = array_values(array_unique($userIds));
            if (empty($userIds)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereIn('id', $userIds);
        }

        if ($targetType === 'own_class_parents') {
            $teacherDivisions = $this->getTeacherDivisionIds($sender, $branchId);
            $reqDivisions = array_values(array_filter(array_map('intval', $targetPayload['division_ids'] ?? [])));
            $targetDivisions = empty($reqDivisions)
                ? $teacherDivisions
                : array_values(array_intersect($teacherDivisions, $reqDivisions));

            if (empty($targetDivisions)) {
                return $query->whereRaw('1 = 0');
            }

            $activeYearId = $branchId !== null
                ? AcademicYear::where('branch_id', $branchId)->where('is_active', true)->value('id')
                : null;

            $parentIds = $this->getParentUserIdsForDivisions($targetDivisions, $activeYearId);
            if (empty($parentIds)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereIn('id', $parentIds);
        }

        if ($targetType === 'multi_branch') {
            if ($scope !== NotificationSenderPolicy::SCOPE_ALL_BRANCHES) {
                return $query->whereRaw('1 = 0');
            }
            $branchIds = array_values(array_filter(array_map('intval', $targetPayload['branch_ids'] ?? [])));
            if (empty($branchIds)) {
                return $query->whereRaw('1 = 0');
            }
            $query->whereIn('branch_id', $branchIds);
            if ($targetRole) {
                $query->whereHas('role', function (Builder $rq) use ($targetRole) {
                    $rq->where('name', $targetRole);
                });
            }
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }

    public function resolveUsers(
        User $sender,
        string $targetType,
        array $targetPayload = [],
        ?string $targetRole = null,
        ?string $scopeOverride = null,
        ?int $branchIdOverride = null
    ): Collection {
        return $this->resolveQuery(
            $sender,
            $targetType,
            $targetPayload,
            $targetRole,
            $scopeOverride,
            $branchIdOverride
        )->get();
    }

    /**
     * @return int[]
     */
    public function resolveUserIds(
        User $sender,
        string $targetType,
        array $targetPayload = [],
        ?string $targetRole = null,
        ?string $scopeOverride = null,
        ?int $branchIdOverride = null
    ): array {
        return $this->resolveQuery(
            $sender,
            $targetType,
            $targetPayload,
            $targetRole,
            $scopeOverride,
            $branchIdOverride
        )->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function count(
        User $sender,
        string $targetType,
        array $targetPayload = [],
        ?string $targetRole = null,
        ?string $scopeOverride = null,
        ?int $branchIdOverride = null
    ): int {
        return $this->resolveQuery(
            $sender,
            $targetType,
            $targetPayload,
            $targetRole,
            $scopeOverride,
            $branchIdOverride
        )->count();
    }

    public function getSelectableUsers(User $sender, string $search = '', int $limit = 50): Collection
    {
        $query = $this->resolveQuery($sender, 'all')
            ->with('role:id,name')
            ->select('id', 'name', 'role_id');

        $search = mb_substr(trim($search), 0, 100);
        if ($search !== '') {
            $query->where('name', 'like', '%' . $search . '%');
        }

        return $query->orderBy('name')->limit($limit)->get();
    }

    public function resolveForNotification(Notification $notification): Collection
    {
        $query = $this->buildQueryForNotification($notification);
        if ($query === null) {
            return collect();
        }

        return $query->get();
    }

    public function countForNotification(Notification $notification): int
    {
        if ($notification->user_id) {
            return 1;
        }

        if (in_array($notification->target_type, ['users', 'students', 'specific_users'], true) && is_array($notification->target_users)) {
            return count($notification->target_users);
        }

        $query = $this->buildQueryForNotification($notification);
        return $query !== null ? $query->count() : 0;
    }

    private function buildQueryForNotification(Notification $notification): ?Builder
    {
        $base = User::withoutGlobalScope('branch_isolation');
        $branchId = $notification->branch_id ?? auth()->user()?->branch_id;

        if ($notification->user_id) {
            return $base->where('id', $notification->user_id);
        }

        if (in_array($notification->target_type, ['users', 'students', 'specific_users'], true) && is_array($notification->target_users)) {
            $ids = array_values(array_filter(array_map('intval', $notification->target_users)));
            return empty($ids) ? null : $base->whereIn('id', $ids);
        }

        if ($notification->target_type === 'role' && !empty($notification->target_role)) {
            $q = $base->whereHas('role', function (Builder $rq) use ($notification) {
                $rq->where('name', $notification->target_role);
            });
            if ($branchId !== null) {
                $q->where('branch_id', $branchId);
            }
            return $q;
        }

        if ($notification->target_type === 'all') {
            $q = $base->where('is_active', true);
            if ($branchId !== null) {
                $q->where('branch_id', $branchId);
            }
            return $q;
        }

        return null;
    }
}
