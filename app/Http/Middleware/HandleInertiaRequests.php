<?php

namespace App\Http\Middleware;

use App\Services\Executive\ExecutiveCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $isAdmin = false;
        $isSystemAdmin = false;
        $isChairman = false;
        $canManageExecutive = false;
        $canViewExecutive = false;
        $canExportExecutive = false;
        $userPermissions = [];
        $chairmanActiveBranchId = null;
        $chairmanActiveBranch = null;
        $chairmanBranches = [];

        if ($user) {
            $user->loadMissing(['role.permissions', 'branch']);
            $isAdmin = $user->role && $user->role->name === 'مدير الفرع';
            $isSystemAdmin = $user->role && $user->role->name === 'مدير النظام';
            $isChairman = $user->isChairman();
            $canManageExecutive = $user->canManageExecutive();
            $canViewExecutive = $user->canViewExecutive();
            $canExportExecutive = $user->canExportExecutive();
            if ($user->role) {
                $userPermissions = $user->role->permissions->pluck('name')->toArray();
            }

            if ($isChairman || $canManageExecutive) {
                $chairmanBranches = Cache::remember(
                    ExecutiveCache::BRANCHES_KEY,
                    ExecutiveCache::BRANCHES_TTL_SECONDS,
                    fn () => \App\Models\Branch::select('id', 'name', 'is_active')
                        ->orderBy('name')
                        ->get()
                        ->toArray()
                );
                $sessionBranchId = $request->session()->get('chairman_active_branch_id', 'all');
                $chairmanActiveBranchId = ($sessionBranchId && $sessionBranchId !== 'all') ? (int) $sessionBranchId : 'all';
                if (is_int($chairmanActiveBranchId)) {
                    $chairmanActiveBranch = collect($chairmanBranches)->firstWhere('id', $chairmanActiveBranchId);
                }
            }
            
            if ($user->role?->name === 'ولي أمر') {
                $user->loadMissing('children.user', 'children.currentEnrollment.division.grade');
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'permissions' => $userPermissions,
            ],
            'active_child_id' => $user && $user->role?->name === 'ولي أمر' ? (session('selected_child_id') ?? $user->children->first()?->id) : null,
            'isAdmin' => $isAdmin,
            'isSystemAdmin' => $isSystemAdmin,
            'isChairman' => $isChairman,
            'canManageExecutive' => $canManageExecutive,
            'canViewExecutive' => $canViewExecutive,
            'canExportExecutive' => $canExportExecutive,
            'chairmanActiveBranchId' => $chairmanActiveBranchId,
            'chairmanActiveBranch' => $chairmanActiveBranch,
            'chairmanBranches' => $chairmanBranches,
            'supervisionScope' => fn () => $user ? app(\App\Services\SupervisionScopeService::class)->describeScopeSummary($user) : null,
            'logo_url' => asset('images/logo.png') . '?v=' . (file_exists(public_path('images/logo.png')) ? filemtime(public_path('images/logo.png')) : time()),
            'reportDesign' => fn () => \App\Services\ReportDesignService::getDesignConfig($user?->branch_id),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
                'import_batch_id' => fn () => $request->session()->get('import_batch_id'),
                'import_errors' => fn () => $request->session()->get('import_errors'),
                'generated_credentials' => fn () => $request->session()->get('generated_credentials'),
                'bulk_generated_credentials' => fn () => $request->session()->get('bulk_generated_credentials'),
            ],
            'urgent_news' => fn () => \App\Models\News::where('is_published', true)
                ->where(function ($q) {
                    $q->whereNull('published_at')->orWhere('published_at', '<=', now());
                })
                ->where('category', 'عاجل')
                ->latest()
                ->take(5)
                ->get()
                ->map(fn($n) => ['id' => $n->id, 'title' => $n->title, 'created_at' => $n->created_at]),
            'pending_notification_approvals_count' => function () use ($user) {
                if (!$user || (!$user->hasPermission(\App\Support\NotificationPermissions::APPROVE) && !$user->hasPermission(\App\Support\NotificationPermissions::FINAL_APPROVE))) {
                    return 0;
                }
                try {
                    $engine = app(\App\Services\Notifications\ApprovalRuleEngine::class);
                    return \App\Models\NotificationApprovalStep::where('status', \App\Models\NotificationApprovalStep::STATUS_PENDING)
                        ->whereHas('campaign', fn ($q) => $q->where('status', \App\Models\NotificationCampaign::STATUS_PENDING_APPROVAL))
                        ->with(['campaign.creator.employee.manager', 'campaign.creator.employee.managers'])
                        ->get()
                        ->filter(fn ($step) => $engine->canUserActOnStep($user, $step, $step->campaign)['allowed'])
                        ->count();
                } catch (\Throwable $e) {
                    return 0;
                }
            },
            'can_review_employee_requests' => fn () => $user
                ? app(\App\Services\HR\EmployeeRequestWorkflowService::class)->canAccessReviewPage($user)
                : false,
            'asset_url' => rtrim(asset(''), '/'),
        ];
    }
}
