<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\ApiRequestLogger;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class BackupAndLogContinuityTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] */
    private array $createdFiles = [];

    /** @var string[] */
    private array $createdDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $file) {
            if (File::exists($file)) {
                File::delete($file);
            }
        }
        foreach ($this->createdDirs as $dir) {
            if (File::isDirectory($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    private function makeUserWithRole(string $roleName, string $password = 'Secret123!'): User
    {
        $branch = Branch::firstOrCreate(['name' => 'الفرع الرئيسي'], ['is_active' => true]);
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['is_system_role' => $roleName === 'مدير النظام', 'access_type' => 'both']
        );

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => "Test {$roleName}",
            'username' => 'usr_' . uniqid(),
            'email' => 'usr_' . uniqid() . '@example.com',
            'password' => Hash::make($password),
            'is_active' => true,
        ]);
    }

    public function test_backups_access_control_and_directory_traversal_protection(): void
    {
        $admin = $this->makeUserWithRole('مدير النظام');
        $teacher = $this->makeUserWithRole('معلم');

        $this->actingAs($admin)->get(route('admin.backups'))->assertOk();
        $this->actingAs($teacher)->get(route('admin.backups'))->assertForbidden();

        // Multi-dot filename download works for admin
        $dir = storage_path('app/backups');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        $testName = 'test_continuity_' . uniqid() . '.sql.gz.enc';
        $testPath = $dir . '/' . $testName;
        File::put($testPath, 'encrypted-bytes');
        $this->createdFiles[] = $testPath;

        $this->actingAs($admin)
            ->get(route('admin.backups.download', $testName))
            ->assertOk();

        // Unsupported extension / traversal blocked
        $this->actingAs($admin)
            ->get('/admin/backups/.env/download')
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete(route('admin.backups.destroy', 'nonexistent.txt'))
            ->assertNotFound();
    }

    public function test_destroy_all_requires_valid_admin_password(): void
    {
        $admin = $this->makeUserWithRole('مدير النظام', 'CorrectPass#1');

        $dir = storage_path('app/backups');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        $file = $dir . '/test_guard_' . uniqid() . '.sql.gz';
        File::put($file, 'dummy');
        $this->createdFiles[] = $file;

        // Missing password rejected
        $this->actingAs($admin)
            ->delete(route('admin.backups.destroy-all'), [])
            ->assertSessionHasErrors('password');
        $this->assertFileExists($file);

        // Wrong password rejected
        $this->actingAs($admin)
            ->delete(route('admin.backups.destroy-all'), ['password' => 'WrongPass'])
            ->assertSessionHasErrors('password');
        $this->assertFileExists($file);
    }

    public function test_compress_and_decompress_round_trip_integrity(): void
    {
        $service = app(DatabaseBackupService::class);
        $tempDir = storage_path('app/backups_test_' . uniqid());
        File::makeDirectory($tempDir, 0755, true);
        $this->createdDirs[] = $tempDir;

        $originalSql = "-- Smart School Test Dump\n" . str_repeat("INSERT INTO `test` VALUES (1, 'مدارس القيم');\n", 100);
        $src = $tempDir . '/dump.sql';
        $gz = $tempDir . '/dump.sql.gz';
        $out = $tempDir . '/restored.sql';

        File::put($src, $originalSql);

        $service->compressFile($src, $gz);
        $this->assertFileExists($gz);
        $this->assertLessThan(File::size($src), File::size($gz));

        $service->decompressFile($gz, $out);
        $this->assertSame($originalSql, File::get($out));
    }

    public function test_encrypt_decrypt_round_trip_and_tamper_detection(): void
    {
        $service = app(DatabaseBackupService::class);
        $tempDir = storage_path('app/backups_enc_test_' . uniqid());
        File::makeDirectory($tempDir, 0755, true);
        $this->createdDirs[] = $tempDir;

        $payload = "CREATE TABLE sample (id INT); -- مدارس القيم";
        $src = $tempDir . '/sample.sql';
        $enc = $tempDir . '/sample.sql.enc';
        $dec = $tempDir . '/sample_dec.sql';
        $tampered = $tempDir . '/sample_tampered.sql.enc';
        $key = 'unit-test-backup-secret-key-2026';

        File::put($src, $payload);
        $service->encryptFile($src, $enc, $key);
        $this->assertNotSame($payload, File::get($enc));

        $service->decryptFile($enc, $dec, $key);
        $this->assertSame($payload, File::get($dec));

        // Flip 1 byte in ciphertext and ensure HMAC rejects it
        $bytes = File::get($enc);
        $lastIdx = strlen($bytes) - 1;
        $bytes[$lastIdx] = chr(ord($bytes[$lastIdx]) ^ 0xFF);
        File::put($tampered, $bytes);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('فشل التحقق من سلامة النسخة الاحتياطية المشفرة');
        $service->decryptFile($tampered, $tempDir . '/should_fail.sql', $key);
    }

    public function test_prune_old_backups_respects_min_keep(): void
    {
        $service = app(DatabaseBackupService::class);
        $relativeDir = 'backups_prune_test_' . uniqid();
        $absDir = storage_path('app/' . $relativeDir);
        File::makeDirectory($absDir, 0755, true);
        $this->createdDirs[] = $absDir;

        // Create 5 old backups (30..34 days old)
        $files = [];
        for ($i = 0; $i < 5; $i++) {
            $name = "auto_old_{$i}.sql.gz";
            $path = $absDir . '/' . $name;
            File::put($path, str_repeat('x', 100));
            touch($path, now()->subDays(30 + $i)->getTimestamp());
            $files[] = $name;
        }

        // With retention=14 and minKeep=3, only the 2 oldest should be deleted
        $result = $service->pruneOldBackups(14, 3, $relativeDir);

        $this->assertCount(2, $result['deleted']);
        $this->assertSame(3, $result['kept']);
        $this->assertSame(200, $result['freed_bytes']);
        $this->assertFileExists($absDir . '/auto_old_0.sql.gz');
        $this->assertFileExists($absDir . '/auto_old_1.sql.gz');
        $this->assertFileExists($absDir . '/auto_old_2.sql.gz');
        $this->assertFileDoesNotExist($absDir . '/auto_old_3.sql.gz');
        $this->assertFileDoesNotExist($absDir . '/auto_old_4.sql.gz');
    }

    public function test_logs_prune_deletes_old_rows_and_archives_activity_logs(): void
    {
        $admin = $this->makeUserWithRole('مدير النظام');

        Setting::set('log_retention_activity_days', '30', 'integer');
        Setting::set('log_retention_login_days', '30', 'integer');
        Setting::set('log_retention_sync_days', '30', 'integer');
        Setting::set('log_retention_slow_query_days', '30', 'integer');
        Setting::set('log_archive_before_prune', '1', 'boolean');

        $oldDate = now()->subDays(60);
        $freshDate = now()->subDays(5);

        $oldActivityId = DB::table('activity_logs')->insertGetId([
            'user_id' => $admin->id,
            'branch_id' => $admin->branch_id,
            'action' => 'إنشاء',
            'table_name' => 'students',
            'old_values' => null,
            'new_values' => json_encode(['name' => 'طالب قديم']),
            'created_at' => $oldDate,
            'updated_at' => $oldDate,
        ]);
        $freshActivityId = DB::table('activity_logs')->insertGetId([
            'user_id' => $admin->id,
            'branch_id' => $admin->branch_id,
            'action' => 'تحديث',
            'table_name' => 'students',
            'old_values' => null,
            'new_values' => json_encode(['name' => 'طالب حديث']),
            'created_at' => $freshDate,
            'updated_at' => $freshDate,
        ]);

        $oldLoginId = DB::table('user_login_logs')->insertGetId([
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'device_type' => 'desktop',
            'os_name' => 'Windows',
            'created_at' => $oldDate,
        ]);
        $freshLoginId = DB::table('user_login_logs')->insertGetId([
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'device_type' => 'desktop',
            'os_name' => 'Windows',
            'created_at' => $freshDate,
        ]);

        $oldSyncId = DB::table('sync_logs')->insertGetId([
            'sync_type' => 'pull',
            'status' => 'success',
            'created_at' => $oldDate,
            'updated_at' => $oldDate,
        ]);
        $freshSyncId = DB::table('sync_logs')->insertGetId([
            'sync_type' => 'pull',
            'status' => 'success',
            'created_at' => $freshDate,
            'updated_at' => $freshDate,
        ]);

        $oldSlowId = DB::table('slow_queries')->insertGetId([
            'sql_query' => 'SELECT 1',
            'bindings' => '[]',
            'execution_time_ms' => 700,
            'path' => '/test',
            'created_at' => $oldDate,
            'updated_at' => $oldDate,
        ]);
        $freshSlowId = DB::table('slow_queries')->insertGetId([
            'sql_query' => 'SELECT 2',
            'bindings' => '[]',
            'execution_time_ms' => 800,
            'path' => '/test',
            'created_at' => $freshDate,
            'updated_at' => $freshDate,
        ]);

        $this->artisan('logs:prune')->assertExitCode(0);

        $this->assertDatabaseMissing('activity_logs', ['id' => $oldActivityId]);
        $this->assertDatabaseHas('activity_logs', ['id' => $freshActivityId]);
        $this->assertDatabaseMissing('user_login_logs', ['id' => $oldLoginId]);
        $this->assertDatabaseHas('user_login_logs', ['id' => $freshLoginId]);
        $this->assertDatabaseMissing('sync_logs', ['id' => $oldSyncId]);
        $this->assertDatabaseHas('sync_logs', ['id' => $freshSyncId]);
        $this->assertDatabaseMissing('slow_queries', ['id' => $oldSlowId]);
        $this->assertDatabaseHas('slow_queries', ['id' => $freshSlowId]);

        $summary = json_decode((string) Setting::get('log_last_pruned_summary'), true);
        $this->assertNotEmpty($summary['archive_file']);
        $archivePath = storage_path('app/archives/logs/' . $summary['archive_file']);
        $this->createdFiles[] = $archivePath;
        $this->assertFileExists($archivePath);

        $gzContent = implode('', gzfile($archivePath));
        $this->assertStringContainsString('طالب قديم', $gzContent);
    }

    public function test_api_request_logger_does_not_log_sensitive_fields_or_auth_header_value(): void
    {
        $captured = [];
        Log::shouldReceive('info')
            ->twice()
            ->andReturnUsing(function ($message, $context = []) use (&$captured) {
                $captured[] = ['message' => $message, 'context' => $context];
            });

        $request = Request::create('/api/mobile/login', 'POST', [
            'login' => 'ahmed',
            'password' => 'SuperSecretPassword!',
            'new_password' => 'AnotherSecret!',
            'token' => 'secret-token-value',
            'fcm_token' => 'secret-fcm-value',
        ]);
        $request->headers->set('Authorization', 'Bearer MY_TOP_SECRET_BEARER_TOKEN');

        $middleware = new ApiRequestLogger();
        $middleware->handle($request, fn () => response()->json(['ok' => true]));

        $incomingContext = $captured[0]['context'];
        $serialized = json_encode($incomingContext, JSON_UNESCAPED_UNICODE);

        $this->assertTrue($incomingContext['has_auth_header']);
        $this->assertArrayNotHasKey('auth_header_preview', $incomingContext);
        $this->assertStringNotContainsString('SuperSecretPassword!', $serialized);
        $this->assertStringNotContainsString('AnotherSecret!', $serialized);
        $this->assertStringNotContainsString('secret-token-value', $serialized);
        $this->assertStringNotContainsString('secret-fcm-value', $serialized);
        $this->assertStringNotContainsString('MY_TOP_SECRET_BEARER_TOKEN', $serialized);
        $this->assertStringContainsString('ahmed', $serialized);
    }

    public function test_activity_log_controller_restricts_non_admin_roles(): void
    {
        $admin = $this->makeUserWithRole('مدير النظام');
        $student = $this->makeUserWithRole('طالب');
        $teacher = $this->makeUserWithRole('معلم');

        $this->actingAs($admin)->get(route('admin.activity-logs.index'))->assertOk();
        $this->actingAs($student)->get(route('admin.activity-logs.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('admin.activity-logs.index'))->assertForbidden();
    }
}
