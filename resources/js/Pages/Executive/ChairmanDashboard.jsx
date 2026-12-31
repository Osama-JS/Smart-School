import React, { useState, useEffect, useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Building2, Store, Users, GraduationCap, UserCheck, ClipboardList,
    FileText, ShieldAlert, Trophy, Eye, ArrowLeft, Printer, Search,
    CheckCircle2, XCircle, Activity, Clock, LayoutGrid, List,
    TrendingUp, TrendingDown, Briefcase, Sparkles, Sliders, ExternalLink, RefreshCw,
    AlertTriangle, Newspaper, BookOpen, Bus, Stethoscope
} from 'lucide-react';

export default function ChairmanDashboard({
    period = 'month',
    cached_at = null,
    kpis = {},
    alerts = [],
    branchesMatrix = [],
    attendanceTrend = [],
    actionCenter = {},
    latestNews = [],
    finance_comparison = { branches: [], grand_totals: {} },
    transport_summary = {},
    clinic_summary = {},
}) {
    const { auth, chairmanActiveBranch, isChairman, canExportExecutive, canManageExecutive } = usePage().props;
    const [timeStr, setTimeStr] = useState('');
    const [branchSearch, setBranchSearch] = useState('');
    const [branchView, setBranchView] = useState('table'); // 'table' | 'cards'
    const [actionTab, setActionTab] = useState('requests'); // 'requests' | 'reports' | 'appraisals' | 'activities'
    const [refreshing, setRefreshing] = useState(false);

    useEffect(() => {
        const update = () => {
            setTimeStr(
                new Date().toLocaleTimeString('ar-EG', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                })
            );
        };
        update();
        const timer = setInterval(update, 30000);
        return () => clearInterval(timer);
    }, []);

    const handlePeriodChange = (newPeriod) => {
        router.get(route('executive.dashboard'), { period: newPeriod }, { preserveScroll: true, preserveState: true });
    };

    const handleRefresh = () => {
        router.get(
            route('executive.dashboard'),
            { period, refresh: 1 },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setRefreshing(true),
                onFinish: () => setRefreshing(false),
            }
        );
    };

    const handleEnterBranch = (branchId, redirectTo = '/hr/employees') => {
        router.post(route('executive.switch-branch'), {
            branch_id: branchId,
            redirect_to: redirectTo,
        });
    };

    const filteredBranches = useMemo(() => {
        const q = branchSearch.trim().toLowerCase();
        if (!q) return branchesMatrix;
        return branchesMatrix.filter(
            (b) =>
                (b.name || '').toLowerCase().includes(q) ||
                (b.manager_name || '').toLowerCase().includes(q) ||
                (b.address || '').toLowerCase().includes(q)
        );
    }, [branchesMatrix, branchSearch]);

    const maxBranchStudents = useMemo(
        () => Math.max(1, ...branchesMatrix.map((b) => Number(b.students_count || 0))),
        [branchesMatrix]
    );

    const periodButtons = [
        { key: 'today', label: 'اليوم' },
        { key: 'week', label: 'آخر 7 أيام' },
        { key: 'month', label: 'الشهر الحالي' },
        { key: 'year', label: 'العام الحالي' },
    ];

    const periodLabel = periodButtons.find((p) => p.key === period)?.label || 'الشهر الحالي';

    const kpiCards = [
        {
            title: 'فروع المدرسة',
            value: kpis.branches_total ?? 0,
            sub: `${kpis.branches_active ?? 0} نشط • ${kpis.branches_inactive ?? 0} متوقف`,
            icon: Store,
            accent: 'from-emerald-500 to-teal-600',
            bgSoft: 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300',
        },
        {
            title: 'إجمالي الطلاب',
            value: Number(kpis.students_total ?? 0).toLocaleString('en-US'),
            sub: `${kpis.divisions_total ?? 0} شعبة دراسية`,
            icon: GraduationCap,
            accent: 'from-sky-500 to-blue-600',
            bgSoft: 'bg-sky-50 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300',
        },
        {
            title: 'الكادر التعليمي والإداري',
            value: Number(kpis.employees_total ?? 0).toLocaleString('en-US'),
            sub: `${kpis.teachers_total ?? 0} معلم • ${kpis.managers_total ?? 0} مدير فرع`,
            icon: Users,
            accent: 'from-indigo-500 to-violet-600',
            bgSoft: 'bg-indigo-50 dark:bg-indigo-950/30 text-indigo-700 dark:text-indigo-300',
        },
        {
            title: `حضور الطلاب (${periodLabel})`,
            value: kpis.has_student_attendance === false ? '—' : `${kpis.student_attendance_rate ?? 0}%`,
            sub: kpis.has_student_attendance === false ? 'لا توجد سجلات رصد في هذه الفترة' : 'المتوسط العام لكل الفروع',
            delta: kpis.student_attendance_delta ?? null,
            icon: UserCheck,
            accent: 'from-green-500 to-emerald-600',
            bgSoft: 'bg-green-50 dark:bg-green-950/30 text-green-700 dark:text-green-300',
        },
        {
            title: `حضور الموظفين (${periodLabel})`,
            value: kpis.has_employee_attendance === false ? '—' : `${kpis.employee_attendance_rate ?? 0}%`,
            sub: kpis.has_employee_attendance === false ? 'لا توجد سجلات رصد في هذه الفترة' : 'نسبة الالتزام بالدوام',
            delta: kpis.employee_attendance_delta ?? null,
            icon: Clock,
            accent: 'from-amber-500 to-orange-600',
            bgSoft: 'bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300',
        },
        {
            title: 'اعتمادات وطلبات معلقة',
            value: kpis.pending_approvals_total ?? ((kpis.pending_requests ?? 0) + (kpis.pending_leaves ?? 0)),
            sub: `طلبات/إجازات: ${(kpis.pending_requests ?? 0) + (kpis.pending_leaves ?? 0)} • تقارير: ${kpis.pending_reports ?? 0} • خصومات: ${kpis.pending_discounts ?? 0} • تقييمات: ${kpis.pending_appraisals ?? 0} • خطط: ${kpis.pending_study_plans ?? 0}`,
            icon: ClipboardList,
            accent: 'from-rose-500 to-pink-600',
            bgSoft: 'bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300',
        },
    ];

    const getHealthBadge = (score) => {
        if (score >= 75) return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300';
        if (score >= 50) return 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300';
        return 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300';
    };

    return (
        <AdminLayout activeMenu="لوحة القيادة التنفيذية">
            <Head title="لوحة تحكم رئيس مجلس الإدارة" />

            <div className="space-y-6 pb-10" dir="rtl">
                {/* Executive Hero Banner */}
                <div className="relative overflow-hidden rounded-3xl bg-gradient-to-l from-[#143d22] via-[#1c522c] to-[#0f2918] text-white p-6 md:p-8 shadow-xl">
                    <div className="absolute -left-16 -top-16 w-64 h-64 rounded-full bg-emerald-400/10 blur-3xl pointer-events-none" />
                    <div className="absolute right-1/3 -bottom-20 w-72 h-72 rounded-full bg-amber-400/10 blur-3xl pointer-events-none" />

                    <div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        <div>
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-emerald-200 text-xs font-bold mb-3">
                                <Sparkles size={14} />
                                <span>مكتب رئيس مجلس الإدارة — القيادة الشاملة للفروع</span>
                            </div>
                            <h1 className="text-2xl md:text-3xl font-black tracking-tight">
                                مرحباً، {auth?.user?.name || 'رئيس مجلس الإدارة'}
                            </h1>
                            <p className="text-emerald-100/85 text-sm font-medium mt-1.5 max-w-2xl">
                                متابعة لحظية لمؤشرات جميع فروع المدرسة مع صلاحية التعديل والاعتماد الكاملة والتنقل الفوري لإدارة أي فرع.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            {timeStr && (
                                <div className="px-3.5 py-2 rounded-xl bg-white/10 border border-white/15 text-xs font-bold text-white flex items-center gap-2">
                                    <Clock size={14} className="text-emerald-300" />
                                    <span>{timeStr}</span>
                                </div>
                            )}
                            <button
                                type="button"
                                onClick={handleRefresh}
                                disabled={refreshing}
                                title={cached_at ? `آخر تحديث: ${cached_at}` : 'تحديث البيانات'}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-black text-white transition-all disabled:opacity-60"
                            >
                                <RefreshCw size={14} className={refreshing ? 'animate-spin text-emerald-300' : 'text-emerald-300'} />
                                <span>تحديث</span>
                            </button>
                            {(isChairman || canManageExecutive) && (
                                <Link
                                    href={route('hr.branches')}
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white text-emerald-900 hover:bg-emerald-50 text-xs font-black shadow-md transition-all"
                                >
                                    <Store size={15} />
                                    إدارة الفروع والمدراء
                                </Link>
                            )}
                            {(isChairman || canExportExecutive) && (
                                <a
                                    href={route('executive.report.pdf', { period })}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-black shadow-md transition-all"
                                >
                                    <Printer size={15} />
                                    التقرير التنفيذي (PDF)
                                </a>
                            )}
                        </div>
                    </div>

                    {/* Period Filter Bar */}
                    <div className="relative z-10 mt-6 pt-4 border-t border-white/10 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-1.5 bg-black/20 p-1 rounded-xl">
                            {periodButtons.map((btn) => (
                                <button
                                    key={btn.key}
                                    type="button"
                                    onClick={() => handlePeriodChange(btn.key)}
                                    className={`px-3.5 py-1.5 rounded-lg text-xs font-black transition-all ${
                                        period === btn.key
                                            ? 'bg-white text-emerald-900 shadow-sm'
                                            : 'text-emerald-100/80 hover:text-white'
                                    }`}
                                >
                                    {btn.label}
                                </button>
                            ))}
                        </div>

                        <div className="flex flex-wrap items-center gap-4 text-xs font-bold text-emerald-100/90">
                            <span className="flex items-center gap-1.5">
                                <Eye size={14} className="text-emerald-300" />
                                زيارات صفية: <strong className="text-white">{kpis.classroom_visits_total ?? 0}</strong>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <FileText size={14} className="text-sky-300" />
                                تقارير مرفوعة: <strong className="text-white">{kpis.reports_total ?? 0}</strong>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <Trophy size={14} className="text-amber-300" />
                                إنجازات طلاب: <strong className="text-white">{kpis.achievements_total ?? 0}</strong>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <ShieldAlert size={14} className="text-rose-300" />
                                مخالفات: <strong className="text-white">{kpis.violations_total ?? 0}</strong>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <BookOpen size={14} className="text-violet-300" />
                                تحضيرات بانتظار المراجعة: <strong className="text-white">{kpis.unreviewed_preparations ?? 0}</strong>
                            </span>
                        </div>
                    </div>
                </div>

                {/* Global KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
                    {kpiCards.map((card, idx) => {
                        const Icon = card.icon;
                        const hasDelta = card.delta !== null && card.delta !== undefined;
                        return (
                            <div
                                key={idx}
                                className="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-sm hover:shadow-md transition-all flex flex-col justify-between gap-3"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-bold text-slate-500 dark:text-slate-400">{card.title}</span>
                                    <div className={`w-9 h-9 rounded-xl bg-gradient-to-br ${card.accent} text-white flex items-center justify-center shadow-sm`}>
                                        <Icon size={17} />
                                    </div>
                                </div>
                                <div>
                                    <div className="flex items-baseline justify-between gap-2">
                                        <div className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                                            {card.value}
                                        </div>
                                        {hasDelta && (
                                            <span
                                                title="مقارنة بالفترة السابقة المماثلة"
                                                className={`inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full text-[10px] font-black ${
                                                    card.delta >= 0
                                                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                        : 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300'
                                                }`}
                                            >
                                                {card.delta >= 0 ? <TrendingUp size={10} /> : <TrendingDown size={10} />}
                                                {card.delta >= 0 ? `+${card.delta}%` : `${card.delta}%`}
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                        {card.sub}
                                    </p>
                                </div>
                            </div>
                        );
                    })}
                </div>

                {/* Proactive Alerts */}
                {alerts.length > 0 && (
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-amber-200/80 dark:border-amber-900/50 p-5 shadow-sm">
                        <div className="flex items-center justify-between gap-2 mb-3.5">
                            <h2 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2">
                                <AlertTriangle size={18} className="text-amber-500" />
                                تنبيهات تحتاج تدخلك ({alerts.length})
                            </h2>
                            <span className="text-[11px] font-bold text-slate-400">رصد استباقي تلقائي</span>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                            {alerts.map((al) => {
                                const styleMap = {
                                    critical: 'bg-rose-50/70 dark:bg-rose-950/20 border-rose-200 dark:border-rose-900/60 text-rose-800 dark:text-rose-200',
                                    warning: 'bg-amber-50/70 dark:bg-amber-950/20 border-amber-200 dark:border-amber-900/60 text-amber-800 dark:text-amber-200',
                                    info: 'bg-sky-50/70 dark:bg-sky-950/20 border-sky-200 dark:border-sky-900/60 text-sky-800 dark:text-sky-200',
                                };
                                const badgeMap = {
                                    critical: 'bg-rose-600 text-white',
                                    warning: 'bg-amber-500 text-white',
                                    info: 'bg-sky-600 text-white',
                                };
                                const labelMap = { critical: 'حرج', warning: 'تنبيه', info: 'معلومة' };
                                return (
                                    <div
                                        key={al.id}
                                        className={`rounded-2xl border p-3.5 flex items-start justify-between gap-3 ${styleMap[al.severity] || styleMap.info}`}
                                    >
                                        <div className="space-y-1 min-w-0">
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-black ${badgeMap[al.severity] || badgeMap.info}`}>
                                                    {labelMap[al.severity] || 'تنبيه'}
                                                </span>
                                                <span className="text-xs font-black">{al.title}</span>
                                            </div>
                                            <p className="text-[11px] font-semibold opacity-85">{al.description}</p>
                                        </div>
                                        {al.action_url && (
                                            <Link
                                                href={al.action_url}
                                                className="shrink-0 px-3 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-current/20 text-[11px] font-black hover:opacity-90 transition-opacity"
                                            >
                                                {al.action_label || 'عرض'}
                                            </Link>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Branch Comparison Scorecard */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="p-5 md:p-6 border-b border-slate-100 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 className="text-lg font-black text-slate-800 dark:text-white flex items-center gap-2">
                                <Building2 size={20} className="text-emerald-600" />
                                مصفوفة إدارة ومقارنة فروع المدرسة
                            </h2>
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-0.5">
                                اختر أي فرع للدخول المباشر وإدارته بالكامل أو استعراض ملفه التنفيذي
                            </p>
                        </div>

                        <div className="flex items-center gap-2.5 flex-wrap">
                            <div className="relative">
                                <Search size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={branchSearch}
                                    onChange={(e) => setBranchSearch(e.target.value)}
                                    placeholder="بحث باسم الفرع أو المدير..."
                                    className="pr-9 pl-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 focus:border-emerald-500 focus:ring-emerald-500 w-56"
                                />
                            </div>
                            <div className="flex bg-slate-100 dark:bg-slate-800 p-1 rounded-xl">
                                <button
                                    type="button"
                                    onClick={() => setBranchView('table')}
                                    className={`p-1.5 rounded-lg transition-colors ${
                                        branchView === 'table'
                                            ? 'bg-white dark:bg-slate-700 text-emerald-600 shadow-sm'
                                            : 'text-slate-500'
                                    }`}
                                    title="عرض جدولي"
                                >
                                    <List size={16} />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setBranchView('cards')}
                                    className={`p-1.5 rounded-lg transition-colors ${
                                        branchView === 'cards'
                                            ? 'bg-white dark:bg-slate-700 text-emerald-600 shadow-sm'
                                            : 'text-slate-500'
                                    }`}
                                    title="عرض بطاقات"
                                >
                                    <LayoutGrid size={16} />
                                </button>
                            </div>
                        </div>
                    </div>

                    {branchView === 'table' ? (
                        <div className="overflow-x-auto">
                            <table className="w-full text-right text-xs">
                                <thead className="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 font-black border-b border-slate-100 dark:border-slate-800">
                                    <tr>
                                        <th className="px-5 py-3.5">الفرع ومديره</th>
                                        <th className="px-4 py-3.5 text-center">الحالة</th>
                                        <th className="px-4 py-3.5 text-center">الطلاب / الشعب</th>
                                        <th className="px-4 py-3.5 text-center">الموظفون / المعلمون</th>
                                        <th className="px-4 py-3.5 text-center">حضور الطلاب</th>
                                        <th className="px-4 py-3.5 text-center">حضور الموظفين</th>
                                        <th className="px-4 py-3.5 text-center">النقل والعيادة</th>
                                        <th className="px-4 py-3.5 text-center">طلبات معلقة</th>
                                        <th className="px-4 py-3.5 text-center">المؤشر العام</th>
                                        <th className="px-5 py-3.5 text-center">إدارة الفرع</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {filteredBranches.map((b) => {
                                        const isCurrent = Number(chairmanActiveBranch?.id) === Number(b.id);
                                        return (
                                            <tr
                                                key={b.id}
                                                className={`hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors ${
                                                    isCurrent ? 'bg-emerald-50/40 dark:bg-emerald-950/15' : ''
                                                }`}
                                            >
                                                <td className="px-5 py-4">
                                                    <div className="font-black text-sm text-slate-800 dark:text-white flex items-center gap-2">
                                                        <span>{b.name}</span>
                                                        {isCurrent && (
                                                            <span className="px-2 py-0.5 rounded-full text-[10px] bg-emerald-100 text-emerald-700 font-black">
                                                                نشط الآن
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mt-0.5">
                                                        المدير: {b.manager_name} {b.phone ? `• ${b.phone}` : ''}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-4 text-center">
                                                    {b.is_active ? (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 font-black text-[11px]">
                                                            <CheckCircle2 size={12} /> نشط
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 font-black text-[11px]">
                                                            <XCircle size={12} /> متوقف
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-4 text-center font-black text-slate-800 dark:text-white">
                                                    {Number(b.students_count).toLocaleString('en-US')}
                                                    <span className="block text-[10px] font-semibold text-slate-400">{b.divisions_count} شعبة</span>
                                                </td>
                                                <td className="px-4 py-4 text-center font-black text-slate-800 dark:text-white">
                                                    {b.employees_count}
                                                    <span className="block text-[10px] font-semibold text-slate-400">{b.teachers_count} معلم</span>
                                                </td>
                                                <td className="px-4 py-4 text-center">
                                                    {b.has_student_attendance === false ? (
                                                        <span className="text-[11px] font-bold text-slate-400">غير مرصود</span>
                                                    ) : (
                                                        <>
                                                            <div className="font-black text-slate-800 dark:text-white">{b.student_attendance_rate}%</div>
                                                            <div className="w-20 h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full mx-auto mt-1 overflow-hidden">
                                                                <div className="h-full bg-sky-500 rounded-full" style={{ width: `${Math.min(100, b.student_attendance_rate)}%` }} />
                                                            </div>
                                                        </>
                                                    )}
                                                </td>
                                                <td className="px-4 py-4 text-center">
                                                    {b.has_employee_attendance === false ? (
                                                        <span className="text-[11px] font-bold text-slate-400">غير مرصود</span>
                                                    ) : (
                                                        <>
                                                            <div className="font-black text-slate-800 dark:text-white">{b.employee_attendance_rate}%</div>
                                                            <div className="w-20 h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full mx-auto mt-1 overflow-hidden">
                                                                <div className="h-full bg-emerald-500 rounded-full" style={{ width: `${Math.min(100, b.employee_attendance_rate)}%` }} />
                                                            </div>
                                                        </>
                                                    )}
                                                </td>
                                                <td className="px-4 py-4 text-center">
                                                    <div className="space-y-1 text-[11px] font-bold">
                                                        <div className="inline-flex items-center gap-1 text-sky-700 dark:text-sky-300 tabular-nums">
                                                            <Bus size={12} />
                                                            <span>{b.transport_subscribers ?? 0}</span>
                                                            <span className="text-slate-400">({Number(b.transport_occupancy_rate ?? 0).toFixed(0)}%)</span>
                                                        </div>
                                                        {(b.transport_expired_docs ?? 0) > 0 && (
                                                            <div className="text-[10px] font-bold text-rose-600 dark:text-rose-400 tabular-nums">
                                                                وثائق منتهية: {b.transport_expired_docs}
                                                            </div>
                                                        )}
                                                        <div className="flex items-center justify-center gap-1 text-emerald-700 dark:text-emerald-300 tabular-nums">
                                                            <Stethoscope size={12} />
                                                            <span>{b.clinic_visits_count ?? 0}</span>
                                                            {(b.clinic_emergencies_count ?? 0) > 0 && (
                                                                <span className="px-1.5 py-0 rounded bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 text-[10px]">
                                                                    {b.clinic_emergencies_count} طارئة
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-4 text-center">
                                                    <span className={`px-2.5 py-1 rounded-full font-black text-xs ${
                                                        (b.pending_requests + b.pending_leaves) > 0
                                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'
                                                            : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'
                                                    }`}>
                                                        {b.pending_requests + b.pending_leaves}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-4 text-center">
                                                    <span
                                                        title={b.health_breakdown || ''}
                                                        className={`px-2.5 py-1 rounded-full font-black text-xs cursor-help ${getHealthBadge(b.health_score)}`}
                                                    >
                                                        {b.health_score}%
                                                    </span>
                                                </td>
                                                <td className="px-5 py-4">
                                                    <div className="flex items-center justify-center gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() => handleEnterBranch(b.id, '/academic/students')}
                                                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-[11px] shadow-sm transition-colors"
                                                        >
                                                            <span>إدارة الفرع</span>
                                                            <ArrowLeft size={12} />
                                                        </button>
                                                        <Link
                                                            href={route('executive.branches.show', b.id)}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-bold text-[11px] transition-colors"
                                                        >
                                                            <Eye size={12} />
                                                            الملف
                                                        </Link>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {filteredBranches.length === 0 && (
                                        <tr>
                                            <td colSpan={10} className="px-6 py-10 text-center text-slate-400 font-bold">
                                                لا توجد فروع مطابقة للبحث.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="p-5 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            {filteredBranches.map((b) => (
                                <div
                                    key={b.id}
                                    className="rounded-2xl border border-slate-200 dark:border-slate-800 p-5 bg-slate-50/50 dark:bg-slate-800/30 flex flex-col justify-between gap-4 hover:border-emerald-300 transition-all"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <h3 className="text-base font-black text-slate-800 dark:text-white">{b.name}</h3>
                                            <p className="text-xs font-semibold text-slate-500 mt-0.5">المدير: {b.manager_name}</p>
                                        </div>
                                        <span
                                            title={b.health_breakdown || ''}
                                            className={`px-2.5 py-1 rounded-full text-xs font-black cursor-help ${getHealthBadge(b.health_score)}`}
                                        >
                                            {b.health_score}%
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2 text-center">
                                        <div className="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-800">
                                            <div className="text-sm font-black text-slate-800 dark:text-white">{b.students_count}</div>
                                            <div className="text-[10px] font-bold text-slate-400">طالب</div>
                                        </div>
                                        <div className="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-800">
                                            <div className="text-sm font-black text-slate-800 dark:text-white">{b.employees_count}</div>
                                            <div className="text-[10px] font-bold text-slate-400">موظف</div>
                                        </div>
                                        <div className="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-800">
                                            <div className="text-sm font-black text-amber-600">{b.pending_requests + b.pending_leaves}</div>
                                            <div className="text-[10px] font-bold text-slate-400">طلب معلق</div>
                                        </div>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 text-[11px] font-bold text-slate-600 dark:text-slate-300 pt-1">
                                        <span className="inline-flex items-center gap-1 tabular-nums">
                                            <Bus size={12} className="text-sky-600" />
                                            {b.transport_subscribers ?? 0} مشترك ({Number(b.transport_occupancy_rate ?? 0).toFixed(0)}%)
                                        </span>
                                        <span className="inline-flex items-center gap-1 tabular-nums">
                                            <Stethoscope size={12} className="text-emerald-600" />
                                            {b.clinic_visits_count ?? 0} زيارة
                                            {(b.clinic_emergencies_count ?? 0) > 0 && (
                                                <span className="text-rose-600">({b.clinic_emergencies_count} طارئة)</span>
                                            )}
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-2 pt-2 border-t border-slate-200/70 dark:border-slate-700/70">
                                        <button
                                            type="button"
                                            onClick={() => handleEnterBranch(b.id, '/academic/students')}
                                            className="flex-1 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs transition-colors"
                                        >
                                            دخول وإدارة الفرع
                                        </button>
                                        <Link
                                            href={route('executive.branches.show', b.id)}
                                            className="px-3.5 py-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 font-bold text-xs hover:bg-slate-100 transition-colors"
                                        >
                                            التفاصيل
                                        </Link>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Transport & Clinic Executive Summary Row */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    {/* Transport Summary Card */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-5 space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="w-9 h-9 rounded-md bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 flex items-center justify-center text-sky-700 dark:text-sky-300">
                                    <Bus size={18} />
                                </div>
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white">قطاع النقل والمواصلات المدرسية</h2>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">الأسطول، الإشغال، رحلات اليوم، والوثائق المنتهية</p>
                                </div>
                            </div>
                            <Link
                                href={route('transport.dashboard')}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                لوحة النقل <ArrowLeft size={13} />
                            </Link>
                        </div>

                        <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5 text-center">
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <p className="text-[11px] text-slate-500 font-bold">الحافلات النشطة</p>
                                <p className="text-sm font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{transport_summary.active_vehicles ?? 0}</p>
                            </div>
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <p className="text-[11px] text-slate-500 font-bold">المشتركون</p>
                                <p className="text-sm font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{transport_summary.subscribers ?? 0}</p>
                            </div>
                            <div className="p-2.5 rounded-md bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/70 dark:border-sky-800/70">
                                <p className="text-[11px] text-sky-700 dark:text-sky-300 font-bold">نسبة الإشغال</p>
                                <p className="text-sm font-bold text-sky-800 dark:text-sky-200 tabular-nums mt-0.5">{Number(transport_summary.occupancy_rate ?? 0).toFixed(1)}%</p>
                            </div>
                            <div className="p-2.5 rounded-md bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/70 dark:border-emerald-800/70">
                                <p className="text-[11px] text-emerald-700 dark:text-emerald-300 font-bold">رحلات اليوم</p>
                                <p className="text-sm font-bold text-emerald-800 dark:text-emerald-200 tabular-nums mt-0.5">{transport_summary.today_trips ?? 0}</p>
                            </div>
                            <div className={`p-2.5 rounded-md border ${
                                (transport_summary.expired_docs ?? 0) > 0
                                    ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800'
                                    : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/70 dark:border-slate-700/70'
                            }`}>
                                <p className={`text-[11px] font-bold ${(transport_summary.expired_docs ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500'}`}>وثائق منتهية</p>
                                <p className={`text-sm font-bold tabular-nums mt-0.5 ${(transport_summary.expired_docs ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`}>{transport_summary.expired_docs ?? 0}</p>
                            </div>
                        </div>
                    </div>

                    {/* Clinic Summary Card */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-5 space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="w-9 h-9 rounded-md bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-center justify-center text-emerald-700 dark:text-emerald-300">
                                    <Stethoscope size={18} />
                                </div>
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white">قطاع العيادة المدرسية ({periodLabel})</h2>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">زيارات العيادة والحالات الطارئة والإحالات للمنزل</p>
                                </div>
                            </div>
                            <Link
                                href={route('clinic.index')}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                لوحة العيادة <ArrowLeft size={13} />
                            </Link>
                        </div>

                        <div className="grid grid-cols-3 gap-2.5 text-center">
                            <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <p className="text-[11px] text-slate-500 font-bold">إجمالي الزيارات</p>
                                <p className="text-base font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{clinic_summary.visits_total ?? 0}</p>
                            </div>
                            <div className={`p-3 rounded-md border ${
                                (clinic_summary.emergencies_total ?? 0) > 0
                                    ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800'
                                    : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/70 dark:border-slate-700/70'
                            }`}>
                                <p className={`text-[11px] font-bold ${(clinic_summary.emergencies_total ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500'}`}>الحالات الطارئة</p>
                                <p className={`text-base font-bold tabular-nums mt-0.5 ${(clinic_summary.emergencies_total ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`}>{clinic_summary.emergencies_total ?? 0}</p>
                            </div>
                            <div className="p-3 rounded-md bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70 dark:border-amber-800/70">
                                <p className="text-[11px] text-amber-700 dark:text-amber-300 font-bold">إرسال للمنزل</p>
                                <p className="text-base font-bold text-amber-800 dark:text-amber-200 tabular-nums mt-0.5">{clinic_summary.sent_home_total ?? 0}</p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Visual Analytics Row */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {/* Branch Student Volume Comparison */}
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                        <h3 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2 mb-4">
                            <TrendingUp size={18} className="text-sky-600" />
                            توزيع حجم الطلاب والكادر بين الفروع
                        </h3>
                        <div className="space-y-4">
                            {branchesMatrix.map((b) => {
                                const widthPct = Math.max(4, Math.round((Number(b.students_count || 0) / maxBranchStudents) * 100));
                                return (
                                    <div key={b.id} className="space-y-1.5">
                                        <div className="flex items-center justify-between text-xs font-bold">
                                            <span className="text-slate-700 dark:text-slate-200">{b.name}</span>
                                            <span className="text-slate-500 dark:text-slate-400">
                                                <strong className="text-slate-800 dark:text-white">{b.students_count}</strong> طالب • {b.employees_count} موظف
                                            </span>
                                        </div>
                                        <div className="w-full h-3 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                            <div
                                                className="h-full rounded-full bg-gradient-to-l from-emerald-500 to-sky-500 transition-all duration-500"
                                                style={{ width: `${widthPct}%` }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* 7-Day Attendance Trend */}
                    <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm">
                        <div className="flex items-center justify-between mb-4">
                            <h3 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2">
                                <Activity size={18} className="text-emerald-600" />
                                اتجاه الحضور العام لآخر 7 أيام
                            </h3>
                            <div className="flex items-center gap-3 text-[11px] font-bold">
                                <span className="flex items-center gap-1 text-emerald-600">
                                    <span className="w-2.5 h-2.5 rounded-sm bg-emerald-500" /> الموظفون
                                </span>
                                <span className="flex items-center gap-1 text-sky-600">
                                    <span className="w-2.5 h-2.5 rounded-sm bg-sky-500" /> الطلاب
                                </span>
                            </div>
                        </div>

                        <div className="grid grid-cols-7 gap-2 items-end h-44 pt-4">
                            {attendanceTrend.map((day, i) => (
                                <div key={i} className="flex flex-col items-center gap-1.5 h-full justify-end">
                                    <div className="w-full flex items-end justify-center gap-1 h-32">
                                        <div
                                            title={`حضور الموظفين: ${day.employee_rate}%`}
                                            className="w-3 rounded-t-md bg-emerald-500 transition-all"
                                            style={{ height: `${Math.max(6, day.employee_rate)}%` }}
                                        />
                                        <div
                                            title={`حضور الطلاب: ${day.student_rate}%`}
                                            className="w-3 rounded-t-md bg-sky-500 transition-all"
                                            style={{ height: `${Math.max(6, day.student_rate)}%` }}
                                        />
                                    </div>
                                    <div className="text-[10px] font-black text-slate-600 dark:text-slate-300 truncate">{day.day}</div>
                                    <div className="text-[9px] font-mono text-slate-400">{day.date}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Executive Action & Oversight Center */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="px-6 pt-5 pb-3 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                        <h3 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2">
                            <Briefcase size={18} className="text-amber-600" />
                            مركز المتابعة والقرارات التنفيذية (جميع الفروع)
                        </h3>

                        <div className="flex flex-wrap gap-1.5 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl">
                            {[
                                { id: 'requests', label: `الطلبات المعلقة (${actionCenter.pending_requests?.length || 0})` },
                                { id: 'reports', label: `أحدث التقارير (${actionCenter.recent_reports?.length || 0})` },
                                { id: 'appraisals', label: `التقييمات (${actionCenter.pending_appraisals?.length || 0})` },
                                { id: 'activities', label: 'سجل النشاطات' },
                                { id: 'news', label: `أحدث الأخبار (${latestNews.length})` },
                            ].map((t) => (
                                <button
                                    key={t.id}
                                    type="button"
                                    onClick={() => setActionTab(t.id)}
                                    className={`px-3 py-1.5 rounded-lg text-xs font-black transition-all ${
                                        actionTab === t.id
                                            ? 'bg-white dark:bg-slate-700 text-emerald-700 dark:text-emerald-300 shadow-sm'
                                            : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'
                                    }`}
                                >
                                    {t.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="p-5">
                        {actionTab === 'requests' && (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {(actionCenter.pending_requests || []).map((req) => (
                                    <div key={req.id} className="py-3 flex items-center justify-between gap-3">
                                        <div>
                                            <div className="text-sm font-black text-slate-800 dark:text-white">{req.user_name}</div>
                                            <div className="text-xs font-semibold text-slate-500">
                                                {req.type} • <span className="text-emerald-600 font-bold">{req.branch_name}</span> • {req.created_at}
                                            </div>
                                        </div>
                                        {req.branch_id && (
                                            <button
                                                type="button"
                                                onClick={() => handleEnterBranch(req.branch_id, '/hr/requests')}
                                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-black transition-colors"
                                            >
                                                مراجعة واعتماد
                                                <ExternalLink size={12} />
                                            </button>
                                        )}
                                    </div>
                                ))}
                                {(!actionCenter.pending_requests || actionCenter.pending_requests.length === 0) && (
                                    <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد طلبات معلقة حالياً في جميع الفروع.</p>
                                )}
                            </div>
                        )}

                        {actionTab === 'reports' && (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {(actionCenter.recent_reports || []).map((rep) => (
                                    <div key={rep.id} className="py-3 flex items-center justify-between gap-3">
                                        <div>
                                            <div className="text-sm font-black text-slate-800 dark:text-white">{rep.template_name}</div>
                                            <div className="text-xs font-semibold text-slate-500">
                                                مقدم من: {rep.submitter} • <span className="text-emerald-600 font-bold">{rep.branch_name}</span> • {rep.created_at}
                                            </div>
                                        </div>
                                        <Link
                                            href={route('reports.show', rep.id)}
                                            className="px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 text-slate-700 dark:text-slate-200 text-xs font-black transition-colors"
                                        >
                                            عرض التقرير
                                        </Link>
                                    </div>
                                ))}
                                {(!actionCenter.recent_reports || actionCenter.recent_reports.length === 0) && (
                                    <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد تقارير مرفوعة مؤخراً.</p>
                                )}
                            </div>
                        )}

                        {actionTab === 'appraisals' && (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {(actionCenter.pending_appraisals || []).map((app) => (
                                    <div key={app.id} className="py-3 flex items-center justify-between gap-3">
                                        <div>
                                            <div className="text-sm font-black text-slate-800 dark:text-white">{app.employee_name}</div>
                                            <div className="text-xs font-semibold text-slate-500">
                                                {app.cycle_name} • <span className="text-emerald-600 font-bold">{app.branch_name}</span>
                                            </div>
                                        </div>
                                        {app.branch_id && (
                                            <button
                                                type="button"
                                                onClick={() => handleEnterBranch(app.branch_id, '/hr/appraisals')}
                                                className="px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-black transition-colors"
                                            >
                                                فتح التقييمات
                                            </button>
                                        )}
                                    </div>
                                ))}
                                {(!actionCenter.pending_appraisals || actionCenter.pending_appraisals.length === 0) && (
                                    <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد تقييمات معلقة حالياً.</p>
                                )}
                            </div>
                        )}

                        {actionTab === 'activities' && (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {(actionCenter.recent_activities || []).map((act) => (
                                    <div key={act.id} className="py-2.5 flex items-center justify-between gap-3 text-xs">
                                        <div className="font-bold text-slate-700 dark:text-slate-200">
                                            {act.action} <span className="text-slate-400">— بواسطة {act.user}</span>
                                        </div>
                                        <div className="flex items-center gap-2 shrink-0 text-[11px] text-slate-500">
                                            <span className="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 font-bold">{act.branch_name}</span>
                                            <span>{act.time}</span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {actionTab === 'news' && (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {latestNews.map((item) => (
                                    <div key={item.id} className="py-3 flex items-center justify-between gap-3 text-xs">
                                        <div className="flex items-center gap-2.5 min-w-0">
                                            <Newspaper size={15} className="text-emerald-600 shrink-0" />
                                            <span className="font-black text-slate-800 dark:text-white truncate">{item.title}</span>
                                        </div>
                                        <div className="flex items-center gap-2 shrink-0">
                                            {item.category && (
                                                <span className="px-2.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-black">
                                                    {item.category}
                                                </span>
                                            )}
                                            <Link
                                                href={route('news.index')}
                                                className="px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 text-slate-700 dark:text-slate-200 font-bold text-[11px]"
                                            >
                                                الأخبار
                                            </Link>
                                        </div>
                                    </div>
                                ))}
                                {latestNews.length === 0 && (
                                    <p className="py-8 text-center text-xs font-bold text-slate-400">لا توجد أخبار منشورة حالياً.</p>
                                )}
                            </div>
                        )}
                    </div>
                </div>

                {/* Executive Student Finance Comparison */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-100 dark:border-slate-800 shadow-sm p-5 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="text-base font-black text-slate-900 dark:text-white">مؤشرات التحصيل المالي مقارنة بين الفروع</h2>
                            <p className="text-xs text-slate-500">ملخص فوري للرسوم الدراسية والتحصيل والمتأخرات عبر جميع الفروع</p>
                        </div>
                        <Link
                            href={route('finance.dashboard')}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700"
                        >
                            لوحة المالية <ArrowLeft size={14} />
                        </Link>
                    </div>

                    <div className="grid grid-cols-2 md:grid-cols-5 gap-3 text-center">
                        <div className="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800">
                            <p className="text-[11px] text-slate-500 font-bold">إجمالي الفواتير</p>
                            <p className="text-sm font-black text-slate-900 dark:text-white">{Number(finance_comparison?.grand_totals?.total_billed || 0).toLocaleString('en-US')}</p>
                        </div>
                        <div className="p-3 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30">
                            <p className="text-[11px] text-emerald-700 font-bold">إجمالي المحصّل</p>
                            <p className="text-sm font-black text-emerald-700">{Number(finance_comparison?.grand_totals?.total_collected || 0).toLocaleString('en-US')}</p>
                        </div>
                        <div className="p-3 rounded-2xl bg-amber-50 dark:bg-amber-950/30">
                            <p className="text-[11px] text-amber-700 font-bold">المتبقي</p>
                            <p className="text-sm font-black text-amber-700">{Number(finance_comparison?.grand_totals?.total_remaining || 0).toLocaleString('en-US')}</p>
                        </div>
                        <div className="p-3 rounded-2xl bg-rose-50 dark:bg-rose-950/30">
                            <p className="text-[11px] text-rose-700 font-bold">المتأخرات</p>
                            <p className="text-sm font-black text-rose-700">{Number(finance_comparison?.grand_totals?.total_overdue || 0).toLocaleString('en-US')}</p>
                        </div>
                        <div className="p-3 rounded-2xl bg-indigo-50 dark:bg-indigo-950/30">
                            <p className="text-[11px] text-indigo-700 font-bold">نسبة التحصيل</p>
                            <p className="text-sm font-black text-indigo-700">{Number(finance_comparison?.grand_totals?.collection_rate || 0).toFixed(1)}%</p>
                        </div>
                    </div>

                    {(finance_comparison?.branches || []).length > 0 && (
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800 text-slate-500">
                                    <tr>
                                        <th className="px-3 py-2.5">الفرع</th>
                                        <th className="px-3 py-2.5">الفواتير</th>
                                        <th className="px-3 py-2.5">المحصّل</th>
                                        <th className="px-3 py-2.5">المتبقي</th>
                                        <th className="px-3 py-2.5">المتأخرات</th>
                                        <th className="px-3 py-2.5">النسبة</th>
                                        <th className="px-3 py-2.5">المحجوبون</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {finance_comparison.branches.map((br) => (
                                        <tr key={br.branch_id}>
                                            <td className="px-3 py-2.5 font-bold">{br.branch_name}</td>
                                            <td className="px-3 py-2.5">{Number(br.total_billed || 0).toLocaleString('en-US')}</td>
                                            <td className="px-3 py-2.5 text-emerald-600 font-bold">{Number(br.total_collected || 0).toLocaleString('en-US')}</td>
                                            <td className="px-3 py-2.5">{Number(br.total_remaining || 0).toLocaleString('en-US')}</td>
                                            <td className="px-3 py-2.5 text-rose-600 font-bold">{Number(br.total_overdue || 0).toLocaleString('en-US')}</td>
                                            <td className="px-3 py-2.5 font-bold">{Number(br.collection_rate || 0).toFixed(1)}%</td>
                                            <td className="px-3 py-2.5">{br.blocked_students_count ?? 0}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                {/* Transport & Clinic Executive Summary Row */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    {/* Transport Summary Card */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-5 space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="w-9 h-9 rounded-md bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 flex items-center justify-center text-sky-700 dark:text-sky-300">
                                    <Bus size={18} />
                                </div>
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white">قطاع النقل والمواصلات المدرسية</h2>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">الأسطول، الإشغال، رحلات اليوم، والوثائق المنتهية</p>
                                </div>
                            </div>
                            <Link
                                href={route('transport.dashboard')}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                لوحة النقل <ArrowLeft size={13} />
                            </Link>
                        </div>

                        <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5 text-center">
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <p className="text-[11px] text-slate-500 font-bold">الحافلات النشطة</p>
                                <p className="text-sm font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{transport_summary.active_vehicles ?? 0}</p>
                            </div>
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <p className="text-[11px] text-slate-500 font-bold">المشتركون</p>
                                <p className="text-sm font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{transport_summary.subscribers ?? 0}</p>
                            </div>
                            <div className="p-2.5 rounded-md bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/70 dark:border-sky-800/70">
                                <p className="text-[11px] text-sky-700 dark:text-sky-300 font-bold">نسبة الإشغال</p>
                                <p className="text-sm font-bold text-sky-800 dark:text-sky-200 tabular-nums mt-0.5">{Number(transport_summary.occupancy_rate ?? 0).toFixed(1)}%</p>
                            </div>
                            <div className="p-2.5 rounded-md bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/70 dark:border-emerald-800/70">
                                <p className="text-[11px] text-emerald-700 dark:text-emerald-300 font-bold">رحلات اليوم</p>
                                <p className="text-sm font-bold text-emerald-800 dark:text-emerald-200 tabular-nums mt-0.5">{transport_summary.today_trips ?? 0}</p>
                            </div>
                            <div className={`p-2.5 rounded-md border ${
                                (transport_summary.expired_docs ?? 0) > 0
                                    ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800'
                                    : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/70 dark:border-slate-700/70'
                            }`}>
                                <p className={`text-[11px] font-bold ${(transport_summary.expired_docs ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500'}`}>وثائق منتهية</p>
                                <p className={`text-sm font-bold tabular-nums mt-0.5 ${(transport_summary.expired_docs ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`}>{transport_summary.expired_docs ?? 0}</p>
                            </div>
                        </div>
                    </div>

                    {/* Clinic Summary Card */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-5 space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="w-9 h-9 rounded-md bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-center justify-center text-emerald-700 dark:text-emerald-300">
                                    <Stethoscope size={18} />
                                </div>
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white">قطاع العيادة المدرسية ({periodLabel})</h2>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">زيارات العيادة والحالات الطارئة والإحالات للمنزل</p>
                                </div>
                            </div>
                            <Link
                                href={route('clinic.index')}
                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                لوحة العيادة <ArrowLeft size={13} />
                            </Link>
                        </div>

                        <div className="grid grid-cols-3 gap-2.5 text-center">
                            <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <p className="text-[11px] text-slate-500 font-bold">إجمالي الزيارات</p>
                                <p className="text-base font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{clinic_summary.visits_total ?? 0}</p>
                            </div>
                            <div className={`p-3 rounded-md border ${
                                (clinic_summary.emergencies_total ?? 0) > 0
                                    ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800'
                                    : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/70 dark:border-slate-700/70'
                            }`}>
                                <p className={`text-[11px] font-bold ${(clinic_summary.emergencies_total ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500'}`}>الحالات الطارئة</p>
                                <p className={`text-base font-bold tabular-nums mt-0.5 ${(clinic_summary.emergencies_total ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`}>{clinic_summary.emergencies_total ?? 0}</p>
                            </div>
                            <div className="p-3 rounded-md bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70 dark:border-amber-800/70">
                                <p className="text-[11px] text-amber-700 dark:text-amber-300 font-bold">إرسال للمنزل</p>
                                <p className="text-base font-bold text-amber-800 dark:text-amber-200 tabular-nums mt-0.5">{clinic_summary.sent_home_total ?? 0}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
