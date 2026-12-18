<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_sections')) {
            Schema::create('user_sections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'section_id']);
                $table->index('section_id');
            });
        }

        if (!Schema::hasTable('user_subjects')) {
            Schema::create('user_subjects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'subject_id']);
                $table->index('subject_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_subjects');
        Schema::dropIfExists('user_sections');
    }
};
