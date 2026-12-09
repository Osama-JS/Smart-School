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
        Schema::table('classroom_visits', function (Blueprint $table) {
            $table->foreignId('visiting_teacher_id')
                ->nullable()
                ->after('teacher_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->text('visiting_teacher_signature')
                ->nullable()
                ->after('teacher_signature');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('classroom_visits', function (Blueprint $table) {
            $table->dropForeign(['visiting_teacher_id']);
            $table->dropColumn(['visiting_teacher_id', 'visiting_teacher_signature']);
        });
    }
};
