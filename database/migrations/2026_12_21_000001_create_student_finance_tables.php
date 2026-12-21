<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. الإعدادات المالية لكل فرع (أو عامة عندما يكون branch_id = null)
        Schema::create('finance_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->unique()->constrained('branches')->cascadeOnDelete();
            $table->string('currency_code', 10)->default('YER');
            $table->string('currency_symbol', 20)->default('ريال');
            $table->boolean('vat_enabled')->default(false);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->string('invoice_prefix', 20)->default('INV');
            $table->string('receipt_prefix', 20)->default('REC');
            $table->string('refund_prefix', 20)->default('REF');
            $table->boolean('auto_block_enabled')->default(false);
            $table->unsignedSmallInteger('auto_block_overdue_days')->default(15);
            $table->decimal('auto_block_min_amount', 12, 2)->default(0);
            $table->json('reminder_days_before')->nullable();
            $table->json('bank_accounts')->nullable();
            $table->text('invoice_footer_notes')->nullable();
            $table->timestamps();
        });

        // 2. أنواع الرسوم
        Schema::create('fee_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 50);
            $table->string('category', 40)->default('other');
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'code']);
        });

        // 3. هياكل/تسعيرة الرسوم حسب السنة والمرحلة/الصف
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained('fee_types')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('tax_rate_override', 5, 2)->nullable();
            $table->boolean('applies_only_to_transport_subscribers')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'academic_year_id', 'is_active']);
        });

        // 4. خطط التقسيط
        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 5. بنود خطط التقسيط
        Schema::create('installment_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installment_plan_id')->constrained('installment_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('installment_number');
            $table->string('title', 150);
            $table->decimal('percentage', 5, 2);
            $table->date('due_date')->nullable();
            $table->unsignedSmallInteger('due_day_offset')->nullable();
            $table->timestamps();
        });

        // 6. قواعد الخصومات والمنح
        Schema::create('discount_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 50)->nullable();
            $table->string('type', 20)->default('percentage');
            $table->decimal('value', 12, 2);
            $table->string('rule_kind', 30)->default('manual');
            $table->unsignedTinyInteger('sibling_min_count')->nullable();
            $table->decimal('max_amount', 12, 2)->nullable();
            $table->boolean('requires_approval')->default(true);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // 7. فواتير الطلاب
        Schema::create('student_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('installment_plan_id')->nullable()->constrained('installment_plans')->nullOnDelete();
            $table->string('invoice_number', 50);
            $table->date('issue_date');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('carry_forward_amount', 12, 2)->default(0);
            $table->decimal('net_total', 12, 2)->default(0);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->decimal('remaining_balance', 12, 2)->default(0);
            $table->string('status', 20)->default('issued');
            $table->boolean('is_tax_exempt')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'invoice_number']);
            $table->index(['branch_id', 'academic_year_id', 'status']);
            $table->index(['student_id', 'academic_year_id']);
        });

        // 8. بنود فاتورة الطالب
        Schema::create('student_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('student_invoices')->cascadeOnDelete();
            $table->foreignId('fee_type_id')->nullable()->constrained('fee_types')->nullOnDelete();
            $table->foreignId('fee_structure_id')->nullable()->constrained('fee_structures')->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_amount', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });

        // 9. أقساط فواتير الطلاب
        Schema::create('student_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('student_invoices')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedTinyInteger('installment_number');
            $table->string('title', 150);
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2);
            $table->string('status', 20)->default('pending');
            $table->timestamp('last_reminder_sent_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'due_date']);
            $table->index(['student_id', 'status']);
        });

        // 10. خصومات الطلاب المطبقة على الفواتير
        Schema::create('student_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('student_invoices')->cascadeOnDelete();
            $table->foreignId('discount_rule_id')->nullable()->constrained('discount_rules')->nullOnDelete();
            $table->string('title', 150);
            $table->string('type', 20)->default('percentage');
            $table->decimal('value', 12, 2);
            $table->decimal('calculated_amount', 12, 2)->default(0);
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        // 11. سندات القبض والاسترداد وإشعارات الدائن
        Schema::create('student_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('parent_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('receipt_number', 50);
            $table->string('direction', 20)->default('payment');
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 30)->default('cash');
            $table->date('payment_date');
            $table->string('reference_no', 100)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('posted');
            $table->text('void_reason')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'receipt_number']);
            $table->index(['branch_id', 'payment_date', 'status']);
            $table->index(['student_id', 'status']);
        });

        // 12. توزيع السندات على الفواتير والأقساط
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('student_payments')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('student_invoices')->cascadeOnDelete();
            $table->foreignId('installment_id')->nullable()->constrained('student_installments')->nullOnDelete();
            $table->decimal('allocated_amount', 12, 2);
            $table->timestamps();
        });

        // 13. إيصالات التحويل البنكي المرفوعة من أولياء الأمور
        Schema::create('bank_transfer_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('student_invoices')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('transfer_date');
            $table->string('bank_name', 120);
            $table->string('reference_no', 100)->nullable();
            $table->string('receipt_image_path', 255);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('student_payment_id')->nullable()->constrained('student_payments')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        // 14. دفتر الأستاذ المالي للطالب
        Schema::create('student_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->date('entry_date');
            $table->string('entry_type', 30);
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->decimal('running_balance', 12, 2)->default(0);
            $table->string('description', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'entry_date', 'id']);
            $table->index(['branch_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_ledger_entries');
        Schema::dropIfExists('bank_transfer_submissions');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('student_payments');
        Schema::dropIfExists('student_discounts');
        Schema::dropIfExists('student_installments');
        Schema::dropIfExists('student_invoice_items');
        Schema::dropIfExists('student_invoices');
        Schema::dropIfExists('discount_rules');
        Schema::dropIfExists('installment_plan_items');
        Schema::dropIfExists('installment_plans');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fee_types');
        Schema::dropIfExists('finance_settings');
    }
};
