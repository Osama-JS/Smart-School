<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('exam_halls')) {
            Schema::create('exam_halls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
                $table->string('name');
                $table->string('code', 40)->nullable();
                $table->string('building', 100)->nullable();
                $table->string('floor', 50)->nullable();
                $table->unsignedInteger('capacity')->default(30);
                $table->unsignedInteger('effective_capacity')->default(30);
                $table->string('gender_scope', 20)->default('all'); // all | male | female
                $table->boolean('allow_mixed_grades')->default(true);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('exam_schedules', 'exam_kind')) {
            Schema::table('exam_schedules', function (Blueprint $table) {
                $table->string('exam_kind', 30)->nullable()->after('title'); // monthly | midterm | semester_final
                $table->string('seat_mode', 30)->default('per_schedule')->after('exam_kind'); // reuse_semester | per_schedule
                $table->json('card_theme')->nullable()->after('seat_mode');
            });
        }

        if (!Schema::hasTable('exam_schedule_item_halls')) {
            Schema::create('exam_schedule_item_halls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_item_id')->constrained('exam_schedule_items')->cascadeOnDelete();
                $table->foreignId('hall_id')->constrained('exam_halls')->cascadeOnDelete();
                $table->unsignedInteger('allocated_seats')->nullable();
                $table->timestamps();

                $table->unique(['schedule_item_id', 'hall_id'], 'item_hall_unique');
            });
        }

        if (!Schema::hasTable('exam_hall_proctors')) {
            Schema::create('exam_hall_proctors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_id')->constrained('exam_schedules')->cascadeOnDelete();
                $table->foreignId('hall_id')->constrained('exam_halls')->cascadeOnDelete();
                $table->date('exam_date');
                $table->time('start_time')->nullable();
                $table->time('end_time')->nullable();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['schedule_id', 'hall_id', 'exam_date', 'start_time', 'user_id'], 'hall_session_proctor_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_hall_proctors');
        Schema::dropIfExists('exam_schedule_item_halls');
        if (Schema::hasColumn('exam_schedules', 'exam_kind')) {
            Schema::table('exam_schedules', function (Blueprint $table) {
                $table->dropColumn(['exam_kind', 'seat_mode', 'card_theme']);
            });
        }
        Schema::dropIfExists('exam_halls');
    }
};
