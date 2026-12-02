import React, { useState, useEffect, useMemo } from 'react';
import { usePage } from '@inertiajs/react';
import {
    X, Eye, Printer, FileSignature, Briefcase, Target, Scale,
    Layers, ListOrdered, RotateCcw, Award, AlertTriangle, CheckCircle2, Sparkles
} from 'lucide-react';

const EVALUATOR_ROLE_LABELS = {
    all: 'الجميع',
    manager: 'المدير المباشر',
    supervisor: 'الموجه',
    hr: 'الموارد البشرية',
    committee: 'عضو لجنة',
};

const getEvaluatorRoleLabel = (roleVal, jobGrades = []) => {
    if (!roleVal || roleVal === 'all') return 'الجميع';
    const matchedGrade = Array.isArray(jobGrades)
        ? jobGrades.find(g => String(g.id) === String(roleVal) || g.name === roleVal)
        : null;
    if (matchedGrade) return matchedGrade.name;
    return EVALUATOR_ROLE_LABELS[roleVal] || roleVal;
};

const getGradeBadge = (pct) => {
    if (pct >= 90) return { label: 'ممتاز', cls: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/30' };
    if (pct >= 80) return { label: 'جيد جداً', cls: 'bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300 border-sky-200 dark:border-sky-500/30' };
    if (pct >= 70) return { label: 'جيد', cls: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/30' };
    if (pct >= 60) return { label: 'مقبول', cls: 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300 border-amber-200 dark:border-amber-500/30' };
    return { label: 'ضعيف', cls: 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 border-rose-200 dark:border-rose-500/30' };
};

export default function PreviewTemplateModal({ template, jobGrades = [], onClose }) {
    const { reportDesign, auth } = usePage().props;
    const [mode, setMode] = useState('interactive'); // 'interactive' | 'printable'
    const [groupByCategory, setGroupByCategory] = useState(false);
    const [trialScores, setTrialScores] = useState({});

    useEffect(() => {
        if (!template) return;
        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (e) => {
            if (e.key === 'Escape') onClose();
        };
        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = prevOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [template, onClose]);

    useEffect(() => {
        setTrialScores({});
    }, [template]);

    const kpis = useMemo(() => (Array.isArray(template?.kpis) ? template.kpis : []), [template]);

    const totalWeight = useMemo(
        () => kpis.reduce((sum, kpi) => sum + (Number(kpi.weight) || 0), 0),
        [kpis]
    );

    const hasTrialInput = Object.keys(trialScores).length > 0;

    const trialSummary = useMemo(() => {
        if (!hasTrialInput || totalWeight <= 0) {
            return { sum: 0, pct: 0, grade: null };
        }
        const sum = kpis.reduce((acc, kpi, idx) => {
            const key = kpi.id ?? `idx-${idx}`;
            const maxW = Number(kpi.weight) || 0;
            const val = trialScores[key] !== undefined ? Number(trialScores[key]) : maxW;
            return acc + Math.min(Math.max(val, 0), maxW);
        }, 0);
        const pct = Math.round((sum / totalWeight) * 1000) / 10;
        return { sum, pct, grade: getGradeBadge(pct) };
    }, [hasTrialInput, kpis, trialScores, totalWeight]);

    const groupedKpis = useMemo(() => {
        const groups = {};
        kpis.forEach((kpi, idx) => {
            const cat = (kpi.category || '').trim() || 'معايير عامة';
            if (!groups[cat]) groups[cat] = [];
            groups[cat].push({ kpi, idx });
        });
        return Object.entries(groups);
    }, [kpis]);

    if (!template) return null;

    const jobGradeName =
        template.job_grade?.name ||
        (Array.isArray(jobGrades) ? jobGrades.find(g => String(g.id) === String(template.job_grade_id))?.name : null) ||
        'عام لجميع الموظفين';

    const brandColor = reportDesign?.default_brand_color || '#6B9B37';
    const republic = reportDesign?.republic || 'الجمهورية اليمنية';
    const ministry = reportDesign?.ministry || 'وزارة التربية والتعليم والبحث العلمي';
    const schoolName = reportDesign?.school_name || 'مدارس القيم الأهلية';
    const branchName = reportDesign?.branch_name || auth?.user?.branch?.name || 'المركز الرئيسي';
    const departmentName = reportDesign?.department_name || 'إدارة الموارد البشرية';
    const logoSrc = reportDesign?.logo ? `/storage/${reportDesign.logo}` : '/images/logo.png';
    const stampSrc = reportDesign?.stamp_image ? `/storage/${reportDesign.stamp_image}` : null;
    const showHeader = reportDesign?.show_header ?? true;
    const showFooter = reportDesign?.show_footer ?? true;
    const showSignatures = reportDesign?.show_signatures ?? true;
    const showStamp = reportDesign?.show_stamp ?? true;
    const footerNotice = reportDesign?.footer_notice || 'وثيقة رسمية صادرة آلياً من نظام مدارك الذكي - مدارس القيم الأهلية';

    const handleScoreChange = (key, maxWeight, rawVal) => {
        const num = rawVal === '' ? 0 : Math.min(Math.max(Number(rawVal) || 0, 0), maxWeight);
        setTrialScores(prev => ({ ...prev, [key]: num }));
    };

    const fillPerfectTrial = () => {
        const next = {};
        kpis.forEach((kpi, idx) => {
            const key = kpi.id ?? `idx-${idx}`;
            next[key] = Number(kpi.weight) || 0;
        });
        setTrialScores(next);
    };

    const renderKpiItem = (kpi, idx) => {
        const key = kpi.id ?? `idx-${idx}`;
        const maxW = Number(kpi.weight) || 0;
        const currentScore = trialScores[key] !== undefined ? trialScores[key] : '';
        const roles = Array.isArray(kpi.evaluator_roles) && kpi.evaluator_roles.length > 0 ? kpi.evaluator_roles : ['all'];
        const rolesText = roles.includes('all')
            ? 'الجميع'
            : roles.map(r => getEvaluatorRoleLabel(r, jobGrades)).join('، ');

        return (
            <div
                key={key}
                className="bg-white dark:bg-slate-900/70 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 space-y-3 hover:border-primary-300/70 dark:hover:border-primary-500/30 transition-colors"
            >
                <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                    <div className="flex items-start gap-3 flex-1 min-w-0">
                        <span className="w-7 h-7 rounded-xl bg-gradient-to-br from-primary-100 to-primary-50 dark:from-primary-500/20 dark:to-primary-500/10 flex items-center justify-center text-xs font-black text-primary-600 dark:text-primary-400 shrink-0 mt-0.5">
                            {idx + 1}
                        </span>
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <p className="text-sm font-bold text-slate-800 dark:text-white leading-relaxed">
                                {kpi.name || 'معيار بدون عنوان'}
                            </p>
                            {kpi.description && (
                                <p className="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                                    {kpi.description}
                                </p>
                            )}
                            <div className="flex flex-wrap items-center gap-1.5">
                                {kpi.category && (
                                    <span className="px-2.5 py-0.5 rounded-lg bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-[11px] font-bold">
                                        {kpi.category}
                                    </span>
                                )}
                                <span className="px-2.5 py-0.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold">
                                    يقيّمه: {rolesText}
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Trial Scoring Control */}
                    <div className="flex items-center gap-3 sm:w-56 shrink-0 bg-slate-50 dark:bg-slate-950/60 border border-slate-200/70 dark:border-slate-800 rounded-xl px-3 py-2">
                        <div className="flex-1">
                            <div className="flex items-center justify-between text-[10px] font-bold text-slate-400 mb-1">
                                <span>تجربة التقييم</span>
                                <span className="font-mono text-slate-600 dark:text-slate-300">من {maxW}</span>
                            </div>
                            <input
                                type="range"
                                min="0"
                                max={maxW}
                                step="0.5"
                                value={currentScore === '' ? 0 : currentScore}
                                onChange={(e) => handleScoreChange(key, maxW, e.target.value)}
                                className="w-full h-1.5 bg-slate-200 dark:bg-slate-800 rounded-lg appearance-none cursor-pointer accent-primary-600"
                            />
                        </div>
                        <input
                            type="number"
                            min="0"
                            max={maxW}
                            step="0.5"
                            placeholder="0"
                            value={currentScore}
                            onChange={(e) => handleScoreChange(key, maxW, e.target.value)}
                            className="w-14 text-center font-mono text-sm font-black bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg py-1 text-slate-800 dark:text-white focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>
                </div>
            </div>
        );
    };

    return (
        <div className="fixed inset-0 z-[70] flex items-center justify-center p-2 sm:p-5 print:static print:p-0 print:block">
            {/* Backdrop */}
            <div
                className="absolute inset-0 bg-slate-950/60 backdrop-blur-md print:hidden"
                onClick={onClose}
            />

            {/* Modal Container */}
            <div className="relative z-10 w-full max-w-5xl max-h-[92vh] bg-slate-50 dark:bg-[#0f1720] rounded-3xl shadow-2xl border border-white/20 dark:border-slate-800 flex flex-col overflow-hidden print:max-w-none print:max-h-none print:rounded-none print:border-none print:shadow-none print:bg-white">
                {/* Top Header */}
                <div className="px-4 sm:px-6 py-4 bg-white dark:bg-[#121820] border-b border-slate-200/80 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3 shrink-0 print:hidden">
                    <div className="flex items-start gap-3 min-w-0">
                        <div className="w-10 h-10 rounded-2xl bg-gradient-to-br from-primary-500 to-primary-600 text-white flex items-center justify-center shadow-md shadow-primary-500/20 shrink-0">
                            <Eye size={20} />
                        </div>
                        <div className="min-w-0">
                            <h3 className="text-base sm:text-lg font-black text-slate-900 dark:text-white truncate">
                                معاينة: {template.title || 'قالب تقييم'}
                            </h3>
                            <div className="flex flex-wrap items-center gap-2 mt-1">
                                <span className="inline-flex items-center gap-1 text-[11px] font-bold text-slate-500 dark:text-slate-400">
                                    <Briefcase size={12} /> {jobGradeName}
                                </span>
                                <span className="inline-flex items-center gap-1 text-[11px] font-bold text-primary-600 dark:text-primary-400">
                                    <Target size={12} /> {kpis.length} معياراً
                                </span>
                                <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-black border ${
                                    totalWeight === 100
                                        ? 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-500/20'
                                        : 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/20'
                                }`}>
                                    <Scale size={11} /> مجموع الأوزان: {totalWeight}
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Mode Switcher & Close */}
                    <div className="flex flex-wrap items-center justify-between md:justify-end gap-2">
                        <div className="flex bg-slate-100 dark:bg-slate-800/80 p-1 rounded-2xl border border-slate-200/70 dark:border-slate-700">
                            <button
                                type="button"
                                onClick={() => setMode('interactive')}
                                className={`flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-black transition-all ${
                                    mode === 'interactive'
                                        ? 'bg-white dark:bg-slate-900 text-primary-600 dark:text-primary-400 shadow-sm'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                <Sparkles size={13} />
                                <span>معاينة تفاعلية</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => setMode('printable')}
                                className={`flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-black transition-all ${
                                    mode === 'printable'
                                        ? 'bg-white dark:bg-slate-900 text-primary-600 dark:text-primary-400 shadow-sm'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                <Printer size={13} />
                                <span>نموذج الطباعة الرسمي</span>
                            </button>
                        </div>

                        {mode === 'printable' && (
                            <button
                                type="button"
                                onClick={() => window.print()}
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 dark:bg-primary-600 hover:bg-slate-800 dark:hover:bg-primary-500 text-white text-xs font-black shadow-sm transition-all active:scale-95"
                            >
                                <Printer size={14} />
                                <span>طباعة النموذج الفارغ</span>
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={onClose}
                            className="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-rose-100 dark:hover:bg-rose-500/15 flex items-center justify-center text-slate-500 hover:text-rose-600 transition-colors"
                            title="إغلاق"
                        >
                            <X size={18} />
                        </button>
                    </div>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto custom-scrollbar p-4 sm:p-6 print:overflow-visible print:p-0">
                    {kpis.length === 0 ? (
                        <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-12 text-center">
                            <FileSignature size={36} className="mx-auto text-slate-300 dark:text-slate-600 mb-3" />
                            <p className="text-sm font-bold text-slate-600 dark:text-slate-300">لا توجد معايير أداء مضافة في هذا القالب بعد.</p>
                        </div>
                    ) : mode === 'interactive' ? (
                        <div className="space-y-5">
                            {/* Summary & Live Trial Calculator Strip */}
                            <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                                <div className="lg:col-span-2 bg-white dark:bg-slate-900/70 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 flex flex-col justify-between gap-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-extrabold ${
                                            template.is_active !== false
                                                ? 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-500'
                                        }`}>
                                            <CheckCircle2 size={13} />
                                            {template.is_active !== false ? 'قالب مُفعّل' : 'قالب مُعطّل'}
                                        </span>
                                        {totalWeight !== 100 && (
                                            <span className="inline-flex items-center gap-1.5 text-xs font-bold text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-500/10 px-3 py-1 rounded-xl border border-amber-200/70 dark:border-amber-500/20">
                                                <AlertTriangle size={13} />
                                                ملاحظة: مجموع الأوزان الحالي ({totalWeight}) يختلف عن 100
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                                        {template.description || 'استخدم شريط التجربة بجانب كل معيار لمحاكاة احتساب الدرجة النهائية والتقدير دون حفظ أي بيانات.'}
                                    </p>
                                    <div className="flex flex-wrap items-center gap-2 pt-1">
                                        <button
                                            type="button"
                                            onClick={() => setGroupByCategory(!groupByCategory)}
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                                        >
                                            {groupByCategory ? <ListOrdered size={14} /> : <Layers size={14} />}
                                            <span>{groupByCategory ? 'عرض كقائمة مرقمة (1 .. ' + kpis.length + ')' : 'تجميع حسب التصنيف'}</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={fillPerfectTrial}
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-primary-50 dark:bg-primary-500/10 hover:bg-primary-100 dark:hover:bg-primary-500/20 text-primary-700 dark:text-primary-300 text-xs font-bold transition-colors"
                                        >
                                            <Award size={14} />
                                            <span>تعبئة الدرجة الكاملة للتجربة</span>
                                        </button>
                                        {hasTrialInput && (
                                            <button
                                                type="button"
                                                onClick={() => setTrialScores({})}
                                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-50 dark:bg-rose-500/10 hover:bg-rose-100 text-rose-600 dark:text-rose-400 text-xs font-bold transition-colors"
                                            >
                                                <RotateCcw size={13} />
                                                <span>تصفير التجربة</span>
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {/* Live Score Box */}
                                <div className="bg-gradient-to-br from-slate-900 to-slate-800 dark:from-[#121820] dark:to-slate-900 text-white rounded-2xl p-4 flex flex-col justify-between border border-slate-700/60">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-bold text-slate-300">حاسبة المعاينة التجريبية</span>
                                        {trialSummary.grade && (
                                            <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-black border ${trialSummary.grade.cls}`}>
                                                {trialSummary.grade.label}
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex items-baseline gap-2 my-2">
                                        <span className="text-3xl font-black font-mono text-primary-400">
                                            {hasTrialInput ? trialSummary.sum : 0}
                                        </span>
                                        <span className="text-sm font-bold text-slate-400 font-mono">/ {totalWeight}</span>
                                        <span className="mr-auto text-lg font-black font-mono text-white">
                                            {hasTrialInput ? `${trialSummary.pct}%` : '0%'}
                                        </span>
                                    </div>
                                    <div className="w-full h-2 bg-slate-700/70 rounded-full overflow-hidden">
                                        <div
                                            className="h-full bg-gradient-to-r from-primary-400 to-emerald-400 transition-all duration-300"
                                            style={{ width: `${Math.min(trialSummary.pct, 100)}%` }}
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* KPIs List */}
                            {groupByCategory ? (
                                <div className="space-y-5">
                                    {groupedKpis.map(([category, items]) => {
                                        const catWeight = items.reduce((s, x) => s + (Number(x.kpi.weight) || 0), 0);
                                        return (
                                            <div key={category} className="space-y-2.5">
                                                <div className="flex items-center justify-between px-2">
                                                    <h4 className="text-sm font-black text-slate-700 dark:text-slate-200 flex items-center gap-2">
                                                        <span className="w-2 h-2 rounded-full bg-primary-500" />
                                                        {category} ({items.length})
                                                    </h4>
                                                    <span className="text-xs font-bold text-slate-400 font-mono">الوزن: {catWeight}</span>
                                                </div>
                                                <div className="space-y-2.5">
                                                    {items.map(({ kpi, idx }) => renderKpiItem(kpi, idx))}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <div className="space-y-2.5">
                                    {kpis.map((kpi, idx) => renderKpiItem(kpi, idx))}
                                </div>
                            )}
                        </div>
                    ) : (
                        /* Official Printable Form Mode */
                        <div className="overflow-x-auto print:overflow-visible">
                            <div
                                id="appraisal-template-print-sheet"
                                className="mx-auto bg-white text-slate-900 w-full max-w-[210mm] rounded-2xl border border-slate-200 shadow-lg p-5 sm:p-8 print:shadow-none print:border-none print:rounded-none print:p-4"
                            >
                                {/* Official Header */}
                                {showHeader && (
                                    <div className="relative mb-5 pb-4 border-b-2" style={{ borderColor: brandColor }}>
                                        <div className="h-1.5 w-full mb-3 rounded-full" style={{ backgroundColor: brandColor }} />
                                        <div className="flex flex-col sm:flex-row print:flex-row items-center sm:items-start justify-between gap-4">
                                            <div className="text-center sm:text-right print:text-right sm:w-[38%] print:w-[38%] space-y-0.5">
                                                <p className="text-[11px] font-black text-slate-700">{republic}</p>
                                                <p className="text-[11px] font-bold text-slate-600">{ministry}</p>
                                                <h2 className="text-base font-black text-slate-900 pt-0.5">{schoolName}</h2>
                                                <p className="text-[11px] font-semibold text-slate-500">{branchName} • {departmentName}</p>
                                            </div>

                                            <div className="flex justify-center sm:w-[24%] print:w-[24%]">
                                                <img
                                                    src={logoSrc}
                                                    alt="شعار المدرسة"
                                                    className="h-16 w-16 object-contain"
                                                    onError={(e) => { e.target.onerror = null; e.target.src = '/images/school_logo.png'; }}
                                                />
                                            </div>

                                            <div className="w-full sm:w-[38%] print:w-[38%] border border-slate-300 rounded-xl p-2.5 text-[11px] space-y-1 bg-slate-50/70 print:bg-transparent">
                                                <div className="flex justify-between font-bold">
                                                    <span className="text-slate-500">نوع النموذج:</span>
                                                    <span className="text-slate-900">{jobGradeName}</span>
                                                </div>
                                                <div className="flex justify-between font-bold">
                                                    <span className="text-slate-500">عدد المعايير:</span>
                                                    <span className="font-mono text-slate-900">{kpis.length}</span>
                                                </div>
                                                <div className="flex justify-between font-bold">
                                                    <span className="text-slate-500">الدرجة الكلية:</span>
                                                    <span className="font-mono text-slate-900">{totalWeight}</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div className="mt-4 text-center py-2 px-4 rounded-xl border-2" style={{ borderColor: brandColor }}>
                                            <h1 className="text-base sm:text-lg font-black text-slate-900">
                                                {template.title}
                                            </h1>
                                        </div>
                                    </div>
                                )}

                                {/* Blank Employee Info Strip */}
                                <div className="grid grid-cols-1 sm:grid-cols-3 print:grid-cols-3 gap-3 mb-4 text-xs font-bold border border-slate-300 rounded-xl p-3 bg-slate-50/50 print:bg-transparent">
                                    <div>الاسم: ....................................</div>
                                    <div>الدرجة الوظيفية: {jobGradeName}</div>
                                    <div>الشهر / الفترة: ........................</div>
                                </div>

                                {/* Official Criteria Table */}
                                <div className="overflow-x-auto print:overflow-visible">
                                    <table className="w-full min-w-[540px] print:min-w-0 text-right border-collapse text-xs">
                                        <thead>
                                            <tr className="text-white" style={{ backgroundColor: brandColor }}>
                                                <th className="border border-slate-400 px-2 py-2.5 text-center w-10">م</th>
                                                <th className="border border-slate-400 px-3 py-2.5">المعايير</th>
                                                <th className="border border-slate-400 px-2 py-2.5 text-center w-28">التصنيف</th>
                                                <th className="border border-slate-400 px-2 py-2.5 text-center w-16">الدرجة</th>
                                                <th className="border border-slate-400 px-2 py-2.5 text-center w-20">التقييم</th>
                                                <th className="border border-slate-400 px-2 py-2.5 text-center w-28">ملاحظات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {kpis.map((kpi, idx) => (
                                                <tr key={kpi.id ?? idx} className={idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/60'}>
                                                    <td className="border border-slate-300 px-2 py-2 text-center font-bold font-mono">{idx + 1}</td>
                                                    <td className="border border-slate-300 px-3 py-2 font-semibold text-slate-800 leading-relaxed">
                                                        {kpi.name}
                                                        {kpi.description && (
                                                            <div className="text-[10px] text-slate-500 font-normal mt-0.5">{kpi.description}</div>
                                                        )}
                                                    </td>
                                                    <td className="border border-slate-300 px-2 py-2 text-center text-[11px] text-slate-600 font-bold">
                                                        {kpi.category || '-'}
                                                    </td>
                                                    <td className="border border-slate-300 px-2 py-2 text-center font-black font-mono">{kpi.weight}</td>
                                                    <td className="border border-slate-300 px-2 py-2 text-center"></td>
                                                    <td className="border border-slate-300 px-2 py-2"></td>
                                                </tr>
                                            ))}
                                            <tr className="bg-slate-100 font-black">
                                                <td colSpan={3} className="border border-slate-400 px-3 py-2.5 text-center text-sm">المجموع</td>
                                                <td className="border border-slate-400 px-2 py-2.5 text-center font-mono text-sm">{totalWeight}</td>
                                                <td className="border border-slate-400 px-2 py-2.5"></td>
                                                <td className="border border-slate-400 px-2 py-2.5"></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                {/* Strengths & Improvements */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 print:grid-cols-2 gap-3 mt-4 text-xs">
                                    <div className="border border-slate-300 rounded-xl p-3 min-h-[75px]">
                                        <span className="font-black text-slate-700 block mb-1">أهم الإيجابيات:</span>
                                    </div>
                                    <div className="border border-slate-300 rounded-xl p-3 min-h-[75px]">
                                        <span className="font-black text-slate-700 block mb-1">التحسينات المقترحة:</span>
                                    </div>
                                </div>

                                {/* Footer & Signatures */}
                                {showFooter && (
                                    <div className="mt-6 pt-4 border-t border-slate-200">
                                        {showSignatures && (
                                            <div className="grid grid-cols-1 sm:grid-cols-3 print:grid-cols-3 gap-3 text-center text-[11px] mb-4">
                                                <div className="border border-slate-300 rounded-xl p-2.5 min-h-[65px] flex flex-col justify-between">
                                                    <span className="font-bold text-slate-700 border-b border-slate-200 pb-1">المقيّم المباشر</span>
                                                    <span className="text-[10px] text-slate-400">التوقيع: ................</span>
                                                </div>
                                                <div className="border border-slate-300 rounded-xl p-2.5 min-h-[65px] flex flex-col justify-between">
                                                    <span className="font-bold text-slate-700 border-b border-slate-200 pb-1">الموارد البشرية</span>
                                                    <span className="text-[10px] text-slate-400">التوقيع: ................</span>
                                                </div>
                                                <div className="border border-slate-300 rounded-xl p-2.5 min-h-[65px] flex flex-col justify-between relative overflow-hidden">
                                                    <span className="font-bold text-slate-700 border-b border-slate-200 pb-1">اعتماد الإدارة</span>
                                                    {showStamp && stampSrc ? (
                                                        <img src={stampSrc} alt="الختم" className="h-10 mx-auto object-contain opacity-80" />
                                                    ) : (
                                                        <span className="text-[10px] text-slate-400">الختم والتوقيع: ................</span>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                        <div className="text-center text-[10px] text-slate-500 font-semibold">{footerNotice}</div>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            <style>{`
                @media print {
                    body * {
                        visibility: hidden !important;
                    }
                    #appraisal-template-print-sheet,
                    #appraisal-template-print-sheet * {
                        visibility: visible !important;
                    }
                    #appraisal-template-print-sheet {
                        position: fixed !important;
                        top: 0 !important;
                        left: 0 !important;
                        right: 0 !important;
                        width: 100% !important;
                        max-width: 100% !important;
                        margin: 0 !important;
                        padding: 12mm !important;
                        background: #ffffff !important;
                        box-shadow: none !important;
                    }
                    * {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                }
            `}</style>
        </div>
    );
}
