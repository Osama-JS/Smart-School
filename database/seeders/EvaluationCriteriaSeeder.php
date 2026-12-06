<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\EvaluationCriteria;
use Illuminate\Database\Seeder;

class EvaluationCriteriaSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::withoutGlobalScopes()->get();

        if ($branches->isEmpty()) {
            EvaluationCriteria::ensureDefaults(null);
            return;
        }

        foreach ($branches as $branch) {
            EvaluationCriteria::ensureDefaults($branch->id);
        }

        $this->command?->info('✅ تم بذر معايير تقييم المعلمين والطلاب الافتراضية لجميع الفروع.');
    }
}
