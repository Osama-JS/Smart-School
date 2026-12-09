<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationApprovalDelegation;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Services\Notifications\ApprovalRuleEngine;
use App\Services\Notifications\CampaignWorkflowService;
use App\Support\NotificationPermissions as NP;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NotificationApprovalController extends Controller
{
    public function __construct(
        private ApprovalRuleEngine $ruleEngine,
        private CampaignWorkflowService $workflowService
    ) {
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $tab = (string) $request->get('tab', 'pending');

        $allPending = NotificationApprovalStep::query()
            ->where('status', NotificationApprovalStep::STATUS_PENDING)
            ->whereHas('campaign', fn ($q) => $q->where('status', NotificationCampaign::STATUS_PENDING_APPROVAL))
            ->with([
                'campaign.creator:id,name,role_id',
                'campaign.creator.role:id,name',
                'campaign.branch:id,name',
                'campaign.approvalRule:id,name',
                'campaign.approvalSteps.decider:id,name',
                'campaign.approvalSteps.onBehalfOf:id,name',
                'campaign.auditLogs.user:id,name',
            ])
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END, due_at ASC')
            ->orderByDesc('created_at')
            ->get();

        $delegatorNamesCache = [];
        $eligiblePending = $allPending->map(function (NotificationApprovalStep $step) use ($user, &$delegatorNamesCache) {
            $auth = $this->ruleEngine->canUserActOnStep($user, $step, $step->campaign);
            if (!$auth['allowed']) {
                return null;
            }

            $onBehalfName = null;
            if ($auth['on_behalf_of']) {
                if (!isset($delegatorNamesCache[$auth['on_behalf_of']])) {
                    $delegatorNamesCache[$auth['on_behalf_of']] = User::withoutGlobalScope('branch_isolation')
                        ->whereKey($auth['on_behalf_of'])
                        ->value('name');
                }
                $onBehalfName = $delegatorNamesCache[$auth['on_behalf_of']];
            }

            $step->setAttribute('on_behalf_of_name', $onBehalfName);
            $step->setAttribute('executive_override', $auth['executive_override']);
            $step->setAttribute('is_overdue', $step->due_at !== null && $step->due_at->isPast());

            return $step;
        })->filter()->values();

        $overdueItems = $eligiblePending->filter(fn ($s) => $s->is_overdue)->values();

        $historyRelations = [
            'campaign.creator:id,name,role_id',
            'campaign.creator.role:id,name',
            'campaign.branch:id,name',
            'campaign.approvalSteps.decider:id,name',
            'campaign.approvalSteps.onBehalfOf:id,name',
            'campaign.auditLogs.user:id,name',
            'decider:id,name',
            'onBehalfOf:id,name',
        ];

        $approvedItems = NotificationApprovalStep::query()
            ->where('decided_by', $user->id)
            ->where('status', NotificationApprovalStep::STATUS_APPROVED)
            ->with($historyRelations)
            ->orderByDesc('decided_at')
            ->limit(50)
            ->get();

        $rejectedItems = NotificationApprovalStep::query()
            ->where('decided_by', $user->id)
            ->whereIn('status', [NotificationApprovalStep::STATUS_REJECTED, NotificationApprovalStep::STATUS_RETURNED])
            ->with($historyRelations)
            ->orderByDesc('decided_at')
            ->limit(50)
            ->get();

        $canDelegate = $user->hasPermission(NP::DELEGATE_APPROVAL);

        $myDelegations = NotificationApprovalDelegation::with('delegate:id,name')
            ->where('delegator_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $delegatedToMe = NotificationApprovalDelegation::with('delegator:id,name')
            ->currentlyActive()
            ->where('delegate_id', $user->id)
            ->get();

        $branchUsers = $canDelegate
            ? User::withoutGlobalScope('branch_isolation')
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->when($user->branch_id !== null && !$user->isChairman(), fn ($q) => $q->where('branch_id', $user->branch_id))
                ->with('role:id,name')
                ->select('id', 'name', 'role_id')
                ->orderBy('name')
                ->limit(150)
                ->get()
            : collect();

        return Inertia::render('Admin/Notifications/Approvals/Index', [
            'tab' => $tab,
            'counts' => [
                'pending' => $eligiblePending->count(),
                'overdue' => $overdueItems->count(),
                'approved' => $approvedItems->count(),
                'rejected' => $rejectedItems->count(),
            ],
            'pendingItems' => $eligiblePending,
            'overdueItems' => $overdueItems,
            'approvedItems' => $approvedItems,
            'rejectedItems' => $rejectedItems,
            'myDelegations' => $myDelegations,
            'delegatedToMe' => $delegatedToMe,
            'canDelegate' => $canDelegate,
            'branchUsers' => $branchUsers,
        ]);
    }

    public function approve(Request $request, NotificationApprovalStep $step)
    {
        $request->validate([
            'comment' => 'nullable|string|max:500',
        ]);

        $campaign = $this->workflowService->approveStep($step, auth()->user(), $request->input('comment'));

        return back()->with('success', $campaign->status === NotificationCampaign::STATUS_PENDING_APPROVAL
            ? 'تم اعتماد المرحلة وتحويل الطلب للمستوى التالي.'
            : 'تم الاعتماد النهائي للإشعار وجدولته للإرسال.');
    }

    public function reject(Request $request, NotificationApprovalStep $step)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $this->workflowService->rejectStep($step, auth()->user(), $validated['reason']);

        return back()->with('success', 'تم رفض طلب الإشعار وإخطار المنشئ.');
    }

    public function returnForEdit(Request $request, NotificationApprovalStep $step)
    {
        $validated = $request->validate([
            'comment' => 'required|string|max:500',
        ]);

        $this->workflowService->returnStep($step, auth()->user(), $validated['comment']);

        return back()->with('success', 'تمت إعادة الإشعار للمنشئ للتعديل.');
    }

    public function bulkApprove(Request $request)
    {
        $validated = $request->validate([
            'step_ids' => 'required|array|min:1',
            'step_ids.*' => 'integer|exists:notification_approval_steps,id',
            'comment' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();
        $approvedCount = 0;

        $steps = NotificationApprovalStep::whereIn('id', $validated['step_ids'])->get();
        foreach ($steps as $step) {
            try {
                $this->workflowService->approveStep($step, $user, $validated['comment'] ?? null);
                $approvedCount++;
            } catch (\Throwable $e) {
                continue;
            }
        }

        if ($approvedCount === 0) {
            return back()->with('error', 'تعذر اعتماد أي من الطلبات المحددة.');
        }

        return back()->with('success', "تم اعتماد {$approvedCount} طلب/طلبات بنجاح.");
    }

    public function editContent(Request $request, NotificationApprovalStep $step)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
        ]);

        $this->workflowService->updateCampaign($step->campaign, auth()->user(), [
            'title' => $validated['title'],
            'message' => $validated['message'],
        ]);

        return back()->with('success', 'تم تعديل محتوى الإشعار وتسجيل التغيير في سجل التدقيق.');
    }

    public function storeDelegation(Request $request)
    {
        $user = auth()->user();
        if (!$user->hasPermission(NP::DELEGATE_APPROVAL)) {
            abort(403, 'لا تملك صلاحية تفويض الاعتماد.');
        }

        $validated = $request->validate([
            'delegate_id' => 'required|integer|exists:users,id|different:delegator_id',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'reason' => 'nullable|string|max:500',
        ]);

        if ((int) $validated['delegate_id'] === (int) $user->id) {
            return back()->withErrors(['delegate_id' => 'لا يمكن تفويض نفسك.']);
        }

        NotificationApprovalDelegation::create([
            'branch_id' => $user->branch_id,
            'delegator_id' => $user->id,
            'delegate_id' => (int) $validated['delegate_id'],
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'],
            'reason' => $validated['reason'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', 'تم إنشاء تفويض الاعتماد بنجاح.');
    }

    public function revokeDelegation(NotificationApprovalDelegation $delegation)
    {
        $user = auth()->user();
        if ((int) $delegation->delegator_id !== (int) $user->id && !$user->isChairman() && $user->role?->name !== 'مدير النظام') {
            abort(403, 'غير مصرح لك بإلغاء هذا التفويض.');
        }

        $delegation->update(['is_active' => false]);

        return back()->with('success', 'تم إلغاء التفويض.');
    }
}
