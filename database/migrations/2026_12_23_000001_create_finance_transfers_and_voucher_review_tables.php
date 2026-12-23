<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_transfer_vouchers')) {
            Schema::create('finance_transfer_vouchers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('voucher_number', 50);
                $table->string('transfer_type', 30); // remaining_fees | paid_amount
                $table->date('transfer_date');
                $table->decimal('amount', 12, 2);
                $table->string('status', 20)->default('posted'); // posted | reversed

                $table->foreignId('source_student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('source_invoice_id')->nullable()->constrained('student_invoices')->nullOnDelete();
                $table->foreignId('source_academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();

                $table->foreignId('target_student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('target_invoice_id')->nullable()->constrained('student_invoices')->nullOnDelete();
                $table->foreignId('target_academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();

                $table->string('reason', 500);
                $table->text('notes')->nullable();
                $table->json('meta')->nullable();

                $table->string('review_status', 20)->default('unreviewed'); // unreviewed | reviewed | flagged
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_notes', 500)->nullable();

                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reversed_at')->nullable();
                $table->string('reversal_reason', 500)->nullable();
                $table->timestamps();

                $table->unique(['branch_id', 'voucher_number'], 'ftv_branch_voucher_uq');
                $table->index(['branch_id', 'transfer_type', 'status'], 'ftv_branch_type_status_idx');
                $table->index(['branch_id', 'review_status'], 'ftv_branch_review_idx');
            });
        }

        if (Schema::hasTable('student_payments')) {
            Schema::table('student_payments', function (Blueprint $table) {
                if (!Schema::hasColumn('student_payments', 'review_status')) {
                    $table->string('review_status', 20)->default('unreviewed')->after('status');
                    $table->index(['branch_id', 'review_status'], 'sp_branch_review_idx');
                }
                if (!Schema::hasColumn('student_payments', 'reviewed_by')) {
                    $table->foreignId('reviewed_by')->nullable()->after('review_status')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('student_payments', 'reviewed_at')) {
                    $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
                }
                if (!Schema::hasColumn('student_payments', 'review_notes')) {
                    $table->string('review_notes', 500)->nullable()->after('reviewed_at');
                }
            });
        }

        if (!Schema::hasTable('finance_voucher_review_logs')) {
            Schema::create('finance_voucher_review_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('voucher_type', 40); // student_payment | transfer_voucher
                $table->unsignedBigInteger('voucher_id');
                $table->string('voucher_number', 50);
                $table->string('action', 20); // reviewed | flagged | released
                $table->string('old_status', 20);
                $table->string('new_status', 20);
                $table->string('reason', 500)->nullable();
                $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'voucher_type', 'voucher_id'], 'fvrl_branch_voucher_idx');
                $table->index(['branch_id', 'action', 'created_at'], 'fvrl_branch_action_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_voucher_review_logs');

        if (Schema::hasTable('student_payments')) {
            Schema::table('student_payments', function (Blueprint $table) {
                if (Schema::hasColumn('student_payments', 'reviewed_by')) {
                    $table->dropConstrainedForeignId('reviewed_by');
                }
                $cols = array_values(array_filter([
                    'review_status',
                    'reviewed_at',
                    'review_notes',
                ], fn (string $c) => Schema::hasColumn('student_payments', $c)));

                if (!empty($cols)) {
                    if (in_array('review_status', $cols, true)) {
                        $table->dropIndex('sp_branch_review_idx');
                    }
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('finance_transfer_vouchers');
    }
};
