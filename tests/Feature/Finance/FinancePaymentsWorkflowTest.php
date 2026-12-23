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
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\StudentPaymentService;
use App\Services\Finance\VoucherPostingService;
use App\Support\FinancePermissions;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinancePaymentsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Student $student;
    private User $accountant;
    private FinanceSettingsService $settingsService;
    private StudentPaymentService $paymentService;
    private VoucherPostingService $postingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الاختبار', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday'],
            'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'الأساسي']);
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $this->accountant = $this->createUser('محاسب');
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);

        Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'is_result_blocked' => false,
            'status' => 'active',
        ]);

        $this->settingsService = app(FinanceSettingsService::class);
        $this->paymentService = app(StudentPaymentService::class);
        $this->postingService = app(VoucherPostingService::class);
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

    public function test_refund_respects_accounting_lock_date_and_records_poster(): void
    {
        $this->settingsService->updateForBranch($this->branch->id, [
            'accounting_lock_date' => '2026-10-31',
        ]);

        try {
            $this->paymentService->recordRefund($this->student, [
                'branch_id' => $this->branch->id,
                'direction' => StudentPayment::DIRECTION_REFUND,
                'amount' => 5000,
                'payment_method' => StudentPayment::METHOD_CASH,
                'payment_date' => '2026-10-15',
                'notes' => 'استرداد بتاريخ مقفل',
            ], $this->accountant->id);
            $this->fail('Expected InvalidArgumentException for locked accounting date.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('مقفلة', $e->getMessage());
        }

        $refund = $this->paymentService->recordRefund($this->student, [
            'branch_id' => $this->branch->id,
            'direction' => StudentPayment::DIRECTION_REFUND,
            'amount' => 5000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => '2026-11-10',
            'notes' => 'استرداد مسموح',
        ], $this->accountant->id);

        $this->assertSame(StudentPayment::STATUS_POSTED, $refund->status);
        $this->assertSame($this->accountant->id, $refund->posted_by);
        $this->assertNotNull($refund->posted_at);
    }

    public function test_open_cashbox_preview_and_closing_include_other_methods_up_to_date(): void
    {
        $this->settingsService->updateForBranch($this->branch->id, [
            'voucher_posting_mode' => 'auto_post',
            'allow_backdated_payments' => true,
        ]);

        $this->paymentService->recordPayment($this->student, [
            'branch_id' => $this->branch->id,
            'amount' => 10000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => '2026-12-01',
        ], $this->accountant->id);

        $this->paymentService->recordPayment($this->student, [
            'branch_id' => $this->branch->id,
            'amount' => 4000,
            'payment_method' => StudentPayment::METHOD_CHEQUE,
            'payment_date' => '2026-12-05',
        ], $this->accountant->id);

        $this->paymentService->recordPayment($this->student, [
            'branch_id' => $this->branch->id,
            'amount' => 2500,
            'payment_method' => StudentPayment::METHOD_ONLINE,
            'payment_date' => '2026-12-10',
        ], $this->accountant->id);

        $preview = $this->postingService->getOpenCashboxSummary($this->branch->id, '2026-12-05', null, true);
        $this->assertSame(2, $preview['payments_count']);
        $this->assertSame(10000.0, (float) $preview['total_cash']);
        $this->assertSame(4000.0, (float) $preview['total_other']);
        $this->assertSame(14000.0, (float) $preview['net_total']);

        $batch = $this->postingService->closeDailyCashbox($this->branch->id, $this->accountant->id, '2026-12-05');
        $this->assertSame(2, $batch->payments_count);
        $this->assertSame(10000.0, (float) $batch->total_cash);
        $this->assertSame(4000.0, (float) $batch->total_other);
        $this->assertSame(14000.0, (float) $batch->net_total);

        $remainingOpen = $this->postingService->getOpenCashboxSummary($this->branch->id, '2026-12-10', null, true);
        $this->assertSame(1, $remainingOpen['payments_count']);
        $this->assertSame(2500.0, (float) $remainingOpen['total_other']);
    }

    public function test_payments_page_permission_flags_and_store_authorization(): void
    {
        $viewerRole = Role::create(['name' => 'مراجع فواتير اختبار']);
        $viewPerm = Permission::where('name', FinancePermissions::VIEW_INVOICES)->firstOrFail();
        $viewerRole->permissions()->attach($viewPerm->id);

        $viewer = User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $viewerRole->id,
            'name' => 'مراجع فواتير',
            'username' => 'viewer_' . uniqid(),
            'email' => 'viewer_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $response = $this->actingAs($viewer)->get(route('finance.payments.index'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Finance/Payments/Index')
            ->where('can.collect', false)
            ->where('can.post', false)
            ->where('can.void_refund', false)
            ->where('can.monitor_dates', false)
            ->where('can.view_student', true)
        );

        $storeResponse = $this->actingAs($viewer)->post(route('finance.payments.store'), [
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'amount' => 1000,
            'payment_method' => 'cash',
        ]);
        $storeResponse->assertForbidden();
    }
}
