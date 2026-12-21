<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\FinancePostingBatch;
use App\Models\Student;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentPaymentService;
use App\Services\Finance\VoucherPostingService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;

class StudentPaymentController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly StudentPaymentService $paymentService,
        private readonly VoucherPostingService $postingService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'parentUser:id,name',
                'receivedBy:id,name',
                'postedBy:id,name',
                'postingBatch:id,batch_number',
                'voidedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($request->filled('from_date'), fn ($q) => $q->whereDate('payment_date', '>=', $request->from_date))
            ->when($request->filled('to_date'), fn ($q) => $q->whereDate('payment_date', '<=', $request->to_date))
            ->when($request->filled('payment_method'), fn ($q) => $q->where('payment_method', $request->payment_method))
            ->when($request->filled('direction'), fn ($q) => $q->where('direction', $request->direction))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . trim($request->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('receipt_number', 'like', $term)
                        ->orWhere('reference_no', 'like', $term)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $term));
                });
            })
            ->orderByRaw("CASE WHEN status = 'draft' THEN 0 ELSE 1 END")
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $draftCount = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_DRAFT)
            ->count();

        $openCashbox = $this->postingService->getOpenCashboxSummary($branchId);

        $postingBatches = FinancePostingBatch::withoutGlobalScope('branch_isolation')
            ->with(['cashier:id,name', 'postedBy:id,name'])
            ->where('branch_id', $branchId)
            ->orderByDesc('batch_date')
            ->orderByDesc('id')
            ->take(30)
            ->get();

        $students = Student::with('user:id,name,username,branch_id')
            ->whereHas('user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId))
            ->get()
            ->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->user?->name ?? ('طالب #' . $s->id),
                'username' => $s->user?->username,
            ])
            ->sortBy('name')
            ->values();

        $parents = User::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->whereHas('role', fn ($q) => $q->where('name', 'ولي أمر'))
            ->select('id', 'name', 'phone')
            ->orderBy('name')
            ->get();

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Payments/Index', [
            'payments' => $payments,
            'draftCount' => $draftCount,
            'openCashbox' => $openCashbox,
            'postingBatches' => $postingBatches,
            'setting' => $setting,
            'students' => $students,
            'parents' => $parents,
            'academicYears' => $academicYears,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'filters' => [
                'branch_id' => $branchId,
                'from_date' => $request->input('from_date', ''),
                'to_date' => $request->input('to_date', ''),
                'payment_method' => $request->input('payment_method', ''),
                'direction' => $request->input('direction', ''),
                'status' => $request->input('status', ''),
                'search' => $request->input('search', ''),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,pos_card,cheque,online'],
            'payment_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'save_as_draft' => ['nullable', 'boolean'],
        ]);

        $student = Student::with('user')->findOrFail((int) $validated['student_id']);
        $this->authorizeFinanceBranch((int) ($student->user?->branch_id ?? $branchId));

        try {
            $payment = $this->paymentService->recordPayment(
                $student,
                array_merge($validated, ['branch_id' => $branchId]),
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = $payment->status === StudentPayment::STATUS_DRAFT
            ? "تم حفظ السند رقم {$payment->receipt_number} كمسودة بانتظار المراجعة والترحيل."
            : "تم إصدار وترحيل سند القبض رقم {$payment->receipt_number} بنجاح.";

        return redirect()->back()->with('success', $msg);
    }

    public function updateDraft(Request $request, StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,pos_card,cheque,online'],
            'payment_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->postingService->updateDraftPayment($payment, $validated);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم تحديث مسودة السند رقم {$payment->receipt_number} بنجاح.");
    }

    public function destroyDraft(StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        try {
            $this->postingService->deleteDraftPayment($payment);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم حذف مسودة السند بنجاح.');
    }

    public function postSingle(StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        try {
            $posted = $this->postingService->postPayment($payment, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم ترحيل السند رقم {$posted->receipt_number} وتحديث الفواتير ودفتر الأستاذ بنجاح.");
    }

    public function postBatch(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'payment_ids' => ['required', 'array', 'min:1'],
            'payment_ids.*' => ['integer'],
        ]);

        try {
            $result = $this->postingService->postBatch($validated['payment_ids'], auth()->id(), $branchId);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "تم ترحيل {$result['posted_count']} سنداً بنجاح (تم تخطي {$result['skipped_count']})."
        );
    }

    public function closeCashbox(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'batch_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $batch = $this->postingService->closeDailyCashbox(
                $branchId,
                auth()->id(),
                $validated['batch_date'] ?? now()->toDateString(),
                null,
                $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "تم إقفال الصندوق بنجاح وإصدار دفعة الترحيل رقم {$batch->batch_number} ({$batch->payments_count} سنداً)."
        );
    }

    public function batchPdf(FinancePostingBatch $batch)
    {
        $this->authorizeFinanceBranch((int) $batch->branch_id);

        $batch->load([
            'cashier:id,name',
            'postedBy:id,name',
            'payments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->with(['student.user:id,name', 'receivedBy:id,name']),
        ]);

        $design = ReportDesignService::getDesignConfig((int) $batch->branch_id);
        $setting = $this->settingsService->getForBranch((int) $batch->branch_id);

        return Pdf::view('pdf.finance.posting-batch', [
            'batch' => $batch,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 12, 10)
            ->download("posting_batch_{$batch->batch_number}.pdf");
    }

    public function storeParentBulk(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'parent_user_id' => ['required', 'exists:users,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,pos_card,cheque,online'],
            'payment_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $parent = User::withoutGlobalScope('branch_isolation')->findOrFail((int) $validated['parent_user_id']);
        $this->authorizeFinanceBranch((int) ($parent->branch_id ?? $branchId));

        try {
            $result = $this->paymentService->recordParentBulkPayment(
                $parent,
                array_merge($validated, ['branch_id' => $branchId]),
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $count = count($result['payments']);
        return redirect()->back()->with('success', "تم توزيع الدفعة المجمّعة بنجاح على {$count} طالب (إجمالي موزّع: {$result['allocated_total']}).");
    }

    public function storeRefund(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'direction' => ['required', 'in:refund,credit_note'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,pos_card,cheque,online'],
            'payment_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $student = Student::with('user')->findOrFail((int) $validated['student_id']);
        $this->authorizeFinanceBranch((int) ($student->user?->branch_id ?? $branchId));

        try {
            $payment = $this->paymentService->recordRefund(
                $student,
                array_merge($validated, ['branch_id' => $branchId]),
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $label = $payment->direction === StudentPayment::DIRECTION_REFUND ? 'سند الاسترداد' : 'إشعار الدائن';
        return redirect()->back()->with('success', "تم إصدار {$label} رقم {$payment->receipt_number} بنجاح.");
    }

    public function void(Request $request, StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->paymentService->voidPayment($payment, auth()->id(), $validated['void_reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم إلغاء السند رقم {$payment->receipt_number} وعكس أثره المحاسبي بنجاح.");
    }

    public function receiptPdf(StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        $payment->load([
            'student.user:id,name,username,phone',
            'student.currentEnrollment.division.grade:id,name',
            'parentUser:id,name,phone',
            'receivedBy:id,name',
            'allocations.invoice:id,invoice_number',
            'allocations.installment:id,title,installment_number',
        ]);

        $design = ReportDesignService::getDesignConfig((int) $payment->branch_id);
        $setting = $this->settingsService->getForBranch((int) $payment->branch_id);

        return Pdf::view('pdf.finance.receipt', [
            'payment' => $payment,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->margins(10, 10, 12, 10)
            ->download("receipt_{$payment->receipt_number}.pdf");
    }

    public function thermalReceiptPdf(StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        $payment->load([
            'student.user:id,name,username,phone',
            'receivedBy:id,name',
            'allocations.invoice:id,invoice_number',
        ]);

        $design = ReportDesignService::getDesignConfig((int) $payment->branch_id);
        $setting = $this->settingsService->getForBranch((int) $payment->branch_id);

        return Pdf::view('pdf.finance.receipt-thermal', [
            'payment' => $payment,
            'design' => $design,
            'setting' => $setting,
        ])
            ->paperSize(80, 210, 'mm')
            ->margins(4, 4, 4, 4)
            ->download("thermal_receipt_{$payment->receipt_number}.pdf");
    }
}
