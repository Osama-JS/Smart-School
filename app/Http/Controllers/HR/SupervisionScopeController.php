<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\DivisionSubjectTeacher;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\MasterTimetable;
use App\Models\Role;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserSupervisionOverride;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class SupervisionScopeController extends Controller
{
    public function __construct(private SupervisionScopeService $scopeService)
    {
    }

    private function canSwitchBranches(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->role?->name === 'مدير النظام' || $user->isChairman();
    }

    private function resolveTargetBranchId(Request $request, ?int $explicitBranchId = null): ?int
    {
        $user = $request->user();

        if ($this->canSwitchBranches($user)) {
            if ($explicitBranchId) {
                return $explicitBranchId;
            }

            if ($request->filled('branch_id')) {
                return $request->integer('branch_id') ?: null;
            }

            if ($user?->isChairman()) {
                $sessionBranch = $request->session()->get('chairman_active_branch_id');
                if ($sessionBranch && $sessionBranch !== 'all') {
                    return (int) $sessionBranch;
                }
            }

            return $user?->branch_id ?: (Branch::where('is_active', true)->orderBy('id')->value('id') ?: null);
        }

        return $user?->branch_id ?: null;
    }

    private function ensureSameBranchScope(Request $request, User $targetUser): void
    {
        $authUser = $request->user();
        if ($this->canSwitchBranches($authUser)) {
            return;
        }

        if ($authUser?->branch_id && (int) $targetUser->branch_id !== (int) $authUser->branch_id) {
            abort(403, 'غير مصرح لك بتعديل نطاق موظف خارج فرعك.');
        }
    }

    private function getActiveSemesterId(?int $branchId, ?int $requestedSemesterId = null): ?int
    {
        if ($requestedSemesterId) {
            $sem = Semester::find($requestedSemesterId);
            if ($sem) {
                return (int) $sem->id;
            }
        }

        $year = AcademicYear::where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->first() ?? AcademicYear::where('is_active', true)->first();

        $semester = Semester::where('is_active', true)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->first() ?? Semester::where('is_active', true)->first();

        return $semester?->id ? (int) $semester->id : null;
    }

    public function index(Request $request)
    {
        $authUser = $request->user();
        $canSwitchBranches = $this->canSwitchBranches($authUser);
        $branchId = $this->resolveTargetBranchId($request);

        $branches = $canSwitchBranches
            ? Branch::select('id', 'name')->where('is_active', true)->orderBy('name')->get()
            : [];

        $academicYears = AcademicYear::with(['semesters:id,academic_year_id,name,is_active'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->get(['id', 'name', 'branch_id', 'is_active']);

        $semesters = $academicYears->flatMap(fn ($y) => $y->semesters->map(fn ($s) => [
            'id'         => (int) $s->id,
            'name'       => $s->name,
            'year_name'  => $y->name,
            'is_active'  => (bool) $s->is_active,
        ]))->values();

        $hasUserSections = $this->scopeService->hasUserSectionsTable();
        $hasUserGrades = $this->scopeService->hasUserGradesTable();
        $hasUserDivisions = $this->scopeService->hasUserDivisionsTable();
        $hasUserSubjects = $this->scopeService->hasUserSubjectsTable();
        $hasOverrides = $this->scopeService->hasSupervisionOverridesTable();

        $sectionsRaw = Section::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $gradesRaw = Grade::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'section_id', 'name']);

        $divisionsRaw = Division::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'grade_id', 'homeroom_teacher_id', 'name']);

        $subjectsRaw = Subject::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $requestedSemesterId = $request->integer('semester_id') ?: null;
        $semesterId = $this->getActiveSemesterId($branchId, $requestedSemesterId);
        $divisionIds = $divisionsRaw->pluck('id')->all();

        $dstRows = !empty($divisionIds)
            ? DivisionSubjectTeacher::query()
                ->whereIn('division_id', $divisionIds)
                ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
                ->get(['division_id', 'subject_id', 'teacher_id'])
            : collect();

        $ttRows = !empty($divisionIds)
            ? MasterTimetable::query()
                ->whereIn('division_id', $divisionIds)
                ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
                ->get(['division_id', 'subject_id', 'teacher_id'])
            : collect();

        $gradeToSection = $gradesRaw->pluck('section_id', 'id');
        $divisionToSection = [];
        foreach ($divisionsRaw as $div) {
            $divisionToSection[$div->id] = (int) ($gradeToSection[$div->grade_id] ?? 0);
        }

        $sectionTeacherIds = [];
        $subjectTeacherIds = [];
        $teacherSubjectIds = [];
        $teacherSectionIds = [];
        $teacherSectionPeriodCount = [];
        $teacherSlotCount = [];

        foreach ($divisionsRaw as $div) {
            $secId = $divisionToSection[$div->id] ?? 0;
            if ($div->homeroom_teacher_id && $secId > 0) {
                $tid = (int) $div->homeroom_teacher_id;
                $sectionTeacherIds[$secId][$tid] = true;
                $teacherSectionIds[$tid][$secId] = true;
            }
        }

        foreach ($dstRows->concat($ttRows) as $alloc) {
            $tid = (int) $alloc->teacher_id;
            $subId = (int) $alloc->subject_id;
            $divId = (int) $alloc->division_id;
            $secId = $divisionToSection[$divId] ?? 0;

            if ($tid <= 0) {
                continue;
            }
            $teacherSlotCount[$tid] = ($teacherSlotCount[$tid] ?? 0) + 1;
            if ($secId > 0) {
                $sectionTeacherIds[$secId][$tid] = true;
                $teacherSectionIds[$tid][$secId] = true;
                $teacherSectionPeriodCount[$tid][$secId] = ($teacherSectionPeriodCount[$tid][$secId] ?? 0) + 1;
            }
            if ($subId > 0) {
                $subjectTeacherIds[$subId][$tid] = true;
                $teacherSubjectIds[$tid][$subId] = true;
            }
        }

        // Staff users in branch
        $staffWithRelations = [
            'role',
            'employee.department:id,name',
            'employee.manager.user:id,name,role_id',
            'employee.managers.user:id,name',
            'employee.managers.user.role:id,name',
        ];
        if ($hasUserSections) {
            $staffWithRelations[] = 'assignedSections:id,name';
        }
        if ($hasUserGrades) {
            $staffWithRelations[] = 'assignedGrades:id,name,section_id';
        }
        if ($hasUserDivisions) {
            $staffWithRelations[] = 'assignedDivisions:id,name,grade_id';
        }
        if ($hasUserSubjects) {
            $staffWithRelations[] = 'assignedSubjects:id,name';
        }
        if ($hasOverrides) {
            $staffWithRelations[] = 'supervisionOverride';
        }

        $staffUsers = User::with($staffWithRelations)
            ->where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereHas('role', fn ($q) => $q->whereNotIn('name', Role::NON_STAFF_NAMES))
            ->orderBy('name')
            ->get();

        $vicePrincipals = [];
        $executiveManagers = [];
        $headsOfGuidance = [];
        $academicMentors = [];
        $generalSupervisors = [];
        $adminSupervisors = [];
        $customSupervisors = [];
        $teachers = [];

        $adminSupervisorUserIdsMap = [];
        foreach ($staffUsers as $u) {
            if ($this->scopeService->isAdminSupervisor($u)) {
                $adminSupervisorUserIdsMap[$u->id] = true;
            }
        }

        $mentorCountBySubject = [];
        $adminSupervisorSubordinateUserIds = [];

        $teacherUsers = $staffUsers->filter(function (User $u) {
            $rName = trim((string) ($u->role?->name ?? ''));
            return str_contains($rName, 'معلم') || $rName === 'Teacher';
        });

        $subjectNamesMap = $subjectsRaw->pluck('name', 'id');
        $sectionNamesMap = $sectionsRaw->pluck('name', 'id');

        $teachersWithoutPrimaryManager = [];
        $teachersWithoutEmployee = [];
        $teachersWithoutTimetable = [];

        foreach ($teacherUsers as $t) {
            $emp = $t->employee;
            $managersList = [];
            $hasAdminSup = false;
            $hasPrimaryManager = false;

            if ($emp) {
                $seenMgrEmpIds = [];
                foreach ($emp->managers as $mEmp) {
                    $seenMgrEmpIds[$mEmp->id] = true;
                    $mUser = $mEmp->user;
                    if (!$mUser) {
                        continue;
                    }
                    $isPrimary = (bool) ($mEmp->pivot?->is_primary ?? false);
                    if ($isPrimary) {
                        $hasPrimaryManager = true;
                    }
                    $isAdminSup = isset($adminSupervisorUserIdsMap[$mUser->id]);
                    if ($isAdminSup) {
                        $hasAdminSup = true;
                        $adminSupervisorSubordinateUserIds[$mUser->id][] = $t->id;
                    }
                    $managersList[] = [
                        'employee_id'         => (int) $mEmp->id,
                        'user_id'             => (int) $mUser->id,
                        'name'                => $mUser->name,
                        'role_name'           => $mUser->role?->name ?? '',
                        'is_admin_supervisor' => $isAdminSup,
                        'is_primary'          => $isPrimary,
                    ];
                }

                if ($emp->manager_id && !isset($seenMgrEmpIds[$emp->manager_id]) && $emp->manager?->user) {
                    $mUser = $emp->manager->user;
                    $hasPrimaryManager = true;
                    $isAdminSup = isset($adminSupervisorUserIdsMap[$mUser->id]);
                    if ($isAdminSup) {
                        $hasAdminSup = true;
                        $adminSupervisorSubordinateUserIds[$mUser->id][] = $t->id;
                    }
                    $managersList[] = [
                        'employee_id'         => (int) $emp->manager_id,
                        'user_id'             => (int) $mUser->id,
                        'name'                => $mUser->name,
                        'role_name'           => $mUser->role?->name ?? '',
                        'is_admin_supervisor' => $isAdminSup,
                        'is_primary'          => true,
                    ];
                }
            } else {
                $teachersWithoutEmployee[] = ['id' => (int) $t->id, 'name' => $t->name];
            }

            if (!$hasPrimaryManager) {
                $teachersWithoutPrimaryManager[] = ['id' => (int) $t->id, 'name' => $t->name];
            }

            $slotCount = (int) ($teacherSlotCount[$t->id] ?? 0);
            if ($slotCount === 0) {
                $teachersWithoutTimetable[] = ['id' => (int) $t->id, 'name' => $t->name];
            }

            $tSubIds = array_map('intval', array_keys($teacherSubjectIds[$t->id] ?? []));
            $tSecIds = array_map('intval', array_keys($teacherSectionIds[$t->id] ?? []));

            $teachers[] = [
                'id'                   => (int) $t->id,
                'employee_id'          => $emp?->id ? (int) $emp->id : null,
                'name'                 => $t->name,
                'username'             => $t->username,
                'department_name'      => $emp?->department?->name ?? '—',
                'specialization'       => $emp?->specialization ?? '',
                'subject_ids'          => $tSubIds,
                'subject_names'        => array_values(array_filter(array_map(fn ($id) => $subjectNamesMap[$id] ?? null, $tSubIds))),
                'section_ids'          => $tSecIds,
                'section_names'        => array_values(array_filter(array_map(fn ($id) => $sectionNamesMap[$id] ?? null, $tSecIds))),
                'managers'             => $managersList,
                'has_admin_supervisor' => $hasAdminSup,
                'has_primary_manager'  => $hasPrimaryManager,
                'slots_count'          => $slotCount,
            ];
        }

        $sectionCoveredTeacherMap = [];
        foreach ($staffUsers as $u) {
            $assignedSecIds = $hasUserSections
                ? $u->assignedSections->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];
            $assignedGradeIds = $hasUserGrades
                ? $u->assignedGrades->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];
            $assignedDivIds = $hasUserDivisions
                ? $u->assignedDivisions->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];
            $assignedSubIds = $hasUserSubjects
                ? $u->assignedSubjects->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];

            $roleConfig = $this->scopeService->getRoleConfig($u);
            $overridePolicy = $hasOverrides ? $u->supervisionOverride?->empty_scope_policy : null;
            $effectiveEmptyPolicy = $this->scopeService->getEffectiveEmptyPolicy($u);

            $basePayload = [
                'id'                      => (int) $u->id,
                'employee_id'             => $u->employee?->id ? (int) $u->employee->id : null,
                'name'                    => $u->name,
                'username'                => $u->username,
                'role_name'               => $u->role?->name ?? '',
                'role_config'             => $roleConfig,
                'primary_manager_user_id' => $u->employee?->manager?->user_id ? (int) $u->employee->manager->user_id : null,
                'primary_manager_name'    => $u->employee?->manager?->user?->name,
                'assigned_section_ids'    => $assignedSecIds,
                'assigned_grade_ids'      => $assignedGradeIds,
                'assigned_division_ids'   => $assignedDivIds,
                'assigned_subject_ids'    => $assignedSubIds,
                'effective_empty_policy'  => $effectiveEmptyPolicy,
                'override_empty_policy'   => $overridePolicy,
                'scope_summary'           => $this->scopeService->describeScopeSummary($u),
            ];

            if ($this->scopeService->isVicePrincipal($u)) {
                $vicePrincipals[] = array_merge($basePayload, [
                    'effective_section_ids' => $this->scopeService->getAssignedSectionIds($u),
                    'effective_grade_ids'   => $this->scopeService->getAllowedGradeIds($u),
                    'is_executive_fallback' => false,
                ]);
            } elseif (in_array(trim((string) ($u->role?->name ?? '')), ['مدير تنفيذي', 'المدير التنفيذي'], true)) {
                $executiveManagers[] = array_merge($basePayload, [
                    'effective_section_ids' => !empty($assignedSecIds)
                        ? $assignedSecIds
                        : $sectionsRaw->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'effective_grade_ids'   => null,
                    'is_executive_fallback' => true,
                ]);
            } elseif ($this->scopeService->isHeadOfGuidance($u)) {
                foreach ($assignedSubIds as $sid) {
                    $mentorCountBySubject[$sid] = ($mentorCountBySubject[$sid] ?? 0) + 1;
                }
                $headsOfGuidance[] = array_merge($basePayload, [
                    'direct_teacher_count' => count($this->scopeService->getDirectGuidanceTeacherUserIds($u)),
                ]);
            } elseif ($this->scopeService->isAcademicMentor($u)) {
                foreach ($assignedSubIds as $sid) {
                    $mentorCountBySubject[$sid] = ($mentorCountBySubject[$sid] ?? 0) + 1;
                }
                $academicMentors[] = array_merge($basePayload, [
                    'allowed_teacher_count' => count($this->scopeService->getAllowedTeacherUserIds($u) ?? []),
                ]);
            } elseif ($this->scopeService->isGeneralSupervisor($u)) {
                $allowedT = $this->scopeService->getAllowedTeacherUserIds($u);
                $generalSupervisors[] = array_merge($basePayload, [
                    'managed_admin_supervisor_user_ids' => $this->scopeService->getManagedAdminSupervisorUserIds($u),
                    'direct_manager_user_id'            => $u->employee?->manager?->user_id ? (int) $u->employee->manager->user_id : null,
                    'direct_manager_name'               => $u->employee?->manager?->user?->name,
                    'is_scoped_team'                    => $this->scopeService->isScopedGeneralSupervisor($u),
                    'effective_teacher_count'           => $allowedT === null ? null : count($allowedT),
                ]);
            } elseif ($this->scopeService->isAdminSupervisor($u)) {
                $subordinateIds = array_values(array_unique($adminSupervisorSubordinateUserIds[$u->id] ?? []));
                $allowedT = $this->scopeService->getAllowedTeacherUserIds($u);
                if ((!empty($assignedSecIds) || !empty($assignedGradeIds) || !empty($assignedDivIds)) && is_array($allowedT)) {
                    foreach ($allowedT as $tid) {
                        $sectionCoveredTeacherMap[(int) $tid] = true;
                    }
                }
                $adminSupervisors[] = array_merge($basePayload, [
                    'subordinate_teacher_user_ids' => $subordinateIds,
                    'effective_teacher_count'      => $allowedT === null ? count($teachers) : count($allowedT),
                ]);
            } elseif ($roleConfig['supervision_mode'] === 'scoped' && $roleConfig['scope_category'] === 'custom') {
                foreach ($assignedSubIds as $sid) {
                    $mentorCountBySubject[$sid] = ($mentorCountBySubject[$sid] ?? 0) + 1;
                }
                $subordinateIds = array_values(array_unique($adminSupervisorSubordinateUserIds[$u->id] ?? []));
                $customSupervisors[] = array_merge($basePayload, [
                    'subordinate_teacher_user_ids' => $subordinateIds,
                    'allowed_teacher_count'        => $this->scopeService->getAllowedTeacherUserIds($u) === null
                        ? count($teachers)
                        : count($this->scopeService->getAllowedTeacherUserIds($u) ?? []),
                ]);
            }
        }

        $hasExecutiveFallbackVp = false;
        if (empty($vicePrincipals) && !empty($executiveManagers)) {
            $vicePrincipals = $executiveManagers;
            $hasExecutiveFallbackVp = true;
        }

        $teachers = array_map(function (array $t) use ($sectionCoveredTeacherMap) {
            $t['covered_via_section'] = isset($sectionCoveredTeacherMap[$t['id']]);
            return $t;
        }, $teachers);

        $sections = $sectionsRaw->map(function (Section $sec) use ($gradesRaw, $divisionsRaw, $sectionTeacherIds) {
            $secGrades = $gradesRaw->where('section_id', $sec->id)->values();
            $secGradeIds = $secGrades->pluck('id')->all();
            $secDivCount = $divisionsRaw->whereIn('grade_id', $secGradeIds)->count();
            $tIds = array_map('intval', array_keys($sectionTeacherIds[$sec->id] ?? []));

            return [
                'id'              => (int) $sec->id,
                'name'            => $sec->name,
                'grades_count'    => $secGrades->count(),
                'divisions_count' => $secDivCount,
                'teacher_ids'     => $tIds,
                'grades'          => $secGrades->map(function (Grade $g) use ($divisionsRaw) {
                    $gDivs = $divisionsRaw->where('grade_id', $g->id)->values();
                    return [
                        'id'        => (int) $g->id,
                        'name'      => $g->name,
                        'divisions' => $gDivs->map(fn (Division $d) => [
                            'id'   => (int) $d->id,
                            'name' => $d->name,
                        ])->values(),
                    ];
                })->values(),
            ];
        })->values();

        $subjects = $subjectsRaw->map(function (Subject $sub) use ($subjectTeacherIds, $mentorCountBySubject) {
            $tIds = array_map('intval', array_keys($subjectTeacherIds[$sub->id] ?? []));

            return [
                'id'            => (int) $sub->id,
                'name'          => $sub->name,
                'teacher_ids'   => $tIds,
                'mentors_count' => (int) ($mentorCountBySubject[$sub->id] ?? 0),
                'is_covered'    => ($mentorCountBySubject[$sub->id] ?? 0) > 0,
            ];
        })->values();

        // Coverage readiness KPIs
        $coveredSectionIds = [];
        foreach ($vicePrincipals as $vp) {
            if (($vp['effective_empty_policy'] ?? 'strict_empty') === 'branch_fallback'
                && empty($vp['assigned_section_ids'])
                && empty($vp['assigned_grade_ids'])
                && empty($vp['assigned_division_ids'])) {
                foreach ($sections as $s) {
                    $coveredSectionIds[$s['id']] = true;
                }
            } else {
                foreach ($vp['effective_section_ids'] ?? [] as $sid) {
                    $coveredSectionIds[$sid] = true;
                }
                if (!empty($vp['assigned_grade_ids'])) {
                    foreach ($gradesRaw->whereIn('id', $vp['assigned_grade_ids']) as $g) {
                        if ($g->section_id) {
                            $coveredSectionIds[(int) $g->section_id] = true;
                        }
                    }
                }
            }
        }

        $sectionsTotal = $sections->count();
        $sectionsCovered = count(array_intersect($sections->pluck('id')->all(), array_keys($coveredSectionIds)));
        $sectionsPct = $sectionsTotal > 0 ? (int) round(($sectionsCovered / $sectionsTotal) * 100) : 100;

        $subjectsTotal = $subjects->count();
        $subjectsCovered = $subjects->where('is_covered', true)->count();
        $subjectsPct = $subjectsTotal > 0 ? (int) round(($subjectsCovered / $subjectsTotal) * 100) : 100;

        $teachersTotal = count($teachers);
        $teachersCovered = collect($teachers)->filter(fn ($t) => $t['has_admin_supervisor'] || $t['covered_via_section'])->count();
        $teachersPct = $teachersTotal > 0 ? (int) round(($teachersCovered / $teachersTotal) * 100) : 100;

        $pillarTotal = $sectionsTotal + $subjectsTotal + $teachersTotal;
        $pillarCovered = $sectionsCovered + $subjectsCovered + $teachersCovered;
        $overallPct = $pillarTotal > 0 ? (int) round(($pillarCovered / $pillarTotal) * 100) : 100;

        // Candidates eligible to serve as HR primary manager (leave/permission approvals)
        // Ordered: Vice Principals first, then Branch/Executive Managers, then General Supervisors & Heads of Guidance
        $primaryManagerCandidates = $staffUsers
            ->map(function (User $u) {
                $rName = trim((string) ($u->role?->name ?? ''));
                $rank = null;
                if ($this->scopeService->isVicePrincipal($u)) {
                    $rank = 1;
                } elseif (in_array($rName, array_merge(Role::BRANCH_MANAGER_NAMES, ['مدير عام', 'المدير التنفيذي', 'مدير تنفيذي']), true)) {
                    $rank = 2;
                } elseif ($this->scopeService->isGeneralSupervisor($u) || $this->scopeService->isHeadOfGuidance($u)) {
                    $rank = 3;
                }
                if ($rank === null) {
                    return null;
                }

                return [
                    'rank'      => $rank,
                    'id'        => (int) $u->id,
                    'name'      => $u->name,
                    'role_name' => $rName,
                ];
            })
            ->filter()
            ->sortBy([['rank', 'asc'], ['name', 'asc']])
            ->map(fn (array $row) => [
                'id'        => $row['id'],
                'name'      => $row['name'],
                'role_name' => $row['role_name'],
            ])
            ->values();

        return Inertia::render('HR/SupervisionScopes/Index', [
            'tablesReady'              => $hasUserSections && $hasUserSubjects && $hasUserGrades && $hasUserDivisions,
            'isSystemAdmin'            => $canSwitchBranches,
            'branches'                 => $branches,
            'selectedBranchId'         => $branchId,
            'semesters'                => $semesters,
            'selectedSemesterId'       => $semesterId,
            'sections'                 => $sections,
            'subjects'                 => $subjects,
            'vicePrincipals'           => $vicePrincipals,
            'hasExecutiveFallbackVp'   => $hasExecutiveFallbackVp,
            'headsOfGuidance'          => $headsOfGuidance,
            'academicMentors'          => $academicMentors,
            'generalSupervisors'       => $generalSupervisors,
            'adminSupervisors'         => $adminSupervisors,
            'customSupervisors'        => $customSupervisors,
            'primaryManagerCandidates' => $primaryManagerCandidates,
            'teachers'                 => $teachers,
            'conflicts'              => [
                'teachers_without_primary_manager' => $teachersWithoutPrimaryManager,
                'teachers_without_employee'        => $teachersWithoutEmployee,
                'teachers_without_timetable'       => $teachersWithoutTimetable,
            ],
            'readiness' => [
                'overall_pct'      => $overallPct,
                'sections_total'   => $sectionsTotal,
                'sections_covered' => $sectionsCovered,
                'sections_pct'     => $sectionsPct,
                'subjects_total'   => $subjectsTotal,
                'subjects_covered' => $subjectsCovered,
                'subjects_pct'     => $subjectsPct,
                'teachers_total'   => $teachersTotal,
                'teachers_covered' => $teachersCovered,
                'teachers_pct'     => $teachersPct,
            ],
        ]);
    }

    /**
     * Unified dynamic endpoint to save multi-dimensional scope (sections, grades, divisions, subjects, override policy).
     */
    public function updateUserScope(Request $request, User $user)
    {
        $this->ensureSameBranchScope($request, $user);

        $validated = $request->validate([
            'section_ids'        => ['nullable', 'array'],
            'section_ids.*'      => ['integer', 'exists:sections,id'],
            'grade_ids'          => ['nullable', 'array'],
            'grade_ids.*'        => ['integer', 'exists:grades,id'],
            'division_ids'       => ['nullable', 'array'],
            'division_ids.*'     => ['integer', 'exists:divisions,id'],
            'subject_ids'             => ['nullable', 'array'],
            'subject_ids.*'           => ['integer', 'exists:subjects,id'],
            'primary_manager_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'empty_scope_policy'      => ['nullable', 'in:strict_empty,branch_fallback'],
            'notes'                   => ['nullable', 'string', 'max:500'],
        ]);

        $branchId = $user->branch_id;

        DB::transaction(function () use ($request, $user, $validated, $branchId) {
            if ($request->has('section_ids') && $this->scopeService->hasUserSectionsTable()) {
                $allowedIds = Section::query()
                    ->whereIn('id', $validated['section_ids'] ?? [])
                    ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                    ->pluck('id')->all();
                $user->assignedSections()->sync($allowedIds);
            }

            if ($request->has('grade_ids') && $this->scopeService->hasUserGradesTable()) {
                $allowedIds = Grade::query()
                    ->whereIn('id', $validated['grade_ids'] ?? [])
                    ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                    ->pluck('id')->all();
                $user->assignedGrades()->sync($allowedIds);
            }

            if ($request->has('division_ids') && $this->scopeService->hasUserDivisionsTable()) {
                $allowedIds = Division::query()
                    ->whereIn('id', $validated['division_ids'] ?? [])
                    ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                    ->pluck('id')->all();
                $user->assignedDivisions()->sync($allowedIds);
            }

            if ($request->has('subject_ids') && $this->scopeService->hasUserSubjectsTable()) {
                $allowedIds = Subject::query()
                    ->whereIn('id', $validated['subject_ids'] ?? [])
                    ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
                    ->pluck('id')->all();
                $user->assignedSubjects()->sync($allowedIds);
            }

            if ($request->has('primary_manager_user_id')) {
                $this->applyPrimaryManagerForUser(
                    $user,
                    $validated['primary_manager_user_id'] ? (int) $validated['primary_manager_user_id'] : null
                );
            }

            if (($request->has('empty_scope_policy') || $request->has('notes')) && $this->scopeService->hasSupervisionOverridesTable()) {
                $policyVal = $validated['empty_scope_policy'] ?? null;
                $notesVal = $validated['notes'] ?? null;

                if ($policyVal === null && ($notesVal === null || trim($notesVal) === '')) {
                    $user->supervisionOverride()?->delete();
                } else {
                    UserSupervisionOverride::updateOrCreate(
                        ['user_id' => $user->id],
                        [
                            'empty_scope_policy' => $policyVal,
                            'notes'              => $notesVal,
                        ]
                    );
                }
            }
        });

        $this->scopeService->flushUserMemo($user->id);

        return redirect()->back()->with('success', "تم حفظ النطاق الإشرافي لـ ({$user->name}) بنجاح.");
    }

    /**
     * Scope Simulator & Permission Diagnostics JSON endpoint.
     */
    public function inspectUser(Request $request, User $user)
    {
        $this->ensureSameBranchScope($request, $user);

        return response()->json([
            'success' => true,
            'data'    => $this->scopeService->inspectEffectiveScope($user),
        ]);
    }

    /**
     * Preview smart automatic distribution of uncovered teachers to section admin supervisors.
     */
    public function previewAutoAssign(Request $request)
    {
        $branchId = $this->resolveTargetBranchId($request);
        $semesterId = $this->getActiveSemesterId($branchId, $request->integer('semester_id') ?: null);

        $plan = $this->buildAutoAssignPlan($branchId, $semesterId);

        return response()->json([
            'success' => true,
            'data'    => $plan,
        ]);
    }

    /**
     * Apply smart automatic distribution of uncovered teachers to section admin supervisors.
     */
    public function applyAutoAssign(Request $request)
    {
        $branchId = $this->resolveTargetBranchId($request);
        $semesterId = $this->getActiveSemesterId($branchId, $request->integer('semester_id') ?: null);
        $makePrimary = $request->boolean('make_primary', false);

        $plan = $this->buildAutoAssignPlan($branchId, $semesterId);
        $appliedCount = 0;

        DB::transaction(function () use ($plan, $makePrimary, &$appliedCount) {
            foreach ($plan['assignments'] as $row) {
                $supervisorUser = User::with('employee')->find($row['supervisor_user_id']);
                if (!$supervisorUser) {
                    continue;
                }
                $supEmp = $supervisorUser->employee ?: Employee::firstOrCreate(['user_id' => $supervisorUser->id]);
                $teacherEmp = Employee::firstOrCreate(['user_id' => $row['teacher_user_id']]);

                $teacherEmp->syncManagersWithMode(
                    [(int) $supEmp->id],
                    'append',
                    $makePrimary ? (int) $supEmp->id : null
                );

                $this->scopeService->flushUserMemo($supervisorUser->id);
                $appliedCount++;
            }
        });

        return redirect()->back()->with('success', $appliedCount > 0
            ? "تم تطبيق التوزيع الذكي بنجاح على ({$appliedCount}) معلم."
            : 'لا توجد إسنادات جديدة لتطبيقها.');
    }

    private function buildAutoAssignPlan(?int $branchId, ?int $semesterId): array
    {
        $sections = Section::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->pluck('name', 'id');

        $grades = Grade::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->pluck('section_id', 'id');

        $divisions = Division::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->get(['id', 'grade_id']);

        $divToSection = [];
        foreach ($divisions as $d) {
            $divToSection[$d->id] = (int) ($grades[$d->grade_id] ?? 0);
        }

        $divisionIds = $divisions->pluck('id')->all();

        $staffUsers = User::with(['role', 'employee', 'assignedSections:id'])
            ->where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $adminSupervisors = $staffUsers->filter(fn (User $u) => $this->scopeService->isAdminSupervisor($u));
        $sectionToSupervisors = [];
        $adminSupEmpIds = [];

        foreach ($adminSupervisors as $sup) {
            if ($sup->employee) {
                $adminSupEmpIds[$sup->employee->id] = true;
            }
            foreach ($sup->assignedSections as $sec) {
                $sectionToSupervisors[$sec->id][] = $sup;
            }
        }

        $teacherSectionCounts = [];
        if (!empty($divisionIds)) {
            $rows = MasterTimetable::query()
                ->whereIn('division_id', $divisionIds)
                ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
                ->get(['teacher_id', 'division_id']);

            if ($rows->isEmpty()) {
                $rows = DivisionSubjectTeacher::query()
                    ->whereIn('division_id', $divisionIds)
                    ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->where('semester_id', $semesterId)->orWhereNull('semester_id')))
                    ->get(['teacher_id', 'division_id']);
            }

            foreach ($rows as $r) {
                $secId = $divToSection[$r->division_id] ?? 0;
                if ($r->teacher_id && $secId > 0) {
                    $teacherSectionCounts[$r->teacher_id][$secId] = ($teacherSectionCounts[$r->teacher_id][$secId] ?? 0) + 1;
                }
            }
        }

        $teachers = $staffUsers->filter(function (User $u) {
            $rName = trim((string) ($u->role?->name ?? ''));
            return str_contains($rName, 'معلم') || $rName === 'Teacher';
        });

        $assignments = [];
        $skipped = [];

        foreach ($teachers as $teacher) {
            $emp = $teacher->employee;
            $alreadyHasAdminSup = false;
            if ($emp) {
                $emp->loadMissing('managers:id');
                foreach ($emp->getAllManagerEmployeeIds() as $mid) {
                    if (isset($adminSupEmpIds[$mid])) {
                        $alreadyHasAdminSup = true;
                        break;
                    }
                }
            }

            if ($alreadyHasAdminSup) {
                continue;
            }

            $secCounts = $teacherSectionCounts[$teacher->id] ?? [];
            if (empty($secCounts)) {
                $skipped[] = ['teacher_name' => $teacher->name, 'reason' => 'لا توجد حصص مسجلة في الفصل الحالي'];
                continue;
            }

            arsort($secCounts);
            $primarySecId = (int) array_key_first($secCounts);
            $candidates = $sectionToSupervisors[$primarySecId] ?? [];

            if (empty($candidates)) {
                $skipped[] = [
                    'teacher_name' => $teacher->name,
                    'reason'       => 'لا يوجد مشرف إداري مرتبط بمرحلة (' . ($sections[$primarySecId] ?? 'غير محددة') . ')',
                ];
                continue;
            }

            /** @var User $chosenSup */
            $chosenSup = $candidates[0];
            $assignments[] = [
                'teacher_user_id'    => (int) $teacher->id,
                'teacher_name'       => $teacher->name,
                'section_id'         => $primarySecId,
                'section_name'       => $sections[$primarySecId] ?? '',
                'periods_count'      => (int) $secCounts[$primarySecId],
                'supervisor_user_id' => (int) $chosenSup->id,
                'supervisor_name'    => $chosenSup->name,
            ];
        }

        return [
            'assignments' => $assignments,
            'skipped'     => $skipped,
        ];
    }

    public function updateSections(Request $request, User $user)
    {
        $this->ensureSameBranchScope($request, $user);

        if (!$this->scopeService->hasUserSectionsTable()) {
            return redirect()->back()->with('error', 'يرجى تشغيل الهجرة (php artisan migrate) لتفعيل جداول النطاقات.');
        }

        $validated = $request->validate([
            'section_ids'   => ['nullable', 'array'],
            'section_ids.*' => ['integer', 'exists:sections,id'],
        ]);

        $branchId = $user->branch_id;
        $allowedIds = Section::query()
            ->whereIn('id', $validated['section_ids'] ?? [])
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->pluck('id')
            ->all();

        $user->assignedSections()->sync($allowedIds);
        $this->scopeService->flushUserMemo($user->id);

        return redirect()->back()->with('success', "تم تحديث نطاق المراحل لـ ({$user->name}) بنجاح.");
    }

    public function updateSubjects(Request $request, User $user)
    {
        $this->ensureSameBranchScope($request, $user);

        if (!$this->scopeService->hasUserSubjectsTable()) {
            return redirect()->back()->with('error', 'يرجى تشغيل الهجرة (php artisan migrate) لتفعيل جداول النطاقات.');
        }

        $validated = $request->validate([
            'subject_ids'   => ['nullable', 'array'],
            'subject_ids.*' => ['integer', 'exists:subjects,id'],
        ]);

        $branchId = $user->branch_id;
        $allowedIds = Subject::query()
            ->whereIn('id', $validated['subject_ids'] ?? [])
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->pluck('id')
            ->all();

        $user->assignedSubjects()->sync($allowedIds);
        $this->scopeService->flushUserMemo($user->id);

        return redirect()->back()->with('success', "تم تحديث مواد التوجيه لـ ({$user->name}) بنجاح.");
    }

    public function assignAdminSupervisorTeachers(Request $request, User $supervisor)
    {
        $this->ensureSameBranchScope($request, $supervisor);

        $supervisor->loadMissing('employee');
        if (!$supervisor->employee) {
            $supervisor->setRelation('employee', Employee::firstOrCreate(['user_id' => $supervisor->id]));
        }

        $validated = $request->validate([
            'teacher_user_ids'   => ['nullable', 'array', 'max:500'],
            'teacher_user_ids.*' => ['integer', 'exists:users,id'],
            'mode'               => ['nullable', 'in:append,detach,sync_roster'],
            'make_primary'       => ['nullable', 'boolean'],
        ]);

        $mode = $validated['mode'] ?? 'append';
        $makePrimary = (bool) ($validated['make_primary'] ?? false);
        $supervisorEmployeeId = (int) $supervisor->employee->id;
        $branchId = $supervisor->branch_id;

        $targetUserIds = array_values(array_unique(array_map('intval', $validated['teacher_user_ids'] ?? [])));

        // Auto-ensure Employee records exist for active target teachers in the branch so none are silently skipped
        $validTargetUsers = !empty($targetUserIds)
            ? User::query()
                ->whereIn('id', $targetUserIds)
                ->when($branchId, fn ($bq) => $bq->where('branch_id', $branchId))
                ->pluck('id')
                ->all()
            : [];

        $targetEmployees = collect();
        foreach ($validTargetUsers as $tUserId) {
            $targetEmployees->push(Employee::firstOrCreate(['user_id' => $tUserId]));
        }

        DB::transaction(function () use ($mode, $targetEmployees, $targetUserIds, $supervisorEmployeeId, $makePrimary, $branchId) {
            if ($mode === 'sync_roster') {
                $toRemove = Employee::query()
                    ->with('managers:id')
                    ->managedBy($supervisorEmployeeId)
                    ->when(!empty($targetUserIds), fn ($q) => $q->whereNotIn('user_id', $targetUserIds))
                    ->whereHas('user', fn ($q) => $q->when($branchId, fn ($bq) => $bq->where('branch_id', $branchId)))
                    ->get();

                foreach ($toRemove as $emp) {
                    $emp->syncManagersWithMode([$supervisorEmployeeId], 'detach');
                }

                foreach ($targetEmployees as $emp) {
                    $emp->syncManagersWithMode([$supervisorEmployeeId], 'append', $makePrimary ? $supervisorEmployeeId : null);
                }

                return;
            }

            $empMode = $mode === 'detach' ? 'detach' : 'append';
            foreach ($targetEmployees as $emp) {
                $emp->syncManagersWithMode(
                    [$supervisorEmployeeId],
                    $empMode,
                    $makePrimary ? $supervisorEmployeeId : null
                );
            }
        });

        $this->scopeService->flushUserMemo($supervisor->id);

        $actionMsg = match ($mode) {
            'detach' => "تم فك ارتباط المعلمين المحددين من المشرف ({$supervisor->name}) مع الإبقاء على موجهيهم الآخرين.",
            'sync_roster' => "تمت مزامنة قائمة المعلمين التابعين للمشرف ({$supervisor->name}) بنجاح.",
            default => "تم إسناد المعلمين المحددين إلى المشرف ({$supervisor->name}) بنجاح دون مسح الموجهين الآخرين.",
        };

        return redirect()->back()->with('success', $actionMsg);
    }

    /**
     * Configure a General Supervisor's hierarchical team:
     * direct manager (e.g. Vice Principal), subordinate Admin Supervisors, and empty-scope policy override.
     */
    public function updateGeneralSupervisorTeam(Request $request, User $generalSupervisor)
    {
        $this->ensureSameBranchScope($request, $generalSupervisor);

        $validated = $request->validate([
            'admin_supervisor_user_ids'   => ['nullable', 'array', 'max:200'],
            'admin_supervisor_user_ids.*' => ['integer', 'exists:users,id'],
            'direct_manager_user_id'      => ['nullable', 'integer', 'exists:users,id'],
            'empty_scope_policy'          => ['nullable', 'in:strict_empty,branch_fallback'],
        ]);

        $branchId = $generalSupervisor->branch_id;
        $requestedSubIds = array_values(array_unique(array_map('intval', $validated['admin_supervisor_user_ids'] ?? [])));

        $validSubIds = !empty($requestedSubIds)
            ? User::query()
                ->whereIn('id', $requestedSubIds)
                ->where('id', '!=', $generalSupervisor->id)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $previousSubIds = $this->scopeService->getManagedAdminSupervisorUserIds($generalSupervisor);

        DB::transaction(function () use ($request, $generalSupervisor, $validated, $branchId, $validSubIds, $previousSubIds) {
            $gsEmp = Employee::firstOrCreate(['user_id' => $generalSupervisor->id]);
            $gsEmpId = (int) $gsEmp->id;

            // Detach previously managed admin supervisors removed from the team
            $toDetachIds = array_diff($previousSubIds, $validSubIds);
            if (!empty($toDetachIds)) {
                $toDetachEmps = Employee::with('managers:id')
                    ->whereIn('user_id', $toDetachIds)
                    ->get();
                foreach ($toDetachEmps as $emp) {
                    $emp->syncManagersWithMode([$gsEmpId], 'detach');
                }
            }

            // Attach selected admin supervisors functionally under this General Supervisor
            // WITHOUT overwriting their existing primary manager (e.g. Vice Principal for HR leave requests)
            foreach ($validSubIds as $subUserId) {
                $subEmp = Employee::firstOrCreate(['user_id' => $subUserId]);
                $subEmp->syncManagersWithMode([$gsEmpId], 'append', null);
            }

            // Update direct primary manager (typically Vice Principal) while preserving functional links
            if ($request->has('direct_manager_user_id')) {
                $mgrUserId = $validated['direct_manager_user_id'] ? (int) $validated['direct_manager_user_id'] : null;
                $this->applyPrimaryManagerForUser($generalSupervisor, $mgrUserId);
            }

            // Update per-user empty-scope policy override
            if ($request->has('empty_scope_policy') && $this->scopeService->hasSupervisionOverridesTable()) {
                $policyVal = $validated['empty_scope_policy'] ?? null;
                if ($policyVal === null) {
                    $generalSupervisor->supervisionOverride()?->delete();
                } else {
                    UserSupervisionOverride::updateOrCreate(
                        ['user_id' => $generalSupervisor->id],
                        ['empty_scope_policy' => $policyVal]
                    );
                }
            }
        });

        $this->scopeService->flushUserMemo($generalSupervisor->id);

        return redirect()->back()->with('success', "تم تحديث الهيكل الإشرافي وفريق المشرف العام ({$generalSupervisor->name}) بنجاح.");
    }

    /**
     * Bulk assign (or clear) the HR primary manager for selected users (e.g. Teachers)
     * without erasing their existing functional supervision links.
     */
    public function bulkSetPrimaryManager(Request $request)
    {
        $validated = $request->validate([
            'user_ids'                => ['required', 'array', 'min:1', 'max:500'],
            'user_ids.*'              => ['integer', 'exists:users,id'],
            'primary_manager_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $branchId = $this->resolveTargetBranchId($request);
        $mgrUserId = $validated['primary_manager_user_id'] ? (int) $validated['primary_manager_user_id'] : null;

        $targetUsers = User::query()
            ->whereIn('id', array_values(array_unique(array_map('intval', $validated['user_ids']))))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $updated = 0;
        DB::transaction(function () use ($targetUsers, $mgrUserId, &$updated) {
            foreach ($targetUsers as $targetUser) {
                if ($mgrUserId !== null && (int) $targetUser->id === $mgrUserId) {
                    continue;
                }
                $this->applyPrimaryManagerForUser($targetUser, $mgrUserId);
                $updated++;
            }
        });

        $msg = $mgrUserId
            ? "تم تعيين المدير الأساسي (لطلبات الإجازة وHR) لـ ({$updated}) موظف دون مسح مشرفيهم."
            : "تم إزالة المدير الأساسي عن ({$updated}) موظف مع الإبقاء على روابطهم الإشرافية.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Set or clear the HR primary manager on a user's Employee record while preserving
     * all existing functional supervision entries in employee_managers.
     */
    private function applyPrimaryManagerForUser(User $targetUser, ?int $primaryManagerUserId): void
    {
        $targetEmp = Employee::firstOrCreate(['user_id' => $targetUser->id]);
        $branchId = $targetUser->branch_id;

        if ($primaryManagerUserId === null) {
            $targetEmp->manager_id = null;
            $targetEmp->save();
            DB::table('employee_managers')
                ->where('employee_id', $targetEmp->id)
                ->update(['is_primary' => false]);

            return;
        }

        if ($primaryManagerUserId === (int) $targetUser->id) {
            return;
        }

        $mgrUser = User::query()
            ->where('id', $primaryManagerUserId)
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->first();

        if (!$mgrUser) {
            return;
        }

        $mgrEmp = Employee::firstOrCreate(['user_id' => $mgrUser->id]);
        $targetEmp->syncManagersWithMode([(int) $mgrEmp->id], 'append', (int) $mgrEmp->id);
    }
}
