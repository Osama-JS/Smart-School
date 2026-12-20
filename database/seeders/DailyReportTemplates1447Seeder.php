<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\JobGrade;
use App\Models\ReportTemplate;
use App\Models\ReportTemplateField;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DailyReportTemplates1447Seeder extends Seeder
{
    /**
     * إضافة/تحديث قوالب التقارير اليومية الرسمية الـ 23 (مدارس القيم الأهلية — 1447 هـ)
     * باستخدام نوع الجدول الديناميكي (custom_table) المطابق تماماً للأعمدة الورقية.
     * آمن وقابل لإعادة التشغيل (Idempotent): لا يعدّل حقول أي قالب يحتوي على تقارير مرفوعة.
     */
    public function run(): void
    {
        $branches = Branch::withoutGlobalScopes()->get();

        if ($branches->isEmpty()) {
            $this->command?->warn('⚠️ لا توجد فروع مسجلة في قاعدة البيانات.');
            return;
        }

        $allJobGrades = JobGrade::withoutGlobalScopes()->get();
        $templates = $this->getTemplatesData();

        $createdCount = 0;
        $updatedCount = 0;
        $skippedWithReports = 0;
        $fieldsCreated = 0;

        DB::transaction(function () use ($branches, $allJobGrades, $templates, &$createdCount, &$updatedCount, &$skippedWithReports, &$fieldsCreated) {
            foreach ($branches as $branch) {
                $branchJobGrades = $allJobGrades->where('branch_id', $branch->id)->values();
                if ($branchJobGrades->isEmpty()) {
                    $branchJobGrades = $allJobGrades;
                }

                foreach ($templates as $tpl) {
                    $matchedGrade = $this->matchJobGrade($branchJobGrades, $tpl['grade_candidates']);

                    $template = ReportTemplate::withoutGlobalScopes()->firstOrCreate(
                        [
                            'branch_id' => $branch->id,
                            'name'      => $tpl['name'],
                        ],
                        [
                            'job_grade_id' => $matchedGrade?->id,
                            'description'  => $tpl['description'],
                            'period_type'  => 'daily',
                        ]
                    );

                    if ($template->wasRecentlyCreated) {
                        $createdCount++;
                    } elseif ($template->job_grade_id === null && $matchedGrade) {
                        $template->update(['job_grade_id' => $matchedGrade->id]);
                    }

                    $existingFieldsCount = $template->fields()->count();
                    $hasReports = $template->reports()->count() > 0;

                    if ($existingFieldsCount > 0 && $hasReports) {
                        $skippedWithReports++;
                        continue;
                    }

                    // مقارنة الحقول الحالية بالجديدة لتجنب الكتابة غير الضرورية عند إعادة التشغيل
                    if ($existingFieldsCount > 0 && $this->fieldsMatch($template, $tpl['fields'])) {
                        continue;
                    }

                    if ($existingFieldsCount > 0) {
                        $template->fields()->delete();
                        $updatedCount++;
                    }

                    foreach ($tpl['fields'] as $index => $field) {
                        ReportTemplateField::create([
                            'report_template_id' => $template->id,
                            'name'               => $field['name'],
                            'type'               => $field['type'],
                            'options'            => $field['options'] ?? null,
                            'is_required'        => (bool) ($field['is_required'] ?? false),
                            'order'              => $index,
                        ]);
                        $fieldsCreated++;
                    }
                }
            }
        });

        $this->command?->info("✅ DailyReportTemplates1447Seeder: أُنشئ {$createdCount} قالب، حُدّث {$updatedCount} قالب ({$fieldsCreated} حقل)، وتُخطّي {$skippedWithReports} قالب لوجود تقارير مرفوعة، عبر {$branches->count()} فرع.");
    }

    private function fieldsMatch(ReportTemplate $template, array $desiredFields): bool
    {
        $existing = $template->fields()->orderBy('order')->get(['name', 'type', 'options', 'is_required']);
        if ($existing->count() !== count($desiredFields)) {
            return false;
        }

        foreach ($desiredFields as $idx => $desired) {
            $cur = $existing[$idx];
            if ($cur->name !== $desired['name'] || $cur->type !== $desired['type']) {
                return false;
            }
            if ((bool) $cur->is_required !== (bool) ($desired['is_required'] ?? false)) {
                return false;
            }
            if (($cur->options ?? null) !== ($desired['options'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function normalizeArabic(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = str_replace(['أ', 'إ', 'آ'], 'ا', $value);
        $value = str_replace('ة', 'ه', $value);
        $value = str_replace('ى', 'ي', $value);

        return mb_strtolower($value, 'UTF-8');
    }

    private function matchJobGrade(Collection $branchJobGrades, array $candidates): ?JobGrade
    {
        foreach ($candidates as $candidate) {
            $needle = $this->normalizeArabic($candidate);
            $exact = $branchJobGrades->first(
                fn (JobGrade $jg) => $this->normalizeArabic((string) $jg->name) === $needle
            );
            if ($exact) {
                return $exact;
            }
        }

        foreach ($candidates as $candidate) {
            $needle = $this->normalizeArabic($candidate);
            $partial = $branchJobGrades->first(
                fn (JobGrade $jg) => str_contains($this->normalizeArabic((string) $jg->name), $needle)
            );
            if ($partial) {
                return $partial;
            }
        }

        return null;
    }

    private function getTemplatesData(): array
    {
        $standardNotes = [
            'أهم المشاكل والإجراءات المتخذة لحلها',
            'أهم المعوقات والإجراءات المطلوبة لإزالتها',
            'أهم المقترحات التطويرية',
            'أهم التوصيات',
        ];

        $leadershipNotes = [
            'أهم المشاكل والإجراءات المتخذة لحلها',
            'أهم المعوقات والإجراءات المطلوبة لإزالتها',
            'أهم المقترحات التطويرية',
            'أهم التوجيهات',
        ];

        $dataSourceCols = [
            'classroom_visits'    => ['day', 'date', 'teacher_name', 'visit_type', 'notes', 'evaluation'],
            'employee_violations' => ['employee_name', 'violation_type', 'violation_date', 'action_taken', 'details'],
            'teacher_absences'    => ['day', 'date', 'teacher_name', 'attendance_type', 'late_minutes'],
            'employee_leaves'     => ['employee_name', 'leave_type', 'start_date', 'end_date', 'days_count', 'reason', 'status'],
            'parent_visits'       => ['day', 'date', 'visitor_name', 'visitor_relation', 'student_name', 'purpose', 'notes'],
            'student_violations'  => ['date', 'student_name', 'grade_name', 'division_name', 'violation_type', 'action_taken', 'status'],
            'clinic_visits'       => ['date', 'student_name', 'grade_name', 'division_name', 'symptoms', 'action_taken', 'status'],
            'meetings'            => ['date', 'meeting_time', 'meeting_title', 'meeting_type', 'participants_count', 'recommendations'],
        ];

        $ct = fn (string $name, array $columns, bool $required = false): array => [
            'name'        => $name,
            'type'        => 'custom_table',
            'options'     => $columns,
            'is_required' => $required,
        ];

        $ds = fn (string $name, string $source, bool $required = false): array => [
            'name'        => $name,
            'type'        => 'data_source',
            'options'     => [
                'source'  => $source,
                'columns' => $dataSourceCols[$source],
            ],
            'is_required' => $required,
        ];

        $dailyTasksTable = fn (string $thirdCol = 'تاريخ التنفيذ'): array => $ct(
            '1- المهام اليومية',
            ['أهم المهام اليومية المنفذة', 'أهم المهام المؤجلة', $thirdCol],
            true
        );

        $visitorsTable = fn (string $title = '2- الزوار'): array => $ct(
            $title,
            ['اسم الزائر', 'الغرض من الزيارة', 'الإجراء المتخذ', 'الملاحظات']
        );

        $notesField = fn (string $title, bool $isLeadership = false): array => [
            'name'        => $title,
            'type'        => 'matrix_text',
            'options'     => $isLeadership ? $leadershipNotes : $standardNotes,
            'is_required' => false,
        ];

        return [
            // 1. التقرير اليومي لمسؤول الأمن
            [
                'name'             => 'التقرير اليومي لمسؤول الأمن',
                'description'      => 'نموذج التقرير اليومي لمسؤول الأمن — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['الأمن', 'مسؤول الأمن', 'الخدمات'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $visitorsTable('2- الزوار'),
                    $ds('زيارات أولياء الأمور (آلي)', 'parent_visits'),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 2. التقرير اليومي لمعلم الرياضة
            [
                'name'             => 'التقرير اليومي لمعلم الرياضة',
                'description'      => 'نموذج التقرير اليومي لمعلم الرياضة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['معلم الرياضة', 'الرياضة', 'معلم الأنشطة', 'معلم'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- الأنشطة الرياضية', ['النشاط', 'نوعه', 'أهداف النشاط', 'المشاركون بالنشاط', 'مكان التنفيذ', 'وصف النشاط']),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 3. التقرير اليومي لمشرف الباص
            [
                'name'             => 'التقرير اليومي لمشرف الباص',
                'description'      => 'نموذج التقرير اليومي لمشرف الباص — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['إشراف الباصات', 'مشرف الباص', 'حركة الباصات'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- الحضور والغياب', ['اسم الطالب الغائب', 'الصف', 'الشعبة', 'سبب الغياب', 'الإجراء المتخذ']),
                    $ct('3- الأنشطة المقامة', ['النشاط', 'نوعه', 'أهداف النشاط', 'المشاركون بالنشاط', 'وصف النشاط']),
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 4. التقرير اليومي لمسؤول النظافة
            [
                'name'             => 'التقرير اليومي لمسؤول النظافة',
                'description'      => 'نموذج التقرير اليومي لمسؤول النظافة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['النظافة', 'مسؤول النظافة', 'الخدمات'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- مستوى النظافة', ['المرفق', 'مسؤول النظافة', 'مستوى النظافة', 'أهم الملاحظات']),
                    [
                        'name'        => 'التقييم العام لمستوى النظافة',
                        'type'        => 'select',
                        'options'     => ['ممتاز', 'جيد جداً', 'جيد', 'مقبول', 'ضعيف'],
                        'is_required' => false,
                    ],
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 5. التقرير اليومي لمسؤول الأنشطة
            [
                'name'             => 'التقرير اليومي لمسؤول الأنشطة',
                'description'      => 'نموذج التقرير اليومي لمسؤول الأنشطة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['رئيس قسم الأنشطة', 'رئيس قسم الانشطة', 'معلم الأنشطة'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- الأنشطة المقامة', ['النشاط', 'نوعه', 'أهداف النشاط', 'المشاركون بالنشاط', 'مكان التنفيذ', 'وصف النشاط']),
                    ['name' => 'توثيق صور النشاط', 'type' => 'image', 'options' => null, 'is_required' => false],
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 6. التقرير اليومي لأمين المعمل
            [
                'name'             => 'التقرير اليومي لأمين المعمل',
                'description'      => 'نموذج التقرير اليومي لأمين المعمل — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['أمين معمل', 'امين معمل', 'أمين المعمل', 'مصادر التعلم'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- التجارب المعملية', ['اسم المعلم', 'الصف', 'الشعبة', 'اسم التجربة', 'وصف التجربة', 'ملاحظات']),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 7. التقرير اليومي لأمين المكتبة
            [
                'name'             => 'التقرير اليومي لأمين المكتبة',
                'description'      => 'نموذج التقرير اليومي لأمين المكتبة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['أمين المكتبة', 'امين المكتبة', 'أمينة المكتبة', 'امينة المكتبة', 'مصادر التعلم'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- الأنشطة المكتبية', ['الصف', 'الشعبة', 'نوع النشاط', 'وصف النشاط']),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 8. التقرير اليومي لمسؤول الصحة
            [
                'name'             => 'التقرير اليومي لمسؤول الصحة',
                'description'      => 'نموذج التقرير اليومي لمسؤول الصحة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['الصحة المدرسية', 'مسؤول الصحة', 'مسؤولة الصحة', 'الصحة'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $visitorsTable('2- الزائرين'),
                    $ct('3- الطلاب الزائرين لغرفة الصحة المدرسية', ['اسم الطالب', 'الصف', 'الشعبة', 'سبب الزيارة', 'الإجراء المتخذ', 'ملاحظات']),
                    $ds('زيارات العيادة المدرسية (آلي)', 'clinic_visits'),
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 9. التقرير اليومي لمسؤول المراقبة
            [
                'name'             => 'التقرير اليومي لمسؤول المراقبة',
                'description'      => 'نموذج التقرير اليومي لمسؤول المراقبة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['المراقبة', 'مسؤول المراقبة', 'مسؤولة المراقبة', 'الأمن'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    [
                        'name'        => 'حالة كاميرات ونظام المراقبة',
                        'type'        => 'select',
                        'options'     => ['تعمل بالكامل', 'عطل جزئي', 'متوقفة'],
                        'is_required' => false,
                    ],
                    $notesField('2- الملاحظات العامة'),
                    ['name' => 'مرفق / لقطة رصد', 'type' => 'image', 'options' => null, 'is_required' => false],
                ],
            ],

            // 10. التقرير اليومي لشؤون الطلاب
            [
                'name'             => 'التقرير اليومي لشؤون الطلاب',
                'description'      => 'نموذج التقرير اليومي لشؤون الطلاب — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['شؤون الطلاب', 'أخصائي شؤون'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $visitorsTable('2- الزوار'),
                    $ds('زيارات أولياء الأمور (آلي)', 'parent_visits'),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 11. التقرير اليومي لحارس المدرسة
            [
                'name'             => 'التقرير اليومي لحارس المدرسة',
                'description'      => 'نموذج التقرير اليومي لحارس المدرسة — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['الحراسة', 'حارس المدرسة', 'الأمن'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $visitorsTable('2- الزوار'),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 12. التقرير اليومي لشؤون الموظفين
            [
                'name'             => 'التقرير اليومي لشؤون الموظفين',
                'description'      => 'نموذج التقرير اليومي لشؤون الموظفين — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['شؤون الموظفين', 'الموارد البشرية'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $ct('2- حالات الغياب / الإجازات', ['اسم الموظف', 'الحالة', 'الإجراء المتخذ', 'الملاحظات']),
                    $ds('حالات الإجازات (آلي)', 'employee_leaves'),
                    $ds('حالات الغياب والتأخر (آلي)', 'teacher_absences'),
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 13. التقرير اليومي للأرشيف
            [
                'name'             => 'التقرير اليومي للأرشيف',
                'description'      => 'نموذج التقرير اليومي للأرشيف — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['الأرشيف', 'الارشيف', 'سكرتارية'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $visitorsTable('2- الزوار'),
                    $ct('3- طلبات استلام وتسليم الوثائق', ['نوع الطلب', 'اسم الطالب', 'الصف', 'الشعبة', 'المرفقات', 'ملاحظات']),
                    ['name' => 'مرفقات الوثائق', 'type' => 'file', 'options' => null, 'is_required' => false],
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 14. التقرير اليومي للاستقبال
            [
                'name'             => 'التقرير اليومي للاستقبال',
                'description'      => 'نموذج التقرير اليومي للاستقبال — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['الاستقبال', 'سكرتارية'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $visitorsTable('2- الزوار'),
                    $ds('زيارات أولياء الأمور (آلي)', 'parent_visits'),
                    $ct('3- الطلاب المستأذنين للخروج أثناء الدوام', ['اسم الطالب', 'الصف', 'الشعبة', 'سبب الاستئذان', 'المرافق', 'صلة القرابة']),
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 15. التقرير اليومي للإعلام (مسؤول الإخراج)
            [
                'name'             => 'التقرير اليومي للإعلام (مسؤول الإخراج)',
                'description'      => 'نموذج التقرير اليومي للإعلام (مسؤول الإخراج) — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['الإعلام والاخراج', 'الإعلام والإخراج', 'مدير الإعلام'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $ct('2- أهم الأنشطة التي تم إخراجها', ['النشاط', 'نوع النشاط', 'ملاحظات']),
                    ['name' => 'نماذج الإخراج / المرفقات', 'type' => 'file', 'options' => null, 'is_required' => false],
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 16. التقرير اليومي للإعلام (مسؤول التصوير)
            [
                'name'             => 'التقرير اليومي للإعلام (مسؤول التصوير)',
                'description'      => 'نموذج التقرير اليومي للإعلام (مسؤول التصوير) — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['التصوير والمونتاج', 'مسؤول التصوير', 'مدير الإعلام', 'الإعلام والاخراج'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $ct('2- أهم الأنشطة التي تم تصويرها ومنتجتها', ['النشاط', 'نوع النشاط', 'ملاحظات']),
                    ['name' => 'نماذج التصوير', 'type' => 'image', 'options' => null, 'is_required' => false],
                    $notesField('3- الملاحظات العامة'),
                ],
            ],

            // 17. التقرير اليومي للسكرتارية
            [
                'name'             => 'التقرير اليومي للسكرتارية',
                'description'      => 'نموذج التقرير اليومي للسكرتارية — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['سكرتارية', 'السكرتارية'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $ct('2- الخطابات والتعاميم والمراسلات', ['خطاب / تعميم / مراسلات', 'الموضوع', 'العدد', 'الملاحظات']),
                    $visitorsTable('3- الزوار'),
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 18. التقرير اليومي للمدير التنفيذي
            [
                'name'             => 'التقرير اليومي للمدير التنفيذي',
                'description'      => 'نموذج التقرير اليومي للمدير التنفيذي — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['المدير التنفيذي', 'مدير تنفيذي'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $ct('2- أهم الملاحظات على الوحدات الإدارية التابعة', ['الوحدة الإدارية', 'الاسم', 'الملاحظة', 'الإجراء المتخذ']),
                    $ct('3- الاجتماعات المنعقدة', ['المستهدفون', 'محاور الاجتماع', 'مخرجات الاجتماع', 'ملاحظات']),
                    $ds('الاجتماعات المنعقدة (آلي)', 'meetings'),
                    $notesField('4- الملاحظات العامة', true),
                ],
            ],

            // 19. التقرير اليومي للمدير العام
            [
                'name'             => 'التقرير اليومي للمدير العام',
                'description'      => 'نموذج التقرير اليومي للمدير العام — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['المدير العام', 'المدير  العام', 'مدير عام'],
                'fields'           => [
                    $dailyTasksTable('تاريخ التنفيذ'),
                    $ct('2- أهم الملاحظات على الوحدات الإدارية التابعة', ['الوحدة الإدارية', 'الاسم', 'الملاحظة', 'الإجراء المتخذ']),
                    $ct('3- الاجتماعات المنعقدة', ['المستهدفون', 'محاور الاجتماع', 'مخرجات الاجتماع', 'ملاحظات']),
                    $ds('الاجتماعات المنعقدة (آلي)', 'meetings'),
                    $notesField('4- الملاحظات العامة', true),
                ],
            ],

            // 20. التقرير اليومي للمشرف الإداري
            [
                'name'             => 'التقرير اليومي للمشرف الإداري',
                'description'      => 'نموذج التقرير اليومي للمشرف الإداري — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['مشرف إداري', 'المشرف الإداري'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ds('2- غياب المعلمين (آلي)', 'teacher_absences'),
                    $ds('3- مخالفات المعلمين (آلي)', 'employee_violations'),
                    $ds('4- مخالفات الطلاب (آلي)', 'student_violations'),
                    $ct('5- متابعة المتأخرين دراسياً', ['اسم الطالب', 'الصف', 'الشعبة', 'نوع المشكلة', 'الإجراء المتخذ']),
                    $notesField('6- الملاحظات العامة'),
                ],
            ],

            // 21. التقرير اليومي للمشرف العام
            [
                'name'             => 'التقرير اليومي للمشرف العام',
                'description'      => 'نموذج التقرير اليومي للمشرف العام — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['المشرف العام', 'مشرف عام', 'المشرفة العامة', 'مشرفة عامة'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- البرامج والدورات والاجتماعات المنعقدة', ['البرنامج / الدورة / الاجتماع', 'الفئة المستهدفة', 'المحاور / المخرجات', 'الملاحظات']),
                    $ct('3- أهم الملاحظات على الوحدات الإدارية التابعة', ['اسم الموظف', 'الأداء', 'الملاحظة', 'الإجراء المتخذ']),
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 22. التقرير اليومي للموجه
            [
                'name'             => 'التقرير اليومي للموجه',
                'description'      => 'نموذج التقرير اليومي للموجه — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['موجه', 'الموجه', 'رئيس قسم التوجيه', 'رئيس قسم التوجية'],
                'fields'           => [
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- الاجتماعات المنعقدة', ['نوع الاجتماع (فردي - جماعي)', 'المستهدف / الفئة المستهدفة', 'المحاور / المخرجات', 'الملاحظات']),
                    $ds('3- الزيارات الصفية (آلي)', 'classroom_visits'),
                    $notesField('4- الملاحظات العامة'),
                ],
            ],

            // 23. التقرير اليومي للوكيل
            [
                'name'             => 'التقرير اليومي للوكيل',
                'description'      => 'نموذج التقرير اليومي للوكيل — مدارس القيم الأهلية (1447 هـ)',
                'grade_candidates' => ['وكيل', 'الوكيل', 'وكيلة', 'الوكيلة'],
                'fields'           => [
                    [
                        'name'        => 'المرحلة',
                        'type'        => 'select',
                        'options'     => ['المرحلة الأساسية', 'المرحلة الثانوية', 'الروضة والتمهيدي'],
                        'is_required' => true,
                    ],
                    $dailyTasksTable('فترة التنفيذ'),
                    $ct('2- الأنشطة المنفذة', ['نوع النشاط', 'ملاحظات']),
                    $ds('3- أبرز المشكلات وطريقة حلها (الطلاب)', 'student_violations'),
                    $ds('4- أبرز المشكلات وطريقة حلها (المعلمين)', 'employee_violations'),
                    [
                        'name'        => '5- الملاحظات على اليوم الدراسي',
                        'type'        => 'matrix_text',
                        'options'     => ['سير الطابور', 'سير الراحات', 'سير الخروج', 'أخرى'],
                        'is_required' => false,
                    ],
                    $notesField('6- الملاحظات العامة'),
                ],
            ],
        ];
    }
}
