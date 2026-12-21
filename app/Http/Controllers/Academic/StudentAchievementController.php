<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\StudentAchievement;
use App\Models\Grade;
use App\Models\Student;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\GamificationService;
use App\Services\SupervisionScopeService;

class StudentAchievementController extends Controller
{
    protected $gamificationService;
    protected SupervisionScopeService $scopeService;

    public function __construct(GamificationService $gamificationService, SupervisionScopeService $scopeService)
    {
        $this->gamificationService = $gamificationService;
        $this->scopeService = $scopeService;
    }

    public function index(Request $request)
    {
        abort_if(!auth()->user()->hasPermission('عرض إنجازات الطلاب'), 403, 'غير مصرح لك.');

        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();
        $user = auth()->user();
        $branchId = $user->branch_id;

        $achievementsQuery = StudentAchievement::with(['student.user', 'awardedBy', 'type'])
            ->where('academic_year_id', $activeYear->id)
            ->where('branch_id', $branchId)
            ->orderByDesc('date_awarded');
        $this->scopeService->scopeStudentRelatedQuery($achievementsQuery, $user, 'student');
        $achievements = $achievementsQuery->get();

        $studentsQuery = Student::with('user')
            ->whereHas('user', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->whereHas('enrollments', function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
            });
        $this->scopeService->scopeStudentsQuery($studentsQuery, $user, $activeYear->id);
        $students = $studentsQuery->get()
            ->map(function ($student) {
                return [
                    'id' => $student->id,
                    'name' => $student->user->name,
                ];
            });

        $gradesQuery = Grade::with(['divisions' => function ($q) use ($branchId) {
            $q->where('branch_id', $branchId);
        }])->where('branch_id', $branchId);
        $allowedGradeIds = $this->scopeService->getAllowedGradeIds($user);
        if ($allowedGradeIds !== null) {
            $gradesQuery->whereIn('id', $allowedGradeIds);
        }
        $grades = $gradesQuery->get();

        $achievementTypes = \App\Models\StudentAchievementType::where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        // Calculate Leaderboard (Top 3 students by points this year)
        $leaderboard = StudentAchievement::with(['student.user', 'type'])
            ->where('academic_year_id', $activeYear->id)
            ->where('branch_id', $branchId)
            ->where('status', 'approved')
            ->get()
            ->groupBy('student_id')
            ->map(function ($studentAchievements, $studentId) {
                $totalPoints = $studentAchievements->sum('points');
                
                // Group by category to calculate badges
                $categoryCounts = [];
                foreach ($studentAchievements as $ach) {
                    $category = $ach->type->category ?? 'أخرى';
                    if (!isset($categoryCounts[$category])) $categoryCounts[$category] = 0;
                    $categoryCounts[$category]++;
                }

                $student = $studentAchievements->first()->student;
                return [
                    'student_id' => $studentId,
                    'student_name' => $student->user->name ?? 'غير معروف',
                    'total_points' => $totalPoints,
                    'achievements_count' => $studentAchievements->count(),
                    'tier' => $this->gamificationService->calculateTier($totalPoints),
                    'badges' => $this->gamificationService->calculateBadges($categoryCounts),
                ];
            })
            ->sortByDesc('total_points')
            ->take(3)
            ->values();

        return Inertia::render('Academic/StudentAchievements/Index', [
            'achievements' => $achievements,
            'students' => $students,
            'grades' => $grades,
            'leaderboard' => $leaderboard,
            'achievementTypes' => $achievementTypes,
            'activeYearId' => $activeYear->id,
        ]);
    }

