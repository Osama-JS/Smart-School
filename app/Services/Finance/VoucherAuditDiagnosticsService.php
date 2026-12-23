<?php

namespace App\Services\Finance;

use App\Models\FinanceTransferVoucher;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use Carbon\Carbon;

class VoucherAuditDiagnosticsService
{
    public function __construct(private readonly FinanceSettingsService $settingsService)
    {
    }

    public function getVoucherErrorsReport(int $branchId, array $filters = []): array
    {
        $fromDate = trim((string) ($filters['diag_from_date'] ?? $filters['from_date'] ?? ''));
        $toDate = trim((string) ($filters['diag_to_date'] ?? $filters['to_date'] ?? ''));
        $severityFilter = trim((string) ($filters['severity'] ?? ''));
        $errorCodeFilter = trim((string) ($filters['error_code'] ?? ''));
        $search = trim((string) ($filters['diag_search'] ?? $filters['search'] ?? ''));
        $today = Carbon::today()->toDateString();
        $staleCutoff = Carbon::now()->subDays(3);

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name',
                'receivedBy:id,name',
                'postedBy:id,name',
                'allocations.invoice:id,student_id,invoice_number,status',
                'dateLogs:id,payment_id',
            ])
            ->where('branch_id', $branchId)
            ->when($fromDate !== '', fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate !== '', fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('receipt_number', 'like', $like)
                        ->orWhere('reference_no', 'like', $like)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $like));
                });
            })
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $paymentIds = $payments->pluck('id')->all();
        $ledgerMap = $this->loadLedgerCountsMap($branchId, StudentPayment::class, $paymentIds);

        $items = [];
        $byCode = [];
        $criticalCount = 0;
        $warningCount = 0;

        foreach ($payments as $p) {
            $errors = [];
            $amount = round((float) $p->amount, 2);
            $counts = $ledgerMap[$p->id] ?? ['non_void' => 0, 'void' => 0];

            if ($p->status === StudentPayment::STATUS_POSTED && $p->direction === StudentPayment::DIRECTION_PAYMENT) {
                $allocSum = round((float) $p->allocations->sum('allocated_amount'), 2);
                if ($p->allocations->isEmpty()) {
                    $errors[] = $this->err('unallocated', 'warning', 'غير موزّع على فاتورة', 'سند قبض مرحّل بدون أي توزيع على فاتورة أو قسط.', $amount);
                } elseif ($allocSum > $amount + 0.01) {
                    $delta = round($allocSum - $amount, 2);
                    $errors[] = $this->err('alloc_over', 'critical', 'توزيع زائد عن مبلغ السند', "مجموع التوزيعات ({$allocSum}) يتجاوز مبلغ السند ({$amount}).", $delta);
                } elseif ($allocSum < $amount - 0.01) {
                    $delta = round($amount - $allocSum, 2);
                    $errors[] = $this->err('alloc_under', 'warning', 'توزيع ناقص عن مبلغ السند', "مجموع التوزيعات ({$allocSum}) أقل من مبلغ السند ({$amount}).", $delta);
                }

                foreach ($p->allocations as $alloc) {
                    $inv = $alloc->invoice;
                    if (!$inv) {
                        continue;
                    }
                    if ($inv->status === 'cancelled') {
                        $errors[] = $this->err('cancelled_invoice_alloc', 'critical', 'موزّع على فاتورة ملغاة', "مربوط بالفاتورة الملغاة {$inv->invoice_number}.", (float) $alloc->allocated_amount);
                    }
                    if ((int) $inv->student_id !== (int) $p->student_id) {
                        $errors[] = $this->err('wrong_student_alloc', 'critical', 'موزّع على فاتورة طالب آخر', "مربوط بالفاتورة {$inv->invoice_number} التي لا تخص نفس الطالب.", (float) $alloc->allocated_amount);
                    }
                }
            }

            if ($p->status === StudentPayment::STATUS_POSTED) {
                if ($counts['non_void'] === 0) {
                    $errors[] = $this->err('missing_ledger', 'critical', 'قيد أستاذ ناقص', 'السند مرحّل ولا يوجد له قيد مطابق في دفتر الأستاذ.', $amount);
                } elseif ($counts['non_void'] > 1) {
                    $errors[] = $this->err('duplicate_ledger', 'critical', 'تكرار قيد أستاذ', "يوجد ({$counts['non_void']}) قيود أستاذ غير عكسية لهذا السند.", $amount);
                }

                if (!$p->received_by || !$p->posted_by) {
                    $errors[] = $this->err('missing_actor', 'warning', 'بيانات محصّل/مرحّل ناقصة', 'السند يفتقر إلى اسم المحصّل أو المرحّل.');
                }
            }

            if ($p->status === StudentPayment::STATUS_VOIDED && $counts['void'] === 0) {
                $errors[] = $this->err('void_missing_reversal', 'critical', 'سند ملغى بدون قيد عكسي', 'السند بحالة ملغى ولا يوجد له قيد عكسي في دفتر الأستاذ.', $amount);
            }

            $payDate = $p->payment_date?->toDateString();
            if ($payDate && $payDate > $today) {
                $errors[] = $this->err('future_date', 'critical', 'تاريخ مستقبلي', "تاريخ السند ({$payDate}) بعد تاريخ اليوم ({$today}).");
            } elseif ($payDate && $p->created_at && $payDate < $p->created_at->toDateString()) {
                $errors[] = $this->err('backdated', 'warning', 'تاريخ رجعي', "تاريخ السند ({$payDate}) أسبق من تاريخ التسجيل ({$p->created_at->toDateString()}).");
            }

            if ($p->status === StudentPayment::STATUS_DRAFT && $p->created_at && $p->created_at->lt($staleCutoff)) {
                $days = (int) $p->created_at->diffInDays(now());
                $errors[] = $this->err('stale_draft', 'warning', 'مسودة عالقة', "مسودة منذ {$days} يوم بدون ترحيل.");
            }

            if (in_array($p->payment_method, [StudentPayment::METHOD_BANK_TRANSFER, StudentPayment::METHOD_CHEQUE], true)
                && (empty(trim((string) $p->reference_no)) || empty(trim((string) $p->bank_name)))) {
                $errors[] = $this->err('missing_bank_meta', 'warning', 'بيانات مرجع/بنك ناقصة', 'طريقة الدفع تتطلب رقم مرجع واسم بنك.');
            }

            if (empty($errors)) {
                continue;
            }

            $rowHasMatch = $this->errorsMatchFilters($errors, $severityFilter, $errorCodeFilter);
            if (!$rowHasMatch) {
                continue;
            }

            foreach ($errors as $e) {
                $byCode[$e['code']] = ($byCode[$e['code']] ?? 0) + 1;
                if ($e['severity'] === 'critical') {
                    $criticalCount++;
                } else {
                    $warningCount++;
                }
            }

            $highest = collect($errors)->contains('severity', 'critical') ? 'critical' : 'warning';
            $items[] = [
                'voucher_type' => 'student_payment',
                'voucher_id' => $p->id,
                'voucher_number' => $p->receipt_number,
                'direction' => $p->direction,
                'student_id' => $p->student_id,
                'student_name' => $p->student?->user?->name ?? '—',
                'payment_method' => $p->payment_method,
                'amount' => $amount,
                'voucher_date' => $payDate,
                'status' => $p->status,
                'highest_severity' => $highest,
                'errors' => $errors,
                'error_count' => count($errors),
            ];
        }

        // Check Transfer Vouchers for missing/unbalanced ledger entries
        $transfers = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
            ->with(['sourceStudent.user:id,name', 'targetStudent.user:id,name'])
            ->where('branch_id', $branchId)
            ->when($fromDate !== '', fn ($q) => $q->whereDate('transfer_date', '>=', $fromDate))
            ->when($toDate !== '', fn ($q) => $q->whereDate('transfer_date', '<=', $toDate))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('voucher_number', 'like', $like)
                        ->orWhereHas('sourceStudent.user', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('targetStudent.user', fn ($uq) => $uq->where('name', 'like', $like));
                });
            })
            ->orderByDesc('transfer_date')
            ->get();

        $transferIds = $transfers->pluck('id')->all();
        $transferLedgerMap = $this->loadTransferLedgerCountsMap($branchId, $transferIds);

        foreach ($transfers as $t) {
            $errors = [];
            $amount = round((float) $t->amount, 2);
            $cnt = $transferLedgerMap[$t->id] ?? 0;

            if ($t->status === FinanceTransferVoucher::STATUS_POSTED && $cnt !== 2) {
                $errors[] = $this->err('missing_ledger', 'critical', 'قيد أستاذ غير متوازن للتحويل', "المفترض قيدان (مصدر + هدف) والموجود ({$cnt}).", $amount);
            }

            if (empty($errors) || !$this->errorsMatchFilters($errors, $severityFilter, $errorCodeFilter)) {
                continue;
            }

            foreach ($errors as $e) {
                $byCode[$e['code']] = ($byCode[$e['code']] ?? 0) + 1;
                if ($e['severity'] === 'critical') {
                    $criticalCount++;
                } else {
                    $warningCount++;
                }
            }

            $src = $t->sourceStudent?->user?->name ?? '—';
            $tgt = $t->targetStudent?->user?->name ?? '—';
            $items[] = [
                'voucher_type' => 'transfer_voucher',
                'voucher_id' => $t->id,
                'voucher_number' => $t->voucher_number,
                'direction' => $t->transfer_type,
                'student_id' => $t->source_student_id,
                'student_name' => "{$src} ← {$tgt}",
                'payment_method' => null,
                'amount' => $amount,
                'voucher_date' => $t->transfer_date?->toDateString(),
                'status' => $t->status,
                'highest_severity' => 'critical',
                'errors' => $errors,
                'error_count' => count($errors),
            ];
        }

        // Sort critical first, then newest
        usort($items, function ($a, $b) {
            $wa = $a['highest_severity'] === 'critical' ? 0 : 1;
            $wb = $b['highest_severity'] === 'critical' ? 0 : 1;
            if ($wa !== $wb) {
                return $wa <=> $wb;
            }
            return strcmp((string) $b['voucher_date'], (string) $a['voucher_date']);
        });

        $sequenceGaps = $this->detectSequenceGaps($branchId);

        return [
            'summary' => [
                'total_errors_vouchers' => count($items),
                'critical_count' => $criticalCount,
                'warning_count' => $warningCount,
                'sequence_gaps_count' => count($sequenceGaps),
                'by_code' => $byCode,
            ],
            'sequence_gaps' => $sequenceGaps,
            'items' => $items,
        ];
    }

    public function getDuplicateVouchersReport(int $branchId, array $filters = []): array
    {
        $dupMode = in_array($filters['dup_mode'] ?? 'all', ['all', 'reference', 'exact', 'window', 'rapid'], true)
            ? ($filters['dup_mode'] ?? 'all')
            : 'all';
        $windowDays = max(0, min(30, (int) ($filters['window_days'] ?? 3)));
        $includeVoided = !empty($filters['include_voided']);
        $fromDate = trim((string) ($filters['diag_from_date'] ?? $filters['from_date'] ?? ''));
        $toDate = trim((string) ($filters['diag_to_date'] ?? $filters['to_date'] ?? ''));
        $search = trim((string) ($filters['diag_search'] ?? $filters['search'] ?? ''));

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'receivedBy:id,name', 'postingBatch:id,batch_number'])
            ->where('branch_id', $branchId)
            ->when(!$includeVoided, fn ($q) => $q->where('status', '!=', StudentPayment::STATUS_VOIDED))
            ->when($fromDate !== '', fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate !== '', fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('receipt_number', 'like', $like)
                        ->orWhere('reference_no', 'like', $like)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $like));
                });
            })
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $groups = [];
        $exactPairKeys = [];

        // 1. Duplicate reference numbers
        if ($dupMode === 'all' || $dupMode === 'reference') {
            $byRef = $payments
                ->filter(fn ($p) => trim((string) $p->reference_no) !== '')
                ->groupBy(fn ($p) => mb_strtolower(trim((string) $p->reference_no)));

            foreach ($byRef as $ref => $list) {
                if ($list->count() < 2) {
                    continue;
                }
                $groups[] = $this->formatDuplicateGroup(
                    "ref:{$ref}",
                    'reference',
                    'high',
                    "تكرار رقم المرجع ({$list->first()->reference_no})",
                    $list
                );
            }
        }

        // 2. Exact match (same student + amount + payment_date + payment_method)
        if ($dupMode === 'all' || $dupMode === 'exact' || $dupMode === 'window') {
            $byExact = $payments->groupBy(fn ($p) => implode('|', [
                $p->student_id,
                number_format((float) $p->amount, 2, '.', ''),
                $p->payment_date?->toDateString() ?? '',
                $p->payment_method,
            ]));

            foreach ($byExact as $key => $list) {
                if ($list->count() < 2) {
                    continue;
                }
                $ids = $list->pluck('id')->sort()->values()->all();
                foreach ($ids as $i => $id1) {
                    for ($j = $i + 1; $j < count($ids); $j++) {
                        $exactPairKeys["{$id1}-{$ids[$j]}"] = true;
                    }
                }
                if ($dupMode === 'all' || $dupMode === 'exact') {
                    $first = $list->first();
                    $groups[] = $this->formatDuplicateGroup(
                        "exact:{$key}",
                        'exact',
                        'high',
                        'تكرار مطابق (نفس الطالب + المبلغ + التاريخ + الطريقة)',
                        $list
                    );
                }
            }
        }

        // 3. Same student + same amount within window_days
        if ($dupMode === 'all' || $dupMode === 'window') {
            $byStudentAmount = $payments->groupBy(fn ($p) => $p->student_id . '|' . number_format((float) $p->amount, 2, '.', ''));

            foreach ($byStudentAmount as $key => $list) {
                if ($list->count() < 2) {
                    continue;
                }
                $sorted = $list->sortBy(fn ($p) => $p->payment_date?->timestamp ?? 0)->values();
                $cluster = collect([$sorted[0]]);
                for ($i = 1; $i < $sorted->count(); $i++) {
                    $prev = $sorted[$i - 1];
                    $curr = $sorted[$i];
                    $diffDays = $prev->payment_date && $curr->payment_date
                        ? abs($curr->payment_date->diffInDays($prev->payment_date))
                        : 999;

                    if ($diffDays <= $windowDays) {
                        $cluster->push($curr);
                    } else {
                        $this->maybeAddWindowGroup($groups, $cluster, $exactPairKeys, $windowDays, $dupMode);
                        $cluster = collect([$curr]);
                    }
                }
                $this->maybeAddWindowGroup($groups, $cluster, $exactPairKeys, $windowDays, $dupMode);
            }
        }

        // 4. Rapid double-submit (same student created within 5 minutes)
        if ($dupMode === 'all' || $dupMode === 'rapid') {
            $byStudent = $payments->groupBy('student_id');
            foreach ($byStudent as $studentId => $list) {
                if ($list->count() < 2) {
                    continue;
                }
                $sorted = $list->sortBy(fn ($p) => $p->created_at?->timestamp ?? 0)->values();
                $cluster = collect([$sorted[0]]);
                for ($i = 1; $i < $sorted->count(); $i++) {
                    $prev = $sorted[$i - 1];
                    $curr = $sorted[$i];
                    $diffSec = ($prev->created_at && $curr->created_at)
                        ? abs($curr->created_at->diffInSeconds($prev->created_at))
                        : 999999;
                    if ($diffSec <= 300) {
                        $cluster->push($curr);
                    } else {
                        if ($cluster->count() >= 2) {
                            $groups[] = $this->formatDuplicateGroup(
                                "rapid:{$studentId}:{$cluster->first()->id}",
                                'rapid',
                                'medium',
                                'تسجيل مزدوج سريع (أقل من 5 دقائق لنفس الطالب)',
                                $cluster
                            );
                        }
                        $cluster = collect([$curr]);
                    }
                }
                if ($cluster->count() >= 2) {
                    $groups[] = $this->formatDuplicateGroup(
                        "rapid:{$studentId}:{$cluster->first()->id}",
                        'rapid',
                        'medium',
                        'تسجيل مزدوج سريع (أقل من 5 دقائق لنفس الطالب)',
                        $cluster
                    );
                }
            }
        }

        // Sort high confidence first, then count desc
        usort($groups, function ($a, $b) {
            $ca = $a['confidence'] === 'high' ? 0 : 1;
            $cb = $b['confidence'] === 'high' ? 0 : 1;
            if ($ca !== $cb) {
                return $ca <=> $cb;
            }
            return $b['count'] <=> $a['count'];
        });

        $uniqueVoucherIds = [];
        $suspectedAmount = 0.0;
        foreach ($groups as $g) {
            foreach ($g['vouchers'] as $v) {
                if (!isset($uniqueVoucherIds[$v['id']])) {
                    $uniqueVoucherIds[$v['id']] = true;
                    $suspectedAmount = round($suspectedAmount + (float) $v['amount'], 2);
                }
            }
        }

        return [
            'summary' => [
                'groups_count' => count($groups),
                'high_confidence_count' => collect($groups)->where('confidence', 'high')->count(),
                'medium_confidence_count' => collect($groups)->where('confidence', 'medium')->count(),
                'suspected_vouchers_count' => count($uniqueVoucherIds),
                'suspected_amount_total' => $suspectedAmount,
            ],
            'groups' => $groups,
        ];
    }

    public function getDifferentPaymentItemsReport(int $branchId, array $filters = []): array
    {
        $diffType = in_array($filters['diff_type'] ?? 'all', ['all', 'multi_invoice', 'multi_fee_type', 'multi_installment', 'cross_year'], true)
            ? ($filters['diff_type'] ?? 'all')
            : 'all';
        $feeTypeId = !empty($filters['fee_type_id']) ? (int) $filters['fee_type_id'] : null;
        $paymentMethod = trim((string) ($filters['diag_payment_method'] ?? $filters['payment_method'] ?? ''));
        $fromDate = trim((string) ($filters['diag_from_date'] ?? $filters['from_date'] ?? ''));
        $toDate = trim((string) ($filters['diag_to_date'] ?? $filters['to_date'] ?? ''));
        $search = trim((string) ($filters['diag_search'] ?? $filters['search'] ?? ''));

        $payments = StudentPayment::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name',
                'academicYear:id,name',
                'receivedBy:id,name',
                'allocations.invoice.academicYear:id,name',
                'allocations.invoice.items.feeType:id,name,code',
                'allocations.installment:id,title,installment_number',
            ])
            ->where('branch_id', $branchId)
            ->where('status', StudentPayment::STATUS_POSTED)
            ->where('direction', StudentPayment::DIRECTION_PAYMENT)
            ->when($paymentMethod !== '', fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($fromDate !== '', fn ($q) => $q->whereDate('payment_date', '>=', $fromDate))
            ->when($toDate !== '', fn ($q) => $q->whereDate('payment_date', '<=', $toDate))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('receipt_number', 'like', $like)
                        ->orWhere('reference_no', 'like', $like)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $like));
                });
            })
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $items = [];
        $multiInvoiceCount = 0;
        $multiFeeTypeCount = 0;
        $multiInstallmentCount = 0;
        $crossYearCount = 0;
        $totalAmount = 0.0;

        foreach ($payments as $p) {
            if ($p->allocations->isEmpty()) {
                continue;
            }

            $invoiceIds = $p->allocations->pluck('invoice_id')->filter()->unique()->values();
            $installmentIds = $p->allocations->pluck('installment_id')->filter()->unique()->values();
            $invoiceYears = $p->allocations->map(fn ($a) => $a->invoice?->academic_year_id)->filter()->unique()->values();

            $feeTypesMap = [];
            foreach ($p->allocations as $alloc) {
                if (!$alloc->invoice) {
                    continue;
                }
                foreach ($alloc->invoice->items as $item) {
                    if ($item->feeType && !isset($feeTypesMap[$item->feeType->id])) {
                        $feeTypesMap[$item->feeType->id] = [
                            'id' => $item->feeType->id,
                            'name' => $item->feeType->name,
                            'code' => $item->feeType->code,
                        ];
                    }
                }
            }
            $feeTypes = array_values($feeTypesMap);

            $isMultiInvoice = $invoiceIds->count() > 1;
            $isMultiFeeType = count($feeTypes) > 1;
            $isMultiInstallment = $installmentIds->count() > 1;
            $isCrossYear = ($p->academic_year_id && $invoiceYears->contains(fn ($yid) => (int) $yid !== (int) $p->academic_year_id))
                || $invoiceYears->count() > 1;

            if (!($isMultiInvoice || $isMultiFeeType || $isMultiInstallment || $isCrossYear)) {
                continue;
            }

            if ($feeTypeId !== null && !isset($feeTypesMap[$feeTypeId])) {
                continue;
            }

            $matchesType = match ($diffType) {
                'multi_invoice' => $isMultiInvoice,
                'multi_fee_type' => $isMultiFeeType,
                'multi_installment' => $isMultiInstallment,
                'cross_year' => $isCrossYear,
                default => true,
            };

            if (!$matchesType) {
                continue;
            }

            $reasons = [];
            if ($isMultiInvoice) {
                $reasons[] = ['code' => 'multi_invoice', 'label' => "تعدد فواتير ({$invoiceIds->count()})"];
                $multiInvoiceCount++;
            }
            if ($isMultiFeeType) {
                $reasons[] = ['code' => 'multi_fee_type', 'label' => 'تعدد بنود رسوم (' . count($feeTypes) . ')'];
                $multiFeeTypeCount++;
            }
            if ($isMultiInstallment) {
                $reasons[] = ['code' => 'multi_installment', 'label' => "تعدد أقساط ({$installmentIds->count()})"];
                $multiInstallmentCount++;
            }
            if ($isCrossYear) {
                $reasons[] = ['code' => 'cross_year', 'label' => 'اختلاف سنة دراسية'];
                $crossYearCount++;
            }

            $amount = round((float) $p->amount, 2);
            $totalAmount = round($totalAmount + $amount, 2);

            $items[] = [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'student_id' => $p->student_id,
                'student_name' => $p->student?->user?->name ?? '—',
                'payment_method' => $p->payment_method,
                'payment_date' => $p->payment_date?->toDateString(),
                'academic_year_name' => $p->academicYear?->name,
                'amount' => $amount,
                'received_by_name' => $p->receivedBy?->name ?? '—',
                'invoices_count' => $invoiceIds->count(),
                'installments_count' => $installmentIds->count(),
                'fee_types_count' => count($feeTypes),
                'is_cross_year' => $isCrossYear,
                'reasons' => $reasons,
                'fee_types' => $feeTypes,
                'allocations_detail' => $p->allocations->map(fn ($a) => [
                    'invoice_number' => $a->invoice?->invoice_number ?? '—',
                    'academic_year' => $a->invoice?->academicYear?->name ?? '—',
                    'installment' => $a->installment?->title ?? ($a->installment?->installment_number ? "القسط {$a->installment->installment_number}" : 'على الفاتورة'),
                    'allocated_amount' => round((float) $a->allocated_amount, 2),
                ])->values()->all(),
            ];
        }

        return [
            'summary' => [
                'total_vouchers' => count($items),
                'total_amount' => $totalAmount,
                'multi_invoice_count' => $multiInvoiceCount,
                'multi_fee_type_count' => $multiFeeTypeCount,
                'multi_installment_count' => $multiInstallmentCount,
                'cross_year_count' => $crossYearCount,
            ],
            'items' => $items,
        ];
    }

    private function detectSequenceGaps(int $branchId): array
    {
        $numbers = StudentPayment::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->pluck('receipt_number')
            ->all();

        $byPrefix = [];
        foreach ($numbers as $num) {
            if (preg_match('/^(.*-)(\d+)$/', (string) $num, $m)) {
                $prefix = $m[1];
                $seq = (int) $m[2];
                $pad = strlen($m[2]);
                $byPrefix[$prefix]['pad'] = max($byPrefix[$prefix]['pad'] ?? 4, $pad);
                $byPrefix[$prefix]['seqs'][$seq] = true;
            }
        }

        $gaps = [];
        foreach ($byPrefix as $prefix => $meta) {
            $seqs = array_keys($meta['seqs']);
            sort($seqs);
            $pad = $meta['pad'];
            for ($i = 1; $i < count($seqs); $i++) {
                $prev = $seqs[$i - 1];
                $curr = $seqs[$i];
                if ($curr - $prev > 1) {
                    for ($missing = $prev + 1; $missing < $curr; $missing++) {
                        $gaps[] = [
                            'prefix' => $prefix,
                            'missing_number' => $prefix . str_pad((string) $missing, $pad, '0', STR_PAD_LEFT),
                            'between_from' => $prefix . str_pad((string) $prev, $pad, '0', STR_PAD_LEFT),
                            'between_to' => $prefix . str_pad((string) $curr, $pad, '0', STR_PAD_LEFT),
                        ];
                        if (count($gaps) >= 50) {
                            return $gaps;
                        }
                    }
                }
            }
        }

        return $gaps;
    }

    private function loadLedgerCountsMap(int $branchId, string $refType, array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $rows = StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('reference_type', $refType)
            ->whereIn('reference_id', $ids)
            ->groupBy('reference_id', 'entry_type')
            ->selectRaw('reference_id, entry_type, COUNT(*) as cnt')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $rid = (int) $row->reference_id;
            if (!isset($map[$rid])) {
                $map[$rid] = ['non_void' => 0, 'void' => 0];
            }
            if ($row->entry_type === StudentLedgerEntry::TYPE_VOID) {
                $map[$rid]['void'] += (int) $row->cnt;
            } else {
                $map[$rid]['non_void'] += (int) $row->cnt;
            }
        }

        return $map;
    }

    private function loadTransferLedgerCountsMap(int $branchId, array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        return StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('reference_type', FinanceTransferVoucher::class)
            ->whereIn('reference_id', $ids)
            ->whereIn('entry_type', [StudentLedgerEntry::TYPE_FEE_TRANSFER, StudentLedgerEntry::TYPE_PAYMENT_TRANSFER])
            ->groupBy('reference_id')
            ->selectRaw('reference_id, COUNT(*) as cnt')
            ->pluck('cnt', 'reference_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    private function err(string $code, string $severity, string $label, string $detail, ?float $delta = null): array
    {
        return [
            'code' => $code,
            'severity' => $severity,
            'label' => $label,
            'detail' => $detail,
            'delta' => $delta !== null ? round($delta, 2) : null,
        ];
    }

    private function errorsMatchFilters(array $errors, string $severityFilter, string $errorCodeFilter): bool
    {
        foreach ($errors as $e) {
            $okSeverity = $severityFilter === '' || $e['severity'] === $severityFilter;
            $okCode = $errorCodeFilter === '' || $e['code'] === $errorCodeFilter;
            if ($okSeverity && $okCode) {
                return true;
            }
        }

        return false;
    }

    private function maybeAddWindowGroup(array &$groups, $cluster, array $exactPairKeys, int $windowDays, string $dupMode): void
    {
        if ($cluster->count() < 2) {
            return;
        }

        if ($dupMode === 'all') {
            // Skip cluster if every pair was already reported as exact duplicate
            $ids = $cluster->pluck('id')->sort()->values()->all();
            $hasNewPair = false;
            for ($i = 0; $i < count($ids); $i++) {
                for ($j = $i + 1; $j < count($ids); $j++) {
                    if (!isset($exactPairKeys["{$ids[$i]}-{$ids[$j]}"])) {
                        $hasNewPair = true;
                        break 2;
                    }
                }
            }
            if (!$hasNewPair) {
                return;
            }
        }

        $first = $cluster->first();
        $groups[] = $this->formatDuplicateGroup(
            "win:{$first->student_id}:{$first->id}",
            'window',
            'medium',
            "نفس الطالب والمبلغ خلال {$windowDays} أيام",
            $cluster
        );
    }

    private function formatDuplicateGroup(string $key, string $matchType, string $confidence, string $label, $list): array
    {
        $vouchers = $list->map(fn ($p) => [
            'id' => $p->id,
            'receipt_number' => $p->receipt_number,
            'student_id' => $p->student_id,
            'student_name' => $p->student?->user?->name ?? '—',
            'amount' => round((float) $p->amount, 2),
            'payment_method' => $p->payment_method,
            'payment_date' => $p->payment_date?->toDateString(),
            'created_at' => $p->created_at?->format('Y-m-d H:i:s'),
            'reference_no' => $p->reference_no,
            'received_by_name' => $p->receivedBy?->name ?? '—',
            'status' => $p->status,
            'review_status' => $p->review_status ?: 'unreviewed',
            'posting_batch_number' => $p->postingBatch?->batch_number,
        ])->values()->all();

        return [
            'group_key' => $key,
            'match_type' => $matchType,
            'confidence' => $confidence,
            'label' => $label,
            'count' => count($vouchers),
            'total_amount' => round(array_sum(array_column($vouchers, 'amount')), 2),
            'vouchers' => $vouchers,
        ];
    }
}
