<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('student_achievement_types', function (Blueprint $table) {
            $table->string('suggested_reward')->nullable()->after('default_points');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_achievement_types', function (Blueprint $table) {
            $table->dropColumn('suggested_reward');
        });
    }
};
