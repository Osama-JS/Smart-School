<?php

namespace App\Services\Finance;

use App\Models\DiscountRule;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeePlan;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FinanceBillingBatch;
use App\Models\FinanceSponsorStudent;
use App\Models\Grade;
use App\Models\InstallmentPlan;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StudentBillingService
{
    public function __construct(
        private readonly FinanceSettingsService $settingsService,
        private readonly StudentLedgerService $ledgerService,
        private readonly FinancialHoldService $holdService
    ) {
    }

    public function isNewStudent(Student $student, int $academicYearId): bool
    {
        return !Enrollment::where('student_id', $student->id)
            ->where('academic_year_id', '!=', $academicYearId)
            ->exists();
    }

    public function calculateApplicableStructures(
        Student $student,
        Enrollment $enrollment,
        int $branchId,
        int $academicYearId
    ): Collection {
        $enrollment->loadMissing('division.grade');
        $gradeId = $enrollment->division?->grade_id;
        $sectionId = $enrollment->division?->grade?->section_id;

        $structures = FeeStructure::withoutGlobalScope('branch_isolation')
            ->with('feeType')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->where(function ($q) use ($gradeId, $sectionId) {
                $q->where(function ($all) {
                    $all->whereNull('section_id')->whereNull('grade_id');
                });
                if ($sectionId !== null) {
                    $q->orWhere(function ($sec) use ($sectionId) {
                        $sec->where('section_id', $sectionId)->whereNull('grade_id');
                    });
                }
                if ($gradeId !== null) {
                    $q->orWhere('grade_id', $gradeId);
                }
            })
            ->get();

        $hasTransport = (bool) $student->transport_subscription;
        $isNew = $this->isNewStudent($student, $academicYearId);

        return $structures->filter(function (FeeStructure $structure) use ($hasTransport, $isNew) {
            if ($structure->feeType && !$structure->feeType->is_active) {
                return false;
            }
            if ($structure->applies_only_to_transport_subscribers && !$hasTransport) {
                return false;
            }

            $scope = $structure->feeType?->student_scope ?? FeeType::SCOPE_ALL;
            return match ($scope) {
                FeeType::SCOPE_TRANSPORT_ONLY => $hasTransport,
                FeeType::SCOPE_NEW_ONLY => $isNew,
                FeeType::SCOPE_RETURNING_ONLY => !$isNew,
                default => true,
            };
        })->values();
    }

    public function detectSiblingDiscountRule(Student $student, int $branchId, int $academicYearId): ?DiscountRule
    {
        $rule = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('rule_kind', DiscountRule::KIND_SIBLING)
            ->where('is_active', true)
            ->orderByDesc('value')
            ->first();

        if (!$rule) {
            return null;
        }

        $parentIds = DB::table('parent_student')
            ->where('student_id', $student->id)
            ->pluck('parent_id')
            ->all();

        if (empty($parentIds)) {
            return null;
        }

        $siblingStudentIds = DB::table('parent_student')
            ->whereIn('parent_id', $parentIds)
            ->pluck('student_id')
            ->unique()
            ->all();

        $enrolledSiblingsCount = Enrollment::whereIn('student_id', $siblingStudentIds)
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'active')
            ->distinct('student_id')
            ->count('student_id');

        $minCount = (int) ($rule->sibling_min_count ?? 2);

        return $enrolledSiblingsCount >= $minCount ? $rule : null;
    }

    public function calculateCarryForwardBalance(Student $student, int $branchId, int $academicYearId): float
    {
        $total = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('student_id', $student->id)
            ->where('academic_year_id', '!=', $academicYearId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->where('remaining_balance', '>', 0)
            ->sum('remaining_balance');

        return round((float) $total, 2);
    }

    public function createInvoiceForStudent(Student $student, array $options, ?int $actorId = null): StudentInvoice
    {
        return DB::transaction(function () use ($student, $options, $actorId) {
            $branchId = (int) $options['branch_id'];
            $academicYearId = (int) $options['academic_year_id'];
            $issueDate = $options['issue_date'] ?? now()->toDateString();
            $this->settingsService->assertDateNotLocked($branchId, $issueDate, false);
            $isTaxExempt = (bool) ($options['is_tax_exempt'] ?? false);
            $includeCarryForward = (bool) ($options['include_carry_forward'] ?? false);
            $applySiblingDiscount = (bool) ($options['apply_sibling_discount'] ?? true);
            $notifyParents = array_key_exists('notify_parents', $options) ? (bool) $options['notify_parents'] : true;
            $billingBatchId = !empty($options['billing_batch_id']) ? (int) $options['billing_batch_id'] : null;
            $proration = isset($options['proration_percent'])
                ? max(1.0, min(100.0, (float) $options['proration_percent']))
                : 100.0;

            $enrollment = isset($options['enrollment_id'])
                ? Enrollment::find($options['enrollment_id'])
                : Enrollment::where('student_id', $student->id)
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', 'active')
                    ->first();

            $setting = $this->settingsService->getForBranch($branchId);
            $invoiceYear = (int) Carbon::parse($issueDate)->format('Y');
            $invoiceNumber = $this->settingsService->generateInvoiceNumber($branchId, $invoiceYear);

            $rawItems = $options['items'] ?? null;
            $preparedItems = [];
            $selectedFeePlan = !empty($options['fee_plan_id'])
                ? FeePlan::withoutGlobalScope('branch_isolation')
                    ->with(['items.feeType', 'defaultInstallmentPlan.items'])
                    ->where('branch_id', $branchId)
                    ->find((int) $options['fee_plan_id'])
                : null;

            if (is_array($rawItems) && !empty($rawItems)) {
                foreach ($rawItems as $item) {
                    $qty = round((float) ($item['quantity'] ?? 1), 2);
                    $unitAmount = round((float) ($item['unit_amount'] ?? 0), 2);
                    $feeType = isset($item['fee_type_id'])
                        ? FeeType::withoutGlobalScope('branch_isolation')->find($item['fee_type_id'])
                        : null;
                    if ($proration < 100.0 && (!$feeType || $feeType->billing_frequency !== FeeType::FREQ_ONE_TIME)) {
                        $unitAmount = round($unitAmount * ($proration / 100.0), 2);
                    }
                    $structure = isset($item['fee_structure_id'])
                        ? FeeStructure::withoutGlobalScope('branch_isolation')->find($item['fee_structure_id'])
                        : null;
                    $taxRate = isset($item['tax_rate'])
                        ? ($setting->vat_enabled && !$isTaxExempt ? round((float) $item['tax_rate'], 2) : 0.0)
                        : $this->settingsService->resolveTaxRate($setting, $feeType, $structure, $isTaxExempt);
                    $lineBase = round($qty * $unitAmount, 2);
                    $discountAmount = round((float) ($item['discount_amount'] ?? 0), 2);
                    $taxableBase = max(0, round($lineBase - $discountAmount, 2));
                    $taxAmount = round($taxableBase * ($taxRate / 100), 2);
                    $lineTotal = round($taxableBase + $taxAmount, 2);

                    $preparedItems[] = [
                        'fee_type_id' => $feeType?->id,
                        'fee_structure_id' => $structure?->id,
                        'description' => $item['description'] ?? ($feeType?->name ?? 'بند رسوم'),
                        'quantity' => $qty,
                        'unit_amount' => $unitAmount,
                        'discount_amount' => $discountAmount,
                        'tax_rate' => $taxRate,
                        'tax_amount' => $taxAmount,
                        'line_total' => $lineTotal,
                        '_is_discountable' => $feeType ? (bool) $feeType->is_discountable : true,
                    ];
                }
            } elseif ($selectedFeePlan) {
                $hasTransport = (bool) $student->transport_subscription;
                $isNew = $this->isNewStudent($student, $academicYearId);

                foreach ($selectedFeePlan->items as $planItem) {
                    $feeType = $planItem->feeType;
                    if ($feeType && !$feeType->is_active) {
                        continue;
                    }
                    $scope = $feeType?->student_scope ?? FeeType::SCOPE_ALL;
                    if ($scope === FeeType::SCOPE_TRANSPORT_ONLY && !$hasTransport) {
                        continue;
                    }
                    if ($scope === FeeType::SCOPE_NEW_ONLY && !$isNew) {
                        continue;
                    }
                    if ($scope === FeeType::SCOPE_RETURNING_ONLY && $isNew) {
                        continue;
                    }

                    $unitAmount = round((float) $planItem->amount, 2);
                    if ($proration < 100.0 && (!$feeType || $feeType->billing_frequency !== FeeType::FREQ_ONE_TIME)) {
                        $unitAmount = round($unitAmount * ($proration / 100.0), 2);
                    }
                    $taxRate = $setting->vat_enabled && !$isTaxExempt
                        ? ($planItem->tax_rate_override !== null
                            ? round((float) $planItem->tax_rate_override, 2)
                            : ($feeType && $feeType->is_taxable ? round((float) $setting->vat_rate, 2) : 0.0))
                        : 0.0;
                    $taxAmount = round($unitAmount * ($taxRate / 100), 2);
                    $lineTotal = round($unitAmount + $taxAmount, 2);

                    $preparedItems[] = [
                        'fee_type_id' => $feeType?->id,
                        'fee_structure_id' => null,
                        'description' => $feeType?->name ?? 'بند رسوم',
                        'quantity' => 1.00,
                        'unit_amount' => $unitAmount,
                        'discount_amount' => 0.00,
                        'tax_rate' => $taxRate,
                        'tax_amount' => $taxAmount,
                        'line_total' => $lineTotal,
                        '_is_discountable' => $feeType ? (bool) $feeType->is_discountable : true,
                    ];
                }
            } elseif ($enrollment) {
                $structures = $this->calculateApplicableStructures($student, $enrollment, $branchId, $academicYearId);
                foreach ($structures as $structure) {
                    $feeType = $structure->feeType;
                    $unitAmount = round((float) $structure->amount, 2);
                    if ($proration < 100.0 && (!$feeType || $feeType->billing_frequency !== FeeType::FREQ_ONE_TIME)) {
                        $unitAmount = round($unitAmount * ($proration / 100.0), 2);
                    }
                    $taxRate = $this->settingsService->resolveTaxRate($setting, $feeType, $structure, $isTaxExempt);
                    $taxAmount = round($unitAmount * ($taxRate / 100), 2);
                    $lineTotal = round($unitAmount + $taxAmount, 2);

                    $preparedItems[] = [
                        'fee_type_id' => $feeType?->id,
                        'fee_structure_id' => $structure->id,
                        'description' => $feeType?->name ?? 'بند رسوم',
                        'quantity' => 1.00,
                        'unit_amount' => $unitAmount,
                        'discount_amount' => 0.00,
                        'tax_rate' => $taxRate,
                        'tax_amount' => $taxAmount,
                        'line_total' => $lineTotal,
                        '_is_discountable' => $feeType ? (bool) $feeType->is_discountable : true,
                    ];
                }
            }

            $subtotal = round(array_sum(array_map(fn ($i) => round($i['quantity'] * $i['unit_amount'], 2), $preparedItems)), 2);
            $discountableBase = round(array_sum(array_map(
                fn ($i) => !empty($i['_is_discountable']) ? max(0, round(($i['quantity'] * $i['unit_amount']) - $i['discount_amount'], 2)) : 0,
                $preparedItems
            )), 2);
            $itemDiscountTotal = round(array_sum(array_column($preparedItems, 'discount_amount')), 2);
            $taxTotal = round(array_sum(array_column($preparedItems, 'tax_amount')), 2);
            $carryForward = $includeCarryForward
                ? $this->calculateCarryForwardBalance($student, $branchId, $academicYearId)
                : 0.0;

            $requestedPlanId = !empty($options['installment_plan_id'])
                ? (int) $options['installment_plan_id']
                : ($selectedFeePlan?->default_installment_plan_id ? (int) $selectedFeePlan->default_installment_plan_id : null);

            $installmentPlan = $this->resolveInstallmentPlan(
                $branchId,
                $academicYearId,
                $requestedPlanId
            );

            $invoice = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                'enrollment_id' => $enrollment?->id,
                'academic_year_id' => $academicYearId,
                'installment_plan_id' => $installmentPlan?->id,
                'billing_batch_id' => $billingBatchId,
                'invoice_number' => $invoiceNumber,
                'issue_date' => $issueDate,
                'subtotal' => $subtotal,
                'discount_total' => $itemDiscountTotal,
                'tax_total' => $taxTotal,
                'carry_forward_amount' => $carryForward,
                'net_total' => max(0, round($subtotal - $itemDiscountTotal + $taxTotal + $carryForward, 2)),
                'paid_total' => 0.00,
                'remaining_balance' => max(0, round($subtotal - $itemDiscountTotal + $taxTotal + $carryForward, 2)),
                'status' => StudentInvoice::STATUS_ISSUED,
                'is_tax_exempt' => $isTaxExempt,
                'notes' => $options['notes'] ?? null,
                'created_by' => $actorId,
            ]);

            foreach ($preparedItems as $itemData) {
                unset($itemData['_is_discountable']);
                $invoice->items()->create($itemData);
            }

            // Automatic discount evaluation (tiered siblings, applicable fee types, stacking policy & caps)
            if (($applySiblingDiscount || !empty($options['discount_plan_id'])) && $discountableBase > 0) {
                $policyService = app(DiscountPolicyService::class);
                $policyItems = array_map(fn ($i) => [
                    'fee_type_id' => $i['fee_type_id'] ?? null,
                    'line_base' => max(0, round(($i['quantity'] * $i['unit_amount']) - $i['discount_amount'], 2)),
                    'is_discountable' => !empty($i['_is_discountable']),
                ], $preparedItems);

                $enrollment?->loadMissing('division.grade');
                $eval = $policyService->evaluateAutomaticDiscounts(
                    $student,
                    $branchId,
                    $academicYearId,
                    $policyItems,
                    !empty($options['discount_plan_id']) ? (int) $options['discount_plan_id'] : null,
                    $issueDate,
                    $enrollment?->division?->grade_id,
                    $enrollment?->division?->grade?->section_id
                );

                foreach ($eval['applied'] as $applied) {
                    $autoApprove = empty($applied['requires_approval']);
                    StudentDiscount::withoutGlobalScope('branch_isolation')->create([
                        'branch_id' => $branchId,
                        'student_id' => $student->id,
                        'invoice_id' => $invoice->id,
                        'discount_rule_id' => $applied['discount_rule_id'] ?? null,
                        'title' => $applied['title'],
                        'type' => $applied['type'],
                        'value' => $applied['value'],
                        'calculated_amount' => $applied['calculated_amount'],
                        'reason' => $applied['reason'] ?? 'خصم تلقائي',
                        'status' => $autoApprove ? StudentDiscount::STATUS_APPROVED : StudentDiscount::STATUS_PENDING,
                        'requested_by' => $actorId,
                        'approved_by' => $autoApprove ? $actorId : null,
                        'approved_at' => $autoApprove ? now() : null,
                    ]);
                }
            }

            $invoice = $this->recalculateInvoiceTotals($invoice);
            $this->generateInstallmentsForInvoice($invoice, $installmentPlan, $issueDate);

            if ((float) $invoice->net_total > 0) {
                $this->ledgerService->recordEntry([
                    'branch_id' => $branchId,
                    'student_id' => $student->id,
                    'academic_year_id' => $academicYearId,
                    'entry_date' => $issueDate,
                    'entry_type' => StudentLedgerEntry::TYPE_INVOICE,
                    'reference_type' => StudentInvoice::class,
                    'reference_id' => $invoice->id,
                    'debit' => (float) $invoice->net_total,
                    'credit' => 0.00,
                    'description' => "إصدار فاتورة {$invoice->invoice_number}",
                    'created_by' => $actorId,
                ]);
            }

            $this->holdService->evaluateStudentHold($student, $academicYearId);

            $loaded = $invoice->fresh(['items', 'installments', 'discounts', 'installmentPlan']);

            if ($notifyParents) {
                DB::afterCommit(function () use ($loaded) {
                    try {
                        app(\App\Services\AutomaticNotificationService::class)->notifyInvoiceIssued($loaded);
                    } catch (\Throwable $e) {
                        // Non-blocking notification failure
                    }
                });
            }

            return $loaded;
        });
    }

    public function bulkGenerateInvoices(
        int $branchId,
        int $academicYearId,
        array $filters = [],
        array $options = [],
        ?int $actorId = null
    ): array {
        $enrollments = Enrollment::with(['student', 'division.grade'])
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'active')
            ->whereHas('division', function ($q) use ($branchId, $filters) {
                $q->where('branch_id', $branchId);
                if (!empty($filters['division_id'])) {
                    $q->where('id', (int) $filters['division_id']);
                }
                if (!empty($filters['grade_id'])) {
                    $q->where('grade_id', (int) $filters['grade_id']);
                }
                if (!empty($filters['section_id'])) {
                    $q->whereHas('grade', fn ($gq) => $gq->where('section_id', (int) $filters['section_id']));
                }
            })
            ->get();

        $existingStudentIds = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->pluck('student_id')
            ->unique()
            ->all();

        $createdIds = [];
        $skipped = 0;

        foreach ($enrollments as $enrollment) {
            if (!$enrollment->student || in_array($enrollment->student_id, $existingStudentIds, true)) {
                $skipped++;
                continue;
            }

            $invoiceOptions = array_merge($options, [
                'branch_id' => $branchId,
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollment->id,
            ]);

            $invoice = $this->createInvoiceForStudent($enrollment->student, $invoiceOptions, $actorId);
            $createdIds[] = $invoice->id;
            $existingStudentIds[] = $enrollment->student_id;
        }

        return [
            'created_count' => count($createdIds),
            'skipped_count' => $skipped,
            'invoice_ids' => $createdIds,
        ];
    }

    public function addDiscount(StudentInvoice $invoice, array $data, ?int $actorId = null): StudentDiscount
    {
        return DB::transaction(function () use ($invoice, $data, $actorId) {
            $lockedInvoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === StudentInvoice::STATUS_CANCELLED) {
                throw new InvalidArgumentException('لا يمكن إضافة خصم على فاتورة ملغاة.');
            }

            $rule = isset($data['discount_rule_id'])
                ? DiscountRule::withoutGlobalScope('branch_isolation')->find($data['discount_rule_id'])
                : null;

            $type = $data['type'] ?? ($rule?->type ?? DiscountRule::TYPE_FIXED);
            $value = round((float) ($data['value'] ?? ($rule?->value ?? 0)), 2);
            $maxAmount = isset($data['max_amount'])
                ? (float) $data['max_amount']
                : ($rule?->max_amount !== null ? (float) $rule->max_amount : null);

            $lockedInvoice->loadMissing(['items.feeType', 'discounts']);
            $policyService = app(DiscountPolicyService::class);
            $policyItems = $lockedInvoice->items->map(fn (StudentInvoiceItem $item) => [
                'fee_type_id' => $item->fee_type_id,
                'line_base' => max(0, round(((float) $item->quantity * (float) $item->unit_amount) - (float) $item->discount_amount, 2)),
                'is_discountable' => $item->feeType ? (bool) $item->feeType->is_discountable : true,
            ])->all();

            $applicableBase = $policyService->computeApplicableBase(
                $policyItems,
                $rule?->applicable_fee_type_ids
            );
            $totalDiscountableBase = $policyService->computeApplicableBase($policyItems, null);
            $baseAmount = $applicableBase > 0
                ? $applicableBase
                : (($rule && !empty($rule->applicable_fee_type_ids)) ? 0.0 : ($totalDiscountableBase > 0 ? $totalDiscountableBase : max(0, round((float) $lockedInvoice->subtotal, 2))));
            $calculated = $this->computeDiscountAmount($type, $value, $baseAmount, $maxAmount);

            $explicitAutoApprove = (bool) ($data['auto_approve'] ?? false);
            $requiresApproval = $explicitAutoApprove
                ? false
                : (bool) ($data['requires_approval'] ?? ($rule?->requires_approval ?? true));

            if (!$explicitAutoApprove) {
                $activePlan = $policyService->resolveActivePlan((int) $lockedInvoice->branch_id, (int) $lockedInvoice->academic_year_id);
                if ($activePlan) {
                    $existingApproved = (float) $lockedInvoice->discounts
                        ->where('status', StudentDiscount::STATUS_APPROVED)
                        ->sum('calculated_amount');
                    $newTotal = $existingApproved + $calculated;
                    $exceedsPct = $activePlan->max_total_discount_percent !== null
                        && (float) $activePlan->max_total_discount_percent > 0
                        && $totalDiscountableBase > 0
                        && $newTotal > round($totalDiscountableBase * ((float) $activePlan->max_total_discount_percent / 100.0), 2);
                    $exceedsAmt = $activePlan->max_total_discount_amount !== null
                        && (float) $activePlan->max_total_discount_amount > 0
                        && $newTotal > (float) $activePlan->max_total_discount_amount;
                    if ($exceedsPct || $exceedsAmt) {
                        $requiresApproval = true;
                    }
                }
            }

            $discount = StudentDiscount::withoutGlobalScope('branch_isolation')->create([
                'branch_id' => $lockedInvoice->branch_id,
                'student_id' => $lockedInvoice->student_id,
                'invoice_id' => $lockedInvoice->id,
                'discount_rule_id' => $rule?->id,
                'title' => $data['title'] ?? ($rule?->name ?? 'خصم'),
                'type' => $type,
                'value' => $value,
                'calculated_amount' => $calculated,
                'reason' => $data['reason'] ?? null,
                'status' => $requiresApproval ? StudentDiscount::STATUS_PENDING : StudentDiscount::STATUS_APPROVED,
                'requested_by' => $actorId,
                'approved_by' => $requiresApproval ? null : $actorId,
                'approved_at' => $requiresApproval ? null : now(),
            ]);

            if (!$requiresApproval) {
                $this->applyApprovedDiscountToInvoice($lockedInvoice, $discount, $actorId);
            }

            return $discount->fresh();
        });
    }

    public function approveDiscount(StudentDiscount $discount, int $approverId): StudentDiscount
    {
        return DB::transaction(function () use ($discount, $approverId) {
            $lockedDiscount = StudentDiscount::withoutGlobalScope('branch_isolation')
                ->whereKey($discount->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDiscount->status !== StudentDiscount::STATUS_PENDING) {
                throw new InvalidArgumentException('تمت مراجعة هذا الخصم مسبقاً.');
            }

            $lockedInvoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->whereKey($lockedDiscount->invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === StudentInvoice::STATUS_CANCELLED) {
                throw new InvalidArgumentException('لا يمكن اعتماد خصم على فاتورة ملغاة.');
            }

            $lockedDiscount->update([
                'status' => StudentDiscount::STATUS_APPROVED,
                'approved_by' => $approverId,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            $this->applyApprovedDiscountToInvoice($lockedInvoice, $lockedDiscount, $approverId);

            return $lockedDiscount->fresh();
        });
    }

    public function rejectDiscount(StudentDiscount $discount, int $approverId, ?string $reason = null): StudentDiscount
    {
        return DB::transaction(function () use ($discount, $approverId, $reason) {
            $lockedDiscount = StudentDiscount::withoutGlobalScope('branch_isolation')
                ->whereKey($discount->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDiscount->status !== StudentDiscount::STATUS_PENDING) {
                throw new InvalidArgumentException('تمت مراجعة هذا الخصم مسبقاً.');
            }

            $lockedDiscount->update([
                'status' => StudentDiscount::STATUS_REJECTED,
                'approved_by' => $approverId,
                'approved_at' => now(),
                'rejection_reason' => $reason,
            ]);

            return $lockedDiscount->fresh();
        });
    }

    public function revokeApprovedDiscount(StudentDiscount $discount, int $actorId, string $reason): StudentDiscount
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('يجب إدخال سبب واضح لعكس أو إلغاء الخصم المعتمد.');
        }

        return DB::transaction(function () use ($discount, $actorId, $reason) {
            $lockedDiscount = StudentDiscount::withoutGlobalScope('branch_isolation')
                ->whereKey($discount->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDiscount->status !== StudentDiscount::STATUS_APPROVED) {
                throw new InvalidArgumentException('لا يمكن عكس إلا الخصومات المعتمدة حالياً.');
            }

            $lockedInvoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->whereKey($lockedDiscount->invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === StudentInvoice::STATUS_CANCELLED) {
                throw new InvalidArgumentException('لا يمكن عكس خصم على فاتورة ملغاة.');
            }

            $linkedToActiveSponsor = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                ->where('student_discount_id', $lockedDiscount->id)
                ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
                ->exists();

            if ($linkedToActiveSponsor) {
                throw new InvalidArgumentException('هذا الخصم مرتبط بكفالة جهة مانحة نشطة. يرجى إلغاء الكفالة من صفحة الجهات المانحة لضبط دفتر أستاذ الجهة المانحة.');
            }

            $this->settingsService->assertDateNotLocked((int) $lockedInvoice->branch_id, now()->toDateString(), false);

            $amount = round((float) $lockedDiscount->calculated_amount, 2);

            $lockedDiscount->update([
                'status' => StudentDiscount::STATUS_REJECTED,
                'rejection_reason' => "عكس خصم معتمد: {$reason}",
            ]);

            $lockedInvoice = $this->recalculateInvoiceTotals($lockedInvoice);
            $this->rebalanceUnpaidInstallments($lockedInvoice);
            $lockedInvoice = $this->recalculateInvoiceTotals($lockedInvoice);

            if ($amount > 0) {
                $this->ledgerService->recordEntry([
                    'branch_id' => $lockedInvoice->branch_id,
                    'student_id' => $lockedInvoice->student_id,
                    'academic_year_id' => $lockedInvoice->academic_year_id,
                    'entry_date' => now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_VOID,
                    'reference_type' => StudentDiscount::class,
                    'reference_id' => $lockedDiscount->id,
                    'debit' => $amount,
                    'credit' => 0.00,
                    'description' => "عكس خصم معتمد ({$lockedDiscount->title}) على فاتورة {$lockedInvoice->invoice_number}: {$reason}",
                    'created_by' => $actorId,
                ]);
            }

            if ($lockedInvoice->student) {
                $this->holdService->evaluateStudentHold($lockedInvoice->student, $lockedInvoice->academic_year_id);
            }

            return $lockedDiscount->fresh();
        });
    }

    public function recalculateInvoiceTotals(StudentInvoice $invoice): StudentInvoice
    {
        $invoice->load([
            'items',
            'discounts' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
            'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation'),
        ]);

        $subtotal = round((float) $invoice->items->sum(fn (StudentInvoiceItem $item) => round((float) $item->quantity * (float) $item->unit_amount, 2)), 2);
        $itemDiscounts = round((float) $invoice->items->sum('discount_amount'), 2);
        $approvedDiscounts = round((float) $invoice->discounts
            ->where('status', StudentDiscount::STATUS_APPROVED)
            ->sum('calculated_amount'), 2);
        $taxTotal = round((float) $invoice->items->sum('tax_amount'), 2);
        $carryForward = round((float) $invoice->carry_forward_amount, 2);
        $discountTotal = round($itemDiscounts + $approvedDiscounts, 2);

        $netTotal = max(0, round($subtotal - $discountTotal + $taxTotal + $carryForward, 2));
        $paidTotal = round((float) $invoice->paid_total, 2);
        $remainingBalance = max(0, round($netTotal - $paidTotal, 2));

        $status = $invoice->status;
        if ($status !== StudentInvoice::STATUS_CANCELLED && $status !== StudentInvoice::STATUS_DRAFT) {
            if ($remainingBalance <= 0) {
                $status = StudentInvoice::STATUS_PAID;
            } elseif ($invoice->installments->contains(fn (StudentInstallment $i) => $i->status === StudentInstallment::STATUS_OVERDUE && (float) $i->remaining_amount > 0)) {
                $status = StudentInvoice::STATUS_OVERDUE;
            } elseif ($paidTotal > 0) {
                $status = StudentInvoice::STATUS_PARTIAL;
            } else {
                $status = StudentInvoice::STATUS_ISSUED;
            }
        }

        $invoice->update([
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'tax_total' => $taxTotal,
            'net_total' => $netTotal,
            'remaining_balance' => $remainingBalance,
            'status' => $status,
        ]);

        return $invoice->fresh();
    }

    public function cancelInvoice(StudentInvoice $invoice, int $actorId, string $reason): StudentInvoice
    {
        return DB::transaction(function () use ($invoice, $actorId, $reason) {
            $lockedInvoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === StudentInvoice::STATUS_CANCELLED) {
                throw new InvalidArgumentException('الفاتورة ملغاة بالفعل.');
            }

            if ((float) $lockedInvoice->paid_total > 0) {
                throw new InvalidArgumentException('لا يمكن إلغاء فاتورة عليها مدفوعات مسجلة. يرجى إلغاء أو استرداد السندات أولاً.');
            }

            $hasActiveSponsorship = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $lockedInvoice->id)
                ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
                ->exists();

            if ($hasActiveSponsorship) {
                throw new InvalidArgumentException('لا يمكن إلغاء فاتورة مرتبطة بكفالة جهة مانحة نشطة. يرجى إلغاء الكفالة أولاً من صفحة الجهات المانحة.');
            }

            $reversalAmount = round((float) $lockedInvoice->net_total, 2);

            $lockedInvoice->update([
                'status' => StudentInvoice::STATUS_CANCELLED,
                'remaining_balance' => 0.00,
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $lockedInvoice->id)
                ->where('paid_amount', '<=', 0)
                ->update([
                    'status' => StudentInstallment::STATUS_WAIVED,
                    'remaining_amount' => 0.00,
                ]);

            if ($reversalAmount > 0) {
                $this->ledgerService->recordEntry([
                    'branch_id' => $lockedInvoice->branch_id,
                    'student_id' => $lockedInvoice->student_id,
                    'academic_year_id' => $lockedInvoice->academic_year_id,
                    'entry_date' => now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_VOID,
                    'reference_type' => StudentInvoice::class,
                    'reference_id' => $lockedInvoice->id,
                    'debit' => 0.00,
                    'credit' => $reversalAmount,
                    'description' => "إلغاء فاتورة {$lockedInvoice->invoice_number}: {$reason}",
                    'created_by' => $actorId,
                ]);
            }

            if ($lockedInvoice->student) {
                $this->holdService->evaluateStudentHold($lockedInvoice->student, $lockedInvoice->academic_year_id);
            }

            return $lockedInvoice->fresh(['installments']);
        });
    }

    private function applyApprovedDiscountToInvoice(
        StudentInvoice $invoice,
        StudentDiscount $discount,
        ?int $actorId
    ): void {
        $invoice = $this->recalculateInvoiceTotals($invoice);
        $this->rebalanceUnpaidInstallments($invoice);

        if ((float) $discount->calculated_amount > 0) {
            $this->ledgerService->recordEntry([
                'branch_id' => $invoice->branch_id,
                'student_id' => $invoice->student_id,
                'academic_year_id' => $invoice->academic_year_id,
                'entry_date' => now()->toDateString(),
                'entry_type' => StudentLedgerEntry::TYPE_DISCOUNT,
                'reference_type' => StudentDiscount::class,
                'reference_id' => $discount->id,
                'debit' => 0.00,
                'credit' => (float) $discount->calculated_amount,
                'description' => "اعتماد خصم ({$discount->title}) على فاتورة {$invoice->invoice_number}",
                'created_by' => $actorId,
            ]);
        }

        if ($invoice->student) {
            $this->holdService->evaluateStudentHold($invoice->student, $invoice->academic_year_id);
        }
    }

    private function resolveInstallmentPlan(int $branchId, int $academicYearId, ?int $planId): ?InstallmentPlan
    {
        if ($planId !== null) {
            return InstallmentPlan::withoutGlobalScope('branch_isolation')
                ->with('items')
                ->where('branch_id', $branchId)
                ->find($planId);
        }

        return InstallmentPlan::withoutGlobalScope('branch_isolation')
            ->with('items')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();
    }

    private function generateInstallmentsForInvoice(
        StudentInvoice $invoice,
        ?InstallmentPlan $plan,
        string $issueDate
    ): void {
        $netTotal = round((float) $invoice->net_total, 2);
        if ($netTotal <= 0) {
            return;
        }

        if (!$plan || $plan->items->isEmpty()) {
            StudentInstallment::withoutGlobalScope('branch_isolation')->create([
                'invoice_id' => $invoice->id,
                'branch_id' => $invoice->branch_id,
                'student_id' => $invoice->student_id,
                'installment_number' => 1,
                'title' => 'دفعة كاملة',
                'due_date' => $issueDate,
                'amount' => $netTotal,
                'paid_amount' => 0.00,
                'remaining_amount' => $netTotal,
                'status' => StudentInstallment::STATUS_PENDING,
            ]);

            return;
        }

        $items = $plan->items->sortBy('installment_number')->values();
        $allocated = 0.0;
        $lastIndex = $items->count() - 1;

        foreach ($items as $idx => $planItem) {
            if ($idx === $lastIndex) {
                $amount = round($netTotal - $allocated, 2);
            } else {
                $amount = round($netTotal * ((float) $planItem->percentage / 100), 2);
                $allocated = round($allocated + $amount, 2);
            }

            $dueDate = $planItem->due_date
                ? $planItem->due_date->toDateString()
                : Carbon::parse($issueDate)->addDays((int) ($planItem->due_day_offset ?? 0))->toDateString();

            StudentInstallment::withoutGlobalScope('branch_isolation')->create([
                'invoice_id' => $invoice->id,
                'branch_id' => $invoice->branch_id,
                'student_id' => $invoice->student_id,
                'installment_number' => (int) $planItem->installment_number,
                'title' => $planItem->title,
                'due_date' => $dueDate,
                'amount' => $amount,
                'paid_amount' => 0.00,
                'remaining_amount' => $amount,
                'status' => StudentInstallment::STATUS_PENDING,
            ]);
        }
    }

    private function rebalanceUnpaidInstallments(StudentInvoice $invoice): void
    {
        $installments = StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('invoice_id', $invoice->id)
            ->orderBy('installment_number')
            ->lockForUpdate()
            ->get();

        if ($installments->isEmpty()) {
            return;
        }

        $targetRemaining = round((float) $invoice->remaining_balance, 2);
        $openInstallments = $installments->filter(
            fn (StudentInstallment $inst) => $inst->status !== StudentInstallment::STATUS_WAIVED && (float) $inst->remaining_amount > 0
        )->values();

        if ($openInstallments->isEmpty()) {
            if ($targetRemaining > 0) {
                $last = $installments->last(
                    fn (StudentInstallment $inst) => $inst->status !== StudentInstallment::STATUS_WAIVED
                ) ?? $installments->last();

                $newRemaining = $targetRemaining;
                $newAmount = round((float) $last->paid_amount + $newRemaining, 2);
                $newStatus = $this->resolveInstallmentStatus($newRemaining, (float) $last->paid_amount, $last->due_date?->toDateString());

                $last->update([
                    'amount' => $newAmount,
                    'remaining_amount' => $newRemaining,
                    'status' => $newStatus,
                ]);
            }

            return;
        }

        $currentOpenSum = round((float) $openInstallments->sum('remaining_amount'), 2);
        if ($currentOpenSum <= 0) {
            return;
        }

        $assigned = 0.0;
        $lastIdx = $openInstallments->count() - 1;

        foreach ($openInstallments as $idx => $inst) {
            if ($targetRemaining <= 0) {
                $newRemaining = 0.0;
            } elseif ($idx === $lastIdx) {
                $newRemaining = max(0, round($targetRemaining - $assigned, 2));
            } else {
                $ratio = (float) $inst->remaining_amount / $currentOpenSum;
                $newRemaining = round($targetRemaining * $ratio, 2);
                $assigned = round($assigned + $newRemaining, 2);
            }

            $newAmount = round((float) $inst->paid_amount + $newRemaining, 2);
            $newStatus = $this->resolveInstallmentStatus($newRemaining, (float) $inst->paid_amount, $inst->due_date?->toDateString());

            $inst->update([
                'amount' => $newAmount,
                'remaining_amount' => $newRemaining,
                'status' => $newStatus,
            ]);
        }
    }

    private function resolveInstallmentStatus(float $remaining, float $paid, ?string $dueDate): string
    {
        if ($remaining <= 0) {
            return StudentInstallment::STATUS_PAID;
        }

        if ($dueDate !== null && $dueDate < now()->toDateString()) {
            return StudentInstallment::STATUS_OVERDUE;
        }

        if ($paid > 0) {
            return StudentInstallment::STATUS_PARTIAL;
        }

        return StudentInstallment::STATUS_PENDING;
    }

    private function computeDiscountAmount(string $type, float $value, float $baseAmount, ?float $maxAmount = null): float
    {
        $calculated = $type === DiscountRule::TYPE_PERCENTAGE
            ? round($baseAmount * ($value / 100), 2)
            : round($value, 2);

        if ($maxAmount !== null && $calculated > $maxAmount) {
            $calculated = round($maxAmount, 2);
        }

        return max(0, min($calculated, $baseAmount));
    }

    public function simulateFeePlan(int $branchId, int $academicYearId, array $params): array
    {
        $gradeId = !empty($params['grade_id']) ? (int) $params['grade_id'] : null;
        $feePlanId = !empty($params['fee_plan_id']) ? (int) $params['fee_plan_id'] : null;
        $installmentPlanId = !empty($params['installment_plan_id']) ? (int) $params['installment_plan_id'] : null;
        $isNew = (bool) ($params['is_new_student'] ?? false);
        $hasTransport = (bool) ($params['has_transport'] ?? false);
        $hasSiblings = (bool) ($params['has_siblings'] ?? false);
        $isTaxExempt = (bool) ($params['is_tax_exempt'] ?? false);

        $setting = $this->settingsService->getForBranch($branchId);
        $items = [];

        if ($feePlanId !== null) {
            $feePlan = FeePlan::withoutGlobalScope('branch_isolation')
                ->with(['items.feeType', 'defaultInstallmentPlan.items'])
                ->where('branch_id', $branchId)
                ->find($feePlanId);

            if ($feePlan) {
                if ($installmentPlanId === null && $feePlan->default_installment_plan_id) {
                    $installmentPlanId = (int) $feePlan->default_installment_plan_id;
                }
                foreach ($feePlan->items as $pi) {
                    $ft = $pi->feeType;
                    if ($ft && !$ft->is_active) {
                        continue;
                    }
                    $scope = $ft?->student_scope ?? FeeType::SCOPE_ALL;
                    if ($scope === FeeType::SCOPE_TRANSPORT_ONLY && !$hasTransport) {
                        continue;
                    }
                    if ($scope === FeeType::SCOPE_NEW_ONLY && !$isNew) {
                        continue;
                    }
                    if ($scope === FeeType::SCOPE_RETURNING_ONLY && $isNew) {
                        continue;
                    }
                    $amt = round((float) $pi->amount, 2);
                    $taxRate = $setting->vat_enabled && !$isTaxExempt
                        ? ($pi->tax_rate_override !== null ? (float) $pi->tax_rate_override : ($ft && $ft->is_taxable ? (float) $setting->vat_rate : 0.0))
                        : 0.0;
                    $taxAmt = round($amt * ($taxRate / 100), 2);
                    $items[] = [
                        'name' => $ft?->name ?? 'بند رسوم',
                        'amount' => $amt,
                        'tax_rate' => $taxRate,
                        'tax_amount' => $taxAmt,
                        'line_total' => round($amt + $taxAmt, 2),
                        'is_discountable' => $ft ? (bool) $ft->is_discountable : true,
                        'is_refundable' => $ft ? (bool) $ft->is_refundable : true,
                        'student_scope' => $scope,
                    ];
                }
            }
        } elseif ($gradeId !== null) {
            $grade = \App\Models\Grade::withoutGlobalScope('branch_isolation')->find($gradeId);
            $sectionId = $grade?->section_id;

            $structures = FeeStructure::withoutGlobalScope('branch_isolation')
                ->with('feeType')
                ->where('branch_id', $branchId)
                ->where('academic_year_id', $academicYearId)
                ->where('is_active', true)
                ->where(function ($q) use ($gradeId, $sectionId) {
                    $q->where(fn ($all) => $all->whereNull('section_id')->whereNull('grade_id'));
                    if ($sectionId !== null) {
                        $q->orWhere(fn ($s) => $s->where('section_id', $sectionId)->whereNull('grade_id'));
                    }
                    $q->orWhere('grade_id', $gradeId);
                })
                ->get();

            foreach ($structures as $st) {
                $ft = $st->feeType;
                if ($ft && !$ft->is_active) {
                    continue;
                }
                if ($st->applies_only_to_transport_subscribers && !$hasTransport) {
                    continue;
                }
                $scope = $ft?->student_scope ?? FeeType::SCOPE_ALL;
                if ($scope === FeeType::SCOPE_TRANSPORT_ONLY && !$hasTransport) {
                    continue;
                }
                if ($scope === FeeType::SCOPE_NEW_ONLY && !$isNew) {
                    continue;
                }
                if ($scope === FeeType::SCOPE_RETURNING_ONLY && $isNew) {
                    continue;
                }
                $amt = round((float) $st->amount, 2);
                $taxRate = $this->settingsService->resolveTaxRate($setting, $ft, $st, $isTaxExempt);
                $taxAmt = round($amt * ($taxRate / 100), 2);
                $items[] = [
                    'name' => $ft?->name ?? 'بند رسوم',
                    'amount' => $amt,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmt,
                    'line_total' => round($amt + $taxAmt, 2),
                    'is_discountable' => $ft ? (bool) $ft->is_discountable : true,
                    'is_refundable' => $ft ? (bool) $ft->is_refundable : true,
                    'student_scope' => $scope,
                ];
            }
        }

        $subtotal = round(array_sum(array_column($items, 'amount')), 2);
        $discountableSubtotal = round(array_sum(array_map(fn ($i) => $i['is_discountable'] ? $i['amount'] : 0, $items)), 2);
        $taxTotal = round(array_sum(array_column($items, 'tax_amount')), 2);

        $siblingDiscount = 0.0;
        if ($hasSiblings && $discountableSubtotal > 0) {
            $rule = DiscountRule::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('rule_kind', DiscountRule::KIND_SIBLING)
                ->where('is_active', true)
                ->orderByDesc('value')
                ->first();
            if ($rule) {
                $siblingDiscount = $this->computeDiscountAmount(
                    $rule->type,
                    (float) $rule->value,
                    $discountableSubtotal,
                    $rule->max_amount !== null ? (float) $rule->max_amount : null
                );
            }
        }

        $netTotal = max(0, round($subtotal - $siblingDiscount + $taxTotal, 2));
        $installmentPlan = $this->resolveInstallmentPlan($branchId, $academicYearId, $installmentPlanId);

        $installmentsPreview = [];
        if ($netTotal > 0) {
            if (!$installmentPlan || $installmentPlan->items->isEmpty()) {
                $installmentsPreview[] = [
                    'installment_number' => 1,
                    'title' => 'دفعة كاملة',
                    'percentage' => 100,
                    'due_date' => now()->toDateString(),
                    'amount' => $netTotal,
                ];
            } else {
                $planItems = $installmentPlan->items->sortBy('installment_number')->values();
                $allocated = 0.0;
                $lastIdx = $planItems->count() - 1;
                foreach ($planItems as $idx => $pi) {
                    $amt = $idx === $lastIdx
                        ? round($netTotal - $allocated, 2)
                        : round($netTotal * ((float) $pi->percentage / 100), 2);
                    $allocated = round($allocated + $amt, 2);
                    $installmentsPreview[] = [
                        'installment_number' => (int) $pi->installment_number,
                        'title' => $pi->title,
                        'percentage' => (float) $pi->percentage,
                        'due_date' => $pi->due_date?->toDateString(),
                        'amount' => $amt,
                    ];
                }
            }
        }

        return [
            'currency_symbol' => $setting->currency_symbol,
            'items' => $items,
            'subtotal' => $subtotal,
            'discountable_subtotal' => $discountableSubtotal,
            'sibling_discount' => $siblingDiscount,
            'tax_total' => $taxTotal,
            'net_total' => $netTotal,
            'installment_plan_name' => $installmentPlan?->name ?? 'دفعة كاملة',
            'installments' => $installmentsPreview,
        ];
    }

    public function appendItemToInvoice(StudentInvoice $invoice, array $itemData, ?int $actorId = null): StudentInvoice
    {
        return DB::transaction(function () use ($invoice, $itemData, $actorId) {
            $lockedInvoice = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === StudentInvoice::STATUS_CANCELLED) {
                throw new InvalidArgumentException('لا يمكن إضافة بند على فاتورة ملغاة.');
            }

            $setting = $this->settingsService->getForBranch((int) $lockedInvoice->branch_id);
            $feeType = isset($itemData['fee_type_id'])
                ? FeeType::withoutGlobalScope('branch_isolation')->find($itemData['fee_type_id'])
                : null;
            $structure = isset($itemData['fee_structure_id'])
                ? FeeStructure::withoutGlobalScope('branch_isolation')->find($itemData['fee_structure_id'])
                : null;

            $qty = round((float) ($itemData['quantity'] ?? 1), 2);
            $unitAmount = round((float) ($itemData['unit_amount'] ?? 0), 2);
            $discountAmount = round((float) ($itemData['discount_amount'] ?? 0), 2);
            $taxRate = isset($itemData['tax_rate'])
                ? ($setting->vat_enabled && !$lockedInvoice->is_tax_exempt ? round((float) $itemData['tax_rate'], 2) : 0.0)
                : $this->settingsService->resolveTaxRate($setting, $feeType, $structure, (bool) $lockedInvoice->is_tax_exempt);

            $lineBase = round($qty * $unitAmount, 2);
            $taxableBase = max(0, round($lineBase - $discountAmount, 2));
            $taxAmount = round($taxableBase * ($taxRate / 100), 2);
            $lineTotal = round($taxableBase + $taxAmount, 2);
            $description = $itemData['description'] ?? ($feeType?->name ?? 'بند رسوم إضافي');

            $lockedInvoice->items()->create([
                'fee_type_id' => $feeType?->id,
                'fee_structure_id' => $structure?->id,
                'description' => $description,
                'quantity' => $qty,
                'unit_amount' => $unitAmount,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'line_total' => $lineTotal,
            ]);

            $lockedInvoice = $this->recalculateInvoiceTotals($lockedInvoice);

            $hasOpenInstallments = StudentInstallment::withoutGlobalScope('branch_isolation')
                ->where('invoice_id', $lockedInvoice->id)
                ->where('status', '!=', StudentInstallment::STATUS_WAIVED)
                ->where('remaining_amount', '>', 0)
                ->exists();

            if ($hasOpenInstallments) {
                $this->rebalanceUnpaidInstallments($lockedInvoice);
            } elseif ($lineTotal > 0) {
                $nextNumber = (int) StudentInstallment::withoutGlobalScope('branch_isolation')
                    ->where('invoice_id', $lockedInvoice->id)
                    ->max('installment_number') + 1;

                $dueDate = $itemData['due_date'] ?? now()->toDateString();
                StudentInstallment::withoutGlobalScope('branch_isolation')->create([
                    'invoice_id' => $lockedInvoice->id,
                    'branch_id' => $lockedInvoice->branch_id,
                    'student_id' => $lockedInvoice->student_id,
                    'installment_number' => $nextNumber,
                    'title' => "بند إضافي: {$description}",
                    'due_date' => $dueDate,
                    'amount' => $lineTotal,
                    'paid_amount' => 0.00,
                    'remaining_amount' => $lineTotal,
                    'status' => $this->resolveInstallmentStatus($lineTotal, 0.0, $dueDate),
                ]);
            }

            if ($lineTotal > 0) {
                $this->ledgerService->recordEntry([
                    'branch_id' => $lockedInvoice->branch_id,
                    'student_id' => $lockedInvoice->student_id,
                    'academic_year_id' => $lockedInvoice->academic_year_id,
                    'entry_date' => $itemData['entry_date'] ?? now()->toDateString(),
                    'entry_type' => StudentLedgerEntry::TYPE_ADJUSTMENT,
                    'reference_type' => StudentInvoice::class,
                    'reference_id' => $lockedInvoice->id,
                    'debit' => $lineTotal,
                    'credit' => 0.00,
                    'description' => "إضافة بند رسوم ({$description}) على فاتورة {$lockedInvoice->invoice_number}",
                    'created_by' => $actorId,
                ]);
            }

            if ($lockedInvoice->student) {
                $this->holdService->evaluateStudentHold($lockedInvoice->student, $lockedInvoice->academic_year_id);
            }

            return $lockedInvoice->fresh(['items', 'installments']);
        });
    }

    public function getUnbilledEnrollments(int $branchId, int $academicYearId, array $filters = []): Collection
    {
        $billedStudentIds = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->pluck('student_id')
            ->unique()
            ->all();

        return Enrollment::with([
            'student.user:id,name,username',
            'division.grade.section',
        ])
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'active')
            ->whereHas('division', function ($q) use ($branchId, $filters) {
                $q->where('branch_id', $branchId);
                if (!empty($filters['division_id'])) {
                    $q->where('id', (int) $filters['division_id']);
                }
                if (!empty($filters['grade_id'])) {
                    $q->where('grade_id', (int) $filters['grade_id']);
                }
                if (!empty($filters['section_id'])) {
                    $q->whereHas('grade', fn ($gq) => $gq->where('section_id', (int) $filters['section_id']));
                }
            })
            ->when(!empty($billedStudentIds), fn ($q) => $q->whereNotIn('student_id', $billedStudentIds))
            ->get()
            ->sortBy(fn (Enrollment $en) => $en->student?->user?->name ?? '')
            ->values();
    }

    public function previewBulkAssessment(int $branchId, int $academicYearId, array $params): array
    {
        $mode = $params['mode'] ?? FinanceBillingBatch::MODE_ANNUAL;
        $suppMode = $params['supplementary_mode'] ?? FinanceBillingBatch::SUPP_APPEND;
        $feePlanId = !empty($params['fee_plan_id']) ? (int) $params['fee_plan_id'] : null;
        $feeTypeId = !empty($params['fee_type_id']) ? (int) $params['fee_type_id'] : null;
        $suppAmount = isset($params['amount']) && $params['amount'] !== '' && $params['amount'] !== null
            ? round((float) $params['amount'], 2)
            : null;
        $proration = isset($params['proration_percent'])
            ? max(1.0, min(100.0, (float) $params['proration_percent']))
            : 100.0;
        $applySiblingDiscount = (bool) ($params['apply_sibling_discount'] ?? true);
        $includeCarryForward = (bool) ($params['include_carry_forward'] ?? false);

        $setting = $this->settingsService->getForBranch($branchId);
        $enrollments = $this->queryTargetEnrollments($branchId, $academicYearId, $params);

        $existingInvoicesByStudent = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->first());

        $selectedFeePlan = $feePlanId
            ? FeePlan::withoutGlobalScope('branch_isolation')->with('items.feeType')->where('branch_id', $branchId)->find($feePlanId)
            : null;

        $selectedFeeType = $feeTypeId
            ? FeeType::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($feeTypeId)
            : null;

        $rows = [];
        $summary = [
            'total_enrollments' => $enrollments->count(),
            'ready_count' => 0,
            'already_billed_count' => 0,
            'no_pricing_count' => 0,
            'no_active_invoice_count' => 0,
            'total_subtotal' => 0.0,
            'total_discount' => 0.0,
            'total_carry_forward' => 0.0,
            'total_tax' => 0.0,
            'total_net' => 0.0,
        ];

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if (!$student) {
                continue;
            }

            $isNew = $this->isNewStudent($student, $academicYearId);
            $hasTransport = (bool) $student->transport_subscription;
            $existingInvoice = $existingInvoicesByStudent->get($student->id);

            $baseRow = [
                'student_id' => $student->id,
                'enrollment_id' => $enrollment->id,
                'student_name' => $student->user?->name ?? ('طالب #' . $student->id),
                'username' => $student->user?->username,
                'grade_name' => $enrollment->division?->grade?->name ?? '—',
                'division_name' => $enrollment->division?->name ?? '—',
                'is_new' => $isNew,
                'has_transport' => $hasTransport,
                'existing_invoice_number' => $existingInvoice?->invoice_number,
                'items_count' => 0,
                'items_summary' => '',
                'subtotal' => 0.0,
                'discount' => 0.0,
                'carry_forward' => 0.0,
                'tax' => 0.0,
                'net' => 0.0,
                'status' => 'ready',
                'status_label' => 'جاهز للإنزال',
            ];

            if ($mode === FinanceBillingBatch::MODE_ANNUAL) {
                if ($existingInvoice) {
                    $baseRow['status'] = 'already_billed';
                    $baseRow['status_label'] = 'مفوتر مسبقاً';
                    $summary['already_billed_count']++;
                    $rows[] = $baseRow;
                    continue;
                }

                $computedItems = $this->resolveAssessmentItems($student, $enrollment, $branchId, $academicYearId, $selectedFeePlan, $setting, $proration, $isNew, $hasTransport);
                if (empty($computedItems)) {
                    $baseRow['status'] = 'no_pricing';
                    $baseRow['status_label'] = 'لا توجد تسعيرة';
                    $summary['no_pricing_count']++;
                    $rows[] = $baseRow;
                    continue;
                }

                $subtotal = round(array_sum(array_column($computedItems, 'amount')), 2);
                $discountableBase = round(array_sum(array_map(fn ($i) => $i['is_discountable'] ? $i['amount'] : 0, $computedItems)), 2);
                $taxTotal = round(array_sum(array_column($computedItems, 'tax_amount')), 2);
                $siblingDiscount = 0.0;

                if (($applySiblingDiscount || !empty($params['discount_plan_id'])) && $discountableBase > 0) {
                    $policyItems = array_map(fn ($i) => [
                        'fee_type_id' => $i['fee_type_id'] ?? null,
                        'line_base' => (float) $i['amount'],
                        'is_discountable' => !empty($i['is_discountable']),
                    ], $computedItems);
                    $eval = app(DiscountPolicyService::class)->evaluateAutomaticDiscounts(
                        $student,
                        $branchId,
                        $academicYearId,
                        $policyItems,
                        !empty($params['discount_plan_id']) ? (int) $params['discount_plan_id'] : null,
                        $params['issue_date'] ?? null,
                        $enrollment->division?->grade_id,
                        $enrollment->division?->grade?->section_id
                    );
                    $siblingDiscount = (float) $eval['total_discount'];
                }

                $carryForward = $includeCarryForward
                    ? $this->calculateCarryForwardBalance($student, $branchId, $academicYearId)
                    : 0.0;
                $net = max(0, round($subtotal - $siblingDiscount + $taxTotal + $carryForward, 2));

                $baseRow['items_count'] = count($computedItems);
                $baseRow['items_summary'] = implode('، ', array_column($computedItems, 'name'));
                $baseRow['subtotal'] = $subtotal;
                $baseRow['discount'] = $siblingDiscount;
                $baseRow['carry_forward'] = $carryForward;
                $baseRow['tax'] = $taxTotal;
                $baseRow['net'] = $net;

                $summary['ready_count']++;
                $summary['total_subtotal'] = round($summary['total_subtotal'] + $subtotal, 2);
                $summary['total_discount'] = round($summary['total_discount'] + $siblingDiscount, 2);
                $summary['total_carry_forward'] = round($summary['total_carry_forward'] + $carryForward, 2);
                $summary['total_tax'] = round($summary['total_tax'] + $taxTotal, 2);
                $summary['total_net'] = round($summary['total_net'] + $net, 2);
            } else {
                // Supplementary mode
                if (!$selectedFeeType) {
                    $baseRow['status'] = 'no_pricing';
                    $baseRow['status_label'] = 'لم يُحدد بند رسوم';
                    $summary['no_pricing_count']++;
                    $rows[] = $baseRow;
                    continue;
                }

                if ($suppMode === FinanceBillingBatch::SUPP_APPEND && !$existingInvoice) {
                    $baseRow['status'] = 'no_active_invoice';
                    $baseRow['status_label'] = 'لا توجد فاتورة نشطة';
                    $summary['no_active_invoice_count']++;
                    $rows[] = $baseRow;
                    continue;
                }

                $resolvedStructure = null;
                $unitAmt = $suppAmount;
                if ($unitAmt === null) {
                    $resolvedStructure = $this->resolveFeeTypeStructure($enrollment, $branchId, $academicYearId, $selectedFeeType->id);
                    $unitAmt = $resolvedStructure ? round((float) $resolvedStructure->amount, 2) : 0.0;
                }

                if ($unitAmt <= 0) {
                    $baseRow['status'] = 'no_pricing';
                    $baseRow['status_label'] = 'لا توجد تسعيرة للبند';
                    $summary['no_pricing_count']++;
                    $rows[] = $baseRow;
                    continue;
                }

                $taxExempt = $existingInvoice && $suppMode === FinanceBillingBatch::SUPP_APPEND ? (bool) $existingInvoice->is_tax_exempt : false;
                $taxRate = $this->settingsService->resolveTaxRate($setting, $selectedFeeType, $resolvedStructure, $taxExempt);
                $taxAmt = round($unitAmt * ($taxRate / 100), 2);
                $net = round($unitAmt + $taxAmt, 2);

                $baseRow['items_count'] = 1;
                $baseRow['items_summary'] = $selectedFeeType->name;
                $baseRow['subtotal'] = $unitAmt;
                $baseRow['tax'] = $taxAmt;
                $baseRow['net'] = $net;

                $summary['ready_count']++;
                $summary['total_subtotal'] = round($summary['total_subtotal'] + $unitAmt, 2);
                $summary['total_tax'] = round($summary['total_tax'] + $taxAmt, 2);
                $summary['total_net'] = round($summary['total_net'] + $net, 2);
            }

            $rows[] = $baseRow;
        }

        return [
            'currency_symbol' => $setting->currency_symbol,
            'mode' => $mode,
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    public function executeBillingBatch(int $branchId, int $academicYearId, array $params, ?int $actorId = null): FinanceBillingBatch
    {
        $issueDate = $params['issue_date'] ?? now()->toDateString();
        $this->settingsService->assertDateNotLocked($branchId, $issueDate, false);

        $mode = $params['mode'] ?? FinanceBillingBatch::MODE_ANNUAL;
        $suppMode = $mode === FinanceBillingBatch::MODE_SUPPLEMENTARY
            ? ($params['supplementary_mode'] ?? FinanceBillingBatch::SUPP_APPEND)
            : null;
        $notifyParents = array_key_exists('notify_parents', $params) ? (bool) $params['notify_parents'] : true;
        $proration = isset($params['proration_percent'])
            ? max(1.0, min(100.0, (float) $params['proration_percent']))
            : 100.0;
        $excludedIds = array_map('intval', $params['excluded_student_ids'] ?? []);
        $feeTypeId = !empty($params['fee_type_id']) ? (int) $params['fee_type_id'] : null;
        $suppAmount = isset($params['amount']) && $params['amount'] !== '' && $params['amount'] !== null
            ? round((float) $params['amount'], 2)
            : null;

        $batchYear = (int) Carbon::parse($issueDate)->format('Y');
        $batchNumber = $this->settingsService->generateBillingBatchNumber($branchId, $batchYear);
        $enrollments = $this->queryTargetEnrollments($branchId, $academicYearId, $params)
            ->filter(fn (Enrollment $en) => $en->student && !in_array((int) $en->student_id, $excludedIds, true))
            ->values();

        $scopeParts = [];
        if (!empty($params['section_id'])) {
            $scopeParts[] = 'المرحلة: ' . (Section::withoutGlobalScope('branch_isolation')->find((int) $params['section_id'])?->name ?? '');
        }
        if (!empty($params['grade_id'])) {
            $scopeParts[] = 'الصف: ' . (Grade::withoutGlobalScope('branch_isolation')->find((int) $params['grade_id'])?->name ?? '');
        }
        if (!empty($params['division_id'])) {
            $scopeParts[] = 'الشعبة: ' . (Division::withoutGlobalScope('branch_isolation')->find((int) $params['division_id'])?->name ?? '');
        }
        if (empty($scopeParts)) {
            $scopeParts[] = !empty($params['student_ids']) ? 'طلاب محددون (' . count($params['student_ids']) . ')' : 'جميع الصفوف النشطة';
        }

        $batch = FinanceBillingBatch::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $branchId,
            'academic_year_id' => $academicYearId,
            'batch_number' => $batchNumber,
            'mode' => $mode,
            'supplementary_mode' => $suppMode,
            'section_id' => !empty($params['section_id']) ? (int) $params['section_id'] : null,
            'grade_id' => !empty($params['grade_id']) ? (int) $params['grade_id'] : null,
            'division_id' => !empty($params['division_id']) ? (int) $params['division_id'] : null,
            'fee_plan_id' => !empty($params['fee_plan_id']) ? (int) $params['fee_plan_id'] : null,
            'installment_plan_id' => !empty($params['installment_plan_id']) ? (int) $params['installment_plan_id'] : null,
            'fee_type_id' => $feeTypeId,
            'issue_date' => $issueDate,
            'proration_percent' => $proration,
            'target_count' => $enrollments->count(),
            'status' => FinanceBillingBatch::STATUS_COMPLETED,
            'notify_parents' => $notifyParents,
            'scope_summary' => implode(' / ', $scopeParts),
            'notes' => $params['notes'] ?? null,
            'created_by' => $actorId,
        ]);

        $createdCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $totalAmount = 0.0;

        $existingInvoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->first());

        $selectedFeeType = $feeTypeId
            ? FeeType::withoutGlobalScope('branch_isolation')->where('branch_id', $branchId)->find($feeTypeId)
            : null;

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            $existingInvoice = $existingInvoices->get($student->id);

            if ($mode === FinanceBillingBatch::MODE_ANNUAL) {
                if ($existingInvoice) {
                    $skippedCount++;
                    continue;
                }

                $invoice = $this->createInvoiceForStudent($student, [
                    'branch_id' => $branchId,
                    'academic_year_id' => $academicYearId,
                    'enrollment_id' => $enrollment->id,
                    'billing_batch_id' => $batch->id,
                    'fee_plan_id' => $params['fee_plan_id'] ?? null,
                    'discount_plan_id' => $params['discount_plan_id'] ?? null,
                    'installment_plan_id' => $params['installment_plan_id'] ?? null,
                    'issue_date' => $issueDate,
                    'proration_percent' => $proration,
                    'include_carry_forward' => (bool) ($params['include_carry_forward'] ?? false),
                    'apply_sibling_discount' => (bool) ($params['apply_sibling_discount'] ?? true),
                    'notify_parents' => $notifyParents,
                    'notes' => $params['notes'] ?? "دفعة إنزال {$batchNumber}",
                ], $actorId);

                if ((float) $invoice->net_total <= 0 && $invoice->items->isEmpty()) {
                    $skippedCount++;
                    continue;
                }

                $createdCount++;
                $totalAmount = round($totalAmount + (float) $invoice->net_total, 2);
                $existingInvoices->put($student->id, $invoice);
            } else {
                // Supplementary
                if (!$selectedFeeType) {
                    $skippedCount++;
                    continue;
                }

                $resolvedStructure = null;
                $unitAmt = $suppAmount;
                if ($unitAmt === null) {
                    $resolvedStructure = $this->resolveFeeTypeStructure($enrollment, $branchId, $academicYearId, $selectedFeeType->id);
                    $unitAmt = $resolvedStructure ? round((float) $resolvedStructure->amount, 2) : 0.0;
                }

                if ($unitAmt <= 0) {
                    $skippedCount++;
                    continue;
                }

                $desc = $params['item_description'] ?? $selectedFeeType->name;

                if ($suppMode === FinanceBillingBatch::SUPP_APPEND) {
                    if (!$existingInvoice) {
                        $skippedCount++;
                        continue;
                    }

                    $beforeTotal = (float) $existingInvoice->net_total;
                    $updatedInvoice = $this->appendItemToInvoice($existingInvoice, [
                        'fee_type_id' => $selectedFeeType->id,
                        'fee_structure_id' => $resolvedStructure?->id,
                        'description' => $desc,
                        'quantity' => 1,
                        'unit_amount' => $unitAmt,
                        'entry_date' => $issueDate,
                        'due_date' => $params['due_date'] ?? $issueDate,
                    ], $actorId);

                    $updatedCount++;
                    $totalAmount = round($totalAmount + max(0, (float) $updatedInvoice->net_total - $beforeTotal), 2);
                } else {
                    $invoice = $this->createInvoiceForStudent($student, [
                        'branch_id' => $branchId,
                        'academic_year_id' => $academicYearId,
                        'enrollment_id' => $enrollment->id,
                        'billing_batch_id' => $batch->id,
                        'installment_plan_id' => $params['installment_plan_id'] ?? null,
                        'issue_date' => $issueDate,
                        'apply_sibling_discount' => false,
                        'include_carry_forward' => false,
                        'notify_parents' => $notifyParents,
                        'notes' => $params['notes'] ?? "فاتورة ملحقة ({$desc}) - {$batchNumber}",
                        'items' => [[
                            'fee_type_id' => $selectedFeeType->id,
                            'fee_structure_id' => $resolvedStructure?->id,
                            'description' => $desc,
                            'quantity' => 1,
                            'unit_amount' => $unitAmt,
                        ]],
                    ], $actorId);

                    $createdCount++;
                    $totalAmount = round($totalAmount + (float) $invoice->net_total, 2);
                }
            }
        }

        $batch->update([
            'created_count' => $createdCount,
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
            'total_amount' => $totalAmount,
            'notified_at' => ($notifyParents && $createdCount > 0) ? now() : null,
        ]);

        return $batch->fresh();
    }

    public function reverseBillingBatch(FinanceBillingBatch $batch, int $actorId, string $reason): array
    {
        if ($batch->status === FinanceBillingBatch::STATUS_REVERSED) {
            throw new InvalidArgumentException('تم التراجع عن هذه الدفعة بالكامل مسبقاً.');
        }

        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('billing_batch_id', $batch->id)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->get();

        if ($invoices->isEmpty()) {
            throw new InvalidArgumentException('لا توجد فواتير نشطة قابلة للإلغاء ضمن هذه الدفعة.');
        }

        $cancelledCount = 0;
        $skippedPaidCount = 0;
        $skippedProtectedCount = 0;

        foreach ($invoices as $invoice) {
            if ((float) $invoice->paid_total > 0) {
                $skippedPaidCount++;
                continue;
            }

            try {
                $this->cancelInvoice($invoice, $actorId, $reason);
                $cancelledCount++;
            } catch (InvalidArgumentException $e) {
                $skippedProtectedCount++;
            }
        }

        $totalSkipped = $skippedPaidCount + $skippedProtectedCount;

        if ($cancelledCount === 0 && $totalSkipped > 0) {
            throw new InvalidArgumentException('تعذر إلغاء أي فاتورة في هذه الدفعة لوجود مدفوعات أو كفالات نشطة على جميع فواتيرها.');
        }

        $batch->update([
            'status' => $totalSkipped === 0
                ? FinanceBillingBatch::STATUS_REVERSED
                : FinanceBillingBatch::STATUS_PARTIALLY_REVERSED,
            'reversed_by' => $actorId,
            'reversed_at' => now(),
            'reversal_reason' => $reason,
        ]);

        return [
            'cancelled_count' => $cancelledCount,
            'skipped_paid_count' => $skippedPaidCount,
            'skipped_protected_count' => $skippedProtectedCount,
            'status' => $batch->status,
        ];
    }

    public function notifyBillingBatch(FinanceBillingBatch $batch): int
    {
        $invoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('billing_batch_id', $batch->id)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->get();

        $notifier = app(\App\Services\AutomaticNotificationService::class);
        $sent = 0;

        foreach ($invoices as $invoice) {
            try {
                $notifier->notifyInvoiceIssued($invoice);
                $sent++;
            } catch (\Throwable $e) {
                // Non-blocking notification failure
            }
        }

        $batch->update([
            'notify_parents' => true,
            'notified_at' => now(),
        ]);

        return $sent;
    }

    private function queryTargetEnrollments(int $branchId, int $academicYearId, array $params): Collection
    {
        return Enrollment::with([
            'student.user:id,name,username',
            'division.grade.section',
        ])
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'active')
            ->whereHas('division', function ($q) use ($branchId, $params) {
                $q->where('branch_id', $branchId);
                if (!empty($params['division_id'])) {
                    $q->where('id', (int) $params['division_id']);
                }
                if (!empty($params['grade_id'])) {
                    $q->where('grade_id', (int) $params['grade_id']);
                }
                if (!empty($params['section_id'])) {
                    $q->whereHas('grade', fn ($gq) => $gq->where('section_id', (int) $params['section_id']));
                }
            })
            ->when(!empty($params['student_ids']), fn ($q) => $q->whereIn('student_id', array_map('intval', $params['student_ids'])))
            ->get()
            ->sortBy(fn (Enrollment $en) => $en->student?->user?->name ?? '')
            ->values();
    }

    private function resolveAssessmentItems(
        Student $student,
        Enrollment $enrollment,
        int $branchId,
        int $academicYearId,
        ?FeePlan $selectedFeePlan,
        $setting,
        float $proration,
        bool $isNew,
        bool $hasTransport
    ): array {
        $items = [];

        if ($selectedFeePlan) {
            foreach ($selectedFeePlan->items as $pi) {
                $ft = $pi->feeType;
                if ($ft && !$ft->is_active) {
                    continue;
                }
                $scope = $ft?->student_scope ?? FeeType::SCOPE_ALL;
                if ($scope === FeeType::SCOPE_TRANSPORT_ONLY && !$hasTransport) {
                    continue;
                }
                if ($scope === FeeType::SCOPE_NEW_ONLY && !$isNew) {
                    continue;
                }
                if ($scope === FeeType::SCOPE_RETURNING_ONLY && $isNew) {
                    continue;
                }
                $amt = round((float) $pi->amount, 2);
                if ($proration < 100.0 && (!$ft || $ft->billing_frequency !== FeeType::FREQ_ONE_TIME)) {
                    $amt = round($amt * ($proration / 100.0), 2);
                }
                $taxRate = $setting->vat_enabled
                    ? ($pi->tax_rate_override !== null ? (float) $pi->tax_rate_override : ($ft && $ft->is_taxable ? (float) $setting->vat_rate : 0.0))
                    : 0.0;
                $taxAmt = round($amt * ($taxRate / 100), 2);
                $items[] = [
                    'fee_type_id' => $ft?->id,
                    'name' => $ft?->name ?? 'بند رسوم',
                    'amount' => $amt,
                    'tax_amount' => $taxAmt,
                    'is_discountable' => $ft ? (bool) $ft->is_discountable : true,
                ];
            }
        } else {
            $structures = $this->calculateApplicableStructures($student, $enrollment, $branchId, $academicYearId);
            foreach ($structures as $st) {
                $ft = $st->feeType;
                $amt = round((float) $st->amount, 2);
                if ($proration < 100.0 && (!$ft || $ft->billing_frequency !== FeeType::FREQ_ONE_TIME)) {
                    $amt = round($amt * ($proration / 100.0), 2);
                }
                $taxRate = $this->settingsService->resolveTaxRate($setting, $ft, $st, false);
                $taxAmt = round($amt * ($taxRate / 100), 2);
                $items[] = [
                    'fee_type_id' => $ft?->id,
                    'name' => $ft?->name ?? 'بند رسوم',
                    'amount' => $amt,
                    'tax_amount' => $taxAmt,
                    'is_discountable' => $ft ? (bool) $ft->is_discountable : true,
                ];
            }
        }

        return $items;
    }

    private function resolveFeeTypeStructure(Enrollment $enrollment, int $branchId, int $academicYearId, int $feeTypeId): ?FeeStructure
    {
        $enrollment->loadMissing('division.grade');
        $gradeId = $enrollment->division?->grade_id;
        $sectionId = $enrollment->division?->grade?->section_id;

        $structures = FeeStructure::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('academic_year_id', $academicYearId)
            ->where('fee_type_id', $feeTypeId)
            ->where('is_active', true)
            ->get();

        return $structures->firstWhere('grade_id', $gradeId)
            ?? ($sectionId !== null ? $structures->first(fn ($s) => $s->section_id == $sectionId && $s->grade_id === null) : null)
            ?? $structures->first(fn ($s) => $s->section_id === null && $s->grade_id === null);
    }
}
