<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leave_types')) {
            Schema::table('leave_types', function (Blueprint $table) {
                if (! Schema::hasColumn('leave_types', 'is_paid')) {
                    $table->boolean('is_paid')->default(true)->after('default_days');
                }
                if (! Schema::hasColumn('leave_types', 'requires_balance')) {
                    $table->boolean('requires_balance')->default(true)->after('is_paid');
                }
                if (! Schema::hasColumn('leave_types', 'max_days_per_request')) {
                    $table->unsignedSmallInteger('max_days_per_request')->nullable()->after('requires_balance');
                }
                if (! Schema::hasColumn('leave_types', 'allow_exception')) {
                    $table->boolean('allow_exception')->default(false)->after('max_days_per_request');
                }
                if (! Schema::hasColumn('leave_types', 'requires_attachment')) {
                    $table->boolean('requires_attachment')->default(false)->after('allow_exception');
                }
                if (! Schema::hasColumn('leave_types', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('requires_attachment');
                }
            });

            // Allow global leave types (branch_id = null) consistently across controllers & UI
            if (Schema::hasColumn('leave_types', 'branch_id')) {
                try {
                    Schema::table('leave_types', function (Blueprint $table) {
                        $table->unsignedBigInteger('branch_id')->nullable()->change();
                    });
                } catch (\Throwable $e) {
                    // Ignore if driver doesn't support altering foreign column in-place
                }
            }

            // Classify any existing unpaid leave types automatically
            DB::table('leave_types')
                ->where('name', 'like', '%بدون راتب%')
                ->update([
                    'is_paid'          => false,
                    'requires_balance' => false,
                ]);
        }

        if (Schema::hasTable('leaves')) {
            Schema::table('leaves', function (Blueprint $table) {
                if (! Schema::hasColumn('leaves', 'employee_request_id')) {
                    $table->foreignId('employee_request_id')
                        ->nullable()
                        ->after('leave_type_id')
                        ->constrained('employee_requests')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('leaves', 'counted_days')) {
                    $table->unsignedSmallInteger('counted_days')->nullable()->after('end_date');
                }
                if (! Schema::hasColumn('leaves', 'paid_days')) {
                    $table->unsignedSmallInteger('paid_days')->nullable()->after('counted_days');
                }
                if (! Schema::hasColumn('leaves', 'unpaid_days')) {
                    $table->unsignedSmallInteger('unpaid_days')->default(0)->after('paid_days');
                }
                if (! Schema::hasColumn('leaves', 'is_paid')) {
                    $table->boolean('is_paid')->default(true)->after('unpaid_days');
                }
                if (! Schema::hasColumn('leaves', 'is_exception')) {
                    $table->boolean('is_exception')->default(false)->after('is_paid');
                }
                if (! Schema::hasColumn('leaves', 'attachment_path')) {
                    $table->string('attachment_path')->nullable()->after('reason');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leaves')) {
            Schema::table('leaves', function (Blueprint $table) {
                if (Schema::hasColumn('leaves', 'employee_request_id')) {
                    $table->dropConstrainedForeignId('employee_request_id');
                }
                $dropLeaveCols = array_values(array_filter([
                    'counted_days',
                    'paid_days',
                    'unpaid_days',
                    'is_paid',
                    'is_exception',
                    'attachment_path',
                ], fn (string $col) => Schema::hasColumn('leaves', $col)));

                if (! empty($dropLeaveCols)) {
                    $table->dropColumn($dropLeaveCols);
                }
            });
        }

        if (Schema::hasTable('leave_types')) {
            Schema::table('leave_types', function (Blueprint $table) {
                $dropTypeCols = array_values(array_filter([
                    'is_paid',
                    'requires_balance',
                    'max_days_per_request',
                    'allow_exception',
                    'requires_attachment',
                    'is_active',
                ], fn (string $col) => Schema::hasColumn('leave_types', $col)));

                if (! empty($dropTypeCols)) {
                    $table->dropColumn($dropTypeCols);
                }
            });
        }
    }
};
