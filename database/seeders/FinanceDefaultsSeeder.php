<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\DiscountRule;
use App\Models\FeeType;
use App\Models\FinanceSetting;
use Illuminate\Database\Seeder;

class FinanceDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::withoutGlobalScope('branch_isolation')->get();

        foreach ($branches as $branch) {
            // 1. الإعدادات المالية الافتراضية للفرع
            FinanceSetting::withoutGlobalScope('branch_isolation')->firstOrCreate(
                ['branch_id' => $branch->id],
                [
                    'currency_code' => 'YER',
                    'currency_symbol' => 'ريال',
                    'vat_enabled' => false,
                    'vat_rate' => 0.00,
                    'invoice_prefix' => 'INV',
                    'receipt_prefix' => 'REC',
                    'refund_prefix' => 'REF',
                    'auto_block_enabled' => false,
                    'auto_block_overdue_days' => 15,
                    'auto_block_min_amount' => 0.00,
                    'reminder_days_before' => [7, 3],
                    'bank_accounts' => [],
                ]
            );

            // 2. أنواع الرسوم الافتراضية للفرع
            $feeTypes = [
                [
                    'code' => 'TUITION',
                    'name' => 'رسوم دراسية',
                    'category' => FeeType::CATEGORY_TUITION,
                    'billing_frequency' => FeeType::FREQ_ANNUAL,
                    'student_scope' => FeeType::SCOPE_ALL,
                    'is_taxable' => false,
                    'is_mandatory' => true,
                    'is_discountable' => true,
                    'is_refundable' => true,
                    'sort_order' => 1,
                ],
                [
                    'code' => 'REG',
                    'name' => 'رسوم تسجيل',
                    'category' => FeeType::CATEGORY_REGISTRATION,
                    'billing_frequency' => FeeType::FREQ_ONE_TIME,
                    'student_scope' => FeeType::SCOPE_NEW_ONLY,
                    'is_taxable' => false,
                    'is_mandatory' => true,
                    'is_discountable' => false,
                    'is_refundable' => false,
                    'sort_order' => 2,
                ],
                [
                    'code' => 'BOOKS',
                    'name' => 'الكتب والمناهج',
                    'category' => FeeType::CATEGORY_BOOKS,
                    'billing_frequency' => FeeType::FREQ_ANNUAL,
                    'student_scope' => FeeType::SCOPE_ALL,
                    'is_taxable' => false,
                    'is_mandatory' => true,
                    'is_discountable' => false,
                    'is_refundable' => false,
                    'sort_order' => 3,
                ],
                [
                    'code' => 'TRANSPORT',
                    'name' => 'النقل المدرسي',
                    'category' => FeeType::CATEGORY_TRANSPORT,
                    'billing_frequency' => FeeType::FREQ_ANNUAL,
                    'student_scope' => FeeType::SCOPE_TRANSPORT_ONLY,
                    'is_taxable' => false,
                    'is_mandatory' => false,
                    'is_discountable' => false,
                    'is_refundable' => true,
                    'sort_order' => 4,
                ],
                [
                    'code' => 'UNIFORM',
                    'name' => 'الزي المدرسي',
                    'category' => FeeType::CATEGORY_UNIFORM,
                    'billing_frequency' => FeeType::FREQ_ANNUAL,
                    'student_scope' => FeeType::SCOPE_ALL,
                    'is_taxable' => false,
                    'is_mandatory' => false,
                    'is_discountable' => false,
                    'is_refundable' => false,
                    'sort_order' => 5,
                ],
                [
                    'code' => 'ACTIVITY',
                    'name' => 'الأنشطة والرحلات',
                    'category' => FeeType::CATEGORY_ACTIVITY,
                    'billing_frequency' => FeeType::FREQ_ANNUAL,
                    'student_scope' => FeeType::SCOPE_ALL,
                    'is_taxable' => false,
                    'is_mandatory' => false,
                    'is_discountable' => false,
                    'is_refundable' => false,
                    'sort_order' => 6,
                ],
            ];

            foreach ($feeTypes as $feeType) {
                $existing = FeeType::withoutGlobalScope('branch_isolation')->firstOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'code' => $feeType['code'],
                    ],
                    [
                        'name' => $feeType['name'],
                        'category' => $feeType['category'],
                        'billing_frequency' => $feeType['billing_frequency'],
                        'student_scope' => $feeType['student_scope'],
                        'is_taxable' => $feeType['is_taxable'],
                        'is_mandatory' => $feeType['is_mandatory'],
                        'is_discountable' => $feeType['is_discountable'],
                        'is_refundable' => $feeType['is_refundable'],
                        'is_active' => true,
                        'sort_order' => $feeType['sort_order'],
                    ]
                );

                // Backfill new accounting attributes safely on previously seeded defaults
                if (!$existing->wasRecentlyCreated) {
                    $existing->update([
                        'billing_frequency' => $existing->billing_frequency ?: $feeType['billing_frequency'],
                        'student_scope' => $existing->student_scope ?: $feeType['student_scope'],
                        'is_discountable' => $feeType['is_discountable'],
                        'is_refundable' => $feeType['is_refundable'],
                    ]);
                }
            }

            // 3. قواعد الخصومات والمنح الافتراضية للفرع
            $discountRules = [
                [
                    'code' => 'SIBLING',
                    'name' => 'خصم الإخوة',
                    'type' => DiscountRule::TYPE_PERCENTAGE,
                    'value' => 10.00,
                    'rule_kind' => DiscountRule::KIND_SIBLING,
                    'sibling_min_count' => 2,
                    'sibling_tiers' => [
                        ['rank' => 2, 'value' => 5],
                        ['rank' => 3, 'value' => 10],
                        ['rank' => 4, 'value' => 15],
                    ],
                    'auto_apply' => true,
                    'is_stackable' => true,
                    'priority' => 10,
                    'requires_approval' => false,
                ],
                [
                    'code' => 'STAFF_CHILD',
                    'name' => 'خصم أبناء الموظفين',
                    'type' => DiscountRule::TYPE_PERCENTAGE,
                    'value' => 25.00,
                    'rule_kind' => DiscountRule::KIND_STAFF_CHILD,
                    'sibling_min_count' => null,
                    'sibling_tiers' => null,
                    'auto_apply' => false,
                    'is_stackable' => false,
                    'priority' => 20,
                    'requires_approval' => true,
                ],
                [
                    'code' => 'MERIT',
                    'name' => 'منحة التفوق الدراسي',
                    'type' => DiscountRule::TYPE_PERCENTAGE,
                    'value' => 15.00,
                    'rule_kind' => DiscountRule::KIND_MERIT,
                    'sibling_min_count' => null,
                    'sibling_tiers' => null,
                    'auto_apply' => false,
                    'is_stackable' => true,
                    'priority' => 30,
                    'requires_approval' => true,
                ],
                [
                    'code' => 'EARLY_PAY',
                    'name' => 'خصم السداد المبكر',
                    'type' => DiscountRule::TYPE_PERCENTAGE,
                    'value' => 5.00,
                    'rule_kind' => DiscountRule::KIND_EARLY_PAYMENT,
                    'sibling_min_count' => null,
                    'sibling_tiers' => null,
                    'auto_apply' => false,
                    'is_stackable' => true,
                    'priority' => 40,
                    'requires_approval' => true,
                ],
            ];

            foreach ($discountRules as $rule) {
                $existingRule = DiscountRule::withoutGlobalScope('branch_isolation')->firstOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'code' => $rule['code'],
                    ],
                    [
                        'name' => $rule['name'],
                        'type' => $rule['type'],
                        'value' => $rule['value'],
                        'rule_kind' => $rule['rule_kind'],
                        'sibling_min_count' => $rule['sibling_min_count'],
                        'sibling_tiers' => $rule['sibling_tiers'],
                        'auto_apply' => $rule['auto_apply'],
                        'is_stackable' => $rule['is_stackable'],
                        'priority' => $rule['priority'],
                        'requires_approval' => $rule['requires_approval'],
                        'is_active' => true,
                    ]
                );

                // Safe backfill for previously seeded SIBLING rule
                if (!$existingRule->wasRecentlyCreated && $rule['code'] === 'SIBLING' && empty($existingRule->sibling_tiers)) {
                    $existingRule->update([
                        'sibling_tiers' => $rule['sibling_tiers'],
                        'auto_apply' => true,
                    ]);
                }
            }
        }

        $this->command?->info('✅ Finance defaults seeded for ' . $branches->count() . ' branches.');
    }
}
