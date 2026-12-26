<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_device_tokens')) {
            Schema::create('user_device_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token', 512);
                $table->char('token_hash', 64)->unique();
                $table->string('platform', 20)->nullable();
                $table->string('device_id', 191)->nullable();
                $table->string('device_name', 191)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'last_used_at']);
            });
        }

        // Backfill existing users.fcm_token values into user_device_tokens
        if (Schema::hasColumn('users', 'fcm_token')) {
            DB::table('users')
                ->select('id', 'fcm_token', 'fcm_token_updated_at')
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '!=', '')
                ->orderBy('id')
                ->chunk(200, function ($users) {
                    $now = now();
                    $rows = [];
                    foreach ($users as $user) {
                        $token = trim((string) $user->fcm_token);
                        if ($token === '' || strlen($token) > 512) {
                            continue;
                        }
                        $rows[] = [
                            'user_id' => $user->id,
                            'token' => $token,
                            'token_hash' => hash('sha256', $token),
                            'platform' => null,
                            'device_id' => null,
                            'device_name' => null,
                            'last_used_at' => $user->fcm_token_updated_at ?? $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if (!empty($rows)) {
                        DB::table('user_device_tokens')->insertOrIgnore($rows);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_device_tokens');
    }
};
