<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\FinanceVoucherReviewLog;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\VoucherReviewService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;

class FinanceVoucherReviewController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly VoucherReviewService $reviewService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function markReviewed(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'voucher_type' => ['required', 'in:student_payment,transfer_voucher'],
            'voucher_id' => ['required', 'integer'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->reviewService->markReviewed(
                $branchId,
                $validated['voucher_type'],
                (int) $validated['voucher_id'],
                auth()->id(),
                $validated['review_notes'] ?? null,
                $request->ip()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم اعتماد مراجعة السند وقفله تدقيقياً بنجاح.');
    }

    public function flag(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'voucher_type' => ['required', 'in:student_payment,transfer_voucher'],
            'voucher_id' => ['required', 'integer'],
            'review_notes' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->reviewService->flagVoucher(
                $branchId,
                $validated['voucher_type'],
                (int) $validated['voucher_id'],
                auth()->id(),
                $validated['review_notes'],
                $request->ip()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم تعليم السند بملاحظة تدقيقية بنجاح.');
    }

    public function bulkReview(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.voucher_type' => ['required', 'in:student_payment,transfer_voucher'],
            'items.*.voucher_id' => ['required', 'integer'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $res = $this->reviewService->bulkMarkReviewed(
            $branchId,
            $validated['items'],
            auth()->id(),
            $validated['review_notes'] ?? null,
            $request->ip()
        );

        return redirect()->back()->with('success', "تم اعتماد مراجعة {$res['count']} سند بنجاح (تم تخطي {$res['skipped']}).");
    }

    public function release(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'voucher_type' => ['required', 'in:student_payment,transfer_voucher'],
            'voucher_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->reviewService->releaseReview(
                $branchId,
                $validated['voucher_type'],
                (int) $validated['voucher_id'],
                auth()->id(),
                $validated['reason'],
                $request->ip()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم تحرير مراجعة السند وفك قفله التدقيقي بنجاح.');
    }

    public function bulkRelease(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.voucher_type' => ['required', 'in:student_payment,transfer_voucher'],
            'items.*.voucher_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $res = $this->reviewService->bulkReleaseReviews(
                $branchId,
                $validated['items'],
                auth()->id(),
                $validated['reason'],
                $request->ip()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم تحرير مراجعة {$res['count']} سند بنجاح (تم تخطي {$res['skipped']}).");
    }

    public function auditPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $inspect = $this->reviewService->getInspectData($branchId, $request->only([
            'review_voucher_type',
            'review_status',
            'anomaly_only',
            'review_search',
            'review_from_date',
            'review_to_date',
        ]));

        $logs = FinanceVoucherReviewLog::withoutGlobalScope('branch_isolation')
            ->with('performedBy:id,name')
            ->where('branch_id', $branchId)
            ->orderByDesc('id')
            ->take(100)
            ->get();

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.voucher-review-audit', [
            'summary' => $inspect['summary'],
            'logs' => $logs,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('voucher_review_audit_' . now()->format('Ymd') . '.pdf');
    }
}
