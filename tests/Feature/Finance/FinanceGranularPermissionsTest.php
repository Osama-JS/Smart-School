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
use App\Models\StudentDiscount;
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

class FinanceGranularPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private Student $student;
    private StudentInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع الصلاحيات', 'is_active' => true]);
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
        $grade = Grade::create(['branch_id' => $this->branch->id, 'section_id' => $section->id, 'name' => 'الأول']);
        $division = Division::create([
            'branch_id' => $this->branch->id,
            'grade_id' => $grade->id,
            'academic_year_id' => $this->year->id,
            'name' => 'أ',
        ]);

        $studentUser = $this->createUserWithPermissions('طالب', []);
        $this->student = Student::create(['user_id' => $studentUser->id, 'transport_subscription' => false]);
        $enrollment = Enrollment::create([
            'student_id' => $this->student->id,
            'division_id' => $division->id,
            'academic_year_id' => $this->year->id,
            'status' => 'active',
        ]);

        $this->invoice = StudentInvoice::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'enrollment_id' => $enrollment->id,
            'academic_year_id' => $this->year->id,
            'invoice_number' => 'INV-PERM-1',
            'issue_date' => now()->toDateString(),
            'subtotal' => 1000,
            'discount_total' => 0,
            'tax_total' => 0,
            'net_total' => 1000,
            'paid_total' => 0,
            'remaining_balance' => 1000,
            'status' => StudentInvoice::STATUS_ISSUED,
        ]);
    }

    public function test_registry_has_53_unique_grouped_and_seeded_permissions(): void
    {
        $names = FinancePermissions::names();
        $groups = FinancePermissions::groups();

        $this->assertCount(53, $names);
        $this->assertCount(53, array_unique($names));
        $this->assertCount(9, $groups);

        $flatGrouped = [];
        foreach ($groups as $g) {
            $flatGrouped = array_merge($flatGrouped, $g['permissions']);
        }
        $this->assertSame($names, $flatGrouped);

        $seededCount = Permission::where('module', FinancePermissions::MODULE)->count();
        $this->assertSame(53, $seededCount);
    }

    public function test_cancel_invoice_requires_strict_cancel_permission(): void
    {
        $issuerOnly = $this->createUserWithPermissions('مصدر_فواتير', [
            FinancePermissions::VIEW_INVOICES,
            FinancePermissions::MANAGE_INVOICES,
        ]);

        $this->actingAs($issuerOnly)
            ->post(route('finance.invoices.cancel', $this->invoice->id), ['reason' => 'تجربة'])
            ->assertForbidden();

        $canceller = $this->createUserWithPermissions('ملغي_فواتير', [
            FinancePermissions::VIEW_INVOICES,
            FinancePermissions::CANCEL_INVOICES,
        ]);

        $this->actingAs($canceller)
            ->post(route('finance.invoices.cancel', $this->invoice->id), ['reason' => 'خطأ في الإدخال'])
            ->assertRedirect();
    }

    public function test_revoke_discount_requires_strict_revoke_permission(): void
    {
        $discount = StudentDiscount::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'invoice_id' => $this->invoice->id,
            'title' => 'خصم تجريبي',
            'type' => 'fixed',
            'value' => 100,
            'calculated_amount' => 100,
            'status' => StudentDiscount::STATUS_APPROVED,
        ]);

        $approverOnly = $this->createUserWithPermissions('معتمد_خصومات', [
            FinancePermissions::MANAGE_DISCOUNTS,
        ]);

        $this->actingAs($approverOnly)
            ->post(route('finance.discounts.revoke', $discount->id), ['reason' => 'تجربة'])
            ->assertForbidden();
    }

    public function test_close_cashbox_requires_strict_close_permission(): void
    {
        $posterOnly = $this->createUserWithPermissions('مرحل_فقط', [
            FinancePermissions::POST_VOUCHERS,
        ]);

        $this->actingAs($posterOnly)
            ->post(route('finance.payments.close-cashbox'), ['closing_date' => now()->toDateString()])
            ->assertForbidden();
    }

    public function test_edit_voucher_date_requires_strict_edit_permission(): void
    {
        $payment = StudentPayment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RCP-PERM-1',
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 100,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_DRAFT,
        ]);

        $monitorOnly = $this->createUserWithPermissions('مراقب_فقط', [
            FinancePermissions::MONITOR_VOUCHER_DATES,
        ]);

        $this->actingAs($monitorOnly)
            ->get(route('finance.payments.date-monitor.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.edit_dates', false));

        $this->actingAs($monitorOnly)
            ->post(route('finance.payments.change-date', $payment->id), [
                'new_date' => now()->subDay()->toDateString(),
                'reason' => 'تصحيح تاريخ',
            ])
            ->assertForbidden();
    }

    public function test_reminders_and_revenue_budgets_require_strict_permissions(): void
    {
        $viewerOnly = $this->createUserWithPermissions('قارئ_تقارير', [
            FinancePermissions::VIEW_REPORTS,
            FinancePermissions::MANAGE_SETTINGS,
        ]);

        $this->actingAs($viewerOnly)
            ->post(route('finance.reports.aging.remind'))
            ->assertForbidden();

        $this->actingAs($viewerOnly)
            ->post(route('finance.reports.non-payers.remind'))
            ->assertForbidden();

        $this->actingAs($viewerOnly)
            ->post(route('finance.reports.revenue-budgets.save'), [
                'academic_year_id' => $this->year->id,
                'items' => [],
            ])
            ->assertForbidden();
    }

    public function test_reports_index_gates_tabs_by_category_permission(): void
    {
        $basicViewer = $this->createUserWithPermissions('تقارير_اساسي', [
            FinancePermissions::VIEW_REPORTS,
        ]);

        $this->actingAs($basicViewer)
            ->get(route('finance.reports.index', ['tab' => 'discounts']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'collection')
                ->where('can.discounts', false)
                ->where('can.audit', false)
                ->where('can.general', false)
                ->where('can.statements', false)
                ->where('can.account_statements', false)
            );

        $this->actingAs($basicViewer)
            ->get(route('finance.reports.index', ['tab' => 'voided_refunds']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'collection')
                ->where('voidedRefundsReport', null)
            );

        $auditViewer = $this->createUserWithPermissions('مدقق_تقارير', [
            FinancePermissions::VIEW_REPORTS,
            FinancePermissions::VIEW_AUDIT_REPORTS,
            FinancePermissions::VIEW_DISCOUNT_REPORTS,
        ]);

        $this->actingAs($auditViewer)
            ->get(route('finance.reports.index', ['tab' => 'voided_refunds']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'voided_refunds')
                ->where('can.audit', true)
                ->where('can.discounts', true)
                ->where('voidedRefundsReport', fn ($v) => $v !== null)
            );
    }

    private function createUserWithPermissions(string $roleName, array $permissionNames): User
    {
        $role = Role::firstOrCreate(['name' => $roleName . '_' . uniqid()]);
        if (!empty($permissionNames)) {
            $ids = Permission::whereIn('name', $permissionNames)->pluck('id')->all();
            $role->permissions()->sync($ids);
        }

        return User::create([
            'name' => $roleName,
            'username' => 'u_' . uniqid(),
            'email' => uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
    }
}
