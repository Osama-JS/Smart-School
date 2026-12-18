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

    private function resolveTargetBranchId(Request $request, ?int $explicitBranchId = null): ?int
    {
        $user = $request->user();
        $isSystemAdmin = $user?->role?->name === 'مدير النظام';

        if ($isSystemAdmin) {
            if ($explicitBranchId) {
                return $explicitBranchId;
            }

            return $request->integer('branch_id') ?: ($user?->branch_id ?: null);
        }

        return $user?->branch_id ?: null;
    }

    private function ensureSameBranchScope(Request $request, User $targetUser): void
    {
        $authUser = $request->user();
        $isSystemAdmin = $authUser?->role?->name === 'مدير النظام';
        if ($isSystemAdmin) {
            return;
        }

        if ($authUser?->branch_id && (int) $targetUser->branch_id !== (int) $authUser->branch_id) {
            abort(403, 'غير مصرح لك بتعديل نطاق موظف خارج فرعك.');
        }
    }

    private function getActiveSemesterId(?int $branchId): ?int
    {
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
        $isSystemAdmin = $authUser?->role?->name === 'مدير النظام';
        $branchId = $this->resolveTargetBranchId($request);

        $branches = $isSystemAdmin
            ? Branch::select('id', 'name')->where('is_active', true)->orderBy('name')->get()
            : [];

        $hasUserSections = Schema::hasTable('user_sections');
        $hasUserSubjects = Schema::hasTable('user_subjects');

        $sectionsRaw = Section::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $gradesRaw = Grade::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->get(['id', 'section_id', 'name']);

        $divisionsRaw = Division::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->get(['id', 'grade_id', 'homeroom_teacher_id', 'name']);

        $subjectsRaw = Subject::query()
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $semesterId = $this->getActiveSemesterId($branchId);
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

        // Build per-section, per-subject, and per-teacher mappings cleanly in memory
        $sectionTeacherIds = [];
        $subjectTeacherIds = [];
        $teacherSubjectIds = [];
        $teacherSectionIds = [];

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
            if ($secId > 0) {
                $sectionTeacherIds[$secId][$tid] = true;
                $teacherSectionIds[$tid][$secId] = true;
            }
            if ($subId > 0) {
                $subjectTeacherIds[$subId][$tid] = true;
                $teacherSubjectIds[$tid][$subId] = true;
            }
        }

        // Staff users in branch
        $staffWithRelations = ['role:id,name', 'employee.department:id,name', 'employee.manager.user:id,name', 'employee.managers.user:id,name', 'employee.managers.user.role:id,name'];
        if ($hasUserSections) {
            $staffWithRelations[] = 'assignedSections:id,name';
        }
        if ($hasUserSubjects) {
            $staffWithRelations[] = 'assignedSubjects:id,name';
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
        $teachers = [];

        $adminSupervisorUserIdsMap = [];
        foreach ($staffUsers as $u) {
            if ($this->scopeService->isAdminSupervisor($u)) {
                $adminSupervisorUserIdsMap[$u->id] = true;
            }
        }

        $mentorCountBySubject = [];
        $adminSupervisorSubordinateUserIds = [];

        // First collect teachers so we can count subordinates per admin supervisor cleanly
        $teacherUsers = $staffUsers->filter(function (User $u) {
            $rName = trim((string) ($u->role?->name ?? ''));

            return str_contains($rName, 'معلم') || $rName === 'Teacher';
        });

        $subjectNamesMap = $subjectsRaw->pluck('name', 'id');
        $sectionNamesMap = $sectionsRaw->pluck('name', 'id');

        foreach ($teacherUsers as $t) {
            $emp = $t->employee;
            $managersList = [];
            $hasAdminSup = false;

            if ($emp) {
                $seenMgrEmpIds = [];
                foreach ($emp->managers as $mEmp) {
                    $seenMgrEmpIds[$mEmp->id] = true;
                    $mUser = $mEmp->user;
                    if (!$mUser) {
                        continue;
                    }
                    $isAdminSup = isset($adminSupervisorUserIdsMap[$mUser->id]);
                    if ($isAdminSup) {
                        $hasAdminSup = true;
                        $adminSupervisorSubordinateUserIds[$mUser->id][] = $t->id;
                    }
                    $managersList[] = [
                        'employee_id' => (int) $mEmp->id,
                        'user_id' => (int) $mUser->id,
                        'name' => $mUser->name,
                        'role_name' => $mUser->role?->name ?? '',
                        'is_admin_supervisor' => $isAdminSup,
                        'is_primary' => (bool) ($mEmp->pivot?->is_primary ?? false),
                    ];
                }

                if ($emp->manager_id && !isset($seenMgrEmpIds[$emp->manager_id]) && $emp->manager?->user) {
                    $mUser = $emp->manager->user;
                    $isAdminSup = isset($adminSupervisorUserIdsMap[$mUser->id]);
                    if ($isAdminSup) {
                        $hasAdminSup = true;
                        $adminSupervisorSubordinateUserIds[$mUser->id][] = $t->id;
                    }
                    $managersList[] = [
                        'employee_id' => (int) $emp->manager_id,
                        'user_id' => (int) $mUser->id,
                        'name' => $mUser->name,
                        'role_name' => $mUser->role?->name ?? '',
                        'is_admin_supervisor' => $isAdminSup,
                        'is_primary' => true,
                    ];
                }
            }

            $tSubIds = array_map('intval', array_keys($teacherSubjectIds[$t->id] ?? []));
            $tSecIds = array_map('intval', array_keys($teacherSectionIds[$t->id] ?? []));

            $teachers[] = [
                'id' => (int) $t->id,
                'employee_id' => $emp?->id ? (int) $emp->id : null,
                'name' => $t->name,
                'username' => $t->username,
                'department_name' => $emp?->department?->name ?? '—',
                'specialization' => $emp?->specialization ?? '',
                'subject_ids' => $tSubIds,
                'subject_names' => array_values(array_filter(array_map(fn ($id) => $subjectNamesMap[$id] ?? null, $tSubIds))),
                'section_ids' => $tSecIds,
                'section_names' => array_values(array_filter(array_map(fn ($id) => $sectionNamesMap[$id] ?? null, $tSecIds))),
                'managers' => $managersList,
                'has_admin_supervisor' => $hasAdminSup,
            ];
        }

        foreach ($staffUsers as $u) {
            $assignedSecIds = $hasUserSections
                ? $u->assignedSections->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];
            $assignedSubIds = $hasUserSubjects
                ? $u->assignedSubjects->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : [];

            if ($this->scopeService->isVicePrincipal($u)) {
                $vicePrincipals[] = [
                    'id' => (int) $u->id,
                    'employee_id' => $u->employee?->id ? (int) $u->employee->id : null,
                    'name' => $u->name,
                    'username' => $u->username,
                    'role_name' => $u->role?->name ?? 'وكيل',
                    'assigned_section_ids' => $assignedSecIds,
                    'effective_section_ids' => $this->scopeService->getAssignedSectionIds($u),
                    'scope_summary' => $this->scopeService->describeScopeSummary($u),
                    'is_executive_fallback' => false,
                ];
            } elseif (in_array(trim((string) ($u->role?->name ?? '')), ['مدير تنفيذي', 'المدير التنفيذي'], true)) {
                $executiveManagers[] = [
                    'id' => (int) $u->id,
                    'employee_id' => $u->employee?->id ? (int) $u->employee->id : null,
                    'name' => $u->name,
                    'username' => $u->username,
                    'role_name' => $u->role?->name ?? 'مدير تنفيذي',
                    'assigned_section_ids' => $assignedSecIds,
                    'effective_section_ids' => !empty($assignedSecIds)
                        ? $assignedSecIds
                        : $sectionsRaw->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'scope_summary' => $this->scopeService->describeScopeSummary($u),
                    'is_executive_fallback' => true,
                ];
            } elseif ($this->scopeService->isHeadOfGuidance($u)) {
                $headsOfGuidance[] = [
                    'id' => (int) $u->id,
                    'name' => $u->name,
                    'username' => $u->username,
                    'role_name' => $u->role?->name ?? 'رئيس قسم التوجيه',
                ];
            } elseif ($this->scopeService->isAcademicMentor($u)) {
                foreach ($assignedSubIds as $sid) {
                    $mentorCountBySubject[$sid] = ($mentorCountBySubject[$sid] ?? 0) + 1;
                }
                $academicMentors[] = [
                    'id' => (int) $u->id,
                    'employee_id' => $u->employee?->id ? (int) $u->employee->id : null,
                    'name' => $u->name,
                    'username' => $u->username,
                    'role_name' => $u->role?->name ?? 'موجه',
                    'assigned_subject_ids' => $assignedSubIds,
                    'assigned_section_ids' => $assignedSecIds,
                    'allowed_teacher_count' => count($this->scopeService->getAllowedTeacherUserIds($u) ?? []),
                ];
            } elseif ($this->scopeService->isGeneralSupervisor($u)) {
                $generalSupervisors[] = [
                    'id' => (int) $u->id,
                    'name' => $u->name,
                    'username' => $u->username,
                    'role_name' => $u->role?->name ?? 'مشرف عام',
                ];
            } elseif ($this->scopeService->isAdminSupervisor($u)) {
                $subordinateIds = array_values(array_unique($adminSupervisorSubordinateUserIds[$u->id] ?? []));
                $adminSupervisors[] = [
                    'id' => (int) $u->id,
                    'employee_id' => $u->employee?->id ? (int) $u->employee->id : null,
                    'name' => $u->name,
                    'username' => $u->username,
                    'role_name' => $u->role?->name ?? 'مشرف إداري',
                    'assigned_section_ids' => $assignedSecIds,
                    'subordinate_teacher_user_ids' => $subordinateIds,
                ];
            }
        }

        // If this branch has no dedicated Vice Principal, the Executive Manager acts as VP
        $hasExecutiveFallbackVp = false;
        if (empty($vicePrincipals) && !empty($executiveManagers)) {
            $vicePrincipals = $executiveManagers;
            $hasExecutiveFallbackVp = true;
        }

        // Mark teachers covered by an admin supervisor's assigned section as well
        $sectionCoveredTeacherMap = [];
        foreach ($adminSupervisors as $as) {
            foreach ($as['assigned_section_ids'] as $secId) {
                foreach (array_keys($sectionTeacherIds[$secId] ?? []) as $tid) {
                    $sectionCoveredTeacherMap[(int) $tid] = true;
                }
            }
        }
        $teachers = array_map(function (array $t) use ($sectionCoveredTeacherMap) {
            $t['covered_via_section'] = isset($sectionCoveredTeacherMap[$t['id']]);
            return $t;
        }, $teachers);

        $sections = $sectionsRaw->map(function (Section $sec) use ($gradesRaw, $divisionsRaw, $sectionTeacherIds) {
            $secGrades = $gradesRaw->where('section_id', $sec->id)->pluck('id')->all();
            $secDivCount = $divisionsRaw->whereIn('grade_id', $secGrades)->count();
            $tIds = array_map('intval', array_keys($sectionTeacherIds[$sec->id] ?? []));

            return [
                'id' => (int) $sec->id,
                'name' => $sec->name,
                'grades_count' => count($secGrades),
                'divisions_count' => $secDivCount,
                'teacher_ids' => $tIds,
            ];
        })->values();

        $subjects = $subjectsRaw->map(function (Subject $sub) use ($subjectTeacherIds, $mentorCountBySubject) {
            $tIds = array_map('intval', array_keys($subjectTeacherIds[$sub->id] ?? []));

            return [
                'id' => (int) $sub->id,
                'name' => $sub->name,
                'teacher_ids' => $tIds,
                'mentors_count' => (int) ($mentorCountBySubject[$sub->id] ?? 0),
                'is_covered' => ($mentorCountBySubject[$sub->id] ?? 0) > 0,
            ];
        })->values();

        // Coverage readiness KPIs
        $coveredSectionIds = [];
        foreach ($vicePrincipals as $vp) {
            foreach ($vp['effective_section_ids'] as $sid) {
                $coveredSectionIds[$sid] = true;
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

        return Inertia::render('HR/SupervisionScopes/Index', [
            'tablesReady' => $hasUserSections && $hasUserSubjects,
            'isSystemAdmin' => $isSystemAdmin,
            'branches' => $branches,
            'selectedBranchId' => $branchId,
            'sections' => $sections,
            'subjects' => $subjects,
            'vicePrincipals' => $vicePrincipals,
            'hasExecutiveFallbackVp' => $hasExecutiveFallbackVp,
            'headsOfGuidance' => $headsOfGuidance,
            'academicMentors' => $academicMentors,
            'generalSupervisors' => $generalSupervisors,
            'adminSupervisors' => $adminSupervisors,
            'teachers' => $teachers,
            'readiness' => [
                'overall_pct' => $overallPct,
                'sections_total' => $sectionsTotal,
                'sections_covered' => $sectionsCovered,
                'sections_pct' => $sectionsPct,
                'subjects_total' => $subjectsTotal,
                'subjects_covered' => $subjectsCovered,
                'subjects_pct' => $subjectsPct,
                'teachers_total' => $teachersTotal,
                'teachers_covered' => $teachersCovered,
                'teachers_pct' => $teachersPct,
            ],
        ]);
    }

    public function updateSections(Request $request, User $user)
    {
        $this->ensureSameBranchScope($request, $user);

        if (!Schema::hasTable('user_sections')) {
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

        if (!Schema::hasTable('user_subjects')) {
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
            return redirect()->back()->with('error', 'يجب أن يمتلك المشرف الإداري ملف موظف نشط ليتم ربط المعلمين به.');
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

        $targetEmployees = !empty($targetUserIds)
            ? Employee::query()
                ->with(['managers:id', 'user:id,branch_id'])
                ->whereIn('user_id', $targetUserIds)
                ->whereHas('user', fn ($q) => $q->when($branchId, fn ($bq) => $bq->where('branch_id', $branchId)))
                ->get()
            : collect();

        DB::transaction(function () use ($mode, $targetEmployees, $targetUserIds, $supervisorEmployeeId, $makePrimary, $branchId) {
            if ($mode === 'sync_roster') {
                // Remove only this supervisor from previously subordinate teachers not in targetUserIds (keeps their academic mentors intact)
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
}
