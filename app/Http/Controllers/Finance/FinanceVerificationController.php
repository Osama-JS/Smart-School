<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceSetting;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use Illuminate\Http\Request;

class FinanceVerificationController extends Controller
{
    public function verifyInvoice(int $invoiceId, Request $request)
    {
        $hash = (string) $request->query('hash', '');
        $expected = self::makeHash('invoice', $invoiceId);

        if (!hash_equals($expected, $hash)) {
            abort(403, 'رابط التحقق غير صالح أو تم التلاعب به.');
        }

        $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'branch:id,name', 'academicYear:id,name'])
            ->findOrFail($invoiceId);

        $setting = FinanceSetting::forBranch((int) $invoice->branch_id);

        return view('public.finance-verify', [
            'docType' => 'invoice',
            'docTitle' => 'فاتورة رسوم دراسية',
            'docNumber' => $invoice->invoice_number,
            'studentName' => $invoice->student?->user?->name ?? '—',
            'branchName' => $invoice->branch?->name ?? '—',
            'academicYear' => $invoice->academicYear?->name ?? '—',
            'amount' => $invoice->net_total,
            'currency' => $setting?->currency_symbol ?? 'ريال',
            'date' => $invoice->issue_date?->format('Y-m-d'),
            'status' => $invoice->status,
            'isValid' => $invoice->status !== StudentInvoice::STATUS_CANCELLED,
            'extraLabel' => 'المتبقي',
            'extraValue' => number_format((float) $invoice->remaining_balance, 2) . ' ' . ($setting?->currency_symbol ?? 'ريال'),
        ]);
    }

    public function verifyReceipt(int $paymentId, Request $request)
    {
        $hash = (string) $request->query('hash', '');
        $expected = self::makeHash('receipt', $paymentId);

        if (!hash_equals($expected, $hash)) {
            abort(403, 'رابط التحقق غير صالح أو تم التلاعب به.');
        }

        $payment = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'branch:id,name', 'receivedBy:id,name'])
            ->findOrFail($paymentId);

        $setting = FinanceSetting::forBranch((int) $payment->branch_id);

        $docTitle = match ($payment->direction) {
            StudentPayment::DIRECTION_REFUND => 'سند استرداد مالي',
            StudentPayment::DIRECTION_CREDIT_NOTE => 'إشعار دائن',
            default => 'سند قبض مالي',
        };

        return view('public.finance-verify', [
            'docType' => 'receipt',
            'docTitle' => $docTitle,
            'docNumber' => $payment->receipt_number,
            'studentName' => $payment->student?->user?->name ?? '—',
            'branchName' => $payment->branch?->name ?? '—',
            'academicYear' => '—',
            'amount' => $payment->amount,
            'currency' => $setting?->currency_symbol ?? 'ريال',
            'date' => $payment->payment_date?->format('Y-m-d'),
            'status' => $payment->status,
            'isValid' => $payment->status === StudentPayment::STATUS_POSTED,
            'extraLabel' => 'المحصّل',
            'extraValue' => $payment->receivedBy?->name ?? '—',
        ]);
    }

    public static function invoiceUrl(StudentInvoice $invoice): string
    {
        $hash = self::makeHash('invoice', (int) $invoice->id);
        return url("/verify/finance/invoice/{$invoice->id}?hash={$hash}");
    }

    public static function receiptUrl(StudentPayment $payment): string
    {
        $hash = self::makeHash('receipt', (int) $payment->id);
        return url("/verify/finance/receipt/{$payment->id}?hash={$hash}");
    }

    public static function makeHash(string $type, int $id): string
    {
        return hash_hmac('sha256', "{$type}:{$id}", (string) config('app.key'));
    }
}
