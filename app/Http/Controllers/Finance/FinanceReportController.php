<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\AutomaticNotificationService;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceSettingsService;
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
        private readonly FinanceSettingsService $settingsService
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

        $collectionReport = $this->reportService->getCollectionReport(
            $branchId,
            $fromDate ?: null,
            $toDate ?: null,
            $paymentMethod ?: null,
            $receivedBy
        );

        $agingReport = $this->reportService->getAgingReport($branchId, $selectedYearId, $gradeId);

        $grades = Grade::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name')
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
            'setting' => $setting,
            'academicYears' => $academicYears,
            'grades' => $grades,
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
}
