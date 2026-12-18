import React, { useState, useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import ScopeBadge from '@/Components/ScopeBadge';
import { Head, Link, router } from '@inertiajs/react';
import {
    Star, Users, GraduationCap, FileCheck2, ClipboardCheck,
    Printer, Settings, Sliders, ListChecks, Edit3, Info,
    Search, RotateCcw, CheckCircle2, AlertTriangle, TrendingUp, Award
} from 'lucide-react';
import { CriteriaModal, EntrySettingsModal, GeneralSettingsModal } from './EvaluationModals';

const RATING_BADGES = {
    4: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
    3: 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30',
    2: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
    1: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
};

const RATE_FILTER_OPTIONS = [
    { value: 'all', label: 'النسبة (الكل)' },
    { value: '0', label: '0%' },
    { value: 'lt50', label: 'أقل من 50%' },
    { value: '50_99', label: 'من 50% إلى 99%' },
    { value: '100', label: '100%' },
];

function StackedDistributionBar({ p4 = 0, p3 = 0, p2 = 0, p1 = 0 }) {
    const total = Number(p4) + Number(p3) + Number(p2) + Number(p1);
    if (total <= 0) {
        return <div className="h-1.5 w-full rounded-full bg-slate-100 dark:bg-slate-800" />;
    }
    return (
        <div className="h-1.5 w-full rounded-full overflow-hidden flex bg-slate-100 dark:bg-slate-800">
            {p4 > 0 && <div className="bg-emerald-500 h-full transition-all" style={{ width: `${p4}%` }} />}
            {p3 > 0 && <div className="bg-blue-500 h-full transition-all" style={{ width: `${p3}%` }} />}
            {p2 > 0 && <div className="bg-amber-500 h-full transition-all" style={{ width: `${p2}%` }} />}
            {p1 > 0 && <div className="bg-rose-500 h-full transition-all" style={{ width: `${p1}%` }} />}
        </div>
    );
}

function RateProgressCell({ percentage }) {
    const pct = Number(percentage) || 0;
    const barColor = pct >= 80 ? 'bg-primary-600' : pct > 0 ? 'bg-amber-500' : 'bg-accent-500';
    const badgeColor = pct >= 80
        ? 'bg-primary-50 text-primary-700 border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/30'
        : pct > 0
            ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30'
            : 'bg-accent-50 text-accent-600 border-accent-200 dark:bg-accent-500/15 dark:text-accent-400 dark:border-accent-500/30';

    return (
        <div className="flex flex-col items-center gap-1.5 min-w-[104px]">
            <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-black border ${badgeColor}`}>
                {pct}%
            </span>
            <div className="w-full max-w-[104px] h-2 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                <div
                    className={`h-full rounded-full transition-all duration-500 ${barColor}`}
                    style={{ width: `${pct === 0 ? 0 : Math.max(pct, 4)}%` }}
                />
            </div>
        </div>
    );
}

function UploadComplianceHeader({ icon: Icon, title, subtitle, totals }) {
    const pct = totals.pct || 0;
    return (
        <div className="px-6 py-4 bg-gradient-to-l from-primary-50/70 via-white to-slate-50/60 dark:from-primary-500/10 dark:via-[#121820] dark:to-[#121820] border-b border-slate-200/80 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-2xl bg-primary-100 dark:bg-primary-500/20 text-primary-700 dark:text-primary-300 flex items-center justify-center shrink-0 border border-primary-200/70 dark:border-primary-500/30">
                    <Icon size={20} />
                </div>
                <div>
                    <h3 className="text-sm md:text-base font-black text-dark-900 dark:text-white">{title}</h3>
                    <p className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">{subtitle}</p>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/30 text-[11px] font-black">
                    <span className="w-2 h-2 rounded-full bg-primary-600" />
                    مكتمل 100%: {totals.fullCount}
                </span>
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30 text-[11px] font-black">
                    <span className="w-2 h-2 rounded-full bg-amber-500" />
                    جزئي: {totals.partialCount}
                </span>
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-accent-50 text-accent-600 border border-accent-200 dark:bg-accent-500/15 dark:text-accent-400 dark:border-accent-500/30 text-[11px] font-black">
                    <span className="w-2 h-2 rounded-full bg-accent-500" />
                    لم يرفع 0%: {totals.zeroCount}
                </span>
                <div className="flex items-center gap-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5">
                    <span className="text-[10px] font-bold text-slate-500">الإنجاز العام</span>
                    <div className="w-16 h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                        <div
                            className={`h-full rounded-full ${pct >= 80 ? 'bg-primary-600' : pct > 0 ? 'bg-amber-500' : 'bg-accent-500'}`}
                            style={{ width: `${pct === 0 ? 0 : Math.max(pct, 6)}%` }}
                        />
                    </div>
                    <span className="text-[11px] font-black text-dark-900 dark:text-white">{pct}%</span>
                </div>
            </div>
        </div>
    );
}

export default function EvaluationsIndex({
    auth,
    activeTab: initialTab = 'teacher_evals',
    teacherEvalRows = [],
    gradeDistributions = [],
    detailedStudents = [],
    studentUploadRows = [],
    teacherUploadRows = [],
    teacherCriteria = [],
    studentCriteria = [],
    allCriteria = [],
    settings = {},
    periodOptions = [],
    teachers = [],
    supervisors = [],
    hideSupervisorFilter = false,
    grades = [],
    subjects = [],
    filters = {},
}) {
    const [activeTab, setActiveTab] = useState(initialTab);
    const [quickSearch, setQuickSearch] = useState('');
    const [filterState, setFilterState] = useState({
        period_key: filters.period_key || 'all',
        teacher_id: filters.teacher_id || '',
        supervisor_id: filters.supervisor_id || '',
        incomplete_only: Boolean(filters.incomplete_only),
        grade_id: filters.grade_id || '',
        division_id: filters.division_id || '',
        subject_id: filters.subject_id || '',
        rate_filter: filters.rate_filter || 'all',
    });

    const [isCriteriaOpen, setIsCriteriaOpen] = useState(false);
    const [isEntrySettingsOpen, setIsEntrySettingsOpen] = useState(false);
    const [isGeneralSettingsOpen, setIsGeneralSettingsOpen] = useState(false);

    const permissions = auth?.permissions || [];
    const roleName = auth?.role?.name || '';
    const isAdminRole = ['مدير النظام', 'مدير الفرع', 'مدير فرع', 'رئيس مجلس الإدارة', 'رئيس مجلس الأدارة'].includes(roleName);
    const isAdminSupervisorRole = ['اداري', 'إداري', 'مشرف إداري', 'مشرف اداري'].includes(roleName);
    const canManageCriteria = isAdminRole || permissions.includes('إدارة معايير التقييم');
    const canManageSettings = isAdminRole || permissions.includes('إدارة إعدادات التقييم');
    const canEnterTeachers = isAdminRole || isAdminSupervisorRole || permissions.includes('إدخال تقييم المعلمين');
    const canEnterStudents = isAdminRole || isAdminSupervisorRole || roleName.includes('معلم') || roleName === 'Teacher' || permissions.includes('إدخال تقييم الطلاب');
    const canPrint = isAdminRole || isAdminSupervisorRole || permissions.includes('طباعة تقارير التقييم');

    const ratingLabels = settings?.rating_labels || { 4: 'ممتاز', 3: 'جيد جداً', 2: 'جيد', 1: 'ضعيف' };

    const selectedGradeObj = grades.find((g) => String(g.id) === String(filterState.grade_id));
    const divisionsList = selectedGradeObj?.divisions || [];

    const applyFilterChange = (patch, nextTab = activeTab) => {
        const merged = { ...filterState, ...patch };
        setFilterState(merged);
        router.get(
            route('academic.evaluations.index'),
            {
                ...merged,
                tab: nextTab,
                incomplete_only: merged.incomplete_only ? 1 : 0,
            },
            { preserveState: true, preserveScroll: true }
        );
    };

    const resetAllFilters = () => {
        setQuickSearch('');
        const cleared = {
            period_key: 'all',
            teacher_id: '',
            supervisor_id: '',
            incomplete_only: false,
            grade_id: '',
            division_id: '',
            subject_id: '',
            rate_filter: 'all',
        };
        setFilterState(cleared);
        router.get(route('academic.evaluations.index'), { tab: activeTab, period_key: 'all' }, { preserveState: true, preserveScroll: true });
    };

    const hasActiveFilters = Boolean(
        quickSearch.trim() !== ''
        || filterState.period_key !== 'all'
        || filterState.teacher_id
        || filterState.supervisor_id
        || filterState.incomplete_only
        || filterState.grade_id
        || filterState.division_id
        || filterState.subject_id
        || (filterState.rate_filter && filterState.rate_filter !== 'all')
    );

    const handleTabSwitch = (nextTab) => {
        setActiveTab(nextTab);
        setQuickSearch('');
        applyFilterChange({}, nextTab);
    };

    const getPrintUrl = () => {
        const params = new URLSearchParams({
            tab: activeTab,
            period_key: filterState.period_key || 'all',
            teacher_id: filterState.teacher_id || '',
            supervisor_id: filterState.supervisor_id || '',
            incomplete_only: filterState.incomplete_only ? '1' : '0',
            grade_id: filterState.grade_id || '',
            division_id: filterState.division_id || '',
            subject_id: filterState.subject_id || '',
            rate_filter: filterState.rate_filter || 'all',
        });
        return `${route('academic.evaluations.print')}?${params.toString()}`;
    };

    // Instant client-side search filtering
    const needle = quickSearch.trim().toLowerCase();

    const visibleTeacherEvalRows = useMemo(() => {
        if (!needle) return teacherEvalRows;
        return teacherEvalRows.filter((r) =>
            (r.teacher_name || '').toLowerCase().includes(needle)
            || (r.supervisor_name || '').toLowerCase().includes(needle)
        );
    }, [teacherEvalRows, needle]);

    const visibleGradeDistributions = useMemo(() => {
        if (!needle) return gradeDistributions;
        return gradeDistributions.filter((r) => (r.grade_name || '').toLowerCase().includes(needle));
    }, [gradeDistributions, needle]);

    const visibleDetailedStudents = useMemo(() => {
        if (!needle) return detailedStudents;
        return detailedStudents.filter((s) => (s.student_name || '').toLowerCase().includes(needle));
    }, [detailedStudents, needle]);

    const visibleStudentUploadRows = useMemo(() => {
        if (!needle) return studentUploadRows;
        return studentUploadRows.filter((r) =>
            (r.teacher_name || '').toLowerCase().includes(needle)
            || (r.grade_name || '').toLowerCase().includes(needle)
            || (r.division_name || '').toLowerCase().includes(needle)
            || (r.subject_name || '').toLowerCase().includes(needle)
        );
    }, [studentUploadRows, needle]);

    const visibleTeacherUploadRows = useMemo(() => {
        if (!needle) return teacherUploadRows;
        return teacherUploadRows.filter((r) => (r.supervisor_name || '').toLowerCase().includes(needle));
    }, [teacherUploadRows, needle]);

    // Contextual KPI cards per active tab
    const kpiCards = useMemo(() => {
        if (activeTab === 'teacher_evals') {
            const total = visibleTeacherEvalRows.length;
            const complete = visibleTeacherEvalRows.filter((r) => r.is_complete).length;
            const incomplete = total - complete;
            const pct = total > 0 ? Math.round((complete / total) * 100) : 0;
            return [
                { label: 'إجمالي المعلمين', value: total, icon: Users, color: 'text-primary-600 bg-primary-50 dark:bg-primary-500/10' },
                { label: 'مكتمل التقييم', value: complete, icon: CheckCircle2, color: 'text-emerald-600 bg-emerald-50 dark:bg-emerald-500/10' },
                { label: 'ناقصو التقييم', value: incomplete, icon: AlertTriangle, color: 'text-amber-600 bg-amber-50 dark:bg-amber-500/10' },
                { label: 'نسبة الاكتمال', value: `${pct}%`, icon: TrendingUp, color: 'text-indigo-600 bg-indigo-50 dark:bg-indigo-500/10' },
            ];
        }

        if (activeTab === 'student_evals') {
            const sumKey = (key) => visibleGradeDistributions.reduce((s, g) => s + (Number(g[key]) || 0), 0);
            return [
                { label: `إجمالي ${ratingLabels[4]}`, value: sumKey('count_4'), icon: Award, color: 'text-emerald-600 bg-emerald-50 dark:bg-emerald-500/10' },
                { label: `إجمالي ${ratingLabels[3]}`, value: sumKey('count_3'), icon: Star, color: 'text-blue-600 bg-blue-50 dark:bg-blue-500/10' },
                { label: `إجمالي ${ratingLabels[2]}`, value: sumKey('count_2'), icon: TrendingUp, color: 'text-amber-600 bg-amber-50 dark:bg-amber-500/10' },
                { label: `إجمالي ${ratingLabels[1]}`, value: sumKey('count_1'), icon: AlertTriangle, color: 'text-rose-600 bg-rose-50 dark:bg-rose-500/10' },
            ];
        }

        if (activeTab === 'student_upload_report') {
            const totalExpected = visibleStudentUploadRows.reduce((s, r) => s + (Number(r.expected_count) || 0), 0);
            const totalEvaluated = visibleStudentUploadRows.reduce((s, r) => s + (Number(r.evaluated_count) || 0), 0);
            const pct = totalExpected > 0 ? Math.round((totalEvaluated / totalExpected) * 100) : 0;
            const pctColor = pct >= 80
                ? 'text-primary-700 bg-primary-50 dark:bg-primary-500/15 dark:text-primary-300'
                : pct > 0
                    ? 'text-amber-700 bg-amber-50 dark:bg-amber-500/15 dark:text-amber-300'
                    : 'text-accent-600 bg-accent-50 dark:bg-accent-500/15 dark:text-accent-400';
            return [
                { label: 'عدد التكليفات', value: visibleStudentUploadRows.length, icon: FileCheck2, color: 'text-primary-700 bg-primary-50 dark:bg-primary-500/15 dark:text-primary-300' },
                { label: 'التقييمات المتوقعة', value: totalExpected, icon: Users, color: 'text-dark-800 dark:text-slate-200 bg-dark-100 dark:bg-slate-800' },
                { label: 'تم تقييمهم', value: totalEvaluated, icon: CheckCircle2, color: 'text-primary-600 bg-primary-100/70 dark:bg-primary-500/15 dark:text-primary-300' },
                { label: 'نسبة الرفع الإجمالية', value: `${pct}%`, icon: TrendingUp, color: pctColor },
            ];
        }

        const totalExpected = visibleTeacherUploadRows.reduce((s, r) => s + (Number(r.expected_count) || 0), 0);
        const totalEvaluated = visibleTeacherUploadRows.reduce((s, r) => s + (Number(r.evaluated_count) || 0), 0);
        const pct = totalExpected > 0 ? Math.round((totalEvaluated / totalExpected) * 100) : 0;
        const pctColor = pct >= 80
            ? 'text-primary-700 bg-primary-50 dark:bg-primary-500/15 dark:text-primary-300'
            : pct > 0
                ? 'text-amber-700 bg-amber-50 dark:bg-amber-500/15 dark:text-amber-300'
                : 'text-accent-600 bg-accent-50 dark:bg-accent-500/15 dark:text-accent-400';
        return [
            { label: 'عدد المشرفين', value: visibleTeacherUploadRows.length, icon: ClipboardCheck, color: 'text-primary-700 bg-primary-50 dark:bg-primary-500/15 dark:text-primary-300' },
            { label: 'التقييمات المتوقعة', value: totalExpected, icon: Users, color: 'text-dark-800 dark:text-slate-200 bg-dark-100 dark:bg-slate-800' },
            { label: 'تم تقييمهم', value: totalEvaluated, icon: CheckCircle2, color: 'text-primary-600 bg-primary-100/70 dark:bg-primary-500/15 dark:text-primary-300' },
            { label: 'نسبة الرفع الإجمالية', value: `${pct}%`, icon: TrendingUp, color: pctColor },
        ];
    }, [activeTab, visibleTeacherEvalRows, visibleGradeDistributions, visibleStudentUploadRows, visibleTeacherUploadRows, ratingLabels]);

    const tabs = [
        { key: 'teacher_evals', label: 'تقييم المعلمين', icon: Users, count: teacherEvalRows.length },
        { key: 'student_evals', label: 'تقييم الطلاب', icon: GraduationCap, count: gradeDistributions.length },
        { key: 'student_upload_report', label: 'تقرير رفع تقييم الطلاب', icon: FileCheck2, count: studentUploadRows.length },
        { key: 'teacher_upload_report', label: 'تقرير رفع تقييم المعلمين', icon: ClipboardCheck, count: teacherUploadRows.length },
    ];

    const studentUploadTotals = useMemo(() => {
        const students = visibleStudentUploadRows.reduce((s, r) => s + (Number(r.students_count) || 0), 0);
        const expected = visibleStudentUploadRows.reduce((s, r) => s + (Number(r.expected_count) || 0), 0);
        const evaluated = visibleStudentUploadRows.reduce((s, r) => s + (Number(r.evaluated_count) || 0), 0);
        const remaining = Math.max(0, expected - evaluated);
        const pct = expected > 0 ? Math.round((evaluated / expected) * 100) : 0;
        const fullCount = visibleStudentUploadRows.filter((r) => Number(r.percentage) === 100).length;
        const partialCount = visibleStudentUploadRows.filter((r) => Number(r.percentage) > 0 && Number(r.percentage) < 100).length;
        const zeroCount = visibleStudentUploadRows.filter((r) => Number(r.percentage) === 0).length;
        return { students, expected, evaluated, remaining, pct, fullCount, partialCount, zeroCount };
    }, [visibleStudentUploadRows]);

    const teacherUploadTotals = useMemo(() => {
        const teachersCount = visibleTeacherUploadRows.reduce((s, r) => s + (Number(r.teachers_count) || 0), 0);
        const expected = visibleTeacherUploadRows.reduce((s, r) => s + (Number(r.expected_count) || 0), 0);
        const evaluated = visibleTeacherUploadRows.reduce((s, r) => s + (Number(r.evaluated_count) || 0), 0);
        const remaining = Math.max(0, expected - evaluated);
        const pct = expected > 0 ? Math.round((evaluated / expected) * 100) : 0;
        const fullCount = visibleTeacherUploadRows.filter((r) => Number(r.percentage) === 100).length;
        const partialCount = visibleTeacherUploadRows.filter((r) => Number(r.percentage) > 0 && Number(r.percentage) < 100).length;
        const zeroCount = visibleTeacherUploadRows.filter((r) => Number(r.percentage) === 0).length;
        return { teachersCount, expected, evaluated, remaining, pct, fullCount, partialCount, zeroCount };
    }, [visibleTeacherUploadRows]);

    return (
        <AdminLayout activeMenu="التقييم">
            <Head title="التقييم | التوجيه والمتابعة" />

            <div className="max-w-[1600px] mx-auto space-y-6 animate-fade-in">
                {/* Hero Header Card */}
                <div className="relative overflow-hidden bg-gradient-to-br from-primary-50/80 via-white to-white dark:from-primary-500/10 dark:via-[#121820]/95 dark:to-[#121820]/95 border border-primary-100 dark:border-primary-500/15 rounded-3xl p-6 md:p-8 shadow-sm dark:shadow-none bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:20px_20px]">
                    <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-emerald-500 to-teal-500" />
                    <div className="relative z-10 flex flex-col xl:flex-row xl:items-center justify-between gap-5">
                        <div>
                            <h1 className="text-2xl md:text-3xl font-black text-slate-800 dark:text-white tracking-tight flex items-center gap-3">
                                <div className="w-11 h-11 rounded-2xl bg-primary-100 dark:bg-primary-500/20 text-primary-600 dark:text-primary-400 flex items-center justify-center shrink-0">
                                    <Star size={24} />
                                </div>
                                التقييم والمتابعة
                            </h1>
                            <p className="text-slate-500 dark:text-slate-400 mt-2 text-sm font-semibold">
                                متابعة تقييمات المعلمين والطلاب وتقارير الرفع ونسب الإنجاز وفق المعايير المعتمدة
                            </p>
                            <ScopeBadge showBranchWide={true} className="mt-2.5" />
                        </div>

                        <div className="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5 shrink-0">
                            {/* Secondary Management Buttons */}
                            {(canManageCriteria || canManageSettings) && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {canManageCriteria && (
                                        <button
                                            type="button"
                                            onClick={() => setIsCriteriaOpen(true)}
                                            className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-2xl bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold shadow-sm transition-all"
                                        >
                                            <ListChecks size={15} className="text-sky-500" />
                                            معايير التقييم
                                        </button>
                                    )}
                                    {canManageSettings && (
                                        <>
                                            <button
                                                type="button"
                                                onClick={() => setIsEntrySettingsOpen(true)}
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-2xl bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold shadow-sm transition-all"
                                            >
                                                <Sliders size={15} className="text-indigo-500" />
                                                إعدادات إدخال التقييمات
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setIsGeneralSettingsOpen(true)}
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-2xl bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold shadow-sm transition-all"
                                            >
                                                <Settings size={15} className="text-slate-500" />
                                                إعدادات التقييم
                                            </button>
                                        </>
                                    )}
                                </div>
                            )}

                            {/* Primary Entry Actions */}
                            {(canEnterTeachers || canEnterStudents) && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {canEnterTeachers && (
                                        <Link
                                            href={route('academic.evaluations.teachers.entry')}
                                            className="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-2xl bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white text-xs font-black shadow-sm shadow-primary-500/20 transition-all active:scale-95"
                                        >
                                            <Edit3 size={14} />
                                            إدخال تقييم المعلمين
                                        </Link>
                                    )}
                                    {canEnterStudents && (
                                        <Link
                                            href={route('academic.evaluations.students.entry')}
                                            className="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-2xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white text-xs font-black shadow-sm shadow-emerald-500/20 transition-all active:scale-95"
                                        >
                                            <Edit3 size={14} />
                                            إدخال تقييم الطلاب
                                        </Link>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Contextual KPI Strip */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    {kpiCards.map((card, i) => (
                        <div key={i} className="bg-white dark:bg-[#121820]/70 p-4 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm flex items-center gap-4">
                            <div className={`w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 ${card.color}`}>
                                <card.icon size={20} />
                            </div>
                            <div className="min-w-0">
                                <p className="text-[11px] font-bold text-slate-400 truncate">{card.label}</p>
                                <h4 className="text-xl font-black text-slate-800 dark:text-white mt-0.5">{card.value}</h4>
                            </div>
                        </div>
                    ))}
                </div>

                {/* Tabs & Filters Card */}
                <div className="bg-white dark:bg-[#121820]/70 rounded-3xl border border-slate-100 dark:border-slate-800 p-5 shadow-sm space-y-4">
                    {/* Segmented Tab Switcher */}
                    <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-slate-800">
                        <div className="flex flex-wrap items-center gap-2">
                            {tabs.map((tab) => {
                                const Icon = tab.icon;
                                const isActive = activeTab === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => handleTabSwitch(tab.key)}
                                        className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl text-xs font-black border transition-all ${
                                            isActive
                                                ? 'bg-primary-600 text-white border-primary-600 shadow-sm shadow-primary-500/20'
                                                : 'bg-slate-50/80 dark:bg-slate-900/60 text-slate-600 dark:text-slate-300 border-slate-200/80 dark:border-slate-700 hover:border-primary-400'
                                        }`}
                                    >
                                        <Icon size={15} />
                                        <span>{tab.label}</span>
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-black ${
                                            isActive
                                                ? 'bg-white/20 text-white'
                                                : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300'
                                        }`}>
                                            {tab.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        {canPrint && (
                            <button
                                type="button"
                                onClick={() => window.open(getPrintUrl(), '_blank')}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 dark:hover:bg-slate-700 text-white text-xs font-black shadow-sm transition-all shrink-0"
                            >
                                <Printer size={15} />
                                طباعة هذا التقرير
                            </button>
                        )}
                    </div>

                    {/* Filters Row */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                        <div>
                            <label className="block text-[11px] font-bold text-slate-400 mb-1">بحث سريع</label>
                            <div className="relative">
                                <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <input
                                    type="text"
                                    value={quickSearch}
                                    onChange={(e) => setQuickSearch(e.target.value)}
                                    placeholder="اكتب اسماً للفرز..."
                                    className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl py-2 pr-9 pl-3 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:border-primary-500"
                                />
                            </div>
                        </div>

                        {(activeTab === 'teacher_evals' || activeTab === 'student_upload_report') && (
                            <div>
                                <label className="block text-[11px] font-bold text-slate-400 mb-1">المعلم</label>
                                <select
                                    value={filterState.teacher_id}
                                    onChange={(e) => applyFilterChange({ teacher_id: e.target.value })}
                                    className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                                >
                                    <option value="">جميع المعلمين</option>
                                    {teachers.map((t) => (
                                        <option key={t.id} value={t.id}>{t.name}</option>
                                    ))}
                                </select>
                            </div>
                        )}

                        {!hideSupervisorFilter && (activeTab === 'teacher_evals' || activeTab === 'teacher_upload_report') && (
                            <div>
                                <label className="block text-[11px] font-bold text-slate-400 mb-1">المشرف</label>
                                <select
                                    value={filterState.supervisor_id}
                                    onChange={(e) => applyFilterChange({ supervisor_id: e.target.value })}
                                    className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                                >
                                    <option value="">جميع المشرفين</option>
                                    {supervisors.map((s) => (
                                        <option key={s.id} value={s.id}>{s.name}</option>
                                    ))}
                                </select>
                            </div>
                        )}

                        {(activeTab === 'student_evals' || activeTab === 'student_upload_report') && (
                            <>
                                <div>
                                    <label className="block text-[11px] font-bold text-slate-400 mb-1">الصف</label>
                                    <select
                                        value={filterState.grade_id}
                                        onChange={(e) => applyFilterChange({ grade_id: e.target.value, division_id: '' })}
                                        className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                                    >
                                        <option value="">جميع الفصول (الصفوف)</option>
                                        {grades.map((g) => (
                                            <option key={g.id} value={g.id}>{g.name}</option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-[11px] font-bold text-slate-400 mb-1">الشعبة</label>
                                    <select
                                        value={filterState.division_id}
                                        onChange={(e) => applyFilterChange({ division_id: e.target.value })}
                                        disabled={!filterState.grade_id}
                                        className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200 disabled:opacity-50"
                                    >
                                        <option value="">جميع الشعب</option>
                                        {divisionsList.map((d) => (
                                            <option key={d.id} value={d.id}>{d.name}</option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-[11px] font-bold text-slate-400 mb-1">المادة</label>
                                    <select
                                        value={filterState.subject_id}
                                        onChange={(e) => applyFilterChange({ subject_id: e.target.value })}
                                        className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                                    >
                                        <option value="">جميع المواد</option>
                                        {subjects.map((s) => (
                                            <option key={s.id} value={s.id}>{s.name}</option>
                                        ))}
                                    </select>
                                </div>
                            </>
                        )}

                        {(activeTab === 'student_upload_report' || activeTab === 'teacher_upload_report') && (
                            <div>
                                <label className="block text-[11px] font-bold text-slate-400 mb-1">النسبة</label>
                                <select
                                    value={filterState.rate_filter}
                                    onChange={(e) => applyFilterChange({ rate_filter: e.target.value })}
                                    className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                                >
                                    {RATE_FILTER_OPTIONS.map((opt) => (
                                        <option key={opt.value} value={opt.value}>{opt.label}</option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <div>
                            <label className="block text-[11px] font-bold text-slate-400 mb-1">الفترة</label>
                            <select
                                value={filterState.period_key}
                                onChange={(e) => applyFilterChange({ period_key: e.target.value })}
                                className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                            >
                                {periodOptions.map((opt) => (
                                    <option key={opt.key} value={opt.key}>{opt.label}</option>
                                ))}
                            </select>
                        </div>

                        {activeTab === 'teacher_evals' && (
                            <label className="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer h-[34px]">
                                <input
                                    type="checkbox"
                                    checked={filterState.incomplete_only}
                                    onChange={(e) => applyFilterChange({ incomplete_only: e.target.checked })}
                                    className="rounded border-slate-300 text-primary-600"
                                />
                                <span>المعلمون ناقصو التقييم</span>
                            </label>
                        )}

                        {hasActiveFilters && (
                            <button
                                type="button"
                                onClick={resetAllFilters}
                                className="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/10 dark:hover:bg-rose-500/20 text-rose-600 dark:text-rose-300 border border-rose-200/70 dark:border-rose-500/20 text-xs font-bold transition-colors h-[34px]"
                            >
                                <RotateCcw size={13} />
                                إعادة ضبط
                            </button>
                        )}
                    </div>

                    {activeTab === 'student_evals' && (!filterState.grade_id || !filterState.division_id) && (
                        <div className="flex items-center gap-2 text-xs font-bold text-sky-700 dark:text-sky-300 bg-sky-50/80 dark:bg-sky-500/10 border border-sky-200/70 dark:border-sky-500/20 px-4 py-2.5 rounded-2xl w-fit">
                            <Info size={14} />
                            <span>لعرض تقييمات الطلاب التفصيلية يرجى اختيار فلتر الصف والشعبة</span>
                        </div>
                    )}
                </div>

                {/* Tab 1: Teacher Evaluations */}
                {activeTab === 'teacher_evals' && (
                    <div className="bg-white dark:bg-[#121820]/80 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-right border-collapse text-xs">
                                <thead>
                                    <tr className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300">
                                        <th className="py-4 px-4 font-black sticky right-0 bg-slate-50 dark:bg-slate-800/95 z-10 min-w-[200px]">المعلم</th>
                                        <th className="py-4 px-4 font-black min-w-[150px]">المشرف</th>
                                        <th className="py-4 px-3 font-black text-center">الاكتمال</th>
                                        {teacherCriteria.map((crit) => (
                                            <th key={crit.id} className="py-4 px-3 font-black text-center min-w-[130px]">{crit.name}</th>
                                        ))}
                                        {canEnterTeachers && <th className="py-4 px-3 font-black text-center">إجراء</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {visibleTeacherEvalRows.map((row) => (
                                        <tr
                                            key={row.teacher_id}
                                            className={`transition-colors ${
                                                !row.is_complete
                                                    ? 'bg-amber-50/20 dark:bg-amber-500/[0.03] hover:bg-amber-50/40 dark:hover:bg-amber-500/10'
                                                    : 'hover:bg-slate-50/60 dark:hover:bg-slate-800/30'
                                            }`}
                                        >
                                            <td className="py-3.5 px-4 sticky right-0 bg-white dark:bg-[#121820] z-10 border-l border-slate-100/70 dark:border-slate-800/60">
                                                <div className="flex items-center gap-2.5">
                                                    <div className="w-8 h-8 rounded-full bg-primary-100 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 flex items-center justify-center font-black text-xs shrink-0">
                                                        {row.teacher_name?.charAt(0)}
                                                    </div>
                                                    <span className="font-bold text-slate-800 dark:text-white">{row.teacher_name}</span>
                                                </div>
                                            </td>
                                            <td className="py-3.5 px-4 font-semibold text-slate-600 dark:text-slate-300">{row.supervisor_name}</td>
                                            <td className="py-3.5 px-3 text-center">
                                                {row.is_complete ? (
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                                        <CheckCircle2 size={11} /> مكتمل
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                                                        ناقص
                                                    </span>
                                                )}
                                            </td>
                                            {teacherCriteria.map((crit) => {
                                                const sc = row.scores?.[crit.id];
                                                return (
                                                    <td key={crit.id} className="py-3.5 px-3 text-center">
                                                        {sc ? (
                                                            <span className={`inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-black border ${RATING_BADGES[sc.rating] || 'bg-slate-100'}`}>
                                                                {sc.grade}
                                                            </span>
                                                        ) : (
                                                            <span className="text-slate-300 dark:text-slate-600 font-bold">—</span>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                            {canEnterTeachers && (
                                                <td className="py-3.5 px-3 text-center">
                                                    <Link
                                                        href={route('academic.evaluations.teachers.entry', {
                                                            period_key: filterState.period_key === 'all' ? undefined : filterState.period_key,
                                                            supervisor_id: row.supervisor_id > 0 ? row.supervisor_id : 'none',
                                                        })}
                                                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-primary-50 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300 text-[11px] font-black hover:bg-primary-600 hover:text-white transition-colors"
                                                    >
                                                        <Edit3 size={12} /> تقييم
                                                    </Link>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                    {visibleTeacherEvalRows.length === 0 && (
                                        <tr>
                                            <td colSpan={teacherCriteria.length + 4} className="py-16 text-center">
                                                <Users size={42} className="mx-auto text-slate-300 dark:text-slate-600 mb-3" />
                                                <p className="text-sm font-black text-slate-600 dark:text-slate-300">لا توجد بيانات مطابقة للفلاتر الحالية</p>
                                                {canEnterTeachers && (
                                                    <Link
                                                        href={route('academic.evaluations.teachers.entry')}
                                                        className="mt-3 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary-600 text-white text-xs font-black"
                                                    >
                                                        <Edit3 size={13} /> ابدأ بإدخال تقييم المعلمين
                                                    </Link>
                                                )}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* Tab 2: Student Evaluations */}
                {activeTab === 'student_evals' && (
                    <div className="space-y-6">
                        <div className="bg-white dark:bg-[#121820]/80 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-right border-collapse text-xs">
                                    <thead>
                                        <tr className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300">
                                            <th className="py-4 px-4 font-black min-w-[170px]">الصف</th>
                                            {studentCriteria.map((crit) => (
                                                <th key={crit.id} className="py-4 px-3 font-black text-center min-w-[140px]">{crit.name}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {visibleGradeDistributions.map((row) => (
                                            <tr key={row.grade_id} className="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                                <td className="py-4 px-4">
                                                    <div className="font-black text-slate-800 dark:text-white">{row.grade_name}</div>
                                                </td>
                                                {studentCriteria.map((crit) => {
                                                    const c = row.criteria?.[crit.id] || { count_4: 0, count_3: 0, count_2: 0, count_1: 0, pct_4: 0, pct_3: 0, pct_2: 0, pct_1: 0 };
                                                    return (
                                                        <td key={crit.id} className="py-3 px-3">
                                                            <div className="bg-slate-50/80 dark:bg-slate-900/50 border border-slate-100 dark:border-slate-800 rounded-xl p-2 space-y-1.5">
                                                                <StackedDistributionBar p4={c.pct_4} p3={c.pct_3} p2={c.pct_2} p1={c.pct_1} />
                                                                <div className="grid grid-cols-2 gap-x-2 gap-y-0.5 text-[10px] font-bold">
                                                                    <span className="text-emerald-700 dark:text-emerald-400">{ratingLabels[4]}: {c.count_4 ?? 0}</span>
                                                                    <span className="text-blue-700 dark:text-blue-400">{ratingLabels[3]}: {c.count_3 ?? 0}</span>
                                                                    <span className="text-amber-700 dark:text-amber-400">{ratingLabels[2]}: {c.count_2 ?? 0}</span>
                                                                    <span className="text-rose-700 dark:text-rose-400">{ratingLabels[1]}: {c.count_1 ?? 0}</span>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                        {visibleGradeDistributions.length === 0 && (
                                            <tr>
                                                <td colSpan={studentCriteria.length + 1} className="py-16 text-center">
                                                    <GraduationCap size={42} className="mx-auto text-slate-300 dark:text-slate-600 mb-3" />
                                                    <p className="text-sm font-black text-slate-600 dark:text-slate-300">لا توجد بيانات تقييم طلاب متاحة</p>
                                                    {canEnterStudents && (
                                                        <Link
                                                            href={route('academic.evaluations.students.entry')}
                                                            className="mt-3 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-black"
                                                        >
                                                            <Edit3 size={13} /> ابدأ بإدخال تقييم الطلاب
                                                        </Link>
                                                    )}
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Detailed Student List when Grade & Division are chosen */}
                        {filterState.grade_id && filterState.division_id && (
                            <div className="bg-white dark:bg-[#121820]/80 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                                <div className="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                                    <h3 className="text-sm font-black text-slate-800 dark:text-white flex items-center gap-2">
                                        <GraduationCap size={17} className="text-emerald-600" />
                                        تقييمات الطلاب التفصيلية ({visibleDetailedStudents.length} طالب)
                                    </h3>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-right border-collapse text-xs">
                                        <thead>
                                            <tr className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300">
                                                <th className="py-3.5 px-4 font-black w-12 text-center">#</th>
                                                <th className="py-3.5 px-4 font-black">اسم الطالب</th>
                                                {studentCriteria.map((crit) => (
                                                    <th key={crit.id} className="py-3.5 px-3 font-black text-center">{crit.name}</th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {visibleDetailedStudents.map((st, idx) => (
                                                <tr key={st.enrollment_id} className="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                                    <td className="py-3 px-4 text-center text-slate-400 font-bold">{idx + 1}</td>
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center gap-2.5">
                                                            <div className="w-7 h-7 rounded-full bg-emerald-100 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 flex items-center justify-center font-black text-[11px] shrink-0">
                                                                {st.student_name?.charAt(0)}
                                                            </div>
                                                            <span className="font-bold text-slate-800 dark:text-white">{st.student_name}</span>
                                                        </div>
                                                    </td>
                                                    {studentCriteria.map((crit) => {
                                                        const sc = st.scores?.[crit.id];
                                                        return (
                                                            <td key={crit.id} className="py-3 px-3 text-center">
                                                                {sc ? (
                                                                    <span className={`inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-black border ${RATING_BADGES[sc.rating] || 'bg-slate-100'}`}>
                                                                        {sc.grade}
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-slate-300 dark:text-slate-600 font-bold">—</span>
                                                                )}
                                                            </td>
                                                        );
                                                    })}
                                                </tr>
                                            ))}
                                            {visibleDetailedStudents.length === 0 && (
                                                <tr>
                                                    <td colSpan={studentCriteria.length + 2} className="py-10 text-center text-slate-400 font-bold">
                                                        لا يوجد طلاب مسجلون في هذه الشعبة
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab 3: Student Upload Compliance Report */}
                {activeTab === 'student_upload_report' && (
                    <div className="relative bg-white dark:bg-[#121820]/90 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="h-1.5 w-full bg-gradient-to-l from-dark-800 via-primary-600 to-accent-500" />
                        <UploadComplianceHeader
                            icon={FileCheck2}
                            title="تقرير رفع تقييم الطلاب"
                            subtitle="متابعة التزام المعلمين برصد ورفع تقييمات الطلاب حسب الصف والشعبة والمادة"
                            totals={studentUploadTotals}
                        />
                        <div className="overflow-x-auto">
                            <table className="w-full text-right border-collapse text-xs">
                                <thead>
                                    <tr className="bg-gradient-to-l from-dark-800 to-primary-800 text-white">
                                        <th className="py-3.5 px-4 font-black w-12 text-center">#</th>
                                        <th className="py-3.5 px-4 font-black">المعلم</th>
                                        <th className="py-3.5 px-4 font-black">الصف والشعبة</th>
                                        <th className="py-3.5 px-4 font-black">المادة</th>
                                        <th className="py-3.5 px-4 font-black text-center">عدد الطلاب</th>
                                        <th className="py-3.5 px-4 font-black text-center">التقييمات المتوقعة</th>
                                        <th className="py-3.5 px-4 font-black text-center">تم تقييم</th>
                                        <th className="py-3.5 px-4 font-black text-center">المتبقي</th>
                                        <th className="py-3.5 px-4 font-black text-center">النسبة</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {visibleStudentUploadRows.map((row, idx) => {
                                        const remaining = Math.max(0, (Number(row.expected_count) || 0) - (Number(row.evaluated_count) || 0));
                                        return (
                                            <tr key={`${row.teacher_id}-${row.division_id}-${row.subject_id}-${idx}`} className="hover:bg-primary-50/40 dark:hover:bg-primary-500/5 transition-colors">
                                                <td className="py-3.5 px-4 text-center font-black text-slate-400">{idx + 1}</td>
                                                <td className="py-3.5 px-4">
                                                    <div className="flex items-center gap-2.5">
                                                        <div className="w-8 h-8 rounded-full bg-primary-100 dark:bg-primary-500/20 text-primary-800 dark:text-primary-300 flex items-center justify-center font-black text-xs shrink-0 border border-primary-200/70 dark:border-primary-500/30">
                                                            {row.teacher_name?.charAt(0)}
                                                        </div>
                                                        <span className="font-bold text-dark-900 dark:text-white">{row.teacher_name}</span>
                                                    </div>
                                                </td>
                                                <td className="py-3.5 px-4">
                                                    <span className="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-dark-700 dark:text-slate-200 font-bold text-[11px]">
                                                        {row.grade_name} {row.division_name ? `(${row.division_name})` : ''}
                                                    </span>
                                                </td>
                                                <td className="py-3.5 px-4 font-semibold text-slate-700 dark:text-slate-300">{row.subject_name}</td>
                                                <td className="py-3.5 px-4 text-center font-bold text-slate-700 dark:text-slate-200">{row.students_count}</td>
                                                <td className="py-3.5 px-4 text-center font-bold text-dark-800 dark:text-slate-200">{row.expected_count}</td>
                                                <td className="py-3.5 px-4 text-center font-black text-primary-700 dark:text-primary-400">{row.evaluated_count}</td>
                                                <td className={`py-3.5 px-4 text-center font-black ${remaining > 0 ? 'text-accent-600 dark:text-accent-400' : 'text-slate-400'}`}>
                                                    {remaining}
                                                </td>
                                                <td className="py-3.5 px-4">
                                                    <div className="flex justify-center">
                                                        <RateProgressCell percentage={row.percentage} />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {visibleStudentUploadRows.length === 0 && (
                                        <tr>
                                            <td colSpan="9" className="py-16 text-center">
                                                <FileCheck2 size={42} className="mx-auto text-slate-300 dark:text-slate-600 mb-3" />
                                                <p className="text-sm font-black text-slate-600 dark:text-slate-300">لا توجد حصص مسندة مطابقة للفلاتر الحالية</p>
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                                {visibleStudentUploadRows.length > 0 && (
                                    <tfoot>
                                        <tr className="bg-primary-50/80 dark:bg-primary-900/20 border-t-2 border-primary-500/40 font-black text-dark-900 dark:text-white">
                                            <td colSpan="4" className="py-4 px-4">الإجمالي الكلي</td>
                                            <td className="py-4 px-4 text-center">{studentUploadTotals.students}</td>
                                            <td className="py-4 px-4 text-center">{studentUploadTotals.expected}</td>
                                            <td className="py-4 px-4 text-center text-primary-700 dark:text-primary-400">{studentUploadTotals.evaluated}</td>
                                            <td className={`py-4 px-4 text-center ${studentUploadTotals.remaining > 0 ? 'text-accent-600 dark:text-accent-400' : 'text-slate-500'}`}>
                                                {studentUploadTotals.remaining}
                                            </td>
                                            <td className="py-4 px-4 text-center">
                                                <span className={`inline-flex px-3 py-1 rounded-full text-xs font-black border ${
                                                    studentUploadTotals.pct >= 80
                                                        ? 'bg-primary-600 text-white border-primary-600'
                                                        : studentUploadTotals.pct > 0
                                                            ? 'bg-amber-500 text-white border-amber-500'
                                                            : 'bg-accent-500 text-white border-accent-500'
                                                }`}>
                                                    {studentUploadTotals.pct}%
                                                </span>
                                            </td>
                                        </tr>
                                    </tfoot>
                                )}
                            </table>
                        </div>
                    </div>
                )}

                {/* Tab 4: Teacher Upload Compliance Report */}
                {activeTab === 'teacher_upload_report' && (
                    <div className="relative bg-white dark:bg-[#121820]/90 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="h-1.5 w-full bg-gradient-to-l from-dark-800 via-primary-600 to-accent-500" />
                        <UploadComplianceHeader
                            icon={ClipboardCheck}
                            title="تقرير رفع تقييم المعلمين"
                            subtitle="متابعة التزام المشرفين التربويين بإنجاز تقييمات المعلمين المسندين إليهم"
                            totals={teacherUploadTotals}
                        />
                        <div className="overflow-x-auto">
                            <table className="w-full text-right border-collapse text-xs">
                                <thead>
                                    <tr className="bg-gradient-to-l from-dark-800 to-primary-800 text-white">
                                        <th className="py-3.5 px-4 font-black w-12 text-center">#</th>
                                        <th className="py-3.5 px-4 font-black">المشرف</th>
                                        <th className="py-3.5 px-4 font-black text-center">عدد المعلمين</th>
                                        <th className="py-3.5 px-4 font-black text-center">التقييمات المتوقعة</th>
                                        <th className="py-3.5 px-4 font-black text-center">تم تقييم</th>
                                        <th className="py-3.5 px-4 font-black text-center">المتبقي</th>
                                        <th className="py-3.5 px-4 font-black text-center">النسبة</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {visibleTeacherUploadRows.map((row, idx) => {
                                        const remaining = Math.max(0, (Number(row.expected_count) || 0) - (Number(row.evaluated_count) || 0));
                                        return (
                                            <tr key={row.supervisor_id} className="hover:bg-primary-50/40 dark:hover:bg-primary-500/5 transition-colors">
                                                <td className="py-3.5 px-4 text-center font-black text-slate-400">{idx + 1}</td>
                                                <td className="py-3.5 px-4">
                                                    <div className="flex items-center gap-2.5">
                                                        <div className="w-8 h-8 rounded-full bg-dark-100 dark:bg-slate-800 text-dark-800 dark:text-slate-200 ring-1 ring-primary-500/35 flex items-center justify-center font-black text-xs shrink-0">
                                                            {row.supervisor_name?.charAt(0)}
                                                        </div>
                                                        <span className="font-bold text-dark-900 dark:text-white">{row.supervisor_name}</span>
                                                    </div>
                                                </td>
                                                <td className="py-3.5 px-4 text-center font-bold text-slate-700 dark:text-slate-200">{row.teachers_count}</td>
                                                <td className="py-3.5 px-4 text-center font-bold text-dark-800 dark:text-slate-200">{row.expected_count}</td>
                                                <td className="py-3.5 px-4 text-center font-black text-primary-700 dark:text-primary-400">{row.evaluated_count}</td>
                                                <td className={`py-3.5 px-4 text-center font-black ${remaining > 0 ? 'text-accent-600 dark:text-accent-400' : 'text-slate-400'}`}>
                                                    {remaining}
                                                </td>
                                                <td className="py-3.5 px-4">
                                                    <div className="flex justify-center">
                                                        <RateProgressCell percentage={row.percentage} />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {visibleTeacherUploadRows.length === 0 && (
                                        <tr>
                                            <td colSpan="7" className="py-16 text-center">
                                                <ClipboardCheck size={42} className="mx-auto text-slate-300 dark:text-slate-600 mb-3" />
                                                <p className="text-sm font-black text-slate-600 dark:text-slate-300">لا توجد بيانات مشرفين مطابقة للفلاتر الحالية</p>
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                                {visibleTeacherUploadRows.length > 0 && (
                                    <tfoot>
                                        <tr className="bg-primary-50/80 dark:bg-primary-900/20 border-t-2 border-primary-500/40 font-black text-dark-900 dark:text-white">
                                            <td colSpan="2" className="py-4 px-4">الإجمالي الكلي</td>
                                            <td className="py-4 px-4 text-center">{teacherUploadTotals.teachersCount}</td>
                                            <td className="py-4 px-4 text-center">{teacherUploadTotals.expected}</td>
                                            <td className="py-4 px-4 text-center text-primary-700 dark:text-primary-400">{teacherUploadTotals.evaluated}</td>
                                            <td className={`py-4 px-4 text-center ${teacherUploadTotals.remaining > 0 ? 'text-accent-600 dark:text-accent-400' : 'text-slate-500'}`}>
                                                {teacherUploadTotals.remaining}
                                            </td>
                                            <td className="py-4 px-4 text-center">
                                                <span className={`inline-flex px-3 py-1 rounded-full text-xs font-black border ${
                                                    teacherUploadTotals.pct >= 80
                                                        ? 'bg-primary-600 text-white border-primary-600'
                                                        : teacherUploadTotals.pct > 0
                                                            ? 'bg-amber-500 text-white border-amber-500'
                                                            : 'bg-accent-500 text-white border-accent-500'
                                                }`}>
                                                    {teacherUploadTotals.pct}%
                                                </span>
                                            </td>
                                        </tr>
                                    </tfoot>
                                )}
                            </table>
                        </div>
                    </div>
                )}
            </div>

            <CriteriaModal
                isOpen={isCriteriaOpen}
                onClose={() => setIsCriteriaOpen(false)}
                allCriteria={allCriteria}
            />
            <EntrySettingsModal
                isOpen={isEntrySettingsOpen}
                onClose={() => setIsEntrySettingsOpen(false)}
                settings={settings}
            />
            <GeneralSettingsModal
                isOpen={isGeneralSettingsOpen}
                onClose={() => setIsGeneralSettingsOpen(false)}
                settings={settings}
            />
        </AdminLayout>
    );
}
