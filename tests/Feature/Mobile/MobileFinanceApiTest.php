<?php

namespace Tests\Feature\Mobile;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileFinanceApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, string $roleName, array $permissions = []): User
    {
        $role = Role::create([
            'name' => $roleName . '_' . uniqid(),
            'is_system_role' => false,
            'access_type' => 'both',
        ]);
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'finance']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => $roleName,
            'username' => 'mf_' . uniqid(),
            'email' => 'mf_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_student_finance_requires_dedicated_permission(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);

        $userNoPerm = $this->makeUser($branch, 'طالب بدون صلاحية');
        Student::create(['user_id' => $userNoPerm->id]);

        Sanctum::actingAs($userNoPerm);
        $this->getJson('/api/mobile/features/student/finance')->assertForbidden();

        $userWithPerm = $this->makeUser($branch, 'طالب بصلاحية', ['عرض المالية والأقساط للطالب']);
        Student::create(['user_id' => $userWithPerm->id]);

        Sanctum::actingAs($userWithPerm);
        $this->getJson('/api/mobile/features/student/finance')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_parent_finance_permissions_isolation_and_bank_transfer_submission(): void
    {
        Storage::fake('public');

        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);

        $ownStuUser = $this->makeUser($branch, 'ابن');
        $ownChild = Student::create(['user_id' => $ownStuUser->id]);

        $otherStuUser = $this->makeUser($branch, 'طالب آخر');
        $otherChild = Student::create(['user_id' => $otherStuUser->id]);

        // Parent without permission denied
        $parentNoPerm = $this->makeUser($branch, 'ولي أمر بدون صلاحية');
        $parentNoPerm->children()->attach($ownChild->id);

        Sanctum::actingAs($parentNoPerm);
        $this->getJson('/api/mobile/features/parent/finance/summary')->assertForbidden();
        $this->getJson("/api/mobile/features/parent/children/{$ownChild->id}/finance")->assertForbidden();
        $this->postJson("/api/mobile/features/parent/children/{$ownChild->id}/finance/bank-transfer", [
            'amount' => 500,
            'bank_name' => 'الراجحي',
            'receipt_image' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertForbidden();

        // Parent with permission allowed for own child only
        $parent = $this->makeUser($branch, 'ولي أمر بصلاحية', ['عرض المالية والأقساط للأبناء']);
        $parent->children()->attach($ownChild->id);

        Sanctum::actingAs($parent);

        $this->getJson('/api/mobile/features/parent/finance/summary')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->getJson("/api/mobile/features/parent/children/{$ownChild->id}/finance")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        // Another parent's child blocked
        $this->getJson("/api/mobile/features/parent/children/{$otherChild->id}/finance")->assertForbidden();
        $this->postJson("/api/mobile/features/parent/children/{$otherChild->id}/finance/bank-transfer", [
            'amount' => 500,
            'bank_name' => 'الراجحي',
            'receipt_image' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertForbidden();

        // Valid bank transfer upload returns 201
        $this->postJson("/api/mobile/features/parent/children/{$ownChild->id}/finance/bank-transfer", [
            'amount' => 1200,
            'bank_name' => 'الأهلي',
            'reference_no' => 'REF-2026-001',
            'receipt_image' => UploadedFile::fake()->image('receipt.jpg'),
            'notes' => 'سداد قسط الفصل الأول',
        ])
            ->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('bank_transfer_submissions', [
            'student_id' => $ownChild->id,
            'bank_name' => 'الأهلي',
            'reference_no' => 'REF-2026-001',
        ]);
    }
}
