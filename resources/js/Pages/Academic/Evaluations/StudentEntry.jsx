import React, { useState, useEffect, useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight, GraduationCap, Save, Sparkles, Search, Lock,
    AlertTriangle, CheckCircle2, RotateCcw, Calendar, Clock, X, BarChart3
} from 'lucide-react';
import Swal from 'sweetalert2';

const RATING_OPTIONS = [
    {
        value: 4,
        dot: 'bg-emerald-500',
        pillBg: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
        activeClass: 'bg-emerald-600 text-white border-emerald-600 shadow-sm shadow-emerald-500/25',
    },
    {
        value: 3,
        dot: 'bg-blue-500',
        pillBg: 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30',
        activeClass: 'bg-blue-600 text-white border-blue-600 shadow-sm shadow-blue-500/25',
    },
    {
        value: 2,
        dot: 'bg-amber-500',
        pillBg: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
        activeClass: 'bg-amber-500 text-white border-amber-500 shadow-sm shadow-amber-500/25',
    },
    {
        value: 1,
        dot: 'bg-rose-500',
        pillBg: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
        activeClass: 'bg-rose-600 text-white border-rose-600 shadow-sm shadow-rose-500/25',
    },
];

function buildInitialStudentEntries(students) {
    const initial = {};
    students.forEach((st) => {
        initial[st.enrollment_id] = { ...(st.scores || {}) };
    });
    return initial;
}

function buildInitialStudentNotes(students) {
    const initial = {};
    students.forEach((st) => {
        initial[st.enrollment_id] = { ...(st.notes || {}) };
    });
    return initial;
}

