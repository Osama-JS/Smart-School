<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('grading_policies')) {
            Schema::create('grading_policies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->unique()->constrained('branches')->cascadeOnDelete();
                $table->decimal('weekly_oral_max', 5, 2)->default(5);
                $table->decimal('weekly_homework_max', 5, 2)->default(5);
                $table->decimal('monthly_behavior_max', 5, 2)->default(10);
                $table->decimal('monthly_exam_max', 5, 2)->default(50);
                $table->unsignedTinyInteger('weeks_per_month')->default(4);
                $table->decimal('semester_aggregate_max', 5, 2)->default(20);
                $table->decimal('final_exam_max', 5, 2)->default(80);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_policies');
    }
};
