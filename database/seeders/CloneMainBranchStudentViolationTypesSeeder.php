<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CloneMainBranchStudentViolationTypesSeeder extends Seeder
{
    public function run(): void
    {
        $sourceBranch = DB::table('branches')->where('id', 1)->first()
            ?? DB::table('branches')->orderBy('id')->first();

        if (! $sourceBranch) {
            $this->command?->error('No source branch found.');
            return;
        }

        $sourceRows = DB::table('student_violation_types')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $targetBranches = DB::table('branches')
            ->where('id', '!=', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        if ($targetBranches->isEmpty()) {
            $this->command?->warn('No target branches found.');
            return;
        }

        $this->command?->info("Source branch: [{$sourceBranch->id}] {$sourceBranch->name} ({$sourceRows->count()} records)");

        foreach ($targetBranches as $targetBranch) {
            $created = 0;
            $now = now();

            DB::transaction(function () use ($targetBranch, $sourceRows, $now, &$created) {
                foreach ($sourceRows as $src) {
                    $exists = DB::table('student_violation_types')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $src->name)
                        ->where('degree', $src->degree)
                        ->exists();

                    if (! $exists) {
                        DB::table('student_violation_types')->insert([
                            'branch_id'          => $targetBranch->id,
                            'name'               => $src->name,
                            'description'        => $src->description,
                            'degree'             => $src->degree,
                            'first_time_action'  => $src->first_time_action,
                            'second_time_action' => $src->second_time_action,
                            'third_time_action'  => $src->third_time_action,
                            'fourth_time_action' => $src->fourth_time_action,
                            'is_active'          => $src->is_active,
                            'created_at'         => $now,
                            'updated_at'         => $now,
                        ]);
                        $created++;
                    }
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
