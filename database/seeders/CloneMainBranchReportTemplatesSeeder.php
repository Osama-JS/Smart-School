<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CloneMainBranchReportTemplatesSeeder extends Seeder
{
    private function normalizeName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
    }

    public function run(): void
    {
        $sourceBranch = DB::table('branches')->where('id', 1)->first()
            ?? DB::table('branches')->orderBy('id')->first();

        if (! $sourceBranch) {
            $this->command?->error('No source branch found.');
            return;
        }

        $sourceTemplates = DB::table('report_templates')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceFieldsByTemplate = DB::table('report_template_fields')
            ->whereIn('report_template_id', $sourceTemplates->pluck('id'))
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->groupBy('report_template_id');

        $sourceJobGradeNames = DB::table('job_grades')
            ->where('branch_id', $sourceBranch->id)
            ->pluck('name', 'id');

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
            $createdTemplates = 0;
            $createdFields = 0;
            $now = now();

            DB::transaction(function () use (
                $targetBranch,
                $sourceTemplates,
                $sourceFieldsByTemplate,
                $sourceJobGradeNames,
                $now,
                &$createdTemplates,
                &$createdFields
            ) {
                $targetJobGradesByNormName = [];
                foreach (DB::table('job_grades')->where('branch_id', $targetBranch->id)->get(['id', 'name']) as $jg) {
                    $targetJobGradesByNormName[$this->normalizeName($jg->name)] = $jg->id;
                }

                $mapToExecutive = in_array((int) $targetBranch->id, [2, 3], true);

                foreach ($sourceTemplates as $srcTpl) {
                    $exists = DB::table('report_templates')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $srcTpl->name)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $targetJobGradeId = null;
                    if ($srcTpl->job_grade_id) {
                        $srcJgName = $sourceJobGradeNames[$srcTpl->job_grade_id] ?? null;
                        $normName = $srcJgName ? $this->normalizeName($srcJgName) : null;

                        if ($mapToExecutive && in_array($normName, ['وكيل', 'المشرف العام'], true)) {
                            $normName = 'المدير التنفيذي';
                        }

                        $targetJobGradeId = $normName ? ($targetJobGradesByNormName[$normName] ?? null) : null;
                    }

                    $newTemplateId = DB::table('report_templates')->insertGetId([
                        'branch_id'    => $targetBranch->id,
                        'job_grade_id' => $targetJobGradeId,
                        'name'         => $srcTpl->name,
                        'description'  => $srcTpl->description,
                        'period_type'  => $srcTpl->period_type,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                    $createdTemplates++;

                    foreach ($sourceFieldsByTemplate[$srcTpl->id] ?? [] as $field) {
                        DB::table('report_template_fields')->insert([
                            'report_template_id' => $newTemplateId,
                            'name'               => $field->name,
                            'type'               => $field->type,
                            'options'            => $field->options,
                            'is_required'        => $field->is_required,
                            'order'              => $field->order,
                            'created_at'         => $now,
                            'updated_at'         => $now,
                        ]);
                        $createdFields++;
                    }
                }
            });

            $this->command?->info(sprintf(
                'Branch [%d] %s -> created: templates=%d, fields=%d',
                $targetBranch->id,
                $targetBranch->name,
                $createdTemplates,
                $createdFields
            ));
        }
    }
}
