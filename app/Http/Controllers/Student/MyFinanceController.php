<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Services\AutomaticNotificationService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentLedgerService;
use App\Services\Finance\StudentPaymentService;
use App\Services\ReportDesignService;
use App\Traits\ResolvesStudent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class MyFinanceController extends Controller
{
    use ResolvesStudent;

    public function __construct(
        private readonly StudentLedgerService $ledgerService,
        private readonly StudentPaymentService $paymentService,
        private readonly FinanceSettingsService $settingsService,
        private readonly AutomaticNotificationService $autoNotify
    ) {
    }

    public function index(Request $request)
    {
        [$student, $children] = $this->resolveStudent($request);
        $user = auth()->user();
        $isParent = in_array($user?->role?->name, ['ولي أمر', 'ولي امر'], true);

        if (!$student) {
            return Inertia::render('Student/Finance/Index', [
                'student' => null,
                'children' => $children,
                'childrenSummary' => [],
                'familyTotals' => null,
                'activeChildId' => null,
                'isParent' => $isParent,
                'isResultBlocked' => false,
                'invoices' => [],
                'payments' => [],
                'bankTransfers' => [],
                'statement' => ['opening_balance' => 0, 'entries' => [], 'total_debit' => 0, 'total_credit' => 0, 'closing_balance' => 0],
                'setting' => null,
            ]);
        }

        $student->loadMissing(['user:id,name,branch_id', 'currentEnrollment.division.grade']);
        $branchId = (int) ($student->user?->branch_id ?? $user?->branch_id ?? 0);
        $currentEnrollment = $student->currentEnrollment;
        $isResultBlocked = (bool) ($currentEnrollment?->is_result_blocked ?? false);

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'academicYear:id,name',
                'items',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->orderBy('installment_number'),
                'discounts' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('status', 'approved'),
            ])
            ->where('student_id', $student->id)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->orderByDesc('id')
            ->get();

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['allocations'])
            ->where('student_id', $student->id)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $bankTransfers = $student->bankTransferSubmissions()
            ->withoutGlobalScope('branch_isolation')
            ->with(['payment:id,receipt_number'])
            ->orderByDesc('id')
            ->get();

        $statement = $this->ledgerService->getStudentStatement($student->id);
        $setting = $branchId > 0 ? $this->settingsService->getForBranch($branchId) : null;

        $childrenSummary = [];
        $familyTotals = null;

        if ($isParent && $user) {
            $linkedChildren = $user->children()
                ->with(['user:id,name,branch_id', 'currentEnrollment'])
                ->get();

            $familyBilled = 0.0;
            $familyPaid = 0.0;
            $familyRemaining = 0.0;
            $familyOverdue = 0.0;

            foreach ($linkedChildren as $child) {
                $childInvoices = StudentInvoice::withoutGlobalScope('branch_isolation')
                    ->where('student_id', $child->id)
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                    ->get();
                $childOverdue = round((float) StudentInstallment::withoutGlobalScope('branch_isolation')
                    ->where('student_id', $child->id)
                    ->where('status', StudentInstallment::STATUS_OVERDUE)
                    ->where('remaining_amount', '>', 0)
                    ->sum('remaining_amount'), 2);

                $billed = round((float) $childInvoices->sum('net_total'), 2);
                $paid = round((float) $childInvoices->sum('paid_total'), 2);
                $remaining = round((float) $childInvoices->sum('remaining_balance'), 2);

                $childrenSummary[] = [
                    'student_id' => $child->id,
                    'name' => $child->user?->name ?? ('طالب #' . $child->id),
                    'total_billed' => $billed,
                    'total_paid' => $paid,
                    'total_remaining' => $remaining,
                    'overdue_amount' => $childOverdue,
                    'is_result_blocked' => (bool) ($child->currentEnrollment?->is_result_blocked ?? false),
                ];

                $familyBilled = round($familyBilled + $billed, 2);
                $familyPaid = round($familyPaid + $paid, 2);
                $familyRemaining = round($familyRemaining + $remaining, 2);
                $familyOverdue = round($familyOverdue + $childOverdue, 2);
            }

            $familyTotals = [
                'total_billed' => $familyBilled,
                'total_paid' => $familyPaid,
                'total_remaining' => $familyRemaining,
                'overdue_amount' => $familyOverdue,
            ];
        }

        return Inertia::render('Student/Finance/Index', [
            'student' => $student,
            'children' => $children,
            'childrenSummary' => $childrenSummary,
            'familyTotals' => $familyTotals,
            'activeChildId' => $student->id,
            'isParent' => $isParent,
            'isResultBlocked' => $isResultBlocked,
            'invoices' => $invoices,
            'payments' => $payments,
            'bankTransfers' => $bankTransfers,
            'statement' => $statement,
            'setting' => $setting,
        ]);
    }

    public function submitBankTransfer(Request $request)
    {
        $user = auth()->user();
        $isParent = in_array($user?->role?->name, ['ولي أمر', 'ولي امر'], true);
        if (!$isParent) {
            abort(403, 'رفع إيصال التحويل البنكي متاح لأولياء الأمور فقط.');
        }

        [$student] = $this->resolveStudent($request);
        if (!$student) {
            return redirect()->back()->with('error', 'لم يتم العثور على الطالب المرتبط.');
        }

        $validated = $request->validate([
            'invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'transfer_date' => ['required', 'date'],
            'bank_name' => ['required', 'string', 'max:120'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'receipt_image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (!empty($validated['invoice_id'])) {
            $belongs = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->where('id', (int) $validated['invoice_id'])
                ->where('student_id', $student->id)
                ->exists();
            if (!$belongs) {
                abort(403, 'الفاتورة المحددة لا تخص هذا الطالب.');
            }
        }

        $path = $request->file('receipt_image')->store('finance/transfers', 'public');

        $submission = $this->paymentService->submitBankTransfer($user, $student, [
            'invoice_id' => $validated['invoice_id'] ?? null,
            'amount' => $validated['amount'],
            'transfer_date' => $validated['transfer_date'],
            'bank_name' => $validated['bank_name'],
            'reference_no' => $validated['reference_no'] ?? null,
            'receipt_image_path' => $path,
            'notes' => $validated['notes'] ?? null,
        ]);

        try {
            $this->autoNotify->notifyBankTransferSubmitted($submission);
        } catch (\Throwable $e) {
            // Non-blocking notification failure
        }

        return redirect()->back()->with('success', 'تم رفع إيصال التحويل البنكي بنجاح وهو قيد المراجعة من قسم الحسابات.');
    }

    public function receiptPdf(Request $request, StudentPayment $payment)
    {
        $user = auth()->user();
        $isAuthorized = false;

        if (in_array($user?->role?->name, ['ولي أمر', 'ولي امر'], true)) {
            $isAuthorized = $user->children()->where('students.id', $payment->student_id)->exists();
        } else {
            $isAuthorized = Student::where('user_id', $user?->id)->where('id', $payment->student_id)->exists();
        }

        if (!$isAuthorized) {
            abort(403, 'غير مصرح لك بتحميل هذا السند.');
        }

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

    public function statementPdf(Request $request)
    {
        [$student] = $this->resolveStudent($request);
        if (!$student) {
            abort(404, 'لا يوجد طالب مرتبط بالحساب.');
        }

        $student->load([
            'user:id,name,username,phone,branch_id',
            'currentEnrollment.division.grade.section',
        ]);

        $branchId = (int) ($student->user?->branch_id ?? auth()->user()?->branch_id);
        $statement = $this->ledgerService->getStudentStatement($student->id);
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.statement', [
            'student' => $student,
            'statement' => $statement,
            'design' => $design,
            'setting' => $setting,
            'filters' => [],
        ])
            ->format('a4')
            ->margins(10, 10, 12, 10)
            ->download("statement_student_{$student->id}.pdf");
    }
}
