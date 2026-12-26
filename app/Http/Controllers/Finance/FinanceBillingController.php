<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\DiscountPlan;
use App\Models\Division;
use App\Models\FeePlan;
use App\Models\FeeType;
use App\Models\FinanceBillingBatch;
use App\Models\Grade;
use App\Models\InstallmentPlan;
use App\Models\Section;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentBillingService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceBillingController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly StudentBillingService $billingService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : $activeYear?->id;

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

        $divisions = Division::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'grade_id')
            ->orderBy('name')
            ->get();

        $feePlans = FeePlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'grade_id', 'is_default', 'default_installment_plan_id', 'academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $discountPlans = DiscountPlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'stacking_policy', 'is_default', 'academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $installmentPlans = InstallmentPlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'is_default', 'academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->select('id', 'name', 'code', 'billing_frequency', 'student_scope', 'is_taxable')
            ->orderBy('sort_order')
            ->get();

        $batchesBase = FinanceBillingBatch::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId));

        $batchAgg = (clone $batchesBase)
            ->selectRaw('COUNT(*) as total_batches, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_batches, COALESCE(SUM(created_count), 0) as total_created, COALESCE(SUM(updated_count), 0) as total_updated, COALESCE(SUM(CASE WHEN status != ? THEN total_amount ELSE 0 END), 0) as total_billed_amount', [
                FinanceBillingBatch::STATUS_COMPLETED,
                FinanceBillingBatch::STATUS_REVERSED,
            ])
            ->first();

        $pendingNotifyCount = (clone $batchesBase)
            ->whereNull('notified_at')
            ->where('status', '!=', FinanceBillingBatch::STATUS_REVERSED)
            ->where('created_count', '>', 0)
            ->count();

        $batchSummary = [
            'total_batches' => (int) ($batchAgg->total_batches ?? 0),
            'completed_batches' => (int) ($batchAgg->completed_batches ?? 0),
            'total_created_invoices' => (int) ($batchAgg->total_created ?? 0),
            'total_updated_invoices' => (int) ($batchAgg->total_updated ?? 0),
            'total_billed_amount' => round((float) ($batchAgg->total_billed_amount ?? 0), 2),
            'pending_notifications_count' => $pendingNotifyCount,
        ];

        $batches = (clone $batchesBase)
            ->with([
                'academicYear:id,name',
                'feePlan:id,name',
                'feeType:id,name',
                'creator:id,name',
                'reversedBy:id,name',
            ])
            ->when($request->filled('batch_status'), fn ($q) => $q->where('status', $request->batch_status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $unbilledStudents = $selectedYearId
            ? $this->billingService->getUnbilledEnrollments($branchId, $selectedYearId, [
                'section_id' => $request->input('unbilled_section_id'),
                'grade_id' => $request->input('unbilled_grade_id'),
                'division_id' => $request->input('unbilled_division_id'),
            ])->map(fn ($en) => [
                'enrollment_id' => $en->id,
                'student_id' => $en->student_id,
                'student_name' => $en->student?->user?->name ?? ('طالب #' . $en->student_id),
                'username' => $en->student?->user?->username,
                'section_id' => $en->division?->grade?->section_id,
                'section_name' => $en->division?->grade?->section?->name ?? '—',
                'grade_id' => $en->division?->grade_id,
                'grade_name' => $en->division?->grade?->name ?? '—',
                'division_id' => $en->division_id,
                'division_name' => $en->division?->name ?? '—',
                'has_transport' => (bool) ($en->student?->transport_subscription ?? false),
            ])->values()
            : collect();

        $setting = $this->settingsService->getForBranch($branchId);

        $user = auth()->user();
        $can = [
            'execute' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::MANAGE_BILLING_BATCHES)
                || $user->hasPermission(FinancePermissions::MANAGE_INVOICES)
            )),
            'reverse' => (bool) ($user?->hasPermission(FinancePermissions::REVERSE_BILLING_BATCHES)),
            'notify' => (bool) ($user?->hasPermission(FinancePermissions::NOTIFY_BILLING_BATCHES)),
        ];

        return Inertia::render('Finance/Billing/Index', [
            'batches' => $batches,
            'batchSummary' => $batchSummary,
            'unbilledStudents' => $unbilledStudents,
            'academicYears' => $academicYears,
            'sections' => $sections,
            'grades' => $grades,
            'divisions' => $divisions,
            'feePlans' => $feePlans,
            'discountPlans' => $discountPlans,
            'installmentPlans' => $installmentPlans,
            'feeTypes' => $feeTypes,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'can' => $can,
            'filters' => [
                'branch_id' => $branchId,
                'academic_year_id' => $selectedYearId,
                'unbilled_section_id' => $request->input('unbilled_section_id', ''),
                'unbilled_grade_id' => $request->input('unbilled_grade_id', ''),
                'unbilled_division_id' => $request->input('unbilled_division_id', ''),
                'batch_status' => $request->input('batch_status', ''),
                'tab' => $request->input('tab', 'wizard'),
            ],
        ]);
    }

    public function preview(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'mode' => ['required', 'in:annual,supplementary'],
            'supplementary_mode' => ['nullable', 'in:append_existing,separate_invoice'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'fee_plan_id' => ['nullable', 'exists:fee_plans,id'],
            'discount_plan_id' => ['nullable', 'exists:discount_plans,id'],
            'installment_plan_id' => ['nullable', 'exists:installment_plans,id'],
            'fee_type_id' => ['nullable', 'required_if:mode,supplementary', 'exists:fee_types,id'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'proration_percent' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'apply_sibling_discount' => ['boolean'],
            'include_carry_forward' => ['boolean'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        try {
            $data = $this->billingService->previewBulkAssessment(
                $branchId,
                (int) $validated['academic_year_id'],
                $validated
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function execute(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'mode' => ['required', 'in:annual,supplementary'],
            'supplementary_mode' => ['nullable', 'in:append_existing,separate_invoice'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'fee_plan_id' => ['nullable', 'exists:fee_plans,id'],
            'discount_plan_id' => ['nullable', 'exists:discount_plans,id'],
            'installment_plan_id' => ['nullable', 'exists:installment_plans,id'],
            'fee_type_id' => ['nullable', 'required_if:mode,supplementary', 'exists:fee_types,id'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'item_description' => ['nullable', 'string', 'max:255'],
            'issue_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'proration_percent' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'apply_sibling_discount' => ['boolean'],
            'include_carry_forward' => ['boolean'],
            'notify_parents' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'excluded_student_ids' => ['nullable', 'array'],
            'excluded_student_ids.*' => ['integer'],
        ]);

        try {
            $batch = $this->billingService->executeBillingBatch(
                $branchId,
                (int) $validated['academic_year_id'],
                $validated,
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = $batch->mode === FinanceBillingBatch::MODE_ANNUAL
            ? "تم تنفيذ دفعة الإنزال ({$batch->batch_number}): أُصدرت {$batch->created_count} فاتورة وتُخطّي {$batch->skipped_count} طالباً."
            : "تم تنفيذ دفعة البند الإضافي ({$batch->batch_number}): أُصدرت {$batch->created_count} فاتورة، حُدّثت {$batch->updated_count} فاتورة، وتُخطّي {$batch->skipped_count}.";

        return redirect()->route('finance.billing.index', [
            'branch_id' => $branchId,
            'academic_year_id' => $validated['academic_year_id'],
            'tab' => 'batches',
        ])->with('success', $msg);
    }

    public function reverse(Request $request, FinanceBillingBatch $batch)
    {
        $this->authorizeFinanceBranch((int) $batch->branch_id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $res = $this->billingService->reverseBillingBatch($batch, auth()->id(), $validated['reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $message = "اكتمل التراجع الآمن للدفعة ({$batch->batch_number}): أُلغيت {$res['cancelled_count']} فاتورة، وتُخطّيت {$res['skipped_paid_count']} فاتورة مسددة.";
        if (($res['skipped_protected_count'] ?? 0) > 0) {
            $message .= " كما تُخطّيت {$res['skipped_protected_count']} فاتورة مرتبطة بكفالات أو قيود محمية.";
        }

        return redirect()->back()->with('success', $message);
    }

    public function notify(Request $request, FinanceBillingBatch $batch)
    {
        $this->authorizeFinanceBranch((int) $batch->branch_id);

        if ($batch->status === FinanceBillingBatch::STATUS_REVERSED) {
            return redirect()->back()->with('error', 'لا يمكن إرسال إشعارات لدفعة تم التراجع عنها.');
        }

        if ((int) $batch->created_count <= 0) {
            return redirect()->back()->with('error', 'لا توجد فواتير منشأة في هذه الدفعة لإرسال إشعارات لها.');
        }

        $sent = $this->billingService->notifyBillingBatch($batch);

        return redirect()->back()->with(
            'success',
            "تم إرسال إشعارات الدفعة ({$batch->batch_number}) لعدد {$sent} فاتورة."
        );
    }

    public function unbilledCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $activeYear = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->first();

        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : $activeYear?->id;

        $students = $selectedYearId
            ? $this->billingService->getUnbilledEnrollments($branchId, $selectedYearId, [
                'section_id' => $request->input('unbilled_section_id'),
                'grade_id' => $request->input('unbilled_grade_id'),
                'division_id' => $request->input('unbilled_division_id'),
            ])
            : collect();

        return response()->streamDownload(function () use ($students) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['اسم الطالب', 'اسم المستخدم', 'المرحلة', 'الصف', 'الشعبة', 'اشتراك المواصلات']);
            foreach ($students as $en) {
                fputcsv($out, [
                    $en->student?->user?->name ?? ('طالب #' . $en->student_id),
                    $en->student?->user?->username ?? '',
                    $en->division?->grade?->section?->name ?? '—',
                    $en->division?->grade?->name ?? '—',
                    $en->division?->name ?? '—',
                    ($en->student?->transport_subscription ?? false) ? 'مشترك' : 'غير مشترك',
                ]);
            }
            fclose($out);
        }, 'unbilled_students_' . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function batchPdf(Request $request, FinanceBillingBatch $batch)
    {
        $this->authorizeFinanceBranch((int) $batch->branch_id);

        $batch->load([
            'academicYear:id,name',
            'feePlan:id,name',
            'feeType:id,name',
            'creator:id,name',
            'reversedBy:id,name',
            'invoices' => fn ($q) => $q->withoutGlobalScope('branch_isolation')
                ->with(['student.user:id,name,username', 'enrollment.division.grade:id,name'])
                ->orderBy('id'),
        ]);

        $design = ReportDesignService::getDesignConfig((int) $batch->branch_id);
        $setting = $this->settingsService->getForBranch((int) $batch->branch_id);

        return Pdf::view('pdf.finance.billing-batch', [
            'design' => $design,
            'setting' => $setting,
            'batch' => $batch,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('billing_batch_' . $batch->batch_number . '.pdf');
    }
}