    public function store(Request $request)
    {
        abort_if(!auth()->user()->hasPermission('إضافة إنجاز لطالب'), 403, 'غير مصرح لك.');

        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'student_achievement_type_id' => 'required|exists:student_achievement_types,id',
            'description' => 'nullable|string',
            'points' => 'required|integer|min:0',
            'date_awarded' => 'required|date',
        ]);

        $this->scopeService->assertCanAccessStudent(auth()->user(), (int) $validated['student_id'], 'غير مصرح لك بتسجيل إنجاز لطالب خارج نطاق إشرافك.');

        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        $gamificationService = app(\App\Services\GamificationService::class);
        $beforeData = $gamificationService->getStudentGamificationData($validated['student_id'], auth()->user()->branch_id);
        $beforeTierName = $beforeData['current_tier'] ? $beforeData['current_tier']['name'] : null;

        StudentAchievement::create([
            'student_id' => $validated['student_id'],
            'academic_year_id' => $activeYear->id,
            'branch_id' => auth()->user()->branch_id,
            'student_achievement_type_id' => $validated['student_achievement_type_id'],
            'description' => $validated['description'],
            'points' => $validated['points'],
            'date_awarded' => $validated['date_awarded'],
            'awarded_by' => auth()->id(),
            'status' => 'approved', // Auto approved for now
        ]);

        $afterData = $gamificationService->getStudentGamificationData($validated['student_id'], auth()->user()->branch_id);
        $afterTier = $afterData['current_tier'];
        
        $student = \App\Models\Student::with(['user', 'parents'])->find($validated['student_id']);
        if ($student) {
            $targetUsers = [];
            if ($student->user_id) {
                $targetUsers[] = $student->user_id;
            }
            if ($student->parents) {
                $targetUsers = array_merge($targetUsers, $student->parents->pluck('id')->toArray());
            }
            $targetUsers = array_values(array_unique(array_filter($targetUsers)));
            if (!empty($targetUsers)) {
                $studentName = $student->user?->name ?? 'الطالب';
                \App\Models\Notification::create([
                    'sender_id' => auth()->id(),
                    'branch_id' => auth()->user()->branch_id,
                    'title' => 'إنجاز جديد للطالب: ' . $studentName,
                    'message' => 'حصل الطالب ' . $studentName . ' على إنجاز جديد بمقدار ' . $validated['points'] . ' نقطة.',
                    'type' => 'achievement',
                    'target_type' => 'users',
                    'target_users' => $targetUsers,
                    'is_read' => false,
                ]);
            }
        }

        if ($afterTier && $beforeTierName !== $afterTier['name']) {
            if ($student && $student->user) {
                try {
                    $student->user->notify(new \App\Notifications\StudentTierUpgradedNotification($student, $afterTier['name']));
                } catch (\Throwable $e) {
                }
            }
        }

        return redirect()->back()->with('success', 'تم تسجيل الإنجاز بنجاح وإضافة النقاط للطالب.');
    }

    public function update(Request $request, StudentAchievement $achievement)
    {
        abort_if(!auth()->user()->hasPermission('تعديل إنجاز طالب'), 403, 'غير مصرح لك.');
        $this->scopeService->assertCanAccessStudent(auth()->user(), (int) $achievement->student_id, 'غير مصرح لك بتعديل إنجاز طالب خارج نطاق إشرافك.');

        $validated = $request->validate([
            'student_achievement_type_id' => 'required|exists:student_achievement_types,id',
            'description' => 'nullable|string',
            'points' => 'required|integer|min:0',
            'date_awarded' => 'required|date',
        ]);

        $achievement->update($validated);

        return redirect()->back()->with('success', 'تم تعديل الإنجاز بنجاح.');
    }

    public function destroy(StudentAchievement $achievement)
    {
        abort_if(!auth()->user()->hasPermission('حذف إنجاز طالب'), 403, 'غير مصرح لك.');
        $this->scopeService->assertCanAccessStudent(auth()->user(), (int) $achievement->student_id, 'غير مصرح لك بحذف إنجاز طالب خارج نطاق إشرافك.');

        $achievement->delete();

        return redirect()->back()->with('success', 'تم حذف الإنجاز بنجاح.');
    }

    public function certificate($student_id)
    {
        abort_if(!auth()->user()->hasPermission('إدارة إنجازات الطلاب'), 403, 'غير مصرح لك.');

        $student = \App\Models\Student::with(['user', 'currentEnrollment.division.grade'])->findOrFail($student_id);
        
        $gamificationService = app(\App\Services\GamificationService::class);
        $gamificationData = $gamificationService->getStudentGamificationData($student_id, auth()->user()->branch_id);

        return Inertia::render('Academic/StudentAchievements/Certificate', [
            'student' => $student,
            'gamification' => $gamificationData,
            'schoolName' => config('app.name', 'Smart School'),
        ]);
    }
}
