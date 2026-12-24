<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('transport_zones')) {
            Schema::create('transport_zones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('code', 50)->nullable();
                $table->decimal('round_trip_fee', 12, 2)->default(0);
                $table->decimal('one_way_fee', 12, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['branch_id', 'is_active'], 'tz_branch_active_idx');
                $table->unique(['branch_id', 'name'], 'tz_branch_name_uq');
            });
        }

        if (!Schema::hasTable('transport_vehicles')) {
            Schema::create('transport_vehicles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('bus_number', 50);
                $table->string('plate_number', 50);
                $table->string('model', 120)->nullable();
                $table->unsignedSmallInteger('manufacture_year')->nullable();
                $table->unsignedSmallInteger('capacity')->default(30);
                $table->string('status', 20)->default('active'); // active | inactive
                $table->date('license_expiry_date')->nullable();
                $table->date('insurance_expiry_date')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['branch_id', 'bus_number'], 'tv_branch_bus_uq');
                $table->unique(['branch_id', 'plate_number'], 'tv_branch_plate_uq');
                $table->index(['branch_id', 'status'], 'tv_branch_status_idx');
            });
        }

        if (!Schema::hasTable('transport_staff')) {
            Schema::create('transport_staff', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->string('role_type', 20)->default('driver'); // driver | attendant
                $table->string('license_number', 80)->nullable();
                $table->date('license_expiry_date')->nullable();
                $table->string('emergency_phone', 50)->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['branch_id', 'employee_id', 'role_type'], 'ts_branch_emp_role_uq');
                $table->index(['branch_id', 'role_type', 'is_active'], 'ts_branch_role_active_idx');
            });
        }

        if (!Schema::hasTable('transport_routes')) {
            Schema::create('transport_routes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('transport_zone_id')->nullable()->constrained('transport_zones')->nullOnDelete();
                $table->foreignId('vehicle_id')->nullable()->constrained('transport_vehicles')->nullOnDelete();
                $table->foreignId('driver_id')->nullable()->constrained('transport_staff')->nullOnDelete();
                $table->foreignId('attendant_id')->nullable()->constrained('transport_staff')->nullOnDelete();
                $table->string('name', 180);
                $table->string('code', 50)->nullable();
                $table->string('route_type', 20)->default('both'); // morning | evening | both
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['branch_id', 'academic_year_id', 'is_active'], 'tr_branch_year_active_idx');
                $table->index(['branch_id', 'vehicle_id'], 'tr_branch_vehicle_idx');
            });
        }

        if (!Schema::hasTable('transport_stops')) {
            Schema::create('transport_stops', function (Blueprint $table) {
                $table->id();
                $table->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
                $table->string('name', 180);
                $table->string('address', 255)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->time('morning_time')->nullable();
                $table->time('evening_time')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['route_id', 'sort_order'], 'tst_route_order_idx');
            });
        }

        if (!Schema::hasTable('student_transport_subscriptions')) {
            Schema::create('student_transport_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
                $table->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
                $table->foreignId('pickup_stop_id')->nullable()->constrained('transport_stops')->nullOnDelete();
                $table->foreignId('dropoff_stop_id')->nullable()->constrained('transport_stops')->nullOnDelete();
                $table->string('direction', 20)->default('round_trip'); // round_trip | pickup_only | dropoff_only
                $table->string('seat_number', 20)->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->decimal('agreed_fee', 12, 2)->nullable();
                $table->string('status', 20)->default('active'); // active | suspended | cancelled
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'student_id', 'academic_year_id', 'status'], 'sts_branch_stu_yr_st_idx');
                $table->index(['branch_id', 'route_id', 'status'], 'sts_branch_route_st_idx');
            });
        }

        if (!Schema::hasTable('transport_trips')) {
            Schema::create('transport_trips', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
                $table->foreignId('vehicle_id')->nullable()->constrained('transport_vehicles')->nullOnDelete();
                $table->foreignId('driver_id')->nullable()->constrained('transport_staff')->nullOnDelete();
                $table->foreignId('attendant_id')->nullable()->constrained('transport_staff')->nullOnDelete();
                $table->date('trip_date');
                $table->string('period', 20)->default('morning'); // morning | evening
                $table->string('status', 20)->default('scheduled'); // scheduled | in_progress | completed | cancelled
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->boolean('all_students_cleared')->default(false);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['route_id', 'trip_date', 'period'], 'tt_route_date_period_uq');
                $table->index(['branch_id', 'trip_date', 'status'], 'tt_branch_date_st_idx');
            });
        }

        if (!Schema::hasTable('transport_trip_attendances')) {
            Schema::create('transport_trip_attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trip_id')->constrained('transport_trips')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('subscription_id')->nullable()->constrained('student_transport_subscriptions')->nullOnDelete();
                $table->foreignId('stop_id')->nullable()->constrained('transport_stops')->nullOnDelete();
                $table->string('status', 20)->default('pending'); // pending | boarded | dropped_off | absent
                $table->timestamp('boarded_at')->nullable();
                $table->timestamp('dropped_at')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['trip_id', 'student_id'], 'tta_trip_student_uq');
                $table->index(['trip_id', 'status'], 'tta_trip_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_trip_attendances');
        Schema::dropIfExists('transport_trips');
        Schema::dropIfExists('student_transport_subscriptions');
        Schema::dropIfExists('transport_stops');
        Schema::dropIfExists('transport_routes');
        Schema::dropIfExists('transport_staff');
        Schema::dropIfExists('transport_vehicles');
        Schema::dropIfExists('transport_zones');
    }
};
