<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Transport\Concerns\ResolvesTransportBranch;
use App\Models\FinanceSetting;
use App\Models\StudentTransportSubscription;
use App\Models\TransportZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransportZoneController extends Controller
{
    use ResolvesTransportBranch;

    public function index(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $allZones = TransportZone::withoutGlobalScope('branch_isolation')
            ->with([
                'routes' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                    ->select('id', 'name', 'code', 'is_active', 'transport_zone_id')
                    ->withCount([
                        'activeSubscriptions' => fn ($sq) => $sq->withoutGlobalScope('branch_isolation'),
                    ])
                    ->withSum([
                        'activeSubscriptions as active_revenue' => fn ($sq) => $sq->withoutGlobalScope('branch_isolation'),
                    ], 'agreed_fee'),
            ])
            ->withCount([
                'routes' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            ])
            ->where('branch_id', $branchId)
            ->orderBy('name')
            ->get()
            ->map(function (TransportZone $zone) {
                $subsCount = (int) $zone->routes->sum('active_subscriptions_count');
                $revenue = round((float) $zone->routes->sum(fn ($r) => (float) ($r->active_revenue ?? 0)), 2);

                $zone->setAttribute('active_subscriptions_count', $subsCount);
                $zone->setAttribute('expected_revenue', $revenue);

                return $zone;
            });

        $stats = [
            'total' => $allZones->count(),
            'active' => $allZones->where('is_active', true)->count(),
            'total_subscribers' => (int) $allZones->sum('active_subscriptions_count'),
            'expected_revenue' => round((float) $allZones->sum('expected_revenue'), 2),
        ];

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'status' => (string) $request->input('status', ''),
        ];

        $filteredZones = $allZones->filter(function (TransportZone $zone) use ($filters) {
            if ($filters['status'] === 'active' && !$zone->is_active) {
                return false;
            }
            if ($filters['status'] === 'inactive' && $zone->is_active) {
                return false;
            }
            if ($filters['search'] !== '') {
                $q = mb_strtolower($filters['search']);
                $haystack = implode(' ', array_filter([$zone->name, $zone->code]));
                if (!str_contains(mb_strtolower($haystack), $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        $currencySymbol = 'ريال';
        if (Schema::hasTable('finance_settings')) {
            $currencySymbol = FinanceSetting::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->value('currency_symbol') ?: 'ريال';
        }

        return Inertia::render('Transport/Zones/Index', [
            'zones' => $filteredZones,
            'stats' => $stats,
            'filters' => $filters,
            'currencySymbol' => $currencySymbol,
            'branchId' => $branchId,
            'branches' => $this->getAvailableTransportBranches(),
            'canSwitchBranches' => $this->canSwitchTransportBranches(),
        ]);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveTransportBranchId($request);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('transport_zones', 'name')->where('branch_id', $branchId),
            ],
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('transport_zones', 'code')->where('branch_id', $branchId),
            ],
            'round_trip_fee' => ['required', 'numeric', 'min:0'],
            'one_way_fee' => ['required', 'numeric', 'min:0', 'lte:round_trip_fee'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'code.unique' => 'رمز المنطقة مستخدم لمنطقة أخرى في هذا الفرع.',
            'one_way_fee.lte' => 'رسوم الاتجاه الواحد يجب ألا تتجاوز رسوم الذهاب والعودة.',
        ]);

        TransportZone::create([
            ...$validated,
            'branch_id' => $branchId,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'تم إضافة منطقة النقل بنجاح.');
    }

    public function update(Request $request, TransportZone $zone)
    {
        $this->authorizeTransportBranch($zone->branch_id);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('transport_zones', 'name')->where('branch_id', $zone->branch_id)->ignore($zone->id),
            ],
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('transport_zones', 'code')->where('branch_id', $zone->branch_id)->ignore($zone->id),
            ],
            'round_trip_fee' => ['required', 'numeric', 'min:0'],
            'one_way_fee' => ['required', 'numeric', 'min:0', 'lte:round_trip_fee'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'code.unique' => 'رمز المنطقة مستخدم لمنطقة أخرى في هذا الفرع.',
            'one_way_fee.lte' => 'رسوم الاتجاه الواحد يجب ألا تتجاوز رسوم الذهاب والعودة.',
        ]);

        $feesChanged = (float) $zone->round_trip_fee !== (float) $validated['round_trip_fee']
            || (float) $zone->one_way_fee !== (float) $validated['one_way_fee'];

        $zone->update($validated);

        if (isset($validated['is_active']) && !$validated['is_active']) {
            $activeRoutesCount = $zone->activeRoutes()->withoutGlobalScope('branch_isolation')->count();
            if ($activeRoutesCount > 0) {
                return back()->with('warning', "تم إيقاف المنطقة، تنبيه: لا تزال مرتبطة بـ ({$activeRoutesCount}) مسار نشط.");
            }
        }

        if ($feesChanged) {
            $activeSubsCount = $zone->subscriptions()
                ->withoutGlobalScope('branch_isolation')
                ->where('student_transport_subscriptions.status', StudentTransportSubscription::STATUS_ACTIVE)
                ->count();

            if ($activeSubsCount > 0) {
                return back()->with('success', "تم تحديث أسعار المنطقة بنجاح. (تُطبّق الأسعار الجديدة على الاشتراكات الجديدة؛ يوجد {$activeSubsCount} اشتراك نشط حالياً بأسعاره المتفق عليها).");
            }
        }

        return back()->with('success', 'تم تحديث منطقة النقل بنجاح.');
    }

    public function destroy(TransportZone $zone)
    {
        $this->authorizeTransportBranch($zone->branch_id);

        if ($zone->routes()->withoutGlobalScope('branch_isolation')->exists()) {
            return back()->with('error', 'لا يمكن حذف المنطقة لوجود مسارات مرتبطة بها.');
        }

        $zone->delete();

        return back()->with('success', 'تم حذف منطقة النقل بنجاح.');
    }
}
