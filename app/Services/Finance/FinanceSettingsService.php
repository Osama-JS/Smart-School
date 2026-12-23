<?php

namespace App\Services\Finance;

use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FinanceBillingBatch;
use App\Models\FinanceFeeAdjustmentBatch;
use App\Models\FinancePostingBatch;
use App\Models\FinanceSetting;
use App\Models\FinanceSponsorPayment;
use App\Models\FinanceTransferVoucher;
use App\Models\InstallmentPlan;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinanceSettingsService
{
    public function getForBranch(int $branchId): FinanceSetting
    {
        return FinanceSetting::withoutGlobalScope('branch_isolation')->firstOrCreate(
            ['branch_id' => $branchId],
            [
                'currency_code' => 'YER',
                'currency_symbol' => 'ريال',
                'currency_subunit' => 'فلس',
                'vat_enabled' => false,
                'vat_rate' => 0.00,
                'tax_registration_number' => null,
                'invoice_prefix' => 'INV',
                'receipt_prefix' => 'REC',
                'refund_prefix' => 'REF',
                'numbering_reset_yearly' => true,
                'accounting_lock_date' => null,
                'allow_backdated_payments' => true,
                'voucher_posting_mode' => FinanceSetting::POSTING_AUTO,
                'posting_approval_threshold' => 0.00,
                'require_daily_cashbox_closing' => false,
                'auto_block_enabled' => false,
                'auto_block_overdue_days' => 15,
                'auto_block_min_amount' => 0.00,
                'reminder_days_before' => [7, 3],
                'bank_accounts' => [],
            ]
        );
    }

    public function updateForBranch(int $branchId, array $data): FinanceSetting
    {
        $setting = $this->getForBranch($branchId);

        $allowed = [
            'currency_code',
            'currency_symbol',
            'currency_subunit',
            'vat_enabled',
            'vat_rate',
            'tax_registration_number',
            'invoice_prefix',
            'receipt_prefix',
            'refund_prefix',
            'numbering_reset_yearly',
            'accounting_lock_date',
            'allow_backdated_payments',
            'voucher_posting_mode',
            'posting_approval_threshold',
            'require_daily_cashbox_closing',
            'auto_block_enabled',
            'auto_block_overdue_days',
            'auto_block_min_amount',
            'reminder_days_before',
            'bank_accounts',
            'invoice_footer_notes',
        ];

        $payload = array_intersect_key($data, array_flip($allowed));
        $setting->fill($payload);
        $setting->save();

        return $setting->fresh();
    }

    public function assertDateNotLocked(int $branchId, string $date, bool $isPayment = false): void
    {
        $setting = $this->getForBranch($branchId);
        $normalized = date('Y-m-d', strtotime($date));

        if ($setting->accounting_lock_date !== null) {
            $lockDate = $setting->accounting_lock_date->toDateString();
            if ($normalized <= $lockDate) {
                throw new InvalidArgumentException("لا يمكن تنفيذ العملية بتاريخ ({$normalized}) لأن الفترة المحاسبية مقفلة حتى ({$lockDate}).");
            }
        }

        if ($isPayment && !$setting->allow_backdated_payments && $normalized < now()->toDateString()) {
            throw new InvalidArgumentException('سياسة الفرع تمنع تسجيل سندات بتاريخ سابق لليوم.');
        }
    }

    public function generateInvoiceNumber(int $branchId, ?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $year) {
            $setting = $this->getForBranch($branchId);
            $base = trim($setting->invoice_prefix ?: 'INV');
            $prefix = $setting->numbering_reset_yearly ? "{$base}-{$year}-" : "{$base}-";

            $latest = StudentInvoice::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('invoice_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('invoice_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function generateReceiptNumber(
        int $branchId,
        string $direction = StudentPayment::DIRECTION_PAYMENT,
        ?int $year = null
    ): string {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $direction, $year) {
            $setting = $this->getForBranch($branchId);
            $basePrefix = trim($direction === StudentPayment::DIRECTION_PAYMENT
                ? ($setting->receipt_prefix ?: 'REC')
                : ($setting->refund_prefix ?: 'REF'));
            $prefix = $setting->numbering_reset_yearly ? "{$basePrefix}-{$year}-" : "{$basePrefix}-";

            $latest = StudentPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('receipt_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('receipt_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function generateBatchNumber(int $branchId, ?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $year) {
            $prefix = "POST-{$year}-";

            $latest = FinancePostingBatch::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('batch_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('batch_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function generateBillingBatchNumber(int $branchId, ?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $year) {
            $prefix = "BILL-{$year}-";

            $latest = FinanceBillingBatch::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('batch_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('batch_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function generateFeeAdjustmentBatchNumber(int $branchId, ?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $year) {
            $prefix = "ADJ-{$year}-";

            $latest = FinanceFeeAdjustmentBatch::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('batch_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('batch_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function generateTransferVoucherNumber(int $branchId, string $transferType, ?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $transferType, $year) {
            $setting = $this->getForBranch($branchId);
            $base = $transferType === FinanceTransferVoucher::TYPE_PAID_AMOUNT ? 'TRF-PAY' : 'TRF-FEE';
            $prefix = $setting->numbering_reset_yearly ? "{$base}-{$year}-" : "{$base}-";

            $latest = FinanceTransferVoucher::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('voucher_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('voucher_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function generateSponsorReceiptNumber(int $branchId, ?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($branchId, $year) {
            $setting = $this->getForBranch($branchId);
            $prefix = $setting->numbering_reset_yearly ? "SPN-REC-{$year}-" : 'SPN-REC-';

            $latest = FinanceSponsorPayment::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('receipt_number', 'like', $prefix . '%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('receipt_number');

            $nextSeq = $this->extractNextSequence($latest, $prefix);

            return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function cloneYearSetup(
        int $branchId,
        int $sourceYearId,
        int $targetYearId,
        float $percentAdjustment = 0.0
    ): array {
        if ($sourceYearId === $targetYearId) {
            throw new InvalidArgumentException('يجب اختيار سنة دراسية مستهدفة مختلفة عن سنة المصدر.');
        }

        return DB::transaction(function () use ($branchId, $sourceYearId, $targetYearId, $percentAdjustment) {
            $factor = 1 + ($percentAdjustment / 100);
            $structuresCloned = 0;
            $plansCloned = 0;

            $sourceStructures = FeeStructure::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->where('academic_year_id', $sourceYearId)
                ->where('is_active', true)
                ->get();

            foreach ($sourceStructures as $fs) {
                $exists = FeeStructure::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $targetYearId)
                    ->where('fee_type_id', $fs->fee_type_id)
                    ->where('section_id', $fs->section_id)
                    ->where('grade_id', $fs->grade_id)
                    ->exists();

                if ($exists) {
                    continue;
                }

                FeeStructure::withoutGlobalScope('branch_isolation')->create([
                    'branch_id' => $branchId,
                    'academic_year_id' => $targetYearId,
                    'fee_type_id' => $fs->fee_type_id,
                    'section_id' => $fs->section_id,
                    'grade_id' => $fs->grade_id,
                    'amount' => max(0, round((float) $fs->amount * $factor, 2)),
                    'tax_rate_override' => $fs->tax_rate_override,
                    'applies_only_to_transport_subscribers' => $fs->applies_only_to_transport_subscribers,
                    'is_active' => true,
                    'notes' => $fs->notes,
                ]);
                $structuresCloned++;
            }

            $sourcePlans = InstallmentPlan::withoutGlobalScope('branch_isolation')
                ->with('items')
                ->where('branch_id', $branchId)
                ->where('academic_year_id', $sourceYearId)
                ->where('is_active', true)
                ->get();

            foreach ($sourcePlans as $plan) {
                $exists = InstallmentPlan::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $targetYearId)
                    ->where('name', $plan->name)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $newPlan = InstallmentPlan::withoutGlobalScope('branch_isolation')->create([
                    'branch_id' => $branchId,
                    'academic_year_id' => $targetYearId,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'is_default' => $plan->is_default,
                    'is_active' => true,
                ]);

                foreach ($plan->items as $item) {
                    $newPlan->items()->create([
                        'installment_number' => $item->installment_number,
                        'title' => $item->title,
                        'percentage' => $item->percentage,
                        'due_date' => $item->due_date ? $item->due_date->copy()->addYear()->toDateString() : null,
                        'due_day_offset' => $item->due_day_offset,
                    ]);
                }
                $plansCloned++;
            }

            return [
                'structures_cloned' => $structuresCloned,
                'plans_cloned' => $plansCloned,
            ];
        });
    }

    public function savePricingMatrix(int $branchId, int $academicYearId, array $cells): array
    {
        return DB::transaction(function () use ($branchId, $academicYearId, $cells) {
            $saved = 0;
            $removed = 0;

            $feeTypesMap = FeeType::withoutGlobalScope('branch_isolation')
                ->where('branch_id', $branchId)
                ->get()
                ->keyBy('id');

            foreach ($cells as $cell) {
                $gradeId = (int) ($cell['grade_id'] ?? 0);
                $feeTypeId = (int) ($cell['fee_type_id'] ?? 0);
                if ($gradeId <= 0 || $feeTypeId <= 0) {
                    continue;
                }

                $rawAmount = $cell['amount'] ?? null;
                $hasAmount = $rawAmount !== null && $rawAmount !== '' && (float) $rawAmount > 0;

                $existing = FeeStructure::withoutGlobalScope('branch_isolation')
                    ->where('branch_id', $branchId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('grade_id', $gradeId)
                    ->where('fee_type_id', $feeTypeId)
                    ->first();

                if (!$hasAmount) {
                    if ($existing) {
                        if ($existing->invoiceItems()->exists()) {
                            $existing->update(['is_active' => false]);
                        } else {
                            $existing->delete();
                        }
                        $removed++;
                    }
                    continue;
                }

                $feeType = $feeTypesMap->get($feeTypeId);
                $transportOnly = $feeType && $feeType->student_scope === FeeType::SCOPE_TRANSPORT_ONLY;

                if ($existing) {
                    $existing->update([
                        'amount' => round((float) $rawAmount, 2),
                        'applies_only_to_transport_subscribers' => $transportOnly,
                        'is_active' => true,
                    ]);
                } else {
                    FeeStructure::withoutGlobalScope('branch_isolation')->create([
                        'branch_id' => $branchId,
                        'academic_year_id' => $academicYearId,
                        'grade_id' => $gradeId,
                        'fee_type_id' => $feeTypeId,
                        'amount' => round((float) $rawAmount, 2),
                        'applies_only_to_transport_subscribers' => $transportOnly,
                        'is_active' => true,
                    ]);
                }
                $saved++;
            }

            return [
                'saved' => $saved,
                'removed' => $removed,
            ];
        });
    }

    public function resolveTaxRate(
        FinanceSetting $setting,
        ?FeeType $feeType,
        ?FeeStructure $structure = null,
        bool $isStudentTaxExempt = false
    ): float {
        if (!$setting->vat_enabled || $isStudentTaxExempt) {
            return 0.0;
        }

        if ($structure !== null && $structure->tax_rate_override !== null) {
            return round((float) $structure->tax_rate_override, 2);
        }

        if ($feeType !== null && $feeType->is_taxable) {
            return round((float) $setting->vat_rate, 2);
        }

        return 0.0;
    }

    private function extractNextSequence(?string $latestNumber, string $prefix): int
    {
        if (!$latestNumber || !str_starts_with($latestNumber, $prefix)) {
            return 1;
        }

        $suffix = substr($latestNumber, strlen($prefix));
        if (ctype_digit($suffix)) {
            return ((int) $suffix) + 1;
        }

        if (preg_match('/(\d+)$/', $suffix, $matches)) {
            return ((int) $matches[1]) + 1;
        }

        return 1;
    }
}
