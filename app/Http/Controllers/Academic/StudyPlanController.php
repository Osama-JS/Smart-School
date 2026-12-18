<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\StudyPlan;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\User;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;

class StudyPlanController extends Controller
{
    public function __construct(private SupervisionScopeService $scopeService)
    {
    }

    public function index(Request $request)
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $branchId = $user?->branch_id ?? null;
        $isTeacher = $user?->role && (str_contains($user->role->name, 'معلم') || $user->role->name === 'Teacher');

        $allowedTeacherIds = (!$isTeacher && $user) ? $this->scopeService->getAllowedTeacherUserIds($user) : null;
        $allowedGradeIds = (!$isTeacher && $user) ? $this->scopeService->getAllowedGradeIds($user) : null;
        $allowedSubjectIds = (!$isTeacher && $user) ? $this->scopeService->getAllowedSubjectIds($user) : null;
        $allowedDivisionIds = (!$isTeacher && $user) ? $this->scopeService->getAllowedDivisionIds($user) : null;

        $query = StudyPlan::with(['grade', 'subject', 'teacher', 'template', 'rows']);

        if ($branchId) {
            $query->whereHas('teacher', function($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        if ($allowedTeacherIds !== null) {
            $query->whereIn('teacher_id', $allowedTeacherIds);
        }
        if ($allowedGradeIds !== null) {
            $query->whereIn('grade_id', $allowedGradeIds);
        }
        if ($allowedSubjectIds !== null) {
            $query->whereIn('subject_id', $allowedSubjectIds);
        }

        $query->latest();

        if ($request->has('grade_id') && $request->grade_id) {
            $query->where('grade_id', $request->grade_id);
        }

        if ($request->has('subject_id') && $request->subject_id) {
            $query->where('subject_id', $request->subject_id);
        }

        if ($request->has('teacher_id') && $request->teacher_id) {
            $query->where('teacher_id', $request->teacher_id);
        }

        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        $studyPlans = $query->paginate(15)->withQueryString();

        $user = \Illuminate\Support\Facades\Auth::user();
        $branchId = $user->branch_id ?? null;
        $isTeacher = $user->role && $user->role->name === 'معلم';

        $gradesQuery = Grade::query();
        if ($branchId) {
            $gradesQuery->where('branch_id', $branchId);
        }
        if ($allowedGradeIds !== null) {
            $gradesQuery->whereIn('id', $allowedGradeIds);
        }

        $subjectsQuery = Subject::query();
        if ($branchId) {
            $subjectsQuery->where(fn ($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'));
        }
        if ($allowedSubjectIds !== null) {
            $subjectsQuery->whereIn('id', $allowedSubjectIds);
        }

        if ($isTeacher) {
            $teacherAssignments = \App\Models\DivisionSubjectTeacher::where('teacher_id', $user->id)
                ->with('division')
                ->get();
                
            $teacherGradeIds = $teacherAssignments->pluck('division.grade_id')->unique()->filter()->toArray();
            $gradesQuery->whereIn('id', $teacherGradeIds);
            
            $teacherSubjectIds = $teacherAssignments->pluck('subject_id')->unique()->filter()->toArray();
            $subjectsQuery->whereIn('id', $teacherSubjectIds);
        }

        $grades = $gradesQuery->get();
        $subjects = $subjectsQuery->get(['id', 'name']);
        
        $teacherIds = StudyPlan::distinct()->pluck('teacher_id');
        $teachersQuery = User::whereIn('id', $teacherIds);
        if ($branchId) {
            $teachersQuery->where('branch_id', $branchId);
        }
        if ($allowedTeacherIds !== null) {
            $teachersQuery->whereIn('id', $allowedTeacherIds);
        }
        $teachers = $teachersQuery->orderBy('name')->get(['id', 'name']);

        $divisionsQuery = \App\Models\Division::query();
        if ($branchId) {
            $divisionsQuery->where('branch_id', $branchId);
        }
        if ($allowedDivisionIds !== null) {
            $divisionsQuery->whereIn('id', $allowedDivisionIds);
        }
        $divisions = $divisionsQuery->get(['id', 'name']);

        return Inertia::render('Academic/StudyPlans/Index', [
            'studyPlans' => $studyPlans,
            'grades' => $grades,
            'subjects' => $subjects,
            'divisions' => $divisions,
            'teachers' => $teachers,
            'filters' => $request->only(['grade_id', 'subject_id', 'teacher_id', 'status'])
        ]);
    }

    public function show(Request $request, StudyPlan $studyPlan)
    {
        $user = $request->user();
        if ($user && (int) $user->id !== (int) $studyPlan->teacher_id) {
            if ($studyPlan->teacher_id) {
                $this->scopeService->assertCanAccessTeacher($user, (int) $studyPlan->teacher_id);
            }
            if ($studyPlan->grade_id) {
                $this->scopeService->assertCanAccessGrade($user, (int) $studyPlan->grade_id);
            }
            if ($studyPlan->subject_id) {
                $this->scopeService->assertCanAccessSubject($user, (int) $studyPlan->subject_id);
            }
        }

        $studyPlan->load(['grade', 'subject', 'teacher', 'template', 'rows']);

        return Inertia::render('Academic/StudyPlans/Show', [
            'studyPlan' => $studyPlan,
        ]);
    }

    public function destroy(StudyPlan $studyPlan)
    {
        if (\Illuminate\Support\Facades\Auth::user()->cannot('delete', $studyPlan)) {
            abort(403, 'لا تملك صلاحية حذف هذه الخطة');
        }
        if ($studyPlan->attachment_path) {
            Storage::disk('public')->delete($studyPlan->attachment_path);
            Storage::disk('local')->delete($studyPlan->attachment_path);
        }

        $studyPlan->delete();

        return redirect()->back()->with('success', 'تم حذف الخطة الدراسية بنجاح.');
    }

    public function review(Request $request, StudyPlan $studyPlan)
    {
        if ($request->user()->cannot('review', $studyPlan)) {
            abort(403, 'لا تملك صلاحية مراجعة هذه الخطة');
        }
        $validated = $request->validate([
            'status' => 'required|in:approved,rejected',
            'admin_feedback' => 'required_if:status,rejected|nullable|string',
        ]);

        $studyPlan->update([
            'status' => $validated['status'],
            'admin_feedback' => $validated['admin_feedback'] ?? null,
        ]);

        // Create a notification for the teacher
        $title = $validated['status'] === 'approved' ? 'اعتماد الخطة الدراسية' : 'رفض الخطة الدراسية';
        $message = $validated['status'] === 'approved' 
            ? 'تم اعتماد خطتك الدراسية: ' . $studyPlan->title
            : 'تم رفض خطتك الدراسية: ' . $studyPlan->title . ' بسبب: ' . $validated['admin_feedback'];

        \App\Models\Notification::create([
            'sender_id' => \Illuminate\Support\Facades\Auth::id(),
            'branch_id' => $studyPlan->teacher->branch_id ?? 1,
            'title' => $title,
            'message' => $message,
            'type' => 'academic',
            'target_type' => 'specific_users',
            'target_users' => [$studyPlan->teacher_id],
        ]);

        return redirect()->back()->with('success', 'تم حفظ التقييم وإشعار المعلم بنجاح.');
    }

    public function download(StudyPlan $studyPlan)
    {
        if (\Illuminate\Support\Facades\Auth::user()->cannot('download', $studyPlan)) {
            abort(403, 'لا تملك صلاحية تحميل هذه الخطة');
        }
        $disk = (!empty($studyPlan->attachment_path) && Storage::disk('public')->exists($studyPlan->attachment_path)) ? 'public' : 'local';
        if (empty($studyPlan->attachment_path) || !Storage::disk($disk)->exists($studyPlan->attachment_path)) {
            abort(404, 'الملف غير موجود');
        }

        return Storage::disk($disk)->download($studyPlan->attachment_path, $studyPlan->title . '.' . pathinfo($studyPlan->attachment_path, PATHINFO_EXTENSION));
    }
}
