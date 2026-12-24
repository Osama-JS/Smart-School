<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentTransportSubscription;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\User;
use App\Services\Transport\TransportSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TransportSubscriptionAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private User $actor;
    private TransportRoute $morningRoute;
    private TransportRoute $inactiveRoute;
    private TransportRoute $bothRoute;
    private TransportStop $morningStop;
    private TransportStop $bothStop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);
        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id, 'name' => '2026-2027',
            'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'], 'is_active' => true,
        ]);

        $this->actor = $this->makeUser('مشرف نقل', $this->branchA);
        $this->morningRoute = TransportRoute::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'name' => 'مسار صباحي', 'route_type' => TransportRoute::TYPE_MORNING, 'is_active' => true,
        ]);
        $this->bothRoute = TransportRoute::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'name' => 'مسار مزدوج', 'route_type' => TransportRoute::TYPE_BOTH, 'is_active' => true,
        ]);
        $this->inactiveRoute = TransportRoute::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'name' => 'مسار متوقف', 'route_type' => TransportRoute::TYPE_BOTH, 'is_active' => false,
        ]);
        $this->morningStop = TransportStop::create(['route_id' => $this->morningRoute->id, 'name' => 'محطة ص1', 'sort_order' => 1, 'is_active' => true]);
        $this->bothStop = TransportStop::create(['route_id' => $this->bothRoute->id, 'name' => 'محطة م1', 'sort_order' => 1, 'is_active' => true]);
    }

    private function makeUser(string $roleName, Branch $branch): User
    {
        return User::create([
            'branch_id' => $branch->id,
            'role_id' => Role::firstOrCreate(['name' => $roleName])->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => 'u_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    private function makeStudent(Branch $branch): Student
    {
        return Student::create(['user_id' => $this->makeUser('طالب', $branch)->id, 'transport_subscription' => false]);
    }

    public function test_enforces_branch_route_stop_direction_and_seat_rules(): void
    {
        $svc = app(TransportSubscriptionService::class);
        $stuA1 = $this->makeStudent($this->branchA);
        $stuA2 = $this->makeStudent($this->branchA);
        $stuB = $this->makeStudent($this->branchB);

        // Cross-branch student rejected
        try {
            $svc->createSubscription(['student_id' => $stuB->id, 'route_id' => $this->bothRoute->id], $this->actor->id);
            $this->fail('Expected ValidationException for cross-branch student.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('student_id', $e->errors());
        }

        // Inactive route rejected
        try {
            $svc->createSubscription(['student_id' => $stuA1->id, 'route_id' => $this->inactiveRoute->id], $this->actor->id);
            $this->fail('Expected ValidationException for inactive route.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('route_id', $e->errors());
        }

        // Stop from wrong route rejected
        try {
            $svc->createSubscription([
                'student_id' => $stuA1->id, 'route_id' => $this->morningRoute->id,
                'pickup_stop_id' => $this->bothStop->id, 'direction' => 'pickup_only',
            ], $this->actor->id);
            $this->fail('Expected ValidationException for wrong stop.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pickup_stop_id', $e->errors());
        }

        // Direction mismatch rejected
        try {
            $svc->createSubscription([
                'student_id' => $stuA1->id, 'route_id' => $this->morningRoute->id,
                'direction' => 'dropoff_only',
            ], $this->actor->id);
            $this->fail('Expected ValidationException for direction mismatch.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('direction', $e->errors());
        }

        // Valid morning pickup_only with seat 7
        $sub = $svc->createSubscription([
            'student_id' => $stuA1->id, 'route_id' => $this->morningRoute->id,
            'pickup_stop_id' => $this->morningStop->id, 'direction' => 'pickup_only', 'seat_number' => '7',
        ], $this->actor->id);
        $this->assertSame('active', $sub->status);

        // Duplicate seat on same route rejected
        try {
            $svc->createSubscription([
                'student_id' => $stuA2->id, 'route_id' => $this->morningRoute->id,
                'direction' => 'pickup_only', 'seat_number' => '7',
            ], $this->actor->id);
            $this->fail('Expected ValidationException for duplicate seat.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('seat_number', $e->errors());
        }

        // Suspend -> reactivate -> cancel -> guard against re-suspending/cancelling
        $svc->suspendSubscription($sub, 'إجازة');
        $this->assertFalse((bool) $stuA1->fresh()->transport_subscription);

        $svc->reactivateSubscription($sub->fresh());
        $this->assertTrue((bool) $stuA1->fresh()->transport_subscription);

        $svc->cancelSubscription($sub->fresh(), $this->actor->id, 'إنهاء');
        $this->assertSame(StudentTransportSubscription::STATUS_CANCELLED, $sub->fresh()->status);

        try {
            $svc->suspendSubscription($sub->fresh(), 'محاولة ثانية');
            $this->fail('Expected ValidationException suspending cancelled subscription.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_bulk_assign_enforces_capacity_auto_seats_and_duplicates(): void
    {
        $svc = app(TransportSubscriptionService::class);
        $bus = \App\Models\TransportVehicle::create([
            'branch_id' => $this->branchA->id, 'bus_number' => 'BK-1', 'plate_number' => 'PBK-1',
            'capacity' => 3, 'status' => 'active',
        ]);
        $route = TransportRoute::create([
            'branch_id' => $this->branchA->id, 'academic_year_id' => $this->yearA->id,
            'name' => 'مسار جماعي', 'route_type' => TransportRoute::TYPE_BOTH,
            'vehicle_id' => $bus->id, 'is_active' => true,
        ]);

        $s1 = $this->makeStudent($this->branchA);
        $s2 = $this->makeStudent($this->branchA);
        $s3 = $this->makeStudent($this->branchA);
        $s4 = $this->makeStudent($this->branchA);

        // Pre-occupy seat 1
        $svc->createSubscription([
            'student_id' => $s1->id, 'route_id' => $route->id, 'direction' => 'round_trip', 'seat_number' => '1',
        ], $this->actor->id);

        // Over-capacity (3 > 2 remaining) must fail atomically
        try {
            $svc->bulkCreateSubscriptions([
                'student_ids' => [$s2->id, $s3->id, $s4->id],
                'route_id' => $route->id, 'direction' => 'round_trip', 'auto_assign_seats' => true,
            ], $this->actor->id);
            $this->fail('Expected ValidationException for over capacity.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('student_ids', $e->errors());
        }
        $this->assertSame(1, StudentTransportSubscription::where('route_id', $route->id)->count());

        // Valid bulk assign for 2 students skips seat 1 -> assigns seats 2 and 3
        $res = $svc->bulkCreateSubscriptions([
            'student_ids' => [$s2->id, $s3->id],
            'route_id' => $route->id, 'direction' => 'round_trip', 'auto_assign_seats' => true,
        ], $this->actor->id);
        $this->assertSame(2, $res['created_count']);
        $seats = StudentTransportSubscription::whereIn('id', $res['subscription_ids'])->orderBy('id')->pluck('seat_number')->all();
        $this->assertSame(['2', '3'], $seats);
        $this->assertTrue((bool) $s2->fresh()->transport_subscription);
        $this->assertTrue((bool) $s3->fresh()->transport_subscription);
    }
}
