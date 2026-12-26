<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\JobGrade;
use App\Models\ReportTemplate;
use App\Models\ReportTemplateField;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LabTemplates1448Seeder extends Seeder
{
    /**
     * إضافة/تحديث قوالب المعمل / المختبر المدرسي الرسمية الـ 9 (مدارس القيم الأهلية — 1448 هـ)
     * مرتبطة بالدرجة الوظيفية: امين معمل.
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
        $gradeCandidates = [
            'امين معمل',
            'أمين معمل',
            'امين المعمل',
            'أمين المعمل',
            'امينة معمل',
            'أمينة المعمل',
            'امين مختبر',
            'أمين المختبر',
        ];

        $createdCount = 0;
        $updatedCount = 0;
        $skippedWithReports = 0;
        $fieldsCreated = 0;

        DB::transaction(function () use ($branches, $allJobGrades, $templates, $gradeCandidates, &$createdCount, &$updatedCount, &$skippedWithReports, &$fieldsCreated) {
            foreach ($branches as $branch) {
                $branchJobGrades = $allJobGrades->where('branch_id', $branch->id)->values();
                $matchedGrade = $this->matchJobGrade($branchJobGrades, $gradeCandidates);

                if (!$matchedGrade) {
                    $matchedGrade = JobGrade::withoutGlobalScopes()->firstOrCreate(
                        [
                            'branch_id' => $branch->id,
                            'name'      => 'امين معمل',
                        ],
                        [
                            'level' => 6,
                        ]
                    );
                    $allJobGrades->push($matchedGrade);
                }

                foreach ($templates as $tpl) {
                    $template = ReportTemplate::withoutGlobalScopes()->firstOrCreate(
                        [
                            'branch_id' => $branch->id,
                            'name'      => $tpl['name'],
                        ],
                        [
                            'job_grade_id' => $matchedGrade->id,
                            'description'  => $tpl['description'],
                            'period_type'  => $tpl['period_type'],
                        ]
                    );

                    if ($template->wasRecentlyCreated) {
                        $createdCount++;
                    } elseif ($template->job_grade_id === null) {
                        $template->update(['job_grade_id' => $matchedGrade->id]);
                    }

                    $existingFieldsCount = $template->fields()->count();
                    $hasReports = $template->reports()->count() > 0;

                    if ($existingFieldsCount > 0 && $hasReports) {
                        $skippedWithReports++;
                        continue;
                    }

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

        $this->command?->info("✅ LabTemplates1448Seeder: أُنشئ {$createdCount} قالب، حُدّث {$updatedCount} قالب ({$fieldsCreated} حقل)، وتُخطّي {$skippedWithReports} قالب لوجود تقارير مرفوعة، عبر {$branches->count()} فرع.");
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
            $curOptions = empty($cur->options) ? null : $cur->options;
            $desiredOptions = empty($desired['options']) ? null : $desired['options'];
            if ($curOptions !== $desiredOptions) {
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
        return [
            // 1. كشف الاستعارة (المعمل) - 3 حقول
            [
                'name'        => 'كشف الاستعارة (المعمل)',
                'description' => 'كشف الاستعارة الشهري لأدوات وأجهزة المعمل من قبل المعلمين وحالة الأصناف قبل الاستعارة وعند الإعادة.',
                'period_type' => 'monthly',
                'fields'      => [
                    ['name' => 'الشهر', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول الاستعارة',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اسم المعلم',
                            'اسم الصنف المستعار',
                            'تاريخ الاستعارة',
                            'حالة الصنف قبل الاستعارة',
                            'تاريخ الإعادة',
                            'حالة الصنف عند الإعادة',
                            'ملاحظات',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'صورة الكشف الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ],

            // 2. كشف الاستهلاك السنوي (المعمل) - 6 حقول
            [
                'name'        => 'كشف الاستهلاك السنوي (المعمل)',
                'description' => 'كشف إجمالي الكميات المستهلكة شهرياً من أصناف ومواد المعمل خلال العام الدراسي.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'العام الدراسي', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول إجمالي الكمية المستهلكة شهرياً خلال السنة',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اسم الصنف',
                            'الوحدة',
                            'أكتوبر',
                            'نوفمبر',
                            'ديسمبر',
                            'يناير',
                            'فبراير',
                            'مارس',
                            'أبريل',
                            'مايو',
                            'الإجمالي',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'اسم أمين / أمينة المعمل', 'type' => 'text', 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'اسم المدير / المديرة', 'type' => 'text', 'is_required' => false],
                    ['name' => 'ملاحظات', 'type' => 'textarea', 'is_required' => false],
                ],
            ],

            // 3. كشف الاستهلاك الشهري (المعمل) - 6 حقول
            [
                'name'        => 'كشف الاستهلاك الشهري (المعمل)',
                'description' => 'كشف الاستهلاك الشهري لأصناف ومواد المختبر من واقع التجارب المنفذة خلال الشهر.',
                'period_type' => 'monthly',
                'fields'      => [
                    ['name' => 'الشهر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'العام الدراسي', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول إجمالي الكمية المستهلكة خلال الشهر',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اسم الصنف',
                            'الوحدة',
                            'الأسبوع الأول',
                            'الأسبوع الثاني',
                            'الأسبوع الثالث',
                            'الأسبوع الرابع',
                            'الإجمالي',
                            'ملاحظات',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'اسم أمين / أمينة المختبر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'اسم مدير / مديرة المدرسة', 'type' => 'text', 'is_required' => false],
                ],
            ],

            // 4. كشف الزيارات (المعمل) - 2 حقل
            [
                'name'        => 'كشف الزيارات (المعمل)',
                'description' => 'كشف توثيق الزيارات الميدانية والإشرافية للمعمل وملاحظات الزوار.',
                'period_type' => 'monthly',
                'fields'      => [
                    [
                        'name'        => 'جدول الزيارات',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اليوم والتاريخ',
                            'اسم الزائر',
                            'الجهة',
                            'سبب الزيارة',
                            'ملاحظات الزائر',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'صورة الكشف الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ],

            // 5. متابعة سير حصص المعمل - 3 حقول
            [
                'name'        => 'متابعة سير حصص المعمل',
                'description' => 'جدول أسبوعي لمتابعة سير الحصص العملية في المعمل من الحصة الأولى حتى الحصة السابعة.',
                'period_type' => 'weekly',
                'fields'      => [
                    ['name' => 'الأسبوع / التاريخ', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول متابعة سير حصص المعمل',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اليوم',
                            'الحصة الأولى',
                            'الحصة الثانية',
                            'الحصة الثالثة',
                            'الحصة الرابعة',
                            'الحصة الخامسة',
                            'الحصة السادسة',
                            'الحصة السابعة',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'ملاحظات', 'type' => 'textarea', 'is_required' => false],
                ],
            ],

            // 6. محضر كسر أو إتلاف أدوات المعمل - 2 حقل
            [
                'name'        => 'محضر كسر أو إتلاف أدوات المعمل',
                'description' => 'محضر توثيق حالات كسر أو إتلاف أدوات وأجهزة المعمل وسببها والمتسبب فيها والإجراء المتخذ.',
                'period_type' => 'custom',
                'fields'      => [
                    [
                        'name'        => 'جدول كسر أو إتلاف أدوات المعمل',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اليوم والتاريخ',
                            'الصف والشعبة',
                            'الحصة',
                            'اسم المعلم',
                            'الأداة التالفة / المكسورة',
                            'سبب الكسر',
                            'الشخص المسبب للكسر',
                            'الإجراء',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'صورة المحضر الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ],

            // 7. نموذج الخلاصة والتقرير الشهري للمعمل المخبري - 6 حقول
            [
                'name'        => 'نموذج الخلاصة والتقرير الشهري للمعمل المخبري',
                'description' => 'خلاصة التقرير الشهري للتجارب المخبرية المنفذة مقارنة بالخطة لكل مدرس ومادة وشعبة.',
                'period_type' => 'monthly',
                'fields'      => [
                    ['name' => 'الشهر', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول خلاصة التجارب الشهرية',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اسم المدرس',
                            'المادة',
                            'الصف والشعبة',
                            'عدد التجارب المطلوب إجراؤها (حسب الخطة)',
                            'عدد التجارب التي أجريت فعلياً (حسب سجل العمل المخبري)',
                            'النسبة المئوية للتجارب التي أجريت',
                            'مجموع التجارب التي أجراها كل مدرس',
                            'ملاحظات',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'مجموع التجارب التي أجريت خلال الشهر', 'type' => 'number', 'is_required' => true],
                    ['name' => 'اسم أمين / أمينة المختبر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'اسم مدير / مديرة المدرسة', 'type' => 'text', 'is_required' => false],
                ],
            ],

            // 8. نموذج إعداد الخطة السنوية للمختبر المدرسي - 5 حقول
            [
                'name'        => 'نموذج إعداد الخطة السنوية للمختبر المدرسي',
                'description' => 'الخطة السنوية العامة للمختبر المدرسي (الفعاليات والأنشطة، الأهداف، الأساليب، الفترة الزمنية للتنفيذ، التقويم، والملحوظات).',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'العام الدراسي', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول الخطة السنوية للمختبر',
                        'type'        => 'custom_table',
                        'options'     => [
                            'الفعاليات والأنشطة',
                            'الأهداف',
                            'الأنشطة والأساليب',
                            'الفترة الزمنية للتنفيذ (الأشهر)',
                            'التقويم',
                            'ملحوظات',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'اسم أمين / أمينة المختبر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'اسم مدير / مديرة المدرسة', 'type' => 'text', 'is_required' => false],
                ],
            ],

            // 9. سجل تحضير الدروس العملية (سجل العمل المخبري اليومي) - 8 حقول
            [
                'name'        => 'سجل تحضير الدروس العملية (سجل العمل المخبري اليومي)',
                'description' => 'نموذج سجل العمل المخبري اليومي لتحضير الدروس والتجارب العملية وتوثيق الأدوات والمستهلك والكسر والنواقص.',
                'period_type' => 'daily',
                'fields'      => [
                    ['name' => 'موضوع الدرس أو التجربة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'المادة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الصف', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم مدرس المادة', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول سجل العمل المخبري اليومي',
                        'type'        => 'custom_table',
                        'options'     => [
                            'يوم وتاريخ طلب الحصة',
                            'يوم وتاريخ أداء الحصة (التجربة)',
                            'الصف والشعبة',
                            'الحصة',
                            'المكان (المختبر / الفصل)',
                            'الأجهزة والأدوات والمواد المطلوبة',
                            'المستهلك والكسر (اسم الصنف)',
                            'المستهلك والكسر (الوحدة والكمية)',
                            'ملحوظات أمين المختبر',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'الأدوات والمواد الناقصة', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'التحرك الإيجابي لاستكمال النقص إن وجد', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'صورة السجل الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ],
        ];
    }
}
