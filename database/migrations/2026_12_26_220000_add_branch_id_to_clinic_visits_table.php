<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('clinic_visits', 'branch_id')) {
            Schema::table('clinic_visits', function (Blueprint $table) {
                $table->foreignId('branch_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('branches')
                    ->nullOnDelete();
                $table->index('branch_id');
            });
        }

        // Portable backfill for both MySQL and SQLite from student's user.branch_id
        DB::table('clinic_visits')
            ->whereNull('branch_id')
            ->orderBy('id')
            ->chunkById(200, function ($visits) {
                $studentIds = $visits->pluck('student_id')->unique()->filter()->values()->all();
                if (empty($studentIds)) {
                    return;
                }

                $branchByStudent = DB::table('students')
                    ->join('users', 'users.id', '=', 'students.user_id')
                    ->whereIn('students.id', $studentIds)
                    ->pluck('users.branch_id', 'students.id');

                foreach ($visits as $visit) {
                    $branchId = $branchByStudent[$visit->student_id] ?? null;
                    if ($branchId !== null) {
                        DB::table('clinic_visits')
                            ->where('id', $visit->id)
                            ->update(['branch_id' => $branchId]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('clinic_visits', 'branch_id')) {
            Schema::table('clinic_visits', function (Blueprint $table) {
                $table->dropForeign(['branch_id']);
                $table->dropIndex(['branch_id']);
                $table->dropColumn('branch_id');
            });
        }
    }
};
