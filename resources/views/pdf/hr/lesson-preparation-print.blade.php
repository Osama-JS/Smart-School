<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>طباعة تحضير الدروس - {{ $teacher->name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Amiri:ital,wght@0,400;0,700;1,400;1,700&display=swap');

        body {
            font-family: 'Amiri', serif;
            background-color: white;
            color: #334155;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .brand-bg {
            background-color: {{ $brandColor ?? '#63a22f' }};
            color: white;
        }

        .prep-card {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        @media print {
            .no-print {
                display: none !important;
            }
            body {
                padding: 0.5rem !important;
                background-color: white !important;
            }
        }
    </style>
</head>
<body class="p-4 sm:p-8">
    <div class="no-print fixed top-4 left-1/2 transform -translate-x-1/2 z-50 bg-slate-900/95 text-white backdrop-blur-md px-6 py-3 rounded-2xl shadow-2xl flex items-center gap-4 text-xs font-bold border border-slate-700/80">
        <span class="flex items-center gap-2">📄 دفتر تحضير الدروس جاهز للطباعة</span>
        <button onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-2 rounded-xl transition-all shadow-md active:scale-95 cursor-pointer">
            🖨️ طباعة / حفظ PDF
        </button>
        <button onclick="if(window.opener){window.close();}else if(window.history.length>1){window.history.back();}else{window.location.href='/admin/followup-books';}" class="bg-slate-700 hover:bg-slate-600 text-slate-200 px-3 py-2 rounded-xl transition-colors cursor-pointer">
            ✕ إغلاق
        </button>
    </div>

    @include('pdf.components.header', [
        'title' => 'تحضير الدروس',
        'departmentName' => 'الشؤون الأكاديمية والمتابعة',
        'startDate' => $periodStart ?? null,
        'endDate' => $periodEnd ?? null,
    ])
    </div>

    <!-- بيانات المعلم والصف والمادة -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6 bg-slate-50 border border-slate-200 rounded-xl p-4 text-xs">
        <div>
            <span class="text-slate-500 font-bold block mb-0.5">اسم المعلم</span>
            <span class="font-black text-slate-800 text-sm">{{ $teacher->name }}</span>
        </div>
        <div>
            <span class="text-slate-500 font-bold block mb-0.5">الصف</span>
            <span class="font-black text-slate-800 text-sm">{{ $gradeName ?? 'جميع الصفوف' }}</span>
        </div>
        <div>
            <span class="text-slate-500 font-bold block mb-0.5">المادة</span>
            <span class="font-black text-slate-800 text-sm">{{ $subjectName ?? 'جميع المواد' }}</span>
        </div>
        <div>
            <span class="text-slate-500 font-bold block mb-0.5">عدد التحضيرات</span>
            <span class="font-black text-emerald-700 text-sm">{{ $preparations->count() }}</span>
        </div>
    </div>

    @forelse($preparations as $index => $prep)
        <div class="prep-card border border-slate-300 rounded-xl overflow-hidden mb-6">
            <div class="brand-bg px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                <div class="flex items-center gap-2">
                    <span class="bg-white/20 px-2 py-0.5 rounded">#{{ $index + 1 }}</span>
                    <span class="text-sm font-black">{{ $prep->lesson_title ?: 'بدون عنوان' }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-[11px]">
                    <span>التاريخ: {{ $prep->preparation_date ? $prep->preparation_date->format('Y-m-d') : '-' }}</span>
                    @if($prep->grade?->name || $prep->division?->name)
                        <span>• {{ $prep->grade?->name }} {{ $prep->division?->name ? '- ' . $prep->division->name : '' }}</span>
                    @endif
                    @if($prep->subject?->name)
                        <span>• {{ $prep->subject->name }}</span>
                    @endif
                    @if($prep->period?->period_name)
                        <span>• {{ $prep->period->period_name }}</span>
                    @endif
                </div>
            </div>

            <table class="w-full text-right border-collapse text-xs">
                <tbody>
                    @if($prep->unit_title || $prep->page_numbers)
                        <tr class="border-b border-slate-200 bg-slate-50/60">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">الوحدة / الصفحات</td>
                            <td class="p-2.5 text-slate-800">
                                {{ $prep->unit_title ?: '-' }}
                                @if($prep->page_numbers)
                                    <span class="text-slate-500 mr-2">(صفحة: {{ $prep->page_numbers }})</span>
                                @endif
                            </td>
                        </tr>
                    @endif
                    @if($prep->learning_objectives)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">الأهداف التعليمية</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->learning_objectives))) !!}</td>
                        </tr>
                    @endif
                    @if($prep->warm_up)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">التمهيد</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->warm_up))) !!}</td>
                        </tr>
                    @endif
                    @if(!empty($prep->teaching_strategies))
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">استراتيجيات التدريس</td>
                            <td class="p-2.5 text-slate-800">{{ is_array($prep->teaching_strategies) ? implode('، ', $prep->teaching_strategies) : $prep->teaching_strategies }}</td>
                        </tr>
                    @endif
                    @if(!empty($prep->educational_aids))
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">الوسائل التعليمية</td>
                            <td class="p-2.5 text-slate-800">{{ is_array($prep->educational_aids) ? implode('، ', $prep->educational_aids) : $prep->educational_aids }}</td>
                        </tr>
                    @endif
                    @if($prep->topics_covered || $prep->content)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">المحتوى والموضوعات</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->topics_covered ?: $prep->content))) !!}</td>
                        </tr>
                    @endif
                    @if($prep->educational_activities)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">الأنشطة التعليمية</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->educational_activities))) !!}</td>
                        </tr>
                    @endif
                    @if($prep->assessment_methods)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">أساليب التقويم</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->assessment_methods))) !!}</td>
                        </tr>
                    @endif
                    @if($prep->behavioral_value || $prep->acquired_skills)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">القيم والمهارات</td>
                            <td class="p-2.5 text-slate-800">
                                @if($prep->behavioral_value) <div><strong>القيمة السلوكية:</strong> {{ strip_tags($prep->behavioral_value) }}</div> @endif
                                @if($prep->acquired_skills) <div><strong>المهارات المكتسبة:</strong> {{ strip_tags($prep->acquired_skills) }}</div> @endif
                            </td>
                        </tr>
                    @endif
                    @if($prep->homework)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">الواجب المنزلي</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->homework))) !!}</td>
                        </tr>
                    @endif
                    @if($prep->notes)
                        <tr class="border-b border-slate-200">
                            <td class="p-2.5 font-bold text-slate-600 w-36 border-l border-slate-200">ملاحظات المعلم</td>
                            <td class="p-2.5 text-slate-800 whitespace-pre-line">{!! nl2br(e(strip_tags($prep->notes))) !!}</td>
                        </tr>
                    @endif
                    @if($prep->supervisor_rating || $prep->supervisor_notes)
                        <tr class="bg-amber-50/50">
                            <td class="p-2.5 font-bold text-amber-800 w-36 border-l border-slate-200">مراجعة الموجه</td>
                            <td class="p-2.5 text-slate-800">
                                @if($prep->supervisor_rating)
                                    <span class="font-bold text-amber-700 ml-3">التقييم: {{ $prep->supervisor_rating }}/5</span>
                                @endif
                                @if($prep->supervisor_notes)
                                    <span>{{ $prep->supervisor_notes }}</span>
                                @endif
                                @if($prep->reviewer?->name)
                                    <span class="text-slate-500 mr-2">({{ $prep->reviewer->name }})</span>
                                @endif
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    @empty
        <div class="border border-dashed border-slate-300 rounded-xl p-10 text-center text-slate-500 text-base">
            لا توجد تحضيرات دروس منشورة مطابقة للفترة والصف والمادة المحددة.
        </div>
    @endforelse

    @include('pdf.components.footer', [
        'branchId' => $branchId ?? null,
    ])
</body>
</html>
