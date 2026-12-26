<?php

namespace Tests\Feature\Mobile;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileAuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, string $roleName, string $accessType = 'both', array $overrides = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => false, 'access_type' => $accessType]
        );
        if ($role->access_type !== $accessType) {
            $role->update(['access_type' => $accessType]);
        }

        return User::create(array_merge([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => 'Mobile User ' . uniqid(),
            'username' => 'muser_' . uniqid(),
            'email' => 'muser_' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ], $overrides));
    }

    public function test_login_by_email_and_username_returns_token_and_max_accounts_setting(): void
    {
        $branch = Branch::create(['name' => 'فرع الرياض', 'is_active' => true]);
        Setting::set('max_accounts_per_device', '7', 'integer');

        $user = $this->makeUser($branch, 'معلم', 'both', [
            'username' => 'teacher_ali',
            'email' => 'ali@example.com',
        ]);

        // Login by email
        $this->postJson('/api/mobile/login', [
            'login' => 'ali@example.com',
            'password' => 'Secret123!',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.max_accounts_per_device', 7)
            ->assertJsonStructure(['data' => ['token', 'user', 'max_accounts_per_device']]);

        // Login by username
        $this->postJson('/api/mobile/login', [
            'login' => 'teacher_ali',
            'password' => 'Secret123!',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.max_accounts_per_device', 7);
    }

    public function test_login_rejects_invalid_credentials_inactive_and_web_only_roles(): void
    {
        $branch = Branch::create(['name' => 'فرع الرياض', 'is_active' => true]);

        $activeUser = $this->makeUser($branch, 'معلم', 'both', ['username' => 'valid_u']);
        $inactiveUser = $this->makeUser($branch, 'معلم', 'both', ['username' => 'inactive_u', 'is_active' => false]);
        $webOnlyUser = $this->makeUser($branch, 'موظف مكتب', 'web', ['username' => 'web_only_u']);

        // Wrong password -> 401
        $this->postJson('/api/mobile/login', [
            'login' => $activeUser->username,
            'password' => 'WrongPass!',
        ])->assertStatus(401)->assertJsonPath('success', false);

        // Inactive user -> 401
        $this->postJson('/api/mobile/login', [
            'login' => $inactiveUser->username,
            'password' => 'Secret123!',
        ])->assertStatus(401)->assertJsonPath('success', false);

        // Web-only role -> 403
        $this->postJson('/api/mobile/login', [
            'login' => $webOnlyUser->username,
            'password' => 'Secret123!',
        ])->assertStatus(403)->assertJsonPath('success', false);
    }

    public function test_profile_change_password_and_logout_fcm_token_behavior(): void
    {
        $branch = Branch::create(['name' => 'فرع الرياض', 'is_active' => true]);
        Setting::set('max_accounts_per_device', '4', 'integer');

        $user = $this->makeUser($branch, 'معلم', 'both', [
            'visible_password' => 'temp123',
        ]);
        $user->forceFill(['fcm_token' => 'device_token_abc'])->save();

        Sanctum::actingAs($user);

        // Profile includes max_accounts_per_device
        $this->getJson('/api/mobile/profile')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.max_accounts_per_device', 4);

        // Change password rejects wrong current password
        $this->postJson('/api/mobile/change-password', [
            'current_password' => 'WrongCurrent!',
            'new_password' => 'NewStrongPass1!',
            'new_password_confirmation' => 'NewStrongPass1!',
        ])->assertStatus(422);

        // Change password succeeds and clears visible_password
        $this->postJson('/api/mobile/change-password', [
            'current_password' => 'Secret123!',
            'new_password' => 'NewStrongPass1!',
            'new_password_confirmation' => 'NewStrongPass1!',
        ])->assertOk()->assertJsonPath('success', true);

        $user->refresh();
        $this->assertTrue(Hash::check('NewStrongPass1!', $user->password));
        $this->assertNull($user->visible_password);

        // Logout with mismatched fcm_token preserves stored token
        $this->postJson('/api/mobile/logout', ['fcm_token' => 'other_device_token'])
            ->assertOk();
        $this->assertSame('device_token_abc', $user->fresh()->fcm_token);

        // Logout with matching fcm_token clears stored token
        $this->postJson('/api/mobile/logout', ['fcm_token' => 'device_token_abc'])
            ->assertOk();
        $this->assertNull($user->fresh()->fcm_token);
    }

    public function test_linked_accounts_and_switch_account_authorization(): void
    {
        $branchA = Branch::create(['name' => 'فرع أ', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'فرع ب', 'is_active' => true]);

        $primary = $this->makeUser($branchA, 'معلم', 'both', [
            'phone' => '0550000001',
        ]);
        $linkedActive = $this->makeUser($branchB, 'مشرف', 'both', [
            'phone' => '0550000001',
            'is_active' => true,
        ]);
        $linkedInactive = $this->makeUser($branchB, 'إداري', 'both', [
            'phone' => '0550000001',
            'is_active' => false,
        ]);
        $unrelated = $this->makeUser($branchB, 'معلم', 'both', [
            'phone' => '0599999999',
        ]);

        Sanctum::actingAs($primary);

        $this->getJson('/api/mobile/linked-accounts')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $linkedActive->id);

        // Switch to active linked account succeeds
        $this->postJson("/api/mobile/switch-account/{$linkedActive->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $linkedActive->id)
            ->assertJsonStructure(['data' => ['token', 'user']]);

        // Switch to inactive linked account rejected
        $this->postJson("/api/mobile/switch-account/{$linkedInactive->id}")
            ->assertStatus(403);

        // Switch to unrelated account rejected
        $this->postJson("/api/mobile/switch-account/{$unrelated->id}")
            ->assertStatus(403);
    }
}
