<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $printSettings['title'] ?? 'تقرير رفع دفاتر المتابعة' }}</title>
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

        .brand-text {
            color: {{ $brandColor }};
        }

        .brand-bg {
            background-color: {{ $brandColor }};
            color: white;
        }

        .brand-border {
            border-color: {{ $brandColor }};
        }
        
        @if($watermark && $watermark !== 'none')
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 8rem;
            color: rgba(150, 150, 150, 0.15);
            z-index: 9999;
            white-space: nowrap;
            pointer-events: none;
            font-weight: bold;
        }
        @endif
        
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
    @if(isset($autoPrint) && $autoPrint)
    <div class="no-print fixed top-4 left-1/2 transform -translate-x-1/2 z-50 bg-slate-900/95 text-white backdrop-blur-md px-6 py-3 rounded-2xl shadow-2xl flex items-center gap-4 text-xs font-bold border border-slate-700/80">
        <span class="flex items-center gap-2">📄 جاهز للطباعة أو الحفظ كملف PDF</span>
        <button onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-2 rounded-xl transition-all shadow-md active:scale-95 cursor-pointer">
            🖨️ طباعة / حفظ PDF
        </button>
        <button onclick="if(window.opener){window.close();}else if(window.history.length>1){window.history.back();}else{window.location.href='/hr/reports/followup-books';}" class="bg-slate-700 hover:bg-slate-600 text-slate-200 px-3 py-2 rounded-xl transition-colors cursor-pointer">
            ✕ إغلاق
        </button>
    </div>
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => {
                window.print();
            }, 600);
        });
    </script>
    @endif

    @if($watermark === 'confidential')
        <div class="watermark">ســـــري</div>
    @elseif($watermark === 'draft')
        <div class="watermark">مســــودة</div>
    @endif

    <!-- الترويسة الموحدة القابلة للتخصيص من الإدارة -->
    @include('pdf.components.header', [
        'title' => $printSettings['title'] ?? 'تقرير رفع دفاتر المتابعة',
        'departmentName' => 'الشؤون الأكاديمية والمتابعة',
        'startDate' => $periodStart ?? null,
        'endDate' => $periodEnd ?? null,
    ])
    </div>

    <!-- الإحصائيات (KPIs) -->
    @if(!isset($printSettings['showKPIs']) || $printSettings['showKPIs'])
    <div class="grid grid-cols-5 gap-3 mb-8">
        <div class="bg-white border border-slate-300 rounded-xl p-3 flex items-center gap-2.5 relative overflow-hidden">
            <div class="absolute top-0 right-0 bottom-0 w-1 opacity-80 brand-bg"></div>
            <div>
                <p class="text-slate-500 text-[10px] font-bold mb-0.5">إجمالي الحصص</p>
                <p class="text-lg font-black leading-none text-slate-800">{{ $kpis['total_expected'] ?? 0 }}</p>
            </div>
        </div>

        <div class="bg-white border border-slate-300 rounded-xl p-3 flex items-center gap-2.5 relative overflow-hidden">
            <div class="absolute top-0 right-0 bottom-0 w-1 opacity-80 brand-bg"></div>
            <div>
                <p class="text-slate-500 text-[10px] font-bold mb-0.5">الرفع من لوحة التحكم</p>
                <p class="text-lg font-black leading-none text-sky-700">{{ $kpis['total_dashboard'] ?? 0 }}</p>
            </div>
        </div>

        <div class="bg-white border border-slate-300 rounded-xl p-3 flex items-center gap-2.5 relative overflow-hidden">
            <div class="absolute top-0 right-0 bottom-0 w-1 opacity-80 brand-bg"></div>
            <div>
                <p class="text-slate-500 text-[10px] font-bold mb-0.5">الرفع من التطبيق</p>
                <p class="text-lg font-black leading-none text-indigo-700">{{ $kpis['total_app'] ?? 0 }}</p>
            </div>
        </div>

        <div class="bg-white border border-slate-300 rounded-xl p-3 flex items-center gap-2.5 relative overflow-hidden">
            <div class="absolute top-0 right-0 bottom-0 w-1 opacity-80 brand-bg"></div>
            <div>
                <p class="text-slate-500 text-[10px] font-bold mb-0.5">الرفع المتأخر</p>
                <p class="text-lg font-black leading-none text-amber-700">{{ $kpis['total_late'] ?? 0 }}</p>
            </div>
        </div>

        <div class="bg-white border border-slate-300 rounded-xl p-3 flex items-center gap-2.5 relative overflow-hidden">
            <div class="absolute top-0 right-0 bottom-0 w-1 opacity-80 brand-bg"></div>
            <div>
                <p class="text-slate-500 text-[10px] font-bold mb-0.5">التقصير (غير مرفوع)</p>
                <p class="text-lg font-black leading-none text-rose-700">{{ $kpis['total_deficit'] ?? 0 }}</p>
            </div>
        </div>
    </div>
    @endif

    <table class="w-full text-right border-collapse border border-slate-200 mt-2 text-xs">
        <thead>
            <tr class="brand-bg">
                <th class="border border-slate-200 p-2 font-bold w-10 text-center">م</th>
                <th class="border border-slate-200 p-2 font-bold">اسم المعلم</th>
                <th class="border border-slate-200 p-2 font-bold text-center">إجمالي الحصص</th>
                <th class="border border-slate-200 p-2 font-bold text-center">الرفع من لوحة التحكم</th>
                <th class="border border-slate-200 p-2 font-bold text-center">الرفع من التطبيق</th>
                <th class="border border-slate-200 p-2 font-bold text-center">الرفع المتأخر</th>
                <th class="border border-slate-200 p-2 font-bold text-center">التقصير</th>
            </tr>
        </thead>
        <tbody>
            @php $count = 1; @endphp
            @forelse($teachersData as $teacher)
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="border border-slate-200 p-2 text-center">{{ $count++ }}</td>
                    <td class="border border-slate-200 p-2 font-semibold">{{ $teacher['name'] }}</td>
                    <td class="border border-slate-200 p-2 text-center font-bold text-slate-700">{{ $teacher['total_lessons'] }}</td>
                    <td class="border border-slate-200 p-2 text-center font-bold text-sky-700">{{ $teacher['dashboard_uploads'] }}</td>
                    <td class="border border-slate-200 p-2 text-center font-bold text-indigo-700">{{ $teacher['app_uploads'] }}</td>
                    <td class="border border-slate-200 p-2 text-center font-bold text-amber-600">{{ $teacher['late_uploads'] }}</td>
                    <td class="border border-slate-200 p-2 text-center font-bold text-rose-600">{{ $teacher['deficit_count'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="border border-slate-200 p-8 text-center text-slate-500 text-base">
                        لا توجد بيانات متاحة
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($teachersData))
        <tfoot>
            <tr class="bg-slate-100 font-black text-slate-800">
                <td colspan="2" class="border border-slate-200 p-2">الإجمالي الكلي</td>
                <td class="border border-slate-200 p-2 text-center">{{ $kpis['total_expected'] ?? 0 }}</td>
                <td class="border border-slate-200 p-2 text-center text-sky-700">{{ $kpis['total_dashboard'] ?? 0 }}</td>
                <td class="border border-slate-200 p-2 text-center text-indigo-700">{{ $kpis['total_app'] ?? 0 }}</td>
                <td class="border border-slate-200 p-2 text-center text-amber-700">{{ $kpis['total_late'] ?? 0 }}</td>
                <td class="border border-slate-200 p-2 text-center text-rose-700">{{ $kpis['total_deficit'] ?? 0 }}</td>
            </tr>
        </tfoot>
        @endif
    </table>

    <!-- التذييل والتواقيع والختم المعتمد -->
    @include('pdf.components.footer', [
        'branchId' => $branchId ?? null,
    ])
</body>
</html>
