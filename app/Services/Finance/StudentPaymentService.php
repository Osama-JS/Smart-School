<?php

namespace App\Services\Finance;

use App\Models\BankTransferSubmission;
use App\Models\FinanceSetting;
use App\Models\PaymentAllocation;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StudentPaymentService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentLedgerService $ledgerService,
        private readonly FinancialHoldService $holdService
    ) {
    }

    public function recordPayment(Student $student, array $data, ?int $receiverId = null): StudentPayment
    {
        return DB::transaction(function () use ($student, $data, $receiverId) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ السداد يجب أن يكون أكبر من صفر.');
            }

            $branchId = (int) ($data['branch_id'] ?? $student->user?->branch_id);
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $this->settingsService->assertDateNotLocked($branchId, $paymentDate, true);

            $setting = $this->settingsService->getForBranch($branchId);
            $forceDraft = array_key_exists('save_as_draft', $data) ? (bool) $data['save_as_draft'] : null;
            $forceAutoPost = !empty($data['force_auto_post']);
            $autoPost = $forceAutoPost || $this->shouldAutoPost($setting, $amount, $forceDraft);

            $year = (int) date('Y', strtotime($paymentDate));
            $receiptNumber = $this->settingsService->generateReceiptNumber($branchId, StudentPayment::DIRECTION_PAYMENT, $year);

            $payment = StudentPayment::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                'parent_user_id' => $data['parent_user_id'] ?? null,
                'academic_year_id' => $data['academic_year_id'] ?? null,
                'receipt_number' => $receiptNumber,
                'direction' => StudentPayment::DIRECTION_PAYMENT,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? StudentPayment::METHOD_CASH,
                'payment_date' => $paymentDate,
                'reference_no' => $data['reference_no'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'attachment_path' => $data['attachment_path'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $autoPost ? StudentPayment::STATUS_POSTED : StudentPayment::STATUS_DRAFT,
                'received_by' => $receiverId,
                'posted_by' => $autoPost ? $receiverId : null,
                'posted_at' => $autoPost ? now() : null,
            ]);

            if (!$autoPost) {
                return $payment->fresh(['student']);
            }

            $this->allocateAndLedgerPostedPayment(
                $payment,
                !empty($data['allocations']) && is_array($data['allocations']) ? $data['allocations'] : null,
                !empty($data['invoice_id']) ? (int) $data['invoice_id'] : null,
                $receiverId
            );

            return $payment->fresh(['allocations', 'student']);
        });
    }

    public function allocateAndLedgerPostedPayment(
        StudentPayment $payment,
        ?array $allocations = null,
        ?int $invoiceId = null,
        ?int $actorId = null
    ): void {
        $amount = round((float) $payment->amount, 2);
        $branchId = (int) $payment->branch_id;
        $student = $payment->student ?? Student::findOrFail($payment->student_id);

        if (!empty($allocations)) {
            $allocSum = round(array_sum(array_map(fn ($a) => (float) ($a['amount'] ?? 0), $allocations)), 2);
            if ($allocSum > $amount + 0.01) {
                throw new InvalidArgumentException('إجمالي التوزيع يتجاوز مبلغ السند.');
            }

            foreach ($allocations as $alloc) {
                $allocAmount = round((float) ($alloc['amount'] ?? 0), 2);
                if ($allocAmount <= 0) {
                    continue;
                }

                $targetInvoiceId = (int) $alloc['invoice_id'];
                $installmentId = isset($alloc['installment_id']) ? (int) $alloc['installment_id'] : null;

                PaymentAllocation::create([
                    'payment_id' => $payment->id,
                    'invoice_id' => $targetInvoiceId,
                    'installment_id' => $installmentId,
                    'allocated_amount' => $allocAmount,
                ]);

                if ($installmentId !== null) {
                    $this->applyAmountToInstallment($installmentId, $allocAmount);
                }
                $this->applyAmountToInvoice($targetInvoiceId, $allocAmount);
            }
        } else {
            // FIFO auto-allocation across oldest unpaid/partial/overdue installments
            $remainingToAllocate = $amount;

            $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('student_id', $student->id)
                ->where('branch_id', $branchId)
                ->whereIn('status', [
                    StudentInstallment::STATUS_OVERDUE,
                    StudentInstallment::STATUS_PARTIAL,
                    StudentInstallment::STATUS_PENDING,
                ])
                ->where('remaining_amount', '>', 0)
                ->when($invoiceId !== null, fn ($q) => $q->where('invoice_id', $invoiceId))
                ->whereHas('invoice', function ($q) use ($payment) {
                    $q->withoutGlobalScope('branch_isolation')
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED);
                    if (!empty($payment->academic_year_id)) {
                        $q->where('academic_year_id', (int) $payment->academic_year_id);
                    }
                })
                ->orderBy('due_date')
                ->orderBy('installment_number')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($installments as $installment) {
                if ($remainingToAllocate <= 0) {
                    break;
                }

                $available = round((float) $installment->remaining_amount, 2);
                $take = min($available, $remainingToAllocate);

                PaymentAllocation::create([
                    'payment_id' => $payment->id,
                    'invoice_id' => $installment->invoice_id,
                    'installment_id' => $installment->id,
                    'allocated_amount' => $take,
                ]);

                $this->applyAmountToInstallment($installment->id, $take);
                $this->applyAmountToInvoice($installment->invoice_id, $take);
                $remainingToAllocate = round($remainingToAllocate - $take, 2);
            }

            if ($remainingToAllocate > 0 && $invoiceId !== null) {
                $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                    ->whereKey($invoiceId)
                    ->lockForUpdate()
                    ->first();
                if ($invoice && (float) $invoice->remaining_balance > 0) {
                    $take = min(round((float) $invoice->remaining_balance, 2), $remainingToAllocate);
                    PaymentAllocation::create([
                        'payment_id' => $payment->id,
                        'invoice_id' => $invoice->id,
                        'installment_id' => null,
                        'allocated_amount' => $take,
                    ]);
                    $this->applyAmountToInvoice($invoice->id, $take);
                }
            }
        }

        $this->ledgerService->recordEntry([
            'branch_id' => $branchId,
            'student_id' => $student->id,
            'academic_year_id' => $payment->academic_year_id,
            'entry_date' => $payment->payment_date?->toDateString() ?? now()->toDateString(),
            'entry_type' => StudentLedgerEntry::TYPE_PAYMENT,
            'reference_type' => StudentPayment::class,
            'reference_id' => $payment->id,
            'debit' => 0.00,
            'credit' => $amount,
            'description' => "سند قبض رقم {$payment->receipt_number}",
            'created_by' => $actorId,
        ]);

        $this->holdService->evaluateStudentHold($student, $payment->academic_year_id ? (int) $payment->academic_year_id : null);

        $loadedPayment = $payment->fresh(['allocations', 'student']);
        DB::afterCommit(function () use ($loadedPayment) {
            try {
                app(\App\Services\AutomaticNotificationService::class)->notifyPaymentReceived($loadedPayment);
            } catch (\Throwable $e) {
                // Non-blocking notification failure
            }
        });
    }

    private function shouldAutoPost(FinanceSetting $setting, float $amount, ?bool $forceDraft = null): bool
    {
        if ($forceDraft === true) {
            return false;
        }

        return match ($setting->voucher_posting_mode ?: FinanceSetting::POSTING_AUTO) {
            FinanceSetting::POSTING_DRAFT => false,
            FinanceSetting::POSTING_THRESHOLD => $amount <= (float) $setting->posting_approval_threshold,
            default => true,
        };
    }

    public function recordParentBulkPayment(User $parent, array $data, ?int $receiverId = null): array
    {
        return DB::transaction(function () use ($parent, $data, $receiverId) {
            $totalAmount = round((float) ($data['amount'] ?? 0), 2);
            if ($totalAmount <= 0) {
                throw new InvalidArgumentException('إجمالي المبلغ يجب أن يكون أكبر من صفر.');
            }

            $branchId = (int) ($data['branch_id'] ?? $parent->branch_id);
            $createdPayments = [];
            $unallocated = 0.0;

            if (!empty($data['student_allocations']) && is_array($data['student_allocations'])) {
                $sum = round(array_sum(array_map(fn ($row) => (float) ($row['amount'] ?? 0), $data['student_allocations'])), 2);
                if ($sum > $totalAmount + 0.01) {
                    throw new InvalidArgumentException('إجمالي توزيع الأبناء يتجاوز المبلغ المدفوع.');
                }

                foreach ($data['student_allocations'] as $row) {
                    $share = round((float) ($row['amount'] ?? 0), 2);
                    if ($share <= 0) {
                        continue;
                    }
                    $child = Student::findOrFail((int) $row['student_id']);
                    $createdPayments[] = $this->recordPayment($child, [
                        'branch_id' => $branchId,
                        'parent_user_id' => $parent->id,
                        'academic_year_id' => $data['academic_year_id'] ?? null,
                        'amount' => $share,
                        'payment_method' => $data['payment_method'] ?? StudentPayment::METHOD_CASH,
                        'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                        'reference_no' => $data['reference_no'] ?? null,
                        'bank_name' => $data['bank_name'] ?? null,
                        'notes' => $data['notes'] ?? 'دفعة مجمّعة لولي الأمر',
                    ], $receiverId);
                }

                $unallocated = max(0, round($totalAmount - $sum, 2));
            } else {
                $childrenIds = DB::table('parent_student')
                    ->where('parent_id', $parent->id)
                    ->pluck('student_id')
                    ->all();

                $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
                    ->whereIn('student_id', $childrenIds)
                    ->where('branch_id', $branchId)
                    ->whereIn('status', [
                        StudentInstallment::STATUS_OVERDUE,
                        StudentInstallment::STATUS_PARTIAL,
                        StudentInstallment::STATUS_PENDING,
                    ])
                    ->where('remaining_amount', '>', 0)
                    ->whereHas('invoice', fn ($q) => $q->withoutGlobalScope('branch_isolation')
                        ->where('status', '!=', StudentInvoice::STATUS_CANCELLED))
                    ->orderBy('due_date')
                    ->orderBy('installment_number')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $perStudent = [];
                $remaining = $totalAmount;

                foreach ($installments as $inst) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $take = min(round((float) $inst->remaining_amount, 2), $remaining);
                    $perStudent[$inst->student_id] = round(($perStudent[$inst->student_id] ?? 0) + $take, 2);
                    $remaining = round($remaining - $take, 2);
                }

                foreach ($perStudent as $studentId => $share) {
                    $child = Student::findOrFail((int) $studentId);
                    $createdPayments[] = $this->recordPayment($child, [
                        'branch_id' => $branchId,
                        'parent_user_id' => $parent->id,
                        'academic_year_id' => $data['academic_year_id'] ?? null,
                        'amount' => $share,
                        'payment_method' => $data['payment_method'] ?? StudentPayment::METHOD_CASH,
                        'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                        'reference_no' => $data['reference_no'] ?? null,
                        'bank_name' => $data['bank_name'] ?? null,
                        'notes' => $data['notes'] ?? 'دفعة مجمّعة لولي الأمر',
                    ], $receiverId);
                }

                $unallocated = $remaining;
            }

            return [
                'payments' => $createdPayments,
                'allocated_total' => round($totalAmount - $unallocated, 2),
                'unallocated_remainder' => $unallocated,
            ];
        });
    }

    public function submitBankTransfer(User $parent, Student $student, array $data): BankTransferSubmission
    {
        $branchId = (int) ($data['branch_id'] ?? $student->user?->branch_id ?? $parent->branch_id);

        return BankTransferSubmission::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $branchId,
            'student_id' => $student->id,
            'parent_user_id' => $parent->id,
            'invoice_id' => $data['invoice_id'] ?? null,
            'amount' => round((float) $data['amount'], 2),
            'transfer_date' => $data['transfer_date'] ?? now()->toDateString(),
            'bank_name' => $data['bank_name'],
            'reference_no' => $data['reference_no'] ?? null,
            'receipt_image_path' => $data['receipt_image_path'],
            'notes' => $data['notes'] ?? null,
            'status' => BankTransferSubmission::STATUS_PENDING,
        ]);
    }

    public function approveBankTransfer(
        BankTransferSubmission $submission,
        int $reviewerId,
        ?string $reviewNotes = null,
        ?string $postingDate = null
    ): StudentPayment {
        return DB::transaction(function () use ($submission, $reviewerId, $reviewNotes, $postingDate) {
            $locked = BankTransferSubmission::withoutGlobalScope('branch_isolation')
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== BankTransferSubmission::STATUS_PENDING) {
                throw new InvalidArgumentException('تمت مراجعة إيصال التحويل البنكي هذا مسبقاً.');
            }

            $student = Student::findOrFail($locked->student_id);
            $originalDate = $locked->transfer_date->toDateString();
            $effectiveDate = ($postingDate !== null && trim($postingDate) !== '')
                ? date('Y-m-d', strtotime($postingDate))
                : $originalDate;

            $notes = trim((string) ($reviewNotes ?: $locked->notes));
            if ($effectiveDate !== $originalDate) {
                $dateNote = "تاريخ التحويل الأصلي: {$originalDate}";
                $notes = $notes !== '' ? "{$notes} ({$dateNote})" : $dateNote;
            }

            $payment = $this->recordPayment($student, [
                'branch_id' => $locked->branch_id,
                'parent_user_id' => $locked->parent_user_id,
                'invoice_id' => $locked->invoice_id,
                'amount' => (float) $locked->amount,
                'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
                'payment_date' => $effectiveDate,
                'reference_no' => $locked->reference_no,
                'bank_name' => $locked->bank_name,
                'attachment_path' => $locked->receipt_image_path,
                'notes' => $notes !== '' ? $notes : null,
                'force_auto_post' => true,
            ], $reviewerId);

            $locked->update([
                'status' => BankTransferSubmission::STATUS_APPROVED,
                'review_notes' => $reviewNotes,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'student_payment_id' => $payment->id,
            ]);

            $freshSubmission = $locked->fresh();
            DB::afterCommit(function () use ($freshSubmission) {
                try {
                    app(\App\Services\AutomaticNotificationService::class)->notifyBankTransferReviewed($freshSubmission);
                } catch (\Throwable $e) {
                    // Non-blocking notification failure
                }
            });

            return $payment;
        });
    }

    public function rejectBankTransfer(
        BankTransferSubmission $submission,
        int $reviewerId,
        string $reviewNotes
    ): BankTransferSubmission {
        return DB::transaction(function () use ($submission, $reviewerId, $reviewNotes) {
            $locked = BankTransferSubmission::withoutGlobalScope('branch_isolation')
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== BankTransferSubmission::STATUS_PENDING) {
                throw new InvalidArgumentException('تمت مراجعة إيصال التحويل البنكي هذا مسبقاً.');
            }

            $locked->update([
                'status' => BankTransferSubmission::STATUS_REJECTED,
                'review_notes' => $reviewNotes,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
            ]);

            $freshSubmission = $locked->fresh();
            DB::afterCommit(function () use ($freshSubmission) {
                try {
                    app(\App\Services\AutomaticNotificationService::class)->notifyBankTransferReviewed($freshSubmission);
                } catch (\Throwable $e) {
                    // Non-blocking notification failure
                }
            });

            return $freshSubmission;
        });
    }

    public function recordRefund(Student $student, array $data, ?int $actorId = null): StudentPayment
    {
        return DB::transaction(function () use ($student, $data, $actorId) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ الاسترداد/إشعار الدائن يجب أن يكون أكبر من صفر.');
            }

            $direction = ($data['direction'] ?? StudentPayment::DIRECTION_REFUND) === StudentPayment::DIRECTION_CREDIT_NOTE
                ? StudentPayment::DIRECTION_CREDIT_NOTE
                : StudentPayment::DIRECTION_REFUND;

            $branchId = (int) ($data['branch_id'] ?? $student->user?->branch_id);
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $this->settingsService->assertDateNotLocked($branchId, $paymentDate, true);
            $year = (int) date('Y', strtotime($paymentDate));
            $receiptNumber = $this->settingsService->generateReceiptNumber($branchId, $direction, $year);

            $payment = StudentPayment::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                'parent_user_id' => $data['parent_user_id'] ?? null,
                'academic_year_id' => $data['academic_year_id'] ?? null,
                'receipt_number' => $receiptNumber,
                'direction' => $direction,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? StudentPayment::METHOD_CASH,
                'payment_date' => $paymentDate,
                'reference_no' => $data['reference_no'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => StudentPayment::STATUS_POSTED,
                'received_by' => $actorId,
                'posted_by' => $actorId,
                'posted_at' => now(),
            ]);

            // Refund increases student debit (money given back); credit_note reduces student debt (credit)
            $isRefund = $direction === StudentPayment::DIRECTION_REFUND;

            if (!empty($data['invoice_id']) && !$isRefund) {
                $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                    ->whereKey((int) $data['invoice_id'])
                    ->lockForUpdate()
                    ->first();
                if ($invoice) {
                    $take = min(round((float) $invoice->remaining_balance, 2), $amount);
                    if ($take > 0) {
                        PaymentAllocation::create([
                            'payment_id' => $payment->id,
                            'invoice_id' => $invoice->id,
                            'installment_id' => null,
                            'allocated_amount' => $take,
                        ]);
                        $this->applyAmountToInvoice($invoice->id, $take);
                    }
                }
            }

            $this->ledgerService->recordEntry([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                'academic_year_id' => $data['academic_year_id'] ?? null,
                'entry_date' => $paymentDate,
                'entry_type' => $isRefund ? StudentLedgerEntry::TYPE_REFUND : StudentLedgerEntry::TYPE_CREDIT_NOTE,
                'reference_type' => StudentPayment::class,
                'reference_id' => $payment->id,
                'debit' => $isRefund ? $amount : 0.00,
                'credit' => $isRefund ? 0.00 : $amount,
                'description' => ($isRefund ? 'سند استرداد رقم ' : 'إشعار دائن رقم ') . $receiptNumber,
                'created_by' => $actorId,
            ]);

            $this->holdService->evaluateStudentHold($student, isset($data['academic_year_id']) ? (int) $data['academic_year_id'] : null);

            return $payment->fresh(['allocations']);
        });
    }

    public function voidPayment(StudentPayment $payment, int $actorId, string $reason): StudentPayment
    {
        return DB::transaction(function () use ($payment, $actorId, $reason) {
            $locked = StudentPayment::withoutGlobalScope('branch_isolation')
                ->with('allocations')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StudentPayment::STATUS_POSTED) {
                throw new InvalidArgumentException('السند غير مرحّل أو ملغى بالفعل.');
            }

            if ($locked->posting_batch_id !== null) {
                throw new InvalidArgumentException('لا يمكن إلغاء سند ضمن دفعة صندوق مقفلة. يرجى إصدار سند استرداد/تسوية.');
            }

            if ($locked->review_status === StudentPayment::REVIEW_REVIEWED) {
                throw new InvalidArgumentException('لا يمكن إلغاء سند تمت مراجعته واعتماده تدقيقياً. يرجى تحرير المراجعة أولاً.');
            }

            $this->settingsService->assertDateNotLocked(
                (int) $locked->branch_id,
                $locked->payment_date?->toDateString() ?? now()->toDateString(),
                false
            );

            $locked->update([
                'status' => StudentPayment::STATUS_VOIDED,
                'void_reason' => $reason,
                'voided_by' => $actorId,
                'voided_at' => now(),
            ]);

            foreach ($locked->allocations as $allocation) {
                $allocAmount = round((float) $allocation->allocated_amount, 2);
                if ($allocation->installment_id !== null) {
                    $this->reverseAmountFromInstallment($allocation->installment_id, $allocAmount);
                }
                $this->reverseAmountFromInvoice($allocation->invoice_id, $allocAmount);
            }

            $wasRefund = $locked->direction === StudentPayment::DIRECTION_REFUND;
            $amount = round((float) $locked->amount, 2);

            $this->ledgerService->recordEntry([
                'branch_id' => $locked->branch_id,
                'student_id' => $locked->student_id,
                'academic_year_id' => $locked->academic_year_id,
                'entry_date' => now()->toDateString(),
                'entry_type' => StudentLedgerEntry::TYPE_VOID,
                'reference_type' => StudentPayment::class,
                'reference_id' => $locked->id,
                'debit' => $wasRefund ? 0.00 : $amount,
                'credit' => $wasRefund ? $amount : 0.00,
                'description' => "إلغاء سند رقم {$locked->receipt_number}: {$reason}",
                'created_by' => $actorId,
            ]);

            if ($locked->student) {
                $this->holdService->evaluateStudentHold($locked->student, $locked->academic_year_id);
            }

            return $locked->fresh(['allocations']);
        });
    }

    private function applyAmountToInstallment(int $installmentId, float $amount): void
    {
        $installment = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->whereKey($installmentId)
            ->lockForUpdate()
            ->first();

        if (!$installment) {
            return;
        }

        $newPaid = round((float) $installment->paid_amount + $amount, 2);
        $newRemaining = max(0, round((float) $installment->amount - $newPaid, 2));
        $status = $newRemaining <= 0
            ? StudentInstallment::STATUS_PAID
            : ($installment->due_date && $installment->due_date->toDateString() < now()->toDateString()
                ? StudentInstallment::STATUS_OVERDUE
                : StudentInstallment::STATUS_PARTIAL);

        $installment->update([
            'paid_amount' => $newPaid,
            'remaining_amount' => $newRemaining,
            'status' => $status,
        ]);
    }

    private function reverseAmountFromInstallment(int $installmentId, float $amount): void
    {
        $installment = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->whereKey($installmentId)
            ->lockForUpdate()
            ->first();

        if (!$installment) {
            return;
        }

        $newPaid = max(0, round((float) $installment->paid_amount - $amount, 2));
        $newRemaining = max(0, round((float) $installment->amount - $newPaid, 2));
        $isOverdue = $installment->due_date && $installment->due_date->toDateString() < now()->toDateString();

        $status = $newRemaining <= 0
            ? StudentInstallment::STATUS_PAID
            : ($isOverdue
                ? StudentInstallment::STATUS_OVERDUE
                : ($newPaid > 0 ? StudentInstallment::STATUS_PARTIAL : StudentInstallment::STATUS_PENDING));

        $installment->update([
            'paid_amount' => $newPaid,
            'remaining_amount' => $newRemaining,
            'status' => $status,
        ]);
    }

    private function applyAmountToInvoice(int $invoiceId, float $amount): void
    {
        $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')])
            ->whereKey($invoiceId)
            ->lockForUpdate()
            ->first();

        if (!$invoice) {
            return;
        }

        $newPaid = round((float) $invoice->paid_total + $amount, 2);
        $newRemaining = max(0, round((float) $invoice->net_total - $newPaid, 2));
        $status = $this->resolveInvoiceStatus($invoice, $newPaid, $newRemaining);

        $invoice->update([
            'paid_total' => $newPaid,
            'remaining_balance' => $newRemaining,
            'status' => $status,
        ]);
    }

    private function reverseAmountFromInvoice(int $invoiceId, float $amount): void
    {
        $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')])
            ->whereKey($invoiceId)
            ->lockForUpdate()
            ->first();

        if (!$invoice) {
            return;
        }

        $newPaid = max(0, round((float) $invoice->paid_total - $amount, 2));
        $newRemaining = max(0, round((float) $invoice->net_total - $newPaid, 2));
        $status = $this->resolveInvoiceStatus($invoice, $newPaid, $newRemaining);

        $invoice->update([
            'paid_total' => $newPaid,
            'remaining_balance' => $newRemaining,
            'status' => $status,
        ]);
    }

    private function resolveInvoiceStatus(StudentInvoice $invoice, float $paid, float $remaining): string
    {
        if ($invoice->status === StudentInvoice::STATUS_CANCELLED) {
            return StudentInvoice::STATUS_CANCELLED;
        }

        if ($remaining <= 0) {
            return StudentInvoice::STATUS_PAID;
        }

        $hasOverdue = $invoice->installments->contains(
            fn (StudentInstallment $i) => $i->status === StudentInstallment::STATUS_OVERDUE && (float) $i->remaining_amount > 0
        );

        if ($hasOverdue) {
            return StudentInvoice::STATUS_OVERDUE;
        }

        return $paid > 0 ? StudentInvoice::STATUS_PARTIAL : StudentInvoice::STATUS_ISSUED;
    }
}
