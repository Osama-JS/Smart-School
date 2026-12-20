<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\MasterTimetable;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SupervisionScopeService
{
    private static ?bool $hasUserSectionsTable = null;
    private static ?bool $hasUserGradesTable = null;
    private static ?bool $hasUserDivisionsTable = null;
    private static ?bool $hasUserSubjectsTable = null;
    private static ?bool $hasSupervisionOverridesTable = null;
    private static ?bool $hasRoleSupervisionColumns = null;

    /** @var array<string, mixed> */
    private array $memo = [];

    public static function resetCache(): void
    {
        self::$hasUserSectionsTable = null;
        self::$hasUserGradesTable = null;
        self::$hasUserDivisionsTable = null;
        self::$hasUserSubjectsTable = null;
        self::$hasSupervisionOverridesTable = null;
        self::$hasRoleSupervisionColumns = null;
    }

    public function flushUserMemo(?int $userId = null): void
    {
        if ($userId === null) {
            $this->memo = [];
            return;
        }

        $prefix = "u{$userId}_";
        foreach (array_keys($this->memo) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->memo[$key]);
            }
        }
    }

    public function hasUserSectionsTable(): bool
    {
        if (self::$hasUserSectionsTable === null) {
            self::$hasUserSectionsTable = Schema::hasTable('user_sections');
        }
        return self::$hasUserSectionsTable;
    }

    public function hasUserGradesTable(): bool
    {
        if (self::$hasUserGradesTable === null) {
            self::$hasUserGradesTable = Schema::hasTable('user_grades');
        }
        return self::$hasUserGradesTable;
    }

    public function hasUserDivisionsTable(): bool
    {
        if (self::$hasUserDivisionsTable === null) {
            self::$hasUserDivisionsTable = Schema::hasTable('user_divisions');
        }
        return self::$hasUserDivisionsTable;
    }

    public function hasUserSubjectsTable(): bool
    {
        if (self::$hasUserSubjectsTable === null) {
            self::$hasUserSubjectsTable = Schema::hasTable('user_subjects');
        }
        return self::$hasUserSubjectsTable;
    }

    public function hasSupervisionOverridesTable(): bool
    {
        if (self::$hasSupervisionOverridesTable === null) {
            self::$hasSupervisionOverridesTable = Schema::hasTable('user_supervision_overrides');
        }
        return self::$hasSupervisionOverridesTable;
    }

    public function hasRoleSupervisionColumns(): bool
    {
        if (self::$hasRoleSupervisionColumns === null) {
            self::$hasRoleSupervisionColumns = Schema::hasColumn('roles', 'supervision_mode');
        }
        return self::$hasRoleSupervisionColumns;
    }

    private function roleName(?User $user): string
    {
        if (!$user) {
            return '';
        }

        $user->loadMissing('role');

        return trim((string) ($user->role?->name ?? ''));
    }

    /**
     * @return array{supervision_mode: string, scope_category: ?string, scope_dimensions: string[], empty_scope_policy: string}
     */
    public function getRoleConfig(?User $user): array
    {
        if (!$user) {
            return [
                'supervision_mode'   => 'none',
                'scope_category'     => null,
                'scope_dimensions'   => [],
                'empty_scope_policy' => 'strict_empty',
            ];
        }

        $user->loadMissing('role');
        if (!$user->role) {
            return [
                'supervision_mode'   => 'none',
                'scope_category'     => null,
                'scope_dimensions'   => [],
                'empty_scope_policy' => 'strict_empty',
            ];
        }

        return $user->role->getEffectiveSupervisionConfig();
    }

    public function getScopeCategory(?User $user): ?string
    {
        return $this->getRoleConfig($user)['scope_category'] ?? null;
    }

    /**
     * @return string[]
     */
    public function getScopeDimensions(?User $user): array
    {
        return $this->getRoleConfig($user)['scope_dimensions'] ?? [];
    }

    public function getEffectiveEmptyPolicy(?User $user): string
    {
        if (!$user) {
            return 'strict_empty';
        }

        if ($this->hasSupervisionOverridesTable()) {
            $user->loadMissing('supervisionOverride');
            $overridePolicy = $user->supervisionOverride?->empty_scope_policy;
            if (in_array($overridePolicy, Role::EMPTY_SCOPE_POLICIES, true)) {
                return $overridePolicy;
            }
        }

        return $this->getRoleConfig($user)['empty_scope_policy'] ?? 'strict_empty';
    }

    public function isUnrestrictedLeadership(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->isChairman()) {
            return true;
        }

        $roleName = $this->roleName($user);

        return in_array($roleName, array_merge(
            Role::SYSTEM_ADMIN_NAMES,
            Role::BRANCH_MANAGER_NAMES,
            ['مدير عام', 'المدير التنفيذي', 'مدير تنفيذي']
        ), true);
    }

    public function isGeneralSupervisor(?User $user): bool
    {
        return in_array($this->roleName($user), Role::GENERAL_SUPERVISOR_NAMES, true);
    }

    public function isHeadOfGuidance(?User $user): bool
    {
        return in_array($this->roleName($user), Role::HEAD_OF_GUIDANCE_NAMES, true);
    }

    /**
     * Get user IDs of Administrative Supervisors directly managed by this user.
     * Filters by DB role columns/constants directly (no recursive calls to isBranchWideSupervisor).
     *
     * @return int[]
     */
    public function getManagedAdminSupervisorUserIds(User $user): array
    {
        $cacheKey = "u{$user->id}_managed_admin_supervisors";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        $user->loadMissing('employee');
        if (!$user->employee) {
            return $this->memo[$cacheKey] = [];
        }

        $ids = Employee::query()
            ->managedBy($user->employee->id)
            ->whereHas('user', function ($uq) use ($user) {
                $this->applyBranchScope($uq, $user->branch_id)
                    ->where('is_active', true)
                    ->where('id', '!=', $user->id)
                    ->whereHas('role', function ($rq) {
                        $rq->where(function ($sub) {
                            $sub->whereIn('name', Role::ADMIN_SUPERVISOR_NAMES)
                                ->orWhere(function ($dyn) {
                                    $dyn->where('supervision_mode', 'scoped')
                                        ->where('scope_category', 'admin_supervision');
                                });
                        });
                    });
            })
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $this->memo[$cacheKey] = $ids;
    }

    /**
     * Returns true when a General Supervisor operates in scoped multi-supervisor team mode
     * (has subordinate admin supervisors assigned, strict_empty override, or role configured as scoped).
     */
    public function isScopedGeneralSupervisor(?User $user): bool
    {
        if (!$user || !$this->isGeneralSupervisor($user)) {
            return false;
        }

        if ($this->isUnrestrictedLeadership($user)) {
            return false;
        }

        if (!empty($this->getManagedAdminSupervisorUserIds($user))) {
            return true;
        }

        if ($this->getEffectiveEmptyPolicy($user) === 'strict_empty') {
            return true;
        }

        return $this->getRoleConfig($user)['supervision_mode'] === 'scoped';
    }

    public function isBranchWideSupervisor(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($this->isUnrestrictedLeadership($user)) {
            return true;
        }

        if ($this->isScopedGeneralSupervisor($user)) {
            return false;
        }

        return $this->getRoleConfig($user)['supervision_mode'] === 'branch_wide';
    }

    public function isScopedSupervisor(?User $user): bool
    {
        if (!$user || $this->isBranchWideSupervisor($user)) {
            return false;
        }

        if ($this->isScopedGeneralSupervisor($user)) {
            return true;
        }

        return $this->getRoleConfig($user)['supervision_mode'] === 'scoped';
    }

    public function isVicePrincipal(?User $user): bool
    {
        if (!$user || $this->isBranchWideSupervisor($user)) {
            return false;
        }

        $cfg = $this->getRoleConfig($user);
        if ($cfg['supervision_mode'] === 'scoped' && $cfg['scope_category'] === 'academic_leadership') {
            return true;
        }

        $roleName = $this->roleName($user);
        if ($roleName === '') {
            return false;
        }

        if (in_array($roleName, Role::VICE_PRINCIPAL_NAMES, true)) {
            return true;
        }

        return str_contains($roleName, 'وكيل')
            && !str_contains($roleName, 'ولي')
            && !str_contains($roleName, 'طالب');
    }

    public function isAdminSupervisor(?User $user): bool
    {
        if (!$user || $this->isBranchWideSupervisor($user)) {
            return false;
        }

        $cfg = $this->getRoleConfig($user);
        if ($cfg['supervision_mode'] === 'scoped' && $cfg['scope_category'] === 'admin_supervision') {
            return true;
        }

        return in_array($this->roleName($user), Role::ADMIN_SUPERVISOR_NAMES, true);
    }

    public function isAcademicMentor(?User $user): bool
    {
        if (!$user || $this->isBranchWideSupervisor($user)) {
            return false;
        }

        $cfg = $this->getRoleConfig($user);
        if ($cfg['supervision_mode'] === 'scoped' && $cfg['scope_category'] === 'academic_guidance') {
            return true;
        }

        return in_array($this->roleName($user), Role::ACADEMIC_MENTOR_NAMES, true);
    }

    /**
     * Explicit assigned section IDs (includes role-name inference fallback for VP titles only when nothing explicit is set).
     *
     * @return int[]
     */
    public function getAssignedSectionIds(User $user): array
    {
        $cacheKey = "u{$user->id}_assigned_sections";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        $branchId = $user->branch_id;
        $sectionIds = [];

        if ($this->hasUserSectionsTable()) {
            $sectionIds = DB::table('user_sections')
                ->join('sections', 'sections.id', '=', 'user_sections.section_id')
                ->where('user_sections.user_id', $user->id)
                ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('sections.branch_id', $branchId)->orWhereNull('sections.branch_id')))
                ->pluck('sections.id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        // Fallback inference by VP role title only when no explicit sections, grades, or divisions are attached
        if (
            empty($sectionIds)
            && empty($this->getAssignedGradeIds($user))
            && empty($this->getAssignedDivisionIds($user))
            && $this->isVicePrincipal($user)
        ) {
            $roleName = $this->roleName($user);
            $isSecondaryRole = str_contains($roleName, 'ثانو');
            $isBasicRole = str_contains($roleName, 'أساس') || str_contains($roleName, 'اساس');

            if ($isSecondaryRole || $isBasicRole) {
                $sectionIds = Section::query()
                    ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                    ->where(function ($q) use ($isSecondaryRole) {
                        if ($isSecondaryRole) {
                            $q->where('name', 'like', '%ثانو%');
                        } else {
                            $q->where('name', 'like', '%أساس%')
                              ->orWhere('name', 'like', '%اساس%')
                              ->orWhere('name', 'like', '%ابتدائ%')
                              ->orWhere('name', 'like', '%متوسط%')
                              ->orWhere('name', 'like', '%إعداد%')
                              ->orWhere('name', 'like', '%اعداد%');
                        }
                    })
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        return $this->memo[$cacheKey] = $sectionIds;
    }

    /**
     * Explicit assigned grade IDs from user_grades.
     *
     * @return int[]
     */
    public function getAssignedGradeIds(User $user): array
    {
        $cacheKey = "u{$user->id}_assigned_grades";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if (!$this->hasUserGradesTable()) {
            return $this->memo[$cacheKey] = [];
        }

        $branchId = $user->branch_id;

        $gradeIds = DB::table('user_grades')
            ->join('grades', 'grades.id', '=', 'user_grades.grade_id')
            ->where('user_grades.user_id', $user->id)
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('grades.branch_id', $branchId)->orWhereNull('grades.branch_id')))
            ->pluck('grades.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->memo[$cacheKey] = $gradeIds;
    }

    /**
     * Explicit assigned division IDs from user_divisions.
     *
     * @return int[]
     */
    public function getAssignedDivisionIds(User $user): array
    {
        $cacheKey = "u{$user->id}_assigned_divisions";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if (!$this->hasUserDivisionsTable()) {
            return $this->memo[$cacheKey] = [];
        }

        $branchId = $user->branch_id;

        $divisionIds = DB::table('user_divisions')
            ->join('divisions', 'divisions.id', '=', 'user_divisions.division_id')
            ->where('user_divisions.user_id', $user->id)
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('divisions.branch_id', $branchId)->orWhereNull('divisions.branch_id')))
            ->pluck('divisions.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->memo[$cacheKey] = $divisionIds;
    }

    /**
     * @return int[]
     */
    public function getAssignedSubjectIds(User $user): array
    {
        $cacheKey = "u{$user->id}_assigned_subjects";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if (!$this->hasUserSubjectsTable()) {
            return $this->memo[$cacheKey] = [];
        }

        $branchId = $user->branch_id;

        $subjectIds = DB::table('user_subjects')
            ->join('subjects', 'subjects.id', '=', 'user_subjects.subject_id')
            ->where('user_subjects.user_id', $user->id)
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('subjects.branch_id', $branchId)->orWhereNull('subjects.branch_id')))
            ->pluck('subjects.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->memo[$cacheKey] = $subjectIds;
    }

    /**
     * Resolve structural division IDs strictly from explicit sections/grades/divisions assignments.
     * Returns null when the user has NO explicit structural assignment at all.
     *
     * @return int[]|null
     */
    public function getExplicitStructuralDivisionIds(User $user): ?array
    {
        $cacheKey = "u{$user->id}_structural_divisions";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        $assignedSections = $this->getAssignedSectionIds($user);
        $assignedGrades = $this->getAssignedGradeIds($user);
        $assignedDivisions = $this->getAssignedDivisionIds($user);

        if (empty($assignedSections) && empty($assignedGrades) && empty($assignedDivisions)) {
            return $this->memo[$cacheKey] = null;
        }

        $gradeIds = $assignedGrades;
        if (!empty($assignedSections)) {
            $sectionGradeIds = Grade::query()
                ->whereIn('section_id', $assignedSections)
                ->when($user->branch_id, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $user->branch_id)->orWhereNull('branch_id')))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $gradeIds = array_values(array_unique(array_merge($gradeIds, $sectionGradeIds)));
        }

        $divisionIds = $assignedDivisions;
        if (!empty($gradeIds)) {
            $gradeDivisionIds = Division::query()
                ->whereIn('grade_id', $gradeIds)
                ->when($user->branch_id, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $user->branch_id)->orWhereNull('branch_id')))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $divisionIds = array_values(array_unique(array_merge($divisionIds, $gradeDivisionIds)));
        }

        return $this->memo[$cacheKey] = $divisionIds;
    }

    /**
     * Resolve teachers covered directly by a Head of Guidance's specialty subjects,
     * optionally intersected with their assigned sections, grades, or divisions.
     *
     * @return int[]
     */
    public function getDirectGuidanceTeacherUserIds(User $user): array
    {
        $assignedSubjects = $this->getAssignedSubjectIds($user);
        if (empty($assignedSubjects)) {
            return [];
        }

        $structuralDivs = $this->getExplicitStructuralDivisionIds($user);

        return $this->resolveTeachersForSubjects($assignedSubjects, $user->branch_id, $structuralDivs);
    }

    /**
     * @return int[]|null Null means unrestricted within the branch.
     */
    public function getAllowedSectionIds(User $user): ?array
    {
        $cacheKey = "u{$user->id}_allowed_sections";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user) || !$this->isScopedSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        if ($this->isScopedGeneralSupervisor($user)) {
            $assignedSections = $this->getAssignedSectionIds($user);
            $assignedGrades = $this->getAssignedGradeIds($user);
            $assignedDivisions = $this->getAssignedDivisionIds($user);

            if (empty($assignedSections) && empty($assignedGrades) && empty($assignedDivisions)) {
                $teamDivs = $this->getAllowedDivisionIds($user);
                if ($teamDivs === null) {
                    return $this->memo[$cacheKey] = null;
                }
                if (empty($teamDivs)) {
                    return $this->memo[$cacheKey] = [];
                }

                return $this->memo[$cacheKey] = Division::query()
                    ->whereIn('divisions.id', $teamDivs)
                    ->join('grades', 'grades.id', '=', 'divisions.grade_id')
                    ->whereNotNull('grades.section_id')
                    ->pluck('grades.section_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        $assignedSections = $this->getAssignedSectionIds($user);
        $assignedGrades = $this->getAssignedGradeIds($user);
        $assignedDivisions = $this->getAssignedDivisionIds($user);

        if (!empty($assignedSections) || !empty($assignedGrades) || !empty($assignedDivisions)) {
            $sectionIds = $assignedSections;

            if (!empty($assignedGrades)) {
                $fromGrades = Grade::query()
                    ->whereIn('id', $assignedGrades)
                    ->whereNotNull('section_id')
                    ->pluck('section_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $sectionIds = array_merge($sectionIds, $fromGrades);
            }

            if (!empty($assignedDivisions)) {
                $fromDivs = Division::query()
                    ->whereIn('divisions.id', $assignedDivisions)
                    ->join('grades', 'grades.id', '=', 'divisions.grade_id')
                    ->whereNotNull('grades.section_id')
                    ->pluck('grades.section_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $sectionIds = array_merge($sectionIds, $fromDivs);
            }

            return $this->memo[$cacheKey] = array_values(array_unique($sectionIds));
        }

        if ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback') {
            return $this->memo[$cacheKey] = null;
        }

        // For scoped roles with subject/teacher dimensions (e.g. academic mentor, admin supervisor),
        // don't artificially restrict teacher-subject intersection when no section is set.
        $dims = $this->getScopeDimensions($user);
        if (in_array('subjects', $dims, true) || in_array('teachers', $dims, true)) {
            return $this->memo[$cacheKey] = null;
        }

        return $this->memo[$cacheKey] = [];
    }

    /**
     * @return int[]|null
     */
    public function getAllowedGradeIds(User $user): ?array
    {
        $cacheKey = "u{$user->id}_allowed_grades";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user) || !$this->isScopedSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        if ($this->isScopedGeneralSupervisor($user)) {
            $assignedSections = $this->getAssignedSectionIds($user);
            $assignedGrades = $this->getAssignedGradeIds($user);
            $assignedDivisions = $this->getAssignedDivisionIds($user);

            if (empty($assignedSections) && empty($assignedGrades) && empty($assignedDivisions)) {
                $teamDivs = $this->getAllowedDivisionIds($user);
                if ($teamDivs === null) {
                    return $this->memo[$cacheKey] = null;
                }
                if (empty($teamDivs)) {
                    return $this->memo[$cacheKey] = [];
                }

                return $this->memo[$cacheKey] = Division::query()
                    ->whereIn('id', $teamDivs)
                    ->whereNotNull('grade_id')
                    ->pluck('grade_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        $assignedSections = $this->getAssignedSectionIds($user);
        $assignedGrades = $this->getAssignedGradeIds($user);
        $assignedDivisions = $this->getAssignedDivisionIds($user);

        if (!empty($assignedSections) || !empty($assignedGrades) || !empty($assignedDivisions)) {
            $gradeIds = $assignedGrades;

            if (!empty($assignedSections)) {
                $fromSections = Grade::query()
                    ->whereIn('section_id', $assignedSections)
                    ->when($user->branch_id, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $user->branch_id)->orWhereNull('branch_id')))
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $gradeIds = array_merge($gradeIds, $fromSections);
            }

            if (!empty($assignedDivisions)) {
                $fromDivs = Division::query()
                    ->whereIn('id', $assignedDivisions)
                    ->whereNotNull('grade_id')
                    ->pluck('grade_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $gradeIds = array_merge($gradeIds, $fromDivs);
            }

            return $this->memo[$cacheKey] = array_values(array_unique($gradeIds));
        }

        if ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback') {
            return $this->memo[$cacheKey] = null;
        }

        // Infer grades from allowed divisions of the supervisor's teachers/subjects
        $inferredDivs = $this->getAllowedDivisionIds($user);
        if ($inferredDivs === null) {
            return $this->memo[$cacheKey] = null;
        }

        if (empty($inferredDivs)) {
            return $this->memo[$cacheKey] = [];
        }

        $gradeIds = Division::query()
            ->whereIn('id', $inferredDivs)
            ->whereNotNull('grade_id')
            ->pluck('grade_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->memo[$cacheKey] = $gradeIds;
    }

    /**
     * @return int[]|null
     */
    public function getAllowedDivisionIds(User $user): ?array
    {
        $cacheKey = "u{$user->id}_allowed_divisions";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user) || !$this->isScopedSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        if ($this->isScopedGeneralSupervisor($user)) {
            $subIds = $this->getManagedAdminSupervisorUserIds($user);
            if (empty($subIds)) {
                return $this->memo[$cacheKey] = ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback' ? null : []);
            }

            $subs = User::with(['role', 'employee', 'supervisionOverride'])
                ->whereIn('id', $subIds)
                ->get();

            $merged = [];
            foreach ($subs as $sub) {
                $subDivs = $this->getAllowedDivisionIds($sub);
                if ($subDivs === null) {
                    return $this->memo[$cacheKey] = null;
                }
                $merged = array_merge($merged, $subDivs);
            }

            return $this->memo[$cacheKey] = array_values(array_unique(array_map('intval', $merged)));
        }

        $structuralDivisions = $this->getExplicitStructuralDivisionIds($user);
        if ($structuralDivisions !== null) {
            return $this->memo[$cacheKey] = $structuralDivisions;
        }

        if ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback') {
            return $this->memo[$cacheKey] = null;
        }

        // Close the "empty section = all branch students" leak:
        // infer divisions taught by the user's allowed teachers (and constrained by assigned subjects if any).
        $allowedTeachers = $this->getAllowedTeacherUserIds($user);
        $assignedSubjects = $this->getAssignedSubjectIds($user);

        if (empty($allowedTeachers) && empty($assignedSubjects)) {
            return $this->memo[$cacheKey] = [];
        }

        $semesterId = $this->getActiveSemesterId($user->branch_id);

        $dstDivs = DivisionSubjectTeacher::query()
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->when(!empty($assignedSubjects), fn ($q) => $q->whereIn('subject_id', $assignedSubjects))
            ->when(!empty($allowedTeachers), fn ($q) => $q->whereIn('teacher_id', $allowedTeachers))
            ->pluck('division_id');

        $ttDivs = MasterTimetable::query()
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->when(!empty($assignedSubjects), fn ($q) => $q->whereIn('subject_id', $assignedSubjects))
            ->when(!empty($allowedTeachers), fn ($q) => $q->whereIn('teacher_id', $allowedTeachers))
            ->pluck('division_id');

        $homeroomDivs = (!empty($allowedTeachers) && empty($assignedSubjects))
            ? Division::query()->whereIn('homeroom_teacher_id', $allowedTeachers)->pluck('id')
            : collect();

        $divisionIds = $dstDivs->concat($ttDivs)->concat($homeroomDivs)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (!empty($divisionIds) && $user->branch_id) {
            $divisionIds = Division::query()
                ->whereIn('id', $divisionIds)
                ->where(fn ($q) => $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id'))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return $this->memo[$cacheKey] = $divisionIds;
    }

    /**
     * @return int[]|null
     */
    public function getAllowedSubjectIds(User $user): ?array
    {
        $cacheKey = "u{$user->id}_allowed_subjects";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user) || !$this->isScopedSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        $dims = $this->getScopeDimensions($user);
        $assignedSubjects = $this->getAssignedSubjectIds($user);

        if (!in_array('subjects', $dims, true) && empty($assignedSubjects)) {
            return $this->memo[$cacheKey] = null;
        }

        if (!empty($assignedSubjects)) {
            return $this->memo[$cacheKey] = $assignedSubjects;
        }

        // Fallback: if a subject-scoped role has direct subordinate teachers via employee_managers, infer their subjects
        $managedTeacherIds = $this->getManagedTeacherUserIds($user);
        if (empty($managedTeacherIds)) {
            return $this->memo[$cacheKey] = ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback' ? null : []);
        }

        $semesterId = $this->getActiveSemesterId($user->branch_id);

        $dstSubjects = DivisionSubjectTeacher::query()
            ->whereIn('teacher_id', $managedTeacherIds)
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->pluck('subject_id');

        $ttSubjects = MasterTimetable::query()
            ->whereIn('teacher_id', $managedTeacherIds)
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->pluck('subject_id');

        $inferred = $dstSubjects->concat($ttSubjects)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        return $this->memo[$cacheKey] = $inferred;
    }

    /**
     * Unified multi-dimensional teacher scope resolver.
     * Supports intersection (subjects ∩ structural divisions) ∪ direct subordinate teachers.
     *
     * @return int[]|null
     */
    public function getAllowedTeacherUserIds(User $user, bool $includeSectionForAdminSupervisor = true): ?array
    {
        $flag = $includeSectionForAdminSupervisor ? '1' : '0';
        $cacheKey = "u{$user->id}_allowed_teachers_{$flag}";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user) || !$this->isScopedSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        if ($this->isScopedGeneralSupervisor($user)) {
            $subIds = $this->getManagedAdminSupervisorUserIds($user);
            if (empty($subIds)) {
                return $this->memo[$cacheKey] = ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback' ? null : []);
            }

            $subs = User::with(['role', 'employee', 'supervisionOverride'])
                ->whereIn('id', $subIds)
                ->get();

            $merged = [];
            foreach ($subs as $sub) {
                $subTeachers = $this->getAllowedTeacherUserIds($sub);
                if ($subTeachers === null) {
                    return $this->memo[$cacheKey] = null;
                }
                $merged = array_merge($merged, $subTeachers);
            }

            return $this->memo[$cacheKey] = array_values(array_unique(array_map('intval', $merged)));
        }

        $dims = $this->getScopeDimensions($user);
        $managedTeacherIds = $this->getManagedTeacherUserIds($user);
        $assignedSubjects = in_array('subjects', $dims, true) ? $this->getAssignedSubjectIds($user) : [];
        $structuralDivisions = $this->getExplicitStructuralDivisionIds($user);

        // If admin supervisor has explicit subordinate teachers and caller disabled section expansion
        if ($this->isAdminSupervisor($user) && !$includeSectionForAdminSupervisor && !empty($managedTeacherIds)) {
            return $this->memo[$cacheKey] = $managedTeacherIds;
        }

        $hasSubjects = !empty($assignedSubjects);
        $hasStructure = $structuralDivisions !== null;
        $hasDirect = !empty($managedTeacherIds);

        // Case 1: Intersect Subjects ∩ Structural Divisions (plus direct managed teachers)
        if ($hasSubjects && $hasStructure) {
            $subjectTeacherIds = $this->resolveTeachersForSubjects($assignedSubjects, $user->branch_id, $structuralDivisions);

            return $this->memo[$cacheKey] = array_values(array_unique(array_merge($subjectTeacherIds, $managedTeacherIds)));
        }

        // Case 2: Subjects only (plus direct managed teachers)
        if ($hasSubjects) {
            $subjectTeacherIds = $this->resolveTeachersForSubjects($assignedSubjects, $user->branch_id, null);

            return $this->memo[$cacheKey] = array_values(array_unique(array_merge($subjectTeacherIds, $managedTeacherIds)));
        }

        // Case 3: Structural divisions only (sections / grades / divisions) (plus direct managed teachers)
        if ($hasStructure) {
            if ($this->isAdminSupervisor($user) && !$includeSectionForAdminSupervisor && $hasDirect) {
                return $this->memo[$cacheKey] = $managedTeacherIds;
            }

            $sectionTeacherIds = $this->resolveTeachersInDivisions($structuralDivisions, $user->branch_id);

            return $this->memo[$cacheKey] = array_values(array_unique(array_merge($sectionTeacherIds, $managedTeacherIds)));
        }

        // Case 4: Direct subordinate teachers only
        if ($hasDirect) {
            return $this->memo[$cacheKey] = $managedTeacherIds;
        }

        // Case 5: No scope assigned at all — obey empty_scope_policy
        if ($this->getEffectiveEmptyPolicy($user) === 'branch_fallback') {
            return $this->memo[$cacheKey] = null;
        }

        return $this->memo[$cacheKey] = [];
    }

    /**
     * @return int[]|null Employee IDs (employees.id)
     */
    public function getAllowedEmployeeIds(User $user): ?array
    {
        $cacheKey = "u{$user->id}_allowed_employees";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        $roleName = $this->roleName($user);
        if (in_array($roleName, Role::HR_SPECIALIST_NAMES, true)) {
            return $this->memo[$cacheKey] = null;
        }

        if (!$this->isScopedSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        $allowedTeacherUserIds = $this->getAllowedTeacherUserIds($user);
        if ($allowedTeacherUserIds === null) {
            return $this->memo[$cacheKey] = null;
        }

        $teacherEmployeeIds = [];
        if (!empty($allowedTeacherUserIds)) {
            $teacherEmployeeIds = Employee::query()
                ->whereIn('user_id', $allowedTeacherUserIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $managedAllEmployeeIds = [];
        $user->loadMissing('employee');
        if ($user->employee) {
            $managedAllEmployeeIds = Employee::query()
                ->managedBy($user->employee->id)
                ->whereHas('user', fn ($q) => $this->applyBranchScope($q, $user->branch_id))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $this->memo[$cacheKey] = array_values(array_unique(array_merge($teacherEmployeeIds, $managedAllEmployeeIds)));
    }

    public function canAccessTeacher(User $user, int $teacherUserId): bool
    {
        $allowed = $this->getAllowedTeacherUserIds($user);
        if ($allowed === null) {
            return true;
        }

        return in_array($teacherUserId, $allowed, true);
    }

    public function assertCanAccessTeacher(User $user, int $teacherUserId): void
    {
        if (!$this->canAccessTeacher($user, $teacherUserId)) {
            abort(403, 'غير مصرح لك بالوصول إلى بيانات هذا المعلم خارج نطاق إشرافك.');
        }
    }

    public function canAccessDivision(User $user, int $divisionId): bool
    {
        $allowed = $this->getAllowedDivisionIds($user);
        if ($allowed === null) {
            return true;
        }

        return in_array($divisionId, $allowed, true);
    }

    public function assertCanAccessDivision(User $user, int $divisionId): void
    {
        if (!$this->canAccessDivision($user, $divisionId)) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الشعبة خارج نطاق مرحلتك.');
        }
    }

    public function canAccessGrade(User $user, int $gradeId): bool
    {
        $allowed = $this->getAllowedGradeIds($user);
        if ($allowed === null) {
            return true;
        }

        return in_array($gradeId, $allowed, true);
    }

    public function assertCanAccessGrade(User $user, int $gradeId): void
    {
        if (!$this->canAccessGrade($user, $gradeId)) {
            abort(403, 'غير مصرح لك بالوصول إلى هذا الصف خارج نطاق مرحلتك.');
        }
    }

    public function canAccessSubject(User $user, int $subjectId): bool
    {
        $allowed = $this->getAllowedSubjectIds($user);
        if ($allowed === null) {
            return true;
        }

        return in_array($subjectId, $allowed, true);
    }

    public function assertCanAccessSubject(User $user, int $subjectId): void
    {
        if (!$this->canAccessSubject($user, $subjectId)) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه المادة خارج نطاق توجيهك.');
        }
    }

    public function scopeStudentsQuery($query, User $user)
    {
        $allowedDivisions = $this->getAllowedDivisionIds($user);
        if ($allowedDivisions === null) {
            return $query;
        }

        if (empty($allowedDivisions)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('currentEnrollment', fn ($eq) => $eq->whereIn('division_id', $allowedDivisions));
    }

    public function scopeStudentRelatedQuery($query, User $user, string $studentRelation = 'student')
    {
        $allowedDivisions = $this->getAllowedDivisionIds($user);
        if ($allowedDivisions === null) {
            return $query;
        }

        if (empty($allowedDivisions)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas("{$studentRelation}.currentEnrollment", fn ($eq) => $eq->whereIn('division_id', $allowedDivisions));
    }

    public function canAccessStudent(User $user, int $studentId): bool
    {
        $allowedDivisions = $this->getAllowedDivisionIds($user);
        if ($allowedDivisions === null) {
            return true;
        }

        if (empty($allowedDivisions)) {
            return false;
        }

        return Enrollment::query()
            ->where('student_id', $studentId)
            ->whereIn('division_id', $allowedDivisions)
            ->exists();
    }

    public function assertCanAccessStudent(User $user, int $studentId): void
    {
        if (!$this->canAccessStudent($user, $studentId)) {
            abort(403, 'غير مصرح لك بالوصول إلى بيانات هذا الطالب خارج نطاق مرحلتك.');
        }
    }

    /**
     * @return array{mode: string, is_restricted: bool, is_unassigned: bool, label: string, teachers_count: int|null, sections_count: int|null, grades_count: int|null, divisions_count: int|null, subjects_count: int|null, empty_scope_policy: string}
     */
    public function describeScopeSummary(User $user): array
    {
        $emptyPolicy = $this->getEffectiveEmptyPolicy($user);

        if ($this->isBranchWideSupervisor($user)) {
            $directSubIds = $this->isHeadOfGuidance($user) ? $this->getAssignedSubjectIds($user) : [];
            $directCount = count($directSubIds);
            $hasDirectStructure = $directCount > 0 && (
                !empty($this->getAssignedSectionIds($user))
                || !empty($this->getAssignedGradeIds($user))
                || !empty($this->getAssignedDivisionIds($user))
            );
            $directTeachersCount = $directCount > 0
                ? count($this->getDirectGuidanceTeacherUserIds($user))
                : 0;

            return [
                'mode'                  => 'branch_wide',
                'is_restricted'         => false,
                'is_unassigned'         => false,
                'label'                 => $directCount > 0
                    ? ($hasDirectStructure
                        ? "نطاق شامل على مستوى الفرع + موجه مباشر لـ ({$directCount}) مادة في صفوف/مراحل محددة"
                        : "نطاق شامل على مستوى الفرع + موجه مباشر لـ ({$directCount}) مادة")
                    : 'نطاق شامل على مستوى الفرع بالكامل',
                'teachers_count'        => null,
                'sections_count'        => null,
                'grades_count'          => null,
                'divisions_count'       => null,
                'subjects_count'        => null,
                'direct_subjects_count' => $directCount,
                'direct_teachers_count' => $directTeachersCount,
                'empty_scope_policy'    => $emptyPolicy,
            ];
        }

        if (!$this->isScopedSupervisor($user)) {
            return [
                'mode'               => 'standard',
                'is_restricted'      => false,
                'is_unassigned'      => false,
                'label'              => 'حسب الصلاحيات العامة للدور',
                'teachers_count'     => null,
                'sections_count'     => null,
                'grades_count'       => null,
                'divisions_count'    => null,
                'subjects_count'     => null,
                'empty_scope_policy' => $emptyPolicy,
            ];
        }

        $cfg = $this->getRoleConfig($user);
        $allowedTeachers = $this->getAllowedTeacherUserIds($user);
        $allowedSections = $this->getAllowedSectionIds($user);
        $allowedGrades = $this->getAllowedGradeIds($user);
        $allowedDivisions = $this->getAllowedDivisionIds($user);
        $allowedSubjects = $this->getAllowedSubjectIds($user);

        if ($allowedTeachers === null && $allowedDivisions === null) {
            return [
                'mode'               => $cfg['scope_category'] === 'academic_leadership' ? 'vice_principal_general' : 'scoped_general',
                'is_restricted'      => false,
                'is_unassigned'      => false,
                'label'              => $this->isVicePrincipal($user)
                    ? 'وكيل عام (غير مقيد بقسم محدد)'
                    : 'نطاق مفتوح على مستوى الفرع (حسب سياسة النطاق الفارغ)',
                'teachers_count'     => null,
                'sections_count'     => null,
                'grades_count'       => null,
                'divisions_count'    => null,
                'subjects_count'     => null,
                'empty_scope_policy' => $emptyPolicy,
            ];
        }

        $tCount = $allowedTeachers !== null ? count($allowedTeachers) : null;
        $sCount = $allowedSections !== null ? count($allowedSections) : null;
        $gCount = $allowedGrades !== null ? count($allowedGrades) : null;
        $dCount = $allowedDivisions !== null ? count($allowedDivisions) : null;
        $subCount = $allowedSubjects !== null ? count($allowedSubjects) : null;

        $isGeneralTeam = $this->isScopedGeneralSupervisor($user);
        $managedAdminSupCount = $isGeneralTeam ? count($this->getManagedAdminSupervisorUserIds($user)) : 0;

        $isUnassigned = $isGeneralTeam
            ? ($managedAdminSupCount === 0 && ($tCount === 0))
            : (($tCount === 0)
                && (empty($this->getAssignedSectionIds($user)))
                && (empty($this->getAssignedGradeIds($user)))
                && (empty($this->getAssignedDivisionIds($user)))
                && (empty($this->getAssignedSubjectIds($user))));

        $mode = $isGeneralTeam
            ? 'general_supervisor_team'
            : match ($cfg['scope_category']) {
                'academic_leadership' => 'vice_principal_section',
                'academic_guidance'   => 'academic_mentor',
                'admin_supervision'   => 'admin_supervisor',
                default               => 'custom_scoped',
            };

        $label = $isUnassigned
            ? ($isGeneralTeam
                ? 'لم يتم إسناد مشرفين إداريين لهذا المشرف العام بعد'
                : 'لم يتم إسناد نطاق إشرافي لهذا الحساب بعد')
            : ($isGeneralTeam
                ? 'فريق المشرف العام (' . $managedAdminSupCount . ' مشرف إداري / ' . ($tCount ?? 0) . ' معلم)'
                : match ($cfg['scope_category']) {
                    'academic_leadership' => 'نطاق وكيل القسم الدراسي (' . ($gCount ?? 0) . ' صف / ' . ($tCount ?? 0) . ' معلم)',
                    'academic_guidance'   => 'معلمو المواد المسندة للموجه (' . ($subCount ?? 0) . ' مادة / ' . ($tCount ?? 0) . ' معلم)',
                    'admin_supervision'   => 'المعلمون التابعون للمشرف الإداري (' . ($tCount ?? 0) . ' معلم)',
                    default               => 'نطاق إشرافي مخصص (' . ($tCount ?? 0) . ' معلم / ' . ($dCount ?? 0) . ' شعبة)',
                });

        return [
            'mode'               => $mode,
            'is_restricted'      => true,
            'is_unassigned'      => $isUnassigned,
            'label'              => $label,
            'teachers_count'     => $tCount,
            'sections_count'     => $sCount,
            'grades_count'       => $gCount,
            'divisions_count'    => $dCount,
            'subjects_count'     => $subCount,
            'empty_scope_policy' => $emptyPolicy,
        ];
    }

    /**
     * Full diagnostic simulator: returns everything the supervisor effectively sees + permission mismatch warnings.
     */
    public function inspectEffectiveScope(User $user): array
    {
        $user->loadMissing(['role', 'supervisionOverride', 'employee.manager.user.role']);
        $roleConfig = $this->getRoleConfig($user);
        $summary = $this->describeScopeSummary($user);
        $branchId = $user->branch_id;

        $directMgrUser = $user->employee?->manager?->user;
        $directManager = $directMgrUser ? [
            'id'        => (int) $directMgrUser->id,
            'name'      => $directMgrUser->name,
            'role_name' => $directMgrUser->role?->name ?? '',
        ] : null;

        $managedAdminSupervisors = [];
        if ($this->isGeneralSupervisor($user)) {
            $subIds = $this->getManagedAdminSupervisorUserIds($user);
            if (!empty($subIds)) {
                $subUsers = User::with(['role', 'employee', 'supervisionOverride'])
                    ->whereIn('id', $subIds)
                    ->orderBy('name')
                    ->get();
                foreach ($subUsers as $subUser) {
                    $subTeachers = $this->getAllowedTeacherUserIds($subUser);
                    $managedAdminSupervisors[] = [
                        'id'             => (int) $subUser->id,
                        'name'           => $subUser->name,
                        'teachers_count' => $subTeachers !== null ? count($subTeachers) : null,
                    ];
                }
            }
        }

        $allowedSectionIds = $this->getAllowedSectionIds($user);
        $allowedGradeIds = $this->getAllowedGradeIds($user);
        $allowedDivisionIds = $this->getAllowedDivisionIds($user);
        $allowedSubjectIds = $this->getAllowedSubjectIds($user);
        $allowedTeacherIds = $this->getAllowedTeacherUserIds($user);

        $sections = Section::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when($allowedSectionIds !== null, fn ($q) => empty($allowedSectionIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedSectionIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $grades = Grade::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when($allowedGradeIds !== null, fn ($q) => empty($allowedGradeIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedGradeIds))
            ->orderBy('name')
            ->get(['id', 'name', 'section_id']);

        $divisions = Division::query()
            ->with('grade:id,name')
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when($allowedDivisionIds !== null, fn ($q) => empty($allowedDivisionIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedDivisionIds))
            ->orderBy('name')
            ->get(['id', 'name', 'grade_id']);

        $subjects = Subject::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when($allowedSubjectIds !== null, fn ($q) => empty($allowedSubjectIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedSubjectIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $managedTeacherMap = array_flip($this->getManagedTeacherUserIds($user));
        $assignedSubjects = $this->getAssignedSubjectIds($user);
        $structuralDivs = $this->getExplicitStructuralDivisionIds($user);

        $isBranchWideWithDirectSubjects = $this->isBranchWideSupervisor($user) && !empty($assignedSubjects);
        $directTeacherIds = $isBranchWideWithDirectSubjects
            ? $this->getDirectGuidanceTeacherUserIds($user)
            : [];
        $directTeacherMap = array_flip($directTeacherIds);

        $directSubjects = $isBranchWideWithDirectSubjects
            ? Subject::query()
                ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                ->whereIn('id', $assignedSubjects)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->values()
            : collect();

        $assignedSecIdsForDirect = $isBranchWideWithDirectSubjects ? $this->getAssignedSectionIds($user) : [];
        $directSections = !empty($assignedSecIdsForDirect)
            ? Section::query()
                ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                ->whereIn('id', $assignedSecIdsForDirect)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->values()
            : collect();

        $assignedGradeIdsForDirect = $isBranchWideWithDirectSubjects ? $this->getAssignedGradeIds($user) : [];
        $directGrades = !empty($assignedGradeIdsForDirect)
            ? Grade::query()
                ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                ->whereIn('id', $assignedGradeIdsForDirect)
                ->orderBy('name')
                ->get(['id', 'name', 'section_id'])
                ->values()
            : collect();

        $assignedDivIdsForDirect = $isBranchWideWithDirectSubjects ? $this->getAssignedDivisionIds($user) : [];
        $directDivisions = !empty($assignedDivIdsForDirect)
            ? Division::query()
                ->with('grade:id,name')
                ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                ->whereIn('id', $assignedDivIdsForDirect)
                ->orderBy('name')
                ->get(['id', 'name', 'grade_id'])
                ->map(fn ($d) => [
                    'id'         => (int) $d->id,
                    'name'       => $d->name,
                    'grade_id'   => (int) $d->grade_id,
                    'grade_name' => $d->grade?->name ?? '',
                ])
                ->values()
            : collect();

        $subjectTeacherMap = !empty($assignedSubjects)
            ? array_flip($this->resolveTeachersForSubjects($assignedSubjects, $branchId, $structuralDivs))
            : [];
        $structureTeacherMap = $structuralDivs !== null
            ? array_flip($this->resolveTeachersInDivisions($structuralDivs, $branchId))
            : [];

        $teachers = User::query()
            ->where('is_active', true)
            ->when($branchId, fn ($q) => $this->applyBranchScope($q, $branchId))
            ->whereHas('role', fn ($rq) => $rq->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher'))
            ->when($allowedTeacherIds !== null, fn ($q) => empty($allowedTeacherIds) ? $q->whereRaw('1 = 0') : $q->whereIn('id', $allowedTeacherIds))
            ->orderBy('name')
            ->get(['id', 'name', 'username'])
            ->map(function (User $t) use ($managedTeacherMap, $subjectTeacherMap, $structureTeacherMap, $directTeacherMap, $allowedTeacherIds) {
                $sources = [];
                if ($allowedTeacherIds === null) {
                    $sources[] = 'شامل الفرع';
                    if (isset($directTeacherMap[$t->id])) {
                        $sources[] = 'توجيه مباشر';
                    }
                } else {
                    if (isset($managedTeacherMap[$t->id])) {
                        $sources[] = 'إسناد مباشر';
                    }
                    if (isset($subjectTeacherMap[$t->id])) {
                        $sources[] = 'مادة مسندة';
                    }
                    if (isset($structureTeacherMap[$t->id]) && empty($subjectTeacherMap)) {
                        $sources[] = 'مرحلة/صف';
                    }
                }

                return [
                    'id'       => (int) $t->id,
                    'name'     => $t->name,
                    'username' => $t->username,
                    'sources'  => $sources,
                ];
            })
            ->values();

        $studentsCount = Enrollment::query()
            ->where('status', 'active')
            ->when($allowedDivisionIds !== null, fn ($q) => empty($allowedDivisionIds) ? $q->whereRaw('1 = 0') : $q->whereIn('division_id', $allowedDivisionIds))
            ->when($allowedDivisionIds === null && $branchId, fn ($q) => $q->whereHas('division', fn ($dq) => $dq->where('branch_id', $branchId)))
            ->distinct('student_id')
            ->count('student_id');

        // Permission mismatch warnings
        $permissionWarnings = [];
        $recommendedPerms = [
            'عرض الزيارات الصفية' => 'عرض الزيارات الصفية ضمن النطاق',
            'عرض دفاتر التحضير'   => 'عرض ومراجعة دفاتر تحضير المعلمين',
            'عرض دفاتر المتابعة'  => 'متابعة دفاتر المتابعة اليومية',
            'عرض الخطط الدراسية'  => 'الاطلاع على الخطط الدراسية',
            'عرض التقييمات'       => 'استعراض تقارير التقييمات',
        ];

        if ($this->isScopedSupervisor($user) || $this->isBranchWideSupervisor($user)) {
            foreach ($recommendedPerms as $permName => $desc) {
                if (!$user->hasPermission($permName)) {
                    $permissionWarnings[] = [
                        'permission'  => $permName,
                        'description' => $desc,
                    ];
                }
            }
        }

        return [
            'user' => [
                'id'        => (int) $user->id,
                'name'      => $user->name,
                'username'  => $user->username,
                'role_name' => $user->role?->name ?? '',
            ],
            'role_config'          => $roleConfig,
            'override'             => $user->supervisionOverride ? [
                'empty_scope_policy' => $user->supervisionOverride->empty_scope_policy,
                'notes'              => $user->supervisionOverride->notes,
            ] : null,
            'summary'              => $summary,
            'is_unrestricted_all'  => $allowedTeacherIds === null && $allowedDivisionIds === null,
            'sections'             => $sections,
            'grades'               => $grades,
            'divisions'            => $divisions->map(fn ($d) => [
                'id'         => (int) $d->id,
                'name'       => $d->name,
                'grade_id'   => (int) $d->grade_id,
                'grade_name' => $d->grade?->name ?? '',
            ])->values(),
            'subjects'             => $subjects,
            'direct_subjects'      => $directSubjects,
            'direct_sections'      => $directSections,
            'direct_grades'        => $directGrades,
            'direct_divisions'     => $directDivisions,
            'direct_teacher_ids'   => $directTeacherIds,
            'direct_manager'       => $directManager,
            'managed_admin_supervisors' => $managedAdminSupervisors,
            'teachers'             => $teachers,
            'students_count'       => $studentsCount,
            'permission_warnings'  => $permissionWarnings,
        ];
    }

    /**
     * @return int[]
     */
    private function getManagedTeacherUserIds(User $user): array
    {
        $user->loadMissing('employee');
        if (!$user->employee) {
            return [];
        }

        return Employee::query()
            ->managedBy($user->employee->id)
            ->whereHas('user', function ($uq) use ($user) {
                $this->applyBranchScope($uq, $user->branch_id)
                    ->where('is_active', true)
                    ->whereHas('role', function ($rq) {
                        $rq->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher');
                    });
            })
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param int[] $divisionIds
     * @return int[]
     */
    private function resolveTeachersInDivisions(array $divisionIds, ?int $branchId): array
    {
        if (empty($divisionIds)) {
            return [];
        }

        $semesterId = $this->getActiveSemesterId($branchId);

        $dstTeachers = DivisionSubjectTeacher::query()
            ->whereIn('division_id', $divisionIds)
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->pluck('teacher_id');

        $ttTeachers = MasterTimetable::query()
            ->whereIn('division_id', $divisionIds)
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->pluck('teacher_id');

        $homeroomTeachers = Division::query()
            ->whereIn('id', $divisionIds)
            ->whereNotNull('homeroom_teacher_id')
            ->pluck('homeroom_teacher_id');

        $candidateIds = $dstTeachers
            ->concat($ttTeachers)
            ->concat($homeroomTeachers)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        return $this->filterTeachersInBranch($candidateIds, $branchId);
    }

    /**
     * @param int[] $subjectIds
     * @param int[]|null $allowedDivisionIds
     * @return int[]
     */
    private function resolveTeachersForSubjects(array $subjectIds, ?int $branchId, ?array $allowedDivisionIds = null): array
    {
        if (empty($subjectIds)) {
            return [];
        }

        if ($allowedDivisionIds !== null && empty($allowedDivisionIds)) {
            return [];
        }

        $semesterId = $this->getActiveSemesterId($branchId);

        $dstQuery = DivisionSubjectTeacher::query()
            ->whereIn('subject_id', $subjectIds)
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->when($branchId, fn ($q) => $q->whereHas('division.grade', fn ($gq) => $gq->where('branch_id', $branchId)->orWhereNull('branch_id')));

        $ttQuery = MasterTimetable::query()
            ->whereIn('subject_id', $subjectIds)
            ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->when($branchId, fn ($q) => $q->whereHas('division.grade', fn ($gq) => $gq->where('branch_id', $branchId)->orWhereNull('branch_id')));

        $candidateIds = $dstQuery->pluck('teacher_id')
            ->concat($ttQuery->pluck('teacher_id'))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        return $this->filterTeachersInBranch($candidateIds, $branchId);
    }

    /**
     * @param int[] $candidateIds
     * @return int[]
     */
    private function filterTeachersInBranch(array $candidateIds, ?int $branchId): array
    {
        if (empty($candidateIds)) {
            return [];
        }

        return User::query()
            ->whereIn('id', $candidateIds)
            ->when($branchId, fn ($q) => $this->applyBranchScope($q, $branchId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function applyBranchScope($query, ?int $branchId)
    {
        if (!$branchId) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
    }

    private function getActiveSemesterId(?int $branchId): ?int
    {
        $cacheKey = 'branch_' . ($branchId ?? 'all') . '_active_semester';
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        $year = AcademicYear::where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->first() ?? AcademicYear::where('is_active', true)->first();

        $semester = Semester::where('is_active', true)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->first() ?? Semester::where('is_active', true)->first();

        return $this->memo[$cacheKey] = $semester?->id ? (int) $semester->id : null;
    }
}
