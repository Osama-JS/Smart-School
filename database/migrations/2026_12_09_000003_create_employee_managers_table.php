<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('manager_id')->constrained('employees')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['employee_id', 'manager_id'], 'employee_managers_unique');
            $table->index('manager_id');
        });

        $now = now();
        $existing = DB::table('employees as e')
            ->join('employees as m', 'm.id', '=', 'e.manager_id')
            ->whereNotNull('e.manager_id')
            ->whereColumn('e.manager_id', '!=', 'e.id')
            ->select('e.id as employee_id', 'e.manager_id')
            ->get();

        $rows = [];
        foreach ($existing as $row) {
            $rows[] = [
                'employee_id' => (int) $row->employee_id,
                'manager_id' => (int) $row->manager_id,
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (!empty($rows)) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('employee_managers')->insertOrIgnore($chunk);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_managers');
    }
};
