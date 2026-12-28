<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CloneMainBranchAcademicStructureSeeder extends Seeder
{
    public function run(): void
    {
        $sourceBranch = DB::table('branches')->where('id', 1)->first()
            ?? DB::table('branches')->orderBy('id')->first();

        if (! $sourceBranch) {
            $this->command?->error('No source branch found.');
            return;
        }

        $sourceSections = DB::table('sections')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceGrades = DB::table('grades')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceSubjects = DB::table('subjects')
            ->where('branch_id', $sourceBranch->id)
            ->orderBy('id')
            ->get();

        $sourceGradeSubjects = DB::table('grade_subjects')
            ->whereIn('grade_id', $sourceGrades->pluck('id'))
            ->orderBy('id')
            ->get();

        $sourceDivisions = DB::table('divisions')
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
                'sections'       => 0,
                'grades'         => 0,
                'subjects'       => 0,
                'grade_subjects' => 0,
                'divisions'      => 0,
            ];

            $now = now();

            DB::transaction(function () use (
                $targetBranch,
                $sourceSections,
                $sourceGrades,
                $sourceSubjects,
                $sourceGradeSubjects,
                $sourceDivisions,
                $now,
                &$counts
            ) {
                $targetYear = DB::table('academic_years')
                    ->where('branch_id', $targetBranch->id)
                    ->where('is_active', true)
                    ->first()
                    ?? DB::table('academic_years')
                        ->where('branch_id', $targetBranch->id)
                        ->orderByDesc('id')
                        ->first();

                // 1. Sections
                $sectionMap = [];
                foreach ($sourceSections as $srcSection) {
                    $existing = DB::table('sections')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $srcSection->name)
                        ->first();

                    if (! $existing && $srcSection->name === 'الأساسية') {
                        $existing = DB::table('sections')
                            ->where('branch_id', $targetBranch->id)
                            ->whereIn('name', ['المرحلة الأساسية', 'المرحلة الاساسية', 'الاساسية'])
                            ->first();
                    }

                    if ($existing) {
                        $sectionMap[$srcSection->id] = $existing->id;
                    } else {
                        $sectionMap[$srcSection->id] = DB::table('sections')->insertGetId([
                            'branch_id'  => $targetBranch->id,
                            'name'       => $srcSection->name,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $counts['sections']++;
                    }
                }

                // 2. Grades (match by branch_id + name without filtering by section_id)
                $gradeMap = [];
                foreach ($sourceGrades as $srcGrade) {
                    $existing = DB::table('grades')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $srcGrade->name)
                        ->first();

                    if ($existing) {
                        $gradeMap[$srcGrade->id] = $existing->id;
                    } else {
                        $targetSectionId = $sectionMap[$srcGrade->section_id] ?? null;
                        if (! $targetSectionId) {
                            continue;
                        }

                        $gradeMap[$srcGrade->id] = DB::table('grades')->insertGetId([
                            'branch_id'  => $targetBranch->id,
                            'section_id' => $targetSectionId,
                            'name'       => $srcGrade->name,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $counts['grades']++;
                    }
                }

                // 3. Subjects
                $subjectMap = [];
                foreach ($sourceSubjects as $srcSubject) {
                    $existing = DB::table('subjects')
                        ->where('branch_id', $targetBranch->id)
                        ->where('name', $srcSubject->name)
                        ->first();

                    if ($existing) {
                        $subjectMap[$srcSubject->id] = $existing->id;
                    } else {
                        $subjectMap[$srcSubject->id] = DB::table('subjects')->insertGetId([
                            'branch_id'              => $targetBranch->id,
                            'name'                   => $srcSubject->name,
                            'icon'                   => $srcSubject->icon,
                            'weekly_oral_max'        => $srcSubject->weekly_oral_max,
                            'weekly_homework_max'    => $srcSubject->weekly_homework_max,
                            'monthly_behavior_max'   => $srcSubject->monthly_behavior_max,
                            'monthly_exam_max'       => $srcSubject->monthly_exam_max,
                            'semester_aggregate_max' => $srcSubject->semester_aggregate_max,
                            'final_exam_max'         => $srcSubject->final_exam_max,
                            'created_at'             => $now,
                            'updated_at'             => $now,
                        ]);
                        $counts['subjects']++;
                    }
                }

                // 4. Grade Subjects
                foreach ($sourceGradeSubjects as $gs) {
                    $targetGradeId = $gradeMap[$gs->grade_id] ?? null;
                    $targetSubjectId = $subjectMap[$gs->subject_id] ?? null;

                    if (! $targetGradeId || ! $targetSubjectId) {
                        continue;
                    }

                    $exists = DB::table('grade_subjects')
                        ->where('grade_id', $targetGradeId)
                        ->where('subject_id', $targetSubjectId)
                        ->exists();

                    if (! $exists) {
                        DB::table('grade_subjects')->insert([
                            'grade_id'   => $targetGradeId,
                            'subject_id' => $targetSubjectId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $counts['grade_subjects']++;
                    }
                }

                // 5. Divisions
                if ($targetYear) {
                    foreach ($sourceDivisions as $srcDiv) {
                        $targetGradeId = $gradeMap[$srcDiv->grade_id] ?? null;
                        if (! $targetGradeId) {
                            continue;
                        }

                        $exists = DB::table('divisions')
                            ->where('branch_id', $targetBranch->id)
                            ->where('grade_id', $targetGradeId)
                            ->where('academic_year_id', $targetYear->id)
                            ->where('name', $srcDiv->name)
                            ->exists();

                        if (! $exists) {
                            DB::table('divisions')->insert([
                                'branch_id'           => $targetBranch->id,
                                'academic_year_id'    => $targetYear->id,
                                'grade_id'            => $targetGradeId,
                                'name'                => $srcDiv->name,
                                'max_students'        => $srcDiv->max_students,
                                'homeroom_teacher_id' => null,
                                'created_at'          => $now,
                                'updated_at'          => $now,
                            ]);
                            $counts['divisions']++;
                        }
                    }
                } else {
                    $this->command?->warn("No academic year found for branch [{$targetBranch->id}] {$targetBranch->name}; skipping divisions.");
                }
            });

            $this->command?->info(sprintf(
                'Branch [%d] %s -> created: sections=%d, grades=%d, subjects=%d, grade_subjects=%d, divisions=%d',
                $targetBranch->id,
                $targetBranch->name,
                $counts['sections'],
                $counts['grades'],
                $counts['subjects'],
                $counts['grade_subjects'],
                $counts['divisions']
            ));
        }
    }
}
