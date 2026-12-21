<?php

namespace App\Http\Controllers\Finance\Concerns;

use App\Models\Branch;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;

trait ResolvesFinanceBranch
{
    protected function canSwitchFinanceBranches(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        $roleName = $user->role?->name;
        if (in_array($roleName, ['مدير النظام', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة', 'مدير عام', 'المدير التنفيذي'], true)) {
            return true;
        }

        return $user->hasPermission(FinancePermissions::ALL_BRANCHES);
    }

    protected function resolveFinanceBranchId(Request $request): int
    {
        $user = auth()->user();

        if ($this->canSwitchFinanceBranches()) {
            $requested = $request->input('branch_id');
            if (is_numeric($requested) && (int) $requested > 0) {
                return (int) $requested;
            }

            if ($request->hasSession()) {
                $chairmanBranch = $request->session()->get('chairman_active_branch_id');
                if (is_numeric($chairmanBranch) && (int) $chairmanBranch > 0) {
                    return (int) $chairmanBranch;
                }

                $activeBranch = $request->session()->get('active_branch_id');
                if (is_numeric($activeBranch) && (int) $activeBranch > 0) {
                    return (int) $activeBranch;
                }
            }

            if ($user?->branch_id) {
                return (int) $user->branch_id;
            }

            return (int) (Branch::withoutGlobalScope('branch_isolation')->where('is_active', true)->value('id')
                ?? Branch::withoutGlobalScope('branch_isolation')->value('id'));
        }

        return (int) ($user?->branch_id ?? 0);
    }

    protected function getAvailableFinanceBranches(): array
    {
        $user = auth()->user();

        if ($this->canSwitchFinanceBranches()) {
            return Branch::withoutGlobalScope('branch_isolation')
                ->where('is_active', true)
                ->select('id', 'name')
                ->orderBy('name')
                ->get()
                ->toArray();
        }

        if (!$user?->branch_id) {
            return [];
        }

        return Branch::withoutGlobalScope('branch_isolation')
            ->where('id', $user->branch_id)
            ->select('id', 'name')
            ->get()
            ->toArray();
    }

    protected function authorizeFinanceBranch(int $recordBranchId): void
    {
        if ($this->canSwitchFinanceBranches()) {
            return;
        }

        $userBranchId = (int) (auth()->user()?->branch_id ?? 0);
        if ($userBranchId !== $recordBranchId) {
            abort(403, 'غير مصرح لك بالوصول إلى بيانات مالية لفرع آخر.');
        }
    }
}
