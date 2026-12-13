<?php

namespace Tests\Feature\HR;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Services\HR\LeavePolicyService;
use Carbon\Carbon;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeavePolicyAndBalanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $academicYear;
    private LeaveType $annualType;
    private LeaveType $sickType;

    protected function setUp(): void
    {
        parent::setUp();

        LeavePolicyService::resetSchemaCache();
        $this->seed(MasterPermissionsSeeder::class);

        $this->branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $this->academicYear = AcademicYear::create([
            'branch_id'    => $this->branch->id,
            'name'         => '2026-2027',
            'start_date'   => '2026-09-01',
            'end_date'     => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active'    => true,
        ]);

        $this->annualType = LeaveType::create([
            'branch_id'           => $this->branch->id,
            'name'                => 'إجازة اعتيادية',
            'default_days'        => 21,
            'is_paid'             => true,
            'requires_balance'    => true,
            'allow_exception'     => true,
            'requires_attachment' => false,
            'is_active'           => true,
        ]);

        $this->sickType = LeaveType::create([
            'branch_id'           => $this->branch->id,
            'name'                => 'إجازة مرضية',
            'default_days'        => 10,
            'is_paid'             => true,
            'requires_balance'    => true,
            'allow_exception'     => false,
            'requires_attachment' => true,
            'is_active'           => true,
        ]);
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id'   => $role->id,
            'name'      => $roleName . ' اختبار',
            'username'  => 'user_' . uniqid(),
            'email'     => 'u_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_new_employee_auto_provisions_balances_and_default_unpaid_leave_type(): void
    {
        $teacherUser = $this->createUserWithRole('معلم');
        $teacherEmployee = Employee::create(['user_id' => $teacherUser->id]);

        $this->assertDatabaseHas('leave_balances', [
            'employee_id'      => $teacherEmployee->id,
            'academic_year_id' => $this->academicYear->id,
            'leave_type_id'    => $this->annualType->id,
            'total_days'       => 21,
        ]);

        $this->assertDatabaseHas('leave_types', [
            'branch_id'        => $this->branch->id,
            'name'             => 'إجازة بدون راتب',
            'is_paid'          => false,
            'requires_balance' => false,
        ]);

        $response = $this->actingAs($teacherUser)->get(route('hr.my-requests'));
        $response->assertStatus(200);
    }

    public function test_employee_with_zero_paid_balance_can_submit_and_receive_unpaid_leave(): void
    {
        $managerUser = $this->createUserWithRole('إداري');
        $managerEmployee = Employee::create(['user_id' => $managerUser->id]);

        $hrUser = $this->createUserWithRole('شؤون الموظفين');
        Employee::create(['user_id' => $hrUser->id]);

        $teacherUser = $this->createUserWithRole('معلم');
        $teacherEmployee = Employee::create([
            'user_id'    => $teacherUser->id,
            'manager_id' => $managerEmployee->id,
        ]);

        // Exhaust annual leave balance to 0 remaining
        LeaveBalance::where('employee_id', $teacherEmployee->id)
            ->where('leave_type_id', $this->annualType->id)
            ->update(['total_days' => 0]);

        $unpaidType = LeaveType::where('branch_id', $this->branch->id)
            ->where('requires_balance', false)
            ->firstOrFail();

        // Monday 2026-12-14 to Wednesday 2026-12-16 => 3 effective working days
        $this->actingAs($teacherUser)->post(route('hr.my-requests.store'), [
            'type'               => 'leave',
            'employee_notes'     => 'ظرف عائلي طارئ',
            'employee_signature' => 'signed',
            'details'            => [
                'leave_type_id' => $unpaidType->id,
                'start_date'    => '2026-12-14',
                'end_date'      => '2026-12-16',
            ],
        ])->assertSessionHasNoErrors();

        $req = EmployeeRequest::where('employee_id', $teacherEmployee->id)->firstOrFail();
        $this->assertEquals(EmployeeRequest::STAGE_DIRECT_MANAGER, $req->current_stage);
        $this->assertEquals(3, $req->details['counted_days']);
        $this->assertEquals(0, $req->details['paid_days']);
        $this->assertEquals(3, $req->details['unpaid_days']);
        $this->assertFalse((bool) $req->details['is_paid']);

        // Direct Manager approves -> HR
        $this->actingAs($managerUser)->post(route('hr.requests.review', $req->id), [
            'status'            => 'approved',
            'manager_signature' => 'signed',
        ])->assertSessionHasNoErrors();

        // HR approves -> creates unpaid Leave record
        $this->actingAs($hrUser)->post(route('hr.requests.review', $req->id), [
            'status'            => 'approved',
            'manager_signature' => 'signed',
            'updated_details'   => $req->details,
        ])->assertSessionHasNoErrors();

        $leave = Leave::where('employee_request_id', $req->id)->firstOrFail();
        $this->assertEquals('approved', $leave->status);
        $this->assertEquals(3, $leave->counted_days);
        $this->assertEquals(0, $leave->paid_days);
        $this->assertEquals(3, $leave->unpaid_days);
        $this->assertFalse($leave->is_paid);
    }

    public function test_partial_balance_split_unpaid_deducts_only_available_paid_days(): void
    {
        $hrUser = $this->createUserWithRole('شؤون الموظفين');
        Employee::create(['user_id' => $hrUser->id]);

        $teacherUser = $this->createUserWithRole('معلم');
        $teacherEmployee = Employee::create(['user_id' => $teacherUser->id]);

        LeaveBalance::where('employee_id', $teacherEmployee->id)
            ->where('leave_type_id', $this->annualType->id)
            ->update(['total_days' => 2]);

        // 4 effective working days (Mon 2026-12-14 -> Thu 2026-12-17) with split_unpaid
        $this->actingAs($teacherUser)->post(route('hr.my-requests.store'), [
            'type'               => 'leave',
            'employee_notes'     => 'تقسيم رصيد',
            'employee_signature' => 'signed',
            'details'            => [
                'leave_type_id' => $this->annualType->id,
                'start_date'    => '2026-12-14',
                'end_date'      => '2026-12-17',
                'overflow_mode' => 'split_unpaid',
            ],
        ])->assertSessionHasNoErrors();

        $req = EmployeeRequest::where('employee_id', $teacherEmployee->id)->firstOrFail();

        $this->actingAs($hrUser)->post(route('hr.requests.review', $req->id), [
            'status'            => 'approved',
            'manager_signature' => 'signed',
            'updated_details'   => $req->details,
        ])->assertSessionHasNoErrors();

        $leave = Leave::where('employee_request_id', $req->id)->firstOrFail();
        $this->assertEquals(4, $leave->counted_days);
        $this->assertEquals(2, $leave->paid_days);
        $this->assertEquals(2, $leave->unpaid_days);

        $balance = LeaveBalance::where('employee_id', $teacherEmployee->id)
            ->where('leave_type_id', $this->annualType->id)
            ->firstOrFail();
        $this->assertEquals(2, $balance->used_days);
    }

    public function test_exception_request_honors_allow_exception_policy_flag(): void
    {
        $teacherUser = $this->createUserWithRole('معلم');
        $teacherEmployee = Employee::create(['user_id' => $teacherUser->id]);

        LeaveBalance::where('employee_id', $teacherEmployee->id)
            ->where('leave_type_id', $this->annualType->id)
            ->update(['total_days' => 0]);

        LeaveBalance::where('employee_id', $teacherEmployee->id)
            ->where('leave_type_id', $this->sickType->id)
            ->update(['total_days' => 0]);

        // Allowed exception on annualType (requires employee_notes)
        $this->actingAs($teacherUser)->post(route('hr.my-requests.store'), [
            'type'               => 'leave',
            'employee_notes'     => 'ظرف علاجي عاجل',
            'employee_signature' => 'signed',
            'details'            => [
                'leave_type_id' => $this->annualType->id,
                'start_date'    => '2026-12-14',
                'end_date'      => '2026-12-15',
                'overflow_mode' => 'exception',
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_requests', [
            'employee_id' => $teacherEmployee->id,
            'type'        => 'leave',
        ]);

        // Disallowed exception on sickType (allow_exception = false)
        Storage::fake('public');
        $response = $this->actingAs($teacherUser)->post(route('hr.my-requests.store'), [
            'type'               => 'leave',
            'employee_notes'     => 'محاولة تجاوز',
            'employee_signature' => 'signed',
            'attachment'         => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf'),
            'details'            => [
                'leave_type_id' => $this->sickType->id,
                'start_date'    => '2026-12-20',
                'end_date'      => '2026-12-21',
                'overflow_mode' => 'exception',
            ],
        ]);

        $response->assertSessionHasErrors('details.end_date');
    }

    public function test_effective_days_exclude_weekends_and_official_holidays_and_requires_attachment(): void
    {
        $teacherUser = $this->createUserWithRole('معلم');
        $teacherEmployee = Employee::create(['user_id' => $teacherUser->id]);

        Holiday::create([
            'branch_id'        => $this->branch->id,
            'academic_year_id' => $this->academicYear->id,
            'name'             => 'إجازة رسمية',
            'start_date'       => '2026-12-16', // Wednesday
            'end_date'         => '2026-12-16',
        ]);

        $policyService = app(LeavePolicyService::class);

        // Thu 2026-12-17 -> Sat 2026-12-19: Fri+Sat are weekend => 1 effective day
        // Wed 2026-12-16 -> Sun 2026-12-20: Wed=Holiday, Thu=Work, Fri=Wknd, Sat=Wknd, Sun=Work => 2 effective days
        $stats = $policyService->calculateEffectiveDays(
            Carbon::parse('2026-12-16'),
            Carbon::parse('2026-12-20'),
            $teacherEmployee,
            $this->academicYear,
            $this->branch->id
        );

        $this->assertEquals(5, $stats['calendar_days']);
        $this->assertEquals(2, $stats['effective_days']);
        $this->assertEquals(2, $stats['weekend_days']);
        $this->assertEquals(1, $stats['holiday_days']);

        // Reject range falling entirely on weekend (Fri 2026-12-18 -> Sat 2026-12-19)
        $weekendResp = $this->actingAs($teacherUser)->post(route('hr.my-requests.store'), [
            'type'               => 'leave',
            'employee_signature' => 'signed',
            'details'            => [
                'leave_type_id' => $this->annualType->id,
                'start_date'    => '2026-12-18',
                'end_date'      => '2026-12-19',
            ],
        ]);
        $weekendResp->assertSessionHasErrors('details.end_date');

        // Reject sick leave without required attachment
        $noAttachResp = $this->actingAs($teacherUser)->post(route('hr.my-requests.store'), [
            'type'               => 'leave',
            'employee_signature' => 'signed',
            'details'            => [
                'leave_type_id' => $this->sickType->id,
                'start_date'    => '2026-12-21',
                'end_date'      => '2026-12-22',
            ],
        ]);
        $noAttachResp->assertSessionHasErrors('attachment');

        // Attendance should keep weekend untouched while setting working days to leave
        $attWork = Attendance::create([
            'employee_id' => $teacherEmployee->id,
            'branch_id'   => $this->branch->id,
            'date'        => '2026-12-17',
            'status'      => 'absent',
        ]);
        $attWeekend = Attendance::create([
            'employee_id' => $teacherEmployee->id,
            'branch_id'   => $this->branch->id,
            'date'        => '2026-12-18',
            'status'      => 'weekend',
        ]);

        $eval = $policyService->evaluateLeaveRequest($teacherEmployee, [
            'leave_type_id' => $this->annualType->id,
            'start_date'    => '2026-12-17',
            'end_date'      => '2026-12-18',
        ], isApprovalStage: true);

        $this->assertTrue($eval['ok']);
        $policyService->createApprovedLeaveAndSyncAttendance(
            $teacherEmployee,
            $this->academicYear,
            $eval['normalized_details'],
            'اختبار حضور',
            null,
            $eval['working_dates']
        );

        $this->assertEquals('leave', $attWork->fresh()->status);
        $this->assertEquals('weekend', $attWeekend->fresh()->status);
    }
}
