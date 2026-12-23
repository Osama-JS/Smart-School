<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_revenue_budgets')) {
            Schema::create('finance_revenue_budgets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('fee_type_id')->nullable()->constrained('fee_types')->nullOnDelete();
                $table->decimal('target_amount', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['branch_id', 'academic_year_id', 'fee_type_id'], 'frb_branch_year_fee_uq');
                $table->index(['branch_id', 'academic_year_id'], 'frb_branch_year_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_revenue_budgets');
    }
};
