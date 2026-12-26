<?php

namespace Tests\Feature\Notifications;

use App\Models\Branch;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\Role;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\Notifications\CampaignDeliveryService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MultiDeviceFcmTokenTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $parentA;
    private User $parentB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['name' => 'فرع الأجهزة المتعددة', 'is_active' => true]);
        $this->parentA = $this->makeUser('ولي أمر');
        $this->parentB = $this->makeUser('ولي أمر');
    }

    private function makeUser(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        return User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'md_' . uniqid(),
            'email' => 'md_' . uniqid() . '@example.test',
            'phone' => '050000' . random_int(1000, 9999),
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_saving_multiple_devices_preserves_all_tokens_for_same_user(): void
    {
        Sanctum::actingAs($this->parentA);

        $this->postJson('/api/mobile/user/device-token', [
            'fcm_token' => 'device-token-android-1',
            'platform' => 'android',
            'device_name' => 'Pixel 8',
        ])->assertOk()->assertJsonPath('success', true);

        $this->postJson('/api/mobile/user/device-token', [
            'fcm_token' => 'device-token-ios-2',
            'platform' => 'ios',
            'device_name' => 'iPhone 15',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(2, UserDeviceToken::where('user_id', $this->parentA->id)->count());

        $fresh = $this->parentA->fresh();
        $this->assertSame('device-token-ios-2', $fresh->fcm_token);
        $this->assertEqualsCanonicalizing(
            ['device-token-android-1', 'device-token-ios-2'],
            $fresh->allFcmTokens()
        );
    }

    public function test_token_is_reassigned_when_another_user_logs_in_on_same_device(): void
    {
        Sanctum::actingAs($this->parentA);
        $this->postJson('/api/mobile/user/device-token', [
            'fcm_token' => 'shared-device-token',
            'platform' => 'android',
        ])->assertOk();

        Sanctum::actingAs($this->parentB);
        $this->postJson('/api/mobile/user/device-token', [
            'fcm_token' => 'shared-device-token',
            'platform' => 'android',
        ])->assertOk();

        $hash = UserDeviceToken::hashToken('shared-device-token');
        $rows = UserDeviceToken::where('token_hash', $hash)->get();

        $this->assertCount(1, $rows);
        $this->assertSame((int) $this->parentB->id, (int) $rows->first()->user_id);
        $this->assertSame(0, UserDeviceToken::where('user_id', $this->parentA->id)->count());
    }

    public function test_campaign_delivery_sends_firebase_when_tokens_exist_only_in_device_tokens_table(): void
    {
        UserDeviceToken::registerForUser((int) $this->parentA->id, 'only-in-table-token', ['platform' => 'android']);
        $this->parentA->forceFill(['fcm_token' => null])->save();

        $campaign = NotificationCampaign::create([
            'branch_id' => $this->branch->id,
            'created_by' => $this->parentB->id,
            'source' => NotificationCampaign::SOURCE_MANUAL,
            'title' => 'حملة تعدد أجهزة',
            'message' => 'اختبار الإرسال عبر جدول الأجهزة',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->parentA->id]],
            'channels' => ['firebase' => true],
            'status' => NotificationCampaign::STATUS_SENDING,
        ]);

        NotificationDelivery::create([
            'campaign_id' => $campaign->id,
            'user_id' => $this->parentA->id,
            'channel' => 'firebase',
            'status' => NotificationDelivery::STATUS_PENDING,
        ]);

        $mockService = $this->mock(NotificationService::class);
        $mockService->shouldReceive('sendFirebaseNotification')
            ->once()
            ->withArgs(fn (User $u) => (int) $u->id === (int) $this->parentA->id)
            ->andReturn(true);

        $result = app(CampaignDeliveryService::class)->processChannelBatch(
            $campaign->id,
            'firebase',
            [$this->parentA->id]
        );

        $this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 0], $result);
    }

    public function test_dead_token_pruning_removes_unregistered_token_and_keeps_sibling_devices(): void
    {
        UserDeviceToken::registerForUser((int) $this->parentA->id, 'alive-token-1', ['platform' => 'android']);
        UserDeviceToken::registerForUser((int) $this->parentA->id, 'dead-token-2', ['platform' => 'ios']);
        $this->parentA->forceFill(['fcm_token' => 'dead-token-2'])->save();

        $pruned = app(NotificationService::class)->handleFirebaseErrorResponse(
            'dead-token-2',
            404,
            json_encode([
                'error' => [
                    'code' => 404,
                    'status' => 'NOT_FOUND',
                    'message' => 'Requested entity was not found.',
                    'details' => [['errorCode' => 'UNREGISTERED']],
                ],
            ])
        );

        $this->assertTrue($pruned);
        $this->assertSame(
            ['alive-token-1'],
            $this->parentA->fresh()->allFcmTokens()
        );
        $this->assertNull($this->parentA->fresh()->fcm_token);
    }

    public function test_mobile_logout_removes_only_logged_out_device_token(): void
    {
        UserDeviceToken::registerForUser((int) $this->parentA->id, 'logout-device-1', ['platform' => 'android']);
        UserDeviceToken::registerForUser((int) $this->parentA->id, 'keep-device-2', ['platform' => 'ios']);
        $this->parentA->forceFill(['fcm_token' => 'logout-device-1'])->save();

        Sanctum::actingAs($this->parentA);
        $this->postJson('/api/mobile/logout', [
            'fcm_token' => 'logout-device-1',
        ])->assertOk()->assertJsonPath('success', true);

        $fresh = $this->parentA->fresh();
        $this->assertSame(['keep-device-2'], $fresh->allFcmTokens());
        $this->assertSame('keep-device-2', $fresh->fcm_token);
    }
}
