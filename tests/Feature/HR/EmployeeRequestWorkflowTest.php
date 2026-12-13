<?php

namespace Tests\Feature\HR;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\EmployeeRequestStep;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmployeeRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private AcademicYear $academicYear;
    private LeaveType $leaveType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

        $this->branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $this->academicYear = AcademicYear::create([
            'branch_id'  => $this->branch->id,
            'name'       => '2026-2027',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date'   => now()->addMonths(8)->toDateString(),
            'is_active'  => true,
        ]);
        $this->leaveType = LeaveType::create([
            'branch_id'    => $this->branch->id,
            'name'         => 'إجازة اعتيادية',
            'default_days' => 21,
        ]);
    }

    private function createUserWithRole(string $roleName, ?int $branchId = null): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::create([
            'branch_id' => $branchId ?? $this->branch->id,
            'role_id'   => $role->id,
            'name'      => $roleName . ' اختبار',
            'username'  => 'user_' . uniqid(),
            'email'     => 'u_' . uniqid() . '@example.test',
            'password'  => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_leave_and_permission_follow_direct_manager_then_hr_workflow(): void
    {
        $managerUser = $this->createUserWithRole('إداري');
        $managerEmployee = Employee::create(['user_id' => $managerUser->id]);

        $teacherUser = $this->createUserWithRole('معلم');
        $teacherEmployee = Employee::create([
            'user_id'    => $teacherUser->id,
            'manager_id' => $managerEmployee->id,
        ]);

        $hrUser = $this->createUserWithRole('شؤون الموظفين');
        Employee::create(['user_id' => $hrUser->id]);

        $branchManager = $this->createUserWithRole('مدير الفرع');
        Employee::create(['user_id' => $branchManager->id]);

        LeaveBalance::create([
            'employee_id'      => $teacherEmployee->id,
            'academic_year_id' => $this->academicYear->id,
            'leave_type_id'    => $this->leaveType->id,
            'total_days'       => 10,
        ]);

        $date = now()->toDateString();
        $attendance = Attendance::create([
            'employee_id' => $teacherEmployee->id,
            'branch_id'   => $this->branch->id,
            'date'        => $date,
            'status'      => 'absent',
        ]);

        // 1) Employee submits leave request -> goes to Direct Manager first
        $this->actingAs($teacherUser)
            ->post(route('hr.my-requests.store'), [
                'type'               => 'leave',
                'employee_signature' => 'sig_employee',
                'employee_notes'     => 'إجازة يوم واحد',
                'details'            => [
                    'start_date'    => $date,
                    'end_date'      => $date,
                    'leave_type_id' => $this->leaveType->id,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leaveReq = EmployeeRequest::latest('id')->firstOrFail();
        $this->assertSame('pending', $leaveReq->status);
        $this->assertSame(EmployeeRequest::STAGE_DIRECT_MANAGER, $leaveReq->current_stage);

        // Strict sequence: HR and Branch Manager cannot decide Stage 1
        $this->actingAs($hrUser)
            ->post(route('hr.requests.review', $leaveReq), ['status' => 'approved'])
            ->assertForbidden();

        $this->actingAs($branchManager)
            ->post(route('hr.requests.review', $leaveReq), ['status' => 'approved'])
            ->assertForbidden();

        // 2) Direct Manager approves -> advances to HR, still pending, no Leave record yet
        $this->actingAs($managerUser)
            ->post(route('hr.requests.review', $leaveReq), [
                'status'        => 'approved',
                'manager_notes' => 'موافقة المدير المباشر',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leaveReq->refresh();
        $this->assertSame('pending', $leaveReq->status);
        $this->assertSame(EmployeeRequest::STAGE_HR, $leaveReq->current_stage);
        $this->assertSame(0, Leave::count());
        $this->assertSame('absent', $attendance->fresh()->status);

        // 3) HR gives final approval -> creates Leave, updates Attendance, completes workflow
        $this->actingAs($hrUser)
            ->post(route('hr.requests.review', $leaveReq), [
                'status'        => 'approved',
                'manager_notes' => 'اعتماد شؤون الموظفين',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $leaveReq->refresh();
        $this->assertSame('approved', $leaveReq->status);
        $this->assertSame(EmployeeRequest::STAGE_COMPLETED, $leaveReq->current_stage);
        $this->assertSame(1, Leave::where('employee_id', $teacherEmployee->id)->where('status', 'approved')->count());
        $this->assertSame('leave', $attendance->fresh()->status);
        $this->assertSame(2, EmployeeRequestStep::where('employee_request_id', $leaveReq->id)->count());

        // Permission request follows the same 2-stage flow
        $this->actingAs($teacherUser)
            ->post(route('hr.my-requests.store'), [
                'type'               => 'permission',
                'employee_signature' => 'sig_employee',
                'details'            => ['date' => $date, 'hours' => 2],
            ])
            ->assertRedirect();

        $permReq = EmployeeRequest::latest('id')->firstOrFail();
        $this->assertSame(EmployeeRequest::STAGE_DIRECT_MANAGER, $permReq->current_stage);

        $this->actingAs($managerUser)
            ->post(route('hr.requests.review', $permReq), ['status' => 'approved'])
            ->assertRedirect();
        $this->assertSame(EmployeeRequest::STAGE_HR, $permReq->fresh()->current_stage);

        $this->actingAs($hrUser)
            ->post(route('hr.requests.review', $permReq), ['status' => 'approved'])
            ->assertRedirect();
        $this->assertSame('approved', $permReq->fresh()->status);
        $this->assertSame(EmployeeRequest::STAGE_COMPLETED, $permReq->fresh()->current_stage);
    }

    public function test_permission_without_direct_manager_routes_directly_to_hr_and_rejection_ends_flow(): void
    {
        $teacherUser = $this->createUserWithRole('معلم');
        Employee::create(['user_id' => $teacherUser->id]); // No manager_id

        $hrUser = $this->createUserWithRole('شؤون الموظفين');
        Employee::create(['user_id' => $hrUser->id]);

        $this->actingAs($teacherUser)
            ->post(route('hr.my-requests.store'), [
                'type'               => 'permission',
                'employee_signature' => 'sig_employee',
                'details'            => ['date' => now()->toDateString(), 'hours' => 1],
            ])
            ->assertRedirect();

        $permReq = EmployeeRequest::latest('id')->firstOrFail();
        $this->assertSame(EmployeeRequest::STAGE_HR, $permReq->current_stage);

        $this->actingAs($hrUser)
            ->post(route('hr.requests.review', $permReq), [
                'status'        => 'rejected',
                'manager_notes' => 'ضغط العمل لا يسمح بالاستئذان اليوم',
            ])
            ->assertRedirect();

        $permReq->refresh();
        $this->assertSame('rejected', $permReq->status);
        $this->assertSame(EmployeeRequest::STAGE_COMPLETED, $permReq->current_stage);
    }

    public function test_specialist_requests_route_strictly_to_maintenance_purchasing_and_accounting(): void
    {
        $teacherUser = $this->createUserWithRole('معلم');
        Employee::create(['user_id' => $teacherUser->id]);

        $maintenanceUser = $this->createUserWithRole('مسؤول الصيانة');
        $purchasingUser  = $this->createUserWithRole('المشتريات');
        $accountingUser  = $this->createUserWithRole('الحسابات');
        $branchManager   = $this->createUserWithRole('مدير الفرع');
        $hrUser          = $this->createUserWithRole('شؤون الموظفين');

        $cases = [
            ['type' => 'maintenance', 'expected_stage' => EmployeeRequest::STAGE_MAINTENANCE, 'specialist' => $maintenanceUser],
            ['type' => 'supplies',    'expected_stage' => EmployeeRequest::STAGE_PURCHASING,  'specialist' => $purchasingUser],
            ['type' => 'loan',        'expected_stage' => EmployeeRequest::STAGE_ACCOUNTING,  'specialist' => $accountingUser],
            ['type' => 'certificate', 'expected_stage' => EmployeeRequest::STAGE_ACCOUNTING,  'specialist' => $accountingUser],
        ];

        foreach ($cases as $case) {
            $this->actingAs($teacherUser)
                ->post(route('hr.my-requests.store'), [
                    'type'               => $case['type'],
                    'employee_signature' => 'sig_employee',
                    'details'            => ['description' => 'طلب ' . $case['type']],
                ])
                ->assertRedirect();

            $req = EmployeeRequest::latest('id')->firstOrFail();
            $this->assertSame($case['expected_stage'], $req->current_stage);

            // Branch manager and HR cannot bypass specialist requests
            $this->actingAs($branchManager)
                ->post(route('hr.requests.review', $req), ['status' => 'approved'])
                ->assertForbidden();

            $this->actingAs($hrUser)
                ->post(route('hr.requests.review', $req), ['status' => 'approved'])
                ->assertForbidden();

            // Specialist approves in 1 stage
            $this->actingAs($case['specialist'])
                ->post(route('hr.requests.review', $req), [
                    'status'        => 'approved',
                    'manager_notes' => 'تم التنفيذ من المختص',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $req->refresh();
            $this->assertSame('approved', $req->status);
            $this->assertSame(EmployeeRequest::STAGE_COMPLETED, $req->current_stage);
        }
    }
}
