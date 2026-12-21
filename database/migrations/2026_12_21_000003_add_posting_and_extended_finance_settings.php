<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extended Basic Finance Settings & Voucher Posting Policy
        Schema::table('finance_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('finance_settings', 'currency_subunit')) {
                $table->string('currency_subunit', 20)->default('فلس')->after('currency_symbol');
            }
            if (!Schema::hasColumn('finance_settings', 'tax_registration_number')) {
                $table->string('tax_registration_number', 60)->nullable()->after('vat_rate');
            }
            if (!Schema::hasColumn('finance_settings', 'numbering_reset_yearly')) {
                $table->boolean('numbering_reset_yearly')->default(true)->after('refund_prefix');
            }
            if (!Schema::hasColumn('finance_settings', 'accounting_lock_date')) {
                $table->date('accounting_lock_date')->nullable()->after('numbering_reset_yearly');
            }
            if (!Schema::hasColumn('finance_settings', 'allow_backdated_payments')) {
                $table->boolean('allow_backdated_payments')->default(true)->after('accounting_lock_date');
            }
            if (!Schema::hasColumn('finance_settings', 'voucher_posting_mode')) {
                $table->string('voucher_posting_mode', 25)->default('auto_post')->after('allow_backdated_payments');
            }
            if (!Schema::hasColumn('finance_settings', 'posting_approval_threshold')) {
                $table->decimal('posting_approval_threshold', 12, 2)->default(0)->after('voucher_posting_mode');
            }
            if (!Schema::hasColumn('finance_settings', 'require_daily_cashbox_closing')) {
                $table->boolean('require_daily_cashbox_closing')->default(false)->after('posting_approval_threshold');
            }
        });

        // 2. Daily Cashbox Closing / Voucher Posting Batches
        if (!Schema::hasTable('finance_posting_batches')) {
            Schema::create('finance_posting_batches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('batch_number', 50);
                $table->date('batch_date');
                $table->string('status', 20)->default('closed');
                $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('posted_at')->nullable();
                $table->unsignedInteger('payments_count')->default(0);
                $table->decimal('total_cash', 12, 2)->default(0);
                $table->decimal('total_bank_transfer', 12, 2)->default(0);
                $table->decimal('total_pos_card', 12, 2)->default(0);
                $table->decimal('total_other', 12, 2)->default(0);
                $table->decimal('total_refunds', 12, 2)->default(0);
                $table->decimal('net_total', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['branch_id', 'batch_number']);
                $table->index(['branch_id', 'batch_date']);
            });
        }

        // 3. Voucher Posting Columns on student_payments
        Schema::table('student_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('student_payments', 'posted_by')) {
                $table->foreignId('posted_by')->nullable()->after('received_by')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('student_payments', 'posted_at')) {
                $table->timestamp('posted_at')->nullable()->after('posted_by');
            }
            if (!Schema::hasColumn('student_payments', 'posting_batch_id')) {
                $table->foreignId('posting_batch_id')->nullable()->after('posted_at')->constrained('finance_posting_batches')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('student_payments', function (Blueprint $table) {
            if (Schema::hasColumn('student_payments', 'posting_batch_id')) {
                $table->dropConstrainedForeignId('posting_batch_id');
            }
            if (Schema::hasColumn('student_payments', 'posted_by')) {
                $table->dropConstrainedForeignId('posted_by');
            }
            if (Schema::hasColumn('student_payments', 'posted_at')) {
                $table->dropColumn('posted_at');
            }
        });

        Schema::dropIfExists('finance_posting_batches');

        Schema::table('finance_settings', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'currency_subunit',
                'tax_registration_number',
                'numbering_reset_yearly',
                'accounting_lock_date',
                'allow_backdated_payments',
                'voucher_posting_mode',
                'posting_approval_threshold',
                'require_daily_cashbox_closing',
            ], fn (string $c) => Schema::hasColumn('finance_settings', $c)));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
