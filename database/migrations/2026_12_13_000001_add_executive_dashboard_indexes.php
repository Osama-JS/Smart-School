<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, array<int, array{name: string, columns: array<int, string>}>>
     */
    private array $indexes = [
        'attendances' => [
            ['name' => 'idx_attendances_branch_date', 'columns' => ['branch_id', 'date']],
        ],
        'attendance_logs' => [
            ['name' => 'idx_attendance_logs_date_user', 'columns' => ['attendance_date', 'user_id']],
        ],
        'employee_requests' => [
            ['name' => 'idx_emp_requests_status_branch', 'columns' => ['status', 'branch_id']],
        ],
        'leaves' => [
            ['name' => 'idx_leaves_status_employee', 'columns' => ['status', 'employee_id']],
        ],
        'employee_appraisals' => [
            ['name' => 'idx_emp_appraisals_status', 'columns' => ['status']],
        ],
        'study_plans' => [
            ['name' => 'idx_study_plans_status', 'columns' => ['status']],
        ],
        'reports' => [
            ['name' => 'idx_reports_status_branch', 'columns' => ['status', 'branch_id']],
        ],
        'semester_results' => [
            ['name' => 'idx_sem_results_branch_sem', 'columns' => ['branch_id', 'semester_id']],
        ],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $tableName => $tableIndexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $tableIndexes) {
                foreach ($tableIndexes as $index) {
                    if (! Schema::hasIndex($tableName, $index['name'])) {
                        $table->index($index['columns'], $index['name']);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $tableName => $tableIndexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $tableIndexes) {
                foreach ($tableIndexes as $index) {
                    if (Schema::hasIndex($tableName, $index['name'])) {
                        $table->dropIndex($index['name']);
                    }
                }
            });
        }
    }
};
