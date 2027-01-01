<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('semester_seat_numbers')) {
            Schema::create('semester_seat_numbers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('semester_id')->constrained('semesters')->cascadeOnDelete();
                $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
                $table->foreignId('hall_id')->nullable()->constrained('exam_halls')->nullOnDelete();
                $table->string('seat_number', 40);
                $table->unsignedInteger('seat_order')->default(0);
                $table->timestamps();

                $table->unique(['semester_id', 'enrollment_id'], 'sem_seat_enrollment_unique');
                $table->unique(['semester_id', 'branch_id', 'seat_number'], 'sem_seat_number_unique');
            });
        }

        if (!Schema::hasTable('student_seat_assignments')) {
            Schema::create('student_seat_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_schedule_id')->constrained('exam_schedules')->cascadeOnDelete();
                $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
                $table->foreignId('hall_id')->constrained('exam_halls')->cascadeOnDelete();
                $table->string('seat_number', 40);
                $table->unsignedInteger('seat_index')->default(0);
                $table->boolean('is_manual_override')->default(false);
                $table->timestamps();

                $table->unique(['exam_schedule_id', 'enrollment_id'], 'sched_seat_enrollment_unique');
                $table->unique(['exam_schedule_id', 'seat_number'], 'sched_seat_number_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_seat_assignments');
        Schema::dropIfExists('semester_seat_numbers');
    }
};
