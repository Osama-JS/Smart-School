<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\FeeType;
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
use Carbon\Carbon;
use Illuminate\Http\Request;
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
        $activeTab = $request->input('tab', 'collection');

        $collectionReport = $this->reportService->getCollectionReport(
            $branchId,
            $fromDate ?: null,
            $toDate ?: null,
            $paymentMethod ?: null,
            $receivedBy
        );

        $agingReport = $this->reportService->getAgingReport($branchId, $selectedYearId, $gradeId);

        $nonPayersReport = $this->reportService->getNonPayersReport(
            $branchId,
            $selectedYearId,
            $gradeId,
            $divisionId,
            $overdueOnly
        );

        $movementsReport = $this->reportService->getStudentMovementsReport(
            $branchId,
            $selectedYearId,
            $fromDate ?: null,
            $toDate ?: null,
            $gradeId,
            $divisionId,
            $nonZeroOnly
        );

        $cashboxReport = $this->reportService->getCashboxMovementReport(
            $branchId,
            $fromDate ?: null,
            $toDate ?: null,
            $paymentMethod ?: null,
            $receivedBy,
            $includeDrafts
        );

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

        $byFeeItemReport = $this->reportService->getByFeeItemReport(
            $branchId,
            $selectedYearId,
            $feeTypeId,
            $gradeId,
            $divisionId
        );

        $detailedTuitionReport = $this->reportService->getDetailedTuitionReport(
            $branchId,
            $selectedYearId,
            $gradeId,
            $divisionId,
            $invoiceStatus ?: null
        );

        $remainingFeesReport = $this->reportService->getRemainingFeesReport(
            $branchId,
            $selectedYearId,
            $gradeId,
            $divisionId,
            $minRemaining,
            $remainingOverdueOnly,
            $remainingSortDir
        );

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

        $remainingByParentReport = $this->reportService->getRemainingByParentReport(
            $branchId,
            $selectedYearId,
            $gradeId,
            $divisionId,
            $parentMinRemaining,
            $parentOverdueOnly,
            $parentSortDir
        );

        $remainingParentInstallmentsReport = $this->reportService->getRemainingByParentInstallmentsReport(
            $branchId,
            $selectedYearId,
            $gradeId,
            $divisionId,
            $piOverdueOnly,
            $piSortDir
        );

        $missingFeesReport = $this->reportService->getStudentsWithoutFeeItemsReport(
            $branchId,
            $selectedYearId,
            $missingFeeTypeId,
            $gradeId,
            $divisionId,
            $missingTransportOnly
        );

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

        $accountStatement = null;
        $selectedStatementStudent = null;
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
            }
        }

        // Unified Parent Statement dropdown (parents who have at least one child in this branch)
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

        $parentAccountStatement = null;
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

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Reports/Index', [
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
                'tab' => $activeTab,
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

            foreach ($report['payments'] as $p) {
                fputcsv($out, [
                    $p->receipt_number,
                    $p->payment_date?->toDateString(),
                    $p->student?->user?->name ?? '—',
                    $p->direction,
                    $p->payment_method,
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
            ->download('aging_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function remindOverdue(Request $request, AutomaticNotificationService $autoNotify)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'min_days_overdue' => ['nullable', 'integer', 'min:1', 'max:365'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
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
            ->margins(10, 10, 12, 10)
            ->download('non_payers_report_' . now()->format('Y-m-d') . '.pdf');
    }

    public function remindNonPayers(Request $request, AutomaticNotificationService $autoNotify)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(8, 8, 10, 8)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(8, 8, 10, 8)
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
            ->margins(10, 10, 12, 10)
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
            ->margins(10, 10, 12, 10)
            ->download('parent_statement_' . $parent->id . '_' . now()->format('Y-m-d') . '.pdf');
    }
}
