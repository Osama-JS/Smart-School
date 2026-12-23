<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\FinanceSponsorStudent;
use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInstallment;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\User;
use App\Services\Finance\SponsorService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceSponsorsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $manager;
    private Student $student;
    private StudentInvoice $invoice;
    private SponsorService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الجهات المانحة', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'أساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'أول']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $this->manager = $this->createUser('مدير الفرع');
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-SPN-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 100000,
            'net_total' => 100000,
            'paid_total' => 0,
            'remaining_balance' => 100000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);

        StudentInstallment::create([
            'invoice_id' => $this->invoice->id,
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => now()->addDays(15)->toDateString(),
            'amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'status' => 'pending',
        ]);

        $this->service = app(SponsorService::class);
    }

    private function createUser(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_sponsor_lifecycle_assignment_payment_void_and_statements(): void
    {
        $sponsor = $this->service->createSponsor($this->branch->id, [
            'name' => 'مؤسسة الخير التعليمية',
            'sponsor_type' => 'charity',
            'annual_budget_cap' => 200000,
        ], $this->manager->id);

        $sponsorship = $this->service->assignStudentToSponsor($this->branch->id, [
            'sponsor_id' => $sponsor->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_PERCENTAGE,
            'coverage_value' => 50,
            'start_date' => now()->toDateString(),
        ], $this->manager->id);

        $this->assertSame(50000.0, (float) $sponsorship->sponsored_amount);
        $this->assertSame(50000.0, (float) $this->invoice->fresh()->remaining_balance);

        $payment = $this->service->recordSponsorPayment($this->branch->id, $sponsor, [
            'academic_year_id' => $this->year->id,
            'amount' => 30000,
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
            'bank_name' => 'بنك الاختبار',
        ], $this->manager->id);

        $this->assertSame(30000.0, (float) $sponsorship->fresh()->paid_amount);
        $this->assertSame(20000.0, (float) $sponsorship->fresh()->remaining_amount);

        $summary = $this->service->getSummaryStatement($this->branch->id, ['academic_year_id' => $this->year->id]);
        $this->assertSame(50000.0, $summary['totals']['total_sponsored']);
        $this->assertSame(30000.0, $summary['totals']['total_paid']);
        $this->assertSame(20000.0, $summary['totals']['total_remaining']);

        $detailed = $this->service->getDetailedStatement($this->branch->id, $sponsor->id, ['academic_year_id' => $this->year->id]);
        $this->assertSame(20000.0, $detailed['summary']['closing_balance']);
        $this->assertCount(2, $detailed['entries']);

        $this->service->voidSponsorPayment($payment, $this->manager->id, 'خطأ في المبلغ');
        $this->assertSame(0.0, (float) $sponsorship->fresh()->paid_amount);
        $this->assertSame(50000.0, (float) $sponsorship->fresh()->remaining_amount);
    }

    public function test_duplicate_sponsorship_is_rejected(): void
    {
        $sponsor = $this->service->createSponsor($this->branch->id, [
            'name' => 'مؤسسة منع التكرار',
            'sponsor_type' => 'charity',
        ], $this->manager->id);

        $this->service->assignStudentToSponsor($this->branch->id, [
            'sponsor_id' => $sponsor->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 20000,
            'start_date' => now()->toDateString(),
        ], $this->manager->id);

        $this->expectException(InvalidArgumentException::class);

        $this->service->assignStudentToSponsor($this->branch->id, [
            'sponsor_id' => $sponsor->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 10000,
            'start_date' => now()->toDateString(),
        ], $this->manager->id);
    }

    public function test_fee_type_specific_percentage_and_fixed_coverage(): void
    {
        $tuition = FeeType::create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم دراسية',
            'code' => 'TUI-SPN',
            'category' => FeeType::CATEGORY_TUITION,
            'is_active' => true,
        ]);
        $transport = FeeType::create([
            'branch_id' => $this->branch->id,
            'name' => 'رسوم مواصلات',
            'code' => 'TRN-SPN',
            'category' => FeeType::CATEGORY_TRANSPORT,
            'is_active' => true,
        ]);
        $books = FeeType::create([
            'branch_id' => $this->branch->id,
            'name' => 'كتب دراسية',
            'code' => 'BKS-SPN',
            'category' => FeeType::CATEGORY_BOOKS,
            'is_active' => true,
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $this->invoice->id,
            'fee_type_id' => $tuition->id,
            'description' => 'الرسوم الدراسية',
            'quantity' => 1,
            'unit_amount' => 60000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'line_total' => 60000,
        ]);
        StudentInvoiceItem::create([
            'invoice_id' => $this->invoice->id,
            'fee_type_id' => $transport->id,
            'description' => 'المواصلات',
            'quantity' => 1,
            'unit_amount' => 40000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'line_total' => 40000,
        ]);

        $sponsorA = $this->service->createSponsor($this->branch->id, ['name' => 'مانح أ', 'sponsor_type' => 'charity'], $this->manager->id);
        $spA = $this->service->assignStudentToSponsor($this->branch->id, [
            'sponsor_id' => $sponsorA->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_PERCENTAGE,
            'coverage_value' => 50,
            'applicable_fee_type_ids' => [$tuition->id],
            'start_date' => now()->toDateString(),
        ], $this->manager->id);

        $this->assertSame(30000.0, (float) $spA->sponsored_amount);
        $this->assertSame([$tuition->id], $spA->applicable_fee_type_ids);

        $sponsorB = $this->service->createSponsor($this->branch->id, ['name' => 'مانح ب', 'sponsor_type' => 'company'], $this->manager->id);
        $spB = $this->service->assignStudentToSponsor($this->branch->id, [
            'sponsor_id' => $sponsorB->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 50000,
            'applicable_fee_type_ids' => [$transport->id],
            'start_date' => now()->toDateString(),
        ], $this->manager->id);

        // Fixed coverage on selected fee type is capped at matching fee base (40000)
        $this->assertSame(40000.0, (float) $spB->sponsored_amount);

        $sponsorC = $this->service->createSponsor($this->branch->id, ['name' => 'مانح ج', 'sponsor_type' => 'individual'], $this->manager->id);
        $this->expectException(InvalidArgumentException::class);
        $this->service->assignStudentToSponsor($this->branch->id, [
            'sponsor_id' => $sponsorC->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'invoice_id' => $this->invoice->id,
            'coverage_type' => FinanceSponsorStudent::COVERAGE_PERCENTAGE,
            'coverage_value' => 50,
            'applicable_fee_type_ids' => [$books->id],
            'start_date' => now()->toDateString(),
        ], $this->manager->id);
    }

    public function test_bulk_assign_suspend_resume_and_targeted_payment_fifo_spillover(): void
    {
        $enrollment = Enrollment::where('student_id', $this->student->id)->firstOrFail();

        $student2User = $this->createUser('طالب');
        $student2 = Student::create(['user_id' => $student2User->id, 'transport_subscription' => false]);
        $enrollment2 = Enrollment::create([
            'student_id' => $student2->id,
            'division_id' => $enrollment->division_id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);
        $invoice2 = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student2->id,
            'enrollment_id' => $enrollment2->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-SPN-002',
            'issue_date' => now()->toDateString(),
            'subtotal' => 80000,
            'net_total' => 80000,
            'paid_total' => 0,
            'remaining_balance' => 80000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);
        StudentInstallment::create([
            'invoice_id' => $invoice2->id,
            'branch_id' => $this->branch->id,
            'student_id' => $student2->id,
            'installment_number' => 1,
            'title' => 'القسط الأول',
            'due_date' => now()->addDays(15)->toDateString(),
            'amount' => 80000,
            'paid_amount' => 0,
            'remaining_amount' => 80000,
            'status' => 'pending',
        ]);

        // Third student has no invoice -> should be skipped cleanly in bulk assign
        $student3User = $this->createUser('طالب');
        $student3 = Student::create(['user_id' => $student3User->id, 'transport_subscription' => false]);

        $sponsor = $this->service->createSponsor($this->branch->id, [
            'name' => 'مؤسسة الربط الجماعي',
            'sponsor_type' => 'company',
        ], $this->manager->id);

        $bulk = $this->service->bulkAssignStudentsToSponsor($this->branch->id, [
            'sponsor_id' => $sponsor->id,
            'academic_year_id' => $this->year->id,
            'student_ids' => [$this->student->id, $student2->id, $student3->id],
            'coverage_type' => FinanceSponsorStudent::COVERAGE_FIXED,
            'coverage_value' => 25000,
            'start_date' => now()->toDateString(),
        ], $this->manager->id);

        $this->assertSame(2, $bulk['created_count']);
        $this->assertSame(1, $bulk['skipped_count']);
        $this->assertSame(50000.0, $bulk['total_sponsored']);

        $sp1 = FinanceSponsorStudent::where('sponsor_id', $sponsor->id)->where('student_id', $this->student->id)->firstOrFail();
        $sp2 = FinanceSponsorStudent::where('sponsor_id', $sponsor->id)->where('student_id', $student2->id)->firstOrFail();

        // Suspend and resume sp1
        $suspended = $this->service->toggleSponsorshipSuspend($sp1);
        $this->assertSame(FinanceSponsorStudent::STATUS_SUSPENDED, $suspended->status);
        $resumed = $this->service->toggleSponsorshipSuspend($suspended);
        $this->assertSame(FinanceSponsorStudent::STATUS_ACTIVE, $resumed->status);

        // Targeted payment on sp2 (25000) with 35000 -> sp2 completed (25000), spillover 10000 to sp1
        $payment = $this->service->recordSponsorPayment($this->branch->id, $sponsor, [
            'academic_year_id' => $this->year->id,
            'sponsorship_id' => $sp2->id,
            'amount' => 35000,
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
        ], $this->manager->id);

        $this->assertSame(25000.0, (float) $sp2->fresh()->paid_amount);
        $this->assertSame(FinanceSponsorStudent::STATUS_COMPLETED, $sp2->fresh()->status);
        $this->assertSame(10000.0, (float) $sp1->fresh()->paid_amount);
        $this->assertSame(0.0, (float) ($payment->meta['unallocated_advance'] ?? 0));

        // Cannot suspend a completed sponsorship
        $this->expectException(InvalidArgumentException::class);
        $this->service->toggleSponsorshipSuspend($sp2->fresh());
    }
}
