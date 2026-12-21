<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_billing_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('batch_number', 40);
            $table->string('mode', 30)->default('annual'); // annual | supplementary
            $table->string('supplementary_mode', 30)->nullable(); // append_existing | separate_invoice
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('grade_id')->nullable();
            $table->unsignedBigInteger('division_id')->nullable();
            $table->unsignedBigInteger('fee_plan_id')->nullable();
            $table->unsignedBigInteger('installment_plan_id')->nullable();
            $table->unsignedBigInteger('fee_type_id')->nullable();
            $table->date('issue_date');
            $table->decimal('proration_percent', 5, 2)->default(100.00);
            $table->unsignedInteger('target_count')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->string('status', 30)->default('completed'); // completed | partially_reversed | reversed
            $table->boolean('notify_parents')->default(true);
            $table->timestamp('notified_at')->nullable();
            $table->string('scope_summary', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'batch_number']);
            $table->index(['branch_id', 'academic_year_id', 'status']);
        });

        Schema::table('student_invoices', function (Blueprint $table) {
            $table->foreignId('billing_batch_id')
                ->nullable()
                ->after('installment_plan_id')
                ->constrained('finance_billing_batches')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('billing_batch_id');
        });

        Schema::dropIfExists('finance_billing_batches');
    }
};
