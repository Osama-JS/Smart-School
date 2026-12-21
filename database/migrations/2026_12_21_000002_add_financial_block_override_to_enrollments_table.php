<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            if (!Schema::hasColumn('enrollments', 'financial_block_override')) {
                $table->boolean('financial_block_override')->default(false)->after('is_result_blocked');
            }
            if (!Schema::hasColumn('enrollments', 'financial_block_override_until')) {
                $table->date('financial_block_override_until')->nullable()->after('financial_block_override');
            }
            if (!Schema::hasColumn('enrollments', 'financial_block_override_reason')) {
                $table->text('financial_block_override_reason')->nullable()->after('financial_block_override_until');
            }
            if (!Schema::hasColumn('enrollments', 'financial_block_override_by')) {
                $table->foreignId('financial_block_override_by')
                    ->nullable()
                    ->after('financial_block_override_reason')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            if (Schema::hasColumn('enrollments', 'financial_block_override_by')) {
                $table->dropConstrainedForeignId('financial_block_override_by');
            }

            $columnsToDrop = array_values(array_filter([
                'financial_block_override',
                'financial_block_override_until',
                'financial_block_override_reason',
            ], fn (string $column) => Schema::hasColumn('enrollments', $column)));

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
