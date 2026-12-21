import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    AlertTriangle,
    ArrowDownLeft,
    ArrowRight,
    ArrowUpRight,
    BarChart3,
    Bell,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    CreditCard,
    Download,
    FileSpreadsheet,
    FileText,
    Filter,
    Landmark,
    PieChart,
    Printer,
    Receipt,
    RefreshCw,
    RotateCcw,
    Search,
    TrendingDown,
    TrendingUp,
    User,
    Users,
    Wallet,
    X,
} from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const pct = (part, total) => {
    const t = Number(total || 0);
    if (t <= 0) return 0;
    return Math.min(100, Math.round((Number(part || 0) / t) * 1000) / 10);
};

const METHOD_META = {
    cash: { label: 'نقدي', color: 'bg-emerald-500', soft: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', Icon: Wallet },
    bank_transfer: { label: 'تحويل بنكي', color: 'bg-indigo-500', soft: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300', Icon: Landmark },
    pos_card: { label: 'بطاقة / POS', color: 'bg-sky-500', soft: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300', Icon: CreditCard },
    cheque: { label: 'شيك', color: 'bg-amber-500', soft: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', Icon: FileText },
    online: { label: 'إلكتروني', color: 'bg-violet-500', soft: 'bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300', Icon: CreditCard },
};

const getMethodMeta = (m) =>
    METHOD_META[m] || {
        label: m || 'غير محدد',
        color: 'bg-slate-400',
        soft: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
        Icon: Wallet,
    };

const DirectionBadge = ({ direction }) => {
    if (direction === 'refund') {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200/70 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60">
                <ArrowUpRight size={11} />
                استرداد
            </span>
        );
    }
    if (direction === 'credit_note') {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/70 dark:bg-indigo-900/25 dark:text-indigo-300 dark:border-indigo-800/60">
                <FileText size={11} />
                إشعار دائن
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/70 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60">
            <ArrowDownLeft size={11} />
            قبض
        </span>
    );
};

const SeverityBadge = ({ days }) => {
    const d = Number(days || 0);
    if (d > 90) {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200/80 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/60 tabular-nums whitespace-nowrap">
                <AlertTriangle size={11} />
                {d} يوم
            </span>
        );
    }
    if (d > 60) {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-orange-50 text-orange-700 border border-orange-200/80 dark:bg-orange-900/30 dark:text-orange-300 dark:border-orange-800/60 tabular-nums whitespace-nowrap">
                <Clock size={11} />
                {d} يوم
            </span>
        );
    }
    if (d > 30) {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200/80 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/60 tabular-nums whitespace-nowrap">
                <Clock size={11} />
                {d} يوم
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200/80 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 tabular-nums whitespace-nowrap">
            {d} يوم
        </span>
    );
};

export default function FinanceReportsIndex({
    collectionReport,
    agingReport,
    setting,
    academicYears = [],
    grades = [],
    collectors = [],
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';

    const [tab, setTab] = useState('collection');
    const [dismissedFlash, setDismissedFlash] = useState(false);

    // Client-side search & bucket filter
    const [collectionSearch, setCollectionSearch] = useState('');
    const [agingSearch, setAgingSearch] = useState('');
    const [activeBucket, setActiveBucket] = useState('all'); // all | bucket_0_30 | bucket_31_60 | bucket_61_90 | bucket_over_90

    // Bulk remind modal
    const [showRemindModal, setShowRemindModal] = useState(false);
    const [remindMinDays, setRemindMinDays] = useState(30);
    const [sendingRemind, setSendingRemind] = useState(false);

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') setShowRemindModal(false);
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const applyFilter = (key, val) => {
        router.get(
            route('finance.reports.index'),
            { ...filters, [key]: val },
            { preserveState: true, preserveScroll: true }
        );
    };

    const queryStr = useMemo(
        () =>
            new URLSearchParams(
                Object.entries(filters).filter(([, v]) => v !== '' && v !== null && v !== undefined)
            ).toString(),
        [filters]
    );

    const payments = collectionReport?.payments || [];
    const byMethod = collectionReport?.by_method || [];
    const byCollector = useMemo(
        () => [...(collectionReport?.by_collector || [])].sort((a, b) => Number(b.total || 0) - Number(a.total || 0)),
        [collectionReport?.by_collector]
    );

    const filteredPayments = useMemo(() => {
        const q = collectionSearch.trim().toLowerCase();
        if (!q) return payments;
        return payments.filter((p) =>
            [
                p.receipt_number,
                p.reference_no,
                p.student?.user?.name,
                p.received_by?.name,
                getMethodMeta(p.payment_method).label,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [payments, collectionSearch]);

    const agingTotals = agingReport?.totals || {};
    const agingStudents = agingReport?.students || [];

    const filteredAgingStudents = useMemo(() => {
        const q = agingSearch.trim().toLowerCase();
        return agingStudents.filter((row) => {
            if (activeBucket !== 'all' && Number(row[activeBucket] || 0) <= 0) return false;
            if (!q) return true;
            return [row.student_name, row.grade_name].some((val) =>
                String(val || '').toLowerCase().includes(q)
            );
        });
    }, [agingStudents, agingSearch, activeBucket]);

    const remindCandidateCount = useMemo(
        () => agingStudents.filter((r) => Number(r.max_days_overdue || 0) >= remindMinDays).length,
        [agingStudents, remindMinDays]
    );

    const submitBulkRemind = (e) => {
        e.preventDefault();
        setSendingRemind(true);
        router.post(
            route('finance.reports.aging.remind'),
            {
                branch_id: filters.branch_id,
                academic_year_id: filters.academic_year_id,
                grade_id: filters.grade_id || null,
                min_days_overdue: remindMinDays,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSendingRemind(false);
                    setShowRemindModal(false);
                },
            }
        );
    };

    const totalOverdue = Number(agingTotals.total_overdue || 0);
    const totalReceipts = Number(collectionReport?.total_receipts || 0);

    return (
        <AdminLayout activeMenu="التقارير المالية">
            <Head title="التقارير المالية" />

            <div className="space-y-5">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200 shadow-sm">
                        <div className="flex items-center gap-2.5 text-sm font-bold">
                            <CheckCircle2 size={18} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors"
                        >
                            <X size={16} />
                        </button>
                    </div>
                )}

                {!dismissedFlash && flash?.error && (
                    <div className="flex items-start justify-between gap-3 p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200 shadow-sm">
                        <div className="flex items-center gap-2.5 text-sm font-bold">
                            <AlertCircle size={18} className="text-rose-600 dark:text-rose-400 shrink-0" />
                            <span>{flash.error}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded-lg hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors"
                        >
                            <X size={16} />
                        </button>
                    </div>
                )}

                {/* Hero Header Card */}
                <div className="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm">
                    <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-l from-indigo-600 via-emerald-500 to-teal-500" />
                    <div className="p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400">
                                <Link
                                    href={route('finance.payments.index')}
                                    className="inline-flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                >
                                    <ArrowRight size={13} />
                                    المالية وسندات القبض
                                </Link>
                                <span className="text-slate-300 dark:text-slate-700">/</span>
                                <span className="text-indigo-600 dark:text-indigo-400">التقارير والتحليلات المالية</span>
                            </div>

                            <div className="flex items-start sm:items-center gap-3.5">
                                <div className="p-3 rounded-2xl bg-gradient-to-br from-indigo-50 to-emerald-50 dark:from-indigo-900/30 dark:to-emerald-900/20 text-indigo-600 dark:text-indigo-400 border border-indigo-200/60 dark:border-indigo-800/50 shadow-sm shrink-0">
                                    <BarChart3 size={24} />
                                </div>
                                <div>
                                    <h1 className="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                        التقارير المالية
                                    </h1>
                                    <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                        تحليل شامل لحركة التحصيل حسب طرق الدفع والمحصلين، وتقرير أعمار الديون والمتأخرات مع التصدير والتذكير الجماعي.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            {canSwitchBranches && branches.length > 1 && (
                                <div className="relative">
                                    <Building2 size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <select
                                        value={filters.branch_id || ''}
                                        onChange={(e) => applyFilter('branch_id', e.target.value)}
                                        className="pr-9 pl-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-semibold focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all"
                                    >
                                        {branches.map((b) => (
                                            <option key={b.id} value={b.id}>{b.name}</option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            {/* Segmented Report Switcher */}
                            <div className="inline-flex p-1 rounded-2xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/60">
                                <button
                                    type="button"
                                    onClick={() => setTab('collection')}
                                    className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
                                        tab === 'collection'
                                            ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm'
                                            : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <TrendingUp size={15} />
                                    <span>تقرير التحصيل</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setTab('aging')}
                                    className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
                                        tab === 'aging'
                                            ? 'bg-white dark:bg-slate-900 text-rose-700 dark:text-rose-400 shadow-sm'
                                            : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <AlertTriangle size={15} />
                                    <span>أعمار الديون</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Contextual Filters Card */}
                <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                            <Filter size={14} className="text-indigo-500" />
                            <span>{tab === 'collection' ? 'معايير تقرير التحصيل' : 'معايير تقرير أعمار الديون'}</span>
                        </div>
                        {tab === 'collection' && (filters.from_date || filters.to_date) && (
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-600 dark:text-slate-300 font-mono">
                                <Calendar size={12} className="text-slate-400" />
                                {filters.from_date || '...'} ← {filters.to_date || '...'}
                            </span>
                        )}
                    </div>

                    {tab === 'collection' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <input
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <input
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">طريقة الدفع</label>
                                <select
                                    value={filters.payment_method || ''}
                                    onChange={(e) => applyFilter('payment_method', e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    <option value="">كل الطرق</option>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المحصّل</label>
                                <select
                                    value={filters.received_by || ''}
                                    onChange={(e) => applyFilter('received_by', e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    <option value="">كل المحصلين</option>
                                    {collectors.map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <select
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <select
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="flex items-end">
                                <div className="w-full px-3.5 py-2 rounded-xl bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-800/60 text-xs font-bold text-rose-700 dark:text-rose-300 flex items-center justify-between">
                                    <span>عدد الطلاب المتأخرين</span>
                                    <span className="text-sm font-extrabold tabular-nums">{agingStudents.length} طالب</span>
                                </div>
                            </div>
                        </div>
                    )}
                </div>

                {/* ==================== TAB 1: COLLECTION REPORT ==================== */}
                {tab === 'collection' && (
                    <div className="space-y-5">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-bold text-slate-500 dark:text-slate-400">
                                إجمالي العمليات المرحّلة: <strong className="text-slate-800 dark:text-white tabular-nums">{payments.length}</strong> سند
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.collection.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold shadow-sm transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.collection.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المقبوضات</p>
                                        <p className="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.total_receipts, symbol)}
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-900/25 text-emerald-600 dark:text-emerald-400">
                                        <TrendingUp size={20} />
                                    </div>
                                </div>
                            </div>

                            <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الاستردادات</p>
                                        <p className="text-2xl font-extrabold text-rose-600 dark:text-rose-400 mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.total_refunds, symbol)}
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-900/25 text-rose-600 dark:text-rose-400">
                                        <TrendingDown size={20} />
                                    </div>
                                </div>
                            </div>

                            <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إشعارات الدائن</p>
                                        <p className="text-2xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.total_credit_notes, symbol)}
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400">
                                        <FileText size={20} />
                                    </div>
                                </div>
                            </div>

                            <div className="relative overflow-hidden bg-gradient-to-br from-slate-900 to-indigo-950 dark:from-slate-800 dark:to-indigo-950 p-5 rounded-2xl shadow-sm text-white">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-300">صافي التحصيل الفعلي</p>
                                        <p className="text-2xl font-extrabold text-white mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.net_collected, symbol)}
                                        </p>
                                        <p className="text-[11px] text-emerald-300 font-semibold mt-1">
                                            بعد خصم الاستردادات
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-xl bg-white/10 text-emerald-300">
                                        <Wallet size={20} />
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Breakdowns: By Method & By Collector */}
                        {(byMethod.length > 0 || byCollector.length > 0) && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                {/* Payment Methods Breakdown */}
                                <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm space-y-4">
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-2">
                                            <PieChart size={16} className="text-emerald-600 dark:text-emerald-400" />
                                            <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">التوزيع حسب طريقة الدفع</h3>
                                        </div>
                                        <span className="text-[11px] font-bold text-slate-400">{byMethod.length} طرق</span>
                                    </div>

                                    {byMethod.length === 0 ? (
                                        <p className="text-xs text-slate-400 py-4 text-center">لا توجد بيانات في هذه الفترة</p>
                                    ) : (
                                        <div className="space-y-3.5">
                                            {byMethod.map((row) => {
                                                const meta = getMethodMeta(row.method);
                                                const Icon = meta.Icon;
                                                const share = pct(row.total, totalReceipts);
                                                return (
                                                    <div key={row.method} className="space-y-1.5">
                                                        <div className="flex items-center justify-between gap-2 text-xs">
                                                            <div className="flex items-center gap-2">
                                                                <span className={`p-1.5 rounded-lg ${meta.soft}`}>
                                                                    <Icon size={13} />
                                                                </span>
                                                                <span className="font-bold text-slate-800 dark:text-slate-100">{meta.label}</span>
                                                                <span className="text-[11px] text-slate-400 tabular-nums">({row.count} سند)</span>
                                                            </div>
                                                            <div className="flex items-center gap-2">
                                                                <span className="font-extrabold text-slate-900 dark:text-white tabular-nums">{fmt(row.total, symbol)}</span>
                                                                <span className="text-[11px] font-bold text-slate-400 w-11 text-left tabular-nums">{share}%</span>
                                                            </div>
                                                        </div>
                                                        <div className="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                            <div
                                                                className={`h-full rounded-full ${meta.color} transition-all duration-500`}
                                                                style={{ width: `${share}%` }}
                                                            />
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                {/* Collectors Breakdown */}
                                <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm space-y-4">
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-2">
                                            <Users size={16} className="text-indigo-600 dark:text-indigo-400" />
                                            <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">أداء المحصلين</h3>
                                        </div>
                                        <span className="text-[11px] font-bold text-slate-400">{byCollector.length} محصلين</span>
                                    </div>

                                    {byCollector.length === 0 ? (
                                        <p className="text-xs text-slate-400 py-4 text-center">لا توجد بيانات في هذه الفترة</p>
                                    ) : (
                                        <div className="space-y-3.5">
                                            {byCollector.slice(0, 6).map((c, idx) => {
                                                const share = pct(c.total, totalReceipts);
                                                return (
                                                    <div key={c.collector_id ?? idx} className="space-y-1.5">
                                                        <div className="flex items-center justify-between gap-2 text-xs">
                                                            <div className="flex items-center gap-2 min-w-0">
                                                                <span className="inline-flex items-center justify-center w-6 h-6 rounded-full bg-indigo-50 dark:bg-indigo-900/35 text-indigo-700 dark:text-indigo-300 text-[11px] font-extrabold shrink-0">
                                                                    {idx + 1}
                                                                </span>
                                                                <span className="font-bold text-slate-800 dark:text-slate-100 truncate">{c.collector_name}</span>
                                                                <span className="text-[11px] text-slate-400 tabular-nums shrink-0">({c.count})</span>
                                                            </div>
                                                            <div className="flex items-center gap-2 shrink-0">
                                                                <span className="font-extrabold text-slate-900 dark:text-white tabular-nums">{fmt(c.total, symbol)}</span>
                                                                <span className="text-[11px] font-bold text-slate-400 w-11 text-left tabular-nums">{share}%</span>
                                                            </div>
                                                        </div>
                                                        <div className="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                            <div
                                                                className="h-full rounded-full bg-indigo-500 transition-all duration-500"
                                                                style={{ width: `${share}%` }}
                                                            />
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Collection Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm overflow-hidden">
                            <div className="p-4 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Receipt size={16} className="text-emerald-600 dark:text-emerald-400" />
                                    <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">
                                        تفاصيل السندات والحركات
                                    </h3>
                                    <span className="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-600 dark:text-slate-300 tabular-nums">
                                        {filteredPayments.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-64">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={collectionSearch}
                                        onChange={(e) => setCollectionSearch(e.target.value)}
                                        placeholder="بحث برقم السند أو الطالب..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                    />
                                    {collectionSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setCollectionSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3.5 whitespace-nowrap">رقم السند</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">التاريخ</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">النوع</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">طريقة الدفع</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">المبلغ</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">المحصّل</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredPayments.length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="text-center py-14 px-4">
                                                    <div className="flex flex-col items-center gap-2.5">
                                                        <div className="p-3.5 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                            <FileSpreadsheet size={28} />
                                                        </div>
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            لا توجد سندات مطابقة للفلاتر المحددة
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredPayments.map((p) => {
                                                const meta = getMethodMeta(p.payment_method);
                                                const MethodIcon = meta.Icon;
                                                const isRefund = p.direction === 'refund';
                                                return (
                                                    <tr key={p.id} className="hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors">
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="font-extrabold font-mono text-[13px] text-slate-900 dark:text-white">
                                                                {p.receipt_number}
                                                            </div>
                                                            {p.reference_no && (
                                                                <div className="text-[10px] font-mono text-slate-400">#{p.reference_no}</div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums">
                                                            {String(p.payment_date || '').slice(0, 10) || '—'}
                                                        </td>
                                                        <td className="px-4 py-3 font-semibold text-slate-800 dark:text-slate-100">
                                                            {p.student?.user?.name || '—'}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <DirectionBadge direction={p.direction} />
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold ${meta.soft}`}>
                                                                <MethodIcon size={12} />
                                                                {meta.label}
                                                            </span>
                                                        </td>
                                                        <td className={`px-4 py-3 whitespace-nowrap font-extrabold tabular-nums ${isRefund ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                                            {isRefund ? '-' : ''}{fmt(p.amount, symbol)}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300">
                                                                <User size={13} className="text-slate-400" />
                                                                {p.received_by?.name || '—'}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                );
                                            })
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 2: AGING REPORT ==================== */}
                {tab === 'aging' && (
                    <div className="space-y-5">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    value={remindMinDays}
                                    onChange={(e) => setRemindMinDays(Number(e.target.value))}
                                    className="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-xs font-bold focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                >
                                    <option value={1}>كل المتأخرين (+1 يوم)</option>
                                    <option value={30}>المتأخرين +30 يوم</option>
                                    <option value={60}>المتأخرين +60 يوم</option>
                                    <option value={90}>المتأخرين +90 يوم</option>
                                </select>
                                <button
                                    type="button"
                                    onClick={() => setShowRemindModal(true)}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-sm transition-colors"
                                >
                                    <Bell size={14} />
                                    تذكير جماعي ({remindCandidateCount})
                                </button>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.aging.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold shadow-sm transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.aging.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* Interactive Aging Bucket KPIs */}
                        <div className="grid grid-cols-2 lg:grid-cols-5 gap-3.5">
                            {[
                                { key: 'bucket_0_30', label: '0 - 30 يوم', val: agingTotals.bucket_0_30, bar: 'bg-sky-500', text: 'text-sky-700 dark:text-sky-400', ring: 'border-sky-400 ring-2 ring-sky-400/25' },
                                { key: 'bucket_31_60', label: '31 - 60 يوم', val: agingTotals.bucket_31_60, bar: 'bg-amber-500', text: 'text-amber-700 dark:text-amber-400', ring: 'border-amber-400 ring-2 ring-amber-400/25' },
                                { key: 'bucket_61_90', label: '61 - 90 يوم', val: agingTotals.bucket_61_90, bar: 'bg-orange-500', text: 'text-orange-700 dark:text-orange-400', ring: 'border-orange-400 ring-2 ring-orange-400/25' },
                                { key: 'bucket_over_90', label: 'أكثر من 90 يوم', val: agingTotals.bucket_over_90, bar: 'bg-rose-600', text: 'text-rose-600 dark:text-rose-400', ring: 'border-rose-400 ring-2 ring-rose-400/25' },
                            ].map((b) => {
                                const share = pct(b.val, totalOverdue);
                                const isActive = activeBucket === b.key;
                                return (
                                    <button
                                        key={b.key}
                                        type="button"
                                        onClick={() => setActiveBucket(isActive ? 'all' : b.key)}
                                        className={`text-right bg-white dark:bg-slate-900 p-4 rounded-2xl border transition-all hover:shadow-md ${
                                            isActive ? b.ring : 'border-slate-200/70 dark:border-slate-800'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">{b.label}</p>
                                            <span className="text-[11px] font-bold text-slate-400 tabular-nums">{share}%</span>
                                        </div>
                                        <p className={`text-lg font-extrabold mt-1.5 tabular-nums ${b.text}`}>
                                            {fmt(b.val, symbol)}
                                        </p>
                                        <div className="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden mt-2.5">
                                            <div className={`h-full rounded-full ${b.bar}`} style={{ width: `${share}%` }} />
                                        </div>
                                    </button>
                                );
                            })}

                            <button
                                type="button"
                                onClick={() => setActiveBucket('all')}
                                className={`col-span-2 lg:col-span-1 text-right bg-gradient-to-br from-rose-600 to-rose-700 p-4 rounded-2xl shadow-sm text-white hover:opacity-95 transition-opacity ${
                                    activeBucket === 'all' ? 'ring-2 ring-rose-400/40' : ''
                                }`}
                            >
                                <p className="text-xs font-bold text-rose-100">إجمالي المتأخرات</p>
                                <p className="text-xl font-extrabold mt-1.5 tabular-nums">{fmt(totalOverdue, symbol)}</p>
                                <p className="text-[11px] text-rose-100/90 font-semibold mt-1.5 tabular-nums">
                                    {agingStudents.length} طالب متأخر
                                </p>
                            </button>
                        </div>

                        {/* Stacked Visual Distribution Bar */}
                        {totalOverdue > 0 && (
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm space-y-2.5">
                                <div className="flex items-center justify-between text-xs font-extrabold text-slate-700 dark:text-slate-200">
                                    <span>توزيع أعمار الديون</span>
                                    {activeBucket !== 'all' && (
                                        <button
                                            type="button"
                                            onClick={() => setActiveBucket('all')}
                                            className="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 hover:underline text-[11px]"
                                        >
                                            <RotateCcw size={12} />
                                            إظهار كل الشرائح
                                        </button>
                                    )}
                                </div>
                                <div className="h-3.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden flex">
                                    <div className="bg-sky-500 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_0_30, totalOverdue)}%` }} title={`0-30 يوم: ${pct(agingTotals.bucket_0_30, totalOverdue)}%`} />
                                    <div className="bg-amber-500 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_31_60, totalOverdue)}%` }} title={`31-60 يوم: ${pct(agingTotals.bucket_31_60, totalOverdue)}%`} />
                                    <div className="bg-orange-500 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_61_90, totalOverdue)}%` }} title={`61-90 يوم: ${pct(agingTotals.bucket_61_90, totalOverdue)}%`} />
                                    <div className="bg-rose-600 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_over_90, totalOverdue)}%` }} title={`+90 يوم: ${pct(agingTotals.bucket_over_90, totalOverdue)}%`} />
                                </div>
                                <div className="flex flex-wrap items-center gap-4 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded-full bg-sky-500" /> 0-30 يوم</span>
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded-full bg-amber-500" /> 31-60 يوم</span>
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded-full bg-orange-500" /> 61-90 يوم</span>
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded-full bg-rose-600" /> +90 يوم</span>
                                </div>
                            </div>
                        )}

                        {/* Aging Students Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm overflow-hidden">
                            <div className="p-4 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle size={16} className="text-rose-600 dark:text-rose-400" />
                                    <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">
                                        تفاصيل متأخرات الطلاب
                                    </h3>
                                    <span className="px-2 py-0.5 rounded-full bg-rose-50 dark:bg-rose-900/30 text-[11px] font-bold text-rose-700 dark:text-rose-300 tabular-nums">
                                        {filteredAgingStudents.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-64">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={agingSearch}
                                        onChange={(e) => setAgingSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب أو الصف..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                    />
                                    {agingSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setAgingSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الصف</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">0-30</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">31-60</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">61-90</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">+90</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الإجمالي</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap text-center">أقصى تأخير</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredAgingStudents.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="text-center py-14 px-4">
                                                    <div className="flex flex-col items-center gap-2.5">
                                                        <div className="p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-900/25 text-emerald-500">
                                                            <CheckCircle2 size={28} />
                                                        </div>
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {agingSearch || activeBucket !== 'all'
                                                                ? 'لا توجد نتائج مطابقة للبحث أو الشريحة المحددة'
                                                                : 'ممتاز! لا توجد متأخرات مسجلة ضمن المعايير الحالية'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredAgingStudents.map((row) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-3 font-bold text-slate-900 dark:text-white">
                                                        {row.student_name}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                                        {row.grade_name || '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums text-slate-600 dark:text-slate-300">
                                                        {Number(row.bucket_0_30) > 0 ? fmt(row.bucket_0_30, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums text-amber-700 dark:text-amber-400">
                                                        {Number(row.bucket_31_60) > 0 ? fmt(row.bucket_31_60, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums text-orange-700 dark:text-orange-400">
                                                        {Number(row.bucket_61_90) > 0 ? fmt(row.bucket_61_90, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-bold tabular-nums text-rose-600 dark:text-rose-400">
                                                        {Number(row.bucket_over_90) > 0 ? fmt(row.bucket_over_90, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 font-extrabold tabular-nums text-rose-700 dark:text-rose-300 whitespace-nowrap">
                                                        {fmt(row.total_overdue, symbol)}
                                                    </td>
                                                    <td className="px-4 py-3 text-center whitespace-nowrap">
                                                        <SeverityBadge days={row.max_days_overdue} />
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Bulk Remind Confirmation Modal (replaces window.confirm) */}
            {showRemindModal && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm"
                    onClick={() => setShowRemindModal(false)}
                >
                    <form
                        onSubmit={submitBulkRemind}
                        onClick={(e) => e.stopPropagation()}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md shadow-2xl border border-slate-200/70 dark:border-slate-800 overflow-hidden"
                    >
                        <div className="px-6 py-4 bg-amber-50/70 dark:bg-amber-950/30 border-b border-amber-200/70 dark:border-amber-800/50 flex items-center justify-between">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-xl bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300">
                                    <Bell size={18} />
                                </div>
                                <div>
                                    <h3 className="font-extrabold text-slate-900 dark:text-white text-sm">
                                        تأكيد إرسال تذكير جماعي
                                    </h3>
                                    <p className="text-[11px] text-amber-800 dark:text-amber-300 font-semibold">
                                        إشعارات متأخرات الأقساط لأولياء الأمور
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowRemindModal(false)}
                                className="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-amber-100/70 dark:hover:bg-slate-800 transition-colors"
                            >
                                <X size={17} />
                            </button>
                        </div>

                        <div className="p-6 space-y-4">
                            <p className="text-sm text-slate-700 dark:text-slate-200 leading-relaxed">
                                سيتم إرسال إشعار تذكير بالمتأخرات إلى أولياء أمور الطلاب الذين تجاوزت مدة تأخر أقساطهم{' '}
                                <strong className="text-amber-700 dark:text-amber-300 tabular-nums">{remindMinDays} يوم</strong>.
                            </p>
                            <div className="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700 text-xs">
                                <div>
                                    <span className="text-slate-400 block">عدد الطلاب المستهدفين</span>
                                    <span className="font-extrabold text-slate-900 dark:text-white text-base tabular-nums mt-0.5 block">
                                        {remindCandidateCount} طالب
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">الحد الأدنى للتأخير</span>
                                    <span className="font-extrabold text-amber-600 dark:text-amber-400 text-base tabular-nums mt-0.5 block">
                                        +{remindMinDays} يوم
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2 px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200/70 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowRemindModal(false)}
                                className="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={sendingRemind || remindCandidateCount === 0}
                                className="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-sm disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {sendingRemind && <RefreshCw size={14} className="animate-spin" />}
                                {sendingRemind ? 'جارٍ الإرسال...' : 'تأكيد الإرسال'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
