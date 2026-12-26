<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\FinancePostingBatch;
use App\Models\FinanceTransferVoucher;
use App\Models\FinanceVoucherReviewLog;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentPaymentService;
use App\Services\Finance\VoucherAuditDiagnosticsService;
use App\Services\Finance\VoucherPostingService;
use App\Services\Finance\VoucherReviewService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;

class StudentPaymentController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly StudentPaymentService $paymentService,
        private readonly VoucherPostingService $postingService,
        private readonly FinanceSettingsService $settingsService,
        private readonly VoucherReviewService $reviewService,
        private readonly VoucherAuditDiagnosticsService $diagnosticsService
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
                'reviewedBy:id,name',
                'voidedBy:id,name',
                'allocations.invoice:id,invoice_number',
                'allocations.installment:id,title,installment_number',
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

        $cashboxDate = $request->input('cashbox_date', now()->toDateString());
        $allowedTabs = ['vouchers', 'cashbox', 'transfers', 'review_inspect', 'review_release', 'diagnostics'];
        $activeTab = in_array($request->input('tab'), $allowedTabs, true)
            ? $request->input('tab')
            : 'vouchers';

        $openCashbox = $this->postingService->getOpenCashboxSummary(
            $branchId,
            $cashboxDate ?: null,
            null,
            true
        );

        $postingBatches = FinancePostingBatch::withoutGlobalScope('branch_isolation')
            ->with(['cashier:id,name', 'postedBy:id,name'])
            ->where('branch_id', $branchId)
            ->orderByDesc('batch_date')
            ->orderByDesc('id')
            ->take(30)
            ->get();

        $studentBalances = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->groupBy('student_id')
            ->selectRaw('student_id, SUM(remaining_balance) as remaining_balance')
            ->pluck('remaining_balance', 'student_id');

        $students = Student::with('user:id,name,username,branch_id')
            ->whereHas('user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId))
            ->get()
            ->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->user?->name ?? ('طالب #' . $s->id),
                'username' => $s->user?->username,
                'remaining_balance' => round((float) ($studentBalances[$s->id] ?? 0), 2),
            ])
            ->sortBy('name')
            ->values();

        $parentStats = DB::table('parent_student')
            ->leftJoin('student_invoices', function ($join) use ($branchId) {
                $join->on('student_invoices.student_id', '=', 'parent_student.student_id')
                    ->where('student_invoices.branch_id', '=', $branchId)
                    ->where('student_invoices.status', '!=', StudentInvoice::STATUS_CANCELLED);
            })
            ->groupBy('parent_student.parent_id')
            ->selectRaw('parent_student.parent_id, COUNT(DISTINCT parent_student.student_id) as children_count, COALESCE(SUM(student_invoices.remaining_balance), 0) as remaining_balance')
            ->get()
            ->keyBy('parent_id');

        $parents = User::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->whereHas('role', fn ($q) => $q->where('name', 'ولي أمر'))
            ->select('id', 'name', 'phone')
            ->orderBy('name')
            ->get()
            ->map(fn (User $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'phone' => $p->phone,
                'children_count' => (int) ($parentStats[$p->id]->children_count ?? 0),
                'remaining_balance' => round((float) ($parentStats[$p->id]->remaining_balance ?? 0), 2),
            ])
            ->values();

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $setting = $this->settingsService->getForBranch($branchId);
        $user = auth()->user();

        $can = [
            'collect' => (bool) ($user && $user->hasPermission(FinancePermissions::COLLECT_PAYMENTS)),
            'manage_drafts' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::MANAGE_DRAFT_VOUCHERS)
                || $user->hasPermission(FinancePermissions::COLLECT_PAYMENTS)
            )),
            'parent_bulk' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::COLLECT_PARENT_BULK)
                || $user->hasPermission(FinancePermissions::COLLECT_PAYMENTS)
            )),
            'post' => (bool) ($user && $user->hasPermission(FinancePermissions::POST_VOUCHERS)),
            'close_cashbox' => (bool) ($user && $user->hasPermission(FinancePermissions::CLOSE_CASHBOX)),
            'void' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::VOID_PAYMENTS)
                || $user->hasPermission(FinancePermissions::VOID_AND_REFUND)
            )),
            'refund' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::ISSUE_REFUNDS)
                || $user->hasPermission(FinancePermissions::VOID_AND_REFUND)
            )),
            'void_refund' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::VOID_AND_REFUND)
                || $user->hasPermission(FinancePermissions::VOID_PAYMENTS)
                || $user->hasPermission(FinancePermissions::ISSUE_REFUNDS)
            )),
            'monitor_dates' => (bool) ($user && $user->hasPermission(FinancePermissions::MONITOR_VOUCHER_DATES)),
            'view_student' => (bool) ($user && $user->hasPermission(FinancePermissions::VIEW_INVOICES)),
            'transfer_fees' => (bool) ($user && $user->hasPermission(FinancePermissions::TRANSFER_REMAINING_FEES)),
            'transfer_paid' => (bool) ($user && $user->hasPermission(FinancePermissions::TRANSFER_PAID_AMOUNTS)),
            'reverse_transfer' => (bool) ($user && $user->hasPermission(FinancePermissions::REVERSE_TRANSFER_VOUCHERS)),
            'review_vouchers' => (bool) ($user && $user->hasPermission(FinancePermissions::REVIEW_VOUCHERS)),
            'release_reviews' => (bool) ($user && $user->hasPermission(FinancePermissions::RELEASE_VOUCHER_REVIEWS)),
            'view_diagnostics' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::VIEW_VOUCHER_DIAGNOSTICS)
                || $user->hasPermission(FinancePermissions::REVIEW_VOUCHERS)
                || $user->hasPermission(FinancePermissions::VIEW_REPORTS)
            )),
        ];

        $transfers = ($can['transfer_fees'] || $can['transfer_paid'])
            ? FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
                ->with([
                    'sourceStudent.user:id,name',
                    'targetStudent.user:id,name',
                    'sourceInvoice:id,invoice_number',
                    'targetInvoice:id,invoice_number',
                    'creator:id,name',
                    'reviewedBy:id,name',
                    'reversedBy:id,name',
                ])
                ->where('branch_id', $branchId)
                ->when($request->filled('transfer_type'), fn ($q) => $q->where('transfer_type', $request->transfer_type))
                ->orderByDesc('transfer_date')
                ->orderByDesc('id')
                ->take(50)
                ->get()
            : [];

        $studentInvoices = ($can['transfer_fees'] || $can['transfer_paid'])
            ? StudentInvoice::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                ->select('id', 'student_id', 'invoice_number', 'academic_year_id', 'net_total', 'paid_total', 'remaining_balance', 'status')
                ->orderByDesc('id')
                ->get()
                ->groupBy('student_id')
                ->map(fn ($list) => $list->values())
                ->all()
            : [];

        $reviewFilters = [
            'review_voucher_type' => $request->input('review_voucher_type', ''),
            'review_status' => $request->input('review_status', ''),
            'anomaly_only' => $request->boolean('anomaly_only'),
            'review_search' => $request->input('review_search', ''),
            'review_from_date' => $request->input('review_from_date', ''),
            'review_to_date' => $request->input('review_to_date', ''),
        ];

        $reviewInspect = ($can['review_vouchers'] || $can['release_reviews'])
            ? $this->reviewService->getInspectData($branchId, $reviewFilters)
            : ['summary' => ['total_count' => 0, 'unreviewed_count' => 0, 'flagged_count' => 0, 'reviewed_count' => 0, 'anomalies_count' => 0], 'items' => []];

        $reviewLocked = $can['release_reviews']
            ? $this->reviewService->getReviewedLockedItems($branchId, [
                'review_voucher_type' => $request->input('release_voucher_type', ''),
                'review_search' => $request->input('release_search', ''),
            ])
            : [];

        $reviewLogs = ($can['review_vouchers'] || $can['release_reviews'])
            ? FinanceVoucherReviewLog::withoutGlobalScope('branch_isolation')
                ->with('performedBy:id,name')
                ->where('branch_id', $branchId)
                ->orderByDesc('id')
                ->take(40)
                ->get()
            : [];

        $diagSection = in_array($request->input('diag_section'), ['errors', 'duplicates', 'different_items'], true)
            ? $request->input('diag_section')
            : 'errors';

        $diagFilters = [
            'diag_from_date' => $request->input('diag_from_date', ''),
            'diag_to_date' => $request->input('diag_to_date', ''),
            'diag_search' => $request->input('diag_search', ''),
            'severity' => $request->input('severity', ''),
            'error_code' => $request->input('error_code', ''),
            'dup_mode' => $request->input('dup_mode', 'all'),
            'window_days' => (int) $request->input('window_days', 3),
            'include_voided' => $request->boolean('include_voided'),
            'diff_type' => $request->input('diff_type', 'all'),
            'fee_type_id' => $request->input('fee_type_id', ''),
            'diag_payment_method' => $request->input('diag_payment_method', ''),
        ];

        $diagnostics = [
            'section' => $diagSection,
            'errors' => null,
            'duplicates' => null,
            'different_items' => null,
            'feeTypes' => [],
        ];

        if ($can['view_diagnostics'] && $activeTab === 'diagnostics') {
            $diagnostics['feeTypes'] = FeeType::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->select('id', 'name', 'code')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            if ($diagSection === 'errors') {
                $diagnostics['errors'] = $this->diagnosticsService->getVoucherErrorsReport($branchId, $diagFilters);
            } elseif ($diagSection === 'duplicates') {
                $diagnostics['duplicates'] = $this->diagnosticsService->getDuplicateVouchersReport($branchId, $diagFilters);
            } else {
                $diagnostics['different_items'] = $this->diagnosticsService->getDifferentPaymentItemsReport($branchId, $diagFilters);
            }
        }

        return Inertia::render('Finance/Payments/Index', [
            'payments' => $payments,
            'draftCount' => $draftCount,
            'openCashbox' => $openCashbox,
            'postingBatches' => $postingBatches,
            'transfers' => $transfers,
            'studentInvoices' => $studentInvoices,
            'reviewInspect' => $reviewInspect,
            'reviewLocked' => $reviewLocked,
            'reviewLogs' => $reviewLogs,
            'diagnostics' => $diagnostics,
            'setting' => $setting,
            'students' => $students,
            'parents' => $parents,
            'academicYears' => $academicYears,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'can' => $can,
            'filters' => [
                'branch_id' => $branchId,
                'from_date' => $request->input('from_date', ''),
                'to_date' => $request->input('to_date', ''),
                'payment_method' => $request->input('payment_method', ''),
                'direction' => $request->input('direction', ''),
                'status' => $request->input('status', ''),
                'search' => $request->input('search', ''),
                'tab' => $activeTab,
                'cashbox_date' => $cashboxDate,
                'transfer_type' => $request->input('transfer_type', ''),
                'review_voucher_type' => $reviewFilters['review_voucher_type'],
                'review_status' => $reviewFilters['review_status'],
                'anomaly_only' => $reviewFilters['anomaly_only'],
                'review_search' => $reviewFilters['review_search'],
                'review_from_date' => $reviewFilters['review_from_date'],
                'review_to_date' => $reviewFilters['review_to_date'],
                'release_voucher_type' => $request->input('release_voucher_type', ''),
                'release_search' => $request->input('release_search', ''),
                'diag_section' => $diagSection,
                ...$diagFilters,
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
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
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
        $remainder = round((float) ($result['unallocated_remainder'] ?? 0), 2);
        $message = "تم توزيع الدفعة المجمّعة بنجاح على {$count} طالب (إجمالي موزّع: {$result['allocated_total']}).";
        if ($remainder > 0) {
            $message .= " (تنبيه: تبقّى مبلغ {$remainder} غير موزّع لعدم وجود أقساط مستحقة إضافية.)";
        }
        return redirect()->back()->with('success', $message);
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
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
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
