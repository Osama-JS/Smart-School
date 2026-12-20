<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add dynamic supervision policy columns to roles
        Schema::table('roles', function (Blueprint $table) {
            if (!Schema::hasColumn('roles', 'supervision_mode')) {
                $table->string('supervision_mode', 32)->default('none')->after('access_type');
            }
            if (!Schema::hasColumn('roles', 'scope_category')) {
                $table->string('scope_category', 40)->nullable()->after('supervision_mode');
            }
            if (!Schema::hasColumn('roles', 'scope_dimensions')) {
                $table->json('scope_dimensions')->nullable()->after('scope_category');
            }
            if (!Schema::hasColumn('roles', 'empty_scope_policy')) {
                $table->string('empty_scope_policy', 32)->default('strict_empty')->after('scope_dimensions');
            }
        });

        // 2. Create user_grades pivot table
        if (!Schema::hasTable('user_grades')) {
            Schema::create('user_grades', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'grade_id']);
                $table->index('grade_id');
            });
        }

        // 3. Create user_divisions pivot table
        if (!Schema::hasTable('user_divisions')) {
            Schema::create('user_divisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('division_id')->constrained('divisions')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'division_id']);
                $table->index('division_id');
            });
        }

        // 4. Create user_supervision_overrides table
        if (!Schema::hasTable('user_supervision_overrides')) {
            Schema::create('user_supervision_overrides', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('empty_scope_policy', 32)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        // 5. Backfill existing roles based on legacy constants
        $branchWideNames = array_values(array_unique(array_merge(
            Role::SYSTEM_ADMIN_NAMES,
            Role::CHAIRMAN_NAMES,
            Role::BRANCH_MANAGER_NAMES,
            ['مدير عام', 'المدير التنفيذي', 'مدير تنفيذي'],
            Role::GENERAL_SUPERVISOR_NAMES,
            Role::HEAD_OF_GUIDANCE_NAMES
        )));

        $roles = DB::table('roles')->get(['id', 'name']);
        foreach ($roles as $role) {
            $name = trim((string) $role->name);

            if (in_array($name, $branchWideNames, true)) {
                DB::table('roles')->where('id', $role->id)->update([
                    'supervision_mode'   => 'branch_wide',
                    'scope_category'     => null,
                    'scope_dimensions'   => null,
                    'empty_scope_policy' => 'branch_fallback',
                ]);
            } elseif (
                in_array($name, Role::VICE_PRINCIPAL_NAMES, true)
                || (str_contains($name, 'وكيل') && !str_contains($name, 'ولي') && !str_contains($name, 'طالب'))
            ) {
                DB::table('roles')->where('id', $role->id)->update([
                    'supervision_mode'   => 'scoped',
                    'scope_category'     => 'academic_leadership',
                    'scope_dimensions'   => json_encode(['sections', 'grades', 'divisions', 'teachers']),
                    'empty_scope_policy' => 'branch_fallback',
                ]);
            } elseif (in_array($name, Role::ACADEMIC_MENTOR_NAMES, true)) {
                DB::table('roles')->where('id', $role->id)->update([
                    'supervision_mode'   => 'scoped',
                    'scope_category'     => 'academic_guidance',
                    'scope_dimensions'   => json_encode(['subjects', 'sections', 'grades', 'teachers']),
                    'empty_scope_policy' => 'strict_empty',
                ]);
            } elseif (in_array($name, Role::ADMIN_SUPERVISOR_NAMES, true)) {
                DB::table('roles')->where('id', $role->id)->update([
                    'supervision_mode'   => 'scoped',
                    'scope_category'     => 'admin_supervision',
                    'scope_dimensions'   => json_encode(['teachers', 'sections', 'grades', 'divisions']),
                    'empty_scope_policy' => 'strict_empty',
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_supervision_overrides');
        Schema::dropIfExists('user_divisions');
        Schema::dropIfExists('user_grades');

        Schema::table('roles', function (Blueprint $table) {
            $cols = array_filter([
                'supervision_mode',
                'scope_category',
                'scope_dimensions',
                'empty_scope_policy',
            ], fn (string $c) => Schema::hasColumn('roles', $c));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
