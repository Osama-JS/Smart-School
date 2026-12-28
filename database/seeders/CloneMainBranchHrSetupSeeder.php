<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CloneMainBranchHrSetupSeeder extends Seeder
{
    public function run(): void
    {
        $sourceBranch = DB::table('branches')->where('id', 1)->first()
            ?? DB::table('branches')->orderBy('id')->first();

        if (! $sourceBranch) {
            $this->command?->error('No source branch found.');
            return;
        }

        $sourceShifts = DB::table('shifts')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceLeaveTypes = DB::table('leave_types')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceViolationTypes = DB::table('violation_types')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceTemplates = DB::table('appraisal_templates')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceKpisByTemplate = DB::table('appraisal_kpis')
            ->whereIn('template_id', $sourceTemplates->pluck('id'))
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->groupBy('template_id');

        $sourceJobGradeNames = DB::table('job_grades')
            ->where('branch_id', $sourceBranch->id)
            ->pluck('name', 'id');

        $sourceCycles = DB::table('appraisal_cycles')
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

        $this->command?->info("Source branch: [{$sourceBranch->id}] {$sourceBranch->name}");

        foreach ($targetBranches as $targetBranch) {
            $counts = [
                'shifts'              => 0,
                'leave_types'         => 0,
                'violation_types'     => 0,
                'appraisal_templates' => 0,
                'appraisal_kpis'      => 0,
                'appraisal_cycles'    => 0,
            ];

            $now = now();

            DB::transaction(function () use (
                $targetBranch,
                $sourceShifts,
                $sourceLeaveTypes,
                $sourceViolationTypes,
                $sourceTemplates,
                $sourceKpisByTemplate,
                $sourceJobGradeNames,
                $sourceCycles,
                $now,
                &$counts
            ) {
                // 1. Shifts
                foreach ($sourceShifts as $src) {
                    $exists = DB::table('shifts')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $src->name)
                        ->exists();

                    if (! $exists) {
                        DB::table('shifts')->insert([
                            'branch_id'            => $targetBranch->id,
                            'name'                 => $src->name,
                            'start_time'           => $src->start_time,
                            'end_time'             => $src->end_time,
                            'grace_period_minutes' => $src->grace_period_minutes,
                            'is_active'            => $src->is_active,
                            'created_at'           => $now,
                            'updated_at'           => $now,
                        ]);
                        $counts['shifts']++;
                    }
                }

                // 2. Leave Types
                foreach ($sourceLeaveTypes as $src) {
                    $exists = DB::table('leave_types')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $src->name)
                        ->exists();

                    if (! $exists) {
                        DB::table('leave_types')->insert([
                            'branch_id'            => $targetBranch->id,
                            'name'                 => $src->name,
                            'default_days'         => $src->default_days,
                            'is_paid'              => $src->is_paid,
                            'requires_balance'     => $src->requires_balance,
                            'max_days_per_request' => $src->max_days_per_request,
                            'allow_exception'      => $src->allow_exception,
                            'requires_attachment'  => $src->requires_attachment,
                            'is_active'            => $src->is_active,
                            'created_at'           => $now,
                            'updated_at'           => $now,
                        ]);
                        $counts['leave_types']++;
                    }
                }

                // 3. Violation Types
                foreach ($sourceViolationTypes as $src) {
                    $exists = DB::table('violation_types')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $src->name)
                        ->exists();

                    if (! $exists) {
                        DB::table('violation_types')->insert([
                            'branch_id'          => $targetBranch->id,
                            'name'               => $src->name,
                            'description'        => $src->description,
                            'first_time_action'  => $src->first_time_action,
                            'second_time_action' => $src->second_time_action,
                            'third_time_action'  => $src->third_time_action,
                            'follow_up_role_id'  => $src->follow_up_role_id,
                            'execution_role_id'  => $src->execution_role_id,
                            'is_active'          => $src->is_active,
                            'created_at'         => $now,
                            'updated_at'         => $now,
                        ]);
                        $counts['violation_types']++;
                    }
                }

                // 4. Appraisal Templates & KPIs
                $targetJobGradesByName = DB::table('job_grades')
                    ->where('branch_id', $targetBranch->id)
                    ->pluck('id', 'name');

                foreach ($sourceTemplates as $srcTpl) {
                    $exists = DB::table('appraisal_templates')
                        ->where('branch_id', $targetBranch->id)
                        ->where('title', $srcTpl->title)
                        ->exists();

                    if (! $exists) {
                        $targetJobGradeId = null;
                        if ($srcTpl->job_grade_id) {
                            $jgName = $sourceJobGradeNames[$srcTpl->job_grade_id] ?? null;
                            $targetJobGradeId = $jgName ? ($targetJobGradesByName[$jgName] ?? null) : null;
                        }

                        $newTemplateId = DB::table('appraisal_templates')->insertGetId([
                            'branch_id'    => $targetBranch->id,
                            'title'        => $srcTpl->title,
                            'job_grade_id' => $targetJobGradeId,
                            'description'  => $srcTpl->description,
                            'is_active'    => $srcTpl->is_active,
                            'created_at'   => $now,
                            'updated_at'   => $now,
                        ]);
                        $counts['appraisal_templates']++;

                        foreach ($sourceKpisByTemplate[$srcTpl->id] ?? [] as $kpi) {
                            DB::table('appraisal_kpis')->insert([
                                'template_id'     => $newTemplateId,
                                'name'            => $kpi->name,
                                'category'        => $kpi->category,
                                'evaluator_roles' => $kpi->evaluator_roles,
                                'description'     => $kpi->description,
                                'weight'          => $kpi->weight,
                                'order'           => $kpi->order,
                                'created_at'      => $now,
                                'updated_at'      => $now,
                            ]);
                            $counts['appraisal_kpis']++;
                        }
                    }
                }

                // 5. Appraisal Cycles
                foreach ($sourceCycles as $src) {
                    $exists = DB::table('appraisal_cycles')
                        ->where('branch_id', $targetBranch->id)
                        ->where('title', $src->title)
                        ->exists();

                    if (! $exists) {
                        DB::table('appraisal_cycles')->insert([
                            'branch_id'               => $targetBranch->id,
                            'title'                   => $src->title,
                            'type'                    => $src->type,
                            'requires_self_appraisal' => $src->requires_self_appraisal,
                            'start_date'              => $src->start_date,
                            'end_date'                => $src->end_date,
                            'status'                  => $src->status,
                            'created_at'              => $now,
                            'updated_at'              => $now,
                        ]);
                        $counts['appraisal_cycles']++;
                    }
                }
            });

            $this->command?->info(sprintf(
                'Branch [%d] %s -> created: shifts=%d, leave_types=%d, violation_types=%d, appraisal_templates=%d, appraisal_kpis=%d, appraisal_cycles=%d',
                $targetBranch->id,
                $targetBranch->name,
                $counts['shifts'],
                $counts['leave_types'],
                $counts['violation_types'],
                $counts['appraisal_templates'],
                $counts['appraisal_kpis'],
                $counts['appraisal_cycles']
            ));
        }
    }
}
