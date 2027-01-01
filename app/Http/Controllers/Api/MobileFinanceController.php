<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Services\AutomaticNotificationService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentPaymentService;
use Illuminate\Http\Request;

class MobileFinanceController extends Controller
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentPaymentService $paymentService,
        private readonly AutomaticNotificationService $autoNotify
    ) {
    }

    public function parentSummary(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->hasPermission('عرض المالية والأقساط للأبناء')) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية عرض المالية والأقساط للأبناء.'], 403);
        }
        $children = $user->children()->with(['user:id,name,branch_id', 'currentEnrollment.division.grade'])->get();

        $rows = [];
        $totals = [
            'total_billed' => 0.0,
            'total_paid' => 0.0,
            'total_remaining' => 0.0,
            'overdue_amount' => 0.0,
            'overdue_count' => 0,
            'currency_symbol' => 'ريال',
        ];

        $currencyResolved = false;

        foreach ($children as $child) {
            $summary = $this->buildStudentSummary($child);
            if (!$currencyResolved && !empty($summary['currency_symbol'])) {
                $totals['currency_symbol'] = $summary['currency_symbol'];
                $currencyResolved = true;
            }
            $rows[] = array_merge([
                'student_id' => $child->id,
                'name' => $child->user?->name ?? ('طالب #' . $child->id),
                'grade' => $child->currentEnrollment?->division?->grade?->name,
                'division' => $child->currentEnrollment?->division?->name,
            ], $summary);

            $totals['total_billed'] = round($totals['total_billed'] + $summary['total_billed'], 2);
            $totals['total_paid'] = round($totals['total_paid'] + $summary['total_paid'], 2);
            $totals['total_remaining'] = round($totals['total_remaining'] + $summary['total_remaining'], 2);
            $totals['overdue_amount'] = round($totals['overdue_amount'] + $summary['overdue_amount'], 2);
            $totals['overdue_count'] += (int) ($summary['overdue_count'] ?? 0);
        }

        $totals['paid_percentage'] = $totals['total_billed'] > 0
            ? round(min(100, max(0, ($totals['total_paid'] / $totals['total_billed']) * 100)), 1)
            : 100.0;

        foreach ($rows as &$row) {
            $row['remaining_share_percentage'] = $totals['total_remaining'] > 0
                ? round(($row['total_remaining'] / $totals['total_remaining']) * 100, 1)
                : 0.0;
        }
        unset($row);

        return response()->json([
            'status' => 'success',
            'data' => [
                'children' => $rows,
                'totals' => $totals,
            ],
        ]);
    }

    public function parentChildFinance(Request $request, int $student_id)
    {
        $user = $request->user();
        if (!$user || !$user->hasPermission('عرض المالية والأقساط للأبناء')) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية عرض المالية والأقساط للأبناء.'], 403);
        }
        $child = $user->children()->with(['user:id,name,branch_id', 'currentEnrollment'])->where('students.id', $student_id)->first();

        if (!$child) {
            return response()->json(['status' => 'error', 'message' => 'غير مصرح لك بالوصول إلى بيانات هذا الطالب.'], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->buildStudentFinancePayload($child),
        ]);
    }

    public function parentSubmitBankTransfer(Request $request, int $student_id)
    {
        $user = $request->user();
        if (!$user || !$user->hasPermission('عرض المالية والأقساط للأبناء')) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية رفع إيصال تحويل بنكي.'], 403);
        }
        $child = $user->children()->with('user:id,name,branch_id')->where('students.id', $student_id)->first();

        if (!$child) {
            return response()->json(['status' => 'error', 'message' => 'غير مصرح لك برفع إيصال لهذا الطالب.'], 403);
        }

        $validated = $request->validate([
            'invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'transfer_date' => ['nullable', 'date'],
            'bank_name' => ['required', 'string', 'max:120'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'receipt_image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (!empty($validated['invoice_id'])) {
            $belongs = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->where('id', (int) $validated['invoice_id'])
                ->where('student_id', $child->id)
                ->exists();
            if (!$belongs) {
                return response()->json(['status' => 'error', 'message' => 'الفاتورة لا تخص هذا الطالب.'], 403);
            }
        }

        $path = $request->file('receipt_image')->store('finance/transfers', 'public');

        $submission = $this->paymentService->submitBankTransfer($user, $child, [
            'invoice_id' => $validated['invoice_id'] ?? null,
            'amount' => $validated['amount'],
            'transfer_date' => $validated['transfer_date'] ?? now()->toDateString(),
            'bank_name' => $validated['bank_name'],
            'reference_no' => $validated['reference_no'] ?? null,
            'receipt_image_path' => $path,
            'notes' => $validated['notes'] ?? null,
        ]);

        try {
            $this->autoNotify->notifyBankTransferSubmitted($submission);
        } catch (\Throwable $e) {
            // Non-blocking
        }

        return response()->json([
            'status' => 'success',
            'message' => 'تم رفع إيصال التحويل البنكي بنجاح وهو قيد المراجعة.',
            'data' => $submission,
        ], 201);
    }

    public function studentFinance(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->hasPermission('عرض المالية والأقساط للطالب')) {
            return response()->json(['status' => 'error', 'message' => 'لا تملك صلاحية عرض المالية والأقساط.'], 403);
        }
        $student = Student::with(['user:id,name,branch_id', 'currentEnrollment'])
            ->where('user_id', $user->id)
            ->first();

        if (!$student) {
            return response()->json(['status' => 'error', 'message' => 'لم يتم العثور على ملف الطالب.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->buildStudentFinancePayload($student),
        ]);
    }

    private function buildStudentSummary(Student $student): array
    {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('student_id', $student->id)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->get();

        $overdueQuery = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('student_id', $student->id)
            ->where('status', StudentInstallment::STATUS_OVERDUE)
            ->where('remaining_amount', '>', 0);

        $overdue = round((float) (clone $overdueQuery)->sum('remaining_amount'), 2);
        $overdueCount = (int) (clone $overdueQuery)->count();

        $nextInstallment = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('student_id', $student->id)
            ->whereIn('status', [StudentInstallment::STATUS_PENDING, StudentInstallment::STATUS_PARTIAL])
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date')
            ->first(['due_date', 'remaining_amount']);

        $branchId = (int) ($student->user?->branch_id ?? 0);
        $setting = $branchId > 0 ? $this->settingsService->getForBranch($branchId) : null;

        $totalBilled = round((float) $invoices->sum('net_total'), 2);
        $totalPaid = round((float) $invoices->sum('paid_total'), 2);
        $totalRemaining = round((float) $invoices->sum('remaining_balance'), 2);
        $paidPercentage = $totalBilled > 0
            ? round(min(100, max(0, ($totalPaid / $totalBilled) * 100)), 1)
            : 100.0;

        return [
            'total_billed' => $totalBilled,
            'total_paid' => $totalPaid,
            'total_remaining' => $totalRemaining,
            'overdue_amount' => $overdue,
            'overdue_count' => $overdueCount,
            'paid_percentage' => $paidPercentage,
            'next_due_date' => $nextInstallment?->due_date?->format('Y-m-d'),
            'next_due_amount' => $nextInstallment ? round((float) $nextInstallment->remaining_amount, 2) : null,
            'is_result_blocked' => (bool) ($student->currentEnrollment?->is_result_blocked ?? false),
            'currency_symbol' => $setting?->currency_symbol ?? 'ريال',
        ];
    }

    private function buildStudentFinancePayload(Student $student): array
    {
        $summary = $this->buildStudentSummary($student);
        $branchId = (int) ($student->user?->branch_id ?? 0);
        $setting = $branchId > 0 ? $this->settingsService->getForBranch($branchId) : null;

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with([
                'academicYear:id,name',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->orderBy('installment_number'),
            ])
            ->where('student_id', $student->id)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->orderByDesc('id')
            ->get();

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('student_id', $student->id)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $transfers = $student->bankTransferSubmissions()
            ->withoutGlobalScope('branch_isolation')
            ->orderByDesc('id')
            ->get();

        return [
            'student_id' => $student->id,
            'student_name' => $student->user?->name ?? ('طالب #' . $student->id),
            'summary' => $summary,
            'is_result_blocked' => $summary['is_result_blocked'],
            'currency_symbol' => $summary['currency_symbol'],
            'bank_accounts' => $setting?->bank_accounts ?? [],
            'invoices' => $invoices,
            'payments' => $payments,
            'bank_transfers' => $transfers,
        ];
    }
}
