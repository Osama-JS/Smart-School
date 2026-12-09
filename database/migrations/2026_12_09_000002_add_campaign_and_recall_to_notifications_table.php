<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('campaign_id')->nullable()->after('branch_id')->index();
            $table->foreign('campaign_id')->references('id')->on('notification_campaigns')->nullOnDelete();
            $table->timestamp('recalled_at')->nullable()->after('is_read')->index();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign(['campaign_id']);
            $table->dropIndex(['campaign_id']);
            $table->dropIndex(['recalled_at']);
            $table->dropColumn(['campaign_id', 'recalled_at']);
        });
    }
};
