<?php

namespace Tests\Feature\Notifications;

use App\Jobs\Notifications\SendChannelBatchJob;
use App\Models\Branch;
use App\Models\Notification;
use App\Models\NotificationAuditLog;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\CampaignDeliveryService;
use App\Services\NotificationService;
use Database\Seeders\MasterPermissionsSeeder;
use Database\Seeders\NotificationGovernanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignDeliveryAndBatchJobTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $manager;
    private User $recipientA;
    private User $recipientB;
    private User $recipientNoToken;
    private User $recipientInactive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterPermissionsSeeder::class);
        $this->seed(NotificationGovernanceSeeder::class);

        $this->branch = Branch::create(['name' => 'فرع الاختبار', 'is_active' => true]);

        $this->manager = $this->makeUser('مدير الفرع');
        $this->recipientA = $this->makeUser('ولي أمر', true, 'token-a', 'a@example.com', '0501111111');
        $this->recipientB = $this->makeUser('ولي أمر', true, 'token-b', 'b@example.com', '0502222222');
        $this->recipientNoToken = $this->makeUser('ولي أمر', true, null, null, null);
        $this->recipientInactive = $this->makeUser('ولي أمر', false, 'token-inactive', 'inactive@example.com', '0504444444');
    }

    private function makeUser(
        string $roleName,
        bool $isActive = true,
        ?string $fcmToken = null,
        ?string $email = null,
        ?string $phone = null
    ): User {
        $role = Role::where('name', $roleName)->firstOrFail();

        $user = User::create([
            'branch_id' => $this->branch->id,
            'role_id' => $role->id,
            'name' => $roleName . ' ' . uniqid(),
            'username' => 'u_' . uniqid(),
            'email' => $email,
            'phone' => $phone ?? ('050000' . random_int(1000, 9999)),
            'password' => Hash::make('password'),
            'is_active' => $isActive,
        ]);

        if ($fcmToken !== null) {
            $user->forceFill(['fcm_token' => $fcmToken])->save();
        }

        return $user;
    }

    private function makeCampaign(array $overrides = []): NotificationCampaign
    {
        return NotificationCampaign::create(array_merge([
            'branch_id' => $this->branch->id,
            'created_by' => $this->manager->id,
            'source' => NotificationCampaign::SOURCE_MANUAL,
            'title' => 'إشعار حملة اختبارية',
            'message' => 'نص تجريبي لاختبار خدمة التسليم والدفعات.',
            'type' => 'general',
            'target_type' => 'users',
            'target_payload' => ['user_ids' => [$this->recipientA->id, $this->recipientB->id]],
            'channels' => ['in_app' => true],
            'status' => NotificationCampaign::STATUS_APPROVED,
        ], $overrides));
    }

    public function test_prepare_and_dispatch_publishes_in_app_and_queues_external_channel_batches(): void
    {
        Queue::fake();

        $campaign = $this->makeCampaign([
            'channels' => [
                'in_app' => true,
                'firebase' => true,
                'email' => true,
                'whatsapp' => true,
            ],
        ]);

        app(CampaignDeliveryService::class)->prepareAndDispatch($campaign);

        $campaign->refresh();
        $this->assertSame(NotificationCampaign::STATUS_SENDING, $campaign->status);
        $this->assertSame(2, $campaign->estimated_recipients);

        $this->assertTrue(
            $campaign->auditLogs()->where('action', NotificationAuditLog::ACTION_DISPATCHED)->exists()
        );

        $this->assertSame(1, Notification::where('campaign_id', $campaign->id)->count());

        $this->assertSame(
            2,
            NotificationDelivery::where('campaign_id', $campaign->id)
                ->where('channel', 'in_app')
                ->where('status', NotificationDelivery::STATUS_SENT)
                ->count()
        );

        foreach (['firebase', 'email', 'whatsapp'] as $channel) {
            $this->assertSame(
                2,
                NotificationDelivery::where('campaign_id', $campaign->id)
                    ->where('channel', $channel)
                    ->where('status', NotificationDelivery::STATUS_PENDING)
                    ->count()
            );

            Queue::assertPushed(
                SendChannelBatchJob::class,
                fn (SendChannelBatchJob $job) => $job->campaignId === (int) $campaign->id
                    && $job->channel === $channel
                    && count($job->userIds) === 2
            );
        }
    }

    public function test_prepare_and_dispatch_in_app_only_finalizes_immediately_as_sent(): void
    {
        Queue::fake();

        $campaign = $this->makeCampaign([
            'channels' => ['in_app' => true],
        ]);

        app(CampaignDeliveryService::class)->prepareAndDispatch($campaign);

        $campaign->refresh();
        $this->assertSame(NotificationCampaign::STATUS_SENT, $campaign->status);
        $this->assertNotNull($campaign->sent_at);

        $this->assertTrue(
            $campaign->auditLogs()
                ->where('action', NotificationAuditLog::ACTION_SENT)
                ->where('to_status', NotificationCampaign::STATUS_SENT)
                ->exists()
        );

        Queue::assertNothingPushed();
    }

    public function test_process_channel_batch_handles_sent_failed_and_skipped_and_marks_partially_failed(): void
    {
        $campaign = $this->makeCampaign([
            'status' => NotificationCampaign::STATUS_SENDING,
            'channels' => ['firebase' => true],
            'target_payload' => [
                'user_ids' => [
                    $this->recipientA->id,
                    $this->recipientB->id,
                    $this->recipientNoToken->id,
                    $this->recipientInactive->id,
                ],
            ],
        ]);

        $userIds = [
            $this->recipientA->id,
            $this->recipientB->id,
            $this->recipientNoToken->id,
            $this->recipientInactive->id,
        ];

        foreach ($userIds as $uid) {
            NotificationDelivery::create([
                'campaign_id' => $campaign->id,
                'user_id' => $uid,
                'channel' => 'firebase',
                'status' => NotificationDelivery::STATUS_PENDING,
                'attempts' => 0,
            ]);
        }

        $mockService = $this->mock(NotificationService::class);
        $mockService->shouldReceive('sendFirebaseNotification')
            ->once()
            ->withArgs(fn (User $u) => (int) $u->id === (int) $this->recipientA->id)
            ->andReturn(true);
        $mockService->shouldReceive('sendFirebaseNotification')
            ->once()
            ->withArgs(fn (User $u) => (int) $u->id === (int) $this->recipientB->id)
            ->andReturn(false);

        $job = new SendChannelBatchJob($campaign->id, 'firebase', $userIds);
        $job->handle(app(CampaignDeliveryService::class));

        $campaign->refresh();
        $this->assertSame(NotificationCampaign::STATUS_PARTIALLY_FAILED, $campaign->status);

        $deliveries = NotificationDelivery::where('campaign_id', $campaign->id)
            ->where('channel', 'firebase')
            ->get()
            ->keyBy('user_id');

        $this->assertSame(NotificationDelivery::STATUS_SENT, $deliveries[$this->recipientA->id]->status);
        $this->assertSame(1, $deliveries[$this->recipientA->id]->attempts);
        $this->assertNotNull($deliveries[$this->recipientA->id]->sent_at);

        $this->assertSame(NotificationDelivery::STATUS_FAILED, $deliveries[$this->recipientB->id]->status);
        $this->assertSame(1, $deliveries[$this->recipientB->id]->attempts);
        $this->assertNotEmpty($deliveries[$this->recipientB->id]->error);

        $this->assertSame(NotificationDelivery::STATUS_SKIPPED, $deliveries[$this->recipientNoToken->id]->status);
        $this->assertSame(1, $deliveries[$this->recipientNoToken->id]->attempts);
        $this->assertStringContainsString('FCM', (string) $deliveries[$this->recipientNoToken->id]->error);

        $this->assertSame(NotificationDelivery::STATUS_SKIPPED, $deliveries[$this->recipientInactive->id]->status);
        $this->assertStringContainsString('غير نشط', (string) $deliveries[$this->recipientInactive->id]->error);
    }

    public function test_process_channel_batch_skips_recalled_or_cancelled_campaigns(): void
    {
        $mockService = $this->mock(NotificationService::class);
        $mockService->shouldNotReceive('sendEmailNotification');

        foreach ([NotificationCampaign::STATUS_RECALLED, NotificationCampaign::STATUS_CANCELLED] as $terminalStatus) {
            $campaign = $this->makeCampaign([
                'status' => $terminalStatus,
                'channels' => ['email' => true],
            ]);

            NotificationDelivery::create([
                'campaign_id' => $campaign->id,
                'user_id' => $this->recipientA->id,
                'channel' => 'email',
                'status' => NotificationDelivery::STATUS_PENDING,
                'attempts' => 0,
            ]);

            $result = app(CampaignDeliveryService::class)->processChannelBatch(
                $campaign->id,
                'email',
                [$this->recipientA->id]
            );

            $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 1], $result);

            $delivery = NotificationDelivery::where('campaign_id', $campaign->id)
                ->where('user_id', $this->recipientA->id)
                ->where('channel', 'email')
                ->firstOrFail();

            $this->assertSame(NotificationDelivery::STATUS_SKIPPED, $delivery->status);
            $this->assertStringContainsString('إلغاء أو سحب', (string) $delivery->error);
        }
    }

    public function test_send_channel_batch_job_failed_hook_marks_pending_deliveries_failed_and_finalizes(): void
    {
        $campaign = $this->makeCampaign([
            'status' => NotificationCampaign::STATUS_SENDING,
            'channels' => ['email' => true],
        ]);

        NotificationDelivery::create([
            'campaign_id' => $campaign->id,
            'user_id' => $this->recipientA->id,
            'channel' => 'email',
            'status' => NotificationDelivery::STATUS_PENDING,
            'attempts' => 0,
        ]);

        $job = new SendChannelBatchJob($campaign->id, 'email', [$this->recipientA->id]);
        $job->failed(new \RuntimeException('SMTP timeout'));

        $delivery = NotificationDelivery::where('campaign_id', $campaign->id)
            ->where('user_id', $this->recipientA->id)
            ->where('channel', 'email')
            ->firstOrFail();

        $this->assertSame(NotificationDelivery::STATUS_FAILED, $delivery->status);
        $this->assertSame('SMTP timeout', $delivery->error);
        $this->assertSame(NotificationCampaign::STATUS_PARTIALLY_FAILED, $campaign->fresh()->status);
    }

    public function test_prepare_and_dispatch_ignores_non_approved_non_scheduled_campaigns(): void
    {
        Queue::fake();

        foreach ([NotificationCampaign::STATUS_DRAFT, NotificationCampaign::STATUS_PENDING_APPROVAL] as $status) {
            $campaign = $this->makeCampaign([
                'status' => $status,
                'channels' => ['in_app' => true, 'firebase' => true],
            ]);

            app(CampaignDeliveryService::class)->prepareAndDispatch($campaign);

            $this->assertSame($status, $campaign->fresh()->status);
            $this->assertSame(0, NotificationDelivery::where('campaign_id', $campaign->id)->count());
            $this->assertSame(0, Notification::where('campaign_id', $campaign->id)->count());
        }

        Queue::assertNothingPushed();
    }
}
