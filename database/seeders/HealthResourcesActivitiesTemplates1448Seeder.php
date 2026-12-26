<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\JobGrade;
use App\Models\ReportTemplate;
use App\Models\ReportTemplateField;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HealthResourcesActivitiesTemplates1448Seeder extends Seeder
{
    /**
     * إضافة/تحديث قوالب الصحة المدرسية والوسائل التعليمية والأنشطة والانتخابات الـ 24 (مدارس القيم الأهلية — 1448 هـ).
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

                foreach ($templates as $tpl) {
                    $matchedGrade = $this->matchJobGrade($branchJobGrades, $tpl['grade_candidates']);

                    if (!$matchedGrade) {
                        $matchedGrade = JobGrade::withoutGlobalScopes()->firstOrCreate(
                            [
                                'branch_id' => $branch->id,
                                'name'      => $tpl['fallback_grade_name'],
                            ],
                            [
                                'level' => $tpl['fallback_level'],
                            ]
                        );
                        $branchJobGrades->push($matchedGrade);
                        $allJobGrades->push($matchedGrade);
                    }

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

        $this->command?->info("✅ HealthResourcesActivitiesTemplates1448Seeder: أُنشئ {$createdCount} قالب، حُدّث {$updatedCount} قالب ({$fieldsCreated} حقل)، وتُخطّي {$skippedWithReports} قالب لوجود تقارير مرفوعة، عبر {$branches->count()} فرع.");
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
        $healthGrade = [
            'grade_candidates'    => ['الصحة المدرسية', 'الصحه المدرسيه', 'مسؤول الصحة', 'الصحة'],
            'fallback_grade_name' => 'الصحة المدرسية',
            'fallback_level'      => 5,
        ];

        $resourcesGrade = [
            'grade_candidates'    => ['مصادر التعلم', 'أمين مصادر التعلم', 'امين مصادر التعلم', 'الوسائل التعليمية'],
            'fallback_grade_name' => 'مصادر التعلم',
            'fallback_level'      => 5,
        ];

        $activitiesGrade = [
            'grade_candidates'    => ['رئيس قسم الانشطة', 'رئيس قسم الأنشطة', 'رئيس الانشطة', 'رئيس الأنشطة', 'معلم الأنشطة', 'معلم الانشطة'],
            'fallback_grade_name' => 'رئيس قسم الانشطة',
            'fallback_level'      => 5,
        ];

        $days = ['السبت', 'الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس'];

        $classCommitteeMembers = [
            'رائد الفصل',
            'عضو اللجنة الأول',
            'عضو اللجنة الثاني',
            'عضو اللجنة الثالث',
            'رئيس اللجنة الإشرافية للانتخابات',
        ];

        $councilCommitteeMembers = [
            'عضو اللجنة الأول',
            'عضو اللجنة الثاني',
            'عضو اللجنة الثالث',
            'رئيس اللجنة الإشرافية للانتخابات',
        ];

        $templates = [
            // ── Group A: الصحة المدرسية (2) ──
            array_merge($healthGrade, [
                'name'        => 'متابعة نظافة الأدوار',
                'description' => 'نموذج المتابعة الأسبوعية لنظافة أدوار المدرسة (الدور الأول – الرابع) وتقييم أداء عمال النظافة.',
                'period_type' => 'weekly',
                'fields'      => [
                    ['name' => 'الأسبوع / التاريخ', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول متابعة نظافة الأدوار',
                        'type'        => 'custom_table',
                        'options'     => ['الدور', 'اسم العامل', 'السبت', 'الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'ملاحظات'],
                        'is_required' => true,
                    ],
                    ['name' => 'ملاحظات عامة', 'type' => 'textarea', 'is_required' => false],
                ],
            ]),

            array_merge($healthGrade, [
                'name'        => 'سجل أعضاء جماعة الصحة',
                'description' => 'سجل بيانات طلاب جماعة الصحة المدرسية ومهامهم وأرقام هواتفهم خلال العام الدراسي.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'العام الدراسي', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول أعضاء جماعة الصحة',
                        'type'        => 'custom_table',
                        'options'     => ['الاسم', 'الصف', 'المهام', 'رقم الهاتف'],
                        'is_required' => true,
                    ],
                    ['name' => 'ملاحظات', 'type' => 'textarea', 'is_required' => false],
                ],
            ]),

            // ── Group B: مصادر التعلم (1) ──
            array_merge($resourcesGrade, [
                'name'        => 'سجل استعارة الوسائل التعليمية',
                'description' => 'سجل استعارة الوسائل التعليمية من قبل المعلمين وحالة الصنف عند الاستعارة وبعد الاسترجاع.',
                'period_type' => 'monthly',
                'fields'      => [
                    [
                        'name'        => 'جدول استعارة الوسائل التعليمية',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اسم المعلم المستلم',
                            'اسم الصنف',
                            'تاريخ الاستعارة',
                            'اليوم',
                            'حالة الصنف عند الاستعارة',
                            'تاريخ الاسترجاع',
                            'حالة الصنف بعد الاستعارة',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'صورة السجل الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ]),
        ];

        // ── Group C: رئيس قسم الانشطة — جماعات الأنشطة الـ 9 ──
        $activityGroups = [
            'كشف بأسماء جماعة القرآن',
            'كشف بأسماء جماعة الإلقاء',
            'كشف بأسماء جماعة الشعر',
            'كشف بأسماء جماعة الإنشاد',
            'كشف بأسماء جماعة الابتكارات والاختراعات',
            'كشف بأسماء جماعة الكشافة',
            'كشف بأسماء جماعة الرياضة',
            'كشف بأسماء جماعة الأنشطة',
            'كشف بأسماء جماعة الصحة',
        ];

        foreach ($activityGroups as $groupName) {
            $groupTitle = str_replace('كشف بأسماء ', '', $groupName);
            $templates[] = array_merge($activitiesGrade, [
                'name'        => $groupName,
                'description' => "كشف بأسماء الطلاب المشاركين في {$groupTitle} خلال العام الدراسي.",
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'العام الدراسي', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول أسماء أعضاء الجماعة',
                        'type'        => 'custom_table',
                        'options'     => ['الاسم', 'الصف', 'رقم الهاتف', 'ملاحظات'],
                        'is_required' => true,
                    ],
                    ['name' => 'ملاحظات عامة', 'type' => 'textarea', 'is_required' => false],
                ],
            ]);
        }

        // ── Group C: استمارات ومحاضر الانتخابات الـ 10 + بطاقة الترشيح + مسابقة القرآن ──
        $nominationCommonFields = [
            ['name' => 'اسم الطالب المرشح', 'type' => 'text', 'is_required' => true],
            ['name' => 'الصف', 'type' => 'text', 'is_required' => true],
            ['name' => 'الشعبة', 'type' => 'text', 'is_required' => true],
            ['name' => 'محل وتاريخ الميلاد', 'type' => 'text', 'is_required' => true],
            ['name' => 'العنوان', 'type' => 'text', 'is_required' => true],
            ['name' => 'صورة المرشح', 'type' => 'image', 'is_required' => false],
            ['name' => 'رمز الترشيح', 'type' => 'text', 'is_required' => true],
        ];

        $activitiesExtras = [
            // 13
            array_merge($activitiesGrade, [
                'name'        => 'استمارة ترشيح لعضوية مجلس الفصل',
                'description' => 'استمارة ترشيح الطالب لعضوية مجلس الفصل مع تزكية الطالبين الداعمين ومصادقة رائد الفصل.',
                'period_type' => 'yearly',
                'fields'      => array_merge($nominationCommonFields, [
                    ['name' => 'اسم الطالب الداعم (المزكي) الأول', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم الطالب الداعم (المزكي) الثاني', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم رائد الفصل (المصادق على الترشيح)', 'type' => 'text', 'is_required' => true],
                ]),
            ]),

            // 14
            array_merge($activitiesGrade, [
                'name'        => 'استمارة ترشيح لعضوية المجلس الطلابي',
                'description' => 'استمارة ترشيح الطالب لعضوية المجلس الطلابي مع تزكية عضوي مجلس الفصل ومصادقة مدير المدرسة أو وكيل الأنشطة.',
                'period_type' => 'yearly',
                'fields'      => array_merge($nominationCommonFields, [
                    ['name' => 'اسم عضو مجلس الفصل الداعم (المزكي) الأول', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم عضو مجلس الفصل الداعم (المزكي) الثاني', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم مدير المدرسة / وكيل الأنشطة (المصادق على الترشيح)', 'type' => 'text', 'is_required' => true],
                ]),
            ]),

            // 15
            array_merge($activitiesGrade, [
                'name'        => 'استمارة الحملة الانتخابية للمرشح لعضوية مجلس الفصل / المجلس الطلابي',
                'description' => 'استمارة عرض البرنامج الانتخابي للمرشح لعضوية مجلس الفصل أو المجلس الطلابي.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'نوع الترشح', 'type' => 'select', 'options' => ['مجلس الفصل', 'المجلس الطلابي'], 'is_required' => true],
                    ['name' => 'اسم الطالب المرشح', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الصف', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'رمز الترشيح', 'type' => 'text', 'is_required' => true],
                    ['name' => 'صورة المرشح', 'type' => 'image', 'is_required' => false],
                    ['name' => 'برنامج المرشح', 'type' => 'textarea', 'is_required' => true],
                ],
            ]),

            // 16
            array_merge($activitiesGrade, [
                'name'        => 'محضر فتح عملية الاقتراع لانتخابات مجلس الفصل',
                'description' => 'محضر توثيق فتح عملية وصناديق الاقتراع لانتخابات مجلس الفصل بحضور اللجنة الإشرافية.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'اليوم', 'type' => 'select', 'options' => $days, 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'الساعة', 'type' => 'time', 'is_required' => true],
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'أعضاء اللجنة الإشرافية للانتخابات', 'type' => 'matrix_text', 'options' => $classCommitteeMembers, 'is_required' => true],
                    ['name' => 'عدد صناديق الاقتراع الصحيحة', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد بطاقات الاقتراع', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد المرشحين لانتخابات مجلس الفصل', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد الناخبين', 'type' => 'number', 'is_required' => true],
                    ['name' => 'صورة المحضر الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ]),

            // 17
            array_merge($activitiesGrade, [
                'name'        => 'بطاقة اقتراع للتصويت لعضوية مجلس الفصل',
                'description' => 'نموذج بطاقة الاقتراع للتصويت لمرشحي عضوية مجلس الفصل.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول المرشحين في بطاقة الاقتراع',
                        'type'        => 'custom_table',
                        'options'     => ['اسم المرشح', 'الرمز الانتخابي', 'تصويت الناخب'],
                        'is_required' => true,
                    ],
                ],
            ]),

            // 18
            array_merge($activitiesGrade, [
                'name'        => 'استمارة فرز الأصوات لعضوية مجلس الفصل',
                'description' => 'استمارة فرز وحصر الأصوات وترتيب المرشحين لعضوية مجلس الفصل.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول فرز الأصوات',
                        'type'        => 'custom_table',
                        'options'     => ['اسم المرشح', 'عدد الأصوات', 'مجموع الأصوات', 'ترتيب المرشح'],
                        'is_required' => true,
                    ],
                    ['name' => 'أعضاء اللجنة الإشرافية', 'type' => 'matrix_text', 'options' => $classCommitteeMembers, 'is_required' => true],
                    ['name' => 'صورة الاستمارة الموقّعة', 'type' => 'image', 'is_required' => false],
                ],
            ]),

            // 19
            array_merge($activitiesGrade, [
                'name'        => 'استمارة فرز الأصوات لعضوية المجلس الطلابي المدرسي',
                'description' => 'استمارة فرز وحصر الأصوات وترتيب المرشحين لعضوية المجلس الطلابي المدرسي.',
                'period_type' => 'yearly',
                'fields'      => [
                    [
                        'name'        => 'جدول فرز الأصوات',
                        'type'        => 'custom_table',
                        'options'     => ['اسم المرشح', 'عدد الأصوات', 'مجموع الأصوات', 'ترتيب المرشح'],
                        'is_required' => true,
                    ],
                    ['name' => 'أعضاء اللجنة الإشرافية', 'type' => 'matrix_text', 'options' => $classCommitteeMembers, 'is_required' => true],
                    ['name' => 'ملاحظات', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'صورة الاستمارة الموقّعة', 'type' => 'image', 'is_required' => false],
                ],
            ]),

            // 20
            array_merge($activitiesGrade, [
                'name'        => 'محضر إغلاق عملية الاقتراع لانتخابات مجلس الفصل',
                'description' => 'محضر توثيق إغلاق عملية الاقتراع وحصر البطاقات الصحيحة والملغاة لانتخابات مجلس الفصل.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'اليوم', 'type' => 'select', 'options' => $days, 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'ساعة البدء / المحضر', 'type' => 'time', 'is_required' => true],
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'أعضاء اللجنة الإشرافية', 'type' => 'matrix_text', 'options' => $classCommitteeMembers, 'is_required' => true],
                    ['name' => 'عدد بطاقات الاقتراع الصحيحة', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد بطاقات الاقتراع الملغاة', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد الذين مارسوا حقهم الانتخابي', 'type' => 'number', 'is_required' => true],
                    ['name' => 'ساعة إغلاق المحضر', 'type' => 'time', 'is_required' => true],
                    ['name' => 'صورة المحضر الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ]),

            // 21
            array_merge($activitiesGrade, [
                'name'        => 'محضر إغلاق عملية الاقتراع لانتخابات المجلس الطلابي',
                'description' => 'محضر توثيق إغلاق عملية الاقتراع وحصر البطاقات الصحيحة والملغاة لانتخابات المجلس الطلابي.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'اليوم', 'type' => 'select', 'options' => $days, 'is_required' => true],
                    ['name' => 'التاريخ', 'type' => 'date', 'is_required' => true],
                    ['name' => 'ساعة البدء / المحضر', 'type' => 'time', 'is_required' => true],
                    ['name' => 'أعضاء اللجنة الإشرافية', 'type' => 'matrix_text', 'options' => $councilCommitteeMembers, 'is_required' => true],
                    ['name' => 'عدد بطاقات الاقتراع الصحيحة', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد بطاقات الاقتراع الملغاة', 'type' => 'number', 'is_required' => true],
                    ['name' => 'عدد الذين مارسوا حقهم الانتخابي', 'type' => 'number', 'is_required' => true],
                    ['name' => 'ساعة إغلاق المحضر', 'type' => 'time', 'is_required' => true],
                    ['name' => 'صورة المحضر الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ]),

            // 22
            array_merge($activitiesGrade, [
                'name'        => 'لوحة الإعلان عن أسماء الفائزين في عضوية المجلس الطلابي المدرسي',
                'description' => 'لوحة الإعلان الرسمية عن أسماء الطلاب الفائزين في عضوية المجلس الطلابي المدرسي وصفاتهم.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'العام الدراسي', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول الفائزين في عضوية المجلس الطلابي',
                        'type'        => 'custom_table',
                        'options'     => ['اسم المرشح', 'الصفة', 'ملاحظات'],
                        'is_required' => true,
                    ],
                    ['name' => 'أعضاء اللجنة الإشرافية', 'type' => 'matrix_text', 'options' => $councilCommitteeMembers, 'is_required' => true],
                    ['name' => 'صورة اللوحة الموقّعة', 'type' => 'image', 'is_required' => false],
                ],
            ]),

            // 23
            array_merge($activitiesGrade, [
                'name'        => 'بطاقة أسماء المرشحين في عضوية مجلس الفصل',
                'description' => 'بطاقة حصر أسماء المرشحين لمناصب عضوية مجلس الفصل السبعة لكل صف وشعبة.',
                'period_type' => 'yearly',
                'fields'      => [
                    ['name' => 'الصف', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الشعبة', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول أسماء المرشحين في عضوية مجلس الفصل',
                        'type'        => 'custom_table',
                        'options'     => [
                            'اسم المرشح',
                            'الصفة (رئيس مجلس الصف / نائب رئيس مجلس الصف / سكرتير مجلس الصف / أمين الصندوق / المسؤول الاجتماعي / المسؤول الرياضي / المسؤول الثقافي)',
                            'ملاحظات',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'اسم رائد الصف', 'type' => 'text', 'is_required' => true],
                ],
            ]),

            // 24
            array_merge($activitiesGrade, [
                'name'        => 'تقييم مسابقة القرآن الكريم',
                'description' => 'كشف تقييم الطلاب المشاركين في مسابقة القرآن الكريم حسب الفئة (التجويد، التلاوة، الحفظ، والمجموع).',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'الفئة', 'type' => 'text', 'is_required' => true],
                    [
                        'name'        => 'جدول تقييم مسابقة القرآن الكريم',
                        'type'        => 'custom_table',
                        'options'     => ['اسم الطالب', 'التجويد', 'التلاوة', 'الحفظ', 'المجموع'],
                        'is_required' => true,
                    ],
                    ['name' => 'ملاحظات', 'type' => 'textarea', 'is_required' => false],
                ],
            ]),
        ];

        return array_merge($templates, $activitiesExtras);
    }
}
