<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\MasterTimetable;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SupervisionScopeService
{
    private static ?bool $hasUserSectionsTable = null;
    private static ?bool $hasUserSubjectsTable = null;

    /** @var array<string, mixed> */
    private array $memo = [];

    public static function resetCache(): void
    {
        self::$hasUserSectionsTable = null;
        self::$hasUserSubjectsTable = null;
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

    private function hasUserSectionsTable(): bool
    {
        if (self::$hasUserSectionsTable === null) {
            self::$hasUserSectionsTable = Schema::hasTable('user_sections');
        }

        return self::$hasUserSectionsTable;
    }

    private function hasUserSubjectsTable(): bool
    {
        if (self::$hasUserSubjectsTable === null) {
            self::$hasUserSubjectsTable = Schema::hasTable('user_subjects');
        }

        return self::$hasUserSubjectsTable;
    }

    private function roleName(?User $user): string
    {
        if (!$user) {
            return '';
        }

        $user->loadMissing('role');

        return trim((string) ($user->role?->name ?? ''));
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

    public function isBranchWideSupervisor(?User $user): bool
    {
        return $this->isUnrestrictedLeadership($user)
            || $this->isGeneralSupervisor($user)
            || $this->isHeadOfGuidance($user);
    }

    public function isVicePrincipal(?User $user): bool
    {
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
        return in_array($this->roleName($user), Role::ADMIN_SUPERVISOR_NAMES, true);
    }

    public function isAcademicMentor(?User $user): bool
    {
        if ($this->isHeadOfGuidance($user)) {
            return false;
        }

        return in_array($this->roleName($user), Role::ACADEMIC_MENTOR_NAMES, true);
    }

    /**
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

        // Fallback inference by VP role title when explicit rows aren't attached yet (e.g. 'وكيل قسم الثانوية' / 'وكيل قسم الأساسي')
        if (empty($sectionIds) && $this->isVicePrincipal($user)) {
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
     * @return int[]|null Null means unrestricted within the branch.
     */
    public function getAllowedSectionIds(User $user): ?array
    {
        if ($this->isBranchWideSupervisor($user)) {
            return null;
        }

        if ($this->isVicePrincipal($user) || $this->isAdminSupervisor($user) || $this->isAcademicMentor($user)) {
            $assigned = $this->getAssignedSectionIds($user);

            return !empty($assigned) ? $assigned : null;
        }

        return null;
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

        $sectionIds = $this->getAllowedSectionIds($user);
        if ($sectionIds === null) {
            return $this->memo[$cacheKey] = null;
        }

        if (empty($sectionIds)) {
            return $this->memo[$cacheKey] = [];
        }

        $gradeIds = Grade::query()
            ->whereIn('section_id', $sectionIds)
            ->when($user->branch_id, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $user->branch_id)->orWhereNull('branch_id')))
            ->pluck('id')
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

        $gradeIds = $this->getAllowedGradeIds($user);
        if ($gradeIds === null) {
            return $this->memo[$cacheKey] = null;
        }

        if (empty($gradeIds)) {
            return $this->memo[$cacheKey] = [];
        }

        $divisionIds = Division::query()
            ->whereIn('grade_id', $gradeIds)
            ->when($user->branch_id, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $user->branch_id)->orWhereNull('branch_id')))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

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

        if (!$this->isAcademicMentor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        $assignedSubjects = $this->getAssignedSubjectIds($user);
        if (!empty($assignedSubjects)) {
            return $this->memo[$cacheKey] = $assignedSubjects;
        }

        // Fallback: if mentor has direct subordinate teachers via employee_managers, infer their subjects
        $managedTeacherIds = $this->getManagedTeacherUserIds($user);
        if (empty($managedTeacherIds)) {
            return $this->memo[$cacheKey] = [];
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
     * @return int[]|null
     */
    public function getAllowedTeacherUserIds(User $user, bool $includeSectionForAdminSupervisor = true): ?array
    {
        $flag = $includeSectionForAdminSupervisor ? '1' : '0';
        $cacheKey = "u{$user->id}_allowed_teachers_{$flag}";
        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        if ($this->isBranchWideSupervisor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        $managedTeacherIds = $this->getManagedTeacherUserIds($user);

        if ($this->isVicePrincipal($user)) {
            $allowedDivisions = $this->getAllowedDivisionIds($user);
            if ($allowedDivisions === null) {
                return $this->memo[$cacheKey] = null;
            }

            $sectionTeacherIds = $this->resolveTeachersInDivisions($allowedDivisions, $user->branch_id);

            return $this->memo[$cacheKey] = array_values(array_unique(array_merge($sectionTeacherIds, $managedTeacherIds)));
        }

        if ($this->isAdminSupervisor($user)) {
            if (!empty($managedTeacherIds)) {
                if ($includeSectionForAdminSupervisor) {
                    $allowedDivisions = $this->getAllowedDivisionIds($user);
                    if ($allowedDivisions !== null && !empty($allowedDivisions)) {
                        $sectionTeacherIds = $this->resolveTeachersInDivisions($allowedDivisions, $user->branch_id);

                        return $this->memo[$cacheKey] = array_values(array_unique(array_merge($managedTeacherIds, $sectionTeacherIds)));
                    }
                }

                return $this->memo[$cacheKey] = $managedTeacherIds;
            }

            $allowedDivisions = $this->getAllowedDivisionIds($user);
            if ($includeSectionForAdminSupervisor && $allowedDivisions !== null && !empty($allowedDivisions)) {
                return $this->memo[$cacheKey] = $this->resolveTeachersInDivisions($allowedDivisions, $user->branch_id);
            }

            return $this->memo[$cacheKey] = [];
        }

        if ($this->isAcademicMentor($user)) {
            $assignedSubjects = $this->getAssignedSubjectIds($user);
            if (empty($assignedSubjects)) {
                return $this->memo[$cacheKey] = $managedTeacherIds;
            }

            $allowedDivisions = $this->getAllowedDivisionIds($user);
            $subjectTeacherIds = $this->resolveTeachersForSubjects($assignedSubjects, $user->branch_id, $allowedDivisions);

            return $this->memo[$cacheKey] = array_values(array_unique(array_merge($subjectTeacherIds, $managedTeacherIds)));
        }

        return $this->memo[$cacheKey] = null;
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

        if (!$this->isAdminSupervisor($user) && !$this->isVicePrincipal($user) && !$this->isAcademicMentor($user)) {
            return $this->memo[$cacheKey] = null;
        }

        if ($this->isVicePrincipal($user) && $this->getAllowedSectionIds($user) === null) {
            return $this->memo[$cacheKey] = null;
        }

        $allowedTeacherUserIds = $this->getAllowedTeacherUserIds($user);
        $teacherEmployeeIds = [];
        if ($allowedTeacherUserIds !== null && !empty($allowedTeacherUserIds)) {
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

    /**
     * تصفية استعلامات موديل Student حسب الشعب/المراحل المسموحة للوكيل أو المشرف.
     */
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

    /**
     * تصفية السجلات المرتبطة بالطالب (مخالفات، تعهدات، استدعاءات، زيارات، إنجازات) حسب الشعب المسموحة.
     */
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

        return \App\Models\Enrollment::query()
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
     * @return array{mode: string, is_restricted: bool, is_unassigned: bool, label: string, teachers_count: int|null, sections_count: int|null, subjects_count: int|null}
     */
    public function describeScopeSummary(User $user): array
    {
        if ($this->isBranchWideSupervisor($user)) {
            return [
                'mode' => 'branch_wide',
                'is_restricted' => false,
                'is_unassigned' => false,
                'label' => 'نطاق شامل على مستوى الفرع بالكامل',
                'teachers_count' => null,
                'sections_count' => null,
                'subjects_count' => null,
            ];
        }

        if ($this->isVicePrincipal($user)) {
            $sections = $this->getAllowedSectionIds($user);
            if ($sections === null) {
                return [
                    'mode' => 'vice_principal_general',
                    'is_restricted' => false,
                    'is_unassigned' => false,
                    'label' => 'وكيل عام (غير مقيد بقسم محدد)',
                    'teachers_count' => null,
                    'sections_count' => null,
                    'subjects_count' => null,
                ];
            }

            $teachers = $this->getAllowedTeacherUserIds($user) ?? [];

            return [
                'mode' => 'vice_principal_section',
                'is_restricted' => true,
                'is_unassigned' => empty($sections) && empty($teachers),
                'label' => 'نطاق وكيل القسم الدراسي (' . count($sections) . ' مرحلة / ' . count($teachers) . ' معلم)',
                'teachers_count' => count($teachers),
                'sections_count' => count($sections),
                'subjects_count' => null,
            ];
        }

        if ($this->isAdminSupervisor($user)) {
            $teachers = $this->getAllowedTeacherUserIds($user) ?? [];
            $sections = $this->getAllowedSectionIds($user);

            return [
                'mode' => 'admin_supervisor',
                'is_restricted' => true,
                'is_unassigned' => empty($teachers),
                'label' => empty($teachers)
                    ? 'لم يتم إسناد معلمين أو مرحلة لك بعد'
                    : 'المعلمون التابعون للمشرف الإداري (' . count($teachers) . ' معلم)',
                'teachers_count' => count($teachers),
                'sections_count' => $sections !== null ? count($sections) : null,
                'subjects_count' => null,
            ];
        }

        if ($this->isAcademicMentor($user)) {
            $subjects = $this->getAllowedSubjectIds($user) ?? [];
            $teachers = $this->getAllowedTeacherUserIds($user) ?? [];

            return [
                'mode' => 'academic_mentor',
                'is_restricted' => true,
                'is_unassigned' => empty($subjects) && empty($teachers),
                'label' => empty($subjects) && empty($teachers)
                    ? 'لم يتم إسناد مواد دراسية أو معلمين لتوجيهك بعد'
                    : 'معلمو المواد المسندة للموجه (' . count($subjects) . ' مادة / ' . count($teachers) . ' معلم)',
                'teachers_count' => count($teachers),
                'sections_count' => null,
                'subjects_count' => count($subjects),
            ];
        }

        return [
            'mode' => 'standard',
            'is_restricted' => false,
            'is_unassigned' => false,
            'label' => 'حسب الصلاحيات العامة للدور',
            'teachers_count' => null,
            'sections_count' => null,
            'subjects_count' => null,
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
