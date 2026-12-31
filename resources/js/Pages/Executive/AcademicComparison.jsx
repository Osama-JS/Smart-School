import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, usePage } from '@inertiajs/react';
import {
    BarChart3, Printer, Trophy, TrendingUp, TrendingDown,
    GraduationCap, CheckCircle2, AlertTriangle, Award, Building2
} from 'lucide-react';
import {
    ResponsiveContainer, AreaChart, Area, XAxis, YAxis, CartesianGrid, Tooltip
} from 'recharts';

export default function AcademicComparison({
    term = 'all',
    year = 'active',
    availableYears = [],
    summary = {},
    branchComparison = [],
    gradeComparison = [],
    topSubjects = [],
    lowestSubjects = [],
    monthlyTrend = [],
}) {
    const { isChairman, canExportExecutive } = usePage().props;

    const handleTermChange = (newTerm) => {
        router.get(
            route('executive.academic-comparison'),
            { term: newTerm, year },
            { preserveState: true, preserveScroll: true }
        );
    };

    const handleYearChange = (newYear) => {
        router.get(
            route('executive.academic-comparison'),
            { term, year: newYear },
            { preserveState: true, preserveScroll: true }
        );
    };

    const termButtons = [
        { key: 'all', label: 'جميع الفصول' },
        { key: '1', label: 'الفصل الأول' },
        { key: '2', label: 'الفصل الثاني' },
    ];

    const kpiCards = [
        {
            title: 'المتوسط العام (الفصلي)',
            value: `${summary.overall_avg ?? 0}%`,
            sub: `${summary.total_students ?? 0} طالب مقيّم`,
            icon: BarChart3,
            color: 'from-sky-500 to-blue-600',
        },
        {
            title: 'متوسط التقييمات الشهرية',
            value: `${summary.monthly_avg ?? 0}%`,
            sub: 'من الدرجات الشهرية المعتمدة',
            icon: TrendingUp,
            color: 'from-indigo-500 to-violet-600',
        },
        {
            title: 'نسبة النجاح العامة',
            value: `${summary.overall_pass_rate ?? 0}%`,
            sub: 'المستوفون لحد النجاح (50%+)',
            icon: CheckCircle2,
            color: 'from-emerald-500 to-green-600',
        },
        {
            title: 'نسبة التعثر / الرسوب',
            value: `${summary.overall_fail_rate ?? 0}%`,
            sub: 'دون حد النجاح وتحتاج متابعة',
            icon: AlertTriangle,
            color: 'from-rose-500 to-red-600',
        },
        {
            title: 'أعلى فرع تحصيلاً',
            value: summary.top_branch_name || '—',
            sub: `بمتوسط ${summary.top_branch_avg ?? 0}%`,
            icon: Trophy,
            color: 'from-amber-500 to-orange-600',
        },
    ];

    return (
        <AdminLayout activeMenu="مقارنة الأداء الأكاديمي">
            <Head title="مقارنة الأداء الأكاديمي والنتائج بين الفروع" />

            <div className="space-y-6 pb-10" dir="rtl">
                {/* Header Banner */}
                <div className="rounded-3xl bg-gradient-to-l from-[#0c4a6e] via-[#0369a1] to-[#0f172a] text-white p-6 md:p-8 shadow-lg">
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-sky-200 text-xs font-bold mb-2.5">
                                <GraduationCap size={14} />
                                <span>التحليل الأكاديمي المقارن — مجلس الإدارة</span>
                            </div>
                            <h1 className="text-2xl md:text-3xl font-black">مقارنة الأداء الأكاديمي والنتائج بين الفروع</h1>
                            <p className="text-sky-100/85 text-sm font-medium mt-1">
                                مقارنة نسب النجاح والتعثر ومتوسطات الدرجات الشهرية والفصلية وأعلى وأقل المواد تحصيلاً عبر جميع الفروع.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <select
                                value={year}
                                onChange={(e) => handleYearChange(e.target.value)}
                                className="px-3.5 py-2 rounded-xl bg-black/20 border border-white/15 text-white text-xs font-black focus:ring-0 cursor-pointer"
                            >
                                <option value="active" className="text-slate-900">السنة الدراسية النشطة</option>
                                <option value="all" className="text-slate-900">جميع السنوات الدراسية</option>
                                {availableYears.map((yr) => (
                                    <option key={yr} value={yr} className="text-slate-900">
                                        {yr}
                                    </option>
                                ))}
                            </select>
                            <div className="flex bg-black/20 p-1 rounded-xl">
                                {termButtons.map((b) => (
                                    <button
                                        key={b.key}
                                        type="button"
                                        onClick={() => handleTermChange(b.key)}
                                        className={`px-3.5 py-1.5 rounded-lg text-xs font-black transition-all ${
                                            term === b.key
                                                ? 'bg-white text-sky-900 shadow-sm'
                                                : 'text-sky-100/80 hover:text-white'
                                        }`}
                                    >
                                        {b.label}
                                    </button>
                                ))}
                            </div>
                            {(isChairman || canExportExecutive) && (
                                <a
                                    href={route('executive.academic-comparison.pdf', { term, year })}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-black shadow-md transition-colors"
                                >
                                    <Printer size={15} />
                                    تصدير التقرير (PDF)
                                </a>
                            )}
                        </div>
                    </div>
                </div>

                {/* KPI Strip */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                    {kpiCards.map((card, i) => {
                        const Icon = card.icon;
                        return (
                            <div key={i} className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-sm flex flex-col justify-between gap-3">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-bold text-slate-500 dark:text-slate-400">{card.title}</span>
                                    <div className={`w-9 h-9 rounded-xl bg-gradient-to-br ${card.color} text-white flex items-center justify-center shadow-sm`}>
                                        <Icon size={17} />
                                    </div>
                                </div>
                                <div>
                                    <div className="text-xl font-black text-slate-900 dark:text-white truncate">{card.value}</div>
                                    <div className="text-[11px] font-semibold text-slate-500 mt-0.5">{card.sub}</div>
                                </div>
                            </div>
                        );
                    })}
                </div>

                {/* Monthly Academic Performance Trend Chart */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                    <div className="flex items-center justify-between gap-2 mb-4">
                        <h2 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2">
                            <TrendingUp size={18} className="text-sky-600" />
                            اتجاه الأداء الأكاديمي الشهري عبر الفترات
                        </h2>
                        <span className="text-[11px] font-bold text-slate-400">متوسط التقييمات الشهرية المعتمدة</span>
                    </div>
                    {monthlyTrend.length > 0 ? (
                        <div className="h-64 w-full" dir="ltr">
                            <ResponsiveContainer width="100%" height="100%">
                                <AreaChart data={monthlyTrend} margin={{ top: 10, right: 20, left: 0, bottom: 0 }}>
                                    <defs>
                                        <linearGradient id="acadTrendGrad" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="5%" stopColor="#0284c7" stopOpacity={0.35} />
                                            <stop offset="95%" stopColor="#0284c7" stopOpacity={0.02} />
                                        </linearGradient>
                                    </defs>
                                    <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                                    <XAxis dataKey="label" tick={{ fontSize: 11, fill: '#64748b' }} />
                                    <YAxis domain={[0, 100]} tick={{ fontSize: 11, fill: '#64748b' }} />
                                    <Tooltip
                                        content={({ active, payload }) => {
                                            if (!active || !payload || !payload.length) return null;
                                            const row = payload[0].payload;
                                            return (
                                                <div className="rounded-xl bg-slate-900 text-white px-3 py-2 text-xs shadow-lg" dir="rtl">
                                                    <div className="font-black">{row.label}</div>
                                                    <div className="text-sky-300 font-bold">المتوسط: {row.avg_score}%</div>
                                                    <div className="text-slate-300 text-[11px]">عدد السجلات: {row.records}</div>
                                                </div>
                                            );
                                        }}
                                    />
                                    <Area
                                        type="monotone"
                                        dataKey="avg_score"
                                        stroke="#0284c7"
                                        strokeWidth={2.5}
                                        fillOpacity={1}
                                        fill="url(#acadTrendGrad)"
                                    />
                                </AreaChart>
                            </ResponsiveContainer>
                        </div>
                    ) : (
                        <p className="py-10 text-center text-xs font-bold text-slate-400">
                            لا توجد تقييمات شهرية معتمدة كافية لرسم منحنى الاتجاه في النطاق المختار.
                        </p>
                    )}
                </div>

                {/* Branch Comparison Table */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="p-6 border-b border-slate-100 dark:border-slate-800">
                        <h2 className="text-lg font-black text-slate-800 dark:text-white flex items-center gap-2">
                            <Building2 size={19} className="text-sky-600" />
                            جدول مقارنة التحصيل ونسب النجاح لكل فرع
                        </h2>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-right text-xs">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 font-black border-b border-slate-100 dark:border-slate-800">
                                <tr>
                                    <th className="px-5 py-3.5">الفرع</th>
                                    <th className="px-4 py-3.5 text-center">الطلاب المقيّمون</th>
                                    <th className="px-4 py-3.5 text-center">متوسط الدرجات الشهرية</th>
                                    <th className="px-4 py-3.5 text-center">متوسط الدرجات الفصلية</th>
                                    <th className="px-4 py-3.5 text-center">ناجح / متعثر</th>
                                    <th className="px-4 py-3.5 text-center">نسبة النجاح</th>
                                    <th className="px-4 py-3.5 text-center">نسبة التميز (90%+)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {branchComparison.map((b) => (
                                    <tr key={b.branch_id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                        <td className="px-5 py-4 font-black text-sm text-slate-800 dark:text-white">{b.branch_name}</td>
                                        <td className="px-4 py-4 text-center font-bold text-slate-700 dark:text-slate-200">
                                            {b.students_evaluated}
                                            <span className="block text-[10px] text-slate-400">{b.records_count} سجل مادة</span>
                                        </td>
                                        <td className="px-4 py-4 text-center font-black text-indigo-600 dark:text-indigo-400">{b.monthly_avg}%</td>
                                        <td className="px-4 py-4 text-center font-black text-sky-700 dark:text-sky-400">{b.semester_avg}%</td>
                                        <td className="px-4 py-4 text-center font-bold">
                                            <span className="text-emerald-600">{b.pass_count}</span>
                                            <span className="text-slate-400 mx-1">/</span>
                                            <span className="text-rose-600">{b.fail_count}</span>
                                        </td>
                                        <td className="px-4 py-4 text-center">
                                            <div className="font-black text-emerald-700 dark:text-emerald-400">{b.pass_rate}%</div>
                                            <div className="w-24 h-2 bg-slate-100 dark:bg-slate-800 rounded-full mx-auto mt-1 overflow-hidden">
                                                <div className="h-full bg-emerald-500 rounded-full" style={{ width: `${Math.min(100, b.pass_rate)}%` }} />
                                            </div>
                                        </td>
                                        <td className="px-4 py-4 text-center">
                                            <span className="px-2.5 py-1 rounded-full bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300 font-black">
                                                {b.excellence_rate}%
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                                {branchComparison.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="py-10 text-center text-slate-400 font-bold">
                                            لا توجد بيانات درجات مرصودة بعد.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Grade Comparison + Subject Rankings */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Grade Averages */}
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                        <h3 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2 mb-4">
                            <Award size={18} className="text-indigo-600" />
                            مقارنة التحصيل حسب الصفوف الدراسية
                        </h3>
                        <div className="space-y-3.5">
                            {gradeComparison.map((g, idx) => (
                                <div key={idx} className="space-y-1">
                                    <div className="flex items-center justify-between text-xs font-bold">
                                        <span className="text-slate-700 dark:text-slate-200">{g.grade_name}</span>
                                        <span className="text-slate-500">
                                            متوسط <strong className="text-sky-600">{g.avg_score}%</strong> • نجاح {g.pass_rate}%
                                        </span>
                                    </div>
                                    <div className="w-full h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                        <div
                                            className="h-full rounded-full bg-gradient-to-l from-sky-500 to-indigo-500"
                                            style={{ width: `${Math.min(100, g.avg_score)}%` }}
                                        />
                                    </div>
                                </div>
                            ))}
                            {gradeComparison.length === 0 && (
                                <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد نتائج مصنفة للصفوف بعد.</p>
                            )}
                        </div>
                    </div>

                    {/* Highest Performing Subjects */}
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                        <h3 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2 mb-4">
                            <TrendingUp size={18} className="text-emerald-600" />
                            أعلى المواد تحصيلاً
                        </h3>
                        <div className="space-y-3">
                            {topSubjects.map((s, idx) => (
                                <div key={idx} className="p-3 rounded-2xl bg-emerald-50/60 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/50 flex items-center justify-between">
                                    <div>
                                        <div className="text-xs font-black text-slate-800 dark:text-white">{s.subject_name}</div>
                                        <div className="text-[11px] font-semibold text-slate-500">نسبة النجاح: {s.pass_rate}% • {s.records} سجل</div>
                                    </div>
                                    <span className="px-2.5 py-1 rounded-xl bg-emerald-600 text-white text-xs font-black">
                                        {s.avg_score}%
                                    </span>
                                </div>
                            ))}
                            {topSubjects.length === 0 && (
                                <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد بيانات مواد مرصودة بعد.</p>
                            )}
                        </div>
                    </div>

                    {/* Lowest Performing Subjects */}
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                        <h3 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2 mb-4">
                            <TrendingDown size={18} className="text-rose-600" />
                            أقل المواد تحصيلاً (تحتاج دعم توجيهي)
                        </h3>
                        <div className="space-y-3">
                            {lowestSubjects.map((s, idx) => (
                                <div key={idx} className="p-3 rounded-2xl bg-rose-50/60 dark:bg-rose-950/20 border border-rose-100 dark:border-rose-900/50 flex items-center justify-between">
                                    <div>
                                        <div className="text-xs font-black text-slate-800 dark:text-white">{s.subject_name}</div>
                                        <div className="text-[11px] font-semibold text-slate-500">نسبة النجاح: {s.pass_rate}% • {s.records} سجل</div>
                                    </div>
                                    <span className="px-2.5 py-1 rounded-xl bg-rose-600 text-white text-xs font-black">
                                        {s.avg_score}%
                                    </span>
                                </div>
                            ))}
                            {lowestSubjects.length === 0 && (
                                <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد بيانات مواد مرصودة بعد.</p>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
