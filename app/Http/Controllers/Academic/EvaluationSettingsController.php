<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\EvaluationCriteria;
use App\Services\EvaluationService;
use Illuminate\Http\Request;

class EvaluationSettingsController extends Controller
{
    public function __construct(private EvaluationService $evaluationService)
    {
    }

    private function authorizeCriteria(): void
    {
        $user = auth()->user();
        $allowedRoles = ['مدير النظام', 'مدير الفرع', 'مدير فرع', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة'];
        $hasRole = $user?->role && in_array($user->role->name, $allowedRoles, true);

        if (!$hasRole && !$user?->hasPermission('إدارة معايير التقييم')) {
            abort(403, 'غير مصرح لك بإدارة معايير التقييم.');
        }
    }

    private function authorizeSettings(): void
    {
        $user = auth()->user();
        $allowedRoles = ['مدير النظام', 'مدير الفرع', 'مدير فرع', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة'];
        $hasRole = $user?->role && in_array($user->role->name, $allowedRoles, true);

        if (!$hasRole && !$user?->hasPermission('إدارة إعدادات التقييم')) {
            abort(403, 'غير مصرح لك بإدارة إعدادات التقييم.');
        }
    }

    public function storeCriteria(Request $request)
    {
        $this->authorizeCriteria();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'target_type' => 'required|in:student,teacher',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'boolean',
        ]);

        $branchId = auth()->user()?->branch_id;
        $maxOrder = EvaluationCriteria::forTarget($validated['target_type'])
            ->forBranch($branchId)
            ->max('sort_order') ?? 0;

        EvaluationCriteria::create([
            'branch_id' => $branchId,
            'name' => $validated['name'],
            'target_type' => $validated['target_type'],
            'sort_order' => $validated['sort_order'] ?? ($maxOrder + 1),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return back()->with('success', 'تم إضافة معيار التقييم بنجاح.');
    }

    public function updateCriteria(Request $request, EvaluationCriteria $criterion)
    {
        $this->authorizeCriteria();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'target_type' => 'required|in:student,teacher',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'boolean',
        ]);

        $criterion->update([
            'name' => $validated['name'],
            'target_type' => $validated['target_type'],
            'sort_order' => $validated['sort_order'] ?? $criterion->sort_order,
            'is_active' => $validated['is_active'] ?? $criterion->is_active,
        ]);

        return back()->with('success', 'تم تحديث معيار التقييم بنجاح.');
    }

    public function toggleCriteria(EvaluationCriteria $criterion)
    {
        $this->authorizeCriteria();

        $criterion->update(['is_active' => !$criterion->is_active]);

        return back()->with('success', 'تم تحديث حالة المعيار بنجاح.');
    }

    public function destroyCriteria(EvaluationCriteria $criterion)
    {
        $this->authorizeCriteria();

        if ($criterion->weeklyEvaluations()->exists() || $criterion->teacherEvaluationScores()->exists()) {
            $criterion->update(['is_active' => false]);
            return back()->with('success', 'تم تعطيل المعيار لارتباطه بتقييمات سابقة.');
        }

        $criterion->delete();

        return back()->with('success', 'تم حذف معيار التقييم بنجاح.');
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeSettings();

        $validated = $request->validate([
            'period_type' => 'nullable|in:weekly,monthly',
            'week_start_day' => 'nullable|in:saturday,sunday',
            'entry_window_days' => 'nullable|integer|min:1|max:60',
            'allow_late_entry' => 'nullable|boolean',
            'allow_teacher_student_eval' => 'nullable|boolean',
            'allow_supervisor_teacher_eval' => 'nullable|boolean',
            'require_note_on_weak' => 'nullable|boolean',
            'auto_sync_gradebook_homework_oral' => 'nullable|boolean',
            'lock_gradebook_criteria' => 'nullable|boolean',
            'gradebook_thresholds' => 'nullable|array',
            'gradebook_thresholds.4' => 'nullable|numeric|min:0|max:100',
            'gradebook_thresholds.3' => 'nullable|numeric|min:0|max:100',
            'gradebook_thresholds.2' => 'nullable|numeric|min:0|max:100',
            'auto_suggest_teacher_scores' => 'nullable|boolean',
            'teacher_pct_thresholds' => 'nullable|array',
            'teacher_pct_thresholds.4' => 'nullable|integer|min:0|max:100',
            'teacher_pct_thresholds.3' => 'nullable|integer|min:0|max:100',
            'teacher_pct_thresholds.2' => 'nullable|integer|min:0|max:100',
            'notify_teacher_on_eval' => 'nullable|boolean',
            'show_student_eval_to_parent' => 'nullable|boolean',
            'rating_labels' => 'nullable|array',
            'rating_labels.4' => 'nullable|string|max:40',
            'rating_labels.3' => 'nullable|string|max:40',
            'rating_labels.2' => 'nullable|string|max:40',
            'rating_labels.1' => 'nullable|string|max:40',
        ]);

        $this->evaluationService->saveSettings(auth()->user()?->branch_id, $validated);

        return back()->with('success', 'تم حفظ إعدادات التقييم بنجاح.');
    }

    public function resetSettings()
    {
        $this->authorizeSettings();

        $this->evaluationService->resetSettings(auth()->user()?->branch_id);

        return back()->with('success', 'تمت استعادة الإعدادات الافتراضية بنجاح.');
    }
}
