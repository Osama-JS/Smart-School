<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\FinanceVoucherDateLog;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\VoucherDateMonitorService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;

class FinanceVoucherDateController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly VoucherDateMonitorService $monitorService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $filters = [
            'branch_id' => $branchId,
            'anomaly' => $request->input('anomaly', ''),
            'from_date' => $request->input('from_date', ''),
            'to_date' => $request->input('to_date', ''),
            'received_by' => $request->input('received_by', ''),
            'search' => $request->input('search', ''),
            'tab' => $request->input('tab', 'monitor'),
        ];

        $report = $this->monitorService->getMonitorReport($branchId, $filters);

        $auditLogs = FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')
            ->with([
                'payment:id,receipt_number,student_id,amount,payment_method,status',
                'payment.student.user:id,name',
                'changedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'logs_page')
            ->withQueryString();

        $cashierIds = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->whereNotNull('received_by')
            ->distinct()
            ->pluck('received_by');

        $cashiers = User::withoutGlobalScope('branch_isolation')
            ->whereIn('id', $cashierIds)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Payments/DateMonitor', [
            'report' => $report,
            'auditLogs' => $auditLogs,
            'cashiers' => $cashiers,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'filters' => $filters,
        ]);
    }

    public function changeDate(Request $request, StudentPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        $validated = $request->validate([
            'new_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $log = $this->monitorService->changePaymentDate(
                $payment,
                $validated['new_date'],
                auth()->id(),
                $validated['reason'],
                $request->ip()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "تم تعديل تاريخ السند ({$payment->receipt_number}) من {$log->old_date->format('Y-m-d')} إلى {$log->new_date->format('Y-m-d')} ومزامنة دفتر الأستاذ."
        );
    }

    public function bulkChangeDate(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'payment_ids' => ['required', 'array', 'min:1'],
            'payment_ids.*' => ['integer'],
            'new_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $res = $this->monitorService->bulkChangePaymentDates(
            $validated['payment_ids'],
            $validated['new_date'],
            auth()->id(),
            $validated['reason'],
            $branchId,
            $request->ip()
        );

        $msg = "تم تعديل تاريخ {$res['updated_count']} سند وتخطي {$res['skipped_count']} سند.";
        if ($res['updated_count'] === 0 && !empty($res['errors'])) {
            return redirect()->back()->with('error', $msg . ' (' . $res['errors'][0] . ')');
        }

        return redirect()->back()->with('success', $msg);
    }

    public function auditPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $report = $this->monitorService->getMonitorReport($branchId, [
            'from_date' => $request->input('from_date', ''),
            'to_date' => $request->input('to_date', ''),
            'anomaly' => $request->input('anomaly', ''),
        ]);

        $auditLogs = FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')
            ->with([
                'payment:id,receipt_number,student_id,amount',
                'payment.student.user:id,name',
                'changedBy:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($request->filled('from_date'), fn ($q) => $q->whereDate('created_at', '>=', $request->from_date))
            ->when($request->filled('to_date'), fn ($q) => $q->whereDate('created_at', '<=', $request->to_date))
            ->orderByDesc('id')
            ->take(200)
            ->get();

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.voucher-date-audit', [
            'design' => $design,
            'setting' => $setting,
            'kpis' => $report['kpis'],
            'auditLogs' => $auditLogs,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 12, 10)
            ->download('voucher_date_audit_' . now()->format('Y-m-d') . '.pdf');
    }
}
