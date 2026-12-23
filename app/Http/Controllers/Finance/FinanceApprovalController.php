<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\BankTransferSubmission;
use App\Models\StudentDiscount;
use App\Models\StudentPayment;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentBillingService;
use App\Services\Finance\StudentPaymentService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $user = auth()->user();

        $can = [
            'review_transfers' => (bool) ($user && $user->hasPermission(FinancePermissions::REVIEW_BANK_TRANSFERS)),
            'manage_discounts' => (bool) ($user && $user->hasPermission(FinancePermissions::MANAGE_DISCOUNTS)),
            'view_student' => (bool) ($user && $user->hasPermission(FinancePermissions::VIEW_INVOICES)),
        ];

        $defaultTab = $can['review_transfers'] ? 'transfers' : 'discounts';
        $requestedTab = $request->input('tab', $defaultTab);
        $activeTab = match ($requestedTab) {
            'transfers' => $can['review_transfers'] ? 'transfers' : $defaultTab,
            'discounts' => $can['manage_discounts'] ? 'discounts' : $defaultTab,
            default => $defaultTab,
        };

        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));

        // Exact DB-level KPIs (not limited by table slice)
        $transfersBase = BankTransferSubmission::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId);
        $discountsBase = StudentDiscount::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId);

        $stats = [
            'pending_transfers_count' => $can['review_transfers'] ? (clone $transfersBase)->where('status', 'pending')->count() : 0,
            'pending_transfers_amount' => $can['review_transfers'] ? round((float) (clone $transfersBase)->where('status', 'pending')->sum('amount'), 2) : 0.0,
            'approved_transfers_count' => $can['review_transfers'] ? (clone $transfersBase)->where('status', 'approved')->count() : 0,
            'rejected_transfers_count' => $can['review_transfers'] ? (clone $transfersBase)->where('status', 'rejected')->count() : 0,
            'pending_discounts_count' => $can['manage_discounts'] ? (clone $discountsBase)->where('status', 'pending')->count() : 0,
            'pending_discounts_amount' => $can['manage_discounts'] ? round((float) (clone $discountsBase)->where('status', 'pending')->sum('calculated_amount'), 2) : 0.0,
            'approved_discounts_count' => $can['manage_discounts'] ? (clone $discountsBase)->where('status', 'approved')->count() : 0,
            'rejected_discounts_count' => $can['manage_discounts'] ? (clone $discountsBase)->where('status', 'rejected')->count() : 0,
        ];

        $transfers = [];
        if ($can['review_transfers']) {
            $transferList = (clone $transfersBase)
                ->with([
                    'student.user:id,name,username',
                    'parentUser:id,name,phone',
                    'invoice:id,invoice_number,remaining_balance',
                    'reviewedBy:id,name',
                    'payment:id,receipt_number',
                ])
                ->when($fromDate !== '', fn ($q) => $q->whereDate('transfer_date', '>=', $fromDate))
                ->when($toDate !== '', fn ($q) => $q->whereDate('transfer_date', '<=', $toDate))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->take(150)
                ->get();

            // Batch duplicate reference detection (no N+1)
            $refs = $transferList
                ->pluck('reference_no')
                ->map(fn ($r) => mb_strtolower(trim((string) $r)))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $existingPaymentsByRef = [];
            $submissionsByRef = [];

            if (!empty($refs)) {
                $matchedPayments = StudentPayment::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('status', '!=', StudentPayment::STATUS_VOIDED)
                    ->whereNotNull('reference_no')
                    ->where('reference_no', '!=', '')
                    ->select('id', 'receipt_number', 'reference_no')
                    ->get();

                foreach ($matchedPayments as $mp) {
                    $key = mb_strtolower(trim((string) $mp->reference_no));
                    if (in_array($key, $refs, true)) {
                        $existingPaymentsByRef[$key][] = $mp;
                    }
                }

                $matchedSubs = BankTransferSubmission::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('status', '!=', BankTransferSubmission::STATUS_REJECTED)
                    ->whereNotNull('reference_no')
                    ->where('reference_no', '!=', '')
                    ->select('id', 'reference_no', 'status')
                    ->get();

                foreach ($matchedSubs as $ms) {
                    $key = mb_strtolower(trim((string) $ms->reference_no));
                    if (in_array($key, $refs, true)) {
                        $submissionsByRef[$key][] = $ms;
                    }
                }
            }

            $transfers = $transferList->map(function (BankTransferSubmission $t) use ($existingPaymentsByRef, $submissionsByRef) {
                $arr = $t->toArray();
                $key = mb_strtolower(trim((string) $t->reference_no));
                $reasons = [];

                if ($key !== '') {
                    $payMatches = collect($existingPaymentsByRef[$key] ?? [])
                        ->reject(fn ($mp) => $t->student_payment_id && (int) $mp->id === (int) $t->student_payment_id)
                        ->values();

                    if ($payMatches->isNotEmpty()) {
                        $nums = $payMatches->pluck('receipt_number')->implode('، ');
                        $reasons[] = "مستخدم في سند قبض ({$nums})";
                    }

                    $otherSubs = collect($submissionsByRef[$key] ?? [])
                        ->reject(fn ($ms) => (int) $ms->id === (int) $t->id)
                        ->count();

                    if ($otherSubs > 0) {
                        $reasons[] = "مكرر في ({$otherSubs}) إيصال تحويل آخر";
                    }
                }

                $arr['is_duplicate_reference'] = !empty($reasons);
                $arr['duplicate_info'] = implode(' • ', $reasons);

                return $arr;
            })->values()->all();
        }

        $discounts = $can['manage_discounts']
            ? (clone $discountsBase)
                ->with([
                    'student.user:id,name,username',
                    'invoice:id,invoice_number,subtotal,net_total,status',
                    'discountRule:id,name',
                    'requestedBy:id,name',
                    'approvedBy:id,name',
                ])
                ->when($fromDate !== '', fn ($q) => $q->whereDate('created_at', '>=', $fromDate))
                ->when($toDate !== '', fn ($q) => $q->whereDate('created_at', '<=', $toDate))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->take(150)
                ->get()
            : [];

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Approvals/Index', [
            'transfers' => $transfers,
            'discounts' => $discounts,
            'stats' => $stats,
            'can' => $can,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'filters' => [
                'branch_id' => $branchId,
                'tab' => $activeTab,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
        ]);
    }

    public function approveTransfer(Request $request, BankTransferSubmission $submission)
    {
        $this->authorizeFinanceBranch((int) $submission->branch_id);

        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:1000'],
            'posting_date' => ['nullable', 'date'],
        ]);

        try {
            $payment = $this->paymentService->approveBankTransfer(
                $submission,
                auth()->id(),
                $validated['review_notes'] ?? null,
                $validated['posting_date'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم اعتماد التحويل البنكي وإصدار سند القبض رقم {$payment->receipt_number} بنجاح.");
    }

    public function bulkApproveTransfers(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'posting_date' => ['nullable', 'date'],
        ]);

        $approved = 0;
        $skipped = 0;

        foreach (array_unique($validated['ids']) as $id) {
            $sub = BankTransferSubmission::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->find($id);

            if (!$sub || $sub->status !== BankTransferSubmission::STATUS_PENDING) {
                $skipped++;
                continue;
            }

            try {
                $this->paymentService->approveBankTransfer($sub, auth()->id(), null, $validated['posting_date'] ?? null);
                $approved++;
            } catch (InvalidArgumentException) {
                $skipped++;
            }
        }

        return redirect()->back()->with('success', "تم اعتماد {$approved} تحويل بنكي بنجاح (تم تخطي {$skipped}).");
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

    public function bulkApproveDiscounts(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $approved = 0;
        $skipped = 0;

        foreach (array_unique($validated['ids']) as $id) {
            $disc = StudentDiscount::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->find($id);

            if (!$disc || $disc->status !== StudentDiscount::STATUS_PENDING) {
                $skipped++;
                continue;
            }

            try {
                $this->billingService->approveDiscount($disc, auth()->id());
                $approved++;
            } catch (InvalidArgumentException) {
                $skipped++;
            }
        }

        return redirect()->back()->with('success', "تم اعتماد {$approved} طلب خصم بنجاح (تم تخطي {$skipped}).");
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

    public function exportCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $user = auth()->user();
        $type = $request->input('type', 'transfers');
        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));

        if ($type === 'discounts') {
            abort_unless($user && $user->hasPermission(FinancePermissions::MANAGE_DISCOUNTS), 403);

            $rows = StudentDiscount::withoutGlobalScope('branch_isolation')
                ->with(['student.user:id,name', 'invoice:id,invoice_number', 'requestedBy:id,name', 'approvedBy:id,name'])
                ->where('branch_id', $branchId)
                ->when($fromDate !== '', fn ($q) => $q->whereDate('created_at', '>=', $fromDate))
                ->when($toDate !== '', fn ($q) => $q->whereDate('created_at', '<=', $toDate))
                ->orderByDesc('id')
                ->get();

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['الطالب', 'الفاتورة', 'عنوان الخصم', 'النوع', 'القيمة', 'المبلغ المحسوب', 'السبب', 'مقدّم الطلب', 'الحالة', 'المراجع', 'سبب الرفض', 'تاريخ الطلب']);
                foreach ($rows as $d) {
                    fputcsv($out, [
                        $d->student?->user?->name ?? '—',
                        $d->invoice?->invoice_number ?? '—',
                        $d->title,
                        $d->type === 'percentage' ? 'نسبة %' : 'ثابت',
                        $d->value,
                        $d->calculated_amount,
                        $d->reason ?? '',
                        $d->requestedBy?->name ?? '—',
                        $d->status,
                        $d->approvedBy?->name ?? '—',
                        $d->rejection_reason ?? '',
                        $d->created_at?->format('Y-m-d H:i') ?? '',
                    ]);
                }
                fclose($out);
            }, 'finance_discounts_approvals_' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        abort_unless($user && $user->hasPermission(FinancePermissions::REVIEW_BANK_TRANSFERS), 403);

        $rows = BankTransferSubmission::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'parentUser:id,name,phone', 'invoice:id,invoice_number', 'payment:id,receipt_number', 'reviewedBy:id,name'])
            ->where('branch_id', $branchId)
            ->when($fromDate !== '', fn ($q) => $q->whereDate('transfer_date', '>=', $fromDate))
            ->when($toDate !== '', fn ($q) => $q->whereDate('transfer_date', '<=', $toDate))
            ->orderByDesc('id')
            ->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'ولي الأمر', 'الهاتف', 'الفاتورة', 'البنك', 'رقم المرجع', 'المبلغ', 'تاريخ التحويل', 'الحالة', 'رقم السند', 'المراجع', 'ملاحظات المراجعة']);
            foreach ($rows as $t) {
                fputcsv($out, [
                    $t->student?->user?->name ?? '—',
                    $t->parentUser?->name ?? '—',
                    $t->parentUser?->phone ?? '',
                    $t->invoice?->invoice_number ?? '—',
                    $t->bank_name,
                    $t->reference_no ?? '',
                    $t->amount,
                    $t->transfer_date?->format('Y-m-d') ?? '',
                    $t->status,
                    $t->payment?->receipt_number ?? '',
                    $t->reviewedBy?->name ?? '—',
                    $t->review_notes ?? '',
                ]);
            }
            fclose($out);
        }, 'finance_transfers_approvals_' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
