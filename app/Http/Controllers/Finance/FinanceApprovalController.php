<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\BankTransferSubmission;
use App\Models\StudentDiscount;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentBillingService;
use App\Services\Finance\StudentPaymentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;

class FinanceApprovalController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly StudentPaymentService $paymentService,
        private readonly StudentBillingService $billingService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $transfers = BankTransferSubmission::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'parentUser:id,name,phone',
                'invoice:id,invoice_number,remaining_balance',
                'reviewedBy:id,name',
                'payment:id,receipt_number',
            ])
            ->where('branch_id', $branchId)
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->take(100)
            ->get();

        $discounts = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'invoice:id,invoice_number,subtotal,net_total',
                'discountRule:id,name',
                'requestedBy:id,name',
                'approvedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->take(100)
            ->get();

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Approvals/Index', [
            'transfers' => $transfers,
            'discounts' => $discounts,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'filters' => [
                'branch_id' => $branchId,
            ],
        ]);
    }

    public function approveTransfer(Request $request, BankTransferSubmission $submission)
    {
        $this->authorizeFinanceBranch((int) $submission->branch_id);

        try {
            $payment = $this->paymentService->approveBankTransfer(
                $submission,
                auth()->id(),
                $request->input('review_notes')
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم اعتماد التحويل البنكي وإصدار سند القبض رقم {$payment->receipt_number} بنجاح.");
    }

    public function rejectTransfer(Request $request, BankTransferSubmission $submission)
    {
        $this->authorizeFinanceBranch((int) $submission->branch_id);

        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->paymentService->rejectBankTransfer($submission, auth()->id(), $validated['review_notes']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم رفض إيصال التحويل البنكي وتسجيل السبب.');
    }

    public function approveDiscount(StudentDiscount $discount)
    {
        $this->authorizeFinanceBranch((int) $discount->branch_id);

        try {
            $this->billingService->approveDiscount($discount, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم اعتماد الخصم وإعادة احتساب الفاتورة والأقساط بنجاح.');
    }

    public function rejectDiscount(Request $request, StudentDiscount $discount)
    {
        $this->authorizeFinanceBranch((int) $discount->branch_id);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->billingService->rejectDiscount($discount, auth()->id(), $validated['rejection_reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم رفض طلب الخصم وتسجيل السبب.');
    }
}
