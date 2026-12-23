<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FinanceFeeAdjustmentBatch;
use App\Models\FinanceSetting;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentLedgerEntry;
use App\Models\User;
use App\Services\Finance\FeeAdjustmentService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceFeeAdjustmentsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Section $section;
    private Grade $grade;
    private FeeType $feeType;
    private FeeStructure $structure;
    private User $manager;
    private Student $student;
    private StudentInvoice $invoice;
    private FeeAdjustmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع تعديل الرسوم', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $this->section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $this->grade = Grade::create([
            'branch_id' => $this->branch->id,
            'section_id' => $this->section->id,
            'name' => 'أول',
        ]);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $this->grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $this->feeType = FeeType::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم دراسية اختبارية',
            'code' => 'TUI-TEST',
            'category' => FeeType::CATEGORY_TUITION,
            'billing_frequency' => FeeType::FREQ_ANNUAL,
            'student_scope' => FeeType::SCOPE_ALL,
            'is_taxable' => false,
            'is_mandatory' => true,
            'is_active' => true,
        ]);

        $this->structure = FeeStructure::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'fee_type_id' => $this->feeType->id,
            'section_id' => $this->section->id,
            'grade_id' => $this->grade->id,
            'amount' => 100000,
            'is_active' => true,
        ]);

        $this->manager = $this->createUser('مدير الفرع');
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'transport_subscription' => false,
        ]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->invoice = StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-ADJ-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 100000,
            'discount_total' => 0,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 100000,
            'paid_total' => 0,
            'remaining_balance' => 100000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $this->invoice->id,
            'fee_type_id' => $this->feeType->id,
            'fee_structure_id' => $this->structure->id,
            'description' => 'رسوم دراسية',
            'quantity' => 1,
            'unit_amount' => 100000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'line_total' => 100000,
        ]);

        StudentInstallment::withoutGlobalScope('branch_isolation')->create([
            'invoice_id' => $this->invoice->id,
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'installment_number' => 1,
            'title' => 'قسط أول',
            'due_date' => now()->addDays(30)->toDateString(),
            'amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'status' => StudentInstallment::STATUS_PENDING,
        ]);

        $this->service = app(FeeAdjustmentService::class);
    }

    public function test_execute_rejects_empty_batch_without_persisting(): void
    {
        $otherGrade = Grade::create([
            'branch_id' => $this->branch->id,
            'section_id' => $this->section->id,
            'name' => 'سادس بدون تسعيرة',
        ]);

        try {
            $this->service->executeAdjustment($this->branch->id, $this->year->id, [
                'direction' => FinanceFeeAdjustmentBatch::DIR_INCREASE,
                'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE,
                'value' => 10,
                'rounding_step' => 0,
                'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_BOTH,
                'grade_id' => $otherGrade->id,
                'reason' => 'تجربة دفعة فارغة',
            ], $this->manager->id);
            $this->fail('Expected InvalidArgumentException for empty batch.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('لا توجد تسعيرات أو فواتير', $e->getMessage());
        }

        $this->assertSame(0, FinanceFeeAdjustmentBatch::withoutGlobalScope('branch_isolation')->count());
    }

    public function test_preview_and_execute_reject_decrease_percentage_over_100(): void
    {
        try {
            $this->service->previewAdjustment($this->branch->id, $this->year->id, [
                'direction' => FinanceFeeAdjustmentBatch::DIR_DECREASE,
                'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE,
                'value' => 120,
                'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES,
            ]);
            $this->fail('Expected InvalidArgumentException in preview for >100% decrease.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('100%', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('100%');

        $this->service->executeAdjustment($this->branch->id, $this->year->id, [
            'direction' => FinanceFeeAdjustmentBatch::DIR_DECREASE,
            'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE,
            'value' => 101,
            'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES,
            'reason' => 'خفض غير صالح',
        ], $this->manager->id);
    }

    public function test_preview_separates_deltas_and_flags_locked_effective_date(): void
    {
        FinanceSetting::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branch->id)
            ->update(['accounting_lock_date' => now()->subDays(2)->toDateString()]);

        $preview = $this->service->previewAdjustment($this->branch->id, $this->year->id, [
            'direction' => FinanceFeeAdjustmentBatch::DIR_INCREASE,
            'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE,
            'value' => 10,
            'rounding_step' => 0,
            'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_BOTH,
            'grade_id' => $this->grade->id,
            'fee_type_id' => $this->feeType->id,
            'effective_date' => now()->subDays(3)->toDateString(),
        ]);

        $this->assertSame(10000.0, (float) $preview['summary']['structures_delta']);
        $this->assertSame(10000.0, (float) $preview['summary']['invoices_delta']);
        $this->assertSame(20000.0, (float) $preview['summary']['total_delta']);
        $this->assertTrue($preview['summary']['is_date_locked']);
        $this->assertNotEmpty($preview['summary']['lock_warning']);
    }

    public function test_execute_increase_and_decrease_updates_structure_invoice_ledger_and_installment(): void
    {
        $incBatch = $this->service->executeAdjustment($this->branch->id, $this->year->id, [
            'direction' => FinanceFeeAdjustmentBatch::DIR_INCREASE,
            'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_PERCENTAGE,
            'value' => 10,
            'rounding_step' => 0,
            'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_BOTH,
            'grade_id' => $this->grade->id,
            'fee_type_id' => $this->feeType->id,
            'effective_date' => now()->toDateString(),
            'reason' => 'رفع سنوي 10%',
        ], $this->manager->id);

        $this->assertSame(110000.0, (float) $this->structure->fresh()->amount);
        $this->assertSame(110000.0, (float) $this->invoice->fresh()->net_total);
        $this->assertSame(110000.0, (float) StudentInstallment::withoutGlobalScope('branch_isolation')
            ->where('invoice_id', $this->invoice->id)->first()->remaining_amount);
        $this->assertSame(1, StudentLedgerEntry::withoutGlobalScope('branch_isolation')
            ->where('student_id', $this->student->id)->count());
        $this->assertSame(1, $incBatch->affected_structures_count);
        $this->assertSame(1, $incBatch->affected_invoices_count);

        $decBatch = $this->service->executeAdjustment($this->branch->id, $this->year->id, [
            'direction' => FinanceFeeAdjustmentBatch::DIR_DECREASE,
            'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_FIXED,
            'value' => 5000,
            'rounding_step' => 0,
            'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_BOTH,
            'grade_id' => $this->grade->id,
            'fee_type_id' => $this->feeType->id,
            'effective_date' => now()->toDateString(),
            'reason' => 'خفض استثنائي',
        ], $this->manager->id);

        $this->assertSame(105000.0, (float) $this->structure->fresh()->amount);
        $this->assertSame(105000.0, (float) $this->invoice->fresh()->net_total);
        $this->assertSame(FinanceFeeAdjustmentBatch::DIR_DECREASE, $decBatch->direction);
    }

    public function test_reverse_restores_prices_blocks_double_reverse_and_respects_lock_date(): void
    {
        $batch = $this->service->executeAdjustment($this->branch->id, $this->year->id, [
            'direction' => FinanceFeeAdjustmentBatch::DIR_INCREASE,
            'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_FIXED,
            'value' => 10000,
            'rounding_step' => 0,
            'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_BOTH,
            'grade_id' => $this->grade->id,
            'fee_type_id' => $this->feeType->id,
            'effective_date' => now()->toDateString(),
            'reason' => 'قرار رفع قابل للتراجع',
        ], $this->manager->id);

        // Lock period covering today -> reversal must be blocked
        FinanceSetting::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branch->id)
            ->update(['accounting_lock_date' => now()->toDateString()]);

        try {
            $this->service->reverseAdjustmentBatch($batch, $this->manager->id, 'محاولة تراجع بفترة مقفلة');
            $this->fail('Expected InvalidArgumentException when reversing inside locked period.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Unlock -> reversal succeeds
        FinanceSetting::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branch->id)
            ->update(['accounting_lock_date' => null]);

        $reversed = $this->service->reverseAdjustmentBatch($batch, $this->manager->id, 'إلغاء القرار');
        $this->assertSame(FinanceFeeAdjustmentBatch::STATUS_REVERSED, $reversed->status);
        $this->assertSame(100000.0, (float) $this->structure->fresh()->amount);
        $this->assertSame(100000.0, (float) $this->invoice->fresh()->net_total);

        // Double reversal blocked
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('مسبقاً');
        $this->service->reverseAdjustmentBatch($batch->fresh(), $this->manager->id, 'تراجع مكرر');
    }

    public function test_search_items_json_and_csv_export_endpoints(): void
    {
        $batch = $this->service->executeAdjustment($this->branch->id, $this->year->id, [
            'direction' => FinanceFeeAdjustmentBatch::DIR_INCREASE,
            'adjustment_type' => FinanceFeeAdjustmentBatch::TYPE_FIXED,
            'value' => 5000,
            'rounding_step' => 0,
            'target_scope' => FinanceFeeAdjustmentBatch::SCOPE_STRUCTURES,
            'grade_id' => $this->grade->id,
            'fee_type_id' => $this->feeType->id,
            'decision_ref' => 'DEC-999',
            'reason' => 'قرار للبحث والتصدير',
        ], $this->manager->id);

        $indexRes = $this->actingAs($this->manager)->get(route('finance.fee-adjustments.index', [
            'branch_id' => $this->branch->id,
            'academic_year_id' => $this->year->id,
            'search' => 'DEC-999',
        ]));
        $indexRes->assertOk();

        $itemsRes = $this->actingAs($this->manager)->getJson(route('finance.fee-adjustments.items', $batch->id));
        $itemsRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('batch.id', $batch->id);

        $csvRes = $this->actingAs($this->manager)->get(route('finance.fee-adjustments.csv', $batch->id));
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('تسعيرة صف', $csvRes->streamedContent());
    }

    private function createUser(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        return User::create([
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
    }
}
