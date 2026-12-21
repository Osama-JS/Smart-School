<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_rules', function (Blueprint $table) {
            $table->json('sibling_tiers')->nullable()->after('sibling_min_count');
            $table->json('applicable_fee_type_ids')->nullable()->after('max_amount');
            $table->date('valid_from')->nullable()->after('applicable_fee_type_ids');
            $table->date('valid_until')->nullable()->after('valid_from');
            $table->boolean('is_stackable')->default(false)->after('requires_approval');
            $table->boolean('auto_apply')->default(false)->after('is_stackable');
            $table->unsignedSmallInteger('priority')->default(10)->after('auto_apply');
        });

        Schema::create('discount_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('grade_id')->nullable();
            $table->string('name', 150);
            $table->string('code', 50)->nullable();
            $table->string('stacking_policy', 30)->default('highest_only'); // highest_only | additive | compounded
            $table->decimal('max_total_discount_percent', 5, 2)->nullable();
            $table->decimal('max_total_discount_amount', 14, 2)->nullable();
            $table->decimal('budget_cap', 14, 2)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'academic_year_id', 'is_active']);
        });

        Schema::create('discount_plan_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_plan_id')->constrained('discount_plans')->cascadeOnDelete();
            $table->foreignId('discount_rule_id')->constrained('discount_rules')->cascadeOnDelete();
            $table->decimal('override_value', 10, 2)->nullable();
            $table->decimal('override_max_amount', 14, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['discount_plan_id', 'discount_rule_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_plan_rules');
        Schema::dropIfExists('discount_plans');

        Schema::table('discount_rules', function (Blueprint $table) {
            $table->dropColumn([
                'sibling_tiers',
                'applicable_fee_type_ids',
                'valid_from',
                'valid_until',
                'is_stackable',
                'auto_apply',
                'priority',
            ]);
        });
    }
};
