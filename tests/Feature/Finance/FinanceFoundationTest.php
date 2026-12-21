<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\BankTransferSubmission;
use App\Models\Branch;
use App\Models\DiscountRule;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FinanceSetting;
use App\Models\Grade;
use App\Models\InstallmentPlan;
use App\Models\InstallmentPlanItem;
use App\Models\PaymentAllocation;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use App\Models\User;
use App\Support\FinancePermissions;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\MobileAppPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinanceFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private AcademicYear $yearB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create(['name' => 'الفرع الأول', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'الفرع الثاني', 'is_active' => true]);

        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->yearB = AcademicYear::create([
            'branch_id' => $this->branchB->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(string $roleName, Branch $branch): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' اختبار',
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function createStudentWithEnrollment(Branch $branch, AcademicYear $year): array
    {
        $user = $this->createUserWithRole('طالب', $branch);
        $student = Student::create(['user_id' => $user->id, 'transport_subscription' => true]);

        $section = Section::create(['branch_id' => $branch->id, 'name' => 'أساسي ' . uniqid()]);
        $grade = Grade::create(['branch_id' => $branch->id, 'section_id' => $section->id, 'name' => 'أول ' . uniqid()]);
        $division = Division::create([
            'branch_id' => $branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $year->id,
            'name' => 'أ',
        ]);

        $enrollment = Enrollment::create([
            'student_id' => $student->id,
            'division_id' => $division->id,
            'academic_year_id' => $year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        return [$student, $enrollment, $section, $grade, $division];
    }

    public function test_all_finance_tables_and_enrollment_override_columns_exist(): void
    {
        $tables = [
            'finance_settings',
            'fee_types',
            'fee_structures',
            'installment_plans',
            'installment_plan_items',
            'discount_rules',
            'student_invoices',
            'student_invoice_items',
            'student_installments',
            'student_discounts',
            'student_payments',
            'payment_allocations',
            'bank_transfer_submissions',
            'student_ledger_entries',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }

        foreach ([
            'financial_block_override',
            'financial_block_override_until',
            'financial_block_override_reason',
            'financial_block_override_by',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('enrollments', $column), "Missing enrollments column: {$column}");
        }
    }

    public function test_finance_permissions_and_roles_are_seeded_correctly(): void
    {
        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(MobileAppPermissionsSeeder::class);

        $module = PermissionModule::where('key', FinancePermissions::MODULE)->first();
        $this->assertNotNull($module);
        $this->assertSame(FinancePermissions::MODULE_LABEL, $module->label);

        $financePermissions = Permission::where('module', FinancePermissions::MODULE)->pluck('name')->all();
        $this->assertCount(12, $financePermissions);
        foreach (FinancePermissions::names() as $name) {
            $this->assertContains($name, $financePermissions);
        }

        $expectedAllRoles = ['مدير النظام', 'رئيس مجلس الإدارة'];
        foreach ($expectedAllRoles as $roleName) {
            $role = Role::where('name', $roleName)->firstOrFail();
            $assigned = $role->permissions()->where('module', FinancePermissions::MODULE)->pluck('name')->all();
            $this->assertCount(12, $assigned, "Role {$roleName} should have all 12 finance permissions");
        }

        foreach (['مدير الفرع', 'الحسابات', 'محاسب'] as $roleName) {
            $role = Role::where('name', $roleName)->firstOrFail();
            $assigned = $role->permissions()->where('module', FinancePermissions::MODULE)->pluck('name')->all();
            $this->assertCount(11, $assigned, "Role {$roleName} should have 11 branch-scoped finance permissions");
            $this->assertNotContains(FinancePermissions::ALL_BRANCHES, $assigned);
        }
    }

    public function test_finance_defaults_seeder_seeds_per_branch_and_is_idempotent(): void
    {
        $this->seed(FinanceDefaultsSeeder::class);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->assertSame(2, FinanceSetting::withoutGlobalScope('branch_isolation')->count());
        $this->assertSame(12, FeeType::withoutGlobalScope('branch_isolation')->count());
        $this->assertSame(8, DiscountRule::withoutGlobalScope('branch_isolation')->count());

        $settingA = FinanceSetting::forBranch($this->branchA->id);
        $this->assertNotNull($settingA);
        $this->assertSame('YER', $settingA->currency_code);
        $this->assertSame('ريال', $settingA->currency_symbol);
        $this->assertFalse($settingA->vat_enabled);
        $this->assertSame([7, 3], $settingA->reminder_days_before);

        $siblingRule = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branchA->id)
            ->where('code', 'SIBLING')
            ->first();
        $this->assertNotNull($siblingRule);
        $this->assertSame(DiscountRule::KIND_SIBLING, $siblingRule->rule_kind);
        $this->assertSame(2, $siblingRule->sibling_min_count);
        $this->assertFalse($siblingRule->requires_approval);
    }

    public function test_models_relationships_and_branch_isolation(): void
    {
        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(FinanceDefaultsSeeder::class);

        [$studentA, $enrollmentA, $sectionA, $gradeA] = $this->createStudentWithEnrollment($this->branchA, $this->yearA);
        [$studentB] = $this->createStudentWithEnrollment($this->branchB, $this->yearB);
        $parentA = $this->createUserWithRole('ولي أمر', $this->branchA);
        $accountantA = $this->createUserWithRole('محاسب', $this->branchA);

        $feeTypeA = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branchA->id)
            ->where('code', 'TUITION')
            ->firstOrFail();

        $structureA = FeeStructure::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'fee_type_id' => $feeTypeA->id,
            'section_id' => $sectionA->id,
            'grade_id' => $gradeA->id,
            'amount' => 100000.00,
        ]);

        $planA = InstallmentPlan::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'name' => 'دفعتان',
            'is_default' => true,
        ]);

        InstallmentPlanItem::create([
            'installment_plan_id' => $planA->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'percentage' => 50.00,
            'due_date' => '2026-09-15',
        ]);

        $invoiceA = StudentInvoice::create([
            'branch_id' => $this->branchA->id,
            'student_id' => $studentA->id,
            'enrollment_id' => $enrollmentA->id,
            'academic_year_id' => $this->yearA->id,
            'installment_plan_id' => $planA->id,
            'invoice_number' => 'INV-2026-0001',
            'issue_date' => '2026-09-01',
            'subtotal' => 100000.00,
            'discount_total' => 10000.00,
            'tax_total' => 0.00,
            'net_total' => 90000.00,
            'paid_total' => 45000.00,
            'remaining_balance' => 45000.00,
            'status' => StudentInvoice::STATUS_PARTIAL,
            'created_by' => $accountantA->id,
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $invoiceA->id,
            'fee_type_id' => $feeTypeA->id,
            'fee_structure_id' => $structureA->id,
            'description' => 'رسوم دراسية',
            'quantity' => 1,
            'unit_amount' => 100000.00,
            'discount_amount' => 10000.00,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'line_total' => 90000.00,
        ]);

        $installmentA = StudentInstallment::create([
            'invoice_id' => $invoiceA->id,
            'branch_id' => $this->branchA->id,
            'student_id' => $studentA->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => '2026-09-15',
            'amount' => 45000.00,
            'paid_amount' => 45000.00,
            'remaining_amount' => 0.00,
            'status' => StudentInstallment::STATUS_PAID,
        ]);

        StudentDiscount::create([
            'branch_id' => $this->branchA->id,
            'student_id' => $studentA->id,
            'invoice_id' => $invoiceA->id,
            'title' => 'خصم الإخوة',
            'type' => DiscountRule::TYPE_PERCENTAGE,
            'value' => 10.00,
            'calculated_amount' => 10000.00,
            'status' => StudentDiscount::STATUS_APPROVED,
            'requested_by' => $accountantA->id,
            'approved_by' => $accountantA->id,
            'approved_at' => now(),
        ]);

        $paymentA = StudentPayment::create([
            'branch_id' => $this->branchA->id,
            'student_id' => $studentA->id,
            'parent_user_id' => $parentA->id,
            'academic_year_id' => $this->yearA->id,
            'receipt_number' => 'REC-2026-0001',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 45000.00,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => '2026-09-10',
            'status' => StudentPayment::STATUS_POSTED,
            'received_by' => $accountantA->id,
        ]);

        PaymentAllocation::create([
            'payment_id' => $paymentA->id,
            'invoice_id' => $invoiceA->id,
            'installment_id' => $installmentA->id,
            'allocated_amount' => 45000.00,
        ]);

        BankTransferSubmission::create([
            'branch_id' => $this->branchA->id,
            'student_id' => $studentA->id,
            'parent_user_id' => $parentA->id,
            'invoice_id' => $invoiceA->id,
            'amount' => 45000.00,
            'transfer_date' => '2026-09-10',
            'bank_name' => 'البنك التجريبي',
            'receipt_image_path' => 'receipts/sample.jpg',
            'status' => BankTransferSubmission::STATUS_APPROVED,
            'reviewed_by' => $accountantA->id,
            'reviewed_at' => now(),
            'student_payment_id' => $paymentA->id,
        ]);

        StudentLedgerEntry::create([
            'branch_id' => $this->branchA->id,
            'student_id' => $studentA->id,
            'academic_year_id' => $this->yearA->id,
            'entry_date' => '2026-09-01',
            'entry_type' => StudentLedgerEntry::TYPE_INVOICE,
            'reference_type' => StudentInvoice::class,
            'reference_id' => $invoiceA->id,
            'debit' => 90000.00,
            'credit' => 0.00,
            'running_balance' => 90000.00,
            'description' => 'إصدار فاتورة INV-2026-0001',
            'created_by' => $accountantA->id,
        ]);

        $invoiceB = StudentInvoice::create([
            'branch_id' => $this->branchB->id,
            'student_id' => $studentB->id,
            'academic_year_id' => $this->yearB->id,
            'invoice_number' => 'INV-2026-0001',
            'issue_date' => '2026-09-01',
            'net_total' => 50000.00,
            'remaining_balance' => 50000.00,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        // Assert relationships
        $this->assertCount(1, $studentA->invoices);
        $this->assertCount(1, $studentA->installments);
        $this->assertCount(1, $studentA->payments);
        $this->assertCount(1, $studentA->discounts);
        $this->assertCount(1, $studentA->bankTransferSubmissions);
        $this->assertCount(1, $studentA->ledgerEntries);
        $this->assertCount(1, $invoiceA->items);
        $this->assertCount(1, $invoiceA->installments);
        $this->assertCount(1, $invoiceA->discounts);
        $this->assertCount(1, $invoiceA->allocations);
        $this->assertCount(1, $paymentA->allocations);
        $this->assertCount(1, $planA->items);
        $this->assertCount(1, $enrollmentA->invoices);
        $this->assertFalse($enrollmentA->hasActiveFinancialOverride());

        $enrollmentA->update([
            'financial_block_override' => true,
            'financial_block_override_until' => now()->addDays(7)->toDateString(),
            'financial_block_override_by' => $accountantA->id,
        ]);
        $this->assertTrue($enrollmentA->fresh()->hasActiveFinancialOverride());

        // Assert BelongsToBranch isolation
        $this->actingAs($accountantA);
        $visibleInvoices = StudentInvoice::pluck('id')->all();
        $this->assertSame([$invoiceA->id], $visibleInvoices);
        $this->assertNotContains($invoiceB->id, $visibleInvoices);
    }
}
