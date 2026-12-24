<?php

namespace App\Http\Controllers\Transport\Concerns;

use App\Models\AcademicYear;
use App\Models\Branch;
use Illuminate\Http\Request;

trait ResolvesTransportBranch
{
    protected function canSwitchTransportBranches(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        $roleName = $user->role?->name;

        return in_array($roleName, [
            'مدير النظام',
            'رئيس مجلس الإدارة',
            'رئيس مجلس الأدارة',
            'مدير عام',
            'المدير التنفيذي',
        ], true);
    }

    protected function resolveTransportBranchId(Request $request): int
    {
        $user = auth()->user();

        if ($this->canSwitchTransportBranches()) {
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

    protected function getAvailableTransportBranches(): array
    {
        $user = auth()->user();

        if ($this->canSwitchTransportBranches()) {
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

    protected function authorizeTransportBranch(int $recordBranchId): void
    {
        if ($this->canSwitchTransportBranches()) {
            return;
        }

        $userBranchId = (int) (auth()->user()?->branch_id ?? 0);
        if ($userBranchId !== $recordBranchId) {
            abort(403, 'غير مصرح لك بالوصول إلى بيانات النقل لهذا الفرع.');
        }
    }

    protected function resolveActiveAcademicYearId(int $branchId, Request $request): ?int
    {
        $requested = $request->input('academic_year_id');
        if (is_numeric($requested) && (int) $requested > 0) {
            $exists = AcademicYear::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('id', (int) $requested)
                ->exists();
            if ($exists) {
                return (int) $requested;
            }
        }

        $activeId = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->value('id');

        if ($activeId) {
            return (int) $activeId;
        }

        $latestId = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderByDesc('id')
            ->value('id');

        return $latestId ? (int) $latestId : null;
    }
}
