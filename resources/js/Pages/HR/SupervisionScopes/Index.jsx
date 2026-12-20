import React, { useState, useMemo, useEffect } from 'react';
import { Head, router, Link, usePage } from '@inertiajs/react';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    ShieldCheck, Layers, BookOpen, Users, CheckCircle2, AlertTriangle,
    Search, Save, UserCheck, UserPlus, X, Sparkles, GraduationCap,
    Check, Star, Eye, ChevronDown, ChevronUp, Wand2, Sliders, Lock, Globe, Loader2,
} from 'lucide-react';

// ── Hierarchical Section -> Grade -> Division Picker ─────────────────────────
function HierarchicalStructurePicker({
    sections = [],
    selectedSectionIds = [],
    selectedGradeIds = [],
    selectedDivisionIds = [],
    allowGrades = true,
    allowDivisions = true,
    onChangeSections,
    onChangeGrades,
    onChangeDivisions,
    accentClass = 'bg-primary-600 text-white border-primary-600 shadow-sm',
}) {
    const [expandedSections, setExpandedSections] = useState({});

    const toggleExpand = (secId) => {
        setExpandedSections(prev => ({ ...prev, [secId]: !prev[secId] }));
    };

    const toggleSection = (secId) => {
        const next = selectedSectionIds.includes(secId)
            ? selectedSectionIds.filter(id => id !== secId)
            : [...selectedSectionIds, secId];
        onChangeSections?.(next);
    };

    const toggleGrade = (gradeId) => {
        const next = selectedGradeIds.includes(gradeId)
            ? selectedGradeIds.filter(id => id !== gradeId)
            : [...selectedGradeIds, gradeId];
        onChangeGrades?.(next);
    };

    const toggleDivision = (divId) => {
        const next = selectedDivisionIds.includes(divId)
            ? selectedDivisionIds.filter(id => id !== divId)
            : [...selectedDivisionIds, divId];
        onChangeDivisions?.(next);
    };

    if (sections.length === 0) {
        return <p className="text-xs text-slate-400 font-semibold">لا توجد مراحل دراسية مسجلة في هذا الفرع.</p>;
    }

    return (
        <div className="space-y-2">
            {sections.map(sec => {
                const secActive = selectedSectionIds.includes(sec.id);
                const grades = sec.grades || [];
                const isExpanded = !!expandedSections[sec.id];
                const hasChildSelected = grades.some(
                    g => selectedGradeIds.includes(g.id)
                        || (g.divisions || []).some(d => selectedDivisionIds.includes(d.id))
                );

                return (
                    <div
                        key={sec.id}
                        className={`rounded-2xl border transition-all ${
                            secActive
                                ? 'border-primary-300 bg-primary-50/40 dark:border-primary-500/40 dark:bg-primary-500/5'
                                : hasChildSelected
                                    ? 'border-indigo-300 bg-indigo-50/30 dark:border-indigo-500/40 dark:bg-indigo-500/5'
                                    : 'border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/40'
                        }`}
                    >
                        <div className="flex items-center justify-between gap-2 p-2.5">
                            <button
                                type="button"
                                onClick={() => toggleSection(sec.id)}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-black border transition-all ${
                                    secActive
                                        ? accentClass
                                        : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:border-primary-400'
                                }`}
                            >
                                {secActive ? <Check size={13} /> : <Layers size={13} className="text-slate-400" />}
                                <span>{sec.name}</span>
                                <span className={`text-[10px] font-mono px-1.5 rounded-md ${
                                    secActive ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'
                                }`}>
                                    {sec.grades_count ?? grades.length} صف
                                </span>
                            </button>

                            {allowGrades && grades.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => toggleExpand(sec.id)}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[11px] font-bold text-slate-500 hover:bg-white dark:hover:bg-slate-800"
                                >
                                    <span>{isExpanded ? 'إخفاء الصفوف' : 'تخصيص صفوف/شعب'}</span>
                                    {isExpanded ? <ChevronUp size={13} /> : <ChevronDown size={13} />}
                                </button>
                            )}
                        </div>

                        {allowGrades && isExpanded && grades.length > 0 && (
                            <div className="px-3 pb-3 pt-1 border-t border-slate-200/60 dark:border-slate-700/60 space-y-2">
                                {secActive && (
                                    <p className="text-[11px] font-bold text-primary-700 dark:text-primary-300">
                                        تم تحديد المرحلة بالكامل (تشمل كل صفوفها). ألغِ تحديد المرحلة بالأعلى لتقييد صفوف محددة فقط.
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-1.5">
                                    {grades.map(g => {
                                        const gActive = selectedGradeIds.includes(g.id);
                                        return (
                                            <div key={g.id} className="flex flex-wrap items-center gap-1 bg-white dark:bg-slate-900 rounded-xl p-1 border border-slate-200 dark:border-slate-700">
                                                <button
                                                    type="button"
                                                    disabled={secActive}
                                                    onClick={() => toggleGrade(g.id)}
                                                    className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all ${
                                                        gActive
                                                            ? 'bg-indigo-600 text-white'
                                                            : 'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                                    } ${secActive ? 'opacity-50 cursor-not-allowed' : ''}`}
                                                >
                                                    {gActive && <Check size={11} />}
                                                    <span>{g.name}</span>
                                                </button>
                                                {allowDivisions && !secActive && !gActive && (g.divisions || []).map(d => {
                                                    const dActive = selectedDivisionIds.includes(d.id);
                                                    return (
                                                        <button
                                                            key={d.id}
                                                            type="button"
                                                            onClick={() => toggleDivision(d.id)}
                                                            className={`px-2 py-0.5 rounded-md text-[10px] font-bold border transition-all ${
                                                                dActive
                                                                    ? 'bg-teal-600 text-white border-teal-600'
                                                                    : 'bg-slate-50 dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-700 hover:border-teal-400'
                                                            }`}
                                                            title={`تحديد شعبة ${d.name} فقط`}
                                                        >
                                                            شعبة {d.name}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

// ── Scope Inspector Drawer ───────────────────────────────────────────────────
function ScopeInspectorDrawer({ userId, onClose }) {
    const [loading, setLoading] = useState(false);
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        if (!userId) return;
        setLoading(true);
        setError(null);
        setData(null);

        axios.get(route('hr.supervision-scopes.user.inspect', userId))
            .then(res => setData(res.data?.data || null))
            .catch(() => setError('تعذر جلب معاينة النطاق الفعلي حالياً.'))
            .finally(() => setLoading(false));
    }, [userId]);

    if (!userId) return null;

    return (
        <div className="fixed inset-0 z-50 flex justify-end" dir="rtl">
            <div className="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" onClick={onClose} />
            <div className="relative bg-white dark:bg-slate-900 w-full max-w-lg h-full shadow-2xl border-r border-slate-200 dark:border-slate-800 flex flex-col z-10 overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-950/40">
                    <div className="flex items-center gap-2.5">
                        <div className="w-9 h-9 rounded-xl bg-primary-100 dark:bg-primary-500/20 text-primary-700 dark:text-primary-300 flex items-center justify-center">
                            <Eye size={18} />
                        </div>
                        <div>
                            <h3 className="text-sm font-black text-slate-900 dark:text-white">
                                معاينة النطاق الفعلي وفحص الصلاحيات
                            </h3>
                            {data?.user && (
                                <p className="text-xs font-semibold text-slate-500">{data.user.name} — {data.user.role_name}</p>
                            )}
                        </div>
                    </div>
                    <button type="button" onClick={onClose} className="p-2 rounded-xl text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">
                        <X size={18} />
                    </button>
                </div>

                <div className="flex-1 overflow-y-auto p-6 space-y-5">
                    {loading && (
                        <div className="py-16 text-center text-slate-400 flex flex-col items-center gap-2">
                            <Loader2 size={28} className="animate-spin text-primary-500" />
                            <span className="text-xs font-bold">جاري محاكاة النطاق الفعلي...</span>
                        </div>
                    )}

                    {error && (
                        <div className="p-4 rounded-2xl bg-rose-50 text-rose-700 text-xs font-bold border border-rose-200">{error}</div>
                    )}

                    {data && (
                        <>
                            <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700 space-y-2">
                                <div className="text-xs font-black text-slate-800 dark:text-white">{data.summary?.label}</div>
                                <div className="flex flex-wrap gap-2 text-[11px] font-bold">
                                    <span className="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                        {data.sections?.length || 0} مرحلة
                                    </span>
                                    <span className="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                        {data.grades?.length || 0} صف
                                    </span>
                                    <span className="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                        {data.divisions?.length || 0} شعبة
                                    </span>
                                    <span className="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                        {data.subjects?.length || 0} مادة
                                    </span>
                                    <span className="px-2.5 py-1 rounded-lg bg-primary-50 text-primary-700 border border-primary-200">
                                        {data.teachers?.length || 0} معلم
                                    </span>
                                    <span className="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        {data.students_count ?? 0} طالب نشط
                                    </span>
                                </div>
                                {data.direct_manager && (
                                    <div className="pt-2 border-t border-slate-200/70 dark:border-slate-700 flex items-center gap-2 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                        <span>المدير المباشر:</span>
                                        <span className="px-2.5 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                                            {data.direct_manager.name}{data.direct_manager.role_name ? ` (${data.direct_manager.role_name})` : ''}
                                        </span>
                                    </div>
                                )}
                            </div>

                            {data.managed_admin_supervisors?.length > 0 && (
                                <div className="p-4 rounded-2xl bg-emerald-50/70 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 space-y-2">
                                    <h4 className="text-xs font-black text-emerald-800 dark:text-emerald-300">
                                        المشرفون الإداريون التابعون له ({data.managed_admin_supervisors.length}):
                                    </h4>
                                    <div className="flex flex-wrap gap-1.5">
                                        {data.managed_admin_supervisors.map(s => (
                                            <span key={s.id} className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold bg-emerald-600 text-white shadow-sm">
                                                <span>{s.name}</span>
                                                <span className="px-1.5 py-0.2 rounded-md bg-white/20 font-mono text-[10px]">
                                                    {s.teachers_count ?? 0} معلم
                                                </span>
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {data.permission_warnings?.length > 0 && (
                                <div className="p-4 rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 space-y-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-1.5 text-amber-800 dark:text-amber-300 text-xs font-black">
                                            <AlertTriangle size={15} />
                                            <span>تحذير: صلاحيات عرض ناقصة في دور المستخدم</span>
                                        </div>
                                        <Link href={route('admin.permissions')} className="text-[11px] font-black text-amber-700 underline">
                                            إصلاح الصلاحيات
                                        </Link>
                                    </div>
                                    <ul className="space-y-1 text-[11px] font-bold text-amber-900/90 dark:text-amber-200">
                                        {data.permission_warnings.map((w, i) => (
                                            <li key={i}>• <strong>{w.permission}</strong> — {w.description}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            <div>
                                <h4 className="text-xs font-black text-slate-700 dark:text-slate-300 mb-2">
                                    المعلمون الذين يراهم هذا الحساب ({data.teachers?.length || 0}):
                                </h4>
                                <div className="max-h-60 overflow-y-auto space-y-1.5">
                                    {(data.teachers || []).map(t => (
                                        <div key={t.id} className="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800 text-xs">
                                            <span className="font-bold text-slate-800 dark:text-white">{t.name}</span>
                                            <div className="flex flex-wrap gap-1">
                                                {(t.sources || []).map((src, i) => (
                                                    <span key={i} className="px-2 py-0.5 rounded-md text-[10px] font-bold bg-primary-50 text-primary-700 border border-primary-200">
                                                        {src}
                                                    </span>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                    {(!data.teachers || data.teachers.length === 0) && (
                                        <p className="text-xs text-slate-400 font-bold py-4 text-center">لا يظهر له أي معلم حالياً ضمن هذا النطاق.</p>
                                    )}
                                </div>
                            </div>

                            {data.direct_subjects?.length > 0 && (
                                <div className="p-4 rounded-2xl bg-indigo-50/70 dark:bg-indigo-500/10 border border-indigo-200 dark:border-indigo-500/30 space-y-2.5">
                                    <div className="flex items-center justify-between gap-2 flex-wrap">
                                        <h4 className="text-xs font-black text-indigo-800 dark:text-indigo-300">
                                            المواد التخصصية المباشرة (بصفته موجهاً) — ({data.direct_subjects.length}):
                                        </h4>
                                        <span className="px-2 py-0.5 rounded-lg text-[10px] font-black bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                                            {data.direct_teacher_ids?.length || 0} معلم مباشر
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {data.direct_subjects.map(s => (
                                            <span key={s.id} className="px-2.5 py-1 rounded-xl text-[11px] font-bold bg-indigo-600 text-white shadow-sm">
                                                {s.name}
                                            </span>
                                        ))}
                                    </div>
                                    {(data.direct_sections?.length > 0 || data.direct_grades?.length > 0 || data.direct_divisions?.length > 0) && (
                                        <div className="pt-2 border-t border-indigo-200/70 dark:border-indigo-500/20 space-y-1.5">
                                            <div className="text-[11px] font-black text-indigo-800/90 dark:text-indigo-300">
                                                مقيّد في التوجيه المباشر بالصفوف/المراحل التالية:
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                {(data.direct_sections || []).map(sec => (
                                                    <span key={`ds-${sec.id}`} className="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border border-indigo-200 dark:border-indigo-500/30">
                                                        مرحلة: {sec.name}
                                                    </span>
                                                ))}
                                                {(data.direct_grades || []).map(g => (
                                                    <span key={`dg-${g.id}`} className="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border border-indigo-200 dark:border-indigo-500/30">
                                                        صف: {g.name}
                                                    </span>
                                                ))}
                                                {(data.direct_divisions || []).map(d => (
                                                    <span key={`dd-${d.id}`} className="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border border-indigo-200 dark:border-indigo-500/30">
                                                        شعبة: {d.grade_name ? `${d.grade_name} — ` : ''}{d.name}
                                                    </span>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                    <p className="text-[11px] font-semibold text-indigo-700/90 dark:text-indigo-200">
                                        هذه المواد تُحتسب كمغطاة بموجه مباشر دون تقييد اطلاعه الشامل على بقية مواد ومعلمي الفرع.
                                    </p>
                                </div>
                            )}

                            {data.subjects?.length > 0 && (
                                <div>
                                    <h4 className="text-xs font-black text-slate-700 dark:text-slate-300 mb-2">المواد ({data.subjects.length}):</h4>
                                    <div className="flex flex-wrap gap-1.5">
                                        {data.subjects.map(s => (
                                            <span key={s.id} className="px-2.5 py-1 rounded-xl text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300">
                                                {s.name}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {data.divisions?.length > 0 && (
                                <div>
                                    <h4 className="text-xs font-black text-slate-700 dark:text-slate-300 mb-2">الشعب المرئية ({data.divisions.length}):</h4>
                                    <div className="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto">
                                        {data.divisions.map(d => (
                                            <span key={d.id} className="px-2 py-0.5 rounded-lg text-[11px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                {d.grade_name} — {d.name}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}

// ── Auto-Assign Wizard Modal ─────────────────────────────────────────────────
function AutoAssignModal({ isOpen, onClose, branchId, semesterId }) {
    const [loading, setLoading] = useState(false);
    const [applying, setApplying] = useState(false);
    const [makePrimary, setMakePrimary] = useState(false);
    const [plan, setPlan] = useState(null);

    useEffect(() => {
        if (!isOpen) return;
        setLoading(true);
        setPlan(null);
        axios.post(route('hr.supervision-scopes.auto-assign.preview'), {
            branch_id: branchId || undefined,
            semester_id: semesterId || undefined,
        })
            .then(res => setPlan(res.data?.data || { assignments: [], skipped: [] }))
            .finally(() => setLoading(false));
    }, [isOpen, branchId, semesterId]);

    if (!isOpen) return null;

    const handleApply = () => {
        router.post(
            route('hr.supervision-scopes.auto-assign.apply'),
            {
                branch_id: branchId || undefined,
                semester_id: semesterId || undefined,
                make_primary: makePrimary,
            },
            {
                preserveScroll: true,
                onStart: () => setApplying(true),
                onSuccess: () => onClose(),
                onFinish: () => setApplying(false),
            }
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4" dir="rtl">
            <div className="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onClick={() => !applying && onClose()} />
            <div className="relative bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 w-full max-w-2xl z-10 overflow-hidden flex flex-col max-h-[88vh]">
                <div className="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <div className="flex items-center gap-2">
                        <Wand2 size={18} className="text-primary-600" />
                        <h3 className="text-base font-black text-slate-900 dark:text-white">التوزيع الذكي التلقائي للمعلمين</h3>
                    </div>
                    <button type="button" onClick={onClose} className="p-2 rounded-xl text-slate-400 hover:bg-slate-100"><X size={18} /></button>
                </div>

                <div className="flex-1 overflow-y-auto p-6 space-y-4">
                    {loading && (
                        <div className="py-12 text-center flex flex-col items-center gap-2 text-slate-400">
                            <Loader2 size={26} className="animate-spin text-primary-500" />
                            <span className="text-xs font-bold">جاري تحليل جدول الحصص واقتراح الإسنادات...</span>
                        </div>
                    )}

                    {plan && (
                        <>
                            <p className="text-xs font-semibold text-slate-600 dark:text-slate-400">
                                يربط هذا المعالج المعلمين غير المغطّين تلقائياً بالمشرف الإداري المرتبط بالمرحلة التي يتركز فيها أكبر عدد حصص لكل معلم دون مسح الموجهين الأكاديميين.
                            </p>

                            {plan.assignments?.length > 0 ? (
                                <div className="space-y-2">
                                    <h4 className="text-xs font-black text-emerald-700 dark:text-emerald-300">
                                        إسنادات مقترحة ({plan.assignments.length}):
                                    </h4>
                                    <div className="border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
                                        <table className="w-full text-right text-xs">
                                            <thead className="bg-slate-50 dark:bg-slate-950/50 text-slate-500 font-black">
                                                <tr>
                                                    <th className="p-2.5">المعلم</th>
                                                    <th className="p-2.5">المرحلة الغالبة</th>
                                                    <th className="p-2.5">المشرف المقترح</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {plan.assignments.map(a => (
                                                    <tr key={a.teacher_user_id}>
                                                        <td className="p-2.5 font-bold">{a.teacher_name}</td>
                                                        <td className="p-2.5 text-slate-600 dark:text-slate-300">{a.section_name} ({a.periods_count} حصة)</td>
                                                        <td className="p-2.5 font-black text-primary-700 dark:text-primary-300">{a.supervisor_name}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    <label className="inline-flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-300 cursor-pointer pt-2">
                                        <input
                                            type="checkbox"
                                            checked={makePrimary}
                                            onChange={e => setMakePrimary(e.target.checked)}
                                            className="rounded text-primary-600"
                                        />
                                        تعيين المشرف المقترح كمدير مباشر أساسي للإجازات
                                    </label>
                                </div>
                            ) : (
                                <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800 text-xs font-bold text-slate-600 text-center">
                                    لا توجد إسنادات تلقائية مقترحة حالياً. تأكد من ربط المشرفين الإداريين بالمراحل أولاً.
                                </div>
                            )}

                            {plan.skipped?.length > 0 && (
                                <div className="p-4 rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 space-y-1.5">
                                    <h4 className="text-xs font-black text-amber-800 dark:text-amber-300">
                                        معلمون تعذر توزيعهم تلقائياً ({plan.skipped.length}):
                                    </h4>
                                    <ul className="text-[11px] font-bold text-amber-900 dark:text-amber-200 space-y-1 max-h-36 overflow-y-auto">
                                        {plan.skipped.map((sk, idx) => (
                                            <li key={idx}>• {sk.teacher_name}: {sk.reason}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </>
                    )}
                </div>

                <div className="p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2">
                    <button type="button" onClick={onClose} disabled={applying} className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">
                        إغلاق
                    </button>
                    {plan?.assignments?.length > 0 && (
                        <button
                            type="button"
                            disabled={applying}
                            onClick={handleApply}
                            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-black bg-primary-600 hover:bg-primary-700 text-white shadow-md"
                        >
                            <Check size={14} />
                            {applying ? 'جاري التطبيق...' : `اعتماد وتطبيق (${plan.assignments.length})`}
                        </button>
                    )}
                </div>
            </div>
        </div>
    );
}

// ── Vice Principal Card ──────────────────────────────────────────────────────
function VicePrincipalCard({ vp, sections, onInspect }) {
    const [selectedSecIds, setSelectedSecIds] = useState(vp.assigned_section_ids || []);
    const [selectedGradeIds, setSelectedGradeIds] = useState(vp.assigned_grade_ids || []);
    const [selectedDivIds, setSelectedDivIds] = useState(vp.assigned_division_ids || []);
    const [emptyPolicy, setEmptyPolicy] = useState(vp.override_empty_policy || vp.effective_empty_policy || 'branch_fallback');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedSecIds(vp.assigned_section_ids || []);
        setSelectedGradeIds(vp.assigned_grade_ids || []);
        setSelectedDivIds(vp.assigned_division_ids || []);
        setEmptyPolicy(vp.override_empty_policy || vp.effective_empty_policy || 'branch_fallback');
    }, [vp.assigned_section_ids, vp.assigned_grade_ids, vp.assigned_division_ids, vp.override_empty_policy, vp.effective_empty_policy]);

    const sameArr = (a, b) => [...(a || [])].sort((x, y) => x - y).join(',') === [...(b || [])].sort((x, y) => x - y).join(',');
    const isDirty = !sameArr(selectedSecIds, vp.assigned_section_ids)
        || !sameArr(selectedGradeIds, vp.assigned_grade_ids)
        || !sameArr(selectedDivIds, vp.assigned_division_ids)
        || emptyPolicy !== (vp.override_empty_policy || vp.effective_empty_policy || 'branch_fallback');

    const hasExplicitStructure = selectedSecIds.length > 0 || selectedGradeIds.length > 0 || selectedDivIds.length > 0;

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.scope', vp.id),
            {
                section_ids: selectedSecIds,
                grade_ids: selectedGradeIds,
                division_ids: selectedDivIds,
                empty_scope_policy: emptyPolicy,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-5">
            <div className="space-y-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{vp.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                                {vp.role_name}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{vp.username}</p>
                    </div>
                    <button
                        type="button"
                        onClick={() => onInspect(vp.id)}
                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-black bg-slate-100 hover:bg-primary-50 text-slate-600 hover:text-primary-700 dark:bg-slate-800 dark:text-slate-300 transition-colors"
                    >
                        <Eye size={13} /> معاينة
                    </button>
                </div>

                {/* Empty scope policy switch */}
                <div className="flex items-center justify-between gap-2 p-2.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700">
                    <span className="text-[11px] font-bold text-slate-600 dark:text-slate-300">إذا كان النطاق فارغاً:</span>
                    <div className="flex bg-white dark:bg-slate-900 p-0.5 rounded-xl border border-slate-200 dark:border-slate-700">
                        <button
                            type="button"
                            onClick={() => setEmptyPolicy('branch_fallback')}
                            className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black transition-all ${
                                emptyPolicy === 'branch_fallback' ? 'bg-indigo-600 text-white' : 'text-slate-500'
                            }`}
                        >
                            <Globe size={11} /> وكيل عام
                        </button>
                        <button
                            type="button"
                            onClick={() => setEmptyPolicy('strict_empty')}
                            className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black transition-all ${
                                emptyPolicy === 'strict_empty' ? 'bg-amber-500 text-white' : 'text-slate-500'
                            }`}
                        >
                            <Lock size={11} /> مقيد وآمن
                        </button>
                    </div>
                </div>

                <div className="space-y-2">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">
                            المراحل أو الصفوف/الشعب المحددة للوكيل:
                        </span>
                        {hasExplicitStructure && (
                            <button
                                type="button"
                                onClick={() => { setSelectedSecIds([]); setSelectedGradeIds([]); setSelectedDivIds([]); }}
                                className="text-[11px] font-bold text-slate-400 hover:text-rose-500 transition-colors"
                            >
                                تفريغ التحديد
                            </button>
                        )}
                    </div>

                    <HierarchicalStructurePicker
                        sections={sections}
                        selectedSectionIds={selectedSecIds}
                        selectedGradeIds={selectedGradeIds}
                        selectedDivisionIds={selectedDivIds}
                        onChangeSections={setSelectedSecIds}
                        onChangeGrades={setSelectedGradeIds}
                        onChangeDivisions={setSelectedDivIds}
                    />
                </div>
            </div>

            <div className="space-y-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                    {vp.scope_summary?.label}
                </p>
                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-2xl text-xs font-black transition-all ${
                        isDirty
                            ? 'bg-primary-600 hover:bg-primary-700 text-white shadow-md shadow-primary-500/20'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={15} />
                    {saving ? 'جاري الحفظ...' : isDirty ? 'حفظ نطاق الوكيل' : 'محفوظ ومحدّث'}
                </button>
            </div>
        </div>
    );
}

// ── Reusable HR Primary Manager Select (Leave & HR Requests) ─────────────────
function PrimaryManagerSelect({ value, onChange, candidates = [], excludeUserId = null, compact = false, disabled = false }) {
    const filtered = candidates.filter(c => c.id !== excludeUserId);
    return (
        <div className={compact ? 'space-y-1' : 'space-y-1.5'}>
            <label className="text-[11px] font-black text-slate-600 dark:text-slate-300 flex items-center gap-1">
                <Star size={11} className="fill-amber-500 text-amber-500 shrink-0" />
                <span>المدير الأساسي (لطلبات الإجازة وHR):</span>
            </label>
            <select
                value={value}
                disabled={disabled}
                onChange={e => onChange(e.target.value)}
                className="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold text-slate-800 dark:text-slate-100 disabled:opacity-60"
            >
                <option value="">غير محدد</option>
                {filtered.map(c => (
                    <option key={c.id} value={String(c.id)}>
                        {c.name} ({c.role_name})
                    </option>
                ))}
            </select>
        </div>
    );
}

// ── Head of Guidance Card (Branch-Wide + Optional Direct Specialty Subjects × Grades/Sections) ──
function HeadOfGuidanceCard({ head, subjects, sections, primaryManagerCandidates = [], onInspect }) {
    const [selectedSubIds, setSelectedSubIds] = useState(head.assigned_subject_ids || []);
    const [selectedSecIds, setSelectedSecIds] = useState(head.assigned_section_ids || []);
    const [selectedGradeIds, setSelectedGradeIds] = useState(head.assigned_grade_ids || []);
    const [selectedDivIds, setSelectedDivIds] = useState(head.assigned_division_ids || []);
    const [primaryManagerId, setPrimaryManagerId] = useState(head.primary_manager_user_id ? String(head.primary_manager_user_id) : '');
    const [showStructure, setShowStructure] = useState(
        (head.assigned_section_ids?.length || 0) > 0
        || (head.assigned_grade_ids?.length || 0) > 0
        || (head.assigned_division_ids?.length || 0) > 0
    );
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedSubIds(head.assigned_subject_ids || []);
        setSelectedSecIds(head.assigned_section_ids || []);
        setSelectedGradeIds(head.assigned_grade_ids || []);
        setSelectedDivIds(head.assigned_division_ids || []);
        setPrimaryManagerId(head.primary_manager_user_id ? String(head.primary_manager_user_id) : '');
    }, [head.assigned_subject_ids, head.assigned_section_ids, head.assigned_grade_ids, head.assigned_division_ids, head.primary_manager_user_id]);

    const sameArr = (a, b) => [...(a || [])].sort((x, y) => x - y).join(',') === [...(b || [])].sort((x, y) => x - y).join(',');
    const initMgr = head.primary_manager_user_id ? String(head.primary_manager_user_id) : '';
    const isDirty = !sameArr(selectedSubIds, head.assigned_subject_ids)
        || !sameArr(selectedSecIds, head.assigned_section_ids)
        || !sameArr(selectedGradeIds, head.assigned_grade_ids)
        || !sameArr(selectedDivIds, head.assigned_division_ids)
        || primaryManagerId !== initMgr;

    const hasDirectStructure = selectedSecIds.length > 0 || selectedGradeIds.length > 0 || selectedDivIds.length > 0;

    const toggleSubject = (subId) => {
        setSelectedSubIds(prev => prev.includes(subId) ? prev.filter(id => id !== subId) : [...prev, subId]);
    };

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.scope', head.id),
            {
                subject_ids: selectedSubIds,
                section_ids: selectedSecIds,
                grade_ids: selectedGradeIds,
                division_ids: selectedDivIds,
                primary_manager_user_id: primaryManagerId ? Number(primaryManagerId) : null,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="bg-gradient-to-l from-indigo-50/70 via-white to-white dark:from-indigo-500/10 dark:via-slate-900 dark:to-slate-900 border border-indigo-200/80 dark:border-indigo-500/30 rounded-3xl p-6 shadow-sm space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-3">
                    <div className="w-11 h-11 rounded-2xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 flex items-center justify-center shrink-0">
                        <GraduationCap size={22} />
                    </div>
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-base font-black text-slate-900 dark:text-white">{head.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-indigo-600 text-white">
                                صلاحية شاملة للفرع
                            </span>
                            <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-black border ${
                                selectedSubIds.length > 0
                                    ? 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30'
                                    : 'bg-slate-50 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'
                            }`}>
                                {selectedSubIds.length > 0
                                    ? `موجه مباشر (${selectedSubIds.length} مادة)`
                                    : 'بدون مواد مباشرة'}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{head.username} — {head.role_name}</p>
                    </div>
                </div>

                <div className="flex items-center gap-2 shrink-0">
                    {selectedSubIds.length > 0 && (
                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-xs font-black bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300">
                            <Users size={13} /> {head.direct_teacher_count ?? 0} معلم مباشر
                        </span>
                    )}
                    <button
                        type="button"
                        onClick={() => onInspect(head.id)}
                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-black bg-slate-100 hover:bg-primary-50 text-slate-600 hover:text-primary-700 dark:bg-slate-800 dark:text-slate-300 transition-colors"
                    >
                        <Eye size={13} /> معاينة
                    </button>
                </div>
            </div>

            <p className="text-xs font-semibold text-slate-600 dark:text-slate-400 bg-white/80 dark:bg-slate-900/60 border border-indigo-100 dark:border-indigo-500/20 rounded-2xl px-4 py-2.5">
                إسناد مواد تخصصية هنا يجعلها <strong>مغطاة بموجه مباشر</strong> في مؤشر الجاهزية ويُبرزها ضمن ملف رئيس القسم، دون أن يقيّد اطلاعه الشامل على بقية مواد ومعلمي الفرع.
            </p>

            <PrimaryManagerSelect
                value={primaryManagerId}
                onChange={setPrimaryManagerId}
                candidates={primaryManagerCandidates}
                excludeUserId={head.id}
            />

            <div className="space-y-2">
                <div className="flex items-center justify-between">
                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">
                        مواده التخصصية المباشرة (بصفته موجهاً):
                    </span>
                    <span className="text-[11px] font-bold text-slate-400">{selectedSubIds.length} مادة</span>
                </div>
                <div className="flex flex-wrap gap-2 max-h-48 overflow-y-auto p-1">
                    {subjects.map(sub => {
                        const active = selectedSubIds.includes(sub.id);
                        const uncovered = !sub.is_covered && !active;
                        return (
                            <button
                                key={sub.id}
                                type="button"
                                onClick={() => toggleSubject(sub.id)}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-2xl text-xs font-bold border transition-all ${
                                    active
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                        : uncovered
                                            ? 'bg-amber-50/80 dark:bg-amber-500/10 text-amber-800 dark:text-amber-300 border-amber-300 hover:border-indigo-400'
                                            : 'bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-indigo-400'
                                }`}
                            >
                                {active ? <Check size={13} /> : <BookOpen size={12} />}
                                <span>{sub.name}</span>
                                <span className={`text-[10px] font-mono px-1.5 rounded-md ${
                                    active ? 'bg-white/20 text-white' : 'bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300'
                                }`}>
                                    {(sub.teacher_ids || []).length}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* Optional stage/grade/division restriction for direct guidance */}
            <div className="pt-2 border-t border-indigo-100 dark:border-slate-800 space-y-2">
                <div className="flex items-center justify-between gap-2">
                    <button
                        type="button"
                        onClick={() => setShowStructure(v => !v)}
                        className="flex-1 flex items-center justify-between text-xs font-black text-indigo-700 dark:text-indigo-300"
                    >
                        <span className="inline-flex items-center gap-1.5">
                            <Layers size={14} />
                            تقييد التوجيه المباشر بصفوف/مراحل محددة (اختياري)
                            {hasDirectStructure && (
                                <span className="px-2 py-0.5 rounded-full text-[10px] bg-indigo-100 dark:bg-indigo-500/20">
                                    مفعل
                                </span>
                            )}
                        </span>
                        {showStructure ? <ChevronUp size={14} /> : <ChevronDown size={14} />}
                    </button>
                    {hasDirectStructure && (
                        <button
                            type="button"
                            onClick={() => { setSelectedSecIds([]); setSelectedGradeIds([]); setSelectedDivIds([]); }}
                            className="text-[11px] font-bold text-slate-400 hover:text-rose-500 transition-colors shrink-0"
                        >
                            تفريغ التقييد
                        </button>
                    )}
                </div>

                {showStructure && (
                    <div className="space-y-2 pt-1">
                        <p className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                            إذا تركت هذا فارغاً يشمل توجيهه المباشر جميع صفوف المادة المختارة؛ وعند تحديد صفوف أو مراحل يقتصر توجيهه المباشر عليها فقط مع بقاء اطلاعه العام شاملاً لكل الفرع.
                        </p>
                        <HierarchicalStructurePicker
                            sections={sections}
                            selectedSectionIds={selectedSecIds}
                            selectedGradeIds={selectedGradeIds}
                            selectedDivisionIds={selectedDivIds}
                            onChangeSections={setSelectedSecIds}
                            onChangeGrades={setSelectedGradeIds}
                            onChangeDivisions={setSelectedDivIds}
                        />
                    </div>
                )}
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-indigo-100 dark:border-slate-800">
                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                    {head.scope_summary?.label}
                </p>
                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`inline-flex items-center justify-center gap-2 py-2 px-5 rounded-2xl text-xs font-black transition-all ${
                        isDirty
                            ? 'bg-indigo-600 hover:bg-indigo-700 text-white shadow-md shadow-indigo-500/20'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={14} />
                    {saving ? 'جاري الحفظ...' : isDirty ? 'حفظ المواد المباشرة' : 'محفوظ ومحدّث'}
                </button>
            </div>
        </div>
    );
}

// ── General Supervisor Card (Branch-Wide Fallback vs Multi-Supervisor Team) ──
function GeneralSupervisorCard({ supervisor, vicePrincipals, adminSupervisors, onInspect }) {
    const [selectedAdminSupIds, setSelectedAdminSupIds] = useState(supervisor.managed_admin_supervisor_user_ids || []);
    const [directManagerId, setDirectManagerId] = useState(supervisor.direct_manager_user_id ? String(supervisor.direct_manager_user_id) : '');
    const [emptyPolicy, setEmptyPolicy] = useState(supervisor.override_empty_policy || supervisor.effective_empty_policy || 'branch_fallback');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedAdminSupIds(supervisor.managed_admin_supervisor_user_ids || []);
        setDirectManagerId(supervisor.direct_manager_user_id ? String(supervisor.direct_manager_user_id) : '');
        setEmptyPolicy(supervisor.override_empty_policy || supervisor.effective_empty_policy || 'branch_fallback');
    }, [
        supervisor.managed_admin_supervisor_user_ids,
        supervisor.direct_manager_user_id,
        supervisor.override_empty_policy,
        supervisor.effective_empty_policy,
    ]);

    const sameArr = (a, b) => [...(a || [])].sort((x, y) => x - y).join(',') === [...(b || [])].sort((x, y) => x - y).join(',');
    const initMgr = supervisor.direct_manager_user_id ? String(supervisor.direct_manager_user_id) : '';
    const initPolicy = supervisor.override_empty_policy || supervisor.effective_empty_policy || 'branch_fallback';
    const isDirty = !sameArr(selectedAdminSupIds, supervisor.managed_admin_supervisor_user_ids)
        || directManagerId !== initMgr
        || emptyPolicy !== initPolicy;

    const toggleAdminSup = (id) => {
        setSelectedAdminSupIds(prev => prev.includes(id) ? prev.filter(x => x !== id) : [...prev, id]);
    };

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.general-supervisor.team', supervisor.id),
            {
                admin_supervisor_user_ids: selectedAdminSupIds,
                direct_manager_user_id: directManagerId ? Number(directManagerId) : null,
                empty_scope_policy: emptyPolicy,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    const isTeamMode = selectedAdminSupIds.length > 0 || emptyPolicy === 'strict_empty';

    return (
        <div className="bg-gradient-to-l from-emerald-50/70 via-white to-white dark:from-emerald-500/10 dark:via-slate-900 dark:to-slate-900 border border-emerald-200/80 dark:border-emerald-500/30 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-4">
            <div className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                        <div className="w-11 h-11 rounded-2xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 flex items-center justify-center shrink-0">
                            <ShieldCheck size={22} />
                        </div>
                        <div>
                            <div className="flex items-center gap-2 flex-wrap">
                                <h3 className="text-base font-black text-slate-900 dark:text-white">{supervisor.name}</h3>
                                <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-black ${
                                    isTeamMode
                                        ? 'bg-teal-600 text-white'
                                        : 'bg-emerald-600 text-white'
                                }`}>
                                    {selectedAdminSupIds.length > 0
                                        ? `مقيّد بفريقه (${selectedAdminSupIds.length} مشرف إداري)`
                                        : emptyPolicy === 'strict_empty'
                                            ? 'مقيّد وآمن (بدون فريق)'
                                            : 'شامل للفرع'}
                                </span>
                            </div>
                            <p className="text-xs font-mono text-slate-400 mt-0.5">@{supervisor.username} — {supervisor.role_name}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => onInspect(supervisor.id)}
                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-black bg-slate-100 hover:bg-primary-50 text-slate-600 hover:text-primary-700 dark:bg-slate-800 dark:text-slate-300 transition-colors"
                    >
                        <Eye size={13} /> معاينة
                    </button>
                </div>

                {/* Direct manager selector (Vice Principal / Leadership) */}
                <PrimaryManagerSelect
                    value={directManagerId}
                    onChange={setDirectManagerId}
                    candidates={vicePrincipals}
                    excludeUserId={supervisor.id}
                />

                {/* Empty scope policy switch */}
                <div className="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-2xl bg-white/80 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700">
                    <span className="text-[11px] font-bold text-slate-600 dark:text-slate-300">عند عدم تحديد فريق خاص:</span>
                    <div className="flex bg-slate-100 dark:bg-slate-900 p-0.5 rounded-xl border border-slate-200 dark:border-slate-700">
                        <button
                            type="button"
                            onClick={() => setEmptyPolicy('branch_fallback')}
                            className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black transition-all ${
                                emptyPolicy === 'branch_fallback' ? 'bg-emerald-600 text-white' : 'text-slate-500'
                            }`}
                        >
                            <Globe size={11} /> شامل للفرع (مشرف عام واحد)
                        </button>
                        <button
                            type="button"
                            onClick={() => setEmptyPolicy('strict_empty')}
                            className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] font-black transition-all ${
                                emptyPolicy === 'strict_empty' ? 'bg-amber-500 text-white' : 'text-slate-500'
                            }`}
                        >
                            <Lock size={11} /> مقيّد وآمن (عدة مشرفين عامين)
                        </button>
                    </div>
                </div>

                {/* Subordinate Administrative Supervisors */}
                <div className="space-y-2">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">
                            المشرفون الإداريون التابعون له:
                        </span>
                        <span className="text-[11px] font-bold text-slate-400">{selectedAdminSupIds.length} مشرف</span>
                    </div>
                    {adminSupervisors.length > 0 ? (
                        <div className="flex flex-wrap gap-2 max-h-40 overflow-y-auto p-1">
                            {adminSupervisors.map(sup => {
                                const active = selectedAdminSupIds.includes(sup.id);
                                return (
                                    <button
                                        key={sup.id}
                                        type="button"
                                        onClick={() => toggleAdminSup(sup.id)}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-2xl text-xs font-bold border transition-all ${
                                            active
                                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm'
                                                : 'bg-white dark:bg-slate-800/60 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-emerald-400'
                                        }`}
                                    >
                                        {active ? <Check size={13} /> : <Users size={12} />}
                                        <span>{sup.name}</span>
                                        <span className={`text-[10px] font-mono px-1.5 rounded-md ${
                                            active ? 'bg-white/20 text-white' : 'bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300'
                                        }`}>
                                            {(sup.subordinate_teacher_user_ids || []).length} معلم
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    ) : (
                        <p className="text-xs font-semibold text-slate-400 bg-white/60 dark:bg-slate-800/40 rounded-2xl p-3 border border-dashed border-slate-200 dark:border-slate-700">
                            لا يوجد مشرفون إداريون في هذا الفرع لإسنادهم حالياً.
                        </p>
                    )}
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-emerald-100 dark:border-slate-800">
                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                    {supervisor.scope_summary?.label}
                </p>
                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`inline-flex items-center justify-center gap-2 py-2 px-5 rounded-2xl text-xs font-black transition-all ${
                        isDirty
                            ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow-md shadow-emerald-500/20'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={14} />
                    {saving ? 'جاري الحفظ...' : isDirty ? 'حفظ فريق المشرف العام' : 'محفوظ ومحدّث'}
                </button>
            </div>
        </div>
    );
}

// ── Academic Mentor Card (Subjects × Optional Sections/Grades) ───────────────
function AcademicMentorCard({ mentor, subjects, sections, primaryManagerCandidates = [], onInspect }) {
    const [selectedSubIds, setSelectedSubIds] = useState(mentor.assigned_subject_ids || []);
    const [selectedSecIds, setSelectedSecIds] = useState(mentor.assigned_section_ids || []);
    const [selectedGradeIds, setSelectedGradeIds] = useState(mentor.assigned_grade_ids || []);
    const [primaryManagerId, setPrimaryManagerId] = useState(mentor.primary_manager_user_id ? String(mentor.primary_manager_user_id) : '');
    const [showStructure, setShowStructure] = useState((mentor.assigned_section_ids?.length || 0) > 0 || (mentor.assigned_grade_ids?.length || 0) > 0);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedSubIds(mentor.assigned_subject_ids || []);
        setSelectedSecIds(mentor.assigned_section_ids || []);
        setSelectedGradeIds(mentor.assigned_grade_ids || []);
        setPrimaryManagerId(mentor.primary_manager_user_id ? String(mentor.primary_manager_user_id) : '');
    }, [mentor.assigned_subject_ids, mentor.assigned_section_ids, mentor.assigned_grade_ids, mentor.primary_manager_user_id]);

    const sameArr = (a, b) => [...(a || [])].sort((x, y) => x - y).join(',') === [...(b || [])].sort((x, y) => x - y).join(',');
    const initMgr = mentor.primary_manager_user_id ? String(mentor.primary_manager_user_id) : '';
    const isDirty = !sameArr(selectedSubIds, mentor.assigned_subject_ids)
        || !sameArr(selectedSecIds, mentor.assigned_section_ids)
        || !sameArr(selectedGradeIds, mentor.assigned_grade_ids)
        || primaryManagerId !== initMgr;

    const toggleSubject = (subId) => {
        setSelectedSubIds(prev => prev.includes(subId) ? prev.filter(id => id !== subId) : [...prev, subId]);
    };

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.scope', mentor.id),
            {
                subject_ids: selectedSubIds,
                section_ids: selectedSecIds,
                grade_ids: selectedGradeIds,
                primary_manager_user_id: primaryManagerId ? Number(primaryManagerId) : null,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-5">
            <div className="space-y-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{mentor.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30">
                                {mentor.role_name}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{mentor.username}</p>
                    </div>
                    <div className="flex items-center gap-2 shrink-0">
                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-xs font-black bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300">
                            <Users size={13} /> {mentor.allowed_teacher_count ?? 0}
                        </span>
                        <button
                            type="button"
                            onClick={() => onInspect(mentor.id)}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-[11px] font-black bg-slate-100 hover:bg-primary-50 text-slate-600 hover:text-primary-700 dark:bg-slate-800 dark:text-slate-300"
                        >
                            <Eye size={13} />
                        </button>
                    </div>
                </div>

                <PrimaryManagerSelect
                    value={primaryManagerId}
                    onChange={setPrimaryManagerId}
                    candidates={primaryManagerCandidates}
                    excludeUserId={mentor.id}
                    compact
                />

                <div className="space-y-2">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">المواد الدراسية المسندة:</span>
                        <span className="text-[11px] font-bold text-slate-400">{selectedSubIds.length} مادة</span>
                    </div>
                    <div className="flex flex-wrap gap-2 max-h-48 overflow-y-auto p-1">
                        {subjects.map(sub => {
                            const active = selectedSubIds.includes(sub.id);
                            const uncovered = !sub.is_covered && !active;
                            return (
                                <button
                                    key={sub.id}
                                    type="button"
                                    onClick={() => toggleSubject(sub.id)}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-2xl text-xs font-bold border transition-all ${
                                        active
                                            ? 'bg-blue-600 text-white border-blue-600 shadow-sm'
                                            : uncovered
                                                ? 'bg-amber-50/80 dark:bg-amber-500/10 text-amber-800 dark:text-amber-300 border-amber-300 hover:border-blue-400'
                                                : 'bg-slate-50 dark:bg-slate-800/60 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-blue-400'
                                    }`}
                                >
                                    {active ? <Check size={13} /> : <BookOpen size={12} />}
                                    <span>{sub.name}</span>
                                    <span className={`text-[10px] font-mono px-1.5 rounded-md ${
                                        active ? 'bg-white/20 text-white' : 'bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300'
                                    }`}>
                                        {(sub.teacher_ids || []).length}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Optional stage/grade intersection */}
                <div className="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-2">
                    <button
                        type="button"
                        onClick={() => setShowStructure(v => !v)}
                        className="w-full flex items-center justify-between text-xs font-black text-indigo-700 dark:text-indigo-300"
                    >
                        <span className="inline-flex items-center gap-1.5">
                            <Layers size={14} />
                            تقييد الموجه بمراحل/صفوف محددة (اختياري)
                            {(selectedSecIds.length > 0 || selectedGradeIds.length > 0) && (
                                <span className="px-2 py-0.5 rounded-full text-[10px] bg-indigo-100 dark:bg-indigo-500/20">
                                    مفعل
                                </span>
                            )}
                        </span>
                        {showStructure ? <ChevronUp size={14} /> : <ChevronDown size={14} />}
                    </button>

                    {showStructure && (
                        <HierarchicalStructurePicker
                            sections={sections}
                            selectedSectionIds={selectedSecIds}
                            selectedGradeIds={selectedGradeIds}
                            allowDivisions={false}
                            onChangeSections={setSelectedSecIds}
                            onChangeGrades={setSelectedGradeIds}
                            accentClass="bg-indigo-600 text-white border-indigo-600 shadow-sm"
                        />
                    )}
                </div>
            </div>

            <div className="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                    {(selectedSecIds.length > 0 || selectedGradeIds.length > 0)
                        ? 'تقاطع ذكي: معلمو المواد المختارة داخل المراحل المحددة فقط.'
                        : 'يظهر للموجه معلمو هذه المواد في جميع المراحل.'}
                </p>
                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-2xl text-xs font-black transition-all shrink-0 ${
                        isDirty
                            ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-md'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={14} />
                    {saving ? 'حفظ...' : isDirty ? 'حفظ النطاق' : 'محفوظ'}
                </button>
            </div>
        </div>
    );
}

// ── Admin Supervisor Card (Direct Teachers + Sections/Grades/Divisions + Primary Manager) ──
function AdminSupervisorCard({ sup, subTeachers = [], sections = [], primaryManagerCandidates = [], onInspect, onPickTeachers, onDetachTeacher }) {
    const [selectedSecIds, setSelectedSecIds] = useState(sup.assigned_section_ids || []);
    const [selectedGradeIds, setSelectedGradeIds] = useState(sup.assigned_grade_ids || []);
    const [selectedDivIds, setSelectedDivIds] = useState(sup.assigned_division_ids || []);
    const [primaryManagerId, setPrimaryManagerId] = useState(sup.primary_manager_user_id ? String(sup.primary_manager_user_id) : '');
    const [showStructure, setShowStructure] = useState(
        (sup.assigned_section_ids?.length || 0) > 0
        || (sup.assigned_grade_ids?.length || 0) > 0
        || (sup.assigned_division_ids?.length || 0) > 0
    );
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedSecIds(sup.assigned_section_ids || []);
        setSelectedGradeIds(sup.assigned_grade_ids || []);
        setSelectedDivIds(sup.assigned_division_ids || []);
        setPrimaryManagerId(sup.primary_manager_user_id ? String(sup.primary_manager_user_id) : '');
    }, [sup.assigned_section_ids, sup.assigned_grade_ids, sup.assigned_division_ids, sup.primary_manager_user_id]);

    const sameArr = (a, b) => [...(a || [])].sort((x, y) => x - y).join(',') === [...(b || [])].sort((x, y) => x - y).join(',');
    const initMgr = sup.primary_manager_user_id ? String(sup.primary_manager_user_id) : '';
    const isDirty = !sameArr(selectedSecIds, sup.assigned_section_ids)
        || !sameArr(selectedGradeIds, sup.assigned_grade_ids)
        || !sameArr(selectedDivIds, sup.assigned_division_ids)
        || primaryManagerId !== initMgr;

    const hasStructure = selectedSecIds.length > 0 || selectedGradeIds.length > 0 || selectedDivIds.length > 0;

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.scope', sup.id),
            {
                section_ids: selectedSecIds,
                grade_ids: selectedGradeIds,
                division_ids: selectedDivIds,
                primary_manager_user_id: primaryManagerId ? Number(primaryManagerId) : null,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-4">
            <div className="space-y-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{sup.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-teal-50 text-teal-700 border border-teal-200 dark:bg-teal-500/15 dark:text-teal-300">
                                {sup.role_name}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{sup.username}</p>
                    </div>
                    <div className="flex items-center gap-2 shrink-0">
                        <span className="px-2.5 py-1 rounded-xl text-xs font-black bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-mono">
                            {sup.effective_teacher_count ?? subTeachers.length} معلم
                        </span>
                        <button type="button" onClick={() => onInspect(sup.id)} className="p-1.5 rounded-xl bg-slate-100 hover:bg-primary-50 text-slate-600 hover:text-primary-700 dark:bg-slate-800 dark:text-slate-300">
                            <Eye size={14} />
                        </button>
                    </div>
                </div>

                <PrimaryManagerSelect
                    value={primaryManagerId}
                    onChange={setPrimaryManagerId}
                    candidates={primaryManagerCandidates}
                    excludeUserId={sup.id}
                    compact
                />

                {/* Direct subordinate teachers */}
                <div className="space-y-2">
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">
                            المعلمون المسندون مباشرةً ({subTeachers.length}):
                        </span>
                        <button type="button" onClick={() => onPickTeachers(sup)} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-black bg-primary-600 hover:bg-primary-700 text-white shadow-sm">
                            <UserPlus size={13} /> إدارة المعلمين
                        </button>
                    </div>
                    <div className="flex flex-wrap gap-1.5 min-h-[38px] max-h-36 overflow-y-auto">
                        {subTeachers.map(t => (
                            <span key={t.id} className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-xs font-bold bg-primary-50 dark:bg-primary-500/10 text-primary-800 dark:text-primary-200 border border-primary-200/70">
                                <span>{t.name}</span>
                                <button type="button" onClick={() => onDetachTeacher(sup.id, t.id)} className="text-primary-500 hover:text-rose-600">
                                    <X size={13} />
                                </button>
                            </span>
                        ))}
                        {subTeachers.length === 0 && (
                            <p className="text-[11px] font-semibold text-amber-600">
                                {hasStructure ? 'لا يوجد معلمون مباشرون — يتابع معلمي وطلاب الصفوف/المراحل المحددة أدناه.' : 'لم يُسند لهذا المشرف معلمون مباشرون أو صفوف بعد.'}
                            </p>
                        )}
                    </div>
                </div>

                {/* Hierarchical Section -> Grade -> Division picker */}
                <div className="pt-3 border-t border-slate-100 dark:border-slate-800 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                        <button
                            type="button"
                            onClick={() => setShowStructure(v => !v)}
                            className="flex-1 flex items-center justify-between text-xs font-black text-teal-700 dark:text-teal-300"
                        >
                            <span className="inline-flex items-center gap-1.5">
                                <Layers size={14} />
                                المراحل والصفوف الدراسية والشعب المسندة
                                {hasStructure && (
                                    <span className="px-2 py-0.5 rounded-full text-[10px] bg-teal-100 dark:bg-teal-500/20">
                                        مفعل
                                    </span>
                                )}
                            </span>
                            {showStructure ? <ChevronUp size={14} /> : <ChevronDown size={14} />}
                        </button>
                        {hasStructure && (
                            <button
                                type="button"
                                onClick={() => { setSelectedSecIds([]); setSelectedGradeIds([]); setSelectedDivIds([]); }}
                                className="text-[11px] font-bold text-slate-400 hover:text-rose-500 transition-colors shrink-0"
                            >
                                تفريغ التحديد
                            </button>
                        )}
                    </div>

                    {showStructure && (
                        <HierarchicalStructurePicker
                            sections={sections}
                            selectedSectionIds={selectedSecIds}
                            selectedGradeIds={selectedGradeIds}
                            selectedDivisionIds={selectedDivIds}
                            onChangeSections={setSelectedSecIds}
                            onChangeGrades={setSelectedGradeIds}
                            onChangeDivisions={setSelectedDivIds}
                            accentClass="bg-teal-600 text-white border-teal-600 shadow-sm"
                        />
                    )}
                </div>
            </div>

            <div className="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                    {sup.scope_summary?.label}
                </p>
                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-2xl text-xs font-black transition-all shrink-0 ${
                        isDirty
                            ? 'bg-teal-600 hover:bg-teal-700 text-white shadow-md shadow-teal-500/20'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={14} />
                    {saving ? 'جاري الحفظ...' : isDirty ? 'حفظ نطاق المشرف' : 'محفوظ ومحدّث'}
                </button>
            </div>
        </div>
    );
}

// ── Custom Scoped Role Card ──────────────────────────────────────────────────
function CustomSupervisorCard({ supervisor, sections, subjects, primaryManagerCandidates = [], onInspect, onPickTeachers }) {
    const dims = supervisor.role_config?.scope_dimensions || ['sections', 'grades', 'subjects', 'teachers'];
    const [selectedSecIds, setSelectedSecIds] = useState(supervisor.assigned_section_ids || []);
    const [selectedGradeIds, setSelectedGradeIds] = useState(supervisor.assigned_grade_ids || []);
    const [selectedDivIds, setSelectedDivIds] = useState(supervisor.assigned_division_ids || []);
    const [selectedSubIds, setSelectedSubIds] = useState(supervisor.assigned_subject_ids || []);
    const [primaryManagerId, setPrimaryManagerId] = useState(supervisor.primary_manager_user_id ? String(supervisor.primary_manager_user_id) : '');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setPrimaryManagerId(supervisor.primary_manager_user_id ? String(supervisor.primary_manager_user_id) : '');
    }, [supervisor.primary_manager_user_id]);

    const sameArr = (a, b) => [...(a || [])].sort((x, y) => x - y).join(',') === [...(b || [])].sort((x, y) => x - y).join(',');
    const initMgr = supervisor.primary_manager_user_id ? String(supervisor.primary_manager_user_id) : '';
    const isDirty = !sameArr(selectedSecIds, supervisor.assigned_section_ids)
        || !sameArr(selectedGradeIds, supervisor.assigned_grade_ids)
        || !sameArr(selectedDivIds, supervisor.assigned_division_ids)
        || !sameArr(selectedSubIds, supervisor.assigned_subject_ids)
        || primaryManagerId !== initMgr;

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.scope', supervisor.id),
            {
                section_ids: selectedSecIds,
                grade_ids: selectedGradeIds,
                division_ids: selectedDivIds,
                subject_ids: selectedSubIds,
                primary_manager_user_id: primaryManagerId ? Number(primaryManagerId) : null,
            },
            { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) }
        );
    };

    return (
        <div className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-4">
            <div className="space-y-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{supervisor.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:text-purple-300">
                                {supervisor.role_name}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{supervisor.username}</p>
                    </div>
                    <button type="button" onClick={() => onInspect(supervisor.id)} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-black bg-slate-100 hover:bg-primary-50 text-slate-600 hover:text-primary-700 dark:bg-slate-800 dark:text-slate-300">
                        <Eye size={13} /> معاينة
                    </button>
                </div>

                <PrimaryManagerSelect
                    value={primaryManagerId}
                    onChange={setPrimaryManagerId}
                    candidates={primaryManagerCandidates}
                    excludeUserId={supervisor.id}
                    compact
                />

                {(dims.includes('sections') || dims.includes('grades') || dims.includes('divisions')) && (
                    <HierarchicalStructurePicker
                        sections={sections}
                        selectedSectionIds={selectedSecIds}
                        selectedGradeIds={selectedGradeIds}
                        selectedDivisionIds={selectedDivIds}
                        allowGrades={dims.includes('grades') || dims.includes('divisions')}
                        allowDivisions={dims.includes('divisions')}
                        onChangeSections={setSelectedSecIds}
                        onChangeGrades={setSelectedGradeIds}
                        onChangeDivisions={setSelectedDivIds}
                    />
                )}

                {dims.includes('subjects') && (
                    <div className="space-y-2">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">المواد الدراسية:</span>
                        <div className="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                            {subjects.map(sub => {
                                const active = selectedSubIds.includes(sub.id);
                                return (
                                    <button
                                        key={sub.id}
                                        type="button"
                                        onClick={() => setSelectedSubIds(prev => active ? prev.filter(id => id !== sub.id) : [...prev, sub.id])}
                                        className={`px-2.5 py-1 rounded-xl text-xs font-bold border transition-all ${
                                            active ? 'bg-purple-600 text-white border-purple-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                        }`}
                                    >
                                        {sub.name}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>

            <div className="pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                {dims.includes('teachers') ? (
                    <button type="button" onClick={() => onPickTeachers(supervisor)} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-black bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                        <UserPlus size={14} /> إدارة المعلمين المباشرين ({supervisor.subordinate_teacher_user_ids?.length || 0})
                    </button>
                ) : <span />}

                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-black transition-all ${
                        isDirty ? 'bg-purple-600 hover:bg-purple-700 text-white shadow-md' : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={14} /> {saving ? 'جاري الحفظ...' : isDirty ? 'حفظ النطاق' : 'محفوظ'}
                </button>
            </div>
        </div>
    );
}

// ── Admin Supervisor Teacher Picker Modal ────────────────────────────────────
function AdminSupervisorPickerModal({ supervisor, teachers, sections, onClose }) {
    const [search, setSearch] = useState('');
    const [onlyUncovered, setOnlyUncovered] = useState(false);
    const [sectionFilter, setSectionFilter] = useState('');
    const [selectedTeacherIds, setSelectedTeacherIds] = useState(supervisor?.subordinate_teacher_user_ids || []);
    const [makePrimary, setMakePrimary] = useState(false);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (supervisor) {
            setSelectedTeacherIds(supervisor.subordinate_teacher_user_ids || []);
            setSearch('');
            setOnlyUncovered(false);
            setSectionFilter('');
        }
    }, [supervisor]);

    if (!supervisor) return null;

    const filteredTeachers = teachers.filter(t => {
        if (onlyUncovered && t.has_admin_supervisor && !selectedTeacherIds.includes(t.id)) return false;
        if (sectionFilter && !(t.section_ids || []).includes(Number(sectionFilter))) return false;
        if (search.trim()) {
            const q = search.trim().toLowerCase();
            const hay = `${t.name} ${t.department_name} ${(t.subject_names || []).join(' ')}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    const toggleTeacher = (tid) => {
        setSelectedTeacherIds(prev => prev.includes(tid) ? prev.filter(id => id !== tid) : [...prev, tid]);
    };

    const selectAllFiltered = () => {
        const merged = new Set(selectedTeacherIds);
        filteredTeachers.forEach(t => merged.add(t.id));
        setSelectedTeacherIds([...merged]);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        router.post(
            route('hr.supervision-scopes.admin-supervisor.teachers', supervisor.id),
            { teacher_user_ids: selectedTeacherIds, mode: 'sync_roster', make_primary: makePrimary },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onSuccess: () => onClose(),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4" dir="rtl">
            <div className="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onClick={() => !saving && onClose()} />
            <div className="relative bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 w-full max-w-2xl z-10 overflow-hidden flex flex-col max-h-[88vh]">
                <div className="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-900">
                    <div>
                        <h3 className="text-base font-black text-slate-900 dark:text-white">
                            توزيع المعلمين على المشرف: {supervisor.name}
                        </h3>
                        <p className="text-xs font-semibold text-slate-500 mt-0.5">
                            محدد حالياً: {selectedTeacherIds.length} معلم — لن يتم مسح الموجهين الأكاديميين
                        </p>
                    </div>
                    <button type="button" onClick={onClose} disabled={saving} className="p-2 rounded-xl text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">
                        <X size={18} />
                    </button>
                </div>

                <div className="p-4 border-b border-slate-100 dark:border-slate-800 space-y-3 bg-slate-50/40 dark:bg-slate-950/30">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative flex-1 min-w-[200px]">
                            <Search size={15} className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={e => setSearch(e.target.value)}
                                placeholder="ابحث باسم المعلم أو المادة أو القسم..."
                                className="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 pr-10 pl-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <select
                            value={sectionFilter}
                            onChange={e => setSectionFilter(e.target.value)}
                            className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold"
                        >
                            <option value="">كل المراحل</option>
                            {sections.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                        <button
                            type="button"
                            onClick={() => setOnlyUncovered(v => !v)}
                            className={`px-3 py-2 rounded-2xl text-xs font-black border transition-all ${
                                onlyUncovered ? 'bg-amber-500 text-white border-amber-500' : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                            }`}
                        >
                            بدون مشرف إداري فقط
                        </button>
                    </div>
                    <div className="flex items-center justify-between text-xs">
                        <button type="button" onClick={selectAllFiltered} className="font-black text-primary-600 hover:underline">
                            تحديد جميع الظاهرين ({filteredTeachers.length})
                        </button>
                        <label className="inline-flex items-center gap-1.5 font-bold text-slate-600 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" checked={makePrimary} onChange={e => setMakePrimary(e.target.checked)} className="rounded text-primary-600" />
                            تعيين هذا المشرف كمدير مباشر أساسي للإجازات
                        </label>
                    </div>
                </div>

                <form onSubmit={handleSubmit} className="flex-1 flex flex-col overflow-hidden">
                    <div className="flex-1 overflow-y-auto p-4 space-y-2">
                        {filteredTeachers.map(t => {
                            const checked = selectedTeacherIds.includes(t.id);
                            return (
                                <label
                                    key={t.id}
                                    className={`flex items-center justify-between gap-3 p-3 rounded-2xl border cursor-pointer transition-all ${
                                        checked ? 'bg-primary-50/70 dark:bg-primary-500/10 border-primary-300 dark:border-primary-500/40' : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-slate-300'
                                    }`}
                                >
                                    <div className="flex items-center gap-3 min-w-0">
                                        <input type="checkbox" checked={checked} onChange={() => toggleTeacher(t.id)} className="rounded text-primary-600 w-4 h-4 shrink-0" />
                                        <div className="min-w-0">
                                            <div className="text-sm font-black text-slate-900 dark:text-white truncate">{t.name}</div>
                                            <div className="text-[11px] font-semibold text-slate-500 truncate">
                                                {(t.subject_names || []).length > 0 ? t.subject_names.join('، ') : t.department_name}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1.5 flex-wrap justify-end shrink-0">
                                        {!t.has_admin_supervisor && (
                                            <span className="px-2 py-0.5 rounded-lg text-[10px] font-black bg-amber-50 text-amber-700 border border-amber-200">
                                                بلا مشرف إداري
                                            </span>
                                        )}
                                        {(t.managers || []).slice(0, 2).map(m => (
                                            <span key={m.employee_id} className="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                                                {m.name}
                                            </span>
                                        ))}
                                    </div>
                                </label>
                            );
                        })}
                    </div>

                    <div className="p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2 bg-slate-50/70 dark:bg-slate-900">
                        <button type="button" onClick={onClose} disabled={saving} className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">إلغاء</button>
                        <button type="submit" disabled={saving} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-black bg-primary-600 hover:bg-primary-700 text-white shadow-md">
                            <Save size={14} /> {saving ? 'جاري الحفظ...' : `حفظ القائمة (${selectedTeacherIds.length} معلم)`}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

// ── Main Page ────────────────────────────────────────────────────────────────
export default function SupervisionScopesIndex({
    tablesReady = true,
    isSystemAdmin = false,
    branches = [],
    selectedBranchId = null,
    semesters = [],
    selectedSemesterId = null,
    sections = [],
    subjects = [],
    vicePrincipals = [],
    hasExecutiveFallbackVp = false,
    headsOfGuidance = [],
    academicMentors = [],
    generalSupervisors = [],
    adminSupervisors = [],
    customSupervisors = [],
    primaryManagerCandidates = [],
    teachers = [],
    conflicts = {},
    readiness = {},
}) {
    const { flash } = usePage().props;
    const [activeTab, setActiveTab] = useState('vp');
    const [pickerSupervisor, setPickerSupervisor] = useState(null);
    const [inspectUserId, setInspectUserId] = useState(null);
    const [autoAssignOpen, setAutoAssignOpen] = useState(false);

    const [teacherSearch, setTeacherSearch] = useState('');
    const [coverageFilter, setCoverageFilter] = useState('all');
    const [teacherSectionFilter, setTeacherSectionFilter] = useState('');
    const [selectedTeacherIds, setSelectedTeacherIds] = useState([]);
    const [bulkSupervisorId, setBulkSupervisorId] = useState(adminSupervisors?.[0]?.id ? String(adminSupervisors[0].id) : '');
    const [bulkAssigning, setBulkAssigning] = useState(false);
    const [bulkPrimaryManagerId, setBulkPrimaryManagerId] = useState(primaryManagerCandidates?.[0]?.id ? String(primaryManagerCandidates[0].id) : '');
    const [bulkSettingPrimary, setBulkSettingPrimary] = useState(false);

    useEffect(() => {
        if (!bulkSupervisorId && adminSupervisors?.length > 0) {
            setBulkSupervisorId(String(adminSupervisors[0].id));
        }
    }, [adminSupervisors, bulkSupervisorId]);

    useEffect(() => {
        if (!bulkPrimaryManagerId && primaryManagerCandidates?.length > 0) {
            setBulkPrimaryManagerId(String(primaryManagerCandidates[0].id));
        }
    }, [primaryManagerCandidates, bulkPrimaryManagerId]);

    const uncoveredSubjects = useMemo(() => subjects.filter(s => !s.is_covered), [subjects]);
    const teachersWithoutAdminSup = useMemo(() => teachers.filter(t => !t.has_admin_supervisor), [teachers]);
    const totalConflictsCount = (conflicts.teachers_without_primary_manager?.length || 0)
        + (conflicts.teachers_without_employee?.length || 0)
        + (conflicts.teachers_without_timetable?.length || 0);

    const filteredTeachers = useMemo(() => {
        return teachers.filter(t => {
            if (coverageFilter === 'uncovered' && t.has_admin_supervisor) return false;
            if (coverageFilter === 'covered' && !t.has_admin_supervisor) return false;
            if (teacherSectionFilter && !(t.section_ids || []).includes(Number(teacherSectionFilter))) return false;
            if (teacherSearch.trim()) {
                const q = teacherSearch.trim().toLowerCase();
                const hay = `${t.name} ${t.department_name} ${(t.subject_names || []).join(' ')} ${(t.managers || []).map(m => m.name).join(' ')}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }, [teachers, coverageFilter, teacherSectionFilter, teacherSearch]);

    const teachersById = useMemo(() => {
        const map = {};
        teachers.forEach(t => { map[t.id] = t; });
        return map;
    }, [teachers]);

    const handleFilterReload = (nextBranchId, nextSemesterId) => {
        router.get(route('hr.supervision-scopes'), {
            branch_id: nextBranchId || undefined,
            semester_id: nextSemesterId || undefined,
        }, { preserveState: false });
    };

    const handleDetachTeacherFromSup = (supUserId, teacherUserId) => {
        router.post(
            route('hr.supervision-scopes.admin-supervisor.teachers', supUserId),
            { teacher_user_ids: [teacherUserId], mode: 'detach' },
            { preserveScroll: true }
        );
    };

    const handleBulkAssignToSupervisor = () => {
        if (!bulkSupervisorId || selectedTeacherIds.length === 0) return;
        router.post(
            route('hr.supervision-scopes.admin-supervisor.teachers', bulkSupervisorId),
            { teacher_user_ids: selectedTeacherIds, mode: 'append' },
            {
                preserveScroll: true,
                onStart: () => setBulkAssigning(true),
                onSuccess: () => setSelectedTeacherIds([]),
                onFinish: () => setBulkAssigning(false),
            }
        );
    };

    const handleBulkSetPrimaryManager = () => {
        if (selectedTeacherIds.length === 0) return;
        router.post(
            route('hr.supervision-scopes.bulk-primary-manager'),
            {
                user_ids: selectedTeacherIds,
                primary_manager_user_id: bulkPrimaryManagerId ? Number(bulkPrimaryManagerId) : null,
            },
            {
                preserveScroll: true,
                onStart: () => setBulkSettingPrimary(true),
                onSuccess: () => setSelectedTeacherIds([]),
                onFinish: () => setBulkSettingPrimary(false),
            }
        );
    };

    const overallPct = readiness?.overall_pct ?? 100;

    return (
        <AdminLayout activeMenu="توزيع الإشراف والنطاقات">
            <Head title="مركز توزيع الإشراف والنطاقات | النظام الإداري" />

            <div className="max-w-7xl mx-auto space-y-6 pb-12" dir="rtl">
                {flash?.success && (
                    <div className="bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 text-emerald-800 dark:text-emerald-200 px-5 py-3.5 rounded-2xl text-sm font-bold flex items-center gap-2">
                        <CheckCircle2 size={18} className="shrink-0" /><span>{flash.success}</span>
                    </div>
                )}
                {flash?.error && (
                    <div className="bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 text-rose-800 dark:text-rose-200 px-5 py-3.5 rounded-2xl text-sm font-bold flex items-center gap-2">
                        <AlertTriangle size={18} className="shrink-0" /><span>{flash.error}</span>
                    </div>
                )}

                {!tablesReady && (
                    <div className="bg-amber-50 dark:bg-amber-500/10 border border-amber-300 dark:border-amber-500/30 text-amber-900 dark:text-amber-200 px-5 py-4 rounded-2xl text-sm font-bold flex items-center gap-3">
                        <AlertTriangle size={20} className="shrink-0 text-amber-600" />
                        <span>يرجى تشغيل أمر الهجرة <code className="px-2 py-0.5 rounded bg-amber-100 font-mono">php artisan migrate</code> لتفعيل جداول النطاقات الديناميكية.</span>
                    </div>
                )}

                {/* Hero Header */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-[2rem] p-6 md:p-8 shadow-sm space-y-6">
                    <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div>
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 text-xs font-black mb-2 border border-primary-200/70 dark:border-primary-500/30">
                                <ShieldCheck size={14} /> محرك النطاقات الديناميكي متعدد الأبعاد
                            </div>
                            <h1 className="text-2xl md:text-3xl font-black text-slate-900 dark:text-white">
                                مركز توزيع الإشراف والنطاقات
                            </h1>
                            <p className="text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                تحكم ديناميكي كامل بتوزيع الوكلاء والموجهين والمشرفين وأي أدوار مخصصة على المراحل والصفوف والشعب والمواد والمعلمين.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            {isSystemAdmin && branches.length > 0 && (
                                <select
                                    value={selectedBranchId || ''}
                                    onChange={e => handleFilterReload(e.target.value, '')}
                                    className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs font-black"
                                >
                                    {branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}
                                </select>
                            )}
                            {semesters.length > 0 && (
                                <select
                                    value={selectedSemesterId || ''}
                                    onChange={e => handleFilterReload(selectedBranchId, e.target.value)}
                                    className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs font-black"
                                >
                                    {semesters.map(s => (
                                        <option key={s.id} value={s.id}>
                                            {s.year_name} — {s.name} {s.is_active ? '(نشط)' : ''}
                                        </option>
                                    ))}
                                </select>
                            )}
                            <button
                                type="button"
                                onClick={() => setAutoAssignOpen(true)}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-2xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-black shadow-md shadow-primary-500/20"
                            >
                                <Wand2 size={15} /> التوزيع الذكي
                            </button>
                            <Link
                                href={route('hr.employees')}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-2xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-black"
                            >
                                <Users size={15} /> الموظفون
                            </Link>
                        </div>
                    </div>

                    {/* Readiness Bar */}
                    <div className="p-5 rounded-3xl bg-slate-50/90 dark:bg-slate-950/60 border border-slate-200/70 dark:border-slate-800 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2.5">
                                <Sparkles size={18} className="text-primary-600" />
                                <span className="text-sm font-black text-slate-900 dark:text-white">جاهزية التغطية الإشرافية للفرع</span>
                            </div>
                            <span className={`px-3.5 py-1 rounded-full text-sm font-black font-mono border ${
                                overallPct >= 90 ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    : overallPct >= 50 ? 'bg-amber-50 text-amber-700 border-amber-200'
                                        : 'bg-rose-50 text-rose-700 border-rose-200'
                            }`}>
                                {overallPct}%
                            </span>
                        </div>

                        <div className="w-full h-3 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                            <div
                                className={`h-full rounded-full transition-all duration-700 ${overallPct >= 90 ? 'bg-emerald-500' : overallPct >= 50 ? 'bg-amber-500' : 'bg-rose-500'}`}
                                style={{ width: `${Math.max(overallPct, 3)}%` }}
                            />
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <button type="button" onClick={() => setActiveTab('vp')} className="text-right p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-primary-300 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">1. تغطية الأقسام للوكلاء</span>
                                    <span className="text-xs font-black font-mono text-indigo-600">{readiness.sections_covered ?? 0}/{readiness.sections_total ?? 0}</span>
                                </div>
                                <div className="text-[11px] font-semibold text-slate-400 mt-1">وكيلا الأساسي والثانوية ({readiness.sections_pct ?? 100}%)</div>
                            </button>

                            <button type="button" onClick={() => setActiveTab('guidance')} className="text-right p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-primary-300 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">2. تغطية المواد بالموجهين</span>
                                    <span className="text-xs font-black font-mono text-blue-600">{readiness.subjects_covered ?? 0}/{readiness.subjects_total ?? 0}</span>
                                </div>
                                <div className="text-[11px] font-semibold text-slate-400 mt-1">
                                    {uncoveredSubjects.length > 0 ? `${uncoveredSubjects.length} مادة بانتظار موجه` : 'جميع المواد مغطاة بالكامل'}
                                </div>
                            </button>

                            <button type="button" onClick={() => setActiveTab('admin_sup')} className="text-right p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-primary-300 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">3. تغطية المعلمين بمشرف إداري</span>
                                    <span className="text-xs font-black font-mono text-emerald-600">{readiness.teachers_covered ?? 0}/{readiness.teachers_total ?? 0}</span>
                                </div>
                                <div className="text-[11px] font-semibold text-slate-400 mt-1">
                                    {teachersWithoutAdminSup.length > 0 ? `${teachersWithoutAdminSup.length} معلم بدون مشرف مباشر` : 'جميع المعلمين مغطّون'}
                                </div>
                            </button>
                        </div>

                        {totalConflictsCount > 0 && (
                            <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-200/70 dark:border-slate-800 text-[11px] font-bold">
                                <span className="inline-flex items-center gap-1 text-amber-700 dark:text-amber-300 font-black">
                                    <AlertTriangle size={14} /> تنبيهات التدقيق:
                                </span>
                                {(conflicts.teachers_without_primary_manager?.length || 0) > 0 && (
                                    <span className="px-2.5 py-1 rounded-xl bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-200">
                                        {conflicts.teachers_without_primary_manager.length} معلم بدون مدير أساسي للإجازات
                                    </span>
                                )}
                                {(conflicts.teachers_without_timetable?.length || 0) > 0 && (
                                    <span className="px-2.5 py-1 rounded-xl bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300">
                                        {conflicts.teachers_without_timetable.length} معلم بلا حصص في الفصل المحدد
                                    </span>
                                )}
                                {(conflicts.teachers_without_employee?.length || 0) > 0 && (
                                    <span className="px-2.5 py-1 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-500/10 dark:text-rose-200">
                                        {conflicts.teachers_without_employee.length} معلم بدون ملف موظف (سيُنشأ تلقائياً عند الإسناد)
                                    </span>
                                )}
                            </div>
                        )}
                    </div>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-2 bg-white dark:bg-slate-900 p-2 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm">
                    <button
                        type="button"
                        onClick={() => setActiveTab('vp')}
                        className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                            activeTab === 'vp' ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                        }`}
                    >
                        <Layers size={17} /><span>وكالة الأقسام</span>
                        <span className={`px-2 py-0.5 rounded-full text-[11px] font-mono ${activeTab === 'vp' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800'}`}>
                            {vicePrincipals.length}
                        </span>
                    </button>

                    <button
                        type="button"
                        onClick={() => setActiveTab('guidance')}
                        className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                            activeTab === 'guidance' ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                        }`}
                    >
                        <BookOpen size={17} /><span>التوجيه الأكاديمي</span>
                        {uncoveredSubjects.length > 0 && (
                            <span className="px-2 py-0.5 rounded-full text-[11px] font-black bg-amber-400 text-slate-900">{uncoveredSubjects.length}</span>
                        )}
                    </button>

                    <button
                        type="button"
                        onClick={() => setActiveTab('admin_sup')}
                        className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                            activeTab === 'admin_sup' ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                        }`}
                    >
                        <UserCheck size={17} /><span>الإشراف الإداري والمعلمون</span>
                        {teachersWithoutAdminSup.length > 0 && (
                            <span className="px-2 py-0.5 rounded-full text-[11px] font-black bg-amber-400 text-slate-900">{teachersWithoutAdminSup.length}</span>
                        )}
                    </button>

                    {customSupervisors.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setActiveTab('custom')}
                            className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                                activeTab === 'custom' ? 'bg-purple-600 text-white shadow-md shadow-purple-500/20' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                            }`}
                        >
                            <Sliders size={17} /><span>أدوار إشرافية مخصصة</span>
                            <span className={`px-2 py-0.5 rounded-full text-[11px] font-mono ${activeTab === 'custom' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800'}`}>
                                {customSupervisors.length}
                            </span>
                        </button>
                    )}
                </div>

                {/* Tab 1: Vice Principals */}
                {activeTab === 'vp' && (
                    <div className="space-y-4">
                        {hasExecutiveFallbackVp && (
                            <div className="bg-emerald-50/90 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 rounded-3xl p-4 flex items-center gap-3 text-emerald-800 dark:text-emerald-200 text-xs sm:text-sm font-bold">
                                <ShieldCheck size={20} className="shrink-0 text-emerald-600" />
                                <span>لا يوجد وكيل مستقل في هذا الفرع — يتولى المدير التنفيذي مهام الوكيل بنطاق شامل.</span>
                            </div>
                        )}
                        {vicePrincipals.length > 0 ? (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                {vicePrincipals.map(vp => (
                                    <VicePrincipalCard key={vp.id} vp={vp} sections={sections} onInspect={setInspectUserId} />
                                ))}
                            </div>
                        ) : (
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-10 text-center space-y-2">
                                <Layers size={36} className="mx-auto text-slate-300" />
                                <h3 className="text-base font-black text-slate-800 dark:text-white">لا يوجد حسابات بدور قيادة مرحلة/وكيل في هذا الفرع</h3>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab 2: Academic Guidance */}
                {activeTab === 'guidance' && (
                    <div className="space-y-6">
                        {headsOfGuidance.length > 0 && (
                            <div className="space-y-4">
                                {headsOfGuidance.map(head => (
                                    <HeadOfGuidanceCard
                                        key={head.id}
                                        head={head}
                                        subjects={subjects}
                                        sections={sections}
                                        primaryManagerCandidates={primaryManagerCandidates}
                                        onInspect={setInspectUserId}
                                    />
                                ))}
                            </div>
                        )}

                        {uncoveredSubjects.length > 0 && (
                            <div className="bg-amber-50/90 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-3xl p-5 space-y-2.5">
                                <div className="flex items-center gap-2 text-amber-800 dark:text-amber-300 text-sm font-black">
                                    <AlertTriangle size={18} />
                                    <span>مواد دراسية غير مغطاة بموجه ({uncoveredSubjects.length})</span>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {uncoveredSubjects.map(sub => (
                                        <span key={sub.id} className="px-3 py-1 rounded-xl bg-white dark:bg-slate-900 border border-amber-300 text-xs font-bold text-amber-900 dark:text-amber-200">
                                            {sub.name} ({(sub.teacher_ids || []).length} معلم)
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}

                        {academicMentors.length > 0 ? (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                {academicMentors.map(m => (
                                    <AcademicMentorCard key={m.id} mentor={m} subjects={subjects} sections={sections} primaryManagerCandidates={primaryManagerCandidates} onInspect={setInspectUserId} />
                                ))}
                            </div>
                        ) : (
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-10 text-center space-y-2">
                                <BookOpen size={36} className="mx-auto text-slate-300" />
                                <h3 className="text-base font-black text-slate-800 dark:text-white">لا يوجد موجهون مسجلون في هذا الفرع</h3>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab 3: Administrative Supervision */}
                {activeTab === 'admin_sup' && (
                    <div className="space-y-6">
                        {generalSupervisors.length > 0 && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                {generalSupervisors.map(gs => (
                                    <GeneralSupervisorCard
                                        key={gs.id}
                                        supervisor={gs}
                                        vicePrincipals={primaryManagerCandidates}
                                        adminSupervisors={adminSupervisors}
                                        onInspect={setInspectUserId}
                                    />
                                ))}
                            </div>
                        )}

                        {adminSupervisors.length > 0 && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                {adminSupervisors.map(sup => {
                                    const subTeachers = (sup.subordinate_teacher_user_ids || []).map(tid => teachersById[tid]).filter(Boolean);
                                    return (
                                        <AdminSupervisorCard
                                            key={sup.id}
                                            sup={sup}
                                            subTeachers={subTeachers}
                                            sections={sections}
                                            primaryManagerCandidates={primaryManagerCandidates}
                                            onInspect={setInspectUserId}
                                            onPickTeachers={setPickerSupervisor}
                                            onDetachTeacher={handleDetachTeacherFromSup}
                                        />
                                    );
                                })}
                            </div>
                        )}

                        {/* Teachers table */}
                        <div className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-3xl overflow-hidden shadow-sm">
                            <div className="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                                <div>
                                    <h3 className="text-base font-black text-slate-900 dark:text-white">سجل تغطية المعلمين وتوزيعهم الجماعي</h3>
                                    <p className="text-xs font-semibold text-slate-500 mt-0.5">تأكد من عدم وجود معلم بدون مشرف إداري — الإسناد من هنا يحفظ موجهي المواد تلقائياً.</p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="relative">
                                        <Search size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                        <input
                                            type="text"
                                            value={teacherSearch}
                                            onChange={e => setTeacherSearch(e.target.value)}
                                            placeholder="بحث عن معلم أو مادة..."
                                            className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 pr-9 pl-3 py-2 text-xs font-bold"
                                        />
                                    </div>
                                    <select value={teacherSectionFilter} onChange={e => setTeacherSectionFilter(e.target.value)} className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2 text-xs font-bold">
                                        <option value="">كل المراحل</option>
                                        {sections.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </select>
                                    <div className="flex bg-slate-100 dark:bg-slate-800 p-1 rounded-2xl">
                                        {[
                                            { id: 'all', label: `الكل (${teachers.length})` },
                                            { id: 'uncovered', label: `بدون مشرف (${teachersWithoutAdminSup.length})` },
                                            { id: 'covered', label: 'مغطى' },
                                        ].map(btn => (
                                            <button
                                                key={btn.id}
                                                type="button"
                                                onClick={() => setCoverageFilter(btn.id)}
                                                className={`px-3 py-1.5 rounded-xl text-xs font-black transition-all ${coverageFilter === btn.id ? 'bg-white dark:bg-slate-900 text-primary-600 shadow-sm' : 'text-slate-500'}`}
                                            >
                                                {btn.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            {selectedTeacherIds.length > 0 && (
                                <div className="px-5 py-3 bg-primary-50/80 dark:bg-primary-500/10 border-b border-primary-200/70 flex flex-wrap items-center justify-between gap-3">
                                    <span className="text-xs font-black text-primary-800 dark:text-primary-200">تم تحديد {selectedTeacherIds.length} معلم</span>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {adminSupervisors.length > 0 && (
                                            <>
                                                <select value={bulkSupervisorId} onChange={e => setBulkSupervisorId(e.target.value)} className="rounded-xl border border-primary-200 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-bold">
                                                    {adminSupervisors.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                                </select>
                                                <button type="button" disabled={bulkAssigning || !bulkSupervisorId} onClick={handleBulkAssignToSupervisor} className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-black bg-primary-600 hover:bg-primary-700 text-white">
                                                    <UserPlus size={14} /> {bulkAssigning ? 'جاري الإسناد...' : 'إسناد لمشرف إداري'}
                                                </button>
                                            </>
                                        )}
                                        {primaryManagerCandidates.length > 0 && (
                                            <>
                                                <select value={bulkPrimaryManagerId} onChange={e => setBulkPrimaryManagerId(e.target.value)} className="rounded-xl border border-amber-300 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-bold">
                                                    <option value="">إزالة المدير الأساسي</option>
                                                    {primaryManagerCandidates.map(c => (
                                                        <option key={c.id} value={String(c.id)}>{c.name} ({c.role_name})</option>
                                                    ))}
                                                </select>
                                                <button type="button" disabled={bulkSettingPrimary} onClick={handleBulkSetPrimaryManager} className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-black bg-amber-500 hover:bg-amber-600 text-white">
                                                    <Star size={13} className="fill-white" /> {bulkSettingPrimary ? 'جاري التعيين...' : 'تعيين كمدير أساسي للإجازات'}
                                                </button>
                                            </>
                                        )}
                                        <button type="button" onClick={() => setSelectedTeacherIds([])} className="text-xs font-bold text-slate-500 hover:text-rose-500 px-2">إلغاء</button>
                                    </div>
                                </div>
                            )}

                            <div className="overflow-x-auto">
                                <table className="w-full text-right text-xs">
                                    <thead className="bg-slate-50 dark:bg-slate-950/50 border-b border-slate-100 dark:border-slate-800 text-slate-500 font-black">
                                        <tr>
                                            <th className="p-3.5 w-10">
                                                <input
                                                    type="checkbox"
                                                    checked={filteredTeachers.length > 0 && filteredTeachers.every(t => selectedTeacherIds.includes(t.id))}
                                                    onChange={e => setSelectedTeacherIds(e.target.checked ? filteredTeachers.map(t => t.id) : [])}
                                                    className="rounded text-primary-600"
                                                />
                                            </th>
                                            <th className="p-3.5">المعلم</th>
                                            <th className="p-3.5">المراحل والمواد</th>
                                            <th className="p-3.5">المشرفون والمدراء المباشرون</th>
                                            <th className="p-3.5">حالة التغطية</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {filteredTeachers.map(t => (
                                            <tr key={t.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                                <td className="p-3.5">
                                                    <input
                                                        type="checkbox"
                                                        checked={selectedTeacherIds.includes(t.id)}
                                                        onChange={() => setSelectedTeacherIds(prev => prev.includes(t.id) ? prev.filter(id => id !== t.id) : [...prev, t.id])}
                                                        className="rounded text-primary-600"
                                                    />
                                                </td>
                                                <td className="p-3.5">
                                                    <div className="font-black text-slate-900 dark:text-white">{t.name}</div>
                                                    <div className="text-[11px] text-slate-400">{t.department_name}</div>
                                                </td>
                                                <td className="p-3.5">
                                                    <div className="flex flex-wrap gap-1">
                                                        {(t.section_names || []).map((sn, i) => (
                                                            <span key={i} className="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 text-[10px] font-bold">{sn}</span>
                                                        ))}
                                                        {(t.subject_names || []).slice(0, 3).map((subn, i) => (
                                                            <span key={i} className="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-bold">{subn}</span>
                                                        ))}
                                                    </div>
                                                </td>
                                                <td className="p-3.5">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {(t.managers || []).map(m => (
                                                            <span key={m.employee_id} className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[11px] font-bold border ${m.is_admin_supervisor ? 'bg-teal-50 text-teal-800 border-teal-200' : 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300'}`}>
                                                                {m.is_primary && <Star size={10} className="fill-amber-500 text-amber-500" />}
                                                                <span>{m.name}</span>
                                                                <span className="text-[10px] opacity-70">({m.role_name})</span>
                                                            </span>
                                                        ))}
                                                        {(t.managers || []).length === 0 && <span className="text-slate-400 font-semibold">— لا يوجد إسناد مباشر —</span>}
                                                    </div>
                                                </td>
                                                <td className="p-3.5">
                                                    {t.has_admin_supervisor ? (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-black">
                                                            <CheckCircle2 size={12} /> مشرف مباشر
                                                        </span>
                                                    ) : t.covered_via_section ? (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-black">
                                                            <Layers size={12} /> مغطى بالمرحلة
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-amber-50 text-amber-700 border border-amber-200 text-[11px] font-black">
                                                            <AlertTriangle size={12} /> بدون مشرف إداري
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* Tab 4: Custom Scoped Roles */}
                {activeTab === 'custom' && (
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        {customSupervisors.map(cs => (
                            <CustomSupervisorCard
                                key={cs.id}
                                supervisor={cs}
                                sections={sections}
                                subjects={subjects}
                                primaryManagerCandidates={primaryManagerCandidates}
                                onInspect={setInspectUserId}
                                onPickTeachers={setPickerSupervisor}
                            />
                        ))}
                    </div>
                )}

                <AdminSupervisorPickerModal
                    supervisor={pickerSupervisor}
                    teachers={teachers}
                    sections={sections}
                    onClose={() => setPickerSupervisor(null)}
                />

                <ScopeInspectorDrawer
                    userId={inspectUserId}
                    onClose={() => setInspectUserId(null)}
                />

                <AutoAssignModal
                    isOpen={autoAssignOpen}
                    onClose={() => setAutoAssignOpen(false)}
                    branchId={selectedBranchId}
                    semesterId={selectedSemesterId}
                />
            </div>
        </AdminLayout>
    );
}
