<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    @php
        $tabTitles = [
            'teacher_evals' => 'تقرير تقييم المعلمين',
            'student_evals' => 'تقرير تقييم الطلاب',
            'student_upload_report' => 'تقرير رفع تقييم الطلاب',
            'teacher_upload_report' => 'تقرير رفع تقييم المعلمين',
        ];
        $reportTitle = $tabTitles[$activeTab] ?? 'تقرير التقييمات';
        $ratingLabels = $settings['rating_labels'] ?? ['4' => 'ممتاز', '3' => 'جيد جداً', '2' => 'جيد', '1' => 'ضعيف'];
    @endphp
    <title>{{ $reportTitle }}</title>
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
            background: linear-gradient(to left, #212529, #437020);
            color: #ffffff;
        }
        .brand-total-row {
            background-color: #f0f7eb;
            color: #1e3a0e;
        }

        table {
            page-break-inside: auto;
        }
        tr {
            page-break-inside: avoid;
            page-break-after: auto;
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
        <span class="flex items-center gap-2">📄 {{ $reportTitle }} جاهز للطباعة</span>
        <button onclick="window.print()" style="background-color: #558a2a;" class="hover:opacity-90 text-white px-4 py-2 rounded-xl transition-all shadow-md active:scale-95 cursor-pointer">
            🖨️ طباعة / حفظ PDF
        </button>
        <button onclick="window.close(); if(!window.closed){ if(window.history.length>1){window.history.back();}else{window.location.href='{{ route('academic.evaluations.index', ['tab' => $activeTab]) }}';} }" class="bg-slate-700 hover:bg-slate-600 text-slate-200 px-3 py-2 rounded-xl transition-colors cursor-pointer">
            ✕ إغلاق
        </button>
    </div>

    @include('pdf.components.header', [
        'title' => $reportTitle,
        'subtitle' => $selectedPeriod['label'] ?? 'أي وقت',
        'departmentName' => 'التوجيه والمتابعة',
        'startDate' => $selectedPeriod['start'] ?? null,
        'endDate' => $selectedPeriod['end'] ?? null,
        'brandColor' => '#558a2a',
    ])
    </div>

    @if($activeTab === 'teacher_evals')
        <table class="w-full text-right border-collapse border border-slate-200 text-xs mt-2">
            <thead>
                <tr class="brand-bg">
                    <th class="border border-slate-200 p-2 font-bold text-center w-10">م</th>
                    <th class="border border-slate-200 p-2 font-bold">المعلم</th>
                    <th class="border border-slate-200 p-2 font-bold">المشرف</th>
                    @foreach($teacherCriteria as $crit)
                        <th class="border border-slate-200 p-2 font-bold text-center">{{ $crit->name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($teacherEvalRows as $idx => $row)
                    <tr>
                        <td class="border border-slate-200 p-2 text-center">{{ $idx + 1 }}</td>
                        <td class="border border-slate-200 p-2 font-bold">{{ $row['teacher_name'] }}</td>
                        <td class="border border-slate-200 p-2">{{ $row['supervisor_name'] }}</td>
                        @foreach($teacherCriteria as $crit)
                            @php $sc = $row['scores'][$crit->id] ?? null; @endphp
                            <td class="border border-slate-200 p-2 text-center font-bold">{{ $sc['grade'] ?? '-' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $teacherCriteria->count() + 3 }}" class="border border-slate-200 p-6 text-center text-slate-500">لا توجد بيانات متاحة</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @elseif($activeTab === 'student_evals')
        <table class="w-full text-right border-collapse border border-slate-200 text-xs mt-2">
            <thead>
                <tr class="brand-bg">
                    <th class="border border-slate-200 p-2 font-bold">الصف</th>
                    @foreach($studentCriteria as $crit)
                        <th class="border border-slate-200 p-2 font-bold text-center">{{ $crit->name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($gradeDistributions as $row)
                    <tr>
                        <td class="border border-slate-200 p-2 font-bold">{{ $row['grade_name'] }}</td>
                        @foreach($studentCriteria as $crit)
                            @php $c = $row['criteria'][$crit->id] ?? ['count_4' => 0, 'count_3' => 0, 'count_2' => 0, 'count_1' => 0]; @endphp
                            <td class="border border-slate-200 p-2 text-[11px]">
                                <div>{{ $ratingLabels['4'] ?? 'ممتاز' }}: {{ $c['count_4'] ?? 0 }}</div>
                                <div>{{ $ratingLabels['3'] ?? 'جيد جداً' }}: {{ $c['count_3'] ?? 0 }}</div>
                                <div>{{ $ratingLabels['2'] ?? 'جيد' }}: {{ $c['count_2'] ?? 0 }}</div>
                                <div>{{ $ratingLabels['1'] ?? 'ضعيف' }}: {{ $c['count_1'] ?? 0 }}</div>
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $studentCriteria->count() + 1 }}" class="border border-slate-200 p-6 text-center text-slate-500">لا توجد بيانات متاحة</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if(!empty($detailedStudents) && count($detailedStudents) > 0)
            <h3 class="text-sm font-black text-slate-800 mt-6 mb-2">تقييمات الطلاب التفصيلية</h3>
            <table class="w-full text-right border-collapse border border-slate-200 text-xs">
                <thead>
                    <tr class="brand-bg">
                        <th class="border border-slate-200 p-2 font-bold text-center w-10">م</th>
                        <th class="border border-slate-200 p-2 font-bold">اسم الطالب</th>
                        @foreach($studentCriteria as $crit)
                            <th class="border border-slate-200 p-2 font-bold text-center">{{ $crit->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($detailedStudents as $idx => $st)
                        <tr>
                            <td class="border border-slate-200 p-2 text-center">{{ $idx + 1 }}</td>
                            <td class="border border-slate-200 p-2 font-bold">{{ $st['student_name'] }}</td>
                            @foreach($studentCriteria as $crit)
                                @php $sc = $st['scores'][$crit->id] ?? null; @endphp
                                <td class="border border-slate-200 p-2 text-center font-bold">{{ $sc['grade'] ?? '-' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @elseif($activeTab === 'student_upload_report')
        @php
            $sTotalStudents = collect($studentUploadRows)->sum('students_count');
            $sTotalExpected = collect($studentUploadRows)->sum('expected_count');
            $sTotalEvaluated = collect($studentUploadRows)->sum('evaluated_count');
            $sTotalRemaining = max(0, $sTotalExpected - $sTotalEvaluated);
            $sOverallPct = $sTotalExpected > 0 ? round(($sTotalEvaluated / $sTotalExpected) * 100) : 0;
        @endphp
        <div class="grid grid-cols-4 gap-2 mb-3 text-center text-xs">
            <div class="p-2.5 rounded-lg border" style="background-color:#f8f9fa; border-color:#dee2e6;">
                <div class="text-[10px] font-bold text-slate-500">التقييمات المتوقعة</div>
                <div class="text-base font-black text-slate-800">{{ $sTotalExpected }}</div>
            </div>
            <div class="p-2.5 rounded-lg border" style="background-color:#f0f7eb; border-color:#b9dfa3;">
                <div class="text-[10px] font-bold" style="color:#437020;">تم التقييم</div>
                <div class="text-base font-black" style="color:#437020;">{{ $sTotalEvaluated }}</div>
            </div>
            <div class="p-2.5 rounded-lg border" style="background-color:#fef2f2; border-color:#fecaca;">
                <div class="text-[10px] font-bold" style="color:#cc2b2b;">المتبقي</div>
                <div class="text-base font-black" style="color:#cc2b2b;">{{ $sTotalRemaining }}</div>
            </div>
            <div class="p-2.5 rounded-lg border" style="background-color:#f0f7eb; border-color:#6b9b37;">
                <div class="text-[10px] font-bold" style="color:#1e3a0e;">نسبة الرفع الإجمالية</div>
                <div class="text-base font-black" style="color:#1e3a0e;">{{ $sOverallPct }}%</div>
            </div>
        </div>
        <table class="w-full text-right border-collapse border border-slate-200 text-xs mt-2">
            <thead>
                <tr class="brand-bg">
                    <th class="border border-slate-200 p-2 font-bold text-center w-10">م</th>
                    <th class="border border-slate-200 p-2 font-bold">المعلم</th>
                    <th class="border border-slate-200 p-2 font-bold">الصف والشعبة</th>
                    <th class="border border-slate-200 p-2 font-bold">المادة</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">عدد الطلاب</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">المتوقعة</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">تم تقييم</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">المتبقي</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">النسبة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($studentUploadRows as $idx => $row)
                    @php
                        $rem = max(0, (int) $row['expected_count'] - (int) $row['evaluated_count']);
                        $pct = (int) $row['percentage'];
                        $pillStyle = $pct >= 80
                            ? 'background-color:#f0f7eb; color:#437020; border-color:#b9dfa3;'
                            : ($pct > 0
                                ? 'background-color:#fffbeb; color:#b45309; border-color:#fde68a;'
                                : 'background-color:#fef2f2; color:#cc2b2b; border-color:#fecaca;');
                    @endphp
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : 'bg-white' }}">
                        <td class="border border-slate-200 p-2 text-center">{{ $idx + 1 }}</td>
                        <td class="border border-slate-200 p-2 font-bold text-slate-900">{{ $row['teacher_name'] }}</td>
                        <td class="border border-slate-200 p-2">{{ $row['grade_name'] }} {{ $row['division_name'] ? '(' . $row['division_name'] . ')' : '' }}</td>
                        <td class="border border-slate-200 p-2">{{ $row['subject_name'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold">{{ $row['students_count'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold">{{ $row['expected_count'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold" style="color:#437020;">{{ $row['evaluated_count'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold" style="color:{{ $rem > 0 ? '#cc2b2b' : '#64748b' }};">{{ $rem }}</td>
                        <td class="border border-slate-200 p-2 text-center">
                            <span class="inline-block px-2 py-0.5 rounded-full border text-[11px] font-bold" style="{{ $pillStyle }}">{{ $pct }}%</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="border border-slate-200 p-6 text-center text-slate-500">لا توجد بيانات متاحة</td>
                    </tr>
                @endforelse
            </tbody>
            @if(count($studentUploadRows) > 0)
                <tfoot>
                    <tr class="brand-total-row font-black">
                        <td colspan="4" class="border border-slate-200 p-2">الإجمالي الكلي</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $sTotalStudents }}</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $sTotalExpected }}</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $sTotalEvaluated }}</td>
                        <td class="border border-slate-200 p-2 text-center" style="color:#cc2b2b;">{{ $sTotalRemaining }}</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $sOverallPct }}%</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @elseif($activeTab === 'teacher_upload_report')
        @php
            $tTotalTeachers = collect($teacherUploadRows)->sum('teachers_count');
            $tTotalExpected = collect($teacherUploadRows)->sum('expected_count');
            $tTotalEvaluated = collect($teacherUploadRows)->sum('evaluated_count');
            $tTotalRemaining = max(0, $tTotalExpected - $tTotalEvaluated);
            $tOverallPct = $tTotalExpected > 0 ? round(($tTotalEvaluated / $tTotalExpected) * 100) : 0;
        @endphp
        <div class="grid grid-cols-4 gap-2 mb-3 text-center text-xs">
            <div class="p-2.5 rounded-lg border" style="background-color:#f8f9fa; border-color:#dee2e6;">
                <div class="text-[10px] font-bold text-slate-500">التقييمات المتوقعة</div>
                <div class="text-base font-black text-slate-800">{{ $tTotalExpected }}</div>
            </div>
            <div class="p-2.5 rounded-lg border" style="background-color:#f0f7eb; border-color:#b9dfa3;">
                <div class="text-[10px] font-bold" style="color:#437020;">تم التقييم</div>
                <div class="text-base font-black" style="color:#437020;">{{ $tTotalEvaluated }}</div>
            </div>
            <div class="p-2.5 rounded-lg border" style="background-color:#fef2f2; border-color:#fecaca;">
                <div class="text-[10px] font-bold" style="color:#cc2b2b;">المتبقي</div>
                <div class="text-base font-black" style="color:#cc2b2b;">{{ $tTotalRemaining }}</div>
            </div>
            <div class="p-2.5 rounded-lg border" style="background-color:#f0f7eb; border-color:#6b9b37;">
                <div class="text-[10px] font-bold" style="color:#1e3a0e;">نسبة الرفع الإجمالية</div>
                <div class="text-base font-black" style="color:#1e3a0e;">{{ $tOverallPct }}%</div>
            </div>
        </div>
        <table class="w-full text-right border-collapse border border-slate-200 text-xs mt-2">
            <thead>
                <tr class="brand-bg">
                    <th class="border border-slate-200 p-2 font-bold text-center w-10">م</th>
                    <th class="border border-slate-200 p-2 font-bold">المشرف</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">عدد المعلمين</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">التقييمات المتوقعة</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">تم تقييم</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">المتبقي</th>
                    <th class="border border-slate-200 p-2 font-bold text-center">النسبة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($teacherUploadRows as $idx => $row)
                    @php
                        $rem = max(0, (int) $row['expected_count'] - (int) $row['evaluated_count']);
                        $pct = (int) $row['percentage'];
                        $pillStyle = $pct >= 80
                            ? 'background-color:#f0f7eb; color:#437020; border-color:#b9dfa3;'
                            : ($pct > 0
                                ? 'background-color:#fffbeb; color:#b45309; border-color:#fde68a;'
                                : 'background-color:#fef2f2; color:#cc2b2b; border-color:#fecaca;');
                    @endphp
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : 'bg-white' }}">
                        <td class="border border-slate-200 p-2 text-center">{{ $idx + 1 }}</td>
                        <td class="border border-slate-200 p-2 font-bold text-slate-900">{{ $row['supervisor_name'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold">{{ $row['teachers_count'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold">{{ $row['expected_count'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold" style="color:#437020;">{{ $row['evaluated_count'] }}</td>
                        <td class="border border-slate-200 p-2 text-center font-bold" style="color:{{ $rem > 0 ? '#cc2b2b' : '#64748b' }};">{{ $rem }}</td>
                        <td class="border border-slate-200 p-2 text-center">
                            <span class="inline-block px-2 py-0.5 rounded-full border text-[11px] font-bold" style="{{ $pillStyle }}">{{ $pct }}%</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="border border-slate-200 p-6 text-center text-slate-500">لا توجد بيانات متاحة</td>
                    </tr>
                @endforelse
            </tbody>
            @if(count($teacherUploadRows) > 0)
                <tfoot>
                    <tr class="brand-total-row font-black">
                        <td colspan="2" class="border border-slate-200 p-2">الإجمالي الكلي</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $tTotalTeachers }}</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $tTotalExpected }}</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $tTotalEvaluated }}</td>
                        <td class="border border-slate-200 p-2 text-center" style="color:#cc2b2b;">{{ $tTotalRemaining }}</td>
                        <td class="border border-slate-200 p-2 text-center">{{ $tOverallPct }}%</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif

    @include('pdf.components.footer', [
        'branchId' => $branchId ?? null,
        'brandColor' => '#558a2a',
    ])
</body>
</html>