export default function StudentEntry({
    criteria = [],
    grades = [],
    subjects = [],
    students = [],
    periodOptions = [],
    selectedPeriod = {},
    settings = {},
    entryStatus = { allowed: true, reason: null, deadline: null },
    filters = {},
}) {
    const ratingLabels = settings?.rating_labels || { 4: 'ممتاز', 3: 'جيد جداً', 2: 'جيد', 1: 'ضعيف' };
    const canSave = entryStatus?.allowed !== false;
    const autoSyncEnabled = settings?.auto_sync_gradebook_homework_oral !== false;
    const lockGradebookEnabled = Boolean(settings?.lock_gradebook_criteria);

    const [filterState, setFilterState] = useState({
        grade_id: filters.grade_id || '',
        division_id: filters.division_id || '',
        subject_id: filters.subject_id || '',
        period_key: filters.period_key || selectedPeriod.key || '',
    });

    const [quickSearch, setQuickSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('all'); // 'all' | 'complete' | 'incomplete'
    const [entries, setEntries] = useState(() => buildInitialStudentEntries(students));
    const [notesEntries, setNotesEntries] = useState(() => buildInitialStudentNotes(students));
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setEntries(buildInitialStudentEntries(students));
        setNotesEntries(buildInitialStudentNotes(students));
    }, [students]);

    const initialSnapshot = useMemo(() => buildInitialStudentEntries(students), [students]);
    const initialNotesSnapshot = useMemo(() => buildInitialStudentNotes(students), [students]);

    const isDirty = useMemo(() => {
        return students.some((st) => {
            const cur = entries[st.enrollment_id] || {};
            const orig = initialSnapshot[st.enrollment_id] || {};
            const curNotes = notesEntries[st.enrollment_id] || {};
            const origNotes = initialNotesSnapshot[st.enrollment_id] || {};
            return criteria.some((c) => (
                String(cur[c.id] ?? '') !== String(orig[c.id] ?? '')
                || String(curNotes[c.id] ?? '') !== String(origNotes[c.id] ?? '')
            ));
        });
    }, [students, entries, notesEntries, initialSnapshot, initialNotesSnapshot, criteria]);

    const stats = useMemo(() => {
        const total = students.length;
        let completed = 0;
        const dist = { 4: 0, 3: 0, 2: 0, 1: 0 };
        let totalScores = 0;

        students.forEach((st) => {
            const scores = entries[st.enrollment_id] || {};
            const isComplete = criteria.length > 0 && criteria.every((c) => Number(scores[c.id]) >= 1);
            if (isComplete) completed++;

            criteria.forEach((c) => {
                const v = Number(scores[c.id] || 0);
                if (v >= 1 && v <= 4) {
                    dist[v]++;
                    totalScores++;
                }
            });
        });

        const incomplete = Math.max(0, total - completed);
        const pct = total > 0 ? Math.round((completed / total) * 100) : 0;
        return { total, completed, incomplete, pct, dist, totalScores };
    }, [students, entries, criteria]);

    const visibleStudents = useMemo(() => {
        const q = quickSearch.trim().toLowerCase();
        return students.filter((st) => {
            if (q && !(st.student_name || '').toLowerCase().includes(q)) return false;
            const scores = entries[st.enrollment_id] || {};
            const isComplete = criteria.length > 0 && criteria.every((c) => Number(scores[c.id]) >= 1);
            if (statusFilter === 'complete' && !isComplete) return false;
            if (statusFilter === 'incomplete' && isComplete) return false;
            return true;
        });
    }, [students, quickSearch, statusFilter, entries, criteria]);

    const selectedGrade = grades.find((g) => String(g.id) === String(filterState.grade_id));
    const divisions = selectedGrade?.divisions || [];

    const reloadContext = (patch) => {
        const next = { ...filterState, ...patch };
        setFilterState(next);
        router.get(route('academic.evaluations.students.entry'), next, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const setScore = (enrollmentId, criteriaId, rating) => {
        if (!canSave) return;
        setEntries((prev) => ({
            ...prev,
            [enrollmentId]: {
                ...(prev[enrollmentId] || {}),
                [criteriaId]: rating,
            },
        }));
    };

    const setNote = (enrollmentId, criteriaId, text) => {
        if (!canSave) return;
        setNotesEntries((prev) => ({
            ...prev,
            [enrollmentId]: {
                ...(prev[enrollmentId] || {}),
                [criteriaId]: text,
            },
        }));
    };

    const fillColumn = (criteriaId, rating) => {
        if (!canSave) return;
        setEntries((prev) => {
            const next = { ...prev };
            visibleStudents.forEach((st) => {
                if ((st.locked_criteria || []).includes(criteriaId)) return;
                next[st.enrollment_id] = {
                    ...(next[st.enrollment_id] || {}),
                    [criteriaId]: rating,
                };
            });
            return next;
        });
    };

    const fillAll = (rating) => {
        if (!canSave) return;
        const updated = { ...entries };
        visibleStudents.forEach((st) => {
            const locked = st.locked_criteria || [];
            const prevScores = { ...(updated[st.enrollment_id] || {}) };
            criteria.forEach((c) => {
                if (!locked.includes(c.id)) {
                    prevScores[c.id] = rating;
                }
            });
            updated[st.enrollment_id] = prevScores;
        });
        setEntries(updated);
    };

    const resetChanges = () => {
        setEntries(buildInitialStudentEntries(students));
        setNotesEntries(buildInitialStudentNotes(students));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!canSave || !filterState.division_id || !filterState.subject_id) return;

        setSaving(true);
        const payload = Object.entries(entries).map(([enrollmentId, scores]) => ({
            enrollment_id: Number(enrollmentId),
            scores,
            notes: notesEntries[enrollmentId] || {},
        }));

        router.post(
            route('academic.evaluations.students.store'),
            {
                division_id: filterState.division_id,
                subject_id: filterState.subject_id,
                period_key: filterState.period_key,
                entries: payload,
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الحفظ',
                        text: 'تم حفظ تقييمات الطلاب بنجاح.',
                        timer: 1800,
                        showConfirmButton: false,
                    });
                },
                onError: (errors) => {
                    const msg = Object.values(errors || {})[0] || 'تعذر حفظ التقييمات، تحقق من الصلاحيات والبيانات.';
                    Swal.fire({ icon: 'error', title: 'تنبيه', text: msg });
                },
            }
        );
    };

    const selectionSteps = [
        { step: 1, title: 'اختيار الصف الدراسي', done: Boolean(filterState.grade_id) },
        { step: 2, title: 'اختيار الشعبة', done: Boolean(filterState.division_id) },
        { step: 3, title: 'اختيار المادة الدراسية', done: Boolean(filterState.subject_id) },
    ];

    return (
        <AdminLayout activeMenu="تقييم طلابي">
            <Head title="إدخال تقييم الطلاب" />

            <div className="max-w-[1600px] mx-auto space-y-5 pb-28">
                {/* Hero Header */}
                <div className="relative overflow-hidden bg-gradient-to-br from-emerald-50/85 via-white to-teal-50/40 dark:from-emerald-500/10 dark:via-[#121820]/95 dark:to-[#121820]/95 border border-emerald-100 dark:border-emerald-500/15 rounded-3xl p-6 md:p-7 shadow-sm dark:shadow-none bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:20px_20px]">
                    <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-500 to-primary-500" />

                    <div className="relative z-10 space-y-5">
                        <div className="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                            <div className="space-y-2.5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={route('academic.evaluations.index', { tab: 'student_evals' })}
                                        className="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 hover:text-emerald-800 bg-white dark:bg-slate-800 px-3.5 py-1.5 rounded-xl border border-emerald-100 dark:border-slate-700 shadow-sm transition-colors"
                                    >
                                        <ArrowRight size={14} /> عودة إلى التقييمات
                                    </Link>
                                    {selectedPeriod?.label && (
                                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/90 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                            <Calendar size={12} className="text-emerald-500" />
                                            {selectedPeriod.label}
                                        </span>
                                    )}
                                    <span className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-black border ${
                                        canSave
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                                            : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30'
                                    }`}>
                                        {canSave ? <CheckCircle2 size={12} /> : <Lock size={12} />}
                                        {canSave ? 'مفتوح للرصد' : 'الإدخال مغلق'}
                                    </span>
                                    {autoSyncEnabled && (
                                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50/90 dark:bg-emerald-500/10 border border-emerald-200/70 dark:border-emerald-500/20 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                                            {lockGradebookEnabled ? <Lock size={11} /> : <Sparkles size={11} />}
                                            مربوط تلقائياً بسجل الدرجات (الواجبات والشفهي)
                                        </span>
                                    )}
                                </div>

                                <h1 className="text-2xl md:text-3xl font-black text-slate-800 dark:text-white flex items-center gap-3 pt-1">
                                    <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-md shadow-emerald-500/20 flex items-center justify-center shrink-0">
                                        <GraduationCap size={22} />
                                    </div>
                                    إدخال تقييم الطلاب
                                </h1>
                                <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                    اختر الفترة والصف والشعبة والمادة لرصد تقييم الطلاب وفق المعايير المعتمدة
                                </p>
                            </div>
                        </div>

                        {/* Filters */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-4 border-t border-slate-200/70 dark:border-slate-800">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الفترة</label>
                                <select
                                    value={filterState.period_key}
                                    onChange={(e) => reloadContext({ period_key: e.target.value })}
                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-emerald-500"
                                >
                                    {periodOptions.map((opt) => (
                                        <option key={opt.key} value={opt.key}>{opt.label}</option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف</label>
                                <select
                                    value={filterState.grade_id}
                                    onChange={(e) => reloadContext({ grade_id: e.target.value, division_id: '' })}
                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-emerald-500"
                                >
                                    <option value="">اختر الصف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <select
                                    value={filterState.division_id}
                                    onChange={(e) => reloadContext({ division_id: e.target.value })}
                                    disabled={!filterState.grade_id}
                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 disabled:opacity-50 outline-none focus:border-emerald-500"
                                >
                                    <option value="">اختر الشعبة</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المادة</label>
                                <select
                                    value={filterState.subject_id}
                                    onChange={(e) => reloadContext({ subject_id: e.target.value })}
                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-emerald-500"
                                >
                                    <option value="">اختر المادة</option>
                                    {subjects.map((s) => (
                                        <option key={s.id} value={s.id}>{s.name}</option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">بحث باسم الطالب</label>
                                <div className="relative">
                                    <Search size={14} className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        type="text"
                                        value={quickSearch}
                                        onChange={(e) => setQuickSearch(e.target.value)}
                                        placeholder="ابحث عن طالب..."
                                        className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 pr-9 pl-8 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-emerald-500"
                                    />
                                    {quickSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setQuickSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-500"
                                        >
                                            <X size={14} />
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Closed / Locked Entry Banner */}
                {!canSave && (
                    <div className="bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300 rounded-2xl px-5 py-4 flex items-center gap-3 text-sm font-bold shadow-sm">
                        <AlertTriangle size={18} className="shrink-0 text-rose-600 dark:text-rose-400" />
                        <span>{entryStatus?.reason || 'إدخال تقييمات الطلاب مغلق حالياً حسب إعدادات التقييم.'}</span>
                    </div>
                )}

                {/* Live KPI Strip */}
                {students.length > 0 && (
                    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
                        {/* Completion Progress */}
                        <div className="bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl p-4 shadow-sm">
                            <div className="flex items-center justify-between text-xs font-bold mb-2">
                                <span className="text-slate-500 dark:text-slate-400">نسبة إنجاز الرصد</span>
                                <span className="font-black text-emerald-600 dark:text-emerald-400">{stats.pct}%</span>
                            </div>
                            <div className="flex items-baseline gap-1.5 mb-2.5">
                                <span className="text-xl font-black text-slate-800 dark:text-white">{stats.completed}</span>
                                <span className="text-xs font-bold text-slate-400">/ {stats.total} طالب مكتمل</span>
                            </div>
                            <div className="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                <div
                                    className="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-500 transition-all duration-500"
                                    style={{ width: `${stats.pct}%` }}
                                />
                            </div>
                        </div>

                        {/* Live Score Distribution */}
                        <div className="bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl p-4 shadow-sm">
                            <div className="flex items-center justify-between text-xs font-bold mb-2">
                                <span className="text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                                    <BarChart3 size={13} className="text-emerald-500" /> توزيع التقييمات المباشر
                                </span>
                                <span className="text-[11px] text-slate-400 font-bold">{stats.totalScores} تقييم</span>
                            </div>
                            <div className="grid grid-cols-4 gap-1.5 mb-2.5">
                                {RATING_OPTIONS.map((opt) => (
                                    <div key={opt.value} className={`rounded-xl border px-1.5 py-1 text-center ${opt.pillBg}`}>
                                        <div className="text-xs font-black leading-tight">{stats.dist[opt.value]}</div>
                                        <div className="text-[9px] font-bold truncate">{ratingLabels[opt.value]}</div>
                                    </div>
                                ))}
                            </div>
                            <div className="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden flex">
                                {stats.totalScores > 0 && RATING_OPTIONS.map((opt) => {
                                    const w = (stats.dist[opt.value] / stats.totalScores) * 100;
                                    return w > 0 ? <div key={opt.value} className={`${opt.dot} h-full transition-all`} style={{ width: `${w}%` }} /> : null;
                                })}
                            </div>
                        </div>

                        {/* Remaining Students */}
                        <button
                            type="button"
                            onClick={() => setStatusFilter((prev) => (prev === 'incomplete' ? 'all' : 'incomplete'))}
                            className={`text-right bg-white dark:bg-[#121820]/90 border rounded-2xl p-4 shadow-sm transition-all ${
                                statusFilter === 'incomplete'
                                    ? 'border-amber-400 ring-2 ring-amber-400/20'
                                    : 'border-slate-100 dark:border-slate-800 hover:border-amber-200 dark:hover:border-amber-500/30'
                            }`}
                        >
                            <div className="flex items-center justify-between text-xs font-bold mb-1.5">
                                <span className="text-slate-500 dark:text-slate-400">متبقي للرصد</span>
                                <span className="text-[10px] font-black text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-500/10 px-2 py-0.5 rounded-full">
                                    {statusFilter === 'incomplete' ? 'عرض الكل' : 'تصفية الناقص'}
                                </span>
                            </div>
                            <div className="text-xl font-black text-slate-800 dark:text-white">{stats.incomplete} طالب</div>
                            <p className="text-[11px] font-medium text-slate-400 mt-1">
                                {stats.incomplete === 0 ? 'جميع الطلاب مكتملو الرصد' : 'اضغط لعرض الطلاب غير المكتملين فقط'}
                            </p>
                        </button>

                        {/* Deadline & Gradebook Card */}
                        <div className="bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl p-4 shadow-sm flex flex-col justify-between">
                            <div className="flex items-center justify-between text-xs font-bold">
                                <span className="text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                                    <Clock size={13} className="text-teal-500" /> حالة المهلة والربط
                                </span>
                                {lockGradebookEnabled && (
                                    <span className="px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-[10px] font-black">
                                        قفل من السجل
                                    </span>
                                )}
                            </div>
                            <div className="mt-2">
                                <div className="text-sm font-black text-slate-800 dark:text-white">
                                    {entryStatus?.deadline ? `الموعد النهائي: ${entryStatus.deadline}` : 'فترة مفتوحة'}
                                </div>
                                <p className="text-[11px] font-medium text-slate-400 mt-0.5">
                                    {autoSyncEnabled ? 'الواجبات والشفهي تستورد من سجل الدرجات' : 'الإدخال يدوي لجميع المعايير'}
                                </p>
                            </div>
                        </div>
                    </div>
                )}

                {/* Main Content */}
                {!filterState.division_id || !filterState.subject_id ? (
                    <div className="bg-white dark:bg-[#121820]/90 rounded-3xl border border-slate-100 dark:border-slate-800 p-10 md:p-14 text-center shadow-sm space-y-6">
                        <div className="w-16 h-16 mx-auto rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <GraduationCap size={32} />
                        </div>
                        <div>
                            <h2 className="text-lg font-black text-slate-800 dark:text-white">اختر بيانات الشعبة والمادة للبدء في الرصد</h2>
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                اتبع الخطوات الثلاث من شريط الفلاتر أعلاه لعرض قائمة الطلاب
                            </p>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 max-w-2xl mx-auto text-right">
                            {selectionSteps.map((s) => (
                                <div
                                    key={s.step}
                                    className={`flex items-center gap-3 p-3.5 rounded-2xl border transition-all ${
                                        s.done
                                            ? 'bg-emerald-50/70 dark:bg-emerald-500/10 border-emerald-200 dark:border-emerald-500/30'
                                            : 'bg-slate-50 dark:bg-slate-900/50 border-slate-200/80 dark:border-slate-800'
                                    }`}
                                >
                                    <div className={`w-7 h-7 rounded-xl flex items-center justify-center text-xs font-black shrink-0 ${
                                        s.done
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-white dark:bg-slate-800 text-slate-500 border border-slate-200 dark:border-slate-700'
                                    }`}>
                                        {s.done ? <CheckCircle2 size={14} /> : s.step}
                                    </div>
                                    <span className={`text-xs font-bold ${s.done ? 'text-emerald-800 dark:text-emerald-300' : 'text-slate-600 dark:text-slate-300'}`}>
                                        {s.title}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                ) : students.length === 0 ? (
                    <div className="bg-white dark:bg-[#121820]/90 rounded-3xl border border-slate-100 dark:border-slate-800 p-16 text-center shadow-sm">
                        <p className="text-sm font-bold text-slate-500">لا يوجد طلاب نشطون مسجلون في هذه الشعبة.</p>
                    </div>
                ) : (
                    <>
                        {/* Toolbar: Status Pills & Quick Fill All */}
                        <div className="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl px-4 py-3 shadow-sm">
                            <div className="flex flex-wrap items-center gap-1.5">
                                {[
                                    { key: 'all', label: `الكل (${stats.total})` },
                                    { key: 'complete', label: `مكتمل (${stats.completed})` },
                                    { key: 'incomplete', label: `ناقص الرصد (${stats.incomplete})` },
                                ].map((pill) => (
                                    <button
                                        key={pill.key}
                                        type="button"
                                        onClick={() => setStatusFilter(pill.key)}
                                        className={`px-3 py-1.5 rounded-xl text-xs font-black transition-all ${
                                            statusFilter === pill.key
                                                ? 'bg-emerald-600 text-white shadow-sm'
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-700'
                                        }`}
                                    >
                                        {pill.label}
                                    </button>
                                ))}
                            </div>

                            {canSave && visibleStudents.length > 0 && (
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="text-[11px] font-bold text-slate-500 flex items-center gap-1 ml-1">
                                        <Sparkles size={12} className="text-emerald-600" /> تعبئة الظاهرين:
                                    </span>
                                    {RATING_OPTIONS.map((opt) => (
                                        <button
                                            key={opt.value}
                                            type="button"
                                            onClick={() => fillAll(opt.value)}
                                            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold bg-slate-50 dark:bg-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-500/15 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition-colors"
                                        >
                                            <span className={`w-2 h-2 rounded-full ${opt.dot}`} />
                                            {ratingLabels[opt.value]}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        <form onSubmit={handleSubmit}>
                            <div className="bg-white dark:bg-[#121820]/90 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                                <div className="overflow-x-auto max-h-[68vh]">
                                    <table className="w-full text-right border-collapse text-xs">
                                        <thead className="sticky top-0 z-20">
                                            <tr className="bg-slate-50/95 dark:bg-slate-900/95 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300">
                                                <th className="py-3.5 px-4 font-black sticky right-0 bg-slate-50/95 dark:bg-slate-900/95 z-30 min-w-[230px] shadow-[-6px_0_12px_-8px_rgba(0,0,0,0.08)]">
                                                    الطالب
                                                </th>
                                                {criteria.map((c) => (
                                                    <th key={c.id} className="py-3 px-3 font-black text-center min-w-[245px]">
                                                        <div className="mb-1.5 text-slate-700 dark:text-slate-200">{c.name}</div>
                                                        {canSave && (
                                                            <div className="flex items-center justify-center gap-1">
                                                                {RATING_OPTIONS.map((opt) => (
                                                                    <button
                                                                        key={opt.value}
                                                                        type="button"
                                                                        onClick={() => fillColumn(c.id, opt.value)}
                                                                        title={`تعيين الكل: ${ratingLabels[opt.value]}`}
                                                                        className="px-1.5 py-0.5 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[9px] font-bold text-slate-500 hover:text-emerald-600 hover:border-emerald-400 transition-colors"
                                                                    >
                                                                        {ratingLabels[opt.value]}
                                                                    </button>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {visibleStudents.map((st, idx) => {
                                                const stScores = entries[st.enrollment_id] || {};
                                                const isRowComplete = criteria.length > 0 && criteria.every((c) => Number(stScores[c.id]) >= 1);
                                                return (
                                                    <tr
                                                        key={st.enrollment_id}
                                                        className={`transition-colors ${
                                                            isRowComplete
                                                                ? 'bg-emerald-50/15 dark:bg-emerald-500/[0.03] hover:bg-emerald-50/35 dark:hover:bg-emerald-500/[0.06]'
                                                                : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/40'
                                                        }`}
                                                    >
                                                        <td className="py-3.5 px-4 sticky right-0 bg-white dark:bg-[#121820] z-10 border-l border-slate-100/80 dark:border-slate-800/70 shadow-[-6px_0_12px_-8px_rgba(0,0,0,0.06)]">
                                                            <div className="flex items-center gap-2.5">
                                                                <span className="text-[10px] font-black text-slate-400 w-5 shrink-0">{idx + 1}</span>
                                                                <div className={`w-9 h-9 rounded-full flex items-center justify-center font-black text-xs shrink-0 ring-2 ${
                                                                    isRowComplete
                                                                        ? 'bg-emerald-100 text-emerald-700 ring-emerald-400/50 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                                        : 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700'
                                                                }`}>
                                                                    {st.student_name?.charAt(0)}
                                                                </div>
                                                                <div className="min-w-0">
                                                                    <p className="font-bold text-slate-800 dark:text-white truncate">{st.student_name}</p>
                                                                    <span className={`inline-flex items-center gap-0.5 text-[10px] font-bold ${
                                                                        isRowComplete ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'
                                                                    }`}>
                                                                        {isRowComplete ? (
                                                                            <><CheckCircle2 size={10} /> مكتمل</>
                                                                        ) : (
                                                                            'بانتظار الاستكمال'
                                                                        )}
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        {criteria.map((c) => {
                                                            const currentVal = Number(stScores[c.id] || 0);
                                                            const gbHint = st.gradebook_hints?.[c.id];
                                                            const isGradebookLocked = (st.locked_criteria || []).includes(c.id);
                                                            const isLocked = !canSave || isGradebookLocked;
                                                            return (
                                                                <td key={c.id} className="py-3 px-3">
                                                                    <div className="flex flex-col items-center gap-1.5">
                                                                        <div className={`inline-flex rounded-xl bg-slate-100/90 dark:bg-slate-900 p-1 border border-slate-200/80 dark:border-slate-700/80 gap-1 ${isLocked ? 'opacity-75' : ''}`}>
                                                                            {RATING_OPTIONS.map((opt) => {
                                                                                const active = currentVal === opt.value;
                                                                                return (
                                                                                    <button
                                                                                        key={opt.value}
                                                                                        type="button"
                                                                                        disabled={isLocked}
                                                                                        onClick={() => !isLocked && setScore(st.enrollment_id, c.id, opt.value)}
                                                                                        className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border border-transparent transition-all disabled:cursor-not-allowed ${
                                                                                            active
                                                                                                ? opt.activeClass
                                                                                                : 'text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-slate-800'
                                                                                        }`}
                                                                                    >
                                                                                        {ratingLabels[opt.value]}
                                                                                    </button>
                                                                                );
                                                                            })}
                                                                        </div>
                                                                        <input
                                                                            type="text"
                                                                            disabled={!canSave}
                                                                            value={notesEntries[st.enrollment_id]?.[c.id] ?? ''}
                                                                            onChange={(e) => setNote(st.enrollment_id, c.id, e.target.value)}
                                                                            placeholder="ملاحظة..."
                                                                            maxLength={500}
                                                                            className="w-full max-w-[230px] bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-700/80 rounded-lg px-2.5 py-1 text-[11px] font-semibold text-slate-700 dark:text-slate-200 placeholder:text-slate-400 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/10 disabled:opacity-60 disabled:cursor-not-allowed transition-all"
                                                                        />
                                                                        {gbHint && (
                                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold border border-emerald-200/60 dark:border-emerald-500/20">
                                                                                {isGradebookLocked ? <Lock size={9} /> : <Sparkles size={9} />}
                                                                                {gbHint}
                                                                                {isGradebookLocked && ' (مقفل)'}
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                </td>
                                                            );
                                                        })}
                                                    </tr>
                                                );
                                            })}
                                            {visibleStudents.length === 0 && (
                                                <tr>
                                                    <td colSpan={criteria.length + 1} className="py-16 text-center text-slate-400 font-bold">
                                                        لا يوجد طلاب مطابقون للفرز الحالي
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {/* Glassmorphic Sticky Bottom Save Bar */}
                            <div className="fixed bottom-4 left-4 right-4 lg:right-[296px] z-30">
                                <div className="max-w-[1600px] mx-auto bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl border border-slate-200/90 dark:border-slate-700 rounded-2xl px-5 py-3 shadow-2xl flex flex-wrap items-center justify-between gap-3">
                                    <div className="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <span>
                                            مكتمل الرصد: <span className="font-black text-emerald-600 dark:text-emerald-400">{stats.completed}</span> من <span className="font-black">{stats.total}</span> طالب ({stats.pct}%)
                                        </span>
                                        {isDirty && canSave && (
                                            <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 text-[11px] font-black">
                                                <span className="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse" />
                                                تعديلات غير محفوظة
                                            </span>
                                        )}
                                    </div>

                                    <div className="flex items-center gap-2">
                                        {isDirty && canSave && (
                                            <button
                                                type="button"
                                                onClick={resetChanges}
                                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                                            >
                                                <RotateCcw size={14} />
                                                تراجع عن التعديلات
                                            </button>
                                        )}
                                        <button
                                            type="submit"
                                            disabled={saving || !canSave}
                                            className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white text-xs font-black shadow-md shadow-emerald-500/20 disabled:opacity-50 transition-all active:scale-95"
                                        >
                                            <Save size={15} />
                                            {saving ? 'جاري الحفظ...' : !canSave ? 'الإدخال مغلق' : 'حفظ تقييمات الطلاب'}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </>
                )}
            </div>
        </AdminLayout>
    );
}