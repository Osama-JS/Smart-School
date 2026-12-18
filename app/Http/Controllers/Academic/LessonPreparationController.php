<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\LessonPreparation;
use App\Models\User;
use App\Models\Grade;
use App\Models\Subject;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LessonPreparationController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public function __construct(private SupervisionScopeService $scopeService)
    {
    }

    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:عرض دفاتر التحضير', only: ['index', 'show']),
            new \Illuminate\Routing\Controllers\Middleware('permission:إدارة دفاتر التحضير', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $userBranchId = $user?->branch_id;
        $allowedTeacherIds = $user ? $this->scopeService->getAllowedTeacherUserIds($user) : null;
        $allowedGradeIds = $user ? $this->scopeService->getAllowedGradeIds($user) : null;
        $allowedSubjectIds = $user ? $this->scopeService->getAllowedSubjectIds($user) : null;

        $query = LessonPreparation::with(['teacher', 'grade', 'division', 'subject', 'period', 'reviewer:id,name'])
            ->whereHas('grade', function ($q) use ($userBranchId) {
                if ($userBranchId) {
                    $q->where('branch_id', $userBranchId);
                }
            })
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('teacher_id', $allowedTeacherIds))
            ->when($allowedGradeIds !== null, fn ($q) => $q->whereIn('grade_id', $allowedGradeIds))
            ->when($allowedSubjectIds !== null, fn ($q) => $q->whereIn('subject_id', $allowedSubjectIds))
            ->latest('preparation_date');

        if ($request->has('teacher_id') && $request->teacher_id) {
            $query->where('teacher_id', $request->teacher_id);
        }
        
        if ($request->has('grade_id') && $request->grade_id) {
            $query->where('grade_id', $request->grade_id);
        }

        if ($request->has('subject_id') && $request->subject_id) {
            $query->where('subject_id', $request->subject_id);
        }

        if ($request->filled('language') && in_array($request->language, ['ar', 'en'], true)) {
            $query->where('language', $request->language);
        }

        if ($request->has('date_range') && $request->date_range) {
            $dates = explode(' to ', $request->date_range);
            if (count($dates) == 2) {
                $query->whereDate('preparation_date', '>=', trim($dates[0]))
                      ->whereDate('preparation_date', '<=', trim($dates[1]));
            } else {
                $query->whereDate('preparation_date', trim($dates[0]));
            }
        }

        $preparations = $query->paginate(15)->withQueryString();
        
        $teachersQuery = User::whereHas('role', function($q) {
            $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher');
        });
        if ($userBranchId) {
            $teachersQuery->where('branch_id', $userBranchId);
        }
        if ($allowedTeacherIds !== null) {
            $teachersQuery->whereIn('id', $allowedTeacherIds);
        }
        $teachers = $teachersQuery->orderBy('name')->get(['id', 'name']);

        $gradesQuery = Grade::with('divisions');
        if ($userBranchId) {
            $gradesQuery->where('branch_id', $userBranchId);
        }
        if ($allowedGradeIds !== null) {
            $gradesQuery->whereIn('id', $allowedGradeIds);
        }
        $grades = $gradesQuery->get();

        $subjectsQuery = Subject::query();
        if ($userBranchId) {
            $subjectsQuery->where(fn ($q) => $q->where('branch_id', $userBranchId)->orWhereNull('branch_id'));
        }
        if ($allowedSubjectIds !== null) {
            $subjectsQuery->whereIn('id', $allowedSubjectIds);
        }
        $subjects = $subjectsQuery->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Academic/LessonPreparations/Index', [
            'preparations' => $preparations,
            'teachers' => $teachers,
            'grades' => $grades,
            'subjects' => $subjects,
            'filters' => $request->only(['teacher_id', 'grade_id', 'subject_id', 'language', 'date_range'])
        ]);
    }

    public function review(Request $request, LessonPreparation $lessonPreparation)
    {
        if (!$request->user()->hasPermission('عرض دفاتر التحضير') && !$request->user()->hasPermission('إدارة دفاتر التحضير')) {
            abort(403);
        }

        $user = $request->user();
        $userBranchId = $user?->branch_id;
        $prepBranchId = $lessonPreparation->branch_id ?? $lessonPreparation->grade?->branch_id;
        if ($userBranchId && $prepBranchId !== $userBranchId) {
            abort(403);
        }

        if ($user) {
            if ($lessonPreparation->teacher_id) {
                $this->scopeService->assertCanAccessTeacher($user, (int) $lessonPreparation->teacher_id);
            }
            if ($lessonPreparation->grade_id) {
                $this->scopeService->assertCanAccessGrade($user, (int) $lessonPreparation->grade_id);
            }
            if ($lessonPreparation->subject_id) {
                $this->scopeService->assertCanAccessSubject($user, (int) $lessonPreparation->subject_id);
            }
        }

        $validated = $request->validate([
            'supervisor_rating' => 'nullable|integer|min:1|max:5',
            'supervisor_notes' => 'nullable|string|max:2000',
        ], [
            'supervisor_rating.integer' => 'يجب أن يكون التقييم رقماً صحيحاً.',
            'supervisor_rating.min' => 'أقل تقييم مسموح به هو 1.',
            'supervisor_rating.max' => 'أعلى تقييم مسموح به هو 5.',
            'supervisor_notes.max' => 'ملاحظات الموجه يجب ألا تتجاوز 2000 حرف.',
        ]);

        $lessonPreparation->update([
            'supervisor_rating' => $validated['supervisor_rating'] ?? null,
            'supervisor_notes' => $validated['supervisor_notes'] ?? null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return redirect()->back()->with('success', 'تم حفظ تقييم وملاحظات الموجه بنجاح.');
    }

    public function destroy(LessonPreparation $lessonPreparation)
    {
        $user = auth()->user();
        if ($user?->branch_id && $lessonPreparation->branch_id !== $user->branch_id) {
            abort(403);
        }

        if ($user) {
            if ($lessonPreparation->teacher_id) {
                $this->scopeService->assertCanAccessTeacher($user, (int) $lessonPreparation->teacher_id);
            }
            if ($lessonPreparation->grade_id) {
                $this->scopeService->assertCanAccessGrade($user, (int) $lessonPreparation->grade_id);
            }
            if ($lessonPreparation->subject_id) {
                $this->scopeService->assertCanAccessSubject($user, (int) $lessonPreparation->subject_id);
            }
        }

        $lessonPreparation->deleteStoredAttachments();
        $lessonPreparation->delete();

        return redirect()->back()->with('success', 'تم حذف سجل التحضير بنجاح.');
    }
}
