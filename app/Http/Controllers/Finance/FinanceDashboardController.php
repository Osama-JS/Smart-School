<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\BankTransferSubmission;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentBillingService;
use App\Services\Finance\VoucherPostingService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class FinanceDashboardController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly FinanceReportService $reportService,
        private readonly FinanceSettingsService $settingsService,
        private readonly VoucherPostingService $postingService,
        private readonly StudentBillingService $billingService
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
        $requestedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : null;
        $selectedYearId = ($requestedYearId !== null && $academicYears->contains('id', $requestedYearId))
            ? $requestedYearId
            : $activeYear?->id;

        $stats = $this->reportService->getBranchDashboardStats($branchId, $selectedYearId);
        $setting = $this->settingsService->getForBranch($branchId);

        $todayQuery = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->whereDate('payment_date', now()->toDateString());

        $todayCollected = round((float) (clone $todayQuery)->sum('amount'), 2);
        $todayVouchersCount = (clone $todayQuery)->count();

        $draftVouchersCount = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_DRAFT)
            ->count();

        $openCashbox = $this->postingService->getOpenCashboxSummary($branchId);

        $unbilledStudentsCount = $selectedYearId
            ? $this->billingService->getUnbilledEnrollments($branchId, $selectedYearId)->count()
            : 0;

        $backdatedVouchersCount = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentPayment::STATUS_VOIDED)
            ->whereRaw('DATE(payment_date) < DATE(created_at)')
            ->count();

        $unreviewedVouchersCount = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->where(function ($q) {
                $q->whereNull('review_status')
                    ->orWhere('review_status', '!=', StudentPayment::REVIEW_REVIEWED);
            })
            ->count();

        $operational = [
            'today_collected' => $todayCollected,
            'today_vouchers_count' => $todayVouchersCount,
            'draft_vouchers_count' => $draftVouchersCount,
            'open_cashbox_count' => (int) ($openCashbox['payments_count'] ?? 0),
            'open_cashbox_net' => round((float) ($openCashbox['net_total'] ?? 0), 2),
            'unbilled_students_count' => $unbilledStudentsCount,
            'backdated_vouchers_count' => $backdatedVouchersCount,
            'unreviewed_vouchers_count' => $unreviewedVouchersCount,
            'accounting_lock_date' => $setting->accounting_lock_date?->toDateString(),
        ];

        $user = auth()->user();
        $can = [
            'manage_settings' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::VIEW_SETTINGS)
                || $user->hasPermission(FinancePermissions::MANAGE_SETTINGS)
            )),
            'manage_billing' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::MANAGE_BILLING_BATCHES)
                || $user->hasPermission(FinancePermissions::MANAGE_INVOICES)
            )),
            'manage_payments' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::COLLECT_PAYMENTS)
                || $user->hasPermission(FinancePermissions::POST_VOUCHERS)
                || $user->hasPermission(FinancePermissions::CLOSE_CASHBOX)
            )),
            'view_invoices' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::VIEW_INVOICES)
                || $user->hasPermission(FinancePermissions::MANAGE_INVOICES)
            )),
            'manage_approvals' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::REVIEW_BANK_TRANSFERS)
                || $user->hasPermission(FinancePermissions::MANAGE_DISCOUNTS)
            )),
            'manage_adjustments' => (bool) ($user?->hasPermission(FinancePermissions::ADJUST_FEES)),
            'manage_voucher_dates' => (bool) ($user?->hasPermission(FinancePermissions::MONITOR_VOUCHER_DATES)),
            'view_reports' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_REPORTS)),
            'manage_sponsors' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::VIEW_SPONSORS)
                || $user->hasPermission(FinancePermissions::MANAGE_SPONSORS)
                || $user->hasPermission(FinancePermissions::VIEW_REPORTS)
            )),
        ];

        $gradeBreakdown = $selectedYearId
            ? DB::table('student_invoices')
                ->join('enrollments', 'student_invoices.enrollment_id', '=', 'enrollments.id')
                ->join('divisions', 'enrollments.division_id', '=', 'divisions.id')
                ->join('grades', 'divisions.grade_id', '=', 'grades.id')
                ->where('student_invoices.branch_id', $branchId)
                ->where('student_invoices.academic_year_id', $selectedYearId)
                ->where('student_invoices.status', '!=', StudentInvoice::STATUS_CANCELLED)
                ->groupBy('grades.id', 'grades.name')
                ->selectRaw('grades.name as grade_name, SUM(student_invoices.net_total) as billed, SUM(student_invoices.paid_total) as collected, SUM(student_invoices.remaining_balance) as remaining')
                ->orderByDesc('billed')
                ->limit(6)
                ->get()
                ->map(function ($row) {
                    $billed = round((float) $row->billed, 2);
                    $collected = round((float) $row->collected, 2);
                    $remaining = round((float) $row->remaining, 2);
                    return [
                        'grade_name' => $row->grade_name,
                        'billed' => $billed,
                        'collected' => $collected,
                        'remaining' => $remaining,
                        'rate' => $billed > 0 ? round(($collected / $billed) * 100, 1) : 0.0,
                    ];
                })
                ->values()
            : collect();

        $latestPayments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'receivedBy:id,name'])
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->take(10)
            ->get();

        $pendingTransfers = BankTransferSubmission::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'parentUser:id,name'])
            ->where('branch_id', $branchId)
            ->where('status', BankTransferSubmission::STATUS_PENDING)
            ->latest()
            ->take(5)
            ->get();

        $pendingDiscounts = StudentDiscount::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'invoice:id,invoice_number'])
            ->where('branch_id', $branchId)
            ->where('status', StudentDiscount::STATUS_PENDING)
            ->latest()
            ->take(5)
            ->get();

        return Inertia::render('Finance/Dashboard', [
            'stats' => $stats,
            'setting' => $setting,
            'operational' => $operational,
            'gradeBreakdown' => $gradeBreakdown,
            'latestPayments' => $latestPayments,
            'pendingTransfers' => $pendingTransfers,
            'pendingDiscounts' => $pendingDiscounts,
            'academicYears' => $academicYears,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'can' => $can,
            'filters' => [
                'branch_id' => $branchId,
                'academic_year_id' => $selectedYearId,
            ],
        ]);
    }
}
