<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationApprovalStep;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Notifications\ApprovalRuleEngine;
use App\Services\Notifications\AudienceResolver;
use App\Services\Notifications\CampaignWorkflowService;
use App\Services\Notifications\SenderPolicyGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MobileNotificationApprovalController extends Controller
{
    public function __construct(
        private ApprovalRuleEngine $ruleEngine,
        private AudienceResolver $audienceResolver,
        private SenderPolicyGuard $policyGuard,
        private CampaignWorkflowService $workflowService
    ) {
    }

    public function pendingCount(): JsonResponse
    {
        $user = auth()->user();

        $pendingSteps = NotificationApprovalStep::query()
            ->where('status', NotificationApprovalStep::STATUS_PENDING)
            ->whereHas('campaign', fn ($q) => $q->where('status', NotificationCampaign::STATUS_PENDING_APPROVAL))
            ->with(['campaign.creator.employee.manager'])
            ->get()
            ->filter(fn (NotificationApprovalStep $step) => $this->ruleEngine->canUserActOnStep($user, $step, $step->campaign)['allowed']);

        $overdueCount = $pendingSteps->filter(fn (NotificationApprovalStep $s) => $s->due_at !== null && $s->due_at->isPast())->count();

        return response()->json([
            'status' => true,
            'pending_count' => $pendingSteps->count(),
            'overdue_count' => $overdueCount,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = auth()->user();
        $tab = (string) $request->get('tab', 'pending');

        $allPending = NotificationApprovalStep::query()
            ->where('status', NotificationApprovalStep::STATUS_PENDING)
            ->whereHas('campaign', fn ($q) => $q->where('status', NotificationCampaign::STATUS_PENDING_APPROVAL))
            ->with([
                'campaign.creator:id,name,role_id',
                'campaign.creator.role:id,name',
                'campaign.creator.employee.manager',
                'campaign.branch:id,name',
                'campaign.approvalSteps.decider:id,name',
                'campaign.approvalSteps.onBehalfOf:id,name',
            ])
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END, due_at ASC')
            ->orderByDesc('created_at')
            ->get();

        $delegatorCache = [];
        $eligiblePending = [];
        $overdueItems = [];

        foreach ($allPending as $step) {
            $auth = $this->ruleEngine->canUserActOnStep($user, $step, $step->campaign);
            if (!$auth['allowed']) {
                continue;
            }

            if ($auth['on_behalf_of'] && !isset($delegatorCache[$auth['on_behalf_of']])) {
                $delegatorCache[$auth['on_behalf_of']] = User::withoutGlobalScope('branch_isolation')
                    ->whereKey($auth['on_behalf_of'])
                    ->value('name');
            }

            $formatted = $this->formatStep($step, [
                'on_behalf_of' => $auth['on_behalf_of'],
                'on_behalf_of_name' => $auth['on_behalf_of'] ? ($delegatorCache[$auth['on_behalf_of']] ?? null) : null,
                'executive_override' => $auth['executive_override'],
            ]);

            $eligiblePending[] = $formatted;
            if ($formatted['is_overdue']) {
                $overdueItems[] = $formatted;
            }
        }

        $historyWith = [
            'campaign.creator:id,name,role_id',
            'campaign.creator.role:id,name',
            'campaign.branch:id,name',
            'campaign.approvalSteps.decider:id,name',
            'campaign.approvalSteps.onBehalfOf:id,name',
            'decider:id,name',
            'onBehalfOf:id,name',
        ];

        $approvedSteps = NotificationApprovalStep::query()
            ->where('decided_by', $user->id)
            ->where('status', NotificationApprovalStep::STATUS_APPROVED)
            ->with($historyWith)
            ->orderByDesc('decided_at')
            ->limit(50)
            ->get()
            ->map(fn ($s) => $this->formatStep($s))
            ->values()
            ->all();

        $rejectedSteps = NotificationApprovalStep::query()
            ->where('decided_by', $user->id)
            ->whereIn('status', [NotificationApprovalStep::STATUS_REJECTED, NotificationApprovalStep::STATUS_RETURNED])
            ->with($historyWith)
            ->orderByDesc('decided_at')
            ->limit(50)
            ->get()
            ->map(fn ($s) => $this->formatStep($s))
            ->values()
            ->all();

        $data = match ($tab) {
            'overdue' => $overdueItems,
            'approved' => $approvedSteps,
            'rejected' => $rejectedSteps,
            default => $eligiblePending,
        };

        return response()->json([
            'status' => true,
            'tab' => $tab,
            'counts' => [
                'pending' => count($eligiblePending),
                'overdue' => count($overdueItems),
                'approved' => count($approvedSteps),
                'rejected' => count($rejectedSteps),
            ],
            'data' => $data,
        ]);
    }

    public function show(NotificationApprovalStep $step): JsonResponse
    {
        $user = auth()->user();
        $step->load([
            'campaign.creator:id,name,role_id',
            'campaign.creator.role:id,name',
            'campaign.creator.employee.manager',
            'campaign.branch:id,name',
            'campaign.approvalSteps.decider:id,name',
            'campaign.approvalSteps.onBehalfOf:id,name',
            'campaign.auditLogs.user:id,name',
            'decider:id,name',
            'onBehalfOf:id,name',
        ]);

        $campaign = $step->campaign;
        if (!$campaign) {
            return response()->json(['status' => false, 'message' => 'الطلب غير موجود.'], 404);
        }

        $auth = $this->ruleEngine->canUserActOnStep($user, $step, $campaign);
        $isParticipant = $auth['allowed']
            || (int) $step->decided_by === (int) $user->id
            || (int) $campaign->created_by === (int) $user->id
            || $user->isChairman();

        if (!$isParticipant) {
            return response()->json(['status' => false, 'message' => 'غير مصرح لك بعرض هذا الطلب.'], 403);
        }

        $onBehalfName = $auth['on_behalf_of']
            ? User::withoutGlobalScope('branch_isolation')->whereKey($auth['on_behalf_of'])->value('name')
            : $step->onBehalfOf?->name;

        $data = $this->formatStep($step, [
            'on_behalf_of' => $auth['on_behalf_of'] ?? $step->on_behalf_of,
            'on_behalf_of_name' => $onBehalfName,
            'executive_override' => $auth['executive_override'],
        ]);

        $data['audit_logs'] = $campaign->auditLogs->map(fn ($log) => [
            'id' => $log->id,
            'action' => $log->action,
            'from_status' => $log->from_status,
            'to_status' => $log->to_status,
            'user_name' => $log->user?->name,
            'meta' => $log->meta,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->values()->all();

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    public function approve(Request $request, NotificationApprovalStep $step): JsonResponse
    {
        $validated = $request->validate([
            'comment' => 'nullable|string|max:500',
        ]);

        try {
            $campaign = $this->workflowService->approveStep($step, auth()->user(), $validated['comment'] ?? null);

            return response()->json([
                'status' => true,
                'message' => $campaign->status === NotificationCampaign::STATUS_PENDING_APPROVAL
                    ? 'تم اعتماد المرحلة وتحويل الطلب للمستوى التالي.'
                    : 'تم الاعتماد النهائي للإشعار وجدولته للإرسال.',
                'data' => $campaign,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }
    }

    public function reject(Request $request, NotificationApprovalStep $step): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $campaign = $this->workflowService->rejectStep($step, auth()->user(), $validated['reason']);

            return response()->json([
                'status' => true,
                'message' => 'تم رفض طلب الإشعار وإخطار المنشئ.',
                'data' => $campaign,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }
    }

    public function returnForEdit(Request $request, NotificationApprovalStep $step): JsonResponse
    {
        $validated = $request->validate([
            'comment' => 'required|string|max:500',
        ]);

        try {
            $campaign = $this->workflowService->returnStep($step, auth()->user(), $validated['comment']);

            return response()->json([
                'status' => true,
                'message' => 'تمت إعادة الإشعار للمنشئ للتعديل.',
                'data' => $campaign,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }
    }

    public function bulkApprove(Request $request): JsonResponse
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

        return response()->json([
            'status' => $approvedCount > 0,
            'approved_count' => $approvedCount,
            'total_requested' => count($validated['step_ids']),
            'message' => $approvedCount > 0
                ? "تم اعتماد {$approvedCount} طلب/طلبات بنجاح."
                : 'تعذر اعتماد أي من الطلبات المحددة.',
        ], $approvedCount > 0 ? 200 : 422);
    }

    public function myCampaigns(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, (int) $request->get('per_page', 15)));
        $status = (string) $request->get('status', 'all');

        $query = NotificationCampaign::query()
            ->where('created_by', auth()->id())
            ->with([
                'approvalRule:id,name',
                'approvalSteps.decider:id,name',
                'approvalSteps.onBehalfOf:id,name',
            ])
            ->withCount([
                'deliveries as deliveries_sent_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_SENT),
                'deliveries as deliveries_failed_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_FAILED),
                'deliveries as deliveries_pending_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_PENDING),
            ]);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $campaigns = $query->orderByDesc('created_at')->paginate($perPage);

        return response()->json([
            'status' => true,
            'data' => $campaigns,
        ]);
    }

    public function previewCampaign(Request $request): JsonResponse
    {
        $user = auth()->user();
        $data = $request->validate([
            'template_id' => 'nullable|integer|exists:notification_templates,id',
            'title' => 'nullable|string|max:255',
            'message' => 'nullable|string',
            'type' => 'nullable|string|in:general,important,warning',
            'target_type' => 'required|string|in:all,role,users,divisions,own_class_parents,multi_branch',
            'target_role' => 'nullable|string',
            'target_payload' => 'nullable|array',
            'channels' => 'nullable|array',
            'is_emergency' => 'nullable|boolean',
            'emergency_reason' => 'nullable|string|max:500',
            'scheduled_at' => 'nullable|date',
        ]);

        $branchId = $user->branch_id !== null ? (int) $user->branch_id : null;
        $targetPayload = is_array($data['target_payload'] ?? null) ? $data['target_payload'] : [];
        $channels = is_array($data['channels'] ?? null) ? $data['channels'] : ['in_app' => true];

        $estimated = $this->audienceResolver->count(
            $user,
            $data['target_type'],
            $targetPayload,
            $data['target_role'] ?? null,
            null,
            $branchId
        );

        $guard = $this->policyGuard->validate($user, [
            'type' => $data['type'] ?? 'general',
            'target_type' => $data['target_type'],
            'target_role' => $data['target_role'] ?? null,
            'target_payload' => $targetPayload,
            'channels' => $channels,
            'is_emergency' => !empty($data['is_emergency']),
            'emergency_reason' => $data['emergency_reason'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ], $estimated);

        $tempCampaign = new NotificationCampaign([
            'branch_id' => $branchId,
            'created_by' => $user->id,
            'source' => NotificationCampaign::SOURCE_MANUAL,
            'template_id' => $data['template_id'] ?? null,
            'title' => (string) ($data['title'] ?? ''),
            'message' => (string) ($data['message'] ?? ''),
            'type' => (string) ($data['type'] ?? 'general'),
            'target_type' => $data['target_type'],
            'target_role' => $data['target_role'] ?? null,
            'target_payload' => $targetPayload,
            'channels' => $channels,
            'estimated_recipients' => $estimated,
            'is_emergency' => !empty($data['is_emergency']),
            'emergency_reason' => $data['emergency_reason'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ]);

        $decision = $this->ruleEngine->evaluate($tempCampaign, $user, $guard['policy']);

        return response()->json([
            'status' => true,
            'data' => [
                'estimated_recipients' => $estimated,
                'allowed' => $guard['allowed'],
                'errors' => $guard['errors'],
                'requires_approval' => $decision['requires_approval'],
                'rule_name' => $decision['reason'],
                'steps' => $decision['steps'],
            ],
        ]);
    }

    public function storeCampaign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'template_id' => 'nullable|integer|exists:notification_templates,id',
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'type' => 'required|string|in:general,important,warning',
            'target_type' => 'required|string|in:all,role,users,divisions,own_class_parents,multi_branch',
            'target_role' => 'nullable|string',
            'target_payload' => 'nullable|array',
            'channels' => 'required|array',
            'channels.in_app' => 'boolean',
            'channels.firebase' => 'boolean',
            'channels.email' => 'boolean',
            'channels.whatsapp' => 'boolean',
            'is_emergency' => 'nullable|boolean',
            'emergency_reason' => 'nullable|required_if:is_emergency,1|string|max:500',
            'scheduled_at' => 'nullable|date|after:now',
            'submit_now' => 'nullable|boolean',
        ]);

        $user = auth()->user();

        try {
            $campaign = $this->workflowService->createDraft($user, $data);

            if ($request->boolean('submit_now', true)) {
                $campaign = $this->workflowService->submit($campaign, $user);
            }

            return response()->json([
                'status' => true,
                'message' => match ($campaign->status) {
                    NotificationCampaign::STATUS_PENDING_APPROVAL => 'تم تقديم الإشعار وإرساله لمسار الاعتماد بنجاح.',
                    NotificationCampaign::STATUS_SCHEDULED => 'تم اعتماد وجدولة الإشعار للإرسال.',
                    NotificationCampaign::STATUS_APPROVED => 'تم اعتماد الإشعار وإرساله بنجاح.',
                    default => 'تم حفظ مسودة الإشعار بنجاح.',
                },
                'data' => $campaign->load('approvalSteps'),
            ], 201);
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }
    }

    private function formatStep(NotificationApprovalStep $step, array $authMeta = []): array
    {
        $c = $step->campaign;

        return [
            'id' => $step->id,
            'campaign_id' => $step->campaign_id,
            'step_order' => $step->step_order,
            'title' => $step->title,
            'approver_type' => $step->approver_type,
            'approver_value' => $step->approver_value,
            'status' => $step->status,
            'comment' => $step->comment,
            'due_at' => $step->due_at?->toIso8601String(),
            'is_overdue' => $step->status === NotificationApprovalStep::STATUS_PENDING && $step->due_at !== null && $step->due_at->isPast(),
            'decided_at' => $step->decided_at?->toIso8601String(),
            'decided_by_name' => $step->decider?->name,
            'on_behalf_of' => $authMeta['on_behalf_of'] ?? $step->on_behalf_of,
            'on_behalf_of_name' => $authMeta['on_behalf_of_name'] ?? $step->onBehalfOf?->name,
            'executive_override' => (bool) ($authMeta['executive_override'] ?? false),
            'campaign' => $c ? [
                'id' => $c->id,
                'title' => $c->title,
                'message' => $c->message,
                'type' => $c->type,
                'target_type' => $c->target_type,
                'target_role' => $c->target_role,
                'estimated_recipients' => $c->estimated_recipients,
                'channels' => $c->channels,
                'status' => $c->status,
                'submitted_at' => $c->submitted_at?->toIso8601String(),
                'creator' => $c->creator ? [
                    'id' => $c->creator->id,
                    'name' => $c->creator->name,
                    'role' => $c->creator->role?->name,
                ] : null,
                'branch' => $c->branch ? [
                    'id' => $c->branch->id,
                    'name' => $c->branch->name,
                ] : null,
                'approval_steps' => $c->approvalSteps->map(fn ($s) => [
                    'id' => $s->id,
                    'step_order' => $s->step_order,
                    'title' => $s->title,
                    'approver_value' => $s->approver_value,
                    'status' => $s->status,
                    'decided_by_name' => $s->decider?->name,
                    'on_behalf_of_name' => $s->onBehalfOf?->name,
                    'comment' => $s->comment,
                ])->values()->all(),
            ] : null,
        ];
    }
}
