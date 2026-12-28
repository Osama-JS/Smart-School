<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CloneMainBranchStudyPlanTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $sourceBranch = DB::table('branches')->where('id', 1)->first()
            ?? DB::table('branches')->orderBy('id')->first();

        if (! $sourceBranch) {
            $this->command?->error('No source branch found.');
            return;
        }

        $sourceTemplates = DB::table('study_plan_templates')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $hasTermNumber = Schema::hasColumn('semesters', 'term_number');
        $sourceSemesters = $hasTermNumber
            ? DB::table('semesters')
                ->whereIn('id', $sourceTemplates->pluck('semester_id')->filter())
                ->pluck('term_number', 'id')
            : collect();

        $targetBranches = DB::table('branches')
            ->where('id', '!=', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        if ($targetBranches->isEmpty()) {
            $this->command?->warn('No target branches found.');
            return;
        }

        $this->command?->info("Source branch: [{$sourceBranch->id}] {$sourceBranch->name} ({$sourceTemplates->count()} templates)");

        foreach ($targetBranches as $targetBranch) {
            $created = 0;
            $now = now();

            DB::transaction(function () use (
                $targetBranch,
                $sourceTemplates,
                $hasTermNumber,
                $sourceSemesters,
                $now,
                &$created
            ) {
                $targetYear = DB::table('academic_years')
                    ->where('branch_id', $targetBranch->id)
                    ->where('is_active', true)
                    ->first()
                    ?? DB::table('academic_years')
                        ->where('branch_id', $targetBranch->id)
                        ->orderByDesc('id')
                        ->first();

                $targetSemesters = $targetYear
                    ? DB::table('semesters')
                        ->where('academic_year_id', $targetYear->id)
                        ->orderBy('id')
                        ->get()
                    : collect();

                foreach ($sourceTemplates as $src) {
                    $exists = DB::table('study_plan_templates')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $src->name)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $targetSemesterId = null;
                    if ($src->semester_id && $targetSemesters->isNotEmpty()) {
                        $termNumber = $hasTermNumber ? ($sourceSemesters[$src->semester_id] ?? null) : null;
                        $matched = $termNumber !== null
                            ? $targetSemesters->firstWhere('term_number', $termNumber)
                            : null;
                        $targetSemesterId = ($matched ?? $targetSemesters->first())->id;
                    }

                    DB::table('study_plan_templates')->insert([
                        'branch_id'        => $targetBranch->id,
                        'academic_year_id' => $targetYear?->id,
                        'semester_id'      => $targetSemesterId,
                        'name'             => $src->name,
                        'month'            => $src->month,
                        'columns'          => $src->columns,
                        'weeks'            => $src->weeks,
                        'is_active'        => $src->is_active,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ]);
                    $created++;
                }
            });

            $this->command?->info(sprintf(
                'Branch [%d] %s -> created: %d',
                $targetBranch->id,
                $targetBranch->name,
                $created
            ));
        }
    }
}
