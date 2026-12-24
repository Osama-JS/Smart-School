<?php

namespace Tests\Feature\Transport;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Support\TransportPermissions;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\MobileAppPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransportPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_create_transport_module_and_all_permissions(): void
    {
        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(MobileAppPermissionsSeeder::class);

        $module = PermissionModule::where('key', TransportPermissions::MODULE)->first();
        $this->assertNotNull($module);
        $this->assertSame(TransportPermissions::MODULE_LABEL, $module->label);
        $this->assertTrue((bool) $module->is_system);

        $dbPerms = Permission::where('module', TransportPermissions::MODULE)
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        $expected = collect(TransportPermissions::names())->sort()->values()->all();

        $this->assertCount(10, $expected);
        $this->assertSame($expected, $dbPerms);
    }

    public function test_roles_receive_expected_transport_permissions(): void
    {
        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(MobileAppPermissionsSeeder::class);

        $rolePerms = fn (string $roleName): array => Role::where('name', $roleName)
            ->firstOrFail()
            ->permissions()
            ->where('module', TransportPermissions::MODULE)
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        $allSorted = collect(TransportPermissions::names())->sort()->values()->all();
        $managerSorted = collect(TransportPermissions::branchManagerDefaults())->sort()->values()->all();
        $supervisorSorted = collect(TransportPermissions::transportSupervisorDefaults())->sort()->values()->all();
        $driverSorted = collect(TransportPermissions::driverOrAttendantDefaults())->sort()->values()->all();
        $portalSorted = collect(TransportPermissions::portalDefaults())->sort()->values()->all();

        $this->assertSame($allSorted, $rolePerms('مدير النظام'));
        $this->assertSame($allSorted, $rolePerms('رئيس مجلس الإدارة'));
        $this->assertSame($managerSorted, $rolePerms('مدير الفرع'));
        $this->assertSame($supervisorSorted, $rolePerms('مشرف نقل'));
        $this->assertSame($driverSorted, $rolePerms('سائق'));
        $this->assertSame($driverSorted, $rolePerms('مشرف حافلة'));
        $this->assertSame($portalSorted, $rolePerms('طالب'));
        $this->assertSame($portalSorted, $rolePerms('ولي أمر'));
    }

    public function test_no_excluded_gps_or_maintenance_permissions_exist(): void
    {
        $excludedKeywords = ['GPS', 'تتبع', 'صيانة', 'وقود', 'حوادث', 'بلاغات'];
        foreach (TransportPermissions::names() as $name) {
            foreach ($excludedKeywords as $kw) {
                $this->assertStringNotContainsString(
                    $kw,
                    $name,
                    "Permission [{$name}] should not contain excluded keyword [{$kw}]."
                );
            }
        }
    }
}
