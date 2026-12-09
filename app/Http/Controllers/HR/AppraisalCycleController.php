<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AppraisalCycle;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AppraisalCycleController extends Controller
{
    public function index()
    {
        $cycles = AppraisalCycle::latest()->get();

        return Inertia::render('HR/Appraisals/Cycles/Index', [
            'cycles' => $cycles
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'type' => 'required|in:monthly,semi-annual,annual',
            'requires_self_appraisal' => 'boolean',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => 'required|in:draft,active,closed',
        ]);

        $cycle = AppraisalCycle::create($validated);

        if ($cycle->status === 'active') {
            $this->notifyEmployees($cycle);
        }

        return redirect()->back()->with('success', 'تم إنشاء دورة التقييم بنجاح.');
    }

    public function update(Request $request, AppraisalCycle $cycle)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'type' => 'required|in:monthly,semi-annual,annual',
            'requires_self_appraisal' => 'boolean',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => 'required|in:draft,active,closed',
        ]);

        $oldStatus = $cycle->status;
        $cycle->update($validated);

        if ($oldStatus !== 'active' && $cycle->status === 'active') {
            $this->notifyEmployees($cycle);
        }

        return redirect()->back()->with('success', 'تم تحديث دورة التقييم بنجاح.');
    }

    private function notifyEmployees(AppraisalCycle $cycle)
    {
        $employees = \App\Models\Employee::with(['user', 'manager.user', 'managers.user'])->get();
        $notificationService = new \App\Services\NotificationService();
        $senderId = \Illuminate\Support\Facades\Auth::id();

        if ($cycle->requires_self_appraisal) {
            foreach ($employees as $employee) {
                if ($employee->user && (!$cycle->branch_id || $employee->user->branch_id === $cycle->branch_id)) {
                    $notificationService->sendInternalNotification(
                        $employee->user->id,
                        'دورة تقييم جديدة',
                        "تم فتح دورة تقييم جديدة ({$cycle->title})، يرجى تقديم تقييمك الذاتي.",
                        'hr',
                        $senderId
                    );
                }
            }
            return;
        }

        $notifiedUserIds = [];

        // إشعار المدراء المباشرين إن وجدوا
        foreach ($employees as $employee) {
            if ($cycle->branch_id && $employee->user && $employee->user->branch_id !== $cycle->branch_id) {
                continue;
            }
            foreach ($employee->getAllManagerUserIds() as $managerUserId) {
                if (!in_array($managerUserId, $notifiedUserIds, true)) {
                    $notifiedUserIds[] = $managerUserId;
                    $notificationService->sendInternalNotification(
                        $managerUserId,
                        'دورة تقييم جديدة متاحة',
                        "تم تفعيل دورة التقييم ({$cycle->title})، يمكنك الآن البدء في تقييم الموظفين.",
                        'hr',
                        $senderId
                    );
                }
            }
        }

        // إشعار مسؤولي التقييم والإدارة في الفرع حتى بدون تعيين مدير مباشر للموظف
        $branchEvaluators = \App\Models\User::where(function ($q) use ($cycle) {
                if ($cycle->branch_id) {
                    $q->where('branch_id', $cycle->branch_id);
                }
            })
            ->where(function ($q) {
                $q->whereHas('role', function ($rq) {
                    $rq->whereIn('name', ['مدير الفرع', 'مدير فرع', 'رئيس مجلس الإدارة'])
                       ->orWhereHas('permissions', fn ($pq) => $pq->where('name', 'إدارة التقييمات الإدارية'));
                });
            })
            ->get(['id']);

        foreach ($branchEvaluators as $evaluatorUser) {
            if (!in_array($evaluatorUser->id, $notifiedUserIds, true)) {
                $notifiedUserIds[] = $evaluatorUser->id;
                $notificationService->sendInternalNotification(
                    $evaluatorUser->id,
                    'دورة تقييم جديدة متاحة',
                    "تم تفعيل دورة التقييم ({$cycle->title}) بدون مرحلة تقييم ذاتي، يمكنك الآن تقييم الموظفين واعتماد النتائج.",
                    'hr',
                    $senderId
                );
            }
        }
    }

    public function destroy(AppraisalCycle $cycle)
    {
        $cycle->delete();
        return redirect()->back()->with('success', 'تم حذف دورة التقييم بنجاح.');
    }
}
