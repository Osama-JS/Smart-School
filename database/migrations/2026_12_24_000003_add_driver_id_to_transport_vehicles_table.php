<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('transport_vehicles')) {
            return;
        }

        Schema::table('transport_vehicles', function (Blueprint $table) {
            if (!Schema::hasColumn('transport_vehicles', 'driver_id')) {
                $table->foreignId('driver_id')
                    ->nullable()
                    ->after('branch_id')
                    ->constrained('transport_staff')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('transport_vehicles')) {
            return;
        }

        Schema::table('transport_vehicles', function (Blueprint $table) {
            if (Schema::hasColumn('transport_vehicles', 'driver_id')) {
                $table->dropConstrainedForeignId('driver_id');
            }
        });
    }
};
