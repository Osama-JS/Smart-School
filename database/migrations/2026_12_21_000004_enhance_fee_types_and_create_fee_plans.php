<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Enhance fee_types catalog with accounting & scoping rules
        Schema::table('fee_types', function (Blueprint $table) {
            if (!Schema::hasColumn('fee_types', 'billing_frequency')) {
                $table->string('billing_frequency', 20)->default('annual')->after('category');
            }
            if (!Schema::hasColumn('fee_types', 'student_scope')) {
                $table->string('student_scope', 20)->default('all')->after('billing_frequency');
            }
            if (!Schema::hasColumn('fee_types', 'is_discountable')) {
                $table->boolean('is_discountable')->default(true)->after('is_mandatory');
            }
            if (!Schema::hasColumn('fee_types', 'is_refundable')) {
                $table->boolean('is_refundable')->default(true)->after('is_discountable');
            }
        });

        // 2. Named Fee Plans / Packages
        if (!Schema::hasTable('fee_plans')) {
            Schema::create('fee_plans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
                $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
                $table->foreignId('default_installment_plan_id')->nullable()->constrained('installment_plans')->nullOnDelete();
                $table->string('name', 150);
                $table->string('code', 50)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['branch_id', 'academic_year_id', 'is_active']);
            });
        }

        // 3. Fee Plan Items
        if (!Schema::hasTable('fee_plan_items')) {
            Schema::create('fee_plan_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('fee_plan_id')->constrained('fee_plans')->cascadeOnDelete();
                $table->foreignId('fee_type_id')->constrained('fee_types')->cascadeOnDelete();
                $table->decimal('amount', 12, 2);
                $table->decimal('tax_rate_override', 5, 2)->nullable();
                $table->boolean('is_optional')->default(false);
                $table->timestamps();

                $table->unique(['fee_plan_id', 'fee_type_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_plan_items');
        Schema::dropIfExists('fee_plans');

        Schema::table('fee_types', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'billing_frequency',
                'student_scope',
                'is_discountable',
                'is_refundable',
            ], fn (string $c) => Schema::hasColumn('fee_types', $c)));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
