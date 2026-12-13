<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_requests') && ! Schema::hasColumn('employee_requests', 'current_stage')) {
            Schema::table('employee_requests', function (Blueprint $table) {
                $table->string('current_stage')->default('pending_hr')->after('status');
                $table->index('current_stage', 'idx_employee_requests_current_stage');
            });

            DB::table('employee_requests')
                ->whereIn('status', ['approved', 'rejected'])
                ->update(['current_stage' => 'completed']);

            DB::table('employee_requests')
                ->where('status', 'pending')
                ->where('type', 'maintenance')
                ->update(['current_stage' => 'pending_maintenance']);

            DB::table('employee_requests')
                ->where('status', 'pending')
                ->where('type', 'supplies')
                ->update(['current_stage' => 'pending_purchasing']);

            DB::table('employee_requests')
                ->where('status', 'pending')
                ->whereIn('type', ['loan', 'certificate'])
                ->update(['current_stage' => 'pending_accounting']);

            DB::table('employee_requests')
                ->where('status', 'pending')
                ->whereIn('type', ['leave', 'permission'])
                ->update(['current_stage' => 'pending_hr']);
        }

        if (! Schema::hasTable('employee_request_steps')) {
            Schema::create('employee_request_steps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_request_id')->constrained('employee_requests')->cascadeOnDelete();
                $table->string('stage');
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('decision'); // approved | rejected
                $table->text('notes')->nullable();
                $table->string('signature')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->index(['employee_request_id', 'stage'], 'idx_emp_req_steps_req_stage');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_request_steps')) {
            Schema::dropIfExists('employee_request_steps');
        }

        if (Schema::hasTable('employee_requests') && Schema::hasColumn('employee_requests', 'current_stage')) {
            Schema::table('employee_requests', function (Blueprint $table) {
                if (Schema::hasIndex('employee_requests', 'idx_employee_requests_current_stage')) {
                    $table->dropIndex('idx_employee_requests_current_stage');
                }
                $table->dropColumn('current_stage');
            });
        }
    }
};
