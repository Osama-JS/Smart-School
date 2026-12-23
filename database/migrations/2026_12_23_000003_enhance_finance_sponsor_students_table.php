<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('finance_sponsor_students') && !Schema::hasColumn('finance_sponsor_students', 'applicable_fee_type_ids')) {
            Schema::table('finance_sponsor_students', function (Blueprint $table) {
                $table->json('applicable_fee_type_ids')->nullable()->after('student_discount_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('finance_sponsor_students') && Schema::hasColumn('finance_sponsor_students', 'applicable_fee_type_ids')) {
            Schema::table('finance_sponsor_students', function (Blueprint $table) {
                $table->dropColumn('applicable_fee_type_ids');
            });
        }
    }
};
