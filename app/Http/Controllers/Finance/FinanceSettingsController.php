<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\DiscountPlan;
use App\Models\DiscountRule;
use App\Models\FeePlan;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\InstallmentPlan;
use App\Models\Section;
use App\Services\Finance\DiscountPolicyService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentBillingService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class FinanceSettingsController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(private readonly FinanceSettingsService $settingsService)
    {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $setting = $this->settingsService->getForBranch($branchId);

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $feeStructures = FeeStructure::withoutGlobalScope('branch_isolation')
            ->with(['feeType:id,name,code', 'academicYear:id,name', 'section:id,name', 'grade:id,name'])
            ->where('branch_id', $branchId)
            ->orderByDesc('academic_year_id')
            ->orderBy('id')
            ->get();

        $installmentPlans = InstallmentPlan::withoutGlobalScope('branch_isolation')
            ->with(['items', 'academicYear:id,name'])
            ->where('branch_id', $branchId)
            ->orderByDesc('academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $discountRules = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $policyService = app(DiscountPolicyService::class);
        $discountPlans = DiscountPlan::withoutGlobalScope('branch_isolation')
            ->with(['academicYear:id,name', 'section:id,name', 'grade:id,name', 'planRules.discountRule:id,name,code,type,value,rule_kind,is_stackable,auto_apply,priority'])
            ->where('branch_id', $branchId)
            ->orderByDesc('academic_year_id')
            ->orderByDesc('is_default')
            ->get()
            ->map(function (DiscountPlan $plan) use ($policyService) {
                $arr = $plan->toArray();
                $arr['budget_usage'] = $policyService->getPlanBudgetUsage($plan);
                return $arr;
            })
            ->values();

        $feePlans = FeePlan::withoutGlobalScope('branch_isolation')
            ->with(['items.feeType:id,name,code,student_scope,is_discountable', 'academicYear:id,name', 'section:id,name', 'grade:id,name', 'defaultInstallmentPlan:id,name'])
            ->where('branch_id', $branchId)
            ->orderByDesc('academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $sections = Section::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $grades = Grade::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'section_id')
            ->orderBy('name')
            ->get();

        $user = auth()->user();
        $canManageAll = (bool) ($user?->hasPermission(FinancePermissions::MANAGE_SETTINGS));
        $can = [
            'update_general' => $canManageAll || (bool) ($user?->hasPermission(FinancePermissions::UPDATE_GENERAL_SETTINGS)),
            'manage_fee_types' => $canManageAll || (bool) ($user?->hasPermission(FinancePermissions::MANAGE_FEE_TYPES_AND_STRUCTURES)),
            'manage_plans' => $canManageAll || (bool) ($user?->hasPermission(FinancePermissions::MANAGE_FEE_AND_INSTALLMENT_PLANS)),
            'manage_discounts' => $canManageAll || (bool) ($user?->hasPermission(FinancePermissions::MANAGE_DISCOUNT_RULES_AND_PLANS)),
            'clone_year' => $canManageAll || (bool) ($user?->hasPermission(FinancePermissions::CLONE_ACADEMIC_YEAR_SETTINGS)),
        ];

        return Inertia::render('Finance/Settings/Index', [
            'setting' => $setting,
            'feeTypes' => $feeTypes,
            'feeStructures' => $feeStructures,
            'installmentPlans' => $installmentPlans,
            'discountRules' => $discountRules,
            'discountPlans' => $discountPlans,
            'feePlans' => $feePlans,
            'academicYears' => $academicYears,
            'sections' => $sections,
            'grades' => $grades,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'can' => $can,
            'filters' => [
                'branch_id' => $branchId,
                'tab' => $request->input('tab', 'general'),
            ],
        ]);
    }

    public function updateSettings(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'currency_code' => ['required', 'string', 'max:10'],
            'currency_symbol' => ['required', 'string', 'max:20'],
            'currency_subunit' => ['required', 'string', 'max:20'],
            'vat_enabled' => ['boolean'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_registration_number' => ['nullable', 'string', 'max:60'],
            'invoice_prefix' => ['required', 'string', 'max:20'],
            'receipt_prefix' => ['required', 'string', 'max:20'],
            'refund_prefix' => ['required', 'string', 'max:20'],
            'numbering_reset_yearly' => ['boolean'],
            'accounting_lock_date' => ['nullable', 'date'],
            'allow_backdated_payments' => ['boolean'],
            'voucher_posting_mode' => ['required', 'in:auto_post,draft_then_post,threshold_post'],
            'posting_approval_threshold' => ['required', 'numeric', 'min:0'],
            'require_daily_cashbox_closing' => ['boolean'],
            'auto_block_enabled' => ['boolean'],
            'auto_block_overdue_days' => ['required', 'integer', 'min:0', 'max:365'],
            'auto_block_min_amount' => ['required', 'numeric', 'min:0'],
            'reminder_days_before' => ['nullable', 'array'],
            'reminder_days_before.*' => ['integer', 'min:0', 'max:90'],
            'bank_accounts' => ['nullable', 'array'],
            'bank_accounts.*.bank_name' => ['required_with:bank_accounts', 'string', 'max:120'],
            'bank_accounts.*.account_name' => ['nullable', 'string', 'max:150'],
            'bank_accounts.*.account_number' => ['nullable', 'string', 'max:100'],
            'bank_accounts.*.iban' => ['nullable', 'string', 'max:100'],
            'bank_accounts.*.is_active' => ['nullable', 'boolean'],
            'invoice_footer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (isset($validated['bank_accounts']) && is_array($validated['bank_accounts'])) {
            $cleanedBanks = [];
            foreach ($validated['bank_accounts'] as $bank) {
                $bankName = trim((string) ($bank['bank_name'] ?? ''));
                if ($bankName === '') {
                    continue;
                }
                $cleanedBanks[] = [
                    'bank_name' => $bankName,
                    'account_name' => trim((string) ($bank['account_name'] ?? '')),
                    'account_number' => trim((string) ($bank['account_number'] ?? '')),
                    'iban' => trim((string) ($bank['iban'] ?? '')),
                    'is_active' => array_key_exists('is_active', $bank) ? (bool) $bank['is_active'] : true,
                ];
            }
            $validated['bank_accounts'] = array_values($cleanedBanks);
        }

        $this->settingsService->updateForBranch($branchId, $validated);

        return redirect()->back()->with('success', 'تم تحديث الإعدادات المالية وسياسة الترحيل بنجاح.');
    }

    public function cloneYear(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'source_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'target_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId), 'different:source_year_id'],
            'percent_adjustment' => ['nullable', 'numeric', 'min:-90', 'max:500'],
        ]);

        try {
            $result = $this->settingsService->cloneYearSetup(
                $branchId,
                (int) $validated['source_year_id'],
                (int) $validated['target_year_id'],
                (float) ($validated['percent_adjustment'] ?? 0)
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "تم النسخ بنجاح: {$result['structures_cloned']} تسعيرة رسوم و{$result['plans_cloned']} خطة تقسيط."
        );
    }

    // ── Fee Types ────────────────────────────────────────────────────────────

    public function storeFeeType(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('fee_types', 'code')->where('branch_id', $branchId)],
            'category' => ['required', 'string', 'in:tuition,registration,books,transport,uniform,activity,other'],
            'billing_frequency' => ['nullable', 'in:annual,semester,monthly,one_time'],
            'student_scope' => ['nullable', 'in:all,new_only,returning_only,transport_only'],
            'is_taxable' => ['boolean'],
            'is_mandatory' => ['boolean'],
            'is_discountable' => ['boolean'],
            'is_refundable' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        FeeType::withoutGlobalScope('branch_isolation')->create(array_merge($validated, [
            'branch_id' => $branchId,
            'code' => strtoupper(trim($validated['code'])),
            'billing_frequency' => $validated['billing_frequency'] ?? FeeType::FREQ_ANNUAL,
            'student_scope' => $validated['student_scope'] ?? FeeType::SCOPE_ALL,
            'is_discountable' => (bool) ($validated['is_discountable'] ?? true),
            'is_refundable' => (bool) ($validated['is_refundable'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]));

        return redirect()->back()->with('success', 'تمت إضافة نوع الرسم بنجاح.');
    }

    public function updateFeeType(Request $request, FeeType $feeType)
    {
        $this->authorizeFinanceBranch((int) $feeType->branch_id);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('fee_types', 'code')
                    ->where('branch_id', (int) $feeType->branch_id)
                    ->ignore($feeType->id),
            ],
            'category' => ['required', 'string', 'in:tuition,registration,books,transport,uniform,activity,other'],
            'billing_frequency' => ['nullable', 'in:annual,semester,monthly,one_time'],
            'student_scope' => ['nullable', 'in:all,new_only,returning_only,transport_only'],
            'is_taxable' => ['boolean'],
            'is_mandatory' => ['boolean'],
            'is_discountable' => ['boolean'],
            'is_refundable' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $feeType->update(array_merge($validated, [
            'code' => strtoupper(trim($validated['code'])),
            'billing_frequency' => $validated['billing_frequency'] ?? $feeType->billing_frequency ?? FeeType::FREQ_ANNUAL,
            'student_scope' => $validated['student_scope'] ?? $feeType->student_scope ?? FeeType::SCOPE_ALL,
            'is_discountable' => (bool) ($validated['is_discountable'] ?? $feeType->is_discountable),
            'is_refundable' => (bool) ($validated['is_refundable'] ?? $feeType->is_refundable),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]));

        return redirect()->back()->with('success', 'تم تحديث نوع الرسم بنجاح.');
    }

    public function destroyFeeType(FeeType $feeType)
    {
        $this->authorizeFinanceBranch((int) $feeType->branch_id);

        if ($feeType->feeStructures()->exists() || $feeType->invoiceItems()->exists() || $feeType->feePlanItems()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف نوع رسم مرتبط بتسعيرة أو خطة رسوم أو فواتير. يمكنك تعطيله بدلاً من الحذف.');
        }

        $feeType->delete();

        return redirect()->back()->with('success', 'تم حذف نوع الرسم بنجاح.');
    }

    // ── Fee Structures ───────────────────────────────────────────────────────

    public function storeFeeStructure(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'amount' => ['required', 'numeric', 'min:0'],
            'tax_rate_override' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'applies_only_to_transport_subscribers' => ['boolean'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        FeeStructure::withoutGlobalScope('branch_isolation')->create(array_merge($validated, [
            'branch_id' => $branchId,
        ]));

        return redirect()->back()->with('success', 'تمت إضافة تسعيرة الرسوم بنجاح.');
    }

    public function updateFeeStructure(Request $request, FeeStructure $feeStructure)
    {
        $this->authorizeFinanceBranch((int) $feeStructure->branch_id);
        $branchId = (int) $feeStructure->branch_id;

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'amount' => ['required', 'numeric', 'min:0'],
            'tax_rate_override' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'applies_only_to_transport_subscribers' => ['boolean'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $feeStructure->update($validated);

        return redirect()->back()->with('success', 'تم تحديث تسعيرة الرسوم بنجاح.');
    }

    public function destroyFeeStructure(FeeStructure $feeStructure)
    {
        $this->authorizeFinanceBranch((int) $feeStructure->branch_id);

        if ($feeStructure->invoiceItems()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف تسعيرة مرتبطة بفواتير مصدرة. يمكنك تعطيلها بدلاً من ذلك.');
        }

        $feeStructure->delete();

        return redirect()->back()->with('success', 'تم حذف تسعيرة الرسوم بنجاح.');
    }

    // ── Installment Plans ────────────────────────────────────────────────────

    public function storeInstallmentPlan(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string', 'max:150'],
            'items.*.percentage' => ['required', 'numeric', 'gt:0', 'max:100'],
            'items.*.due_date' => ['nullable', 'date'],
            'items.*.due_day_offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $sumPct = round(array_sum(array_map(fn ($i) => (float) $i['percentage'], $validated['items'])), 2);
        if (abs($sumPct - 100.0) > 0.01) {
            return redirect()->back()->withErrors(['items' => 'يجب أن يكون مجموع نسب الأقساط يساوي 100% بالضبط (الحالي: ' . $sumPct . '%).']);
        }

        DB::transaction(function () use ($branchId, $validated) {
            if (!empty($validated['is_default'])) {
                InstallmentPlan::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $validated['academic_year_id'])
                    ->update(['is_default' => false]);
            }

            $plan = InstallmentPlan::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'academic_year_id' => $validated['academic_year_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            foreach (array_values($validated['items']) as $idx => $item) {
                $plan->items()->create([
                    'installment_number' => $idx + 1,
                    'title' => $item['title'],
                    'percentage' => round((float) $item['percentage'], 2),
                    'due_date' => $item['due_date'] ?? null,
                    'due_day_offset' => $item['due_day_offset'] ?? null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم إنشاء خطة التقسيط بنجاح.');
    }

    public function updateInstallmentPlan(Request $request, InstallmentPlan $installmentPlan)
    {
        $this->authorizeFinanceBranch((int) $installmentPlan->branch_id);
        $branchId = (int) $installmentPlan->branch_id;

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string', 'max:150'],
            'items.*.percentage' => ['required', 'numeric', 'gt:0', 'max:100'],
            'items.*.due_date' => ['nullable', 'date'],
            'items.*.due_day_offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $sumPct = round(array_sum(array_map(fn ($i) => (float) $i['percentage'], $validated['items'])), 2);
        if (abs($sumPct - 100.0) > 0.01) {
            return redirect()->back()->withErrors(['items' => 'يجب أن يكون مجموع نسب الأقساط يساوي 100% بالضبط (الحالي: ' . $sumPct . '%).']);
        }

        DB::transaction(function () use ($installmentPlan, $validated) {
            if (!empty($validated['is_default'])) {
                InstallmentPlan::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $installmentPlan->branch_id)
                    ->where('academic_year_id', $validated['academic_year_id'])
                    ->where('id', '!=', $installmentPlan->id)
                    ->update(['is_default' => false]);
            }

            $installmentPlan->update([
                'academic_year_id' => $validated['academic_year_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            $installmentPlan->items()->delete();
            foreach (array_values($validated['items']) as $idx => $item) {
                $installmentPlan->items()->create([
                    'installment_number' => $idx + 1,
                    'title' => $item['title'],
                    'percentage' => round((float) $item['percentage'], 2),
                    'due_date' => $item['due_date'] ?? null,
                    'due_day_offset' => $item['due_day_offset'] ?? null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم تحديث خطة التقسيط بنجاح.');
    }

    public function destroyInstallmentPlan(InstallmentPlan $installmentPlan)
    {
        $this->authorizeFinanceBranch((int) $installmentPlan->branch_id);

        if ($installmentPlan->invoices()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف خطة تقسيط مستخدمة في فواتير. يمكنك تعطيلها بدلاً من الحذف.');
        }

        $installmentPlan->delete();

        return redirect()->back()->with('success', 'تم حذف خطة التقسيط بنجاح.');
    }

    // ── Discount Rules ───────────────────────────────────────────────────────

    public function storeDiscountRule(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'gt:0'],
            'rule_kind' => ['required', 'in:manual,sibling,staff_child,merit,early_payment'],
            'sibling_min_count' => ['nullable', 'integer', 'min:2', 'max:20'],
            'sibling_tiers' => ['nullable', 'array'],
            'sibling_tiers.*.rank' => ['required_with:sibling_tiers', 'integer', 'min:2', 'max:20'],
            'sibling_tiers.*.value' => ['required_with:sibling_tiers', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'applicable_fee_type_ids' => ['nullable', 'array'],
            'applicable_fee_type_ids.*' => ['integer', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'requires_approval' => ['boolean'],
            'is_stackable' => ['boolean'],
            'auto_apply' => ['boolean'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['type'] === 'percentage' && (float) $validated['value'] > 100) {
            return redirect()->back()->withErrors(['value' => 'لا يمكن أن تتجاوز نسبة الخصم 100%.']);
        }

        DiscountRule::withoutGlobalScope('branch_isolation')->create(array_merge($validated, [
            'branch_id' => $branchId,
            'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'applicable_fee_type_ids' => !empty($validated['applicable_fee_type_ids']) ? array_values(array_map('intval', $validated['applicable_fee_type_ids'])) : null,
            'sibling_tiers' => !empty($validated['sibling_tiers']) ? array_values($validated['sibling_tiers']) : null,
            'priority' => (int) ($validated['priority'] ?? 10),
        ]));

        return redirect()->back()->with('success', 'تمت إضافة قاعدة الخصم بنجاح.');
    }

    public function updateDiscountRule(Request $request, DiscountRule $discountRule)
    {
        $this->authorizeFinanceBranch((int) $discountRule->branch_id);
        $branchId = (int) $discountRule->branch_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'gt:0'],
            'rule_kind' => ['required', 'in:manual,sibling,staff_child,merit,early_payment'],
            'sibling_min_count' => ['nullable', 'integer', 'min:2', 'max:20'],
            'sibling_tiers' => ['nullable', 'array'],
            'sibling_tiers.*.rank' => ['required_with:sibling_tiers', 'integer', 'min:2', 'max:20'],
            'sibling_tiers.*.value' => ['required_with:sibling_tiers', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'applicable_fee_type_ids' => ['nullable', 'array'],
            'applicable_fee_type_ids.*' => ['integer', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'requires_approval' => ['boolean'],
            'is_stackable' => ['boolean'],
            'auto_apply' => ['boolean'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['type'] === 'percentage' && (float) $validated['value'] > 100) {
            return redirect()->back()->withErrors(['value' => 'لا يمكن أن تتجاوز نسبة الخصم 100%.']);
        }

        $discountRule->update(array_merge($validated, [
            'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'applicable_fee_type_ids' => !empty($validated['applicable_fee_type_ids']) ? array_values(array_map('intval', $validated['applicable_fee_type_ids'])) : null,
            'sibling_tiers' => !empty($validated['sibling_tiers']) ? array_values($validated['sibling_tiers']) : null,
            'priority' => (int) ($validated['priority'] ?? $discountRule->priority ?? 10),
        ]));

        return redirect()->back()->with('success', 'تم تحديث قاعدة الخصم بنجاح.');
    }

    public function destroyDiscountRule(DiscountRule $discountRule)
    {
        $this->authorizeFinanceBranch((int) $discountRule->branch_id);

        if ($discountRule->studentDiscounts()->exists() || $discountRule->discountPlanRules()->exists()) {
            return redirect()->back()->with('error', 'لا يمكن حذف قاعدة خصم مستخدمة في فواتير أو مرتبطة بخطة تخفيضات. يمكنك تعطيلها بدلاً من ذلك.');
        }

        $discountRule->delete();

        return redirect()->back()->with('success', 'تم حذف قاعدة الخصم بنجاح.');
    }

    // ── Pricing Matrix & Fee Plans ───────────────────────────────────────────

    public function saveMatrix(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'cells' => ['required', 'array', 'min:1'],
            'cells.*.grade_id' => ['required', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'cells.*.fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'cells.*.amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = $this->settingsService->savePricingMatrix(
            $branchId,
            (int) $validated['academic_year_id'],
            $validated['cells']
        );

        return redirect()->back()->with(
            'success',
            "تم حفظ مصفوفة تسعيرة الصفوف بنجاح (تحديث/إضافة: {$result['saved']}، إزالة: {$result['removed']})."
        );
    }

    public function storeFeePlan(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'default_installment_plan_id' => ['nullable', Rule::exists('installment_plans', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'items.*.amount' => ['required', 'numeric', 'gt:0'],
            'items.*.tax_rate_override' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.is_optional' => ['boolean'],
        ]);

        DB::transaction(function () use ($branchId, $validated) {
            $plan = FeePlan::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'academic_year_id' => $validated['academic_year_id'],
                'section_id' => $validated['section_id'] ?? null,
                'grade_id' => $validated['grade_id'] ?? null,
                'default_installment_plan_id' => $validated['default_installment_plan_id'] ?? null,
                'name' => $validated['name'],
                'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
                'description' => $validated['description'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            foreach ($validated['items'] as $item) {
                $plan->items()->create([
                    'fee_type_id' => $item['fee_type_id'],
                    'amount' => round((float) $item['amount'], 2),
                    'tax_rate_override' => $item['tax_rate_override'] ?? null,
                    'is_optional' => (bool) ($item['is_optional'] ?? false),
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم إنشاء خطة الرسوم الدراسية بنجاح.');
    }

    public function updateFeePlan(Request $request, FeePlan $feePlan)
    {
        $this->authorizeFinanceBranch((int) $feePlan->branch_id);
        $branchId = (int) $feePlan->branch_id;

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'default_installment_plan_id' => ['nullable', Rule::exists('installment_plans', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('branch_id', $branchId)],
            'items.*.amount' => ['required', 'numeric', 'gt:0'],
            'items.*.tax_rate_override' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.is_optional' => ['boolean'],
        ]);

        DB::transaction(function () use ($feePlan, $validated) {
            $feePlan->update([
                'academic_year_id' => $validated['academic_year_id'],
                'section_id' => $validated['section_id'] ?? null,
                'grade_id' => $validated['grade_id'] ?? null,
                'default_installment_plan_id' => $validated['default_installment_plan_id'] ?? null,
                'name' => $validated['name'],
                'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
                'description' => $validated['description'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            $feePlan->items()->delete();
            foreach ($validated['items'] as $item) {
                $feePlan->items()->create([
                    'fee_type_id' => $item['fee_type_id'],
                    'amount' => round((float) $item['amount'], 2),
                    'tax_rate_override' => $item['tax_rate_override'] ?? null,
                    'is_optional' => (bool) ($item['is_optional'] ?? false),
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم تحديث خطة الرسوم الدراسية بنجاح.');
    }

    public function destroyFeePlan(FeePlan $feePlan)
    {
        $this->authorizeFinanceBranch((int) $feePlan->branch_id);
        $feePlan->delete();

        return redirect()->back()->with('success', 'تم حذف خطة الرسوم الدراسية بنجاح.');
    }

    public function simulatePlan(Request $request, StudentBillingService $billingService)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'fee_plan_id' => ['nullable', Rule::exists('fee_plans', 'id')->where('branch_id', $branchId)],
            'installment_plan_id' => ['nullable', Rule::exists('installment_plans', 'id')->where('branch_id', $branchId)],
            'is_new_student' => ['boolean'],
            'has_transport' => ['boolean'],
            'has_siblings' => ['boolean'],
            'is_tax_exempt' => ['boolean'],
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $billingService->simulateFeePlan($branchId, (int) $validated['academic_year_id'], $validated),
        ]);
    }

    public function feePlanGuidePdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderByDesc('start_date')
            ->get();

        $selectedYear = $request->filled('academic_year_id')
            ? $academicYears->firstWhere('id', (int) $request->academic_year_id)
            : ($academicYears->firstWhere('is_active', true) ?? $academicYears->first());

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $grades = Grade::withoutGlobalScope('branch_isolation')
            ->with('section:id,name')
            ->where('branch_id', $branchId)
            ->orderBy('section_id')
            ->orderBy('id')
            ->get();

        $structures = FeeStructure::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYear, fn ($q) => $q->where('academic_year_id', $selectedYear->id))
            ->where('is_active', true)
            ->get();

        $matrix = [];
        foreach ($structures as $st) {
            if ($st->grade_id) {
                $matrix[$st->grade_id][$st->fee_type_id] = (float) $st->amount;
            }
        }

        $installmentPlans = InstallmentPlan::withoutGlobalScope('branch_isolation')
            ->with('items')
            ->where('branch_id', $branchId)
            ->when($selectedYear, fn ($q) => $q->where('academic_year_id', $selectedYear->id))
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->get();

        $discountRules = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.fee-plan-guide', [
            'design' => $design,
            'setting' => $setting,
            'year' => $selectedYear,
            'feeTypes' => $feeTypes,
            'grades' => $grades,
            'matrix' => $matrix,
            'installmentPlans' => $installmentPlans,
            'discountRules' => $discountRules,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('fee_plan_guide_' . ($selectedYear?->name ?? 'current') . '.pdf');
    }

    // ── Discount Plans & Policies ────────────────────────────────────────────

    public function storeDiscountPlan(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'stacking_policy' => ['required', 'in:highest_only,additive,compounded'],
            'max_total_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'max_total_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'budget_cap' => ['nullable', 'numeric', 'min:0'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'rules' => ['nullable', 'array'],
            'rules.*.discount_rule_id' => ['required_with:rules', Rule::exists('discount_rules', 'id')->where('branch_id', $branchId)],
            'rules.*.override_value' => ['nullable', 'numeric', 'min:0'],
            'rules.*.override_max_amount' => ['nullable', 'numeric', 'min:0'],
            'rules.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($branchId, $validated) {
            if (!empty($validated['is_default'])) {
                DiscountPlan::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $validated['academic_year_id'])
                    ->whereNull('grade_id')
                    ->whereNull('section_id')
                    ->update(['is_default' => false]);
            }

            $plan = DiscountPlan::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'academic_year_id' => $validated['academic_year_id'],
                'section_id' => $validated['section_id'] ?? null,
                'grade_id' => $validated['grade_id'] ?? null,
                'name' => $validated['name'],
                'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
                'stacking_policy' => $validated['stacking_policy'],
                'max_total_discount_percent' => $validated['max_total_discount_percent'] ?? null,
                'max_total_discount_amount' => $validated['max_total_discount_amount'] ?? null,
                'budget_cap' => $validated['budget_cap'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'description' => $validated['description'] ?? null,
            ]);

            foreach (array_values($validated['rules'] ?? []) as $idx => $r) {
                $plan->planRules()->create([
                    'discount_rule_id' => $r['discount_rule_id'],
                    'override_value' => $r['override_value'] ?? null,
                    'override_max_amount' => $r['override_max_amount'] ?? null,
                    'sort_order' => (int) ($r['sort_order'] ?? $idx),
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم إنشاء خطة التخفيضات بنجاح.');
    }

    public function updateDiscountPlan(Request $request, DiscountPlan $discountPlan)
    {
        $this->authorizeFinanceBranch((int) $discountPlan->branch_id);
        $branchId = (int) $discountPlan->branch_id;

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'stacking_policy' => ['required', 'in:highest_only,additive,compounded'],
            'max_total_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'max_total_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'budget_cap' => ['nullable', 'numeric', 'min:0'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'rules' => ['nullable', 'array'],
            'rules.*.discount_rule_id' => ['required_with:rules', Rule::exists('discount_rules', 'id')->where('branch_id', $branchId)],
            'rules.*.override_value' => ['nullable', 'numeric', 'min:0'],
            'rules.*.override_max_amount' => ['nullable', 'numeric', 'min:0'],
            'rules.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($discountPlan, $validated) {
            if (!empty($validated['is_default'])) {
                DiscountPlan::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $discountPlan->branch_id)
                    ->where('academic_year_id', $validated['academic_year_id'])
                    ->where('id', '!=', $discountPlan->id)
                    ->whereNull('grade_id')
                    ->whereNull('section_id')
                    ->update(['is_default' => false]);
            }

            $discountPlan->update([
                'academic_year_id' => $validated['academic_year_id'],
                'section_id' => $validated['section_id'] ?? null,
                'grade_id' => $validated['grade_id'] ?? null,
                'name' => $validated['name'],
                'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
                'stacking_policy' => $validated['stacking_policy'],
                'max_total_discount_percent' => $validated['max_total_discount_percent'] ?? null,
                'max_total_discount_amount' => $validated['max_total_discount_amount'] ?? null,
                'budget_cap' => $validated['budget_cap'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'description' => $validated['description'] ?? null,
            ]);

            $discountPlan->planRules()->delete();
            foreach (array_values($validated['rules'] ?? []) as $idx => $r) {
                $discountPlan->planRules()->create([
                    'discount_rule_id' => $r['discount_rule_id'],
                    'override_value' => $r['override_value'] ?? null,
                    'override_max_amount' => $r['override_max_amount'] ?? null,
                    'sort_order' => (int) ($r['sort_order'] ?? $idx),
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم تحديث خطة التخفيضات بنجاح.');
    }

    public function destroyDiscountPlan(DiscountPlan $discountPlan)
    {
        $this->authorizeFinanceBranch((int) $discountPlan->branch_id);
        $discountPlan->delete();

        return redirect()->back()->with('success', 'تم حذف خطة التخفيضات بنجاح.');
    }

    public function simulateDiscountPlan(Request $request, DiscountPolicyService $policyService)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'discount_plan_id' => ['nullable', Rule::exists('discount_plans', 'id')->where('branch_id', $branchId)],
            'tuition_amount' => ['required', 'numeric', 'min:0'],
            'sibling_rank' => ['nullable', 'integer', 'min:1', 'max:10'],
            'selected_rule_ids' => ['nullable', 'array'],
            'selected_rule_ids.*' => ['integer', Rule::exists('discount_rules', 'id')->where('branch_id', $branchId)],
            'as_of_date' => ['nullable', 'date'],
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $policyService->simulateDiscountPolicy($branchId, (int) $validated['academic_year_id'], $validated),
        ]);
    }

    public function discountPolicyPdf(Request $request, DiscountPolicyService $policyService)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderByDesc('start_date')
            ->get();

        $selectedYear = $request->filled('academic_year_id')
            ? $academicYears->firstWhere('id', (int) $request->academic_year_id)
            : ($academicYears->firstWhere('is_active', true) ?? $academicYears->first());

        $discountPlans = DiscountPlan::withoutGlobalScope('branch_isolation')
            ->with(['section:id,name', 'grade:id,name', 'planRules.discountRule'])
            ->where('branch_id', $branchId)
            ->when($selectedYear, fn ($q) => $q->where('academic_year_id', $selectedYear->id))
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->get();

        $budgetUsages = [];
        foreach ($discountPlans as $plan) {
            $budgetUsages[$plan->id] = $policyService->getPlanBudgetUsage($plan);
        }

        $discountRules = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('priority')
            ->get();

        $feeTypesMap = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->pluck('name', 'id')
            ->all();

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discount-policy', [
            'design' => $design,
            'setting' => $setting,
            'year' => $selectedYear,
            'discountPlans' => $discountPlans,
            'budgetUsages' => $budgetUsages,
            'discountRules' => $discountRules,
            'feeTypesMap' => $feeTypesMap,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discount_policy_' . ($selectedYear?->name ?? 'current') . '.pdf');
    }
}
