<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\DiscountPlan;
use App\Models\DiscountRule;
use App\Models\FeePlan;
use App\Models\FeeType;
use App\Models\FinanceSetting;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceSettingsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Branch $otherBranch;
    private AcademicYear $year;
    private AcademicYear $otherYear;
    private Grade $grade;
    private Grade $otherGrade;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الإعدادات 1', 'is_active' => true]);
        $this->otherBranch = Branch::create(['name' => 'فرع الإعدادات 2', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $this->otherYear = AcademicYear::create([
            'branch_id' => $this->otherBranch->id,
            'name' => '2026-2027-B2',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $this->grade = Grade::create([
            'branch_id' => $this->branch->id,
            'section_id' => $section->id,
            'name' => 'أول',
        ]);

        $otherSection = Section::create(['branch_id' => $this->otherBranch->id, 'name' => 'أساسي 2']);
        $this->otherGrade = Grade::create([
            'branch_id' => $this->otherBranch->id,
            'section_id' => $otherSection->id,
            'name' => 'أول فرع 2',
        ]);

        $this->manager = $this->createUser('مدير الفرع', $this->branch->id);
    }

    public function test_fee_type_code_must_be_unique_per_branch_and_allows_same_code_in_other_branch(): void
    {
        $payload = [
            'branch_id' => $this->branch->id,
            'name' => 'رسوم مختبر',
            'code' => 'lab01',
            'category' => 'activity',
            'is_active' => true,
        ];

        $this->actingAs($this->manager)
            ->post(route('finance.fee-types.store'), $payload)
            ->assertRedirect();

        // Duplicate code (different casing/whitespace) in same branch must fail
        $this->actingAs($this->manager)
            ->post(route('finance.fee-types.store'), array_merge($payload, ['code' => ' LAB01 ']))
            ->assertSessionHasErrors('code');

        // Same code in another branch must succeed
        $otherManager = $this->createUser('مدير الفرع', $this->otherBranch->id);
        $this->actingAs($otherManager)
            ->post(route('finance.fee-types.store'), array_merge($payload, ['branch_id' => $this->otherBranch->id]))
            ->assertSessionHasNoErrors();
    }

    public function test_cannot_delete_fee_type_referenced_by_fee_plan_item(): void
    {
        $ft = FeeType::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'بند مرتبط بخطة',
            'code' => 'PLAN-LINKED',
            'category' => FeeType::CATEGORY_TUITION,
            'billing_frequency' => FeeType::FREQ_ANNUAL,
            'student_scope' => FeeType::SCOPE_ALL,
            'is_active' => true,
        ]);

        $plan = FeePlan::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'name' => 'خطة اختبار',
            'is_active' => true,
        ]);

        $plan->items()->create([
            'fee_type_id' => $ft->id,
            'amount' => 50000,
            'is_optional' => false,
        ]);

        $this->actingAs($this->manager)
            ->delete(route('finance.fee-types.destroy', $ft->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('fee_types', ['id' => $ft->id]);
    }

    public function test_percentage_discount_rule_cannot_exceed_100_and_cannot_delete_when_linked_to_plan(): void
    {
        $this->actingAs($this->manager)
            ->post(route('finance.discount-rules.store'), [
                'branch_id' => $this->branch->id,
                'name' => 'خصم زائد',
                'type' => 'percentage',
                'value' => 120,
                'rule_kind' => 'manual',
                'is_active' => true,
            ])
            ->assertSessionHasErrors('value');

        $rule = DiscountRule::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'خصم مرتبط بخطة',
            'type' => 'percentage',
            'value' => 10,
            'rule_kind' => 'manual',
            'is_active' => true,
        ]);

        $this->actingAs($this->manager)
            ->put(route('finance.discount-rules.update', $rule->id), [
                'name' => $rule->name,
                'type' => 'percentage',
                'value' => 105,
                'rule_kind' => 'manual',
            ])
            ->assertSessionHasErrors('value');

        $plan = DiscountPlan::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'name' => 'سياسة خصم',
            'stacking_policy' => 'highest_only',
            'is_active' => true,
        ]);
        $plan->planRules()->create(['discount_rule_id' => $rule->id, 'sort_order' => 0]);

        $this->actingAs($this->manager)
            ->delete(route('finance.discount-rules.destroy', $rule->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('discount_rules', ['id' => $rule->id]);
    }

    public function test_clone_year_and_save_matrix_enforce_branch_isolation(): void
    {
        $ft = FeeType::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم دراسية',
            'code' => 'TUI-ISO',
            'category' => FeeType::CATEGORY_TUITION,
            'billing_frequency' => FeeType::FREQ_ANNUAL,
            'student_scope' => FeeType::SCOPE_ALL,
            'is_active' => true,
        ]);

        $this->actingAs($this->manager)
            ->post(route('finance.settings.clone-year'), [
                'branch_id' => $this->branch->id,
                'source_year_id' => $this->otherYear->id,
                'target_year_id' => $this->year->id,
                'percent_adjustment' => 0,
            ])
            ->assertSessionHasErrors('source_year_id');

        $this->actingAs($this->manager)
            ->post(route('finance.fee-structures.matrix'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'cells' => [
                    ['grade_id' => $this->otherGrade->id, 'fee_type_id' => $ft->id, 'amount' => 100000],
                ],
            ])
            ->assertSessionHasErrors('cells.0.grade_id');
    }

    public function test_update_settings_cleans_and_persists_bank_accounts(): void
    {
        $this->actingAs($this->manager)
            ->put(route('finance.settings.update'), [
                'branch_id' => $this->branch->id,
                'currency_code' => 'YER',
                'currency_symbol' => 'ريال',
                'currency_subunit' => 'فلس',
                'vat_enabled' => false,
                'vat_rate' => 0,
                'invoice_prefix' => 'INV',
                'receipt_prefix' => 'REC',
                'refund_prefix' => 'REF',
                'numbering_reset_yearly' => true,
                'allow_backdated_payments' => true,
                'voucher_posting_mode' => 'auto_post',
                'posting_approval_threshold' => 0,
                'require_daily_cashbox_closing' => false,
                'auto_block_enabled' => false,
                'auto_block_overdue_days' => 15,
                'auto_block_min_amount' => 0,
                'bank_accounts' => [
                    ['bank_name' => '  بنك الكريمي  ', 'account_name' => '  مدارس القيم ', 'account_number' => ' 12345 ', 'iban' => '', 'is_active' => true],
                    ['bank_name' => '   ', 'account_name' => 'فارغ', 'account_number' => '000'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $setting = FinanceSetting::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branch->id)
            ->firstOrFail();

        $this->assertCount(1, $setting->bank_accounts);
        $this->assertSame('بنك الكريمي', $setting->bank_accounts[0]['bank_name']);
        $this->assertSame('12345', $setting->bank_accounts[0]['account_number']);
    }

    public function test_save_matrix_and_simulators_succeed(): void
    {
        $ft = FeeType::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم دراسية محاكاة',
            'code' => 'TUI-SIM',
            'category' => FeeType::CATEGORY_TUITION,
            'billing_frequency' => FeeType::FREQ_ANNUAL,
            'student_scope' => FeeType::SCOPE_ALL,
            'is_discountable' => true,
            'is_active' => true,
        ]);

        $this->actingAs($this->manager)
            ->post(route('finance.fee-structures.matrix'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'cells' => [
                    ['grade_id' => $this->grade->id, 'fee_type_id' => $ft->id, 'amount' => 150000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->manager)
            ->postJson(route('finance.fee-plans.simulate'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'grade_id' => $this->grade->id,
                'is_new_student' => true,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($this->manager)
            ->postJson(route('finance.discount-plans.simulate'), [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->year->id,
                'tuition_amount' => 150000,
                'sibling_rank' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    private function createUser(string $roleName, int $branchId): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        return User::create([
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'is_active' => true,
        ]);
    }
}
