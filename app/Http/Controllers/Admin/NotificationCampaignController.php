<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Notification;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\NotificationSenderPolicy;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\ApprovalRuleEngine;
use App\Services\Notifications\AudienceResolver;
use App\Services\Notifications\CampaignWorkflowService;
use App\Services\Notifications\SenderPolicyGuard;
use App\Support\NotificationPermissions as NP;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class NotificationCampaignController extends Controller
{
    public function __construct(
        private AudienceResolver $audienceResolver,
        private SenderPolicyGuard $policyGuard,
        private ApprovalRuleEngine $ruleEngine,
        private CampaignWorkflowService $workflowService
    ) {
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $canViewBranchScope = $user->hasPermission(NP::VIEW_MONITOR);
        $scope = ($canViewBranchScope && $request->get('scope') === 'branch') ? 'branch' : 'mine';
        $status = (string) $request->get('status', 'all');
        $search = mb_substr(trim((string) $request->get('search', '')), 0, 100);

        $baseQuery = NotificationCampaign::query()
            ->when($scope === 'mine', fn ($q) => $q->where('created_by', $user->id))
            ->when($scope === 'branch' && !$this->isCrossBranchExecutive($user), fn ($q) => $q->where('branch_id', $user->branch_id));

        $stats = [
            'all' => (clone $baseQuery)->count(),
            'draft' => (clone $baseQuery)->where('status', NotificationCampaign::STATUS_DRAFT)->count(),
            'pending_approval' => (clone $baseQuery)->where('status', NotificationCampaign::STATUS_PENDING_APPROVAL)->count(),
            'returned' => (clone $baseQuery)->where('status', NotificationCampaign::STATUS_RETURNED)->count(),
            'scheduled' => (clone $baseQuery)->where('status', NotificationCampaign::STATUS_SCHEDULED)->count(),
            'sent' => (clone $baseQuery)->whereIn('status', [NotificationCampaign::STATUS_SENT, NotificationCampaign::STATUS_PARTIALLY_FAILED])->count(),
            'rejected' => (clone $baseQuery)->where('status', NotificationCampaign::STATUS_REJECTED)->count(),
            'recalled' => (clone $baseQuery)->where('status', NotificationCampaign::STATUS_RECALLED)->count(),
        ];

        $query = (clone $baseQuery)
            ->with([
                'creator:id,name,role_id',
                'creator.role:id,name',
                'branch:id,name',
                'approvalRule:id,name',
                'approvalSteps.decider:id,name',
                'approvalSteps.onBehalfOf:id,name',
                'auditLogs.user:id,name',
            ])
            ->withCount([
                'deliveries as deliveries_sent_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_SENT),
                'deliveries as deliveries_failed_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_FAILED),
                'deliveries as deliveries_pending_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_PENDING),
                'deliveries as deliveries_skipped_count' => fn ($q) => $q->where('status', NotificationDelivery::STATUS_SKIPPED),
            ]);

        if ($status !== 'all') {
            if ($status === 'sent') {
                $query->whereIn('status', [NotificationCampaign::STATUS_SENT, NotificationCampaign::STATUS_PARTIALLY_FAILED]);
            } else {
                $query->where('status', $status);
            }
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $campaigns = $query->orderByDesc('created_at')->paginate(12)->withQueryString();

        return Inertia::render('Admin/Notifications/Campaigns/Index', [
            'campaigns' => $campaigns,
            'stats' => $stats,
            'filters' => [
                'scope' => $scope,
                'status' => $status,
                'search' => $search,
            ],
            'capabilities' => [
                'canRecall' => $user->hasPermission(NP::RECALL),
                'canViewBranchScope' => $canViewBranchScope,
                'canManagePolicies' => $user->hasPermission(NP::MANAGE_POLICIES),
                'canApprove' => $user->hasPermission(NP::APPROVE) || $user->hasPermission(NP::FINAL_APPROVE),
            ],
        ]);
    }

    public function create()
    {
        $user = auth()->user();

        return Inertia::render('Admin/Notifications/Campaigns/Create', $this->buildFormProps($user));
    }

    public function edit(NotificationCampaign $campaign)
    {
        $user = auth()->user();
        if ((int) $campaign->created_by !== (int) $user->id && !$this->isCrossBranchExecutive($user)) {
            abort(403, 'غير مصرح لك بتعديل هذا الإشعار.');
        }

        if (!in_array($campaign->status, [
            NotificationCampaign::STATUS_DRAFT,
            NotificationCampaign::STATUS_RETURNED,
            NotificationCampaign::STATUS_PENDING_APPROVAL,
        ], true)) {
            return redirect()->route('admin.notifications.campaigns.index')
                ->with('error', 'لا يمكن تعديل هذا الإشعار في حالته الحالية.');
        }

        $selectedUsers = [];
        $userIds = (array) ($campaign->target_payload['user_ids'] ?? []);
        if ($campaign->target_type === 'users' && !empty($userIds)) {
            $selectedUsers = User::withoutGlobalScope('branch_isolation')
                ->whereIn('id', array_map('intval', $userIds))
                ->select('id', 'name')
                ->get()
                ->map(fn ($u) => ['value' => $u->id, 'label' => $u->name])
                ->values()
                ->all();
        }

        return Inertia::render('Admin/Notifications/Campaigns/Create', array_merge(
            $this->buildFormProps($user),
            [
                'campaign' => $campaign->load('approvalSteps'),
                'selectedUsers' => $selectedUsers,
            ]
        ));
    }

    public function previewAudience(Request $request)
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
            'emergency_reason' => 'nullable|string',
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
            'estimated_recipients' => $estimated,
            'allowed' => $guard['allowed'],
            'errors' => $guard['errors'],
            'requires_approval' => $decision['requires_approval'],
            'rule_name' => $decision['reason'],
            'steps' => $decision['steps'],
        ]);
    }

    public function selectableUsers(Request $request)
    {
        $search = (string) $request->input('search', '');
        $users = $this->audienceResolver->getSelectableUsers(auth()->user(), $search, 50);

        return response()->json($users);
    }

    public function store(Request $request)
    {
        $data = $this->validateCampaignPayload($request);
        $user = auth()->user();

        $campaign = $this->workflowService->createDraft($user, $data);

        if ($request->boolean('submit_now')) {
            $campaign = $this->workflowService->submit($campaign, $user);

            return redirect()->route('admin.notifications.campaigns.index')
                ->with('success', $this->statusFlashMessage($campaign));
        }

        return redirect()->route('admin.notifications.campaigns.index')
            ->with('success', 'تم حفظ الإشعار كمسودة بنجاح.');
    }

    public function update(Request $request, NotificationCampaign $campaign)
    {
        $data = $this->validateCampaignPayload($request);
        $user = auth()->user();

        $updated = $this->workflowService->updateCampaign($campaign, $user, $data);

        if ($request->boolean('submit_now') && in_array($updated->status, [
            NotificationCampaign::STATUS_DRAFT,
            NotificationCampaign::STATUS_RETURNED,
        ], true)) {
            $updated = $this->workflowService->submit($updated, $user);

            return redirect()->route('admin.notifications.campaigns.index')
                ->with('success', $this->statusFlashMessage($updated));
        }

        return redirect()->route('admin.notifications.campaigns.index')
            ->with('success', $updated->status === NotificationCampaign::STATUS_DRAFT
                ? 'تم تحديث المسودة (وأُلغي مسار الاعتماد السابق لتغيير المحتوى).'
                : 'تم تحديث بيانات الإشعار بنجاح.');
    }

    public function submit(NotificationCampaign $campaign)
    {
        $user = auth()->user();
        if ((int) $campaign->created_by !== (int) $user->id && !$this->isCrossBranchExecutive($user)) {
            abort(403, 'غير مصرح لك بتقديم هذا الإشعار.');
        }

        $submitted = $this->workflowService->submit($campaign, $user);

        return back()->with('success', $this->statusFlashMessage($submitted));
    }

    public function cancel(Request $request, NotificationCampaign $campaign)
    {
        $user = auth()->user();
        $isBranchAdmin = $user->hasPermission(NP::VIEW_MONITOR) && (int) $campaign->branch_id === (int) $user->branch_id;
        if ((int) $campaign->created_by !== (int) $user->id && !$isBranchAdmin && !$this->isCrossBranchExecutive($user)) {
            abort(403, 'غير مصرح لك بإلغاء هذا الإشعار.');
        }

        $this->workflowService->cancel($campaign, $user, $request->input('reason'));

        return back()->with('success', 'تم إلغاء الإشعار بنجاح.');
    }

    public function recall(Request $request, NotificationCampaign $campaign)
    {
        Gate::authorize('recall', new Notification(['branch_id' => $campaign->branch_id, 'sender_id' => $campaign->created_by]));

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $this->workflowService->recall($campaign, auth()->user(), $validated['reason']);

        return back()->with('success', 'تم سحب الإشعار وإخفاؤه من صناديق المستلمين.');
    }

    private function validateCampaignPayload(Request $request): array
    {
        return $request->validate([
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
            'channels.sms' => 'boolean',
            'is_emergency' => 'nullable|boolean',
            'emergency_reason' => 'nullable|required_if:is_emergency,1|string|max:500',
            'scheduled_at' => 'nullable|date|after:now',
        ]);
    }

    private function buildFormProps(User $user): array
    {
        $policy = NotificationSenderPolicy::forUser($user);
        $isExecutive = $this->isCrossBranchExecutive($user);
        $audienceScope = $this->audienceResolver->determineEffectiveScope($user);

        $allChannels = ['in_app', 'firebase', 'email', 'whatsapp', 'sms'];
        $allowedChannels = array_values(array_filter($allChannels, function (string $ch) use ($user, $isExecutive, $policy) {
            if (!empty($policy?->allowed_channels) && !in_array($ch, $policy->allowed_channels, true) && !$isExecutive) {
                return false;
            }
            if ($isExecutive || $ch === 'in_app') {
                return true;
            }
            return Gate::forUser($user)->allows('useChannel', [Notification::class, $ch]);
        }));

        $allTypes = ['general', 'important', 'warning'];
        $allowedTypes = array_values(array_filter($allTypes, function (string $t) use ($user, $isExecutive, $policy) {
            if (!empty($policy?->allowed_types) && !in_array($t, $policy->allowed_types, true) && !$isExecutive) {
                return false;
            }
            return $isExecutive || Gate::forUser($user)->allows('usePriorityType', [Notification::class, $t]);
        }));

        $allowedTargetTypes = $policy?->allowed_target_types;
        if ($isExecutive || empty($allowedTargetTypes)) {
            $allowedTargetTypes = ['all', 'role', 'users', 'divisions'];
            if ($audienceScope === NotificationSenderPolicy::SCOPE_OWN_CLASSES) {
                $allowedTargetTypes = ['own_class_parents', 'divisions', 'users'];
            } elseif ($user->hasPermission(NP::TARGET_MULTI_BRANCH) || $isExecutive) {
                $allowedTargetTypes[] = 'multi_branch';
            }
        }

        $rolesQuery = Role::select('id', 'name')->orderBy('name');
        if (!$isExecutive && !empty($policy?->allowed_target_roles)) {
            $rolesQuery->whereIn('name', $policy->allowed_target_roles);
        }

        $divisionsQuery = Division::with('grade:id,name')
            ->when($user->branch_id !== null && !$isExecutive, fn ($q) => $q->where('branch_id', $user->branch_id));
        if ($audienceScope === NotificationSenderPolicy::SCOPE_OWN_CLASSES) {
            $teacherDivs = $this->audienceResolver->getTeacherDivisionIds($user);
            $divisionsQuery->whereIn('id', empty($teacherDivs) ? [0] : $teacherDivs);
        }

        $usedToday = NotificationCampaign::where('created_by', $user->id)
            ->whereDate('created_at', today())
            ->whereNotIn('status', [NotificationCampaign::STATUS_DRAFT, NotificationCampaign::STATUS_CANCELLED])
            ->count();

        $canMultiBranch = $isExecutive || $user->hasPermission(NP::TARGET_MULTI_BRANCH);

        return [
            'campaign' => null,
            'selectedUsers' => [],
            'roles' => $rolesQuery->get(),
            'divisions' => $divisionsQuery->get()->map(fn ($d) => [
                'id' => $d->id,
                'name' => trim(($d->grade?->name ? $d->grade->name . ' - ' : '') . $d->name),
            ])->values(),
            'branches' => $canMultiBranch
                ? Branch::where('is_active', true)->select('id', 'name')->orderBy('name')->get()
                : [],
            'templates' => NotificationTemplate::active()
                ->where(function ($q) use ($user) {
                    $q->whereNull('branch_id');
                    if ($user->branch_id !== null) {
                        $q->orWhere('branch_id', $user->branch_id);
                    }
                })
                ->orderBy('name')
                ->get(),
            'capabilities' => [
                'canSendDirect' => $isExecutive || $user->hasPermission(NP::SEND_DIRECT),
                'canSendEmergency' => $isExecutive || $user->hasPermission(NP::SEND_EMERGENCY),
                'canSchedule' => $isExecutive || $user->hasPermission(NP::SCHEDULE),
                'canMultiBranch' => $canMultiBranch,
                'canTargetStudents' => $isExecutive || $user->hasPermission(NP::TARGET_STUDENTS),
                'audienceScope' => $audienceScope,
                'allowedTargetTypes' => $allowedTargetTypes,
                'allowedTargetRoles' => $policy?->allowed_target_roles,
                'allowedChannels' => $allowedChannels,
                'allowedTypes' => $allowedTypes,
                'dailyQuota' => $policy?->daily_quota,
                'usedToday' => $usedToday,
            ],
        ];
    }

    private function statusFlashMessage(NotificationCampaign $campaign): string
    {
        return match ($campaign->status) {
            NotificationCampaign::STATUS_PENDING_APPROVAL => 'تم تقديم الإشعار وإرساله لمسار الاعتماد بنجاح.',
            NotificationCampaign::STATUS_SCHEDULED => 'تم اعتماد وجدولة الإشعار للإرسال في الموعد المحدد.',
            NotificationCampaign::STATUS_APPROVED => $campaign->is_emergency
                ? 'تم إرسال الإشعار الطارئ وجدولته مع إشعار الإدارة للمراجعة.'
                : 'تم اعتماد الإشعار وإرساله عبر الطوابير بنجاح.',
            default => 'تم حفظ الإشعار بنجاح.',
        };
    }

    private function isCrossBranchExecutive(User $user): bool
    {
        return $user->isChairman() || in_array($user->role?->name, ['مدير النظام', 'مدير عام', 'المدير التنفيذي'], true);
    }
}
