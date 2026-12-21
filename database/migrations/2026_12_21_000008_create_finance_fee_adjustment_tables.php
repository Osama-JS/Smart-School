<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_fee_adjustment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('batch_number', 40);
            $table->string('direction', 20); // increase | decrease
            $table->string('adjustment_type', 20); // percentage | fixed
            $table->decimal('value', 12, 2);
            $table->unsignedInteger('rounding_step')->default(0); // 0, 100, 500, 1000
            $table->string('target_scope', 20)->default('structures'); // structures | invoices | both
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('grade_id')->nullable();
            $table->unsignedBigInteger('fee_type_id')->nullable();
            $table->date('effective_date');
            $table->string('decision_ref', 100)->nullable();
            $table->string('reason', 500);
            $table->unsignedInteger('affected_structures_count')->default(0);
            $table->unsignedInteger('affected_invoices_count')->default(0);
            $table->decimal('total_before', 14, 2)->default(0);
            $table->decimal('total_after', 14, 2)->default(0);
            $table->decimal('total_delta', 14, 2)->default(0);
            $table->string('status', 20)->default('completed'); // completed | reversed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'batch_number'], 'ffab_branch_batch_uq');
            $table->index(['branch_id', 'academic_year_id', 'status'], 'ffab_branch_year_status_idx');
        });

        Schema::create('finance_fee_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('finance_fee_adjustment_batches')->cascadeOnDelete();
            $table->string('item_type', 30); // fee_structure | fee_plan_item | student_invoice
            $table->unsignedBigInteger('reference_id');
            $table->string('label', 255);
            $table->decimal('old_amount', 14, 2);
            $table->decimal('new_amount', 14, 2);
            $table->decimal('delta_amount', 14, 2);
            $table->unsignedBigInteger('invoice_item_id')->nullable();
            $table->unsignedBigInteger('student_discount_id')->nullable();
            $table->timestamps();

            $table->index(['batch_id', 'item_type'], 'ffai_batch_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_fee_adjustment_items');
        Schema::dropIfExists('finance_fee_adjustment_batches');
    }
};
