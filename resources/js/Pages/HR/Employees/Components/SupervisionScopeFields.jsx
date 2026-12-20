import React from 'react';
import { Layers, BookOpen, Check, ShieldCheck } from 'lucide-react';

export function resolveSupervisionCategory(roleName = '', roleHints = {}) {
    const trimmed = String(roleName || '').trim();
    if (!trimmed) return null;

    // 1. Dynamic DB-driven role config (preferred)
    const dynamicCfg = roleHints?.role_configs?.[trimmed];
    if (dynamicCfg) {
        if (dynamicCfg.supervision_mode === 'scoped') {
            if (dynamicCfg.scope_category === 'academic_leadership') return 'vice_principal';
            if (dynamicCfg.scope_category === 'academic_guidance') return 'academic_mentor';
            if (dynamicCfg.scope_category === 'admin_supervision') return 'admin_supervisor';
            return 'custom';
        }
        if (dynamicCfg.supervision_mode === 'branch_wide' || dynamicCfg.supervision_mode === 'none') {
            return null;
        }
    }

    // 2. Fallback to legacy roleHints arrays
    const vpList = roleHints.vice_principal || [];
    const adminSupList = roleHints.admin_supervisor || [];
    const mentorList = roleHints.academic_mentor || [];

    const isVp = vpList.includes(trimmed)
        || (trimmed.includes('وكيل') && !trimmed.includes('ولي') && !trimmed.includes('طالب'));
    if (isVp) return 'vice_principal';

    if (adminSupList.includes(trimmed)) return 'admin_supervisor';

    if (trimmed.includes('رئيس') && (trimmed.includes('توجيه') || trimmed.includes('توجية'))) {
        return null;
    }

    if (mentorList.includes(trimmed)) return 'academic_mentor';

    return null;
}

export default function SupervisionScopeFields({
    roleName = '',
    roleHints = {},
    sections = [],
    subjects = [],
    selectedSectionIds = [],
    onChangeSections,
    selectedSubjectIds = [],
    onChangeSubjects,
    branchId = '',
}) {
    const category = resolveSupervisionCategory(roleName, roleHints);
    if (!category) return null;

    const visibleSections = sections.filter(s => !branchId || !s.branch_id || String(s.branch_id) === String(branchId));
    const visibleSubjects = subjects.filter(s => !branchId || !s.branch_id || String(s.branch_id) === String(branchId));

    const toggleSection = (secId) => {
        const numId = Number(secId);
        const current = (selectedSectionIds || []).map(Number);
        const next = current.includes(numId)
            ? current.filter(id => id !== numId)
            : [...current, numId];
        onChangeSections?.(next);
    };

    const toggleSubject = (subId) => {
        const numId = Number(subId);
        const current = (selectedSubjectIds || []).map(Number);
        const next = current.includes(numId)
            ? current.filter(id => id !== numId)
            : [...current, numId];
        onChangeSubjects?.(next);
    };

    if (category === 'vice_principal' || category === 'admin_supervisor') {
        const isVp = category === 'vice_principal';
        return (
            <div className="md:col-span-2 p-5 rounded-3xl bg-indigo-50/70 dark:bg-indigo-950/20 border border-indigo-200/80 dark:border-indigo-800/50 space-y-3">
                <div className="flex items-start justify-between gap-3 flex-wrap">
                    <div className="flex items-center gap-2">
                        <Layers size={18} className="text-indigo-600 dark:text-indigo-400" />
                        <span className="text-sm font-black text-indigo-950 dark:text-indigo-200">
                            {isVp ? 'نطاق القسم/المراحل للوكيل (القسم الأساسي / الثانوي)' : 'نطاق المرحلة للمشرف الإداري (اختياري)'}
                        </span>
                    </div>
                    <span className="text-[11px] font-bold text-indigo-700/80 dark:text-indigo-300/80">
                        {isVp
                            ? 'اتركه فارغاً إذا كان وكيلاً عاماً، أو حدد قسمه لفصل الأساسي عن الثانوية'
                            : 'يربط معلمي هذه المرحلة تلقائياً بالإضافة إلى معلميه المسندين'}
                    </span>
                </div>

                <div className="flex flex-wrap gap-2">
                    {visibleSections.map(sec => {
                        const active = (selectedSectionIds || []).map(Number).includes(Number(sec.id));
                        return (
                            <button
                                key={sec.id}
                                type="button"
                                onClick={() => toggleSection(sec.id)}
                                className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-2xl text-xs font-black border transition-all ${
                                    active
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                        : 'bg-white dark:bg-dark-900 text-dark-700 dark:text-dark-200 border-indigo-200 dark:border-dark-700 hover:border-indigo-400'
                                }`}
                            >
                                {active ? <Check size={14} /> : <ShieldCheck size={13} className="text-indigo-400" />}
                                <span>{sec.name}</span>
                            </button>
                        );
                    })}
                    {visibleSections.length === 0 && (
                        <p className="text-xs font-bold text-dark-400">لا توجد مراحل مسجلة في هذا الفرع.</p>
                    )}
                </div>
            </div>
        );
    }

    return (
        <div className="md:col-span-2 p-5 rounded-3xl bg-blue-50/70 dark:bg-blue-950/20 border border-blue-200/80 dark:border-blue-800/50 space-y-3">
            <div className="flex items-start justify-between gap-3 flex-wrap">
                <div className="flex items-center gap-2">
                    <BookOpen size={18} className="text-blue-600 dark:text-blue-400" />
                    <span className="text-sm font-black text-blue-950 dark:text-blue-200">
                        المواد الدراسية المسندة لتوجيه الموجه
                    </span>
                </div>
                <span className="text-[11px] font-bold text-blue-700/80 dark:text-blue-300/80">
                    سيرى الموجه تلقائياً معلمي وتحضيرات وخطط هذه المواد فقط
                </span>
            </div>

            <div className="flex flex-wrap gap-2 max-h-48 overflow-y-auto p-0.5">
                {visibleSubjects.map(sub => {
                    const active = (selectedSubjectIds || []).map(Number).includes(Number(sub.id));
                    return (
                        <button
                            key={sub.id}
                            type="button"
                            onClick={() => toggleSubject(sub.id)}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-2xl text-xs font-bold border transition-all ${
                                active
                                    ? 'bg-blue-600 text-white border-blue-600 shadow-sm'
                                    : 'bg-white dark:bg-dark-900 text-dark-700 dark:text-dark-200 border-blue-200 dark:border-dark-700 hover:border-blue-400'
                            }`}
                        >
                            {active ? <Check size={13} /> : <BookOpen size={12} className="text-blue-400" />}
                            <span>{sub.name}</span>
                        </button>
                    );
                })}
                {visibleSubjects.length === 0 && (
                    <p className="text-xs font-bold text-dark-400">لا توجد مواد دراسية مسجلة في هذا الفرع.</p>
                )}
            </div>
        </div>
    );
}
