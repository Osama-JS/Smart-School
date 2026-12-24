<?php

namespace Tests\Feature\Transport;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Role;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\TransportZone;
use App\Models\User;
use Database\Seeders\MasterPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransportZoneAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private AcademicYear $yearA;
    private User $supervisorA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);

        $this->branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);
        $this->yearA = AcademicYear::create([
            'branch_id' => $this->branchA->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'working_days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
            'is_active' => true,
        ]);

        $this->supervisorA = User::create([
            'branch_id' => $this->branchA->id,
            'role_id' => Role::where('name', 'مشرف نقل')->firstOrFail()->id,
            'name' => 'مشرف النقل',
            'username' => 'sup_' . uniqid(),
            'email' => 'sup_' . uniqid() . '@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_rejects_duplicate_code_and_one_way_fee_above_round_trip(): void
    {
        $this->actingAs($this->supervisorA);

        $this->post(route('transport.zones.store'), [
            'name' => 'الشمال',
            'code' => 'ZN-1',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->post(route('transport.zones.store'), [
            'name' => 'الجنوب',
            'code' => 'ZN-1',
            'round_trip_fee' => 1500,
            'one_way_fee' => 1800,
            'is_active' => true,
        ])->assertSessionHasErrors(['code', 'one_way_fee']);
    }

    public function test_deactivating_zone_with_active_routes_flashes_warning(): void
    {
        $zone = TransportZone::create([
            'branch_id' => $this->branchA->id,
            'name' => 'الشرق',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => true,
        ]);

        TransportRoute::create([
            'branch_id' => $this->branchA->id,
            'academic_year_id' => $this->yearA->id,
            'transport_zone_id' => $zone->id,
            'name' => 'مسار الشرق',
            'route_type' => TransportRoute::TYPE_BOTH,
            'is_active' => true,
        ]);

        $this->actingAs($this->supervisorA);

        $this->put(route('transport.zones.update', $zone->id), [
            'name' => 'الشرق',
            'round_trip_fee' => 2000,
            'one_way_fee' => 1200,
            'is_active' => false,
        ])->assertSessionHas('warning');
    }

    public function test_route_rejects_cross_branch_or_inactive_zone_and_vehicle(): void
    {
        $zoneB = TransportZone::create([
            'branch_id' => $this->branchB->id,
            'name' => 'منطقة ب',
            'round_trip_fee' => 1800,
            'one_way_fee' => 1000,
            'is_active' => true,
        ]);

        $inactiveVehA = TransportVehicle::create([
            'branch_id' => $this->branchA->id,
            'bus_number' => 'B-INACT',
            'plate_number' => 'P-INACT',
            'capacity' => 20,
            'status' => TransportVehicle::STATUS_INACTIVE,
        ]);

        $this->actingAs($this->supervisorA);

        $this->post(route('transport.routes.store'), [
            'name' => 'مسار خاطئ',
            'transport_zone_id' => $zoneB->id,
            'vehicle_id' => $inactiveVehA->id,
            'route_type' => TransportRoute::TYPE_BOTH,
        ])->assertSessionHasErrors(['transport_zone_id', 'vehicle_id']);
    }
}
