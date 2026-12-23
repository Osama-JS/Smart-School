<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use App\Support\FinancePermissions;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Branch $otherBranch;
    private AcademicYear $year;
    private AcademicYear $otherYear;
    private User $manager;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع لوحة المالية 1', 'is_active' => true]);
        $this->otherBranch = Branch::create(['name' => 'فرع لوحة المالية 2', 'is_active' => true]);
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
            'name' => '2025-2026-B2',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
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

        $this->manager = $this->createUser('مدير الفرع', $this->branch->id);
        $studentUser = $this->createUser('طالب', $this->branch->id);
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        StudentInvoice::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-DASH-001',
            'issue_date' => now()->toDateString(),
            'subtotal' => 200000,
            'discount_total' => 0,
            'tax_total' => 0,
            'carry_forward_amount' => 0,
            'net_total' => 200000,
            'paid_total' => 0,
            'remaining_balance' => 200000,
            'status' => StudentInvoice::STATUS_ISSUED,
            'created_by' => $this->manager->id,
        ]);
    }

    public function test_switching_branch_with_stale_year_falls_back_to_branch_active_year(): void
    {
        $this->actingAs($this->manager)
            ->get(route('finance.dashboard', [
                'branch_id' => $this->branch->id,
                'academic_year_id' => $this->otherYear->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/Dashboard')
                ->where('filters.academic_year_id', $this->year->id)
                ->where('stats.total_billed', 200000)
            );
    }

    public function test_operational_counts_exclude_voided_backdated_and_count_today_and_unreviewed(): void
    {
        // Voided backdated -> MUST be excluded from backdated_vouchers_count
        StudentPayment::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RV-VOID-BK',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 1000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->subDays(5)->toDateString(),
            'status' => StudentPayment::STATUS_VOIDED,
            'review_status' => StudentPayment::REVIEW_UNREVIEWED,
            'received_by' => $this->manager->id,
        ]);

        // Posted backdated unreviewed -> counts as backdated (1) and unreviewed (1)
        StudentPayment::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RV-ACT-BK',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 2000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->subDays(3)->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'review_status' => StudentPayment::REVIEW_UNREVIEWED,
            'received_by' => $this->manager->id,
        ]);

        // Posted today reviewed -> counts as today (1), NOT unreviewed
        StudentPayment::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RV-TODAY',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 5000,
            'payment_method' => StudentPayment::METHOD_BANK_TRANSFER,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'review_status' => StudentPayment::REVIEW_REVIEWED,
            'received_by' => $this->manager->id,
        ]);

        $this->actingAs($this->manager)
            ->get(route('finance.dashboard', ['branch_id' => $this->branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('operational.backdated_vouchers_count', 1)
                ->where('operational.today_vouchers_count', 1)
                ->where('operational.today_collected', 5000)
                ->where('operational.unreviewed_vouchers_count', 1)
            );
    }

    public function test_can_permissions_reflect_limited_user_vs_manager(): void
    {
        $limitedRole = Role::firstOrCreate(['name' => 'مراقب تقارير مالية']);
        $limitedRole->permissions()->sync(
            Permission::whereIn('name', [
                FinancePermissions::VIEW_DASHBOARD,
                FinancePermissions::VIEW_REPORTS,
            ])->pluck('id')->all()
        );

        $limitedUser = User::create([
            'name' => 'مراقب تقارير',
            'username' => 'u_' . uniqid(),
            'email' => uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'role_id' => $limitedRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->actingAs($limitedUser)
            ->get(route('finance.dashboard', ['branch_id' => $this->branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.view_reports', true)
                ->where('can.manage_settings', false)
                ->where('can.manage_payments', false)
                ->where('can.manage_approvals', false)
            );

        $this->actingAs($this->manager)
            ->get(route('finance.dashboard', ['branch_id' => $this->branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.manage_settings', true)
                ->where('can.manage_payments', true)
                ->where('can.view_reports', true)
            );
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
