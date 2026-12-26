<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\DiscountRule;
use App\Models\Division;
use App\Models\FeeType;
use App\Models\FinanceRevenueBudget;
use App\Models\Grade;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\AutomaticNotificationService;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentLedgerService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceReportController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly FinanceReportService $reportService,
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentLedgerService $ledgerService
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

        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $paymentMethod = $request->input('payment_method', '');
        $receivedBy = $request->filled('received_by') ? (int) $request->received_by : null;
        $gradeId = $request->filled('grade_id') ? (int) $request->grade_id : null;
        $divisionId = $request->filled('division_id') ? (int) $request->division_id : null;
        $overdueOnly = $request->boolean('overdue_only');
        $nonZeroOnly = $request->boolean('non_zero_only');
        $includeDrafts = $request->has('include_drafts') ? $request->boolean('include_drafts') : true;
        $paidStatus = $request->input('paid_status', '');
        $minPaid = $request->filled('min_paid') ? (float) $request->min_paid : null;
        $maxPaid = $request->filled('max_paid') ? (float) $request->max_paid : null;
        $sortDir = $request->input('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $feeTypeId = $request->filled('fee_type_id') ? (int) $request->fee_type_id : null;
        $invoiceStatus = $request->input('invoice_status', '');
        $minRemaining = $request->filled('min_remaining') ? (float) $request->min_remaining : null;
        $remainingOverdueOnly = $request->boolean('remaining_overdue_only');
        $remainingSortDir = $request->input('remaining_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $instNumber = $request->filled('inst_number') ? (int) $request->inst_number : null;
        $dueFrom = $request->input('due_from', '');
        $dueTo = $request->input('due_to', '');
        $instOverdueOnly = $request->boolean('inst_overdue_only');
        $parentMinRemaining = $request->filled('parent_min_remaining') ? (float) $request->parent_min_remaining : null;
        $parentOverdueOnly = $request->boolean('parent_overdue_only');
        $parentSortDir = $request->input('parent_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $piOverdueOnly = $request->boolean('pi_overdue_only');
        $piSortDir = $request->input('pi_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $missingFeeTypeId = $request->filled('missing_fee_type_id') ? (int) $request->missing_fee_type_id : null;
        $missingTransportOnly = $request->boolean('missing_transport_only');
        $statementStudentId = $request->filled('statement_student_id') ? (int) $request->statement_student_id : null;
        $statementYearOnly = $request->boolean('statement_year_only');
        $statementParentId = $request->filled('statement_parent_id') ? (int) $request->statement_parent_id : null;
        $parentStatementYearOnly = $request->boolean('parent_statement_year_only');
        $knownTabs = [
            'collection',
            'aging',
            'non_payers',
            'movements',
            'cashbox',
            'by_paid',
            'by_item',
            'tuition_details',
            'remaining',
            'remaining_installments',
            'remaining_parent',
            'remaining_parent_installments',
            'missing_fees',
            'account_statements',
            'parent_statement',
            'general',
            'general_revenue_budget',
            'general_cashflow_budget',
            'general_discounts_budget',
            'batch_statements',
            'credit_balances',
            'collector_statement',
            'bank_statement',
            'discounts',
            'discounts_summary',
            'discounts_fixed',
            'discounts_percentage',
            'discounts_variances',
            'discounts_digest_summary',
            'discounts_digest_detailed',
            'students_without_discounts',
            'branches_comparison',
            'voided_refunds',
            'transfers_report',
            'financial_holds',
        ];
        $user = auth()->user();
        $canViewBranchesComparison = $this->canSwitchFinanceBranches()
            || (bool) ($user?->hasPermission(FinancePermissions::VIEW_BRANCHES_COMPARISON));
        $reportCan = [
            'general' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_GENERAL_REPORTS)),
            'collection_aging' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_REPORTS)),
            'discounts' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_DISCOUNT_REPORTS)),
            'statements' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_STATEMENT_REPORTS)),
            'account_statements' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_ACCOUNT_STATEMENT_REPORTS)),
            'audit' => (bool) ($user?->hasPermission(FinancePermissions::VIEW_AUDIT_REPORTS)),
            'branches_comparison' => $canViewBranchesComparison,
            'export_reports' => (bool) ($user?->hasPermission(FinancePermissions::EXPORT_REPORTS)),
            'send_reminders' => (bool) ($user?->hasPermission(FinancePermissions::SEND_PAYMENT_REMINDERS)),
            'manage_budgets' => (bool) ($user?->hasPermission(FinancePermissions::MANAGE_REVENUE_BUDGETS)),
        ];

        $tabCategoryMap = [
            'general' => 'general',
            'general_revenue_budget' => 'general',
            'general_cashflow_budget' => 'general',
            'general_discounts_budget' => 'general',
            'discounts' => 'discounts',
            'discounts_summary' => 'discounts',
            'discounts_fixed' => 'discounts',
            'discounts_percentage' => 'discounts',
            'discounts_variances' => 'discounts',
            'discounts_digest_summary' => 'discounts',
            'discounts_digest_detailed' => 'discounts',
            'students_without_discounts' => 'discounts',
            'non_payers' => 'statements',
            'movements' => 'statements',
            'cashbox' => 'statements',
            'by_paid' => 'statements',
            'by_item' => 'statements',
            'tuition_details' => 'statements',
            'remaining' => 'statements',
            'remaining_installments' => 'statements',
            'remaining_parent' => 'statements',
            'remaining_parent_installments' => 'statements',
            'missing_fees' => 'statements',
            'account_statements' => 'account_statements',
            'parent_statement' => 'account_statements',
            'batch_statements' => 'account_statements',
            'credit_balances' => 'account_statements',
            'collector_statement' => 'account_statements',
            'bank_statement' => 'account_statements',
            'branches_comparison' => 'audit',
            'voided_refunds' => 'audit',
            'transfers_report' => 'audit',
            'financial_holds' => 'audit',
        ];

        $requestedTab = (string) $request->input('tab', 'collection');
        $activeTab = in_array($requestedTab, $knownTabs, true) ? $requestedTab : 'collection';
        $requiredCategory = $tabCategoryMap[$activeTab] ?? null;
        if ($requiredCategory !== null && empty($reportCan[$requiredCategory])) {
            $activeTab = 'collection';
        }
        if ($activeTab === 'branches_comparison' && !$canViewBranchesComparison) {
            $activeTab = $reportCan['audit'] ? 'voided_refunds' : 'collection';
        }

        $collectionReport = null;
        $agingReport = null;
        $nonPayersReport = null;
        $movementsReport = null;
        $cashboxReport = null;
        $byPaidReport = null;
        $byFeeItemReport = null;
        $detailedTuitionReport = null;
        $remainingFeesReport = null;
        $remainingInstallmentsReport = null;
        $remainingByParentReport = null;
        $remainingParentInstallmentsReport = null;
        $missingFeesReport = null;
        $statementStudents = [];
        $accountStatement = null;
        $selectedStatementStudent = null;
        $studentFeeItemStatement = null;
        $statementParents = [];
        $parentAccountStatement = null;
        $generalReport = null;
        $revenueBudgetReport = null;
        $cashFlowBudgetReport = null;
        $discountsBudgetReport = null;
        $batchStatementsReport = null;
        $creditBalancesReport = null;
        $collectorStatementReport = null;
        $bankStatementReport = null;
        $discountsReport = null;
        $discountsSummaryReport = null;
        $fixedDiscountsReport = null;
        $percentageDiscountsReport = null;
        $percentageVariancesReport = null;
        $discountsDigestSummaryReport = null;
        $discountsDigestDetailedReport = null;
        $studentsWithoutDiscountsReport = null;
        $branchesComparisonReport = null;
        $voidedRefundsReport = null;
        $transfersReport = null;
        $financialHoldsReport = null;

        $discountStatus = (string) $request->input('discount_status', '');
        $discountRuleId = $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null;
        $discountPercent = $request->filled('discount_percent') ? (float) $request->discount_percent : null;
        $onlyVariances = $request->has('only_variances') ? $request->boolean('only_variances') : true;
        $excludePending = $request->boolean('exclude_pending');
        $batchWithBalanceOnly = $request->boolean('batch_with_balance_only');
        $bankName = trim((string) $request->input('bank_name', ''));
        $auditRecordType = (string) $request->input('audit_record_type', 'all');
        $transferType = (string) $request->input('transfer_type', 'all');
        $transferStatus = (string) $request->input('transfer_status', 'all');
        $transferReviewStatus = (string) $request->input('transfer_review_status', 'all');
        $holdStatus = (string) $request->input('hold_status', 'all');

        if ($activeTab === 'collection') {
            $collectionReport = $this->reportService->getCollectionReport(
                $branchId,
                $fromDate ?: null,
                $toDate ?: null,
                $paymentMethod ?: null,
                $receivedBy
            );
        } elseif ($activeTab === 'aging') {
            $agingReport = $this->reportService->getAgingReport($branchId, $selectedYearId, $gradeId);
        } elseif ($activeTab === 'non_payers') {
            $nonPayersReport = $this->reportService->getNonPayersReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $overdueOnly
            );
        } elseif ($activeTab === 'movements') {
            $movementsReport = $this->reportService->getStudentMovementsReport(
                $branchId,
                $selectedYearId,
                $fromDate ?: null,
                $toDate ?: null,
                $gradeId,
                $divisionId,
                $nonZeroOnly
            );
        } elseif ($activeTab === 'cashbox') {
            $cashboxReport = $this->reportService->getCashboxMovementReport(
                $branchId,
                $fromDate ?: null,
                $toDate ?: null,
                $paymentMethod ?: null,
                $receivedBy,
                $includeDrafts
            );
        } elseif ($activeTab === 'by_paid') {
            $byPaidReport = $this->reportService->getByPaidReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $paidStatus ?: null,
                $minPaid,
                $maxPaid,
                $sortDir
            );
        } elseif ($activeTab === 'by_item') {
            $byFeeItemReport = $this->reportService->getByFeeItemReport(
                $branchId,
                $selectedYearId,
                $feeTypeId,
                $gradeId,
                $divisionId
            );
        } elseif ($activeTab === 'tuition_details') {
            $detailedTuitionReport = $this->reportService->getDetailedTuitionReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $invoiceStatus ?: null
            );
        } elseif ($activeTab === 'remaining') {
            $remainingFeesReport = $this->reportService->getRemainingFeesReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $minRemaining,
                $remainingOverdueOnly,
                $remainingSortDir
            );
        } elseif ($activeTab === 'remaining_installments') {
            $remainingInstallmentsReport = $this->reportService->getRemainingInstallmentsReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $instNumber,
                $dueFrom ?: null,
                $dueTo ?: null,
                $instOverdueOnly
            );
        } elseif ($activeTab === 'remaining_parent') {
            $remainingByParentReport = $this->reportService->getRemainingByParentReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $parentMinRemaining,
                $parentOverdueOnly,
                $parentSortDir
            );
        } elseif ($activeTab === 'remaining_parent_installments') {
            $remainingParentInstallmentsReport = $this->reportService->getRemainingByParentInstallmentsReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $piOverdueOnly,
                $piSortDir
            );
        } elseif ($activeTab === 'missing_fees') {
            $missingFeesReport = $this->reportService->getStudentsWithoutFeeItemsReport(
                $branchId,
                $selectedYearId,
                $missingFeeTypeId,
                $gradeId,
                $divisionId,
                $missingTransportOnly
            );
        } elseif ($activeTab === 'account_statements') {
            $statementStudents = Student::with([
                'user:id,name,username,branch_id',
                'currentEnrollment.division.grade:id,name',
            ])
                ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId))
                ->get()
                ->map(fn (Student $s) => [
                    'id' => $s->id,
                    'name' => $s->user?->name ?? ('طالب #' . $s->id),
                    'username' => $s->user?->username ?? '—',
                    'grade_name' => $s->currentEnrollment?->division?->grade?->name ?? '—',
                    'division_name' => $s->currentEnrollment?->division?->name ?? '—',
                ])
                ->sortBy('name')
                ->values();

            if ($statementStudentId !== null) {
                $studentModel = Student::with([
                    'user:id,name,username,phone,branch_id',
                    'parents:id,name,phone',
                    'currentEnrollment.division.grade:id,name',
                ])
                    ->where('id', $statementStudentId)
                    ->whereHas('user', fn ($q) => $q->where('branch_id', $branchId))
                    ->first();

                if ($studentModel) {
                    $parent = $studentModel->parents->first();
                    $selectedStatementStudent = [
                        'id' => $studentModel->id,
                        'name' => $studentModel->user?->name ?? '—',
                        'username' => $studentModel->user?->username ?? '—',
                        'phone' => $studentModel->user?->phone ?? '',
                        'grade_name' => $studentModel->currentEnrollment?->division?->grade?->name ?? '—',
                        'division_name' => $studentModel->currentEnrollment?->division?->name ?? '—',
                        'parent_name' => $parent?->name ?? '—',
                        'parent_phone' => $parent?->phone ?? '',
                        'is_result_blocked' => (bool) ($studentModel->currentEnrollment?->is_result_blocked ?? false),
                    ];

                    $stmt = $this->ledgerService->getStudentStatement(
                        $studentModel->id,
                        $statementYearOnly ? $selectedYearId : null,
                        $fromDate ?: null,
                        $toDate ?: null
                    );

                    $accountStatement = [
                        'opening_balance' => $stmt['opening_balance'],
                        'total_debit' => $stmt['total_debit'],
                        'total_credit' => $stmt['total_credit'],
                        'closing_balance' => $stmt['closing_balance'],
                        'entries' => $stmt['entries']->map(fn ($e) => [
                            'id' => $e->id,
                            'entry_date' => $e->entry_date?->toDateString(),
                            'entry_type' => $e->entry_type,
                            'description' => $e->description,
                            'debit' => round((float) $e->debit, 2),
                            'credit' => round((float) $e->credit, 2),
                            'running_balance' => round((float) $e->running_balance, 2),
                        ])->values()->all(),
                    ];

                    $studentFeeItemStatement = $this->reportService->getStudentFeeItemStatement(
                        $branchId,
                        $studentModel->id,
                        $statementYearOnly ? $selectedYearId : null
                    );
                }
            }
        } elseif ($activeTab === 'parent_statement') {
            $statementParents = User::withoutGlobalScope('branch_isolation')
                ->whereHas('children.user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId))
                ->withCount(['children as branch_children_count' => function ($q) use ($branchId) {
                    $q->whereHas('user', fn ($uq) => $uq->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId));
                }])
                ->select('id', 'name', 'username', 'phone')
                ->orderBy('name')
                ->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'username' => $u->username ?? '',
                    'phone' => $u->phone ?? '',
                    'children_count' => (int) ($u->branch_children_count ?? 0),
                ])
                ->values();

            if ($statementParentId !== null) {
                $parentExistsInBranch = $statementParents->contains('id', $statementParentId);
                if ($parentExistsInBranch) {
                    $parentAccountStatement = $this->ledgerService->getParentUnifiedStatement(
                        $statementParentId,
                        $branchId,
                        $parentStatementYearOnly ? $selectedYearId : null,
                        $fromDate ?: null,
                        $toDate ?: null
                    );
                }
            }
        } elseif ($activeTab === 'general') {
            $generalReport = $this->reportService->getGeneralFinancialReport(
                $branchId,
                $selectedYearId,
                $fromDate ?: null,
                $toDate ?: null
            );
        } elseif ($activeTab === 'general_revenue_budget') {
            $revenueBudgetReport = $this->reportService->getRevenueBudgetReport($branchId, $selectedYearId);
        } elseif ($activeTab === 'general_cashflow_budget') {
            $cashFlowBudgetReport = $this->reportService->getCashFlowBudgetReport($branchId, $selectedYearId);
        } elseif ($activeTab === 'general_discounts_budget') {
            $discountsBudgetReport = $this->reportService->getDiscountsAndSponsorsBudgetReport($branchId, $selectedYearId);
        } elseif ($activeTab === 'batch_statements') {
            $batchStatementsReport = $this->reportService->getBatchStudentStatementsReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $batchWithBalanceOnly
            );
        } elseif ($activeTab === 'credit_balances') {
            $creditBalancesReport = $this->reportService->getStudentCreditBalancesReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId
            );
        } elseif ($activeTab === 'collector_statement') {
            $collectorStatementReport = $this->reportService->getCollectorCustodyStatementReport(
                $branchId,
                $fromDate ?: null,
                $toDate ?: null,
                $receivedBy
            );
        } elseif ($activeTab === 'bank_statement') {
            $bankStatementReport = $this->reportService->getBankReconciliationStatementReport(
                $branchId,
                $fromDate ?: null,
                $toDate ?: null,
                $bankName ?: null,
                $paymentMethod ?: null
            );
        } elseif ($activeTab === 'discounts') {
            $discountsReport = $this->reportService->getDiscountsReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $discountStatus ?: null,
                $discountRuleId,
                $fromDate ?: null,
                $toDate ?: null
            );
        } elseif ($activeTab === 'discounts_summary') {
            $discountsSummaryReport = $this->reportService->getDiscountsSummaryReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $discountStatus ?: null,
                $discountRuleId,
                $fromDate ?: null,
                $toDate ?: null
            );
        } elseif ($activeTab === 'discounts_fixed') {
            $fixedDiscountsReport = $this->reportService->getFixedDiscountsDetailedReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $discountStatus ?: null,
                $discountRuleId,
                $fromDate ?: null,
                $toDate ?: null
            );
        } elseif ($activeTab === 'discounts_percentage') {
            $percentageDiscountsReport = $this->reportService->getPercentageDiscountsDetailedReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $discountStatus ?: null,
                $discountRuleId,
                $fromDate ?: null,
                $toDate ?: null,
                $discountPercent
            );
        } elseif ($activeTab === 'discounts_variances') {
            $percentageVariancesReport = $this->reportService->getPercentageDiscountVariancesReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $discountStatus ?: null,
                $discountRuleId,
                $fromDate ?: null,
                $toDate ?: null,
                $onlyVariances
            );
        } elseif ($activeTab === 'discounts_digest_summary') {
            $discountsDigestSummaryReport = $this->reportService->getDiscountsDigestSummaryReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $fromDate ?: null,
                $toDate ?: null
            );
        } elseif ($activeTab === 'discounts_digest_detailed') {
            $discountsDigestDetailedReport = $this->reportService->getDiscountsDigestDetailedReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $fromDate ?: null,
                $toDate ?: null
            );
        } elseif ($activeTab === 'students_without_discounts') {
            $studentsWithoutDiscountsReport = $this->reportService->getStudentsWithoutDiscountsReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $excludePending
            );
        } elseif ($activeTab === 'branches_comparison') {
            $branchesComparisonReport = $this->reportService->getExecutiveBranchesComparison(
                $selectedYearId
            );
        } elseif ($activeTab === 'voided_refunds') {
            $voidedRefundsReport = $this->reportService->getVoidedAndRefundsReport(
                $branchId,
                $selectedYearId,
                $fromDate ?: null,
                $toDate ?: null,
                $auditRecordType !== 'all' ? $auditRecordType : null,
                $paymentMethod ?: null,
                $receivedBy
            );
        } elseif ($activeTab === 'transfers_report') {
            $transfersReport = $this->reportService->getTransferVouchersReport(
                $branchId,
                $selectedYearId,
                $fromDate ?: null,
                $toDate ?: null,
                $transferType !== 'all' ? $transferType : null,
                $transferStatus !== 'all' ? $transferStatus : null,
                $transferReviewStatus !== 'all' ? $transferReviewStatus : null
            );
        } elseif ($activeTab === 'financial_holds') {
            $financialHoldsReport = $this->reportService->getFinancialHoldsReport(
                $branchId,
                $selectedYearId,
                $gradeId,
                $divisionId,
                $holdStatus !== 'all' ? $holdStatus : null
            );
        }

        $discountRules = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'code')
            ->orderBy('priority')
            ->orderBy('name')
            ->get();

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'code')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $grades = Grade::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $divisions = Division::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYearId !== null, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($gradeId !== null, fn ($q) => $q->where('grade_id', $gradeId))
            ->select('id', 'name', 'grade_id')
            ->orderBy('name')
            ->get();

        $collectors = User::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $canManageBudgets = $reportCan['manage_budgets'];

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Reports/Index', [
            'can' => $reportCan,
            'generalReport' => $generalReport,
            'revenueBudgetReport' => $revenueBudgetReport,
            'cashFlowBudgetReport' => $cashFlowBudgetReport,
            'discountsBudgetReport' => $discountsBudgetReport,
            'batchStatementsReport' => $batchStatementsReport,
            'creditBalancesReport' => $creditBalancesReport,
            'collectorStatementReport' => $collectorStatementReport,
            'bankStatementReport' => $bankStatementReport,
            'discountsReport' => $discountsReport,
            'discountsSummaryReport' => $discountsSummaryReport,
            'fixedDiscountsReport' => $fixedDiscountsReport,
            'percentageDiscountsReport' => $percentageDiscountsReport,
            'percentageVariancesReport' => $percentageVariancesReport,
            'discountsDigestSummaryReport' => $discountsDigestSummaryReport,
            'discountsDigestDetailedReport' => $discountsDigestDetailedReport,
            'studentsWithoutDiscountsReport' => $studentsWithoutDiscountsReport,
            'branchesComparisonReport' => $branchesComparisonReport,
            'voidedRefundsReport' => $voidedRefundsReport,
            'transfersReport' => $transfersReport,
            'financialHoldsReport' => $financialHoldsReport,
            'discountRules' => $discountRules,
            'canManageBudgets' => $canManageBudgets,
            'collectionReport' => $collectionReport,
            'agingReport' => $agingReport,
            'nonPayersReport' => $nonPayersReport,
            'movementsReport' => $movementsReport,
            'cashboxReport' => $cashboxReport,
            'byPaidReport' => $byPaidReport,
            'byFeeItemReport' => $byFeeItemReport,
            'detailedTuitionReport' => $detailedTuitionReport,
            'remainingFeesReport' => $remainingFeesReport,
            'remainingInstallmentsReport' => $remainingInstallmentsReport,
            'remainingByParentReport' => $remainingByParentReport,
            'remainingParentInstallmentsReport' => $remainingParentInstallmentsReport,
            'missingFeesReport' => $missingFeesReport,
            'statementStudents' => $statementStudents,
            'selectedStatementStudent' => $selectedStatementStudent,
            'accountStatement' => $accountStatement,
            'studentFeeItemStatement' => $studentFeeItemStatement,
            'statementParents' => $statementParents,
            'parentAccountStatement' => $parentAccountStatement,
            'setting' => $setting,
            'academicYears' => $academicYears,
            'grades' => $grades,
            'divisions' => $divisions,
            'feeTypes' => $feeTypes,
            'collectors' => $collectors,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'filters' => [
                'branch_id' => $branchId,
                'academic_year_id' => $selectedYearId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'payment_method' => $paymentMethod,
                'received_by' => $receivedBy ?? '',
                'grade_id' => $gradeId ?? '',
                'division_id' => $divisionId ?? '',
                'fee_type_id' => $feeTypeId ?? '',
                'invoice_status' => $invoiceStatus,
                'overdue_only' => $overdueOnly ? '1' : '',
                'non_zero_only' => $nonZeroOnly ? '1' : '',
                'include_drafts' => $includeDrafts ? '1' : '0',
                'paid_status' => $paidStatus,
                'min_paid' => $request->filled('min_paid') ? (string) $request->min_paid : '',
                'max_paid' => $request->filled('max_paid') ? (string) $request->max_paid : '',
                'sort_dir' => $sortDir,
                'min_remaining' => $request->filled('min_remaining') ? (string) $request->min_remaining : '',
                'remaining_overdue_only' => $remainingOverdueOnly ? '1' : '',
                'remaining_sort_dir' => $remainingSortDir,
                'inst_number' => $instNumber ?? '',
                'due_from' => $dueFrom,
                'due_to' => $dueTo,
                'inst_overdue_only' => $instOverdueOnly ? '1' : '',
                'parent_min_remaining' => $request->filled('parent_min_remaining') ? (string) $request->parent_min_remaining : '',
                'parent_overdue_only' => $parentOverdueOnly ? '1' : '',
                'parent_sort_dir' => $parentSortDir,
                'pi_overdue_only' => $piOverdueOnly ? '1' : '',
                'pi_sort_dir' => $piSortDir,
                'missing_fee_type_id' => $missingFeeTypeId ?? '',
                'missing_transport_only' => $missingTransportOnly ? '1' : '',
                'statement_student_id' => $statementStudentId ?? '',
                'statement_year_only' => $statementYearOnly ? '1' : '',
                'statement_parent_id' => $statementParentId ?? '',
                'parent_statement_year_only' => $parentStatementYearOnly ? '1' : '',
                'batch_with_balance_only' => $batchWithBalanceOnly ? '1' : '',
                'bank_name' => $bankName,
                'discount_status' => $discountStatus,
                'discount_rule_id' => $discountRuleId ?? '',
                'discount_percent' => $request->filled('discount_percent') ? (string) $request->discount_percent : '',
                'only_variances' => $onlyVariances ? '1' : '0',
                'exclude_pending' => $excludePending ? '1' : '',
                'audit_record_type' => $auditRecordType,
                'transfer_type' => $transferType,
                'transfer_status' => $transferStatus,
                'transfer_review_status' => $transferReviewStatus,
                'hold_status' => $holdStatus,
                'tab' => $activeTab,
            ],
        ]);
    }

    public function excelMeta(Request $request): JsonResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return response()->json([
            'school_name' => $design['school_name'] ?? 'مدارس القيم الأهلية',
            'branch_name' => $design['branch_name'] ?? '',
            'department' => 'الإدارة المالية والحسابات',
            'logo_url' => '/images/logo.png',
            'currency' => $setting->currency_symbol ?: 'ريال',
            'exported_at' => now()->format('Y-m-d H:i'),
            'signatures' => [
                'المحاسب / إعداد',
                'المراجع المالي',
                $design['sig3_title'] ?? 'اعتماد / مدير الفرع',
            ],
        ]);
    }

    public function exportCollectionCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getCollectionReport(
            $branchId,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $request->input('payment_method') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['رقم السند', 'التاريخ', 'الطالب', 'النوع', 'طريقة الدفع', 'المبلغ', 'المرجع', 'المحصّل']);

            $directionLabels = [
                'payment' => 'قبض',
                'refund' => 'استرداد',
                'credit_note' => 'إشعار دائن',
            ];
            $methodLabels = [
                'cash' => 'نقدي',
                'bank_transfer' => 'تحويل بنكي',
                'pos_card' => 'بطاقة / POS',
                'cheque' => 'شيك',
                'online' => 'إلكتروني',
            ];

            foreach ($report['payments'] as $p) {
                fputcsv($out, [
                    $p->receipt_number,
                    $p->payment_date?->toDateString(),
                    $p->student?->user?->name ?? '—',
                    $directionLabels[$p->direction] ?? $p->direction,
                    $methodLabels[$p->payment_method] ?? $p->payment_method,
                    $p->amount,
                    $p->reference_no ?? '',
                    $p->receivedBy?->name ?? '—',
                ]);
            }

            fclose($out);
        }, 'collection_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportAgingCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getAgingReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'الصف', '0-30 يوم', '31-60 يوم', '61-90 يوم', '+90 يوم', 'إجمالي المتأخرات', 'أقصى أيام تأخير']);

            foreach ($report['students'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['grade_name'],
                    $row['bucket_0_30'],
                    $row['bucket_31_60'],
                    $row['bucket_61_90'],
                    $row['bucket_over_90'],
                    $row['total_overdue'],
                    $row['max_days_overdue'],
                ]);
            }

            fclose($out);
        }, 'aging_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function collectionPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;

        $report = $this->reportService->getCollectionReport(
            $branchId,
            $fromDate,
            $toDate,
            $request->input('payment_method') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.collection-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('collection_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function agingPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getAgingReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.aging-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('aging_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function remindOverdue(Request $request, AutomaticNotificationService $autoNotify)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'min_days_overdue' => ['nullable', 'integer', 'min:1', 'max:365'],
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
        ]);

        $minDays = (int) ($validated['min_days_overdue'] ?? 1);
        $cutoffDate = Carbon::today()->subDays($minDays)->toDateString();

        $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<=', $cutoffDate)
            ->whereHas('invoice', function ($q) use ($validated) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                if (!empty($validated['academic_year_id'])) {
                    $q->where('academic_year_id', (int) $validated['academic_year_id']);
                }
            })
            ->when(!empty($validated['grade_id']), function ($q) use ($validated) {
                $q->whereHas('student.currentEnrollment.division', fn ($dq) => $dq->where('grade_id', (int) $validated['grade_id']));
            })
            ->orderBy('due_date')
            ->get();

        $notifiedStudents = [];
        foreach ($installments as $installment) {
            if (isset($notifiedStudents[$installment->student_id])) {
                continue;
            }
            $notifiedStudents[$installment->student_id] = true;
            $autoNotify->notifyInstallmentOverdue($installment);
            $installment->update(['overdue_notified_at' => now()]);
        }

        $sentCount = count($notifiedStudents);

        if ($sentCount === 0) {
            return redirect()->back()->with('error', 'لا يوجد طلاب متأخرون مطابقون لمعايير التذكير.');
        }

        return redirect()->back()->with('success', "تم إرسال تذكير متأخرات لـ {$sentCount} طالب/ولي أمر بنجاح.");
    }

    public function exportNonPayersCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getNonPayersReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('overdue_only')
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'ولي الأمر',
                'جوال ولي الأمر',
                'عدد الفواتير',
                'إجمالي المستحق',
                'المبلغ المتأخر',
                'أقرب استحقاق',
                'أقصى أيام تأخير',
                'الحجب المالي',
            ]);

            foreach ($report['students'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['invoices_count'],
                    $row['total_billed'],
                    $row['total_overdue'],
                    $row['next_due_date'] ?: '—',
                    $row['max_days_overdue'],
                    $row['is_result_blocked'] ? 'محجوب' : 'غير محجوب',
                ]);
            }

            fclose($out);
        }, 'non_payers_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function nonPayersPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $overdueOnly = $request->boolean('overdue_only');
        $report = $this->reportService->getNonPayersReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $overdueOnly
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.non-payers-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'overdueOnly' => $overdueOnly,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('non_payers_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function remindNonPayers(Request $request, AutomaticNotificationService $autoNotify)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('branch_id', $branchId)],
            'division_id' => ['nullable', Rule::exists('divisions', 'id')->where('branch_id', $branchId)],
            'overdue_only' => ['nullable', 'boolean'],
        ]);

        $report = $this->reportService->getNonPayersReport(
            $branchId,
            !empty($validated['academic_year_id']) ? (int) $validated['academic_year_id'] : null,
            !empty($validated['grade_id']) ? (int) $validated['grade_id'] : null,
            !empty($validated['division_id']) ? (int) $validated['division_id'] : null,
            (bool) ($validated['overdue_only'] ?? false)
        );

        $studentIds = collect($report['students'])->pluck('student_id')->all();
        if (empty($studentIds)) {
            return redirect()->back()->with('error', 'لا يوجد طلاب مستهدفون لإرسال التذكير.');
        }

        $sentCount = 0;
        foreach ($studentIds as $studentId) {
            $installment = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('student_id', $studentId)
                ->where('remaining_amount', '>', 0)
                ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
                ->whereHas('invoice', function ($q) use ($validated) {
                    $q->withoutGlobalScope('branch_isolation')
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                    if (!empty($validated['academic_year_id'])) {
                        $q->where('academic_year_id', (int) $validated['academic_year_id']);
                    }
                })
                ->orderBy('due_date')
                ->first();

            if (!$installment) {
                continue;
            }

            if ($installment->due_date && $installment->due_date->lt(Carbon::today())) {
                $autoNotify->notifyInstallmentOverdue($installment);
                $installment->update(['overdue_notified_at' => now()]);
            } else {
                $daysRemaining = $installment->due_date
                    ? max(0, (int) Carbon::today()->diffInDays($installment->due_date))
                    : 0;
                $autoNotify->notifyInstallmentReminder($installment, $daysRemaining);
                $installment->update(['last_reminder_sent_at' => now()]);
            }

            $sentCount++;
        }

        return redirect()->back()->with('success', "تم إرسال تذكير سداد لـ {$sentCount} طالب/ولي أمر من الذين لم يدفعوا نهائياً.");
    }

    public function exportMovementsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getStudentMovementsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('non_zero_only')
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'الرصيد السابق',
                'الفواتير والرسوم',
                'الاستردادات',
                'المدفوعات',
                'الخصومات',
                'إجمالي المدين',
                'إجمالي الدائن',
                'الرصيد الختامي',
                'عدد الحركات',
            ]);

            foreach ($report['students'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['opening_balance'],
                    $row['invoices_total'],
                    $row['refunds_total'],
                    $row['payments_total'],
                    $row['discounts_total'],
                    $row['period_debit'],
                    $row['period_credit'],
                    $row['closing_balance'],
                    $row['entries_count'],
                ]);
            }

            fputcsv($out, [
                'الإجمالي العام',
                '',
                '',
                '',
                $report['totals']['opening_balance'],
                $report['totals']['invoices_total'],
                $report['totals']['refunds_total'],
                $report['totals']['payments_total'],
                $report['totals']['discounts_total'],
                $report['totals']['total_debit'],
                $report['totals']['total_credit'],
                $report['totals']['closing_balance'],
                $report['totals']['entries_count'],
            ]);

            fclose($out);
        }, 'student_movements_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function movementsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;

        $report = $this->reportService->getStudentMovementsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $fromDate,
            $toDate,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('non_zero_only')
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.student-movements-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('student_movements_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportCashboxCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $includeDrafts = $request->has('include_drafts') ? $request->boolean('include_drafts') : true;
        $report = $this->reportService->getCashboxMovementReport(
            $branchId,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $request->input('payment_method') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null,
            $includeDrafts
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'رقم السند',
                'التاريخ',
                'الطالب',
                'طريقة الدفع',
                'الحالة',
                'دفعة الإقفال',
                'المرجع',
                'الوارد (قبض)',
                'المنصرف (استرداد)',
                'الرصيد التراكمي',
                'المحصّل / أمين الصندوق',
            ]);

            fputcsv($out, [
                'رصيد افتتاحي',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                $report['totals']['opening_balance'],
                '',
            ]);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['receipt_number'],
                    $row['payment_date'],
                    $row['student_name'],
                    $row['payment_method'],
                    $row['status'] === 'posted' ? 'مرحّل' : 'مسودة',
                    $row['posting_batch_number'] ?: '—',
                    $row['reference_no'] ?: '',
                    $row['inflow'],
                    $row['outflow'],
                    $row['running_balance'] !== null ? $row['running_balance'] : 'مسودة',
                    $row['collector_name'],
                ]);
            }

            fputcsv($out, [
                'الإجمالي / الختامي',
                '',
                '',
                '',
                '',
                '',
                '',
                $report['totals']['total_inflow'],
                $report['totals']['total_outflow'],
                $report['totals']['closing_balance'],
                '',
            ]);

            fclose($out);
        }, 'cashbox_movement_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function cashboxPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $includeDrafts = $request->has('include_drafts') ? $request->boolean('include_drafts') : true;

        $report = $this->reportService->getCashboxMovementReport(
            $branchId,
            $fromDate,
            $toDate,
            $request->input('payment_method') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null,
            $includeDrafts
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.cashbox-movement-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('cashbox_movement_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportByPaidCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getByPaidReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('paid_status') ?: null,
            $request->filled('min_paid') ? (float) $request->min_paid : null,
            $request->filled('max_paid') ? (float) $request->max_paid : null,
            $request->input('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'ولي الأمر',
                'جوال ولي الأمر',
                'المستحق',
                'المدفوع',
                'المتبقي',
                'نسبة السداد %',
                'حالة السداد',
                'عدد السندات',
                'آخر سداد',
            ]);

            foreach ($report['students'] as $row) {
                $statusLabel = match ($row['payment_status']) {
                    'full' => 'سداد كامل',
                    'partial' => 'سداد جزئي',
                    default => 'لم يدفع',
                };
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['total_billed'],
                    $row['total_paid'],
                    $row['total_remaining'],
                    $row['paid_percent'],
                    $statusLabel,
                    $row['payments_count'],
                    $row['last_payment_date'] ?: '—',
                ]);
            }

            fclose($out);
        }, 'by_paid_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function byPaidPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $paidStatus = $request->input('paid_status') ?: null;
        $report = $this->reportService->getByPaidReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $paidStatus,
            $request->filled('min_paid') ? (float) $request->min_paid : null,
            $request->filled('max_paid') ? (float) $request->max_paid : null,
            $request->input('sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.by-paid-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'paidStatus' => $paidStatus,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('by_paid_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportByFeeItemCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getByFeeItemReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('fee_type_id') ? (int) $request->fee_type_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'البند',
                'رقم الفاتورة',
                'تاريخ الإصدار',
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'الوصف',
                'الكمية',
                'المبلغ الأساسي',
                'الخصم',
                'الضريبة',
                'الصافي',
            ]);

            foreach ($report['details'] as $row) {
                fputcsv($out, [
                    $row['fee_type_name'],
                    $row['invoice_number'],
                    $row['issue_date'],
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['description'],
                    $row['quantity'],
                    $row['gross_amount'],
                    $row['discount_amount'],
                    $row['tax_amount'],
                    $row['line_total'],
                ]);
            }

            fclose($out);
        }, 'by_fee_item_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function byFeeItemPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $feeTypeId = $request->filled('fee_type_id') ? (int) $request->fee_type_id : null;
        $report = $this->reportService->getByFeeItemReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $feeTypeId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.by-fee-item-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'selectedFeeTypeName' => $feeTypeId
                ? (FeeType::withoutGlobalScope('branch_isolation')->where('id', $feeTypeId)->value('name') ?: '')
                : 'جميع البنود',
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('by_fee_item_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportDetailedTuitionCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getDetailedTuitionReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('invoice_status') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            $headers = ['رقم الفاتورة', 'تاريخ الإصدار', 'الطالب', 'الرقم الأكاديمي', 'الصف', 'الشعبة', 'خطة التقسيط'];
            foreach ($report['fee_columns'] as $col) {
                $headers[] = $col['name'];
            }
            array_push($headers, 'الإجمالي قبل الخصم', 'الخصم', 'الضريبة', 'رصيد مرحّل', 'الصافي', 'المدفوع', 'المتبقي', 'الحالة');
            fputcsv($out, $headers);

            foreach ($report['rows'] as $row) {
                $statusLabel = match ($row['status']) {
                    'paid' => 'مدفوعة',
                    'partial' => 'مدفوعة جزئياً',
                    'overdue' => 'متأخرة',
                    'draft' => 'مسودة',
                    default => 'صادرة',
                };

                $line = [
                    $row['invoice_number'],
                    $row['issue_date'],
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['installment_plan_name'],
                ];
                foreach ($report['fee_columns'] as $col) {
                    $line[] = $row['fee_breakdown'][$col['key']] ?? 0;
                }
                array_push(
                    $line,
                    $row['subtotal'],
                    $row['discount_total'],
                    $row['tax_total'],
                    $row['carry_forward_amount'],
                    $row['net_total'],
                    $row['paid_total'],
                    $row['remaining_balance'],
                    $statusLabel
                );
                fputcsv($out, $line);
            }

            $totalsLine = ['الإجمالي العام', '', '', '', '', '', ''];
            foreach ($report['fee_columns'] as $col) {
                $totalsLine[] = $report['totals']['fee_totals'][$col['key']] ?? 0;
            }
            array_push(
                $totalsLine,
                $report['totals']['subtotal'],
                $report['totals']['discount_total'],
                $report['totals']['tax_total'],
                $report['totals']['carry_forward_amount'],
                $report['totals']['net_total'],
                $report['totals']['paid_total'],
                $report['totals']['remaining_balance'],
                ''
            );
            fputcsv($out, $totalsLine);

            fclose($out);
        }, 'detailed_tuition_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function detailedTuitionPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getDetailedTuitionReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('invoice_status') ?: null
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.detailed-tuition-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(8, 8, 15, 8)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('detailed_tuition_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportRemainingFeesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getRemainingFeesReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->filled('min_remaining') ? (float) $request->min_remaining : null,
            $request->boolean('remaining_overdue_only'),
            $request->input('remaining_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'ولي الأمر',
                'جوال ولي الأمر',
                'المستحق',
                'المدفوع',
                'المتبقي',
                'نسبة المتبقي %',
                'المتأخر',
                'غير مستحق بعد',
                'الأقساط المفتوحة',
                'أقرب استحقاق',
                'الحجب المالي',
            ]);

            foreach ($report['students'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['total_billed'],
                    $row['total_paid'],
                    $row['total_remaining'],
                    $row['remaining_percent'],
                    $row['overdue_amount'],
                    $row['upcoming_amount'],
                    $row['unpaid_installments_count'],
                    $row['next_due_date'] ?: '—',
                    $row['is_result_blocked'] ? 'محجوب' : 'غير محجوب',
                ]);
            }

            fputcsv($out, [
                'الإجمالي العام',
                '',
                '',
                '',
                '',
                '',
                $report['totals']['total_billed'],
                $report['totals']['total_paid'],
                $report['totals']['total_remaining'],
                '',
                $report['totals']['total_overdue'],
                $report['totals']['upcoming_amount'],
                '',
                '',
                '',
            ]);

            fclose($out);
        }, 'remaining_fees_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function remainingFeesPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $overdueOnly = $request->boolean('remaining_overdue_only');
        $report = $this->reportService->getRemainingFeesReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->filled('min_remaining') ? (float) $request->min_remaining : null,
            $overdueOnly,
            $request->input('remaining_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.remaining-fees-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'overdueOnly' => $overdueOnly,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('remaining_fees_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportRemainingInstallmentsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getRemainingInstallmentsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->filled('inst_number') ? (int) $request->inst_number : null,
            $request->input('due_from') ?: null,
            $request->input('due_to') ?: null,
            $request->boolean('inst_overdue_only')
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'رقم الفاتورة',
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'ولي الأمر',
                'جوال ولي الأمر',
                'رقم القسط',
                'عنوان القسط',
                'تاريخ الاستحقاق',
                'قيمة القسط',
                'المدفوع',
                'المتبقي',
                'أيام التأخير',
                'الحالة',
            ]);

            foreach ($report['rows'] as $row) {
                $statusLabel = $row['is_overdue']
                    ? 'متأخر (' . $row['days_overdue'] . ' يوم)'
                    : ($row['status'] === 'partial' ? 'سداد جزئي' : 'قادم');
                fputcsv($out, [
                    $row['invoice_number'],
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['installment_number'],
                    $row['title'],
                    $row['due_date'] ?: '—',
                    $row['amount'],
                    $row['paid_amount'],
                    $row['remaining_amount'],
                    $row['days_overdue'],
                    $statusLabel,
                ]);
            }

            fputcsv($out, [
                'الإجمالي العام',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                $report['totals']['total_amount'],
                $report['totals']['total_paid'],
                $report['totals']['total_remaining'],
                '',
                '',
            ]);

            fclose($out);
        }, 'remaining_installments_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function remainingInstallmentsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $overdueOnly = $request->boolean('inst_overdue_only');
        $report = $this->reportService->getRemainingInstallmentsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->filled('inst_number') ? (int) $request->inst_number : null,
            $request->input('due_from') ?: null,
            $request->input('due_to') ?: null,
            $overdueOnly
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.remaining-installments-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'overdueOnly' => $overdueOnly,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('remaining_installments_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportRemainingByParentCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getRemainingByParentReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->filled('parent_min_remaining') ? (float) $request->parent_min_remaining : null,
            $request->boolean('parent_overdue_only'),
            $request->input('parent_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'ولي الأمر',
                'رقم الجوال',
                'عدد الأبناء',
                'الأبناء',
                'عدد الفواتير',
                'إجمالي المستحق',
                'إجمالي المدفوع',
                'إجمالي المتبقي',
                'المتأخر',
                'غير مستحق بعد',
                'أقرب استحقاق',
                'الأبناء المحجوبون',
            ]);

            foreach ($report['parents'] as $row) {
                $childrenNames = collect($row['children'])
                    ->map(fn ($c) => $c['student_name'] . ' (' . $c['grade_name'] . ')')
                    ->implode(' | ');
                fputcsv($out, [
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['children_count'],
                    $childrenNames,
                    $row['invoices_count'],
                    $row['total_billed'],
                    $row['total_paid'],
                    $row['total_remaining'],
                    $row['overdue_amount'],
                    $row['upcoming_amount'],
                    $row['next_due_date'] ?: '—',
                    $row['blocked_children_count'],
                ]);
            }

            fputcsv($out, [
                'الإجمالي العام',
                '',
                $report['totals']['children_count'],
                '',
                '',
                $report['totals']['total_billed'],
                $report['totals']['total_paid'],
                $report['totals']['total_remaining'],
                $report['totals']['total_overdue'],
                $report['totals']['upcoming_amount'],
                '',
                $report['totals']['blocked_children_count'],
            ]);

            fclose($out);
        }, 'remaining_by_parent_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function remainingByParentPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $overdueOnly = $request->boolean('parent_overdue_only');
        $report = $this->reportService->getRemainingByParentReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->filled('parent_min_remaining') ? (float) $request->parent_min_remaining : null,
            $overdueOnly,
            $request->input('parent_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.remaining-by-parent-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'overdueOnly' => $overdueOnly,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('remaining_by_parent_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportRemainingParentInstallmentsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getRemainingByParentInstallmentsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('pi_overdue_only'),
            $request->input('pi_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            $headers = ['ولي الأمر', 'رقم الجوال', 'الأبناء'];
            foreach ($report['installment_columns'] as $col) {
                $headers[] = $col['label'];
            }
            array_push($headers, 'إجمالي المتبقي', 'المتأخر', 'غير مستحق بعد', 'أقرب استحقاق');
            fputcsv($out, $headers);

            foreach ($report['parents'] as $row) {
                $childrenNames = collect($row['children'])
                    ->map(fn ($c) => $c['student_name'] . ' (' . $c['grade_name'] . ')')
                    ->implode(' | ');
                $line = [$row['parent_name'], $row['parent_phone'] ?: '—', $childrenNames];
                foreach ($report['installment_columns'] as $col) {
                    $line[] = $row['installment_breakdown'][$col['key']] ?? 0;
                }
                array_push($line, $row['total_remaining'], $row['overdue_amount'], $row['upcoming_amount'], $row['next_due_date'] ?: '—');
                fputcsv($out, $line);
            }

            $totalsLine = ['الإجمالي العام', '', $report['totals']['children_count'] . ' ابن'];
            foreach ($report['installment_columns'] as $col) {
                $totalsLine[] = $report['totals']['installment_totals'][$col['key']] ?? 0;
            }
            array_push($totalsLine, $report['totals']['total_remaining'], $report['totals']['total_overdue'], $report['totals']['upcoming_amount'], '');
            fputcsv($out, $totalsLine);

            fclose($out);
        }, 'remaining_parent_installments_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function remainingParentInstallmentsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $overdueOnly = $request->boolean('pi_overdue_only');
        $report = $this->reportService->getRemainingByParentInstallmentsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $overdueOnly,
            $request->input('pi_sort_dir', 'desc') === 'asc' ? 'asc' : 'desc'
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.remaining-parent-installments-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
            'overdueOnly' => $overdueOnly,
        ])
            ->format('a4')
            ->landscape()
            ->margins(8, 8, 15, 8)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('remaining_parent_installments_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportMissingFeesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getStudentsWithoutFeeItemsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('missing_fee_type_id') ? (int) $request->missing_fee_type_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('missing_transport_only')
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'ولي الأمر',
                'جوال ولي الأمر',
                'اشتراك النقل',
                'رقم الفاتورة',
                'الحالة',
            ]);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['transport_subscription'] ? 'مشترك' : 'غير مشترك',
                    $row['invoice_number'] ?: '—',
                    $row['missing_reason'] === 'no_invoice' ? 'بدون أي فاتورة' : 'فاتورة بدون البند المحدد',
                ]);
            }

            fclose($out);
        }, 'students_without_fees_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function missingFeesPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getStudentsWithoutFeeItemsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('missing_fee_type_id') ? (int) $request->missing_fee_type_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('missing_transport_only')
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.missing-fees-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('students_without_fees_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportParentStatementCsv(Request $request, User $parent): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->boolean('parent_statement_year_only') && $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : null;

        $statement = $this->ledgerService->getParentUnifiedStatement(
            $parent->id,
            $branchId,
            $academicYearId,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null
        );

        return response()->streamDownload(function () use ($statement) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ولي الأمر', $statement['parent']['name'], 'الجوال', $statement['parent']['phone'] ?: '—']);
            fputcsv($out, []);
            fputcsv($out, ['التاريخ', 'الابن / الطالب', 'الصف', 'نوع الحركة', 'البيان', 'مدين (+)', 'دائن (-)', 'الرصيد التراكمي']);

            fputcsv($out, ['', '', '', 'رصيد افتتاحي', 'الرصيد السابق قبل الفترة', '', '', $statement['opening_balance']]);

            foreach ($statement['entries'] as $entry) {
                fputcsv($out, [
                    $entry['entry_date'],
                    $entry['student_name'],
                    $entry['grade_name'],
                    $entry['entry_type'],
                    $entry['description'],
                    $entry['debit'] > 0 ? $entry['debit'] : '',
                    $entry['credit'] > 0 ? $entry['credit'] : '',
                    $entry['running_balance'],
                ]);
            }

            fputcsv($out, ['', '', '', 'الإجمالي / الختامي', '', $statement['total_debit'], $statement['total_credit'], $statement['closing_balance']]);
            fclose($out);
        }, 'parent_statement_' . $parent->id . '_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function parentStatementPdf(Request $request, User $parent)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->boolean('parent_statement_year_only') && $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;

        $statement = $this->ledgerService->getParentUnifiedStatement(
            $parent->id,
            $branchId,
            $academicYearId,
            $fromDate,
            $toDate
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.parent-statement', [
            'statement' => $statement,
            'design' => $design,
            'setting' => $setting,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('parent_statement_' . $parent->id . '_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportGeneralCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;

        $report = $this->reportService->getGeneralFinancialReport($branchId, $academicYearId, $fromDate, $toDate);
        $s = $report['summary'];

        return response()->streamDownload(function () use ($report, $s) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['الملخص المالي العام', 'القيمة']);
            fputcsv($out, ['عدد الفواتير النشطة', $s['invoices_count']]);
            fputcsv($out, ['عدد الطلاب المفوترين', $s['students_count']]);
            fputcsv($out, ['إجمالي الصافي المفوتر', $s['total_net']]);
            fputcsv($out, ['إجمالي الخصومات والمنح المعتمدة', $s['approved_discounts_total']]);
            fputcsv($out, ['إجمالي المحصّل من الفواتير', $s['total_paid']]);
            fputcsv($out, ['إجمالي المتبقي', $s['total_remaining']]);
            fputcsv($out, ['نسبة التحصيل %', $s['collection_rate']]);
            fputcsv($out, ['المحصّل خلال الفترة (سندات القبض)', $s['period_receipts_total']]);
            fputcsv($out, ['الاستردادات خلال الفترة', $s['period_refunds_total']]);
            fputcsv($out, ['إجمالي المتأخرات', $s['overdue_amount']]);
            fputcsv($out, ['إجمالي كفالات الجهات المانحة', $s['sponsored_total']]);
            fputcsv($out, ['المحصّل من الجهات المانحة', $s['sponsors_paid']]);
            fputcsv($out, ['المتبقي على الجهات المانحة', $s['sponsors_remaining']]);
            fputcsv($out, []);

            fputcsv($out, ['الصف الدراسي', 'عدد الفواتير', 'إجمالي الصافي', 'الخصومات', 'المحصّل', 'المتبقي', 'نسبة التحصيل %']);
            foreach ($report['by_grade'] as $row) {
                fputcsv($out, [
                    $row['grade_name'],
                    $row['invoices_count'],
                    $row['total_net'],
                    $row['total_discount'],
                    $row['total_paid'],
                    $row['total_remaining'],
                    $row['collection_rate'],
                ]);
            }
            fputcsv($out, []);

            fputcsv($out, ['بند الرسوم', 'عدد البنود', 'الإجمالي', 'النسبة %']);
            foreach ($report['by_fee_item'] as $row) {
                fputcsv($out, [
                    $row['fee_type_name'],
                    $row['items_count'],
                    $row['total_amount'],
                    $row['share_percent'],
                ]);
            }

            fclose($out);
        }, 'general_financial_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function generalPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;

        $report = $this->reportService->getGeneralFinancialReport($branchId, $academicYearId, $fromDate, $toDate);
        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($academicYearId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.general-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('general_financial_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function saveRevenueBudgets(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'budgets' => ['required', 'array', 'min:1'],
            'budgets.*.fee_type_id' => ['nullable', 'integer', 'exists:fee_types,id'],
            'budgets.*.target_amount' => ['required', 'numeric', 'min:0'],
            'budgets.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $academicYearId = (int) $validated['academic_year_id'];
        $actorId = auth()->id();

        foreach ($validated['budgets'] as $row) {
            $feeTypeId = isset($row['fee_type_id']) && $row['fee_type_id'] !== '' ? (int) $row['fee_type_id'] : null;
            $targetAmount = round((float) $row['target_amount'], 2);
            $notes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null;

            $existing = FinanceRevenueBudget::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('academic_year_id', $academicYearId)
                ->when(
                    $feeTypeId !== null,
                    fn ($q) => $q->where('fee_type_id', $feeTypeId),
                    fn ($q) => $q->whereNull('fee_type_id')
                )
                ->first();

            if ($existing) {
                $existing->update([
                    'target_amount' => $targetAmount,
                    'notes' => $notes,
                    'updated_by' => $actorId,
                ]);
            } else {
                FinanceRevenueBudget::withoutGlobalScope('branch_isolation')->create([
                    'branch_id' => $branchId,
                    'academic_year_id' => $academicYearId,
                    'fee_type_id' => $feeTypeId,
                    'target_amount' => $targetAmount,
                    'notes' => $notes,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);
            }
        }

        return redirect()->back()->with('success', 'تم حفظ الموازنة المستهدفة لبنود الرسوم بنجاح.');
    }

    public function exportRevenueBudgetCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getRevenueBudgetReport($branchId, $academicYearId);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['بند الرسوم', 'الكود', 'المستهدف (الموازنة)', 'المفوتر فعلياً', 'المحصّل فعلياً', 'الانحراف', 'نسبة التحقق %', 'ملاحظات']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['fee_type_name'],
                    $row['fee_type_code'],
                    $row['target_amount'],
                    $row['billed_amount'],
                    $row['collected_amount'],
                    $row['variance_vs_target'],
                    $row['achievement_rate'],
                    $row['notes'],
                ]);
            }
            $t = $report['totals'];
            fputcsv($out, ['الإجمالي', '', $t['target_total'], $t['billed_total'], $t['collected_total'], $t['variance_total'], $t['achievement_rate'], '']);
            fclose($out);
        }, 'revenue_budget_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function revenueBudgetPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getRevenueBudgetReport($branchId, $academicYearId);
        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($academicYearId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.revenue-budget-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('revenue_budget_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportCashFlowBudgetCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getCashFlowBudgetReport($branchId, $academicYearId);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الشهر', 'عدد الأقساط', 'المتوقع تحصيله', 'عدد السندات', 'المحصّل', 'الاستردادات', 'صافي الفعلي', 'الفجوة الشهرية', 'نسبة التحقق %', 'المتوقع التراكمي', 'الفعلي التراكمي', 'الانحراف التراكمي']);
            foreach ($report['months'] as $row) {
                fputcsv($out, [
                    $row['month'],
                    $row['installments_count'],
                    $row['expected_amount'],
                    $row['receipts_count'],
                    $row['receipts_amount'],
                    $row['refunds_amount'],
                    $row['actual_net'],
                    $row['variance'],
                    $row['achievement_rate'],
                    $row['cumulative_expected'],
                    $row['cumulative_actual'],
                    $row['cumulative_variance'],
                ]);
            }
            $t = $report['totals'];
            fputcsv($out, ['الإجمالي', '', $t['expected_total'], '', $t['receipts_total'], $t['refunds_total'], $t['actual_net_total'], $t['variance_total'], $t['achievement_rate'], '', '', '']);
            fclose($out);
        }, 'cashflow_budget_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function cashFlowBudgetPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getCashFlowBudgetReport($branchId, $academicYearId);
        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($academicYearId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.cashflow-budget-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('cashflow_budget_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportDiscountsBudgetCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getDiscountsAndSponsorsBudgetReport($branchId, $academicYearId);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['قاعدة / عنوان الخصم', 'العدد', 'إجمالي الخصم', 'النسبة من الخصومات %']);
            foreach ($report['discounts_by_rule'] as $row) {
                fputcsv($out, [$row['rule_name'], $row['discounts_count'], $row['total_amount'], $row['share_percent']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['الجهة المانحة', 'الكود', 'الطلاب', 'السقف السنوي', 'الكفالات الممنوحة', 'المحصّل', 'المتبقي', 'المتاح من السقف', 'نسبة الاستهلاك %']);
            foreach ($report['sponsors'] as $sp) {
                fputcsv($out, [
                    $sp['name'],
                    $sp['code'] ?? '',
                    $sp['students_count'],
                    $sp['annual_budget_cap'] ?? '',
                    $sp['sponsored_amount'],
                    $sp['paid_amount'],
                    $sp['remaining_amount'],
                    $sp['budget_remaining'] ?? '',
                    $sp['utilization_percent'] ?? '',
                ]);
            }
            fclose($out);
        }, 'discounts_sponsors_budget_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function discountsBudgetPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getDiscountsAndSponsorsBudgetReport($branchId, $academicYearId);
        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($academicYearId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-budget-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_sponsors_budget_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportBatchStatementsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getBatchStudentStatementsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('batch_with_balance_only')
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'اسم المستخدم', 'الصف', 'الشعبة', 'ولي الأمر', 'الهاتف', 'عدد الفواتير', 'الصافي', 'الخصومات', 'المدفوع', 'المتبقي', 'الحجب المالي']);
            foreach ($report['students'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['invoices_count'],
                    $row['total_net'],
                    $row['total_discount'],
                    $row['total_paid'],
                    $row['total_remaining'],
                    $row['is_result_blocked'] ? 'محجوب' : 'غير محجوب',
                ]);
            }
            fclose($out);
        }, 'batch_student_statements_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function batchStatementsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getBatchStudentStatementsReport(
            $branchId,
            $academicYearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('batch_with_balance_only')
        );
        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($academicYearId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.batch-statements-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('batch_student_statements_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportCreditBalancesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getStudentCreditBalancesReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'اسم المستخدم', 'الصف', 'الشعبة', 'ولي الأمر', 'الهاتف', 'رصيد الدفتر', 'مبلغ الفائض الدائن', 'تاريخ آخر حركة', 'البيان']);
            foreach ($report['students'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'] ?: '—',
                    $row['running_balance'],
                    $row['credit_amount'],
                    $row['last_entry_date'],
                    $row['last_description'],
                ]);
            }
            fclose($out);
        }, 'student_credit_balances_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function creditBalancesPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getStudentCreditBalancesReport(
            $branchId,
            $academicYearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null
        );
        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($academicYearId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.credit-balances-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('student_credit_balances_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportCollectorStatementCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getCollectorCustodyStatementReport(
            $branchId,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['المحصّل', 'عدد السندات', 'مقبوضات نقدية', 'مقبوضات غير نقدية', 'إجمالي المقبوضات', 'الاستردادات', 'الصافي', 'المرحّل للصندوق', 'العهدة المفتوحة']);
            foreach ($report['collectors'] as $c) {
                fputcsv($out, [
                    $c['collector_name'],
                    $c['vouchers_count'],
                    $c['cash_receipts'],
                    $c['non_cash_receipts'],
                    $c['total_receipts'],
                    $c['total_refunds'],
                    $c['net_total'],
                    $c['posted_amount'],
                    $c['open_custody_amount'],
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, ['رقم السند', 'التاريخ', 'المحصّل', 'الطالب', 'النوع', 'طريقة الدفع', 'المبلغ', 'الترحيل للصندوق', 'المرجع']);
            foreach ($report['vouchers'] as $v) {
                fputcsv($out, [
                    $v['receipt_number'],
                    $v['payment_date'],
                    $v['collector_name'],
                    $v['student_name'],
                    $v['direction'],
                    $v['payment_method'],
                    $v['amount'],
                    $v['is_posted'] ? 'مرحّل' : 'مفتوح (بعهدة المحصل)',
                    $v['reference_no'],
                ]);
            }
            fclose($out);
        }, 'collector_custody_statement_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function collectorStatementPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $collectorId = $request->filled('received_by') ? (int) $request->received_by : null;

        $report = $this->reportService->getCollectorCustodyStatementReport($branchId, $fromDate, $toDate, $collectorId);
        $collector = $collectorId
            ? User::withoutGlobalScope('branch_isolation')->find($collectorId)
            : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.collector-statement-report', [
            'report' => $report,
            'collector' => $collector,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('collector_custody_statement_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportBankStatementCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getBankReconciliationStatementReport(
            $branchId,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $request->input('bank_name') ?: null,
            $request->input('payment_method') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['اسم البنك', 'عدد العمليات', 'الوارد', 'الاستردادات', 'الصافي']);
            foreach ($report['banks'] as $b) {
                fputcsv($out, [$b['bank_name'], $b['transactions_count'], $b['inflow_total'], $b['outflow_total'], $b['net_total']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['التاريخ', 'رقم السند', 'الطالب', 'البنك', 'الطريقة', 'رقم المرجع', 'النوع', 'المبلغ', 'الترحيل', 'المحصّل']);
            foreach ($report['transactions'] as $tr) {
                fputcsv($out, [
                    $tr['payment_date'],
                    $tr['receipt_number'],
                    $tr['student_name'],
                    $tr['bank_name'],
                    $tr['payment_method'],
                    $tr['reference_no'],
                    $tr['direction'],
                    $tr['amount'],
                    $tr['is_posted'] ? 'مرحّل' : 'مفتوح',
                    $tr['collector_name'],
                ]);
            }
            fclose($out);
        }, 'bank_reconciliation_statement_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function bankStatementPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $bankName = trim((string) $request->input('bank_name', ''));
        $paymentMethod = $request->input('payment_method') ?: null;

        $report = $this->reportService->getBankReconciliationStatementReport(
            $branchId,
            $fromDate,
            $toDate,
            $bankName ?: null,
            $paymentMethod
        );
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.bank-statement-report', [
            'report' => $report,
            'bankName' => $bankName ?: null,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('bank_reconciliation_statement_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportDiscountsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getDiscountsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null
        );

        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];

        return response()->streamDownload(function () use ($report, $statusLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'الطالب',
                'الرقم الأكاديمي',
                'الصف',
                'الشعبة',
                'رقم الفاتورة',
                'القاعدة / البند',
                'العنوان',
                'النوع',
                'القيمة',
                'مبلغ الخصم',
                'الحالة',
                'مقدم الطلب',
                'المعتمد',
                'السبب',
                'التاريخ',
            ]);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['invoice_number'],
                    $row['rule_name'],
                    $row['title'],
                    $row['type'] === 'percentage' ? 'نسبة %' : 'مبلغ ثابت',
                    $row['value'],
                    number_format((float) $row['calculated_amount'], 2, '.', ''),
                    $statusLabels[$row['status']] ?? $row['status'],
                    $row['requested_by_name'],
                    $row['approved_by_name'],
                    $row['reason'],
                    $row['date'],
                ]);
            }

            fclose($out);
        }, 'discounts_report_' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function discountsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;

        $report = $this->reportService->getDiscountsReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $fromDate,
            $toDate
        );

        $academicYear = $yearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId)
            : null;

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-report', [
            'report' => $report,
            'academicYear' => $academicYear,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportDiscountsSummaryCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getDiscountsSummaryReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'الرقم الأكاديمي', 'الصف', 'الشعبة', 'قبل الخصم', 'مبالغ مقطوعة', 'تخفيضات نسب', 'إجمالي الخصم', 'النسبة الفعلية %', 'الصافي بعد الخصم']);
            foreach ($report['students'] as $s) {
                fputcsv($out, [
                    $s['student_name'],
                    $s['username'],
                    $s['grade_name'],
                    $s['division_name'],
                    number_format((float) $s['gross_total'], 2, '.', ''),
                    number_format((float) $s['fixed_total'], 2, '.', ''),
                    number_format((float) $s['percentage_total'], 2, '.', ''),
                    number_format((float) $s['total_discounts'], 2, '.', ''),
                    $s['effective_percent'],
                    number_format((float) $s['net_total'], 2, '.', ''),
                ]);
            }
            fclose($out);
        }, 'discounts_summary_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function discountsSummaryPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $report = $this->reportService->getDiscountsSummaryReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $fromDate,
            $toDate
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-summary-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_summary_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportFixedDiscountsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getFixedDiscountsDetailedReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null
        );
        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];

        return response()->streamDownload(function () use ($report, $statusLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'الصف', 'الشعبة', 'رقم الفاتورة', 'قبل الخصم', 'القاعدة / العنوان', 'المبلغ المقطوع', 'النسبة المكافئة %', 'الحالة', 'السبب', 'التاريخ']);
            foreach ($report['rows'] as $r) {
                fputcsv($out, [
                    $r['student_name'],
                    $r['grade_name'],
                    $r['division_name'],
                    $r['invoice_number'],
                    number_format((float) $r['invoice_subtotal'], 2, '.', ''),
                    $r['rule_name'],
                    number_format((float) $r['fixed_amount'], 2, '.', ''),
                    $r['effective_percent'],
                    $statusLabels[$r['status']] ?? $r['status'],
                    $r['reason'],
                    $r['date'],
                ]);
            }
            fclose($out);
        }, 'discounts_fixed_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function fixedDiscountsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $report = $this->reportService->getFixedDiscountsDetailedReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $fromDate,
            $toDate
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-fixed-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_fixed_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportPercentageDiscountsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getPercentageDiscountsDetailedReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $request->filled('discount_percent') ? (float) $request->discount_percent : null
        );
        $statusLabels = ['approved' => 'معتمد', 'pending' => 'بانتظار الاعتماد', 'rejected' => 'مرفوض / ملغى'];

        return response()->streamDownload(function () use ($report, $statusLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'الصف', 'الشعبة', 'رقم الفاتورة', 'الوعاء الخاضع', 'النسبة %', 'مبلغ الخصم', 'الصافي', 'القاعدة', 'الحالة', 'التاريخ']);
            foreach ($report['rows'] as $r) {
                fputcsv($out, [
                    $r['student_name'],
                    $r['grade_name'],
                    $r['division_name'],
                    $r['invoice_number'],
                    number_format((float) $r['base_amount'], 2, '.', ''),
                    $r['percent'],
                    number_format((float) $r['calculated_amount'], 2, '.', ''),
                    number_format((float) $r['invoice_net_total'], 2, '.', ''),
                    $r['rule_name'],
                    $statusLabels[$r['status']] ?? $r['status'],
                    $r['date'],
                ]);
            }
            fclose($out);
        }, 'discounts_percentage_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function percentageDiscountsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $report = $this->reportService->getPercentageDiscountsDetailedReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $fromDate,
            $toDate,
            $request->filled('discount_percent') ? (float) $request->discount_percent : null
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-percentage-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_percentage_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportPercentageVariancesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $onlyVariances = $request->has('only_variances') ? $request->boolean('only_variances') : true;
        $report = $this->reportService->getPercentageDiscountVariancesReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $onlyVariances
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'رقم الفاتورة', 'القاعدة', 'الوعاء الخاضع', 'النسبة المطبّقة %', 'النسبة القياسية %', 'المبلغ المتوقع', 'المبلغ الفعلي', 'الفارق', 'التصنيف', 'التاريخ']);
            foreach ($report['rows'] as $r) {
                fputcsv($out, [
                    $r['student_name'],
                    $r['invoice_number'],
                    $r['rule_name'],
                    number_format((float) $r['base_amount'], 2, '.', ''),
                    $r['applied_rate'],
                    $r['rule_rate'] ?? '—',
                    number_format((float) $r['expected_amount'], 2, '.', ''),
                    number_format((float) $r['actual_amount'], 2, '.', ''),
                    number_format((float) $r['variance_amount'], 2, '.', ''),
                    $r['variance_label'],
                    $r['date'],
                ]);
            }
            fclose($out);
        }, 'discounts_variances_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function percentageVariancesPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $onlyVariances = $request->has('only_variances') ? $request->boolean('only_variances') : true;
        $report = $this->reportService->getPercentageDiscountVariancesReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('discount_status') ?: null,
            $request->filled('discount_rule_id') ? (int) $request->discount_rule_id : null,
            $fromDate,
            $toDate,
            $onlyVariances
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-variances-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_variances_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportDiscountsDigestSummaryCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getDiscountsDigestSummaryReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['التصنيف', 'الطلاب', 'عدد التخفيضات', 'مبالغ مقطوعة', 'تخفيضات نسب', 'إجمالي المعتمد', 'المعلق', 'المرفوض', 'الحصة %']);
            foreach ($report['by_kind'] as $k) {
                fputcsv($out, [
                    $k['kind_label'],
                    $k['students_count'],
                    $k['discounts_count'],
                    number_format((float) $k['fixed_amount'], 2, '.', ''),
                    number_format((float) $k['percentage_amount'], 2, '.', ''),
                    number_format((float) $k['approved_amount'], 2, '.', ''),
                    number_format((float) $k['pending_amount'], 2, '.', ''),
                    number_format((float) $k['rejected_amount'], 2, '.', ''),
                    $k['share_percent'],
                ]);
            }
            fclose($out);
        }, 'discounts_digest_summary_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function discountsDigestSummaryPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $report = $this->reportService->getDiscountsDigestSummaryReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $fromDate,
            $toDate
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-digest-summary-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_digest_summary_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportDiscountsDigestDetailedCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getDiscountsDigestDetailedReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الصف', 'الشعبة', 'الطلاب المفوترون', 'الحاصلون على تخفيض', 'التغطية %', 'قبل الخصم', 'مقطوع معتمد', 'نسب معتمدة', 'إجمالي المعتمد', 'المعلق', 'الصافي', 'نسبة الخصم %']);
            foreach ($report['by_division'] as $row) {
                fputcsv($out, [
                    $row['grade_name'],
                    $row['division_name'],
                    $row['billed_students_count'],
                    $row['discounted_students_count'],
                    $row['coverage_percent'],
                    number_format((float) $row['gross_billed'], 2, '.', ''),
                    number_format((float) $row['fixed_approved'], 2, '.', ''),
                    number_format((float) $row['percentage_approved'], 2, '.', ''),
                    number_format((float) $row['approved_total'], 2, '.', ''),
                    number_format((float) $row['pending_total'], 2, '.', ''),
                    number_format((float) $row['net_after_discounts'], 2, '.', ''),
                    $row['effective_percent'],
                ]);
            }
            fclose($out);
        }, 'discounts_digest_detailed_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function discountsDigestDetailedPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $report = $this->reportService->getDiscountsDigestDetailedReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $fromDate,
            $toDate
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.discounts-digest-detailed-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('discounts_digest_detailed_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportStudentsWithoutDiscountsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->reportService->getStudentsWithoutDiscountsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $request->boolean('exclude_pending')
        );

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'الرقم الأكاديمي', 'الصف', 'الشعبة', 'ولي الأمر', 'الجوال', 'الفواتير', 'الإجمالي', 'المدفوع', 'المتبقي', 'طلب خصم معلق']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['username'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'],
                    $row['invoice_numbers'],
                    number_format((float) $row['gross_total'], 2, '.', ''),
                    number_format((float) $row['paid_total'], 2, '.', ''),
                    number_format((float) $row['remaining_balance'], 2, '.', ''),
                    $row['has_pending_discount'] ? 'نعم' : 'لا',
                ]);
            }
            fclose($out);
        }, 'students_without_discounts_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function studentsWithoutDiscountsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $excludePending = $request->boolean('exclude_pending');
        $report = $this->reportService->getStudentsWithoutDiscountsReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $excludePending
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.students-without-discounts-report', compact('report', 'academicYear', 'excludePending', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('students_without_discounts_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportBranchesComparisonCsv(Request $request): StreamedResponse
    {
        abort_unless(
            $this->canSwitchFinanceBranches() || auth()->user()?->hasPermission(FinancePermissions::VIEW_BRANCHES_COMPARISON),
            403
        );

        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getExecutiveBranchesComparison($yearId);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الفرع', 'السنة الدراسية', 'المفوتر الصافي', 'الخصومات', 'المحصّل', 'المتبقي', 'المتأخر', 'نسبة التحصيل %', 'طلاب محجوبون', 'تحويلات معلقة', 'خصومات معلقة']);
            foreach ($report['branches'] as $row) {
                fputcsv($out, [
                    $row['branch_name'],
                    $row['academic_year_name'],
                    number_format((float) $row['total_billed'], 2, '.', ''),
                    number_format((float) $row['total_discounts'], 2, '.', ''),
                    number_format((float) $row['total_collected'], 2, '.', ''),
                    number_format((float) $row['total_remaining'], 2, '.', ''),
                    number_format((float) $row['total_overdue'], 2, '.', ''),
                    number_format((float) $row['collection_rate'], 2, '.', ''),
                    $row['blocked_students_count'],
                    $row['pending_transfers_count'],
                    $row['pending_discounts_count'],
                ]);
            }
            $gt = $report['grand_totals'];
            fputcsv($out, [
                'الإجمالي الكلي',
                $report['academic_year_name'] ?? 'جميع الأعوام',
                number_format((float) $gt['total_billed'], 2, '.', ''),
                number_format((float) $gt['total_discounts'], 2, '.', ''),
                number_format((float) $gt['total_collected'], 2, '.', ''),
                number_format((float) $gt['total_remaining'], 2, '.', ''),
                number_format((float) $gt['total_overdue'], 2, '.', ''),
                number_format((float) $gt['collection_rate'], 2, '.', ''),
                $gt['blocked_students_count'],
                $gt['pending_transfers_count'],
                $gt['pending_discounts_count'],
            ]);
            fclose($out);
        }, 'branches_comparison_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function branchesComparisonPdf(Request $request)
    {
        abort_unless(
            $this->canSwitchFinanceBranches() || auth()->user()?->hasPermission(FinancePermissions::VIEW_BRANCHES_COMPARISON),
            403
        );

        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $report = $this->reportService->getExecutiveBranchesComparison($yearId);
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.branches-comparison-report', compact('report', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('branches_comparison_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportVoidedRefundsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $recordType = (string) $request->input('audit_record_type', 'all');
        $report = $this->reportService->getVoidedAndRefundsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $recordType !== 'all' ? $recordType : null,
            $request->input('payment_method') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null
        );

        $dirLabels = ['payment' => 'قبض', 'refund' => 'استرداد', 'credit_note' => 'إشعار دائن'];
        $statusLabels = ['draft' => 'مسودة', 'posted' => 'مرحّل', 'voided' => 'ملغى'];
        $methodLabels = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'pos_card' => 'بطاقة / POS', 'cheque' => 'شيك', 'online' => 'إلكتروني'];

        return response()->streamDownload(function () use ($report, $dirLabels, $statusLabels, $methodLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['رقم السند', 'الطالب', 'الرقم الأكاديمي', 'النوع', 'الحالة', 'طريقة الدفع', 'المبلغ', 'تاريخ السند', 'المحصّل', 'ألغي بواسطة', 'تاريخ الإلغاء', 'السبب / الملاحظات']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['receipt_number'],
                    $row['student_name'],
                    $row['student_number'],
                    $dirLabels[$row['direction']] ?? $row['direction'],
                    $statusLabels[$row['status']] ?? $row['status'],
                    $methodLabels[$row['payment_method']] ?? $row['payment_method'],
                    number_format((float) $row['amount'], 2, '.', ''),
                    $row['payment_date'],
                    $row['received_by_name'],
                    $row['voided_by_name'],
                    $row['voided_at'],
                    trim(($row['void_reason'] ?: '') . ($row['notes'] ? ' | ' . $row['notes'] : ''), ' |'),
                ]);
            }
            fclose($out);
        }, 'voided_refunds_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function voidedRefundsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $recordType = (string) $request->input('audit_record_type', 'all');
        $report = $this->reportService->getVoidedAndRefundsReport(
            $branchId,
            $yearId,
            $fromDate,
            $toDate,
            $recordType !== 'all' ? $recordType : null,
            $request->input('payment_method') ?: null,
            $request->filled('received_by') ? (int) $request->received_by : null
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.voided-refunds-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'recordType', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('voided_refunds_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportTransfersCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $transferType = (string) $request->input('transfer_type', 'all');
        $transferStatus = (string) $request->input('transfer_status', 'all');
        $reviewStatus = (string) $request->input('transfer_review_status', 'all');
        $report = $this->reportService->getTransferVouchersReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->input('from_date') ?: null,
            $request->input('to_date') ?: null,
            $transferType !== 'all' ? $transferType : null,
            $transferStatus !== 'all' ? $transferStatus : null,
            $reviewStatus !== 'all' ? $reviewStatus : null
        );

        $typeLabels = ['remaining_fees' => 'تحويل رسوم متبقية', 'paid_amount' => 'تحويل مبلغ مدفوع'];
        $statusLabels = ['posted' => 'مرحّل', 'reversed' => 'معكوس'];
        $reviewLabels = ['unreviewed' => 'غير مراجع', 'reviewed' => 'مراجع', 'flagged' => 'معلّم'];

        return response()->streamDownload(function () use ($report, $typeLabels, $statusLabels, $reviewLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['رقم السند', 'نوع التحويل', 'التاريخ', 'من الطالب', 'الفاتورة المصدر', 'إلى الطالب', 'الفاتورة الهدف', 'المبلغ', 'الحالة', 'المراجعة', 'المنشئ', 'المراجع', 'السبب', 'سبب العكس']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['voucher_number'],
                    $typeLabels[$row['transfer_type']] ?? $row['transfer_type'],
                    $row['transfer_date'],
                    $row['source_student_name'],
                    $row['source_invoice_number'],
                    $row['target_student_name'],
                    $row['target_invoice_number'],
                    number_format((float) $row['amount'], 2, '.', ''),
                    $statusLabels[$row['status']] ?? $row['status'],
                    $reviewLabels[$row['review_status']] ?? $row['review_status'],
                    $row['created_by_name'],
                    $row['reviewed_by_name'],
                    $row['reason'],
                    $row['reversal_reason'],
                ]);
            }
            fclose($out);
        }, 'transfer_vouchers_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function transfersPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $fromDate = $request->input('from_date') ?: null;
        $toDate = $request->input('to_date') ?: null;
        $transferType = (string) $request->input('transfer_type', 'all');
        $transferStatus = (string) $request->input('transfer_status', 'all');
        $reviewStatus = (string) $request->input('transfer_review_status', 'all');
        $report = $this->reportService->getTransferVouchersReport(
            $branchId,
            $yearId,
            $fromDate,
            $toDate,
            $transferType !== 'all' ? $transferType : null,
            $transferStatus !== 'all' ? $transferStatus : null,
            $reviewStatus !== 'all' ? $reviewStatus : null
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.transfers-report', compact('report', 'academicYear', 'fromDate', 'toDate', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('transfer_vouchers_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportFinancialHoldsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $holdStatus = (string) $request->input('hold_status', 'all');
        $report = $this->reportService->getFinancialHoldsReport(
            $branchId,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $holdStatus !== 'all' ? $holdStatus : null
        );

        $statusLabels = [
            'blocked' => 'محجوب حالياً',
            'active_override' => 'استثناء ساري',
            'expired_override' => 'استثناء منتهي',
        ];

        return response()->streamDownload(function () use ($report, $statusLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الطالب', 'الرقم الأكاديمي', 'الصف', 'الشعبة', 'ولي الأمر', 'الجوال', 'الحالة', 'المتأخر', 'المتبقي الكلي', 'مانح الاستثناء', 'ينتهي في', 'سبب الاستثناء']);
            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['student_name'],
                    $row['student_number'],
                    $row['grade_name'],
                    $row['division_name'],
                    $row['parent_name'],
                    $row['parent_phone'],
                    $statusLabels[$row['hold_status']] ?? $row['hold_status'],
                    number_format((float) $row['overdue_amount'], 2, '.', ''),
                    number_format((float) $row['remaining_balance'], 2, '.', ''),
                    $row['override_by_name'],
                    $row['override_until'],
                    $row['override_reason'],
                ]);
            }
            fclose($out);
        }, 'financial_holds_' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function financialHoldsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $yearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $holdStatus = (string) $request->input('hold_status', 'all');
        $report = $this->reportService->getFinancialHoldsReport(
            $branchId,
            $yearId,
            $request->filled('grade_id') ? (int) $request->grade_id : null,
            $request->filled('division_id') ? (int) $request->division_id : null,
            $holdStatus !== 'all' ? $holdStatus : null
        );
        $academicYear = $yearId ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($yearId) : null;
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.financial-holds-report', compact('report', 'academicYear', 'holdStatus', 'design', 'setting'))
            ->format('a4')->landscape()->margins(10, 10, 15, 10)->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('financial_holds_' . now()->format('Y-m-d') . '.pdf');
    }
}
