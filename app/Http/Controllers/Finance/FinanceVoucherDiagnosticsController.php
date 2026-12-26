<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\VoucherAuditDiagnosticsService;
use App\Services\ReportDesignService;
use Illuminate\Http\Request;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceVoucherDiagnosticsController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly VoucherAuditDiagnosticsService $diagnosticsService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function errorsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->diagnosticsService->getVoucherErrorsReport($branchId, $request->all());
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.voucher-errors-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('voucher_errors_' . now()->format('Ymd') . '.pdf');
    }

    public function errorsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->diagnosticsService->getVoucherErrorsReport($branchId, $request->all());

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['رقم السند', 'النوع', 'الطالب', 'المبلغ', 'التاريخ', 'الحالة', 'الخطورة', 'الأخطاء المكتشفة']);

            foreach ($report['items'] as $row) {
                $errorsText = implode(' | ', array_map(fn ($e) => $e['label'] . ': ' . $e['detail'], $row['errors']));
                fputcsv($out, [
                    $row['voucher_number'],
                    $row['voucher_type'] === 'transfer_voucher' ? 'تحويل' : 'قبض/استرداد',
                    $row['student_name'],
                    $row['amount'],
                    $row['voucher_date'],
                    $row['status'],
                    $row['highest_severity'] === 'critical' ? 'حرج' : 'تحذير',
                    $errorsText,
                ]);
            }
            fclose($out);
        }, 'voucher_errors_' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function duplicatesPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->diagnosticsService->getDuplicateVouchersReport($branchId, $request->all());
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.duplicate-vouchers-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('duplicate_vouchers_' . now()->format('Ymd') . '.pdf');
    }

    public function duplicatesCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->diagnosticsService->getDuplicateVouchersReport($branchId, $request->all());

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['المجموعة', 'درجة الثقة', 'رقم السند', 'الطالب', 'المبلغ', 'الطريقة', 'تاريخ السند', 'وقت التسجيل', 'المرجع', 'المحصّل', 'الحالة']);

            foreach ($report['groups'] as $g) {
                foreach ($g['vouchers'] as $v) {
                    fputcsv($out, [
                        $g['label'],
                        $g['confidence'] === 'high' ? 'عالية' : 'متوسطة',
                        $v['receipt_number'],
                        $v['student_name'],
                        $v['amount'],
                        $v['payment_method'],
                        $v['payment_date'],
                        $v['created_at'],
                        $v['reference_no'] ?? '',
                        $v['received_by_name'],
                        $v['status'],
                    ]);
                }
            }
            fclose($out);
        }, 'duplicate_vouchers_' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function differentItemsPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->diagnosticsService->getDifferentPaymentItemsReport($branchId, $request->all());
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.different-payment-items-report', [
            'report' => $report,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('different_payment_items_' . now()->format('Ymd') . '.pdf');
    }

    public function differentItemsCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $report = $this->diagnosticsService->getDifferentPaymentItemsReport($branchId, $request->all());

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['رقم السند', 'الطالب', 'الطريقة', 'التاريخ', 'المبلغ', 'عدد الفواتير', 'عدد الأقساط', 'بنود الرسوم', 'أسباب الإدراج', 'تفصيل التوزيع']);

            foreach ($report['items'] as $row) {
                $feeNames = implode('، ', array_column($row['fee_types'], 'name'));
                $reasons = implode(' | ', array_column($row['reasons'], 'label'));
                $allocs = implode(' | ', array_map(
                    fn ($a) => "{$a['invoice_number']} ({$a['installment']}): {$a['allocated_amount']}",
                    $row['allocations_detail']
                ));
                fputcsv($out, [
                    $row['receipt_number'],
                    $row['student_name'],
                    $row['payment_method'],
                    $row['payment_date'],
                    $row['amount'],
                    $row['invoices_count'],
                    $row['installments_count'],
                    $feeNames,
                    $reasons,
                    $allocs,
                ]);
            }
            fclose($out);
        }, 'different_payment_items_' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
