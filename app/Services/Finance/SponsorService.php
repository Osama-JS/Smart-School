<?php

namespace App\Services\Finance;

use App\Models\FinanceSponsor;
use App\Models\FinanceSponsorLedgerEntry;
use App\Models\FinanceSponsorPayment;
use App\Models\FinanceSponsorStudent;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Models\StudentLedgerEntry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SponsorService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentBillingService $billingService,
        private readonly StudentLedgerService $ledgerService,
        private readonly FinancialHoldService $holdService
    ) {
    }

    public function createSponsor(int $branchId, array $data, int $actorId): FinanceSponsor
    {
        return FinanceSponsor::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $branchId,
            'name' => trim((string) $data['name']),
            'code' => isset($data['code']) && trim((string) $data['code']) !== '' ? trim((string) $data['code']) : null,
            'sponsor_type' => $data['sponsor_type'] ?? FinanceSponsor::TYPE_CHARITY,
            'contact_person' => $data['contact_person'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'annual_budget_cap' => isset($data['annual_budget_cap']) && $data['annual_budget_cap'] !== '' ? round((float) $data['annual_budget_cap'], 2) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actorId,
        ]);
    }

    public function updateSponsor(FinanceSponsor $sponsor, array $data): FinanceSponsor
    {
        $allowed = [
            'name', 'code', 'sponsor_type', 'contact_person', 'phone',
            'email', 'address', 'annual_budget_cap', 'is_active', 'notes',
        ];
        $payload = array_intersect_key($data, array_flip($allowed));
        if (array_key_exists('annual_budget_cap', $payload)) {
            $payload['annual_budget_cap'] = $payload['annual_budget_cap'] !== '' && $payload['annual_budget_cap'] !== null
                ? round((float) $payload['annual_budget_cap'], 2)
                : null;
        }
        $sponsor->fill($payload);
        $sponsor->save();

        return $sponsor->fresh();
    }

    public function assignStudentToSponsor(int $branchId, array $data, int $actorId): FinanceSponsorStudent
    {
        return DB::transaction(function () use ($branchId, $data, $actorId) {
            $sponsor = FinanceSponsor::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereKey((int) $data['sponsor_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!$sponsor->is_active) {
                throw new InvalidArgumentException('لا يمكن ربط طالب بجهة مانحة موقوفة حالياً.');
            }

            $student = Student::with('user:id,name,branch_id')->findOrFail((int) $data['student_id']);
            if ((int) ($student->user?->branch_id ?? 0) !== $branchId) {
                throw new InvalidArgumentException('الطالب لا ينتمي إلى هذا الفرع.');
            }

            $academicYearId = (int) $data['academic_year_id'];
            $invoiceQuery = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('student_id', $student->id)
                ->where('academic_year_id', $academicYearId)
                ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
                ->lockForUpdate();

            $invoice = !empty($data['invoice_id'])
                ? $invoiceQuery->whereKey((int) $data['invoice_id'])->first()
                : $invoiceQuery->orderByDesc('id')->first();

            if (!$invoice) {
                throw new InvalidArgumentException('لا توجد فاتورة نشطة لهذا الطالب في السنة الدراسية المحددة.');
            }

            $remaining = round((float) $invoice->remaining_balance, 2);
            if ($remaining <= 0) {
                throw new InvalidArgumentException('فاتورة الطالب مسددة بالكامل ولا يوجد رصيد متبقٍ للكفالة.');
            }

            $alreadyExists = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('sponsor_id', $sponsor->id)
                ->where('student_id', $student->id)
                ->where('invoice_id', $invoice->id)
                ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
                ->exists();

            if ($alreadyExists) {
                throw new InvalidArgumentException('هذا الطالب مربوط مسبقاً بنفس الجهة المانحة على هذه الفاتورة.');
            }

            $feeTypeIds = array_values(array_unique(array_filter(
                array_map('intval', is_array($data['applicable_fee_type_ids'] ?? null) ? $data['applicable_fee_type_ids'] : []),
                fn (int $id) => $id > 0
            )));

            $feeBase = null;
            if (!empty($feeTypeIds)) {
                $invoice->load('items');
                $feeBase = round((float) $invoice->items
                    ->filter(fn ($item) => in_array((int) $item->fee_type_id, $feeTypeIds, true))
                    ->sum('line_total'), 2);

                if ($feeBase <= 0) {
                    throw new InvalidArgumentException('لا توجد بنود رسوم مطابقة للبنود المختارة في فاتورة الطالب.');
                }
            }

            $coverageType = ($data['coverage_type'] ?? FinanceSponsorStudent::COVERAGE_PERCENTAGE) === FinanceSponsorStudent::COVERAGE_FIXED
                ? FinanceSponsorStudent::COVERAGE_FIXED
                : FinanceSponsorStudent::COVERAGE_PERCENTAGE;
            $coverageValue = round((float) ($data['coverage_value'] ?? 0), 2);

            if ($coverageValue <= 0) {
                throw new InvalidArgumentException('قيمة التغطية يجب أن تكون أكبر من صفر.');
            }

            if ($coverageType === FinanceSponsorStudent::COVERAGE_PERCENTAGE) {
                if ($coverageValue > 100) {
                    throw new InvalidArgumentException('نسبة التغطية لا يمكن أن تتجاوز 100%.');
                }
                $calcBase = $feeBase !== null ? $feeBase : (float) $invoice->net_total;
                $sponsoredAmount = round($calcBase * ($coverageValue / 100.0), 2);
                $sponsoredAmount = min($sponsoredAmount, $remaining);
            } else {
                if ($feeBase !== null) {
                    $sponsoredAmount = min($coverageValue, $feeBase, $remaining);
                } else {
                    if ($coverageValue > $remaining + 0.001) {
                        throw new InvalidArgumentException("مبلغ الكفالة ({$coverageValue}) يتجاوز المتبقي على الفاتورة ({$remaining}).");
                    }
                    $sponsoredAmount = $coverageValue;
                }
            }

            if ($sponsoredAmount <= 0) {
                throw new InvalidArgumentException('المبلغ المحسوب للكفالة يساوي صفراً.');
            }

            if ($sponsor->annual_budget_cap !== null && (float) $sponsor->annual_budget_cap > 0) {
                $used = round((float) FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('sponsor_id', $sponsor->id)
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
                    ->sum('sponsored_amount'), 2);

                $cap = round((float) $sponsor->annual_budget_cap, 2);
                if ($used + $sponsoredAmount > $cap + 0.01) {
                    $available = max(0, round($cap - $used, 2));
                    throw new InvalidArgumentException("المبلغ يتجاوز السقف السنوي المتاح للجهة المانحة (المتاح: {$available}).");
                }
            }

            $startDate = $data['start_date'] ?? now()->toDateString();
            $this->settingsService->assertDateNotLocked($branchId, $startDate, false);

            $discount = $this->billingService->addDiscount($invoice, [
                'title' => "منحة/كفالة — {$sponsor->name}",
                'type' => 'fixed',
                'value' => $sponsoredAmount,
                'reason' => "كفالة الجهة المانحة: {$sponsor->name}" . (!empty($data['notes']) ? " ({$data['notes']})" : ''),
                'auto_approve' => true,
            ], $actorId);

            $sponsorship = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'sponsor_id' => $sponsor->id,
                'student_id' => $student->id,
                'academic_year_id' => $academicYearId,
                'invoice_id' => $invoice->id,
                'student_discount_id' => $discount->id,
                'applicable_fee_type_ids' => !empty($feeTypeIds) ? $feeTypeIds : null,
                'coverage_type' => $coverageType,
                'coverage_value' => $coverageValue,
                'sponsored_amount' => $sponsoredAmount,
                'paid_amount' => 0,
                'remaining_amount' => $sponsoredAmount,
                'status' => FinanceSponsorStudent::STATUS_ACTIVE,
                'start_date' => $startDate,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actorId,
            ]);

            $studentName = $student->user?->name ?? "طالب #{$student->id}";
            $this->recordSponsorLedgerEntry([
                'branch_id' => $branchId,
                'sponsor_id' => $sponsor->id,
                'academic_year_id' => $academicYearId,
                'student_id' => $student->id,
                'entry_date' => $startDate,
                'entry_type' => FinanceSponsorLedgerEntry::TYPE_SPONSORSHIP,
                'reference_type' => FinanceSponsorStudent::class,
                'reference_id' => $sponsorship->id,
                'debit' => $sponsoredAmount,
                'credit' => 0,
                'description' => "كفالة الطالب {$studentName} (فاتورة {$invoice->invoice_number})",
                'created_by' => $actorId,
            ]);

            return $sponsorship->fresh(['sponsor', 'student.user', 'invoice', 'academicYear']);
        });
    }

    public function bulkAssignStudentsToSponsor(int $branchId, array $data, int $actorId): array
    {
        $studentIds = array_values(array_unique(array_filter(
            array_map('intval', is_array($data['student_ids'] ?? null) ? $data['student_ids'] : []),
            fn (int $id) => $id > 0
        )));

        if (empty($studentIds)) {
            throw new InvalidArgumentException('يرجى تحديد طالب واحد على الأقل للربط الجماعي.');
        }

        $studentNames = Student::with('user:id,name')
            ->whereIn('id', $studentIds)
            ->get()
            ->mapWithKeys(fn (Student $s) => [$s->id => $s->user?->name ?? "طالب #{$s->id}"]);

        $createdCount = 0;
        $totalSponsored = 0.0;
        $skippedDetails = [];

        foreach ($studentIds as $studentId) {
            try {
                $sponsorship = $this->assignStudentToSponsor($branchId, [
                    'sponsor_id' => $data['sponsor_id'],
                    'student_id' => $studentId,
                    'academic_year_id' => $data['academic_year_id'],
                    'coverage_type' => $data['coverage_type'] ?? FinanceSponsorStudent::COVERAGE_PERCENTAGE,
                    'coverage_value' => $data['coverage_value'],
                    'applicable_fee_type_ids' => $data['applicable_fee_type_ids'] ?? null,
                    'start_date' => $data['start_date'] ?? now()->toDateString(),
                    'notes' => $data['notes'] ?? null,
                ], $actorId);

                $createdCount++;
                $totalSponsored = round($totalSponsored + (float) $sponsorship->sponsored_amount, 2);
            } catch (InvalidArgumentException $e) {
                $skippedDetails[] = [
                    'student_id' => $studentId,
                    'student_name' => $studentNames[$studentId] ?? "طالب #{$studentId}",
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return [
            'created_count' => $createdCount,
            'skipped_count' => count($skippedDetails),
            'skipped_details' => $skippedDetails,
            'total_sponsored' => $totalSponsored,
        ];
    }

    public function toggleSponsorshipSuspend(FinanceSponsorStudent $sponsorship): FinanceSponsorStudent
    {
        return DB::transaction(function () use ($sponsorship) {
            $locked = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                ->whereKey($sponsorship->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === FinanceSponsorStudent::STATUS_COMPLETED) {
                throw new InvalidArgumentException('لا يمكن تعليق كفالة مكتملة السداد.');
            }

            if ($locked->status === FinanceSponsorStudent::STATUS_CANCELLED) {
                throw new InvalidArgumentException('لا يمكن تعليق أو استئناف كفالة ملغاة.');
            }

            $newStatus = $locked->status === FinanceSponsorStudent::STATUS_SUSPENDED
                ? FinanceSponsorStudent::STATUS_ACTIVE
                : FinanceSponsorStudent::STATUS_SUSPENDED;

            $locked->update(['status' => $newStatus]);

            return $locked->fresh();
        });
    }

    public function cancelSponsorship(FinanceSponsorStudent $sponsorship, int $actorId, string $reason): FinanceSponsorStudent
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لإلغاء ربط الطالب بالجهة المانحة.');
        }

        return DB::transaction(function () use ($sponsorship, $actorId, $reason) {
            $locked = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                ->whereKey($sponsorship->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === FinanceSponsorStudent::STATUS_CANCELLED) {
                throw new InvalidArgumentException('هذا الربط ملغى بالفعل.');
            }

            if ((float) $locked->paid_amount > 0) {
                throw new InvalidArgumentException('لا يمكن إلغاء كفالة تم تحصيل مبالغ عليها. يرجى إلغاء سند القبض الخاص بالجهة المانحة أولاً.');
            }

            $amount = round((float) $locked->sponsored_amount, 2);

            if ($locked->student_discount_id) {
                $discount = StudentDiscount::withoutGlobalScope('branch_isolation')
                    ->whereKey($locked->student_discount_id)
                    ->lockForUpdate()
                    ->first();
                if ($discount && $discount->status === StudentDiscount::STATUS_APPROVED) {
                    $discount->update([
                        'status' => StudentDiscount::STATUS_REJECTED,
                        'rejection_reason' => "إلغاء كفالة الجهة المانحة: {$reason}",
                    ]);
                }
            }

            if ($locked->invoice_id) {
                $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                    ->whereKey($locked->invoice_id)
                    ->lockForUpdate()
                    ->first();
                if ($invoice) {
                    $this->billingService->recalculateInvoiceTotals($invoice);
                    $this->ledgerService->recordEntry([
                        'branch_id' => $locked->branch_id,
                        'student_id' => $locked->student_id,
                        'academic_year_id' => $locked->academic_year_id,
                        'entry_date' => now()->toDateString(),
                        'entry_type' => StudentLedgerEntry::TYPE_VOID,
                        'reference_type' => FinanceSponsorStudent::class,
                        'reference_id' => $locked->id,
                        'debit' => $amount,
                        'credit' => 0,
                        'description' => "عكس منحة/كفالة ملغاة: {$reason}",
                        'created_by' => $actorId,
                    ]);
                }
            }

            $this->recordSponsorLedgerEntry([
                'branch_id' => $locked->branch_id,
                'sponsor_id' => $locked->sponsor_id,
                'academic_year_id' => $locked->academic_year_id,
                'student_id' => $locked->student_id,
                'entry_date' => now()->toDateString(),
                'entry_type' => FinanceSponsorLedgerEntry::TYPE_VOID,
                'reference_type' => FinanceSponsorStudent::class,
                'reference_id' => $locked->id,
                'debit' => 0,
                'credit' => $amount,
                'description' => "إلغاء كفالة طالب: {$reason}",
                'created_by' => $actorId,
            ]);

            $locked->update([
                'status' => FinanceSponsorStudent::STATUS_CANCELLED,
                'remaining_amount' => 0,
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            if ($student = Student::find($locked->student_id)) {
                $this->holdService->evaluateStudentHold($student, $locked->academic_year_id);
            }

            return $locked->fresh();
        });
    }

    public function recordSponsorPayment(int $branchId, FinanceSponsor $sponsor, array $data, int $actorId): FinanceSponsorPayment
    {
        return DB::transaction(function () use ($branchId, $sponsor, $data, $actorId) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ الدفعة يجب أن يكون أكبر من صفر.');
            }

            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $this->settingsService->assertDateNotLocked($branchId, $paymentDate, true);

            $lockedSponsor = FinanceSponsor::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->whereKey($sponsor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $year = (int) date('Y', strtotime($paymentDate));
            $receiptNumber = $this->settingsService->generateSponsorReceiptNumber($branchId, $year);
            $academicYearId = !empty($data['academic_year_id']) ? (int) $data['academic_year_id'] : null;
            $targetSponsorshipId = !empty($data['sponsorship_id']) ? (int) $data['sponsorship_id'] : null;

            $orderedSponsorships = collect();

            if ($targetSponsorshipId !== null) {
                $target = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('sponsor_id', $lockedSponsor->id)
                    ->whereKey($targetSponsorshipId)
                    ->lockForUpdate()
                    ->first();

                if (!$target || $target->status !== FinanceSponsorStudent::STATUS_ACTIVE || (float) $target->remaining_amount <= 0) {
                    throw new InvalidArgumentException('الكفالة المحددة غير صالحة أو ليست نشطة أو لا يوجد عليها رصيد متبقٍ.');
                }

                $orderedSponsorships->push($target);
            }

            $otherSponsorships = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('sponsor_id', $lockedSponsor->id)
                ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
                ->when($targetSponsorshipId !== null, fn ($q) => $q->where('id', '!=', $targetSponsorshipId))
                ->where('status', FinanceSponsorStudent::STATUS_ACTIVE)
                ->where('remaining_amount', '>', 0)
                ->orderBy('start_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $sponsorships = $orderedSponsorships->concat($otherSponsorships);

            $left = $amount;
            $allocations = [];

            foreach ($sponsorships as $sp) {
                if ($left <= 0) {
                    break;
                }
                $take = min(round((float) $sp->remaining_amount, 2), $left);
                $newPaid = round((float) $sp->paid_amount + $take, 2);
                $newRem = max(0, round((float) $sp->sponsored_amount - $newPaid, 2));
                $sp->update([
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newRem,
                    'status' => $newRem <= 0 ? FinanceSponsorStudent::STATUS_COMPLETED : FinanceSponsorStudent::STATUS_ACTIVE,
                ]);
                $allocations[] = ['sponsorship_id' => $sp->id, 'amount' => $take];
                $left = round($left - $take, 2);
            }

            $payment = FinanceSponsorPayment::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'sponsor_id' => $lockedSponsor->id,
                'academic_year_id' => $academicYearId,
                'receipt_number' => $receiptNumber,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? 'bank_transfer',
                'payment_date' => $paymentDate,
                'bank_name' => $data['bank_name'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'status' => FinanceSponsorPayment::STATUS_POSTED,
                'notes' => $data['notes'] ?? null,
                'meta' => [
                    'allocations' => $allocations,
                    'unallocated_advance' => $left,
                ],
                'received_by' => $actorId,
            ]);

            $this->recordSponsorLedgerEntry([
                'branch_id' => $branchId,
                'sponsor_id' => $lockedSponsor->id,
                'academic_year_id' => $academicYearId,
                'student_id' => null,
                'entry_date' => $paymentDate,
                'entry_type' => FinanceSponsorLedgerEntry::TYPE_PAYMENT,
                'reference_type' => FinanceSponsorPayment::class,
                'reference_id' => $payment->id,
                'debit' => 0,
                'credit' => $amount,
                'description' => "سند قبض من الجهة المانحة رقم {$receiptNumber}",
                'created_by' => $actorId,
            ]);

            return $payment->fresh(['sponsor', 'receivedBy']);
        });
    }

    public function voidSponsorPayment(FinanceSponsorPayment $payment, int $actorId, string $reason): FinanceSponsorPayment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لإلغاء سند الجهة المانحة.');
        }

        return DB::transaction(function () use ($payment, $actorId, $reason) {
            $locked = FinanceSponsorPayment::withoutGlobalScope('branch_isolation')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === FinanceSponsorPayment::STATUS_VOIDED) {
                throw new InvalidArgumentException('السند ملغى بالفعل.');
            }

            $this->settingsService->assertDateNotLocked(
                (int) $locked->branch_id,
                $locked->payment_date?->toDateString() ?? now()->toDateString(),
                false
            );

            $allocations = $locked->meta['allocations'] ?? [];
            foreach ($allocations as $row) {
                $sp = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                    ->whereKey((int) $row['sponsorship_id'])
                    ->lockForUpdate()
                    ->first();
                if ($sp) {
                    $delta = round((float) $row['amount'], 2);
                    $newPaid = max(0, round((float) $sp->paid_amount - $delta, 2));
                    $newRem = max(0, round((float) $sp->sponsored_amount - $newPaid, 2));
                    $sp->update([
                        'paid_amount' => $newPaid,
                        'remaining_amount' => $newRem,
                        'status' => $sp->status === FinanceSponsorStudent::STATUS_CANCELLED
                            ? FinanceSponsorStudent::STATUS_CANCELLED
                            : ($newRem <= 0 ? FinanceSponsorStudent::STATUS_COMPLETED : FinanceSponsorStudent::STATUS_ACTIVE),
                    ]);
                }
            }

            $amount = round((float) $locked->amount, 2);
            $locked->update([
                'status' => FinanceSponsorPayment::STATUS_VOIDED,
                'voided_by' => $actorId,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            $this->recordSponsorLedgerEntry([
                'branch_id' => $locked->branch_id,
                'sponsor_id' => $locked->sponsor_id,
                'academic_year_id' => $locked->academic_year_id,
                'student_id' => null,
                'entry_date' => now()->toDateString(),
                'entry_type' => FinanceSponsorLedgerEntry::TYPE_VOID,
                'reference_type' => FinanceSponsorPayment::class,
                'reference_id' => $locked->id,
                'debit' => $amount,
                'credit' => 0,
                'description' => "إلغاء سند قبض جهة مانحة رقم {$locked->receipt_number}: {$reason}",
                'created_by' => $actorId,
            ]);

            return $locked->fresh();
        });
    }

    public function getSummaryStatement(int $branchId, array $filters = []): array
    {
        $academicYearId = !empty($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null;
        $search = trim((string) ($filters['search'] ?? ''));
        $sponsorType = trim((string) ($filters['sponsor_type'] ?? ''));

        $sponsors = FinanceSponsor::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($sponsorType !== '', fn ($q) => $q->where('sponsor_type', $sponsorType))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('contact_person', 'like', $like));
            })
            ->orderBy('name')
            ->get();

        $sponsorshipAgg = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->groupBy('sponsor_id')
            ->selectRaw('sponsor_id, COUNT(DISTINCT student_id) as students_count, COALESCE(SUM(sponsored_amount), 0) as total_sponsored')
            ->get()
            ->keyBy('sponsor_id');

        $paymentAgg = FinanceSponsorPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', FinanceSponsorPayment::STATUS_POSTED)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->groupBy('sponsor_id')
            ->selectRaw('sponsor_id, COALESCE(SUM(amount), 0) as total_paid')
            ->get()
            ->keyBy('sponsor_id');

        $rows = [];
        $totalStudents = 0;
        $totalSponsored = 0.0;
        $totalPaid = 0.0;

        foreach ($sponsors as $sp) {
            $studentsCount = (int) ($sponsorshipAgg[$sp->id]->students_count ?? 0);
            $sponsored = round((float) ($sponsorshipAgg[$sp->id]->total_sponsored ?? 0), 2);
            $paid = round((float) ($paymentAgg[$sp->id]->total_paid ?? 0), 2);
            $remaining = round($sponsored - $paid, 2);
            $rate = $sponsored > 0 ? round(min(100, ($paid / $sponsored) * 100), 1) : 0.0;

            $totalStudents += $studentsCount;
            $totalSponsored = round($totalSponsored + $sponsored, 2);
            $totalPaid = round($totalPaid + $paid, 2);

            $rows[] = [
                'sponsor_id' => $sp->id,
                'name' => $sp->name,
                'code' => $sp->code,
                'sponsor_type' => $sp->sponsor_type,
                'phone' => $sp->phone,
                'is_active' => (bool) $sp->is_active,
                'students_count' => $studentsCount,
                'total_sponsored' => $sponsored,
                'total_paid' => $paid,
                'total_remaining' => $remaining,
                'collection_rate' => $rate,
            ];
        }

        $totalRemaining = round($totalSponsored - $totalPaid, 2);
        $globalRate = $totalSponsored > 0 ? round(min(100, ($totalPaid / $totalSponsored) * 100), 1) : 0.0;

        return [
            'totals' => [
                'sponsors_count' => count($rows),
                'students_count' => $totalStudents,
                'total_sponsored' => $totalSponsored,
                'total_paid' => $totalPaid,
                'total_remaining' => $totalRemaining,
                'collection_rate' => $globalRate,
            ],
            'rows' => $rows,
        ];
    }

    public function getDetailedStatement(int $branchId, int $sponsorId, array $filters = []): array
    {
        $academicYearId = !empty($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null;
        $fromDate = trim((string) ($filters['from_date'] ?? ''));
        $toDate = trim((string) ($filters['to_date'] ?? ''));

        $sponsor = FinanceSponsor::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->findOrFail($sponsorId);

        $baseEntries = FinanceSponsorLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('sponsor_id', $sponsor->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId));

        $openingBalance = 0.0;
        if ($fromDate !== '') {
            $openRow = (clone $baseEntries)
                ->whereDate('entry_date', '<', $fromDate)
                ->orderByDesc('entry_date')
                ->orderByDesc('id')
                ->first();
            $openingBalance = $openRow ? round((float) $openRow->running_balance, 2) : 0.0;
        }

        $entries = (clone $baseEntries)
            ->with('student.user:id,name')
            ->when($fromDate !== '', fn ($q) => $q->whereDate('entry_date', '>=', $fromDate))
            ->when($toDate !== '', fn ($q) => $q->whereDate('entry_date', '<=', $toDate))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $totalDebit = round((float) $entries->sum('debit'), 2);
        $totalCredit = round((float) $entries->sum('credit'), 2);
        $closingBalance = $entries->isNotEmpty()
            ? round((float) $entries->last()->running_balance, 2)
            : $openingBalance;

        $sponsorships = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.currentEnrollment.division.grade:id,name',
                'invoice:id,invoice_number,net_total,remaining_balance',
                'academicYear:id,name',
            ])
            ->where('branch_id', $branchId)
            ->where('sponsor_id', $sponsor->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderByDesc('id')
            ->get();

        $payments = FinanceSponsorPayment::withoutGlobalScope('branch_isolation')
            ->with(['receivedBy:id,name', 'voidedBy:id,name', 'academicYear:id,name'])
            ->where('branch_id', $branchId)
            ->where('sponsor_id', $sponsor->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        return [
            'sponsor' => $sponsor,
            'summary' => [
                'opening_balance' => $openingBalance,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'closing_balance' => $closingBalance,
                'students_count' => $sponsorships->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)->pluck('student_id')->unique()->count(),
            ],
            'sponsorships' => $sponsorships,
            'payments' => $payments,
            'entries' => $entries,
        ];
    }

    private function recordSponsorLedgerEntry(array $data): FinanceSponsorLedgerEntry
    {
        $prevBalance = (float) (FinanceSponsorLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('branch_id', (int) $data['branch_id'])
            ->where('sponsor_id', (int) $data['sponsor_id'])
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('running_balance') ?? 0);

        $debit = round((float) ($data['debit'] ?? 0), 2);
        $credit = round((float) ($data['credit'] ?? 0), 2);
        $running = round($prevBalance + $debit - $credit, 2);

        return FinanceSponsorLedgerEntry::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => (int) $data['branch_id'],
            'sponsor_id' => (int) $data['sponsor_id'],
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'student_id' => $data['student_id'] ?? null,
            'entry_date' => $data['entry_date'] ?? now()->toDateString(),
            'entry_type' => $data['entry_type'],
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'debit' => $debit,
            'credit' => $credit,
            'running_balance' => $running,
            'description' => $data['description'],
            'created_by' => $data['created_by'] ?? null,
        ]);
    }
}
