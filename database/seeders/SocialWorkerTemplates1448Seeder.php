<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\JobGrade;
use App\Models\ReportTemplate;
use App\Models\ReportTemplateField;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SocialWorkerTemplates1448Seeder extends Seeder
{
    /**
     * إضافة/تحديث قوالب الأخصائي الاجتماعي الرسمية الـ 6 (مدارس القيم الأهلية — 1448 هـ)
     * باستثناء التقرير اليومي للخدمة الاجتماعية.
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
            'اخصائي اجتماعي',
            'أخصائي اجتماعي',
            'الاخصائي الاجتماعي',
            'الأخصائي الاجتماعي',
            'المختص الاجتماعي',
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
                            'name'      => 'اخصائي اجتماعي',
                        ],
                        [
                            'level' => 5,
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

        $this->command?->info("✅ SocialWorkerTemplates1448Seeder: أُنشئ {$createdCount} قالب، حُدّث {$updatedCount} قالب ({$fieldsCreated} حقل)، وتُخطّي {$skippedWithReports} قالب لوجود تقارير مرفوعة، عبر {$branches->count()} فرع.");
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
        $socialInfoOptions = [
            'عدد أفراد الأسرة',
            'ترتيب الطالب بين إخوته',
            'هل الوالدان على قيد الحياة (الأب / الأم)',
            'مهنة الأب',
            'مستوى تعليمه',
            'مهنة الأم',
            'مستوى تعليمها',
            'مع من يعيش الطالب',
            'حالته الاقتصادية',
            'نوع السكن (ملك / إيجار)',
        ];

        $secondaryResultsOptions = [
            'المحصلة الأولى (تحسن / ثبات / تراجع)',
            'نهاية الفصل الأول (تحسن / ثبات / تراجع)',
            'المحصلة الثانية (تحسن / ثبات / تراجع)',
            'نهاية الفصل الثاني (تحسن / ثبات / تراجع)',
        ];

        $basicResultsOptions = [
            'منتصف الفصل الأول (تحسن / ثبات / تراجع)',
            'نهاية الفصل الأول (تحسن / ثبات / تراجع)',
            'منتصف الفصل الثاني (تحسن / ثبات / تراجع)',
            'نهاية الفصل الثاني (تحسن / ثبات / تراجع)',
        ];

        $counselingServicesSecondary = [
            'تمت دعوة ولي أمره',
            'ألحق بمجموعات التقوية',
            'ألحق ببرنامج صعوبات التعلم',
            'تم تنظيم وقته خارج المدرسة',
            'تم الاتصال بمعلميه لرعايته وتشجيعه',
            'أعطي نشرة عن الاستذكار الجيد',
            'تم عمل جدول الاستذكار',
            'القيام بالإرشاد الجمعي',
            'تم وضعه في مقدمة الفصل',
            'استغل حصص النشاط',
            'منح شهادة تحسن مستوى',
            'تم فتح سجل دراسة حالة له',
            'عرضت حالته في جلسة علاجية',
            'تم إشراكه مع غيره في فصول علاجية',
            'صححت أفكاره الخاطئة',
            'قدمت له جلسة دعم نفسي',
            'حول لطبيب متخصص',
            'تعديل معاملة الأسرة له',
            'تمت مساعدته لاختيار الصديق الكفؤ',
            'تمت مساعدته للحصول على سماعة طبية',
            'تمت مساعدته في الحصول على نظارة',
            'وجه إلى إحدى جماعات النشاط',
            'النمذجة',
            'التعزيز',
            'أخرى تذكر',
        ];

        $counselingServicesBasic = array_map(
            fn (string $item) => $item === 'قدمت له جلسة دعم نفسي' ? 'قدمت له جلسة فردية' : $item,
            $counselingServicesSecondary
        );

        return [
            // 1. الاتفاق السلوكي (18 حقلاً)
            [
                'name'        => 'الاتفاق السلوكي',
                'description' => 'نموذج الاتفاق السلوكي للأخصائي الاجتماعي مع الطالب وولي الأمر بشأن المسؤوليات داخل المدرسة والبيت والمزايا والتدعيمات والمتابعة.',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'اسم الطالب', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'المرحلة', 'type' => 'select', 'options' => ['التمهيدي', 'الأساسية', 'الثانوية'], 'is_required' => true],
                    ['name' => 'الموضوع', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اليوم والتاريخ', 'type' => 'date', 'is_required' => true],
                    [
                        'name'        => 'جدول المسؤوليات والمزايا والتدعيمات (بعد شهر تقريباً)',
                        'type'        => 'custom_table',
                        'options'     => ['مسؤوليات الطالب (الأعمال المطلوبة)', 'المزايا والتدعيمات (ما يحصل عليه)'],
                        'is_required' => true,
                    ],
                    ['name' => 'مكافأة إضافية', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'ولي أمر الطالب', 'type' => 'text', 'is_required' => true],
                    ['name' => 'صفة ولي الأمر', 'type' => 'select', 'options' => ['الأب', 'الأم', 'الأخ', 'العم', 'آخر'], 'is_required' => true],
                    ['name' => 'المشرف الإداري', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الأخصائي الاجتماعي', 'type' => 'text', 'is_required' => true],
                    ['name' => 'تاريخ المتابعة', 'type' => 'date', 'is_required' => false],
                    ['name' => 'مدى الاستجابة والتحسن', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي ولي الأمر', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي المشرف الإداري', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'إلزامات إضافية (في حالة عدم الالتزام)', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'صورة النموذج الموقّع', 'type' => 'image', 'is_required' => false],
                ],
            ],

            // 2. استمارة دراسة حالة طالب (38 حقلاً)
            [
                'name'        => 'استمارة دراسة حالة طالب',
                'description' => 'استمارة دراسة حالة طالب شاملة (بيانات الطالب والأسرة، دراسة الحالة، المقابلات، التشخيص النهائي، الخطة العلاجية، التتبع، وإنهاء الحالة).',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'جهة التحويل', 'type' => 'text', 'is_required' => true],
                    ['name' => 'رقم الحالة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'تاريخ تسجيل الحالة', 'type' => 'date', 'is_required' => true],
                    ['name' => 'رمز الطالب', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'العمر', 'type' => 'number', 'is_required' => true],
                    ['name' => 'مكان الميلاد', 'type' => 'text', 'is_required' => false],
                    ['name' => 'الحالة الدراسية', 'type' => 'select', 'options' => ['متفوق', 'ناجح', 'مقبول', 'ضعيف تحصيل', 'دون المستوى'], 'is_required' => true],
                    ['name' => 'الانضباط الحضوري', 'type' => 'select', 'options' => ['غياب متكرر', 'تأخر متكرر', 'منقطع', 'منضبط'], 'is_required' => true],
                    ['name' => 'الأنشطة اللاصفية ونوع المشاركة', 'type' => 'text', 'is_required' => false],
                    ['name' => 'الحالة الصحية', 'type' => 'select', 'options' => ['جيدة', 'متوسطة', 'سيئة'], 'is_required' => false],
                    ['name' => 'عادات النوم', 'type' => 'select', 'options' => ['جيدة', 'مضطربة'], 'is_required' => false],
                    ['name' => 'عادات الأكل', 'type' => 'select', 'options' => ['جيدة', 'مضطربة'], 'is_required' => false],
                    [
                        'name'        => 'الحالة الاجتماعية للطالب',
                        'type'        => 'matrix_text',
                        'options'     => ['عدد أفراد الأسرة', 'عدد الذكور', 'عدد الإناث', 'يعيش الطالب مع'],
                        'is_required' => false,
                    ],
                    ['name' => 'نمط الشخصية', 'type' => 'select', 'options' => ['مشاغب', 'عدواني', 'انطوائي', 'خجول', 'ساخر', 'أخرى'], 'is_required' => false],
                    [
                        'name'        => 'مصدر معلومات الحالة',
                        'type'        => 'select',
                        'options'     => ['الطالب نفسه', 'رائد الفصل', 'أحد زملائه', 'أحد معلميه', 'مختص الخدمة الاجتماعية', 'المشرف الإداري', 'وكيل المدرسة', 'مدير المدرسة', 'ولي أمر الطالب', 'أخرى'],
                        'is_required' => true,
                    ],
                    ['name' => 'تاريخ ظهور المشكلة', 'type' => 'text', 'is_required' => false],
                    ['name' => 'الجهود العلاجية السابقة', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'عائل الأسرة', 'type' => 'select', 'options' => ['الأب', 'الأم', 'أحد الأقارب', 'شخص آخر'], 'is_required' => false],
                    ['name' => 'السبب (إن كان العائل غير الأب)', 'type' => 'text', 'is_required' => false],
                    [
                        'name'        => 'بيانات الأب والأم',
                        'type'        => 'custom_table',
                        'options'     => ['الصفة (الأب / الأم)', 'العمل', 'رقم التلفون', 'عنوان السكن', 'المستوى التعليمي', 'الحالة الصحية', 'الحالة الاجتماعية', 'الحالة الاقتصادية', 'نمط الشخصية'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'علاقة الطالب بأسرته',
                        'type'        => 'matrix_text',
                        'options'     => ['علاقته مع الأب (جيدة / مضطربة)', 'علاقته مع الأم (جيدة / مضطربة)', 'علاقته مع إخوانه (جيدة / مضطربة)'],
                        'is_required' => false,
                    ],
                    ['name' => 'وصف المشكلة من جهة التحويل', 'type' => 'textarea', 'is_required' => true],
                    ['name' => 'وصف المشكلة من قبل الأخصائي الاجتماعي', 'type' => 'textarea', 'is_required' => true],
                    ['name' => 'الأفكار التشخيصية الأولية', 'type' => 'textarea', 'is_required' => false],
                    [
                        'name'        => 'تصنيف الحالة',
                        'type'        => 'select',
                        'options'     => ['سلوكية', 'نفسية', 'صحية', 'اجتماعية', 'اقتصادية', 'تحصيلية عامة', 'ضعف في مواد محددة'],
                        'is_required' => true,
                    ],
                    [
                        'name'        => 'مقابلات الحالة (الأولى - الرابعة)',
                        'type'        => 'custom_table',
                        'options'     => ['رقم المقابلة', 'اليوم', 'التاريخ', 'المكان', 'الهدف', 'وقائع وملاحظات المقابلة'],
                        'is_required' => false,
                    ],
                    ['name' => 'التشخيص النهائي', 'type' => 'textarea', 'is_required' => false],
                    [
                        'name'        => 'العوامل المسببة للمشكلة',
                        'type'        => 'matrix_text',
                        'options'     => ['العامل الأول المسبب للمشكلة', 'العامل الثاني المسبب للمشكلة', 'العامل الثالث المسبب للمشكلة'],
                        'is_required' => false,
                    ],
                    ['name' => 'العلاج الذاتي', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'العلاج البيئي', 'type' => 'textarea', 'is_required' => false],
                    [
                        'name'        => 'تتبع الحالة',
                        'type'        => 'custom_table',
                        'options'     => ['تاريخ المتابعة', 'المهام والواجبات', 'حالة التنفيذ (نفذت / لم تنفذ)', 'التوصيات'],
                        'is_required' => false,
                    ],
                    ['name' => 'مستوى التحسن', 'type' => 'select', 'options' => ['مرتفع', 'مستقر', 'متدني', 'لم يتضح'], 'is_required' => false],
                    ['name' => 'السبب (لمستوى التحسن)', 'type' => 'text', 'is_required' => false],
                    [
                        'name'        => 'مبررات إنهاء الحالة',
                        'type'        => 'select',
                        'options'     => [
                            'تحسن الحالة وتجاوز المشكلة',
                            'انتقال الحالة إلى بيئة أخرى',
                            'عدم الاستطاعة لتقديم المزيد من الدعم والمساندة',
                            'خروج الحالة من نطاق التخصص كالأمراض العقلية أو النفسية',
                            'مبررات أخرى',
                        ],
                        'is_required' => false,
                    ],
                    ['name' => 'تاريخ إنهاء الحالة', 'type' => 'date', 'is_required' => false],
                    [
                        'name'        => 'الإجراء المتخذ لإنهاء الحالة',
                        'type'        => 'select',
                        'options'     => ['إغلاق الحالة', 'كتابة تقرير', 'الإحالة إلى جهة مختصة', 'إجراء آخر'],
                        'is_required' => false,
                    ],
                    ['name' => 'تفاصيل الإجراء / جهة الإحالة', 'type' => 'text', 'is_required' => false],
                ],
            ],

            // 3. استمارة متابعة طالب متأخر دراسياً - الأول الثانوي (15 حقلاً)
            [
                'name'        => 'استمارة متابعة طالب متأخر دراسياً - الأول الثانوي',
                'description' => 'استمارة متابعة طالب متأخر دراسياً للصف الأول الثانوي (المعلومات الاجتماعية، مواد الضعف، الحالة الصحية، النتائج، الخدمات الإرشادية، أسباب التأخر، ورأي الأخصائي).',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'اسم الطالب', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'المرحلة', 'type' => 'select', 'options' => ['الثانوية'], 'is_required' => true],
                    ['name' => 'اسم ولي الأمر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'صلة القرابة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'رقم الهاتف', 'type' => 'text', 'is_required' => true],
                    ['name' => 'معلومات اجتماعية عن الطالب', 'type' => 'matrix_text', 'options' => $socialInfoOptions, 'is_required' => false],
                    [
                        'name'        => 'المستوى الدراسي (مواد الضعف)',
                        'type'        => 'custom_table',
                        'options'     => [
                            'المادة (القرآن/التربية الإسلامية/اللغة العربية/اللغة الإنجليزية/الرياضيات/الكيمياء/الفيزياء/الأحياء/التاريخ/الجغرافيا/المجتمع)',
                            'الفصل الأول (1)',
                            'الفصل الأول (2)',
                            'الفصل الثاني (1)',
                            'الفصل الثاني (2)',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'الحالة الصحية', 'type' => 'select', 'options' => ['ممتازة', 'جيدة', 'سيئة'], 'is_required' => false],
                    ['name' => 'الأثر النفسي للحالة الصحية', 'type' => 'select', 'options' => ['كبير', 'محدود', 'غير موجود'], 'is_required' => false],
                    ['name' => 'النتائج (متابعة المستوى)', 'type' => 'matrix_text', 'options' => $secondaryResultsOptions, 'is_required' => false],
                    ['name' => 'الخدمات الإرشادية (تاريخ التنفيذ)', 'type' => 'matrix_text', 'options' => $counselingServicesSecondary, 'is_required' => false],
                    ['name' => 'أسباب التأخر الدراسي', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي الاجتماعي - الفصل الأول', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي الاجتماعي - الفصل الثاني', 'type' => 'textarea', 'is_required' => false],
                ],
            ],

            // 4. استمارة متابعة طالب متأخر دراسياً - الثاني الثانوي (14 حقلاً)
            [
                'name'        => 'استمارة متابعة طالب متأخر دراسياً - الثاني الثانوي',
                'description' => 'استمارة متابعة طالب متأخر دراسياً للصف الثاني الثانوي (المعلومات الاجتماعية، مواد الضعف العلمية، الحالة الصحية، النتائج، الخدمات الإرشادية، أسباب التأخر، ورأي الأخصائي).',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'اسم الطالب', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم ولي الأمر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'صلة القرابة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'رقم الهاتف', 'type' => 'text', 'is_required' => true],
                    ['name' => 'معلومات اجتماعية عن الطالب', 'type' => 'matrix_text', 'options' => $socialInfoOptions, 'is_required' => false],
                    [
                        'name'        => 'المستوى الدراسي (مواد الضعف)',
                        'type'        => 'custom_table',
                        'options'     => [
                            'المادة (القرآن/التربية الإسلامية/اللغة العربية/اللغة الإنجليزية/الرياضيات/الكيمياء/الفيزياء/الأحياء)',
                            'الفصل الأول (1)',
                            'الفصل الأول (2)',
                            'الفصل الثاني (1)',
                            'الفصل الثاني (2)',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'الحالة الصحية', 'type' => 'select', 'options' => ['ممتازة', 'جيدة', 'سيئة'], 'is_required' => false],
                    ['name' => 'الأثر النفسي للحالة الصحية', 'type' => 'select', 'options' => ['كبير', 'محدود', 'غير موجود'], 'is_required' => false],
                    ['name' => 'النتائج (متابعة المستوى)', 'type' => 'matrix_text', 'options' => $secondaryResultsOptions, 'is_required' => false],
                    ['name' => 'الخدمات الإرشادية (تاريخ التنفيذ)', 'type' => 'matrix_text', 'options' => $counselingServicesSecondary, 'is_required' => false],
                    ['name' => 'أسباب التأخر الدراسي', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي الاجتماعي - الفصل الأول', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي الاجتماعي - الفصل الثاني', 'type' => 'textarea', 'is_required' => false],
                ],
            ],

            // 5. استمارة متابعة طالب متأخر دراسياً - المرحلة الأساسية (14 حقلاً)
            [
                'name'        => 'استمارة متابعة طالب متأخر دراسياً - المرحلة الأساسية',
                'description' => 'استمارة متابعة طالب متأخر دراسياً للمرحلة الأساسية (المعلومات الاجتماعية، مواد الضعف، الحالة الصحية، النتائج، الخدمات الإرشادية، أسباب التأخر، ورأي الأخصائي).',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'اسم الطالب', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'اسم ولي الأمر', 'type' => 'text', 'is_required' => true],
                    ['name' => 'صلة القرابة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'رقم الهاتف', 'type' => 'text', 'is_required' => true],
                    ['name' => 'معلومات اجتماعية عن الطالب', 'type' => 'matrix_text', 'options' => $socialInfoOptions, 'is_required' => false],
                    [
                        'name'        => 'المستوى الدراسي (مواد الضعف)',
                        'type'        => 'custom_table',
                        'options'     => [
                            'المادة (القرآن/التربية الإسلامية/اللغة العربية/اللغة الإنجليزية/الرياضيات/العلوم/الاجتماعيات)',
                            'الفصل الأول (1)',
                            'الفصل الأول (2)',
                            'الفصل الثاني (1)',
                            'الفصل الثاني (2)',
                        ],
                        'is_required' => true,
                    ],
                    ['name' => 'الحالة الصحية', 'type' => 'select', 'options' => ['ممتازة', 'جيدة', 'سيئة'], 'is_required' => false],
                    ['name' => 'الأثر النفسي للحالة الصحية', 'type' => 'select', 'options' => ['كبير', 'محدود', 'غير موجود'], 'is_required' => false],
                    ['name' => 'النتائج (متابعة المستوى)', 'type' => 'matrix_text', 'options' => $basicResultsOptions, 'is_required' => false],
                    ['name' => 'الخدمات الإرشادية (تاريخ التنفيذ)', 'type' => 'matrix_text', 'options' => $counselingServicesBasic, 'is_required' => false],
                    ['name' => 'أسباب التأخر الدراسي', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي الاجتماعي - الفصل الأول', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'رأي الأخصائي الاجتماعي - الفصل الثاني', 'type' => 'textarea', 'is_required' => false],
                ],
            ],

            // 6. سجل رائد الفصل (16 حقلاً)
            [
                'name'        => 'سجل رائد الفصل',
                'description' => 'سجل رائد الفصل الفصلي (بيانات الرائد، كشف الطلاب، الأنشطة والمشاكل، حصص الريادة، مجلس الفصل، الأوائل، المتميزون، الحالات الخاصة، شكاوى أولياء الأمور، المعوقات والتوصيات).',
                'period_type' => 'custom',
                'fields'      => [
                    ['name' => 'اسم الرائد', 'type' => 'text', 'is_required' => true],
                    ['name' => 'التخصص', 'type' => 'text', 'is_required' => true],
                    ['name' => 'المرحلة', 'type' => 'select', 'options' => ['التمهيدي', 'الأساسية', 'الثانوية'], 'is_required' => true],
                    ['name' => 'الصف والشعبة', 'type' => 'text', 'is_required' => true],
                    ['name' => 'الفصل الدراسي', 'type' => 'select', 'options' => ['الفصل الدراسي الأول', 'الفصل الدراسي الثاني'], 'is_required' => true],
                    [
                        'name'        => 'أسماء الطلاب حسب ترتيبهم في الفصل (القصير ثم الطويل)',
                        'type'        => 'custom_table',
                        'options'     => ['اسم الطالب', 'الطموح المستقبلي', 'المشكلة الصحية أو السلوكية (إن وجدت)', 'المعالجات المتخذة', 'رقم الهاتف'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'خلاصة الأنشطة والمشاكل والإجراءات المتخذة',
                        'type'        => 'custom_table',
                        'options'     => ['الشهر', 'الأسبوع', 'أهم الأنشطة', 'أهم المشاكل', 'الإجراءات المتخذة'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'حصص الريادة خلال الفصل الدراسي',
                        'type'        => 'custom_table',
                        'options'     => ['اليوم والتاريخ', 'رقم الحصة', 'عنوان الحصة', 'الوسيلة', 'المنفذ', 'ملاحظات'],
                        'is_required' => false,
                    ],
                    ['name' => 'تاريخ انتخاب مجلس الفصل', 'type' => 'date', 'is_required' => false],
                    [
                        'name'        => 'مجلس الفصل',
                        'type'        => 'custom_table',
                        'options'     => ['الصفة (رئيس الفصل / نائب الرئيس / الثقافي / الاجتماعي / الصحي / الرياضي / المالي)', 'اسم الطالب', 'الطموحات المستقبلية', 'رقم الهاتف'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'أوائل الفصل الدراسي والشهور',
                        'type'        => 'custom_table',
                        'options'     => ['الفترة / الشهر', 'الترتيب', 'اسم الطالب'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'أسماء الطلاب المتميزين شهرياً',
                        'type'        => 'custom_table',
                        'options'     => ['الشهر', 'اسم الطالب', 'جوانب التميز (تنظيم الدفاتر / جمال الخط / القراءة والاطلاع / الأكثر تعاوناً / نجم النظافة / الطالب المثالي)', 'ملاحظات'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'أسماء الطلاب في الحالات الخاصة شهرياً',
                        'type'        => 'custom_table',
                        'options'     => ['الشهر', 'اسم الطالب', 'الحالة (تكرار الغياب / شكاوى المعلمين / انخفاض المستوى / ارتفاع المستوى / الأكثر ضعفاً)', 'الشواهد والأسباب'],
                        'is_required' => false,
                    ],
                    [
                        'name'        => 'شكاوى أولياء أمور الطلاب شهرياً',
                        'type'        => 'custom_table',
                        'options'     => ['الشهر', 'اسم الطالب', 'صلة القرابة', 'شكوى ولي الأمر', 'المعالجات'],
                        'is_required' => false,
                    ],
                    ['name' => 'المعوقات والصعوبات التي واجهتني كرائد فصل (إن وجدت)', 'type' => 'textarea', 'is_required' => false],
                    ['name' => 'المقترحات والتوصيات', 'type' => 'textarea', 'is_required' => false],
                ],
            ],
        ];
    }
}
