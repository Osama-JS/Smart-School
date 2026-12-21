<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\FinanceFeeAdjustmentBatch;
use App\Models\Grade;
use App\Models\Section;
use App\Services\Finance\FeeAdjustmentService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;

class FinanceFeeAdjustmentController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly FeeAdjustmentService $adjustmentService,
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

        $batchesBase = FinanceFeeAdjustmentBatch::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId));

        $agg = (clone $batchesBase)
            ->selectRaw(
                'COUNT(*) as total_batches,
                SUM(CASE WHEN direction = ? AND status != ? THEN 1 ELSE 0 END) as increase_count,
                SUM(CASE WHEN direction = ? AND status != ? THEN 1 ELSE 0 END) as decrease_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as reversed_count,
                COALESCE(SUM(CASE WHEN status != ? THEN total_delta ELSE 0 END), 0) as net_delta,
                COALESCE(SUM(CASE WHEN status != ? THEN affected_structures_count ELSE 0 END), 0) as affected_structures,
                COALESCE(SUM(CASE WHEN status != ? THEN affected_invoices_count ELSE 0 END), 0) as affected_invoices',
                [
                    FinanceFeeAdjustmentBatch::DIR_INCREASE, FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                    FinanceFeeAdjustmentBatch::DIR_DECREASE, FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                    FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                    FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                    FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                    FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                ]
            )
            ->first();

        $summary = [
            'total_batches' => (int) ($agg->total_batches ?? 0),
            'increase_count' => (int) ($agg->increase_count ?? 0),
            'decrease_count' => (int) ($agg->decrease_count ?? 0),
            'reversed_count' => (int) ($agg->reversed_count ?? 0),
            'net_delta' => round((float) ($agg->net_delta ?? 0), 2),
            'affected_structures' => (int) ($agg->affected_structures ?? 0),
            'affected_invoices' => (int) ($agg->affected_invoices ?? 0),
        ];

        $batches = (clone $batchesBase)
            ->with([
                'academicYear:id,name',
                'section:id,name',
                'grade:id,name',
                'feeType:id,name',
                'creator:id,name',
                'reversedBy:id,name',
            ])
            ->when($request->filled('direction'), fn ($q) => $q->where('direction', $request->direction))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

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

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->select('id', 'name', 'code')
            ->orderBy('sort_order')
            ->get();

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/FeeAdjustments/Index', [
            'batches' => $batches,
            'summary' => $summary,
            'academicYears' => $academicYears,
            'sections' => $sections,
            'grades' => $grades,
            'feeTypes' => $feeTypes,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'filters' => [
                'branch_id' => $branchId,
                'academic_year_id' => $selectedYearId,
                'direction' => $request->input('direction', ''),
                'status' => $request->input('status', ''),
                'tab' => $request->input('tab', 'wizard'),
            ],
        ]);
    }

    public function preview(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'direction' => ['required', 'in:increase,decrease'],
            'adjustment_type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'gt:0'],
            'rounding_step' => ['nullable', 'integer', 'in:0,100,500,1000'],
            'target_scope' => ['required', 'in:structures,invoices,both'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
            'fee_type_id' => ['nullable', 'exists:fee_types,id'],
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $this->adjustmentService->previewAdjustment(
                $branchId,
                (int) $validated['academic_year_id'],
                $validated
            ),
        ]);
    }

    public function execute(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'direction' => ['required', 'in:increase,decrease'],
            'adjustment_type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'gt:0'],
            'rounding_step' => ['nullable', 'integer', 'in:0,100,500,1000'],
            'target_scope' => ['required', 'in:structures,invoices,both'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
            'fee_type_id' => ['nullable', 'exists:fee_types,id'],
            'effective_date' => ['nullable', 'date'],
            'decision_ref' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $batch = $this->adjustmentService->executeAdjustment(
                $branchId,
                (int) $validated['academic_year_id'],
                $validated,
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $dirLabel = $batch->direction === FinanceFeeAdjustmentBatch::DIR_INCREASE ? 'رفع' : 'خفض';

        return redirect()->route('finance.fee-adjustments.index', [
            'branch_id' => $branchId,
            'academic_year_id' => $validated['academic_year_id'],
            'tab' => 'batches',
        ])->with(
            'success',
            "تم اعتماد قرار {$dirLabel} الرسوم ({$batch->batch_number}): تسعيرات/خطط متأثرة ({$batch->affected_structures_count})، فواتير متأثرة ({$batch->affected_invoices_count})."
        );
    }

    public function reverse(Request $request, FinanceFeeAdjustmentBatch $batch)
    {
        $this->authorizeFinanceBranch((int) $batch->branch_id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->adjustmentService->reverseAdjustmentBatch($batch, auth()->id(), $validated['reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "تم التراجع الآمن عن قرار التعديل ({$batch->batch_number}) واستعادة الأسعار وعكس قيود الفواتير."
        );
    }

    public function batchPdf(Request $request, FinanceFeeAdjustmentBatch $batch)
    {
        $this->authorizeFinanceBranch((int) $batch->branch_id);

        $batch->load(['academicYear:id,name', 'section:id,name', 'grade:id,name', 'feeType:id,name', 'creator:id,name', 'reversedBy:id,name', 'items']);
        $design = ReportDesignService::getDesignConfig((int) $batch->branch_id);
        $setting = $this->settingsService->getForBranch((int) $batch->branch_id);

        return Pdf::view('pdf.finance.fee-adjustment-batch', [
            'design' => $design,
            'setting' => $setting,
            'batch' => $batch,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 12, 10)
            ->download('fee_adjustment_' . $batch->batch_number . '.pdf');
    }
}
