<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\FinanceTransferVoucher;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\FinanceTransferVoucherService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;

class FinanceTransferVoucherController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly FinanceTransferVoucherService $transferService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function preview(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'transfer_type' => ['required', 'in:remaining_fees,paid_amount'],
            'source_student_id' => ['required', 'exists:students,id'],
            'source_invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'target_student_id' => ['required', 'exists:students,id'],
            'target_invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        try {
            $preview = $this->transferService->previewTransfer($branchId, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($preview);
    }

    public function storeRemainingFees(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'source_student_id' => ['required', 'exists:students,id'],
            'source_invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'target_student_id' => ['required', 'exists:students,id'],
            'target_invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'transfer_date' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $voucher = $this->transferService->createRemainingFeesTransfer($branchId, $validated, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم إصدار سند تحويل الرسوم المتبقية رقم {$voucher->voucher_number} بنجاح.");
    }

    public function storePaidAmount(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'source_student_id' => ['required', 'exists:students,id'],
            'source_invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'target_student_id' => ['required', 'exists:students,id'],
            'target_invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'transfer_date' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $voucher = $this->transferService->createPaidAmountTransfer($branchId, $validated, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم إصدار سند تحويل المبلغ المدفوع رقم {$voucher->voucher_number} بنجاح (بدون أثر على الصندوق).");
    }

    public function reverse(Request $request, FinanceTransferVoucher $transfer)
    {
        $this->authorizeFinanceBranch((int) $transfer->branch_id);

        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->transferService->reverseTransfer($transfer, auth()->id(), $validated['reversal_reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم عكس سند التحويل رقم {$transfer->voucher_number} وإعادة الأرصدة كما كانت.");
    }

    public function pdf(FinanceTransferVoucher $transfer)
    {
        $this->authorizeFinanceBranch((int) $transfer->branch_id);

        $transfer->load([
            'sourceStudent.user:id,name,username',
            'targetStudent.user:id,name,username',
            'sourceInvoice:id,invoice_number',
            'targetInvoice:id,invoice_number',
            'creator:id,name',
            'reviewedBy:id,name',
            'reversedBy:id,name',
        ]);

        $design = ReportDesignService::getDesignConfig((int) $transfer->branch_id);
        $setting = $this->settingsService->getForBranch((int) $transfer->branch_id);

        return Pdf::view('pdf.finance.transfer-voucher', [
            'transfer' => $transfer,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download("transfer_voucher_{$transfer->voucher_number}.pdf");
    }
}
