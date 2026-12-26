<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\VoucherDateMonitorService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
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

        $auditLogs = $this->monitorService->buildAuditLogsQuery($branchId, $filters)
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

        $user = auth()->user();
        $can = [
            'edit_dates' => (bool) ($user?->hasPermission(FinancePermissions::EDIT_VOUCHER_DATES)),
        ];

        return Inertia::render('Finance/Payments/DateMonitor', [
            'report' => $report,
            'auditLogs' => $auditLogs,
            'cashiers' => $cashiers,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'can' => $can,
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
        $sample = '';
        if (!empty($res['errors'])) {
            $sample = implode(' | ', array_slice($res['errors'], 0, 3));
            if (count($res['errors']) > 3) {
                $sample .= ' ...';
            }
        }

        if ($res['updated_count'] === 0 && $sample !== '') {
            return redirect()->back()->with('error', "{$msg} ({$sample})");
        }

        if ($res['skipped_count'] > 0 && $sample !== '') {
            return redirect()->back()->with('success', "{$msg} — أسباب التخطي: {$sample}");
        }

        return redirect()->back()->with('success', $msg);
    }

    public function auditPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $filters = [
            'from_date' => $request->input('from_date', ''),
            'to_date' => $request->input('to_date', ''),
            'anomaly' => $request->input('anomaly', ''),
            'received_by' => $request->input('received_by', ''),
            'search' => $request->input('search', ''),
        ];

        $report = $this->monitorService->getMonitorReport($branchId, $filters);

        $auditLogs = $this->monitorService->buildAuditLogsQuery($branchId, $filters)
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
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('voucher_date_audit_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportCsv(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $tab = $request->input('tab') === 'audit' ? 'audit' : 'monitor';

        $filters = [
            'branch_id' => $branchId,
            'anomaly' => $request->input('anomaly', ''),
            'from_date' => $request->input('from_date', ''),
            'to_date' => $request->input('to_date', ''),
            'received_by' => $request->input('received_by', ''),
            'search' => $request->input('search', ''),
        ];

        $methodLabels = [
            'cash' => 'نقدي',
            'bank_transfer' => 'تحويل بنكي',
            'pos_card' => 'بطاقة / POS',
            'cheque' => 'شيك',
            'online' => 'إلكتروني',
        ];
        $reviewLabels = [
            StudentPayment::REVIEW_REVIEWED => 'تمت المراجعة',
            StudentPayment::REVIEW_UNREVIEWED => 'غير مراجع',
            StudentPayment::REVIEW_FLAGGED => 'ملاحظة مراجعة',
        ];

        $filename = "voucher_date_monitor_{$tab}_" . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($tab, $branchId, $filters, $methodLabels, $reviewLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            if ($tab === 'audit') {
                fputcsv($out, [
                    'رقم السند',
                    'الطالب',
                    'التاريخ القديم',
                    'التاريخ الجديد',
                    'السبب',
                    'المنفذ',
                    'وقت التعديل',
                    'عنوان IP',
                ]);

                $logs = $this->monitorService->buildAuditLogsQuery($branchId, $filters)
                    ->limit(1000)
                    ->get();

                foreach ($logs as $log) {
                    fputcsv($out, [
                        $log->payment?->receipt_number ?? '',
                        $log->payment?->student?->user?->name ?? '',
                        $log->old_date?->format('Y-m-d') ?? '',
                        $log->new_date?->format('Y-m-d') ?? '',
                        $log->reason ?? '',
                        $log->changedBy?->name ?? '',
                        $log->created_at?->format('Y-m-d H:i') ?? '',
                        $log->ip_address ?? '',
                    ]);
                }
            } else {
                fputcsv($out, [
                    'رقم السند',
                    'الطالب',
                    'المبلغ',
                    'طريقة الدفع',
                    'تاريخ السند',
                    'تاريخ الإدخال',
                    'الفارق (أيام)',
                    'المحصّل',
                    'حالة المراجعة',
                    'حالة القفل',
                ]);

                $rows = $this->monitorService->getMonitorRowsForExport($branchId, $filters, 1000);

                foreach ($rows as $row) {
                    $method = $methodLabels[$row['payment_method'] ?? ''] ?? ($row['payment_method'] ?? '');
                    $review = $reviewLabels[$row['review_status'] ?? ''] ?? ($row['review_status'] ?? 'غير مراجع');
                    $lock = !empty($row['can_edit_date']) ? 'قابل للتعديل' : ($row['lock_reason'] ?? 'مقفل');

                    fputcsv($out, [
                        $row['receipt_number'] ?? '',
                        $row['student']['user']['name'] ?? '',
                        number_format((float) ($row['amount'] ?? 0), 2, '.', ''),
                        $method,
                        substr((string) ($row['payment_date'] ?? ''), 0, 10),
                        $row['entry_date'] ?? '',
                        $row['entry_date_diff_days'] ?? 0,
                        $row['received_by']['name'] ?? '',
                        $review,
                        $lock,
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
