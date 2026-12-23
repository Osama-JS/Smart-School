<?php

namespace App\Services\Finance;

use App\Models\FeePlanItem;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FinanceFeeAdjustmentBatch;
use App\Models\FinanceFeeAdjustmentItem;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FeeAdjustmentService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentBillingService $billingService,
        private readonly StudentLedgerService $ledgerService,
        private readonly FinancialHoldService $holdService
    ) {
    }

    public function computeAdjustedAmount(
        float $oldAmount,
        string $direction,
        string $type,
        float $value,
        int $roundingStep = 0
    ): float {
        $delta = $type === FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE
            ? ($oldAmount * ($value / 100.0))
            : $value;

        $raw = $direction === FinanceFeeAdjustmentBatch::DIR_DECREASE
            ? ($oldAmount - $delta)
            : ($oldAmount + $delta);

        if ($roundingStep > 0) {
            $raw = round($raw / $roundingStep) * $roundingStep;
        }

        return max(0.0, round($raw, 2));
    }

    private function assertValidAdjustmentParams(string $direction, string $type, float $value): void
    {
        if ($value <= 0) {
            throw new InvalidArgumentException('يجب أن تكون قيمة التعديل أكبر من صفر.');
        }

        if (
            $direction === FinanceFeeAdjustmentBatch::DIR_DECREASE
            && $type === FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE
            && $value > 100
        ) {
            throw new InvalidArgumentException('لا يمكن أن تتجاوز نسبة خفض الرسوم 100%.');
        }
    }

    public function previewAdjustment(int $branchId, int $academicYearId, array $params): array
    {
        $direction = $params['direction'] ?? FinanceFeeAdjustmentBatch::DIR_INCREASE;
        $type = $params['adjustment_type'] ?? FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE;
        $value = (float) ($params['value'] ?? 0);
        $this->assertValidAdjustmentParams($direction, $type, $value);

        $rounding = (int) ($params['rounding_step'] ?? 0);
        $targetScope = $params['target_scope'] ?? FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES;
        $sectionId = !empty($params['section_id']) ? (int) $params['section_id'] : null;
        $gradeId = !empty($params['grade_id']) ? (int) $params['grade_id'] : null;
        $feeTypeId = !empty($params['fee_type_id']) ? (int) $params['fee_type_id'] : null;
        $effectiveDate = !empty($params['effective_date']) ? (string) $params['effective_date'] : now()->toDateString();

        $setting = $this->settingsService->getForBranch($branchId);
        $lockDate = $setting->accounting_lock_date?->toDateString();
        $isDateLocked = in_array($targetScope, [FinanceFeeAdjustmentBatch::SCOPE_INVOICES, FinanceFeeAdjustmentBatch::SCOPE_BOTH], true)
            && $lockDate !== null
            && $effectiveDate <= $lockDate;
        $lockWarning = $isDateLocked
            ? "تاريخ السريان ({$effectiveDate}) يقع ضمن الفترة المحاسبية المقفلة حتى {$lockDate}."
            : null;

        $structureRows = [];
        $invoiceRows = [];
        $totalBefore = 0.0;
        $totalAfter = 0.0;
        $structuresDelta = 0.0;
        $invoicesDelta = 0.0;

        if (in_array($targetScope, [FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES, FinanceFeeAdjustmentBatch::SCOPE_BOTH], true)) {
            foreach ($this->queryTargetStructures($branchId, $academicYearId, $sectionId, $gradeId, $feeTypeId) as $fs) {
                $old = round((float) $fs->amount, 2);
                $new = $this->computeAdjustedAmount($old, $direction, $type, $value, $rounding);
                $delta = round($new - $old, 2);

                $structureRows[] = [
                    'item_type' => FinanceFeeAdjustmentItem::TYPE_STRUCTURE,
                    'reference_id' => $fs->id,
                    'label' => ($fs->feeType?->name ?? 'بند') . ' — ' . ($fs->grade?->name ?? ($fs->section?->name ?? 'عام')),
                    'old_amount' => $old,
                    'new_amount' => $new,
                    'delta_amount' => $delta,
                ];
                $totalBefore = round($totalBefore + $old, 2);
                $totalAfter = round($totalAfter + $new, 2);
                $structuresDelta = round($structuresDelta + $delta, 2);
            }

            foreach ($this->queryTargetPlanItems($branchId, $academicYearId, $sectionId, $gradeId, $feeTypeId) as $pi) {
                $old = round((float) $pi->amount, 2);
                $new = $this->computeAdjustedAmount($old, $direction, $type, $value, $rounding);
                $delta = round($new - $old, 2);

                $structureRows[] = [
                    'item_type' => FinanceFeeAdjustmentItem::TYPE_PLAN_ITEM,
                    'reference_id' => $pi->id,
                    'label' => 'خطة: ' . ($pi->feePlan?->name ?? '') . ' — ' . ($pi->feeType?->name ?? 'بند'),
                    'old_amount' => $old,
                    'new_amount' => $new,
                    'delta_amount' => $delta,
                ];
                $totalBefore = round($totalBefore + $old, 2);
                $totalAfter = round($totalAfter + $new, 2);
                $structuresDelta = round($structuresDelta + $delta, 2);
            }
        }

        if (in_array($targetScope, [FinanceFeeAdjustmentBatch::SCOPE_INVOICES, FinanceFeeAdjustmentBatch::SCOPE_BOTH], true)) {
            foreach ($this->queryTargetInvoices($branchId, $academicYearId, $sectionId, $gradeId) as $inv) {
                $oldNet = round((float) $inv->net_total, 2);
                $base = $this->resolveInvoiceAdjustmentBase($inv, $feeTypeId);
                if ($base <= 0) {
                    continue;
                }

                $adjustedBase = $this->computeAdjustedAmount($base, $direction, $type, $value, $rounding);
                $delta = round($adjustedBase - $base, 2);
                if ($direction === FinanceFeeAdjustmentBatch::DIR_DECREASE && abs($delta) > $oldNet) {
                    $delta = -$oldNet;
                }
                $newNet = max(0.0, round($oldNet + $delta, 2));
                $actualDelta = round($newNet - $oldNet, 2);

                $invoiceRows[] = [
                    'item_type' => FinanceFeeAdjustmentItem::TYPE_INVOICE,
                    'reference_id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'student_name' => $inv->student?->user?->name ?? ('طالب #' . $inv->student_id),
                    'grade_name' => $inv->enrollment?->division?->grade?->name ?? '—',
                    'old_amount' => $oldNet,
                    'new_amount' => $newNet,
                    'delta_amount' => $actualDelta,
                ];
                $totalBefore = round($totalBefore + $oldNet, 2);
                $totalAfter = round($totalAfter + $newNet, 2);
                $invoicesDelta = round($invoicesDelta + $actualDelta, 2);
            }
        }

        return [
            'currency_symbol' => $setting->currency_symbol,
            'summary' => [
                'structures_count' => count($structureRows),
                'invoices_count' => count($invoiceRows),
                'total_before' => $totalBefore,
                'total_after' => $totalAfter,
                'total_delta' => round($totalAfter - $totalBefore, 2),
                'structures_delta' => $structuresDelta,
                'invoices_delta' => $invoicesDelta,
                'is_date_locked' => $isDateLocked,
                'lock_warning' => $lockWarning,
            ],
            'structure_rows' => $structureRows,
            'invoice_rows' => $invoiceRows,
        ];
    }

    public function executeAdjustment(
        int $branchId,
        int $academicYearId,
        array $params,
        int $actorId
    ): FinanceFeeAdjustmentBatch {
        $reason = trim((string) ($params['reason'] ?? ''));
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب قرار رفع أو خفض الرسوم.');
        }

        $value = (float) ($params['value'] ?? 0);
        $direction = $params['direction'] ?? FinanceFeeAdjustmentBatch::DIR_INCREASE;
        $type = $params['adjustment_type'] ?? FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE;
        $this->assertValidAdjustmentParams($direction, $type, $value);
        $rounding = (int) ($params['rounding_step'] ?? 0);
        $targetScope = $params['target_scope'] ?? FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES;
        $sectionId = !empty($params['section_id']) ? (int) $params['section_id'] : null;
        $gradeId = !empty($params['grade_id']) ? (int) $params['grade_id'] : null;
        $feeTypeId = !empty($params['fee_type_id']) ? (int) $params['fee_type_id'] : null;
        $effectiveDate = $params['effective_date'] ?? now()->toDateString();

        if (in_array($targetScope, [FinanceFeeAdjustmentBatch::SCOPE_INVOICES, FinanceFeeAdjustmentBatch::SCOPE_BOTH], true)) {
            $this->settingsService->assertDateNotLocked($branchId, $effectiveDate, false);
        }

        return DB::transaction(function () use (
            $branchId, $academicYearId, $params, $actorId, $reason, $value,
            $direction, $type, $rounding, $targetScope, $sectionId, $gradeId, $feeTypeId, $effectiveDate
        ) {
            $batchYear = (int) Carbon::parse($effectiveDate)->format('Y');
            $batchNumber = $this->settingsService->generateFeeAdjustmentBatchNumber($branchId, $batchYear);

            $batch = FinanceFeeAdjustmentBatch::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'academic_year_id' => $academicYearId,
                'batch_number' => $batchNumber,
                'direction' => $direction,
                'adjustment_type' => $type,
                'value' => $value,
                'rounding_step' => $rounding,
                'target_scope' => $targetScope,
                'section_id' => $sectionId,
                'grade_id' => $gradeId,
                'fee_type_id' => $feeTypeId,
                'effective_date' => $effectiveDate,
                'decision_ref' => $params['decision_ref'] ?? null,
                'reason' => $reason,
                'status' => FinanceFeeAdjustmentBatch::STATUS_COMPLETED,
                'created_by' => $actorId,
            ]);

            $structuresCount = 0;
            $invoicesCount = 0;
            $totalBefore = 0.0;
            $totalAfter = 0.0;

            if (in_array($targetScope, [FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES, FinanceFeeAdjustmentBatch::SCOPE_BOTH], true)) {
                foreach ($this->queryTargetStructures($branchId, $academicYearId, $sectionId, $gradeId, $feeTypeId) as $fs) {
                    $old = round((float) $fs->amount, 2);
                    $new = $this->computeAdjustedAmount($old, $direction, $type, $value, $rounding);
                    $delta = round($new - $old, 2);

                    if ($delta == 0.0) {
                        continue;
                    }

                    $fs->update(['amount' => $new]);
                    $batch->items()->create([
                        'item_type' => FinanceFeeAdjustmentItem::TYPE_STRUCTURE,
                        'reference_id' => $fs->id,
                        'label' => ($fs->feeType?->name ?? 'بند') . ' — ' . ($fs->grade?->name ?? ($fs->section?->name ?? 'عام')),
                        'old_amount' => $old,
                        'new_amount' => $new,
                        'delta_amount' => $delta,
                    ]);
                    $structuresCount++;
                    $totalBefore = round($totalBefore + $old, 2);
                    $totalAfter = round($totalAfter + $new, 2);
                }

                foreach ($this->queryTargetPlanItems($branchId, $academicYearId, $sectionId, $gradeId, $feeTypeId) as $pi) {
                    $old = round((float) $pi->amount, 2);
                    $new = $this->computeAdjustedAmount($old, $direction, $type, $value, $rounding);
                    $delta = round($new - $old, 2);

                    if ($delta == 0.0) {
                        continue;
                    }

                    $pi->update(['amount' => $new]);
                    $batch->items()->create([
                        'item_type' => FinanceFeeAdjustmentItem::TYPE_PLAN_ITEM,
                        'reference_id' => $pi->id,
                        'label' => 'خطة: ' . ($pi->feePlan?->name ?? '') . ' — ' . ($pi->feeType?->name ?? 'بند'),
                        'old_amount' => $old,
                        'new_amount' => $new,
                        'delta_amount' => $delta,
                    ]);
                    $structuresCount++;
                    $totalBefore = round($totalBefore + $old, 2);
                    $totalAfter = round($totalAfter + $new, 2);
                }
            }

            if (in_array($targetScope, [FinanceFeeAdjustmentBatch::SCOPE_INVOICES, FinanceFeeAdjustmentBatch::SCOPE_BOTH], true)) {
                $feeTypeName = $feeTypeId
                    ? (FeeType::withoutGlobalScope('branch_isolation')->find($feeTypeId)?->name ?? 'رسوم')
                    : 'الرسوم الدراسية';

                foreach ($this->queryTargetInvoices($branchId, $academicYearId, $sectionId, $gradeId) as $inv) {
                    $oldNet = round((float) $inv->net_total, 2);
                    $base = $this->resolveInvoiceAdjustmentBase($inv, $feeTypeId);
                    if ($base <= 0) {
                        continue;
                    }

                    $adjustedBase = $this->computeAdjustedAmount($base, $direction, $type, $value, $rounding);
                    $delta = round($adjustedBase - $base, 2);
                    if ($direction === FinanceFeeAdjustmentBatch::DIR_DECREASE && abs($delta) > $oldNet) {
                        $delta = -$oldNet;
                    }
                    if ($delta == 0.0) {
                        continue;
                    }

                    $invoiceItemId = null;
                    $discountId = null;

                    if ($delta > 0) {
                        $desc = "تسوية رفع {$feeTypeName} ({$batchNumber})";
                        $updatedInv = $this->billingService->appendItemToInvoice($inv, [
                            'fee_type_id' => $feeTypeId,
                            'description' => $desc,
                            'quantity' => 1,
                            'unit_amount' => $delta,
                            'tax_rate' => 0,
                            'entry_date' => $effectiveDate,
                            'due_date' => $effectiveDate,
                        ], $actorId);
                        $newNet = round((float) $updatedInv->net_total, 2);
                        $invoiceItemId = $updatedInv->items->sortByDesc('id')->first()?->id;
                    } else {
                        $absDelta = min(abs($delta), $oldNet);
                        $discount = StudentDiscount::withoutGlobalScope('branch_isolation')->create([
                            'branch_id' => $inv->branch_id,
                            'student_id' => $inv->student_id,
                            'invoice_id' => $inv->id,
                            'title' => "تسوية خفض {$feeTypeName} ({$batchNumber})",
                            'type' => 'fixed',
                            'value' => $absDelta,
                            'calculated_amount' => $absDelta,
                            'reason' => $reason,
                            'status' => StudentDiscount::STATUS_APPROVED,
                            'requested_by' => $actorId,
                            'approved_by' => $actorId,
                            'approved_at' => now(),
                        ]);
                        $discountId = $discount->id;

                        $updatedInv = $this->billingService->recalculateInvoiceTotals($inv);
                        $this->rebalanceOpenInstallments($updatedInv);

                        $this->ledgerService->recordEntry([
                            'branch_id' => $inv->branch_id,
                            'student_id' => $inv->student_id,
                            'academic_year_id' => $inv->academic_year_id,
                            'entry_date' => $effectiveDate,
                            'entry_type' => StudentLedgerEntry::TYPE_CREDIT_NOTE,
                            'reference_type' => StudentDiscount::class,
                            'reference_id' => $discount->id,
                            'debit' => 0.00,
                            'credit' => $absDelta,
                            'description' => "تسوية خفض رسوم ({$batchNumber}): {$reason}",
                            'created_by' => $actorId,
                        ]);

                        if ($updatedInv->student) {
                            $this->holdService->evaluateStudentHold($updatedInv->student, $updatedInv->academic_year_id);
                        }
                        $newNet = round((float) $updatedInv->net_total, 2);
                    }

                    $batch->items()->create([
                        'item_type' => FinanceFeeAdjustmentItem::TYPE_INVOICE,
                        'reference_id' => $inv->id,
                        'label' => "فاتورة {$inv->invoice_number} — " . ($inv->student?->user?->name ?? ''),
                        'old_amount' => $oldNet,
                        'new_amount' => $newNet,
                        'delta_amount' => round($newNet - $oldNet, 2),
                        'invoice_item_id' => $invoiceItemId,
                        'student_discount_id' => $discountId,
                    ]);
                    $invoicesCount++;
                    $totalBefore = round($totalBefore + $oldNet, 2);
                    $totalAfter = round($totalAfter + $newNet, 2);
                }
            }

            if (($structuresCount + $invoicesCount) === 0) {
                throw new InvalidArgumentException('لا توجد تسعيرات أو فواتير تتأثر بهذا التعديل وفق المعايير المختارة.');
            }

            $batch->update([
                'affected_structures_count' => $structuresCount,
                'affected_invoices_count' => $invoicesCount,
                'total_before' => $totalBefore,
                'total_after' => $totalAfter,
                'total_delta' => round($totalAfter - $totalBefore, 2),
            ]);

            return $batch->fresh(['items', 'academicYear', 'section', 'grade', 'feeType']);
        });
    }

    public function reverseAdjustmentBatch(
        FinanceFeeAdjustmentBatch $batch,
        int $actorId,
        string $reason
    ): FinanceFeeAdjustmentBatch {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب التراجع عن قرار التعديل.');
        }

        return DB::transaction(function () use ($batch, $actorId, $reason) {
            $lockedBatch = FinanceFeeAdjustmentBatch::withoutGlobalScope('branch_isolation')
                ->with('items')
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBatch->status === FinanceFeeAdjustmentBatch::STATUS_REVERSED) {
                throw new InvalidArgumentException('تم التراجع عن هذه الدفعة مسبقاً.');
            }

            if ($lockedBatch->items->contains('item_type', FinanceFeeAdjustmentItem::TYPE_INVOICE)) {
                $this->settingsService->assertDateNotLocked((int) $lockedBatch->branch_id, now()->toDateString(), false);
            }

            foreach ($lockedBatch->items as $item) {
                if ($item->item_type === FinanceFeeAdjustmentItem::TYPE_STRUCTURE) {
                    $fs = FeeStructure::withoutGlobalScope('branch_isolation')->find($item->reference_id);
                    if ($fs) {
                        $fs->update(['amount' => $item->old_amount]);
                    }
                } elseif ($item->item_type === FinanceFeeAdjustmentItem::TYPE_PLAN_ITEM) {
                    $pi = FeePlanItem::find($item->reference_id);
                    if ($pi) {
                        $pi->update(['amount' => $item->old_amount]);
                    }
                } elseif ($item->item_type === FinanceFeeAdjustmentItem::TYPE_INVOICE) {
                    $inv = StudentInvoice::withoutGlobalScope('branch_isolation')->find($item->reference_id);
                    if (!$inv || $inv->status === StudentInvoice::STATUS_CANCELLED) {
                        continue;
                    }

                    $absDelta = round(abs((float) $item->delta_amount), 2);

                    if ($item->invoice_item_id) {
                        StudentInvoiceItem::where('id', $item->invoice_item_id)->delete();
                        $updatedInv = $this->billingService->recalculateInvoiceTotals($inv);
                        $this->rebalanceOpenInstallments($updatedInv);

                        $this->ledgerService->recordEntry([
                            'branch_id' => $inv->branch_id,
                            'student_id' => $inv->student_id,
                            'academic_year_id' => $inv->academic_year_id,
                            'entry_date' => now()->toDateString(),
                            'entry_type' => StudentLedgerEntry::TYPE_VOID,
                            'reference_type' => FinanceFeeAdjustmentBatch::class,
                            'reference_id' => $lockedBatch->id,
                            'debit' => 0.00,
                            'credit' => $absDelta,
                            'description' => "عكس رفع رسوم ({$lockedBatch->batch_number}): {$reason}",
                            'created_by' => $actorId,
                        ]);

                        if ($updatedInv->student) {
                            $this->holdService->evaluateStudentHold($updatedInv->student, $updatedInv->academic_year_id);
                        }
                    } elseif ($item->student_discount_id) {
                        $disc = StudentDiscount::withoutGlobalScope('branch_isolation')->find($item->student_discount_id);
                        if ($disc) {
                            $disc->update([
                                'status' => StudentDiscount::STATUS_REJECTED,
                                'rejection_reason' => "تراجع عن قرار الخفض {$lockedBatch->batch_number}: {$reason}",
                            ]);
                        }
                        $updatedInv = $this->billingService->recalculateInvoiceTotals($inv);
                        $this->rebalanceOpenInstallments($updatedInv);

                        $this->ledgerService->recordEntry([
                            'branch_id' => $inv->branch_id,
                            'student_id' => $inv->student_id,
                            'academic_year_id' => $inv->academic_year_id,
                            'entry_date' => now()->toDateString(),
                            'entry_type' => StudentLedgerEntry::TYPE_ADJUSTMENT,
                            'reference_type' => FinanceFeeAdjustmentBatch::class,
                            'reference_id' => $lockedBatch->id,
                            'debit' => $absDelta,
                            'credit' => 0.00,
                            'description' => "عكس خفض رسوم ({$lockedBatch->batch_number}): {$reason}",
                            'created_by' => $actorId,
                        ]);

                        if ($updatedInv->student) {
                            $this->holdService->evaluateStudentHold($updatedInv->student, $updatedInv->academic_year_id);
                        }
                    }
                }
            }

            $lockedBatch->update([
                'status' => FinanceFeeAdjustmentBatch::STATUS_REVERSED,
                'reversed_by' => $actorId,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ]);

            return $lockedBatch->fresh(['items', 'reversedBy']);
        });
    }

    private function queryTargetStructures(int $branchId, int $academicYearId, ?int $sectionId, ?int $gradeId, ?int $feeTypeId): Collection
    {
        return FeeStructure::withoutGlobalScope('branch_isolation')
            ->with(['feeType:id,name', 'section:id,name', 'grade:id,name,section_id'])
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->when($feeTypeId !== null, fn ($q) => $q->where('fee_type_id', $feeTypeId))
            ->when($gradeId !== null, fn ($q) => $q->where('grade_id', $gradeId))
            ->when($sectionId !== null && $gradeId === null, function ($q) use ($sectionId) {
                $q->where(function ($sub) use ($sectionId) {
                    $sub->where('section_id', $sectionId)
                        ->orWhereHas('grade', fn ($gq) => $gq->where('section_id', $sectionId));
                });
            })
            ->get();
    }

    private function queryTargetPlanItems(int $branchId, int $academicYearId, ?int $sectionId, ?int $gradeId, ?int $feeTypeId): Collection
    {
        return FeePlanItem::with(['feePlan', 'feeType:id,name'])
            ->when($feeTypeId !== null, fn ($q) => $q->where('fee_type_id', $feeTypeId))
            ->whereHas('feePlan', function ($q) use ($branchId, $academicYearId, $sectionId, $gradeId) {
                $q->withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('is_active', true)
                    ->when($gradeId !== null, fn ($gq) => $gq->where('grade_id', $gradeId))
                    ->when($sectionId !== null && $gradeId === null, fn ($sq) => $sq->where('section_id', $sectionId));
            })
            ->get();
    }

    private function queryTargetInvoices(int $branchId, int $academicYearId, ?int $sectionId, ?int $gradeId): Collection
    {
        return StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'enrollment.division.grade:id,name,section_id', 'items'])
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->when($gradeId !== null, fn ($q) => $q->whereHas('enrollment.division', fn ($dq) => $dq->where('grade_id', $gradeId)))
            ->when($sectionId !== null && $gradeId === null, fn ($q) => $q->whereHas('enrollment.division.grade', fn ($gq) => $gq->where('section_id', $sectionId)))
            ->orderBy('id')
            ->get();
    }

    private function resolveInvoiceAdjustmentBase(StudentInvoice $invoice, ?int $feeTypeId): float
    {
        if ($feeTypeId === null) {
            return round((float) $invoice->net_total, 2);
        }

        return round((float) $invoice->items
            ->where('fee_type_id', $feeTypeId)
            ->sum(fn (StudentInvoiceItem $item) => (float) $item->line_total), 2);
    }

    private function rebalanceOpenInstallments(StudentInvoice $invoice): void
    {
        $open = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('invoice_id', $invoice->id)
            ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
            ->where('remaining_amount', '>', 0)
            ->orderBy('installment_number')
            ->lockForUpdate()
            ->get();

        $targetRemaining = round((float) $invoice->remaining_balance, 2);
        if ($open->isEmpty()) {
            if ($targetRemaining > 0) {
                $nextNo = (int) StudentInstallment::withoutGlobalScope('branch_isolation')
                    ->where('invoice_id', $invoice->id)
                    ->max('installment_number') + 1;
                StudentInstallment::withoutGlobalScope('branch_isolation')->create([
                    'invoice_id' => $invoice->id,
                    'branch_id' => $invoice->branch_id,
                    'student_id' => $invoice->student_id,
                    'installment_number' => $nextNo,
                    'title' => 'تسوية رسوم',
                    'due_date' => now()->toDateString(),
                    'amount' => $targetRemaining,
                    'paid_amount' => 0.00,
                    'remaining_amount' => $targetRemaining,
                    'status' => StudentInstallment::STATUS_PENDING,
                ]);
            }
            return;
        }

        $currentSum = round((float) $open->sum('remaining_amount'), 2);
        if ($currentSum <= 0) {
            return;
        }

        $assigned = 0.0;
        $lastIdx = $open->count() - 1;
        $today = now()->toDateString();

        foreach ($open->values() as $idx => $inst) {
            if ($targetRemaining <= 0) {
                $newRem = 0.0;
            } elseif ($idx === $lastIdx) {
                $newRem = max(0.0, round($targetRemaining - $assigned, 2));
            } else {
                $ratio = (float) $inst->remaining_amount / $currentSum;
                $newRem = round($targetRemaining * $ratio, 2);
                $assigned = round($assigned + $newRem, 2);
            }

            $paid = (float) $inst->paid_amount;
            $status = $newRem <= 0
                ? StudentInstallment::STATUS_PAID
                : (($inst->due_date && $inst->due_date->toDateString() < $today)
                    ? StudentInstallment::STATUS_OVERDUE
                    : ($paid > 0 ? StudentInstallment::STATUS_PARTIAL : StudentInstallment::STATUS_PENDING));

            $inst->update([
                'amount' => round($paid + $newRem, 2),
                'remaining_amount' => $newRem,
                'status' => $status,
            ]);
        }
    }
}
