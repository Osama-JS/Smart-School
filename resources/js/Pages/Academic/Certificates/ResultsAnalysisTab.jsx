import React, { useState } from 'react';
import {
    Award, BarChart3, BookOpen, CheckCircle2, FileDown,
    ShieldAlert, TrendingUp, Trophy, Users, Lock, AlertTriangle
} from 'lucide-react';

const DIST_COLORS = {
    excellent: { bar: 'bg-emerald-500', pill: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25' },
    vgood: { bar: 'bg-indigo-500', pill: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/25' },
    good: { bar: 'bg-sky-500', pill: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/25' },
    pass: { bar: 'bg-amber-500', pill: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25' },
    weak: { bar: 'bg-orange-500', pill: 'bg-orange-50 text-orange-700 border-orange-200 dark:bg-orange-500/15 dark:text-orange-300 dark:border-orange-500/25' },
    fail: { bar: 'bg-rose-500', pill: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/25' },
};

export default function ResultsAnalysisTab({
    analytics,
    divisionId,
    certType,
    semesterId,
    periodId,
    onSelectGradeFilter,
}) {
    const [selectedTier, setSelectedTier] = useState(null);

    if (!divisionId) {
        return (
            <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-12 text-center shadow-sm">
                <div className="w-16 h-16 rounded-2xl bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 flex items-center justify-center mx-auto mb-4">
                    <BarChart3 size={30} />
                </div>
                <h3 className="text-lg font-black text-slate-800 dark:text-white mb-1">اختر الصف والشعبة لعرض تحليل النتائج</h3>
                <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                    قم بتحديد الفصل الدراسي والشعبة من الفلاتر أعلاه لعرض المؤشرات التفصيلية وتوزيع التقديرات وتحليل المواد.
                </p>
            </div>
        );
    }

    const summary = analytics?.summary || {};
    const distribution = analytics?.grade_distribution || [];
    const subjects = analytics?.subjects || [];
    const topStudents = analytics?.top_students || [];
    const atRiskStudents = analytics?.at_risk_students || [];

    const hasData = (summary.graded_students || 0) > 0;

    const buildPdfUrl = () => {
        const params = {
            division: divisionId,
            type: certType,
            ...(certType === 'monthly' ? { period_id: periodId } : { semester_id: semesterId }),
        };
        return route('academic.certificates.analytics.pdf', params);
    };

    if (!hasData) {
        return (
            <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-12 text-center shadow-sm">
                <div className="w-16 h-16 rounded-2xl bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center mx-auto mb-4">
                    <AlertTriangle size={30} />
                </div>
                <h3 className="text-lg font-black text-slate-800 dark:text-white mb-1">لا توجد درجات مرصودة لتحليلها</h3>
                <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                    لم يتم رصد درجات لطلاب هذه الشعبة في الفترة المحددة بعد.
                </p>
            </div>
        );
    }

    return (
        <div className="space-y-6">
            {/* Header & Export Action */}
            <div className="flex flex-wrap items-center justify-between gap-4 bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-sm">
                <div className="flex items-center gap-3">
                    <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#4d7c0f] to-[#65a30d] text-white flex items-center justify-center shadow-md shadow-lime-700/20">
                        <BarChart3 size={22} />
                    </div>
                    <div>
                        <h2 className="text-base sm:text-lg font-black text-slate-900 dark:text-white">
                            تحليل نتائج الشعبة {analytics?.period_label ? `— ${analytics.period_label}` : ''}
                        </h2>
                        <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                            تحليل إحصائي شامل لمستويات الطلاب والمواد الدراسية ({summary.graded_students} من {summary.total_students} طالب مرصود)
                        </p>
                    </div>
                </div>

                <a
                    href={buildPdfUrl()}
                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl text-xs font-black bg-emerald-600 hover:bg-emerald-700 text-white shadow-md shadow-emerald-600/20 transition-all"
                >
                    <FileDown size={16} />
                    <span>تصدير تحليل النتائج PDF</span>
                </a>
            </div>

            {/* Executive KPI Cards */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-2">
                        <span className="text-xs font-bold text-slate-500 dark:text-slate-400">نسبة النجاح العامة</span>
                        <CheckCircle2 size={18} className="text-emerald-500" />
                    </div>
                    <div className="text-2xl font-black text-emerald-600 dark:text-emerald-400 font-mono">{summary.pass_rate}%</div>
                    <div className="text-[11px] font-bold text-slate-500 mt-1">
                        ناجح: <span className="text-emerald-600 dark:text-emerald-400">{summary.passed_count}</span> • راسب: <span className="text-rose-600 dark:text-rose-400">{summary.failed_count}</span>
                    </div>
                </div>

                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-2">
                        <span className="text-xs font-bold text-slate-500 dark:text-slate-400">المتوسط العام والوسيط</span>
                        <TrendingUp size={18} className="text-indigo-500" />
                    </div>
                    <div className="text-2xl font-black text-indigo-600 dark:text-indigo-400 font-mono">{summary.avg_percentage}%</div>
                    <div className="text-[11px] font-bold text-slate-500 mt-1">
                        الوسيط الإحصائي: <span className="font-mono text-slate-700 dark:text-slate-300">{summary.median_percentage}%</span>
                    </div>
                </div>

                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-2">
                        <span className="text-xs font-bold text-slate-500 dark:text-slate-400">أعلى وأدنى نسبة</span>
                        <Award size={18} className="text-amber-500" />
                    </div>
                    <div className="text-2xl font-black text-slate-900 dark:text-white font-mono">{summary.highest_percentage}%</div>
                    <div className="text-[11px] font-bold text-slate-500 mt-1">
                        أدنى نسبة: <span className="font-mono text-rose-600 dark:text-rose-400">{summary.lowest_percentage}%</span>
                    </div>
                </div>

                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-2">
                        <span className="text-xs font-bold text-slate-500 dark:text-slate-400">نسبة التميز (90%+)</span>
                        <Trophy size={18} className="text-[#65a30d]" />
                    </div>
                    <div className="text-2xl font-black text-[#4d7c0f] dark:text-lime-400 font-mono">{summary.excellent_rate}%</div>
                    <div className="text-[11px] font-bold text-slate-500 mt-1">
                        عدد المتفوقين: <span className="font-mono text-slate-700 dark:text-slate-300">{summary.excellent_count}</span> طالب
                    </div>
                </div>
            </div>

            {/* Grade Distribution */}
            <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                <div className="flex items-center justify-between mb-4">
                    <div>
                        <h3 className="text-base font-black text-slate-900 dark:text-white">توزيع التقديرات</h3>
                        <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">توزيع طلاب الشعبة على مستويات التقدير المعتمدة</p>
                    </div>
                </div>
                <div className="space-y-3">
                    {distribution.map((row) => {
                        const style = DIST_COLORS[row.code] || DIST_COLORS.good;
                        const active = selectedTier === row.code;
                        return (
                            <button
                                key={row.code}
                                type="button"
                                onClick={() => setSelectedTier(active ? null : row.code)}
                                className={`w-full text-right p-2.5 rounded-2xl border transition-all ${
                                    active
                                        ? 'border-primary-400 bg-primary-50/40 dark:bg-primary-950/20'
                                        : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-800/50'
                                }`}
                            >
                                <div className="flex items-center justify-between text-xs font-bold mb-1.5">
                                    <div className="flex items-center gap-2">
                                        <span className={`px-2.5 py-0.5 rounded-lg border text-[11px] font-black ${style.pill}`}>
                                            {row.label}
                                        </span>
                                        <span className="text-slate-600 dark:text-slate-300">{row.count} طالب</span>
                                    </div>
                                    <span className="font-mono font-black text-slate-800 dark:text-slate-200">{row.percentage}%</span>
                                </div>
                                <div className="w-full h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                    <div
                                        className={`h-full rounded-full transition-all duration-500 ${style.bar}`}
                                        style={{ width: `${Math.min(100, row.percentage)}%` }}
                                    />
                                </div>
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* Subject-level Analytics */}
            {subjects.length > 0 && (
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="p-6 border-b border-slate-100 dark:border-slate-800 flex items-center gap-2.5">
                        <BookOpen size={18} className="text-primary-600 dark:text-primary-400" />
                        <div>
                            <h3 className="text-base font-black text-slate-900 dark:text-white">تحليل الأداء حسب المواد الدراسية</h3>
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">مقارنة متوسط الدرجات ونسبة النجاح واكتشاف المواد الحرجة</p>
                        </div>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-right text-xs">
                            <thead className="bg-slate-50 dark:bg-slate-800/70 text-slate-500 dark:text-slate-400 font-black border-b border-slate-100 dark:border-slate-800">
                                <tr>
                                    <th className="py-3.5 px-5">المادة الدراسية</th>
                                    <th className="py-3.5 px-4 text-center">المرصودون</th>
                                    <th className="py-3.5 px-4 text-center">متوسط النسبة</th>
                                    <th className="py-3.5 px-4 text-center">أعلى / أدنى</th>
                                    <th className="py-3.5 px-4 text-center">نسبة النجاح</th>
                                    <th className="py-3.5 px-4 text-center">المتعثرون (&lt;50%)</th>
                                    <th className="py-3.5 px-4 text-center">المعتمدون</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {subjects.map((sub) => (
                                    <tr key={sub.subject_id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                                        <td className="py-3.5 px-5 font-black text-slate-800 dark:text-white">{sub.subject_name}</td>
                                        <td className="py-3.5 px-4 text-center font-mono font-bold text-slate-600 dark:text-slate-300">{sub.graded_count}</td>
                                        <td className="py-3.5 px-4 text-center">
                                            <span className="font-mono font-black text-indigo-600 dark:text-indigo-400">{sub.avg_percentage}%</span>
                                        </td>
                                        <td className="py-3.5 px-4 text-center font-mono text-slate-500 dark:text-slate-400">
                                            {sub.highest_percentage}% / {sub.lowest_percentage}%
                                        </td>
                                        <td className="py-3.5 px-4 text-center">
                                            <span className={`inline-flex px-2.5 py-1 rounded-full text-[11px] font-black border ${
                                                sub.pass_rate >= 80
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25'
                                                    : sub.pass_rate >= 50
                                                        ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25'
                                                        : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/25'
                                            }`}>
                                                {sub.pass_rate}%
                                            </span>
                                        </td>
                                        <td className="py-3.5 px-4 text-center font-mono font-black">
                                            {sub.failed_count > 0 ? (
                                                <span className="text-rose-600 dark:text-rose-400">{sub.failed_count}</span>
                                            ) : (
                                                <span className="text-emerald-600 dark:text-emerald-400">0</span>
                                            )}
                                        </td>
                                        <td className="py-3.5 px-4 text-center">
                                            <span className="inline-flex items-center gap-1 font-mono text-slate-600 dark:text-slate-300 font-bold">
                                                <Lock size={11} className="text-emerald-500" />
                                                {sub.locked_count}/{sub.graded_count}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* Top Students & At-Risk Students */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {/* Honor Roll */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                    <div className="flex items-center gap-2.5 mb-4">
                        <div className="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                            <Trophy size={18} />
                        </div>
                        <div>
                            <h3 className="text-base font-black text-slate-900 dark:text-white">لوحة الشرف (أوائل الشعبة)</h3>
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">أعلى 5 طلاب تحصيلاً في هذه الفترة</p>
                        </div>
                    </div>

                    <div className="space-y-2.5">
                        {topStudents.map((st, idx) => (
                            <div key={st.enrollment_id} className="flex items-center justify-between gap-3 p-3 rounded-2xl bg-slate-50/80 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">
                                <div className="flex items-center gap-3 min-w-0">
                                    <span className={`w-8 h-8 rounded-xl flex items-center justify-center font-black text-xs shrink-0 ${
                                        idx === 0
                                            ? 'bg-amber-100 text-amber-800 border border-amber-300'
                                            : idx === 1
                                                ? 'bg-slate-200 text-slate-700 border border-slate-300'
                                                : idx === 2
                                                    ? 'bg-orange-100 text-orange-800 border border-orange-300'
                                                    : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700'
                                    }`}>
                                        #{st.rank ?? idx + 1}
                                    </span>
                                    <div className="min-w-0">
                                        <p className="font-black text-sm text-slate-800 dark:text-white truncate">{st.student_name}</p>
                                        <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                                            المجموع: {st.total_marks} / {st.max_possible} • {st.grade_text}
                                        </p>
                                    </div>
                                </div>
                                <span className="font-mono font-black text-sm text-emerald-600 dark:text-emerald-400 shrink-0">
                                    {st.percentage}%
                                </span>
                            </div>
                        ))}
                    </div>
                </div>

                {/* At-Risk Students */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                    <div className="flex items-center gap-2.5 mb-4">
                        <div className="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                            <ShieldAlert size={18} />
                        </div>
                        <div>
                            <h3 className="text-base font-black text-slate-900 dark:text-white">قائمة التدخل الأكاديمي</h3>
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">الطلاب المتعثرون إجمالاً أو في مادة واحدة على الأقل (&lt;50%)</p>
                        </div>
                    </div>

                    {atRiskStudents.length === 0 ? (
                        <div className="py-10 text-center text-emerald-600 dark:text-emerald-400 font-bold text-sm">
                            لا يوجد طلاب متعثرون في هذه الشعبة
                        </div>
                    ) : (
                        <div className="space-y-2.5 max-h-[340px] overflow-y-auto pr-1">
                            {atRiskStudents.map((st) => (
                                <div key={st.enrollment_id} className="p-3 rounded-2xl bg-rose-50/40 dark:bg-rose-500/5 border border-rose-200/60 dark:border-rose-500/20">
                                    <div className="flex items-center justify-between gap-2 mb-1.5">
                                        <span className="font-black text-sm text-slate-800 dark:text-white">{st.student_name}</span>
                                        <span className="font-mono font-black text-xs px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">
                                            {st.percentage}%
                                        </span>
                                    </div>
                                    {st.weak_subjects?.length > 0 && (
                                        <div className="flex flex-wrap gap-1.5">
                                            {st.weak_subjects.map((subName, idx) => (
                                                <span key={idx} className="px-2 py-0.5 rounded-lg bg-white dark:bg-slate-900 border border-rose-200 dark:border-rose-500/30 text-[10px] font-bold text-rose-700 dark:text-rose-300">
                                                    {subName}
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
