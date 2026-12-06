<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluation_criteria', function (Blueprint $table) {
            if (!Schema::hasColumn('evaluation_criteria', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            }
            if (!Schema::hasColumn('evaluation_criteria', 'code')) {
                $table->string('code', 60)->nullable()->after('target_type');
            }
            if (!Schema::hasColumn('evaluation_criteria', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0)->after('code');
            }
            if (!Schema::hasColumn('evaluation_criteria', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('sort_order');
            }
        });

        Schema::table('weekly_evaluations', function (Blueprint $table) {
            if (!Schema::hasColumn('weekly_evaluations', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            }
            if (!Schema::hasColumn('weekly_evaluations', 'teacher_id')) {
                $table->foreignId('teacher_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('weekly_evaluations', 'division_id')) {
                $table->foreignId('division_id')->nullable()->after('enrollment_id')->constrained('divisions')->nullOnDelete();
            }
            if (!Schema::hasColumn('weekly_evaluations', 'academic_year_id')) {
                $table->foreignId('academic_year_id')->nullable()->after('division_id')->constrained('academic_years')->nullOnDelete();
            }
            if (!Schema::hasColumn('weekly_evaluations', 'semester_id')) {
                $table->foreignId('semester_id')->nullable()->after('academic_year_id')->constrained('semesters')->nullOnDelete();
            }
            if (!Schema::hasColumn('weekly_evaluations', 'period_start')) {
                $table->date('period_start')->nullable()->after('week_name');
            }
            if (!Schema::hasColumn('weekly_evaluations', 'rating')) {
                $table->unsignedTinyInteger('rating')->nullable()->after('grade');
            }
            if (!Schema::hasColumn('weekly_evaluations', 'notes')) {
                $table->text('notes')->nullable()->after('rating');
            }
        });

        // Add unique constraint on weekly_evaluations if not present
        try {
            Schema::table('weekly_evaluations', function (Blueprint $table) {
                $table->unique(['enrollment_id', 'criteria_id', 'subject_id', 'week_name'], 'weekly_eval_unique');
            });
        } catch (\Throwable $e) {
            // Index already exists
        }

        if (!Schema::hasTable('teacher_evaluations')) {
            Schema::create('teacher_evaluations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
                $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
                $table->string('period_key', 60);
                $table->string('period_label', 120);
                $table->date('period_start');
                $table->date('period_end');
                $table->enum('status', ['draft', 'submitted'])->default('submitted');
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['teacher_id', 'period_key'], 'teacher_eval_period_unique');
                $table->index(['branch_id', 'period_key']);
                $table->index(['supervisor_id', 'period_key']);
            });
        }

        if (!Schema::hasTable('teacher_evaluation_scores')) {
            Schema::create('teacher_evaluation_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teacher_evaluation_id')->constrained('teacher_evaluations')->cascadeOnDelete();
                $table->foreignId('criteria_id')->constrained('evaluation_criteria')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating'); // 4: ممتاز, 3: جيد جداً, 2: جيد, 1: ضعيف
                $table->string('grade', 50);
                $table->text('note')->nullable();
                $table->timestamps();

                $table->unique(['teacher_evaluation_id', 'criteria_id'], 'teacher_eval_score_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_evaluation_scores');
        Schema::dropIfExists('teacher_evaluations');

        try {
            Schema::table('weekly_evaluations', function (Blueprint $table) {
                $table->dropUnique('weekly_eval_unique');
            });
        } catch (\Throwable $e) {
        }

        Schema::table('weekly_evaluations', function (Blueprint $table) {
            foreach (['teacher_id', 'division_id', 'academic_year_id', 'semester_id', 'branch_id'] as $fk) {
                if (Schema::hasColumn('weekly_evaluations', $fk)) {
                    $table->dropForeign([$fk]);
                }
            }
            $cols = array_values(array_filter(
                ['branch_id', 'teacher_id', 'division_id', 'academic_year_id', 'semester_id', 'period_start', 'rating', 'notes'],
                fn ($col) => Schema::hasColumn('weekly_evaluations', $col)
            ));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('evaluation_criteria', function (Blueprint $table) {
            if (Schema::hasColumn('evaluation_criteria', 'branch_id')) {
                $table->dropForeign(['branch_id']);
            }
            $cols = array_values(array_filter(
                ['branch_id', 'code', 'sort_order', 'is_active'],
                fn ($col) => Schema::hasColumn('evaluation_criteria', $col)
            ));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
