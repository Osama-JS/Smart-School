import React, { useState, useEffect, useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import ScopeBadge from '@/Components/ScopeBadge';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight, Users, Save, Sparkles, CheckCircle2, Search,
    AlertTriangle, RotateCcw, Calendar, Clock, X, MessageSquare, BarChart3, Lock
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

function buildInitialTeacherMap(rows) {
    const map = {};
    rows.forEach((r) => {
        map[r.teacher_id] = {
            notes: r.notes || '',
            scores: { ...(r.scores || {}) },
        };
    });
    return map;
}

export default function TeacherEntry({
    criteria = [],
    rows = [],
    supervisors = [],
    hideSupervisorFilter = false,
    periodOptions = [],
    selectedPeriod = {},
    settings = {},
    entryStatus = { allowed: true, reason: null, deadline: null },
    filters = {},
}) {
    const ratingLabels = settings?.rating_labels || { 4: 'ممتاز', 3: 'جيد جداً', 2: 'جيد', 1: 'ضعيف' };
    const canSave = entryStatus?.allowed !== false;
    const requireNoteOnWeak = Boolean(settings?.require_note_on_weak);
    const autoSuggestEnabled = settings?.auto_suggest_teacher_scores !== false;

    const [filterState, setFilterState] = useState({
        supervisor_id: filters.supervisor_id || '',
        period_key: filters.period_key || selectedPeriod.key || '',
    });

    const [quickSearch, setQuickSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('all'); // 'all' | 'complete' | 'incomplete' | 'needs_note'
    const [formMap, setFormMap] = useState(() => buildInitialTeacherMap(rows));
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setFormMap(buildInitialTeacherMap(rows));
    }, [rows]);

    const initialSnapshot = useMemo(() => buildInitialTeacherMap(rows), [rows]);

    const isDirty = useMemo(() => {
        return rows.some((r) => {
            const cur = formMap[r.teacher_id];
            const orig = initialSnapshot[r.teacher_id];
            if (!cur || !orig) return false;
            if ((cur.notes || '') !== (orig.notes || '')) return true;
            return criteria.some((c) => String(cur.scores?.[c.id] ?? '') !== String(orig.scores?.[c.id] ?? ''));
        });
    }, [rows, formMap, initialSnapshot, criteria]);

    const stats = useMemo(() => {
        const total = rows.length;
        let completed = 0;
        let needsNoteCount = 0;
        const dist = { 4: 0, 3: 0, 2: 0, 1: 0 };
        let totalScores = 0;

        rows.forEach((r) => {
            const entry = formMap[r.teacher_id] || { notes: '', scores: {} };
            const scores = entry.scores || {};
            const isRowComplete = criteria.length > 0 && criteria.every((c) => Number(scores[c.id]) >= 1);
            if (isRowComplete) completed++;

            let hasWeak = false;
            criteria.forEach((c) => {
                const v = Number(scores[c.id] || 0);
                if (v >= 1 && v <= 4) {
                    dist[v]++;
                    totalScores++;
                    if (v === 1) hasWeak = true;
                }
            });

            if (requireNoteOnWeak && hasWeak && !String(entry.notes || '').trim()) {
                needsNoteCount++;
            }
        });

        const incomplete = Math.max(0, total - completed);
        const pct = total > 0 ? Math.round((completed / total) * 100) : 0;
        return { total, completed, incomplete, pct, dist, totalScores, needsNoteCount };
    }, [rows, formMap, criteria, requireNoteOnWeak]);

    const visibleRows = useMemo(() => {
        const q = quickSearch.trim().toLowerCase();
        return rows.filter((r) => {
            if (q) {
                const matchesName = (r.teacher_name || '').toLowerCase().includes(q);
                const matchesSup = (r.supervisor_name || '').toLowerCase().includes(q);
                if (!matchesName && !matchesSup) return false;
            }
            const entry = formMap[r.teacher_id] || { notes: '', scores: {} };
            const scores = entry.scores || {};
            const isRowComplete = criteria.length > 0 && criteria.every((c) => Number(scores[c.id]) >= 1);

            if (statusFilter === 'complete' && !isRowComplete) return false;
            if (statusFilter === 'incomplete' && isRowComplete) return false;
            if (statusFilter === 'needs_note') {
                const hasWeak = Object.values(scores).some((v) => Number(v) === 1);
                if (!(requireNoteOnWeak && hasWeak && !String(entry.notes || '').trim())) return false;
            }
            return true;
        });
    }, [rows, quickSearch, statusFilter, formMap, criteria, requireNoteOnWeak]);

    const reloadContext = (patch) => {
        const next = { ...filterState, ...patch };
        setFilterState(next);
        router.get(route('academic.evaluations.teachers.entry'), next, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const setScore = (teacherId, criteriaId, rating) => {
        if (!canSave) return;
        setFormMap((prev) => ({
            ...prev,
            [teacherId]: {
                ...(prev[teacherId] || { notes: '', scores: {} }),
                scores: {
                    ...(prev[teacherId]?.scores || {}),
                    [criteriaId]: rating,
                },
            },
        }));
    };

    const fillColumn = (criteriaId, rating) => {
        if (!canSave) return;
        setFormMap((prev) => {
            const next = { ...prev };
            visibleRows.forEach((r) => {
                next[r.teacher_id] = {
                    ...(next[r.teacher_id] || { notes: '', scores: {} }),
                    scores: {
                        ...(next[r.teacher_id]?.scores || {}),
                        [criteriaId]: rating,
                    },
                };
            });
            return next;
        });
    };

    const fillAll = (rating) => {
        if (!canSave) return;
        setFormMap((prev) => {
            const next = { ...prev };
            visibleRows.forEach((r) => {
                const updatedScores = { ...(next[r.teacher_id]?.scores || {}) };
                criteria.forEach((c) => {
                    updatedScores[c.id] = rating;
                });
                next[r.teacher_id] = {
                    ...(next[r.teacher_id] || { notes: '', scores: {} }),
                    scores: updatedScores,
                };
            });
            return next;
        });
    };

    const setNotes = (teacherId, notes) => {
        if (!canSave) return;
        setFormMap((prev) => ({
            ...prev,
            [teacherId]: {
                ...(prev[teacherId] || { notes: '', scores: {} }),
                notes,
            },
        }));
    };

    const resetChanges = () => {
        setFormMap(buildInitialTeacherMap(rows));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!canSave) return;

        if (requireNoteOnWeak) {
            const missingNoteTeacher = rows.find((r) => {
                const entry = formMap[r.teacher_id];
                const scores = Object.values(entry?.scores || {}).map((v) => Number(v));
                return scores.includes(1) && !String(entry?.notes || '').trim();
            });
            if (missingNoteTeacher) {
                Swal.fire({
                    icon: 'warning',
                    title: 'ملاحظة مطلوبة',
                    text: `يجب كتابة ملاحظة توضيحية للمعلم "${missingNoteTeacher.teacher_name}" لوجود تقييم (${ratingLabels[1] || 'ضعيف'}).`,
                });
                return;
            }
        }

        setSaving(true);

        const evaluations = Object.entries(formMap).map(([teacherId, data]) => ({
            teacher_id: Number(teacherId),
            notes: data.notes || '',
            scores: data.scores || {},
        }));

        router.post(
            route('academic.evaluations.teachers.store'),
            {
                period_key: filterState.period_key,
                evaluations,
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'تم الحفظ',
                        text: 'تم حفظ تقييمات المعلمين بنجاح.',
                        timer: 1800,
                        showConfirmButton: false,
                    });
                },
                onError: (errors) => {
                    const msg = Object.values(errors || {})[0] || 'تعذر حفظ التقييمات، تحقق من الصلاحيات والملاحظات المطلوبة.';
                    Swal.fire({ icon: 'error', title: 'تنبيه', text: msg });
                },
            }
        );
    };

    return (
        <AdminLayout activeMenu="التقييم">
            <Head title="إدخال تقييم المعلمين" />

            <div className="max-w-[1600px] mx-auto space-y-5 pb-28">
                {/* Hero Header */}
                <div className="relative overflow-hidden bg-gradient-to-br from-primary-50/85 via-white to-indigo-50/40 dark:from-primary-500/10 dark:via-[#121820]/95 dark:to-[#121820]/95 border border-primary-100 dark:border-primary-500/15 rounded-3xl p-6 md:p-7 shadow-sm dark:shadow-none bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:20px_20px]">
                    <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-indigo-500 to-emerald-500" />

                    <div className="relative z-10 space-y-5">
                        <div className="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                            <div className="space-y-2.5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={route('academic.evaluations.index', { tab: 'teacher_evals' })}
                                        className="inline-flex items-center gap-1.5 text-xs font-bold text-primary-600 dark:text-primary-400 hover:text-primary-700 bg-white dark:bg-slate-800 px-3.5 py-1.5 rounded-xl border border-primary-100 dark:border-slate-700 shadow-sm transition-colors"
                                    >
                                        <ArrowRight size={14} /> عودة إلى التقييمات
                                    </Link>
                                    {selectedPeriod?.label && (
                                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/90 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                            <Calendar size={12} className="text-primary-500" />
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
                                    <ScopeBadge showBranchWide={true} />
                                </div>

                                <h1 className="text-2xl md:text-3xl font-black text-slate-800 dark:text-white flex items-center gap-3 pt-1">
                                    <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-primary-500 to-indigo-600 text-white shadow-md shadow-primary-500/20 flex items-center justify-center shrink-0">
                                        <Users size={22} />
                                    </div>
                                    إدخال تقييم المعلمين
                                </h1>

                                {autoSuggestEnabled ? (
                                    <p className="text-xs font-semibold text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                                        <Sparkles size={14} className="text-amber-500 shrink-0" />
                                        القيم المعبأة مسبقاً مقترحة تلقائياً من الحضور والزيارات الصفية ودفاتر المتابعة، ويمكنك تعديل أي منها بحرية قبل الحفظ.
                                    </p>
                                ) : (
                                    <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                        اختر الفترة والمشرف لرصد وتحديث تقييمات المعلمين وفق المعايير المعتمدة.
                                    </p>
                                )}
                            </div>
                        </div>

                        {/* Filters */}
                        <div className={`grid grid-cols-1 ${hideSupervisorFilter ? 'sm:grid-cols-2' : 'sm:grid-cols-3'} gap-3 pt-4 border-t border-slate-200/70 dark:border-slate-800`}>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الفترة</label>
                                <select
                                    value={filterState.period_key}
                                    onChange={(e) => reloadContext({ period_key: e.target.value })}
                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-primary-500"
                                >
                                    {periodOptions.map((opt) => (
                                        <option key={opt.key} value={opt.key}>{opt.label}</option>
                                    ))}
                                </select>
                            </div>

                            {!hideSupervisorFilter && (
                                <div>
                                    <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المشرف</label>
                                    <select
                                        value={filterState.supervisor_id}
                                        onChange={(e) => reloadContext({ supervisor_id: e.target.value })}
                                        className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-primary-500"
                                    >
                                        <option value="">جميع المشرفين</option>
                                        {supervisors.map((s) => (
                                            <option key={s.id} value={s.id}>{s.name}</option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">بحث سريع</label>
                                <div className="relative">
                                    <Search size={14} className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        type="text"
                                        value={quickSearch}
                                        onChange={(e) => setQuickSearch(e.target.value)}
                                        placeholder="ابحث باسم المعلم أو المشرف..."
                                        className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 pr-9 pl-8 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-primary-500"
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
                        <span>{entryStatus?.reason || 'إدخال تقييمات المعلمين مغلق حالياً حسب إعدادات التقييم.'}</span>
                    </div>
                )}

                {/* Live KPI Strip */}
                {rows.length > 0 && (
                    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
                        {/* Completion Progress */}
                        <div className="bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl p-4 shadow-sm">
                            <div className="flex items-center justify-between text-xs font-bold mb-2">
                                <span className="text-slate-500 dark:text-slate-400">نسبة إنجاز الرصد</span>
                                <span className="font-black text-primary-600 dark:text-primary-400">{stats.pct}%</span>
                            </div>
                            <div className="flex items-baseline gap-1.5 mb-2.5">
                                <span className="text-xl font-black text-slate-800 dark:text-white">{stats.completed}</span>
                                <span className="text-xs font-bold text-slate-400">/ {stats.total} معلم مكتمل</span>
                            </div>
                            <div className="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                <div
                                    className="h-full rounded-full bg-gradient-to-r from-primary-500 to-emerald-500 transition-all duration-500"
                                    style={{ width: `${stats.pct}%` }}
                                />
                            </div>
                        </div>

                        {/* Live Score Distribution */}
                        <div className="bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl p-4 shadow-sm">
                            <div className="flex items-center justify-between text-xs font-bold mb-2">
                                <span className="text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                                    <BarChart3 size={13} className="text-primary-500" /> توزيع التقييمات المباشر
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

                        {/* Remaining Teachers */}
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
                            <div className="text-xl font-black text-slate-800 dark:text-white">{stats.incomplete} معلم</div>
                            <p className="text-[11px] font-medium text-slate-400 mt-1">
                                {stats.incomplete === 0 ? 'جميع المعلمين مكتملو الرصد' : 'اضغط لعرض المعلمين غير المكتملين فقط'}
                            </p>
                        </button>

                        {/* Deadline & Rules Card */}
                        <div className="bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl p-4 shadow-sm flex flex-col justify-between">
                            <div className="flex items-center justify-between text-xs font-bold">
                                <span className="text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                                    <Clock size={13} className="text-indigo-500" /> مهلة وضوابط الفترة
                                </span>
                                {requireNoteOnWeak && (
                                    <span className="px-2 py-0.5 rounded-full bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-300 text-[10px] font-black">
                                        ملاحظة إلزامية للضعيف
                                    </span>
                                )}
                            </div>
                            <div className="mt-2">
                                <div className="text-sm font-black text-slate-800 dark:text-white">
                                    {entryStatus?.deadline ? `الموعد النهائي: ${entryStatus.deadline}` : 'فترة مفتوحة'}
                                </div>
                                <p className="text-[11px] font-medium text-slate-400 mt-0.5">
                                    {settings?.allow_late_entry === false ? 'ممنوع التعديل بعد انتهاء المهلة' : 'الإدخال المتأخر مسموح حسب الإعدادات'}
                                </p>
                            </div>
                        </div>
                    </div>
                )}

                {/* Toolbar: Status Pills & Quick Fill All */}
                {rows.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-[#121820]/90 border border-slate-100 dark:border-slate-800 rounded-2xl px-4 py-3 shadow-sm">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {[
                                { key: 'all', label: `الكل (${stats.total})` },
                                { key: 'complete', label: `مكتمل (${stats.completed})` },
                                { key: 'incomplete', label: `ناقص الرصد (${stats.incomplete})` },
                                ...(requireNoteOnWeak && stats.needsNoteCount > 0
                                    ? [{ key: 'needs_note', label: `يحتاج ملاحظة (${stats.needsNoteCount})` }]
                                    : []),
                            ].map((pill) => (
                                <button
                                    key={pill.key}
                                    type="button"
                                    onClick={() => setStatusFilter(pill.key)}
                                    className={`px-3 py-1.5 rounded-xl text-xs font-black transition-all ${
                                        statusFilter === pill.key
                                            ? pill.key === 'needs_note'
                                                ? 'bg-rose-600 text-white shadow-sm'
                                                : 'bg-primary-600 text-white shadow-sm'
                                            : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-700'
                                    }`}
                                >
                                    {pill.label}
                                </button>
                            ))}
                        </div>

                        {canSave && visibleRows.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-[11px] font-bold text-slate-500 flex items-center gap-1 ml-1">
                                    <Sparkles size={12} className="text-primary-500" /> تعبئة الظاهرين:
                                </span>
                                {RATING_OPTIONS.map((opt) => (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        onClick={() => fillAll(opt.value)}
                                        className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold bg-slate-50 dark:bg-slate-800 hover:bg-primary-50 dark:hover:bg-primary-500/15 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition-colors"
                                    >
                                        <span className={`w-2 h-2 rounded-full ${opt.dot}`} />
                                        {ratingLabels[opt.value]}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* Entry Table */}
                <form onSubmit={handleSubmit}>
                    <div className="bg-white dark:bg-[#121820]/90 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="overflow-x-auto max-h-[68vh]">
                            <table className="w-full text-right border-collapse text-xs">
                                <thead className="sticky top-0 z-20">
                                    <tr className="bg-slate-50/95 dark:bg-slate-900/95 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300">
                                        <th className="py-3.5 px-4 font-black sticky right-0 bg-slate-50/95 dark:bg-slate-900/95 z-30 min-w-[235px] shadow-[-6px_0_12px_-8px_rgba(0,0,0,0.08)]">
                                            المعلم
                                        </th>
                                        <th className="py-3.5 px-3 font-black min-w-[140px]">المشرف</th>
                                        {criteria.map((c) => (
                                            <th key={c.id} className="py-3 px-3 font-black text-center min-w-[245px]">
                                                <div className="mb-1.5 text-slate-700 dark:text-slate-200">{c.name}</div>
                                                {visibleRows.length > 0 && canSave && (
                                                    <div className="flex items-center justify-center gap-1">
                                                        {RATING_OPTIONS.map((opt) => (
                                                            <button
                                                                key={opt.value}
                                                                type="button"
                                                                onClick={() => fillColumn(c.id, opt.value)}
                                                                title={`تعيين الكل: ${ratingLabels[opt.value]}`}
                                                                className="px-1.5 py-0.5 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[9px] font-bold text-slate-500 hover:text-primary-600 hover:border-primary-400 transition-colors"
                                                            >
                                                                {ratingLabels[opt.value]}
                                                            </button>
                                                        ))}
                                                    </div>
                                                )}
                                            </th>
                                        ))}
                                        <th className="py-3.5 px-3 font-black min-w-[200px]">ملاحظات</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {visibleRows.map((row, idx) => {
                                        const entry = formMap[row.teacher_id] || { notes: '', scores: {} };
                                        const rowScores = entry.scores || {};
                                        const isRowComplete = criteria.length > 0 && criteria.every((c) => Number(rowScores[c.id]) >= 1);
                                        const hasSuggestions = Object.keys(row.suggested_details || {}).length > 0;
                                        const scoresArr = Object.values(rowScores).map((v) => Number(v));
                                        const needsNote = requireNoteOnWeak && scoresArr.includes(1) && !String(entry.notes || '').trim();

                                        return (
                                            <tr
                                                key={row.teacher_id}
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
                                                                : 'bg-primary-100 text-primary-700 ring-slate-200 dark:bg-primary-500/15 dark:text-primary-300 dark:ring-slate-700'
                                                        }`}>
                                                            {row.teacher_name?.charAt(0)}
                                                        </div>
                                                        <div className="min-w-0">
                                                            <p className="font-bold text-slate-800 dark:text-white truncate">{row.teacher_name}</p>
                                                            <div className="flex flex-wrap items-center gap-1.5 mt-0.5">
                                                                {row.is_saved ? (
                                                                    <span className="inline-flex items-center gap-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400">
                                                                        <CheckCircle2 size={10} /> محفوظ
                                                                    </span>
                                                                ) : hasSuggestions ? (
                                                                    <span className="inline-flex items-center gap-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400">
                                                                        <Sparkles size={10} /> مقترح تلقائياً
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-[10px] font-bold text-slate-400">جديد</span>
                                                                )}
                                                                {!isRowComplete && (
                                                                    <span className="px-1.5 py-0.2 rounded bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-300 text-[9px] font-black">
                                                                        ناقص
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="py-3.5 px-3 font-semibold text-slate-600 dark:text-slate-300">
                                                    <span className="inline-block px-2.5 py-1 rounded-lg bg-slate-100/80 dark:bg-slate-800 text-[11px] font-bold">
                                                        {row.supervisor_name}
                                                    </span>
                                                </td>
                                                {criteria.map((c) => {
                                                    const currentVal = Number(rowScores[c.id] || 0);
                                                    const hint = row.suggested_details?.[c.id];
                                                    return (
                                                        <td key={c.id} className="py-3 px-3">
                                                            <div className="flex flex-col items-center gap-1.5">
                                                                <div className="inline-flex rounded-xl bg-slate-100/90 dark:bg-slate-900 p-1 border border-slate-200/80 dark:border-slate-700/80 gap-1">
                                                                    {RATING_OPTIONS.map((opt) => {
                                                                        const active = currentVal === opt.value;
                                                                        return (
                                                                            <button
                                                                                key={opt.value}
                                                                                type="button"
                                                                                disabled={!canSave}
                                                                                onClick={() => canSave && setScore(row.teacher_id, c.id, opt.value)}
                                                                                className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border border-transparent transition-all disabled:opacity-70 disabled:cursor-not-allowed ${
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
                                                                {hint && (
                                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 text-[10px] font-bold border border-amber-200/60 dark:border-amber-500/20">
                                                                        <Sparkles size={9} /> {hint}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </td>
                                                    );
                                                })}
                                                <td className="py-3 px-3">
                                                    <div className="relative">
                                                        <MessageSquare
                                                            size={13}
                                                            className={`absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none ${
                                                                needsNote ? 'text-rose-500' : 'text-slate-400'
                                                            }`}
                                                        />
                                                        <input
                                                            type="text"
                                                            disabled={!canSave}
                                                            value={entry.notes || ''}
                                                            onChange={(e) => setNotes(row.teacher_id, e.target.value)}
                                                            placeholder={needsNote ? `ملاحظة مطلوبة (${ratingLabels[1] || 'ضعيف'})...` : 'أضف ملاحظة...'}
                                                            className={`w-full bg-slate-50 dark:bg-slate-900 border rounded-xl py-2 pr-8 pl-3 text-xs font-medium dark:text-white outline-none disabled:opacity-60 transition-colors ${
                                                                needsNote
                                                                    ? 'border-rose-400 focus:border-rose-500 ring-2 ring-rose-300/40 dark:ring-rose-500/25 placeholder:text-rose-400'
                                                                    : 'border-slate-200 dark:border-slate-700 focus:border-primary-500'
                                                            }`}
                                                        />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {visibleRows.length === 0 && (
                                        <tr>
                                            <td colSpan={criteria.length + 3} className="py-16 text-center text-slate-400 font-bold">
                                                لا يوجد معلمون مطابقون للفرز الحالي
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* Glassmorphic Sticky Bottom Action Bar */}
                    {rows.length > 0 && (
                        <div className="fixed bottom-4 left-4 right-4 lg:right-[296px] z-30">
                            <div className="max-w-[1600px] mx-auto bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl border border-slate-200/90 dark:border-slate-700 rounded-2xl px-5 py-3 shadow-2xl flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <span>
                                        مكتمل الرصد: <span className="font-black text-primary-600 dark:text-primary-400">{stats.completed}</span> من <span className="font-black">{stats.total}</span> معلم ({stats.pct}%)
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
                                        className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-gradient-to-r from-primary-600 to-indigo-600 hover:from-primary-700 hover:to-indigo-700 text-white text-xs font-black shadow-md shadow-primary-500/20 disabled:opacity-50 transition-all active:scale-95"
                                    >
                                        <Save size={15} />
                                        {saving ? 'جاري الحفظ...' : !canSave ? 'الإدخال مغلق' : 'حفظ تقييمات المعلمين'}
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}
                </form>
            </div>
        </AdminLayout>
    );
}