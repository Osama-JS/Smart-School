<?php

namespace Tests\Feature\Finance;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\FinanceSetting;
use App\Models\FinanceVoucherDateLog;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentLedgerEntry;
use App\Models\StudentPayment;
use App\Models\User;
use App\Services\Finance\VoucherDateMonitorService;
use Database\Seeders\FinanceDefaultsSeeder;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class FinanceVoucherDateMonitorTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $year;
    private User $manager;
    private Student $student;
    private VoucherDateMonitorService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'فرع مراقبة السندات', 'is_active' => true]);
        $this->seed(FinanceDefaultsSeeder::class);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday'],
            'is_active' => true,
        ]);

        $this->manager = $this->createUser('مدير الفرع');
        $studentUser = $this->createUser('طالب');
        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'transport_subscription' => false,
        ]);

        $this->service = app(VoucherDateMonitorService::class);
    }

    public function test_reviewed_voucher_is_locked_in_report_and_change_date(): void
    {
        $reviewed = $this->createPayment([
            'receipt_number' => 'RV-REV-001',
            'payment_date' => now()->subDays(2)->toDateString(),
            'review_status' => StudentPayment::REVIEW_REVIEWED,
        ]);

        $report = $this->service->getMonitorReport($this->branch->id);
        $row = collect($report['payments']->items())->firstWhere('id', $reviewed->id);

        $this->assertNotNull($row);
        $this->assertFalse($row['can_edit_date']);
        $this->assertSame('تمت المراجعة التدقيقية', $row['lock_reason']);
        $this->assertSame(1, $report['kpis']['reviewed_locked_count']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('مراجعته');

        $this->service->changePaymentDate(
            $reviewed,
            now()->subDay()->toDateString(),
            $this->manager->id,
            'محاولة تعديل سند مراجع'
        );
    }

    public function test_voided_vouchers_are_excluded_from_backdated_and_future_kpis(): void
    {
        $this->createPayment([
            'receipt_number' => 'RV-VOID-BACK',
            'payment_date' => now()->subDays(5)->toDateString(),
            'status' => StudentPayment::STATUS_VOIDED,
        ]);

        $this->createPayment([
            'receipt_number' => 'RV-VOID-FUT',
            'payment_date' => now()->addDays(2)->toDateString(),
            'status' => StudentPayment::STATUS_VOIDED,
        ]);

        $this->createPayment([
            'receipt_number' => 'RV-ACT-BACK',
            'payment_date' => now()->subDays(3)->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
        ]);

        $report = $this->service->getMonitorReport($this->branch->id);

        $this->assertSame(1, $report['kpis']['backdated_count']);
        $this->assertSame(0, $report['kpis']['future_count']);
        $this->assertSame(2, $report['kpis']['voided_count']);
    }

    public function test_change_date_rejects_future_and_locked_dates_and_syncs_ledger_when_valid(): void
    {
        $payment = $this->createPayment([
            'receipt_number' => 'RV-SYNC-001',
            'payment_date' => now()->subDays(4)->toDateString(),
        ]);

        $entry = StudentLedgerEntry::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'entry_date' => now()->subDays(4)->toDateString(),
            'entry_type' => StudentLedgerEntry::TYPE_PAYMENT,
            'reference_type' => StudentPayment::class,
            'reference_id' => $payment->id,
            'debit' => 0,
            'credit' => 1000,
            'running_balance' => -1000,
            'description' => 'سند قبض',
            'created_by' => $this->manager->id,
        ]);

        try {
            $this->service->changePaymentDate(
                $payment,
                now()->addDay()->toDateString(),
                $this->manager->id,
                'تاريخ مستقبلي'
            );
            $this->fail('Expected InvalidArgumentException for future date.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('مستقبلي', $e->getMessage());
        }

        FinanceSetting::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branch->id)
            ->update(['accounting_lock_date' => now()->subDays(2)->toDateString()]);

        try {
            $this->service->changePaymentDate(
                $payment,
                now()->subDays(3)->toDateString(),
                $this->manager->id,
                'فترة مقفلة'
            );
            $this->fail('Expected InvalidArgumentException for locked accounting date.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        FinanceSetting::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $this->branch->id)
            ->update(['accounting_lock_date' => null]);

        $targetDate = now()->subDay()->toDateString();
        $log = $this->service->changePaymentDate(
            $payment,
            $targetDate,
            $this->manager->id,
            'تصحيح تاريخ حسب كشف البنك',
            '127.0.0.1'
        );

        $this->assertSame($targetDate, $payment->fresh()->payment_date->toDateString());
        $this->assertSame($targetDate, $entry->fresh()->entry_date->toDateString());
        $this->assertSame($targetDate, $log->new_date->toDateString());
        $this->assertSame('127.0.0.1', $log->ip_address);
    }

    public function test_bulk_change_reports_partial_skips_and_flash_message_contains_reasons(): void
    {
        $editable = $this->createPayment([
            'receipt_number' => 'RV-BLK-001',
            'payment_date' => now()->subDays(5)->toDateString(),
        ]);

        $reviewed = $this->createPayment([
            'receipt_number' => 'RV-BLK-002',
            'payment_date' => now()->subDays(5)->toDateString(),
            'review_status' => StudentPayment::REVIEW_REVIEWED,
        ]);

        $newDate = now()->subDay()->toDateString();
        $response = $this->actingAs($this->manager)->post(route('finance.payments.bulk-change-date'), [
            'branch_id' => $this->branch->id,
            'payment_ids' => [$editable->id, $reviewed->id],
            'new_date' => $newDate,
            'reason' => 'مطابقة جماعية مع البنك',
        ]);

        $response->assertRedirect();
        $flashSuccess = (string) session('success');
        $this->assertStringContainsString('تعديل تاريخ 1 سند', $flashSuccess);
        $this->assertStringContainsString('تخطي 1 سند', $flashSuccess);
        $this->assertStringContainsString('RV-BLK-002', $flashSuccess);
        $this->assertSame($newDate, $editable->fresh()->payment_date->toDateString());
        $this->assertNotSame($newDate, $reviewed->fresh()->payment_date->toDateString());
    }

    public function test_audit_logs_query_filters_by_date_and_search(): void
    {
        $p1 = $this->createPayment(['receipt_number' => 'RV-LOG-111']);
        $p2 = $this->createPayment(['receipt_number' => 'RV-LOG-222']);

        $log1 = FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'payment_id' => $p1->id,
            'old_date' => now()->subDays(5)->toDateString(),
            'new_date' => now()->subDays(2)->toDateString(),
            'reason' => 'تصحيح كشف البنك',
            'changed_by' => $this->manager->id,
            'ip_address' => '10.0.0.1',
        ]);
        $log1->forceFill(['created_at' => now()->subDays(10)])->save();

        FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'payment_id' => $p2->id,
            'old_date' => now()->subDays(3)->toDateString(),
            'new_date' => now()->subDay()->toDateString(),
            'reason' => 'خطأ إدخال يدوي',
            'changed_by' => $this->manager->id,
            'ip_address' => '10.0.0.2',
        ]);

        $bySearch = $this->service->buildAuditLogsQuery($this->branch->id, [
            'search' => 'RV-LOG-111',
        ])->get();
        $this->assertCount(1, $bySearch);

        $byDate = $this->service->buildAuditLogsQuery($this->branch->id, [
            'from_date' => now()->subDays(2)->toDateString(),
            'to_date' => now()->toDateString(),
        ])->get();
        $this->assertCount(1, $byDate);
        $this->assertSame($p2->id, $byDate->first()->payment_id);
    }

    public function test_csv_export_endpoints_return_utf8_csv_for_monitor_and_audit(): void
    {
        $payment = $this->createPayment(['receipt_number' => 'RV-CSV-001']);
        FinanceVoucherDateLog::withoutGlobalScope('branch_isolation')->create([
            'branch_id' => $this->branch->id,
            'payment_id' => $payment->id,
            'old_date' => now()->subDays(4)->toDateString(),
            'new_date' => now()->subDay()->toDateString(),
            'reason' => 'تصحيح للتصدير',
            'changed_by' => $this->manager->id,
        ]);

        $monitorRes = $this->actingAs($this->manager)->get(route('finance.payments.date-monitor.csv', [
            'branch_id' => $this->branch->id,
            'tab' => 'monitor',
        ]));
        $monitorRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $monitorRes->headers->get('Content-Type'));
        $this->assertStringContainsString('RV-CSV-001', $monitorRes->streamedContent());

        $auditRes = $this->actingAs($this->manager)->get(route('finance.payments.date-monitor.csv', [
            'branch_id' => $this->branch->id,
            'tab' => 'audit',
        ]));
        $auditRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $auditRes->headers->get('Content-Type'));
        $this->assertStringContainsString('تصحيح للتصدير', $auditRes->streamedContent());
    }

    private function createPayment(array $overrides = []): StudentPayment
    {
        static $seq = 1;
        $defaults = [
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'receipt_number' => 'RV-TEST-' . str_pad((string) ($seq++), 4, '0', STR_PAD_LEFT),
            'direction' => StudentPayment::DIRECTION_PAYMENT,
            'amount' => 1000,
            'payment_method' => StudentPayment::METHOD_CASH,
            'payment_date' => now()->toDateString(),
            'status' => StudentPayment::STATUS_POSTED,
            'review_status' => StudentPayment::REVIEW_UNREVIEWED,
            'received_by' => $this->manager->id,
        ];

        return StudentPayment::withoutGlobalScope('branch_isolation')->create(array_merge($defaults, $overrides));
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
