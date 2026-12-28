<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Notification;
use App\Models\NotificationApprovalRule;
use App\Models\NotificationApprovalRuleStep;
use App\Models\NotificationSenderPolicy;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\User;
use App\Support\NotificationPermissions as NP;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class NotificationPolicyController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $canManagePolicies = Gate::forUser($user)->allows('managePolicies', Notification::class);
        $canManageTemplates = Gate::forUser($user)->allows('manageTemplates', Notification::class);

        $policiesByRole = NotificationSenderPolicy::all()->keyBy('role_id');

        $roles = Role::orderBy('id')->get()->map(function (Role $role) use ($policiesByRole) {
            $policy = $policiesByRole->get($role->id);
            return [
                'id' => $role->id,
                'name' => $role->name,
                'policy' => $policy ? [
                    'allowed_target_types' => $policy->allowed_target_types ?? ['all', 'role', 'users'],
                    'allowed_target_roles' => $policy->allowed_target_roles ?? [],
                    'audience_scope' => $policy->audience_scope ?? NotificationSenderPolicy::SCOPE_BRANCH,
                    'allowed_channels' => $policy->allowed_channels ?? ['in_app', 'firebase'],
                    'allowed_types' => $policy->allowed_types ?? ['general', 'important', 'warning'],
                    'max_recipients_without_approval' => $policy->max_recipients_without_approval,
                    'daily_quota' => $policy->daily_quota,
                    'requires_approval' => $policy->requires_approval ?? NotificationSenderPolicy::APPROVAL_BY_RULES,
                    'is_active' => (bool) $policy->is_active,
                ] : null,
            ];
        });

        $rules = NotificationApprovalRule::with(['steps', 'branch:id,name'])
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $templates = NotificationTemplate::with(['branch:id,name', 'approver:id,name'])
            ->orderByDesc('created_at')
            ->get();

        $users = User::withoutGlobalScope('branch_isolation')
            ->where('is_active', true)
            ->with('role:id,name')
            ->select('id', 'name', 'role_id', 'branch_id')
            ->orderBy('name')
            ->limit(200)
            ->get();

        return Inertia::render('Admin/Notifications/Policies/Index', [
            'roles' => $roles,
            'rules' => $rules,
            'templates' => $templates,
            'branches' => Branch::where('is_active', true)->select('id', 'name')->orderBy('name')->get(),
            'permissionsList' => NP::all(),
            'users' => $users,
            'canManagePolicies' => $canManagePolicies,
            'canManageTemplates' => $canManageTemplates,
        ]);
    }

    public function saveSenderPolicy(Request $request, Role $role)
    {
        Gate::authorize('managePolicies', Notification::class);

        $validated = $request->validate([
            'allowed_target_types' => 'nullable|array',
            'allowed_target_types.*' => 'string|in:all,role,users,divisions,own_class_parents,multi_branch',
            'allowed_target_roles' => 'nullable|array',
            'allowed_target_roles.*' => 'string',
            'audience_scope' => 'required|string|in:branch,own_classes,own_department,own_subordinates,all_branches',
            'allowed_channels' => 'nullable|array',
            'allowed_channels.*' => 'string|in:in_app,firebase,email,whatsapp,sms',
            'allowed_types' => 'nullable|array',
            'allowed_types.*' => 'string|in:general,important,warning',
            'max_recipients_without_approval' => 'nullable|integer|min:0',
            'daily_quota' => 'nullable|integer|min:1',
            'requires_approval' => 'required|string|in:always,by_rules,never',
            'is_active' => 'boolean',
        ]);

        NotificationSenderPolicy::updateOrCreate(
            ['role_id' => $role->id],
            [
                'allowed_target_types' => $validated['allowed_target_types'] ?? [],
                'allowed_target_roles' => !empty($validated['allowed_target_roles']) ? $validated['allowed_target_roles'] : null,
                'audience_scope' => $validated['audience_scope'],
                'allowed_channels' => $validated['allowed_channels'] ?? ['in_app'],
                'allowed_types' => $validated['allowed_types'] ?? ['general'],
                'max_recipients_without_approval' => $validated['max_recipients_without_approval'] ?? null,
                'daily_quota' => $validated['daily_quota'] ?? null,
                'requires_approval' => $validated['requires_approval'],
                'is_active' => $validated['is_active'] ?? true,
            ]
        );

        return back()->with('success', "تم حفظ سياسة الإرسال لدور \"{$role->name}\" بنجاح.");
    }

    public function storeRule(Request $request)
    {
        Gate::authorize('managePolicies', Notification::class);

        $validated = $this->validateRule($request);

        DB::transaction(function () use ($validated) {
            $rule = NotificationApprovalRule::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'branch_id' => $validated['branch_id'] ?? null,
                'priority' => $validated['priority'],
                'conditions' => $validated['conditions'] ?? [],
                'is_fallback' => $validated['is_fallback'] ?? false,
                'is_active' => $validated['is_active'] ?? true,
                'created_by' => auth()->id(),
            ]);

            $this->syncRuleSteps($rule, $validated['steps'] ?? []);
        });

        return back()->with('success', 'تمت إضافة قاعدة الاعتماد بنجاح.');
    }

    public function updateRule(Request $request, NotificationApprovalRule $rule)
    {
        Gate::authorize('managePolicies', Notification::class);

        $validated = $this->validateRule($request);

        DB::transaction(function () use ($rule, $validated) {
            $rule->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'branch_id' => $validated['branch_id'] ?? null,
                'priority' => $validated['priority'],
                'conditions' => $validated['conditions'] ?? [],
                'is_fallback' => $validated['is_fallback'] ?? false,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->syncRuleSteps($rule, $validated['steps'] ?? []);
        });

        return back()->with('success', 'تم تحديث قاعدة الاعتماد بنجاح.');
    }

    public function toggleRule(NotificationApprovalRule $rule)
    {
        Gate::authorize('managePolicies', Notification::class);

        $rule->update(['is_active' => !$rule->is_active]);

        return back()->with('success', $rule->is_active ? 'تم تفعيل القاعدة.' : 'تم تعطيل القاعدة.');
    }

    public function destroyRule(NotificationApprovalRule $rule)
    {
        Gate::authorize('managePolicies', Notification::class);

        if ($rule->is_fallback && NotificationApprovalRule::where('is_fallback', true)->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'لا يمكن حذف القاعدة الاحتياطية الوحيدة النشطة.');
        }

        $rule->delete();

        return back()->with('success', 'تم حذف قاعدة الاعتماد.');
    }

    public function storeTemplate(Request $request)
    {
        $this->authorizeTemplateManagement();

        $validated = $this->validateTemplate($request);

        NotificationTemplate::create([
            'branch_id' => $validated['branch_id'] ?? null,
            'name' => $validated['name'],
            'category' => $validated['category'] ?? 'general',
            'title' => $validated['title'],
            'message' => $validated['message'],
            'type' => $validated['type'],
            'default_channels' => $validated['default_channels'] ?? ['in_app' => true],
            'is_pre_approved' => !empty($validated['is_pre_approved']),
            'lock_content' => $validated['lock_content'] ?? true,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => auth()->id(),
            'approved_by' => !empty($validated['is_pre_approved']) ? auth()->id() : null,
            'approved_at' => !empty($validated['is_pre_approved']) ? now() : null,
        ]);

        return back()->with('success', 'تم إنشاء قالب الإشعار بنجاح.');
    }

    public function updateTemplate(Request $request, NotificationTemplate $template)
    {
        $this->authorizeTemplateManagement();

        $validated = $this->validateTemplate($request);
        $wasPreApproved = (bool) $template->is_pre_approved;
        $nowPreApproved = !empty($validated['is_pre_approved']);

        $template->update([
            'branch_id' => $validated['branch_id'] ?? null,
            'name' => $validated['name'],
            'category' => $validated['category'] ?? 'general',
            'title' => $validated['title'],
            'message' => $validated['message'],
            'type' => $validated['type'],
            'default_channels' => $validated['default_channels'] ?? ['in_app' => true],
            'is_pre_approved' => $nowPreApproved,
            'lock_content' => $validated['lock_content'] ?? true,
            'is_active' => $validated['is_active'] ?? true,
            'approved_by' => $nowPreApproved ? ($wasPreApproved ? $template->approved_by : auth()->id()) : null,
            'approved_at' => $nowPreApproved ? ($wasPreApproved ? $template->approved_at : now()) : null,
        ]);

        return back()->with('success', 'تم تحديث قالب الإشعار بنجاح.');
    }

    public function destroyTemplate(NotificationTemplate $template)
    {
        $this->authorizeTemplateManagement();

        $template->delete();

        return back()->with('success', 'تم حذف قالب الإشعار.');
    }

    private function validateRule(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'priority' => 'required|integer|min:1|max:9999',
            'conditions' => 'nullable|array',
            'is_fallback' => 'boolean',
            'is_active' => 'boolean',
            'steps' => 'nullable|array',
            'steps.*.title' => 'nullable|string|max:255',
            'steps.*.approver_type' => 'required|string|in:role,permission,user,direct_manager',
            'steps.*.approver_value' => 'nullable|string|max:255',
            'steps.*.decision_mode' => 'required|string|in:any,all',
            'steps.*.sla_hours' => 'nullable|integer|min:1|max:720',
            'steps.*.timeout_action' => 'required|string|in:escalate,auto_approve,auto_reject,none',
            'steps.*.escalate_to_type' => 'nullable|string|in:role,permission,user',
            'steps.*.escalate_to_value' => 'nullable|string|max:255',
        ]);
    }

    private function syncRuleSteps(NotificationApprovalRule $rule, array $steps): void
    {
        $rule->steps()->delete();

        foreach (array_values($steps) as $index => $step) {
            NotificationApprovalRuleStep::create([
                'approval_rule_id' => $rule->id,
                'step_order' => $index + 1,
                'title' => $step['title'] ?? null,
                'approver_type' => $step['approver_type'],
                'approver_value' => $step['approver_value'] ?? null,
                'decision_mode' => $step['decision_mode'] ?? 'any',
                'sla_hours' => $step['sla_hours'] ?? null,
                'timeout_action' => $step['timeout_action'] ?? 'escalate',
                'escalate_to_type' => $step['escalate_to_type'] ?? null,
                'escalate_to_value' => $step['escalate_to_value'] ?? null,
            ]);
        }
    }

    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'branch_id' => 'nullable|integer|exists:branches,id',
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:50',
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'type' => 'required|string|in:general,important,warning',
            'default_channels' => 'nullable|array',
            'is_pre_approved' => 'boolean',
            'lock_content' => 'boolean',
            'is_active' => 'boolean',
        ]);
    }

    private function authorizeTemplateManagement(): void
    {
        $user = auth()->user();
        if (!Gate::forUser($user)->allows('manageTemplates', Notification::class) && !Gate::forUser($user)->allows('managePolicies', Notification::class)) {
            abort(403, 'لا تملك صلاحية إدارة قوالب الإشعارات.');
        }
    }
}
