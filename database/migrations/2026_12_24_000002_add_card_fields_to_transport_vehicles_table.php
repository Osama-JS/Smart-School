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
            if (!Schema::hasColumn('transport_vehicles', 'school_bus_number')) {
                $table->string('school_bus_number', 50)->nullable()->after('bus_number');
            }
            if (!Schema::hasColumn('transport_vehicles', 'card_number')) {
                $table->string('card_number', 80)->nullable()->after('plate_number');
            }
            if (!Schema::hasColumn('transport_vehicles', 'card_issue_place')) {
                $table->string('card_issue_place', 120)->nullable()->after('card_number');
            }
            if (!Schema::hasColumn('transport_vehicles', 'card_issue_date')) {
                $table->date('card_issue_date')->nullable()->after('card_issue_place');
            }
            if (!Schema::hasColumn('transport_vehicles', 'card_expiry_date')) {
                $table->date('card_expiry_date')->nullable()->after('card_issue_date');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('transport_vehicles')) {
            return;
        }

        Schema::table('transport_vehicles', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('transport_vehicles', 'school_bus_number') ? 'school_bus_number' : null,
                Schema::hasColumn('transport_vehicles', 'card_number') ? 'card_number' : null,
                Schema::hasColumn('transport_vehicles', 'card_issue_place') ? 'card_issue_place' : null,
                Schema::hasColumn('transport_vehicles', 'card_issue_date') ? 'card_issue_date' : null,
                Schema::hasColumn('transport_vehicles', 'card_expiry_date') ? 'card_expiry_date' : null,
            ]));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
