<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('library_items', function (Blueprint $table) {
            if (!Schema::hasColumn('library_items', 'external_provider')) {
                $table->string('external_provider', 60)->nullable()->after('external_url');
            }
            if (!Schema::hasColumn('library_items', 'external_lesson_slug')) {
                $table->string('external_lesson_slug', 191)->nullable()->index()->after('external_provider');
            }
        });
    }

    public function down(): void
    {
        Schema::table('library_items', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('library_items', 'external_lesson_slug')) {
                $cols[] = 'external_lesson_slug';
            }
            if (Schema::hasColumn('library_items', 'external_provider')) {
                $cols[] = 'external_provider';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
