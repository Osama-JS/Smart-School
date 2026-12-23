<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_sponsors')) {
            Schema::create('finance_sponsors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('name', 180);
                $table->string('code', 50)->nullable();
                $table->string('sponsor_type', 30)->default('charity'); // charity | company | government | individual
                $table->string('contact_person', 150)->nullable();
                $table->string('phone', 50)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('address', 255)->nullable();
                $table->decimal('annual_budget_cap', 14, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['branch_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('finance_sponsor_students')) {
            Schema::create('finance_sponsor_students', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('sponsor_id')->constrained('finance_sponsors')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('student_invoices')->nullOnDelete();
                $table->foreignId('student_discount_id')->nullable()->constrained('student_discounts')->nullOnDelete();
                $table->string('coverage_type', 20)->default('percentage'); // percentage | fixed
                $table->decimal('coverage_value', 12, 2);
                $table->decimal('sponsored_amount', 12, 2);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->decimal('remaining_amount', 12, 2)->default(0);
                $table->string('status', 20)->default('active'); // active | suspended | completed | cancelled
                $table->date('start_date')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'sponsor_id', 'academic_year_id'], 'fss_branch_sponsor_year_idx');
                $table->index(['branch_id', 'student_id', 'status'], 'fss_branch_student_status_idx');
            });
        }

        if (!Schema::hasTable('finance_sponsor_payments')) {
            Schema::create('finance_sponsor_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('sponsor_id')->constrained('finance_sponsors')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
                $table->string('receipt_number', 50);
                $table->decimal('amount', 12, 2);
                $table->string('payment_method', 30)->default('bank_transfer');
                $table->date('payment_date');
                $table->string('bank_name', 120)->nullable();
                $table->string('reference_no', 100)->nullable();
                $table->string('status', 20)->default('posted'); // posted | voided
                $table->text('notes')->nullable();
                $table->json('meta')->nullable();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('voided_at')->nullable();
                $table->string('void_reason', 500)->nullable();
                $table->timestamps();

                $table->unique(['branch_id', 'receipt_number'], 'fsp_branch_receipt_uq');
                $table->index(['branch_id', 'sponsor_id', 'status'], 'fsp_branch_sponsor_status_idx');
            });
        }

        if (!Schema::hasTable('finance_sponsor_ledger_entries')) {
            Schema::create('finance_sponsor_ledger_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('sponsor_id')->constrained('finance_sponsors')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
                $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
                $table->date('entry_date');
                $table->string('entry_type', 30); // sponsorship | payment | void
                $table->string('reference_type', 100)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->decimal('debit', 12, 2)->default(0);
                $table->decimal('credit', 12, 2)->default(0);
                $table->decimal('running_balance', 12, 2)->default(0);
                $table->string('description', 255);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['sponsor_id', 'entry_date', 'id'], 'fsle_sponsor_date_idx');
                $table->index(['branch_id', 'academic_year_id'], 'fsle_branch_year_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_sponsor_ledger_entries');
        Schema::dropIfExists('finance_sponsor_payments');
        Schema::dropIfExists('finance_sponsor_students');
        Schema::dropIfExists('finance_sponsors');
    }
};
