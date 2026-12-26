import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import Pagination from '@/Components/Pagination';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Building2,
    Calendar,
    CalendarClock,
    CheckCircle2,
    CheckSquare,
    Clock,
    Download,
    Edit3,
    FileText,
    Filter,
    Globe,
    History,
    Lock,
    Printer,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    User,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const methodLabel = (m) => ({
    cash: 'نقدي',
    bank_transfer: 'تحويل بنكي',
    pos_card: 'بطاقة / POS',
    cheque: 'شيك',
    online: 'إلكتروني',
}[m] || m || '—');

const parseYmd = (ymd) => {
    if (!ymd) return null;
    const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number);
    if (!y || !m || !d) return null;
    return new Date(y, m - 1, d);
};

const addOneDayYmd = (ymd) => {
    const dt = parseYmd(ymd);
    if (!dt) return '';
    dt.setDate(dt.getDate() + 1);
    const y = dt.getFullYear();
    const m = String(dt.getMonth() + 1).padStart(2, '0');
    const d = String(dt.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
};

const calcDaysDiff = (fromYmd, toYmd) => {
    const a = parseYmd(fromYmd);
    const b = parseYmd(toYmd);
    if (!a || !b) return 0;
    return Math.round((b - a) / 86400000);
};

const formatTimestamp = (ts) => {
    if (!ts) return { date: '—', time: '' };
    const clean = String(ts).replace('T', ' ').slice(0, 16);
    const [date, time] = clean.split(' ');
    return { date: date || '—', time: time || '' };
};

const QUICK_REASONS = [
    'تصحيح تاريخ تحويل بنكي حسب كشف البنك',
    'خطأ إدخال في تاريخ السند',
    'مطابقة مع إقفال الصندوق اليومي',
    'تعديل تاريخ تحصيل مؤكد من الإدارة المالية',
];

const DiffBadge = ({ diff, isVoided }) => {
    if (isVoided) {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 whitespace-nowrap">
                <X size={11} className="shrink-0" />
                سند ملغى
            </span>
        );
    }
    const d = Number(diff || 0);
    if (d < 0) {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60 whitespace-nowrap">
                <AlertTriangle size={11} className="shrink-0" />
                أثر رجعي ({Math.abs(d)} يوم)
            </span>
        );
    }
    if (d > 0) {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-rose-50 text-rose-800 border border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60 whitespace-nowrap">
                <ShieldAlert size={11} className="shrink-0" />
                مستقبلي (+{d} يوم)
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60 whitespace-nowrap">
            <CheckCircle2 size={11} className="shrink-0" />
            مطابق
        </span>
    );
};

const InitialAvatar = ({ name, tone = 'slate' }) => {
    const tones = {
        indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300',
        emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
        slate: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    };
    const ch = (name || '؟').trim().charAt(0);
    return (
        <span className={`inline-flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold shrink-0 ${tones[tone] || tones.slate}`}>
            {ch}
        </span>
    );
};

const FieldError = ({ message }) =>
    message ? (
        <p className="mt-1 text-xs font-medium text-rose-600 dark:text-rose-400 flex items-center gap-1">
            <AlertCircle size={12} className="shrink-0" />
            <span>{message}</span>
        </p>
    ) : null;

export default function FinancePaymentsDateMonitor({
    report = { kpis: {}, payments: { data: [] } },
    auditLogs = { data: [] },
    cashiers = [],
    setting,
    branches = [],
    canSwitchBranches = false,
    can = {},
    filters = {},
}) {
    const canEditDates = Boolean(can.edit_dates);
    const { flash = {}, errors = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const kpis = report?.kpis || {};
    const rows = report?.payments?.data || [];

    const [activeTab, setActiveTab] = useState(filters?.tab || 'monitor');
    const [selectedIds, setSelectedIds] = useState([]);
    const [searchInput, setSearchInput] = useState(filters.search || '');
    const [dismissedFlash, setDismissedFlash] = useState(false);

    // Modals
    const [editTarget, setEditTarget] = useState(null);
    const [singleNewDate, setSingleNewDate] = useState('');
    const [singleReason, setSingleReason] = useState('');
    const [savingSingle, setSavingSingle] = useState(false);

    const [showBulkModal, setShowBulkModal] = useState(false);
    const [bulkNewDate, setBulkNewDate] = useState(new Date().toISOString().slice(0, 10));
    const [bulkReason, setBulkReason] = useState('');
    const [savingBulk, setSavingBulk] = useState(false);

    const [historyTarget, setHistoryTarget] = useState(null);

    const today = new Date().toISOString().slice(0, 10);
    const minEditableDate = useMemo(
        () => (kpis.accounting_lock_date ? addOneDayYmd(kpis.accounting_lock_date) : ''),
        [kpis.accounting_lock_date]
    );

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        setSearchInput(filters.search || '');
    }, [filters.search]);

    useEffect(() => {
        if (filters?.tab && filters.tab !== activeTab) {
            setActiveTab(filters.tab);
        }
    }, [filters?.tab]);

    useEffect(() => {
        setSelectedIds([]);
    }, [report?.payments?.data]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setEditTarget(null);
                setShowBulkModal(false);
                setHistoryTarget(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const cleanParams = (obj) => {
        const out = { ...obj };
        Object.keys(out).forEach((k) => {
            if (out[k] === '' || out[k] === null || out[k] === undefined) {
                delete out[k];
            }
        });
        return out;
    };

    const applyFilters = (patch, tabOverride) => {
        const nextTab = tabOverride || activeTab;
        const next = cleanParams({
            ...filters,
            ...patch,
            tab: nextTab,
        });
        router.get(route('finance.payments.date-monitor.index'), next, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const applyFilter = (key, val) => {
        if (key === 'branch_id') {
            setSelectedIds([]);
            applyFilters({ branch_id: val, received_by: '', page: 1 });
            return;
        }
        applyFilters({ [key]: val, page: 1 });
    };

    const resetFilters = () => {
        setSearchInput('');
        setSelectedIds([]);
        router.get(
            route('finance.payments.date-monitor.index'),
            cleanParams({ branch_id: filters.branch_id, tab: activeTab }),
            { preserveState: true }
        );
    };

    const hasActiveFilters = Boolean(
        filters.search || filters.anomaly || filters.received_by || filters.from_date || filters.to_date
    );

    const switchTab = (tab) => {
        setActiveTab(tab);
        setSelectedIds([]);
        const next = cleanParams({
            branch_id: filters.branch_id,
            anomaly: filters.anomaly,
            from_date: filters.from_date,
            to_date: filters.to_date,
            received_by: filters.received_by,
            search: filters.search,
            tab,
        });
        router.get(route('finance.payments.date-monitor.index'), next, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const exportParams = cleanParams({
        branch_id: filters.branch_id,
        from_date: filters.from_date,
        to_date: filters.to_date,
        anomaly: filters.anomaly,
        received_by: filters.received_by,
        search: filters.search,
    });

    const toggleSelect = (id) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const editableRowsOnPage = useMemo(() => rows.filter((r) => r.can_edit_date), [rows]);
    const editableIdsOnPage = useMemo(() => editableRowsOnPage.map((r) => r.id), [editableRowsOnPage]);
    const allEditableSelected =
        editableIdsOnPage.length > 0 && editableIdsOnPage.every((id) => selectedIds.includes(id));

    const selectedTotalAmount = useMemo(() => {
        const set = new Set(selectedIds);
        return rows.reduce((sum, r) => (set.has(r.id) ? sum + Number(r.amount || 0) : sum), 0);
    }, [rows, selectedIds]);

    const openEditModal = (row) => {
        setEditTarget(row);
        setSingleNewDate(row.payment_date ? String(row.payment_date).slice(0, 10) : today);
        setSingleReason('');
    };

    const submitSingleChange = (e) => {
        e.preventDefault();
        if (!editTarget || !singleNewDate || !singleReason.trim()) return;
        setSavingSingle(true);
        router.post(
            route('finance.payments.change-date', editTarget.id),
            { new_date: singleNewDate, reason: singleReason.trim() },
            {
                preserveScroll: true,
                onFinish: () => setSavingSingle(false),
                onSuccess: () => {
                    setEditTarget(null);
                    setSingleReason('');
                },
            }
        );
    };

    const submitBulkChange = (e) => {
        e.preventDefault();
        if (selectedIds.length === 0 || !bulkNewDate || !bulkReason.trim()) return;
        setSavingBulk(true);
        router.post(
            route('finance.payments.bulk-change-date'),
            {
                branch_id: filters.branch_id,
                payment_ids: selectedIds,
                new_date: bulkNewDate,
                reason: bulkReason.trim(),
            },
            {
                preserveScroll: true,
                onFinish: () => setSavingBulk(false),
                onSuccess: () => {
                    setShowBulkModal(false);
                    setBulkReason('');
                    setSelectedIds([]);
                },
            }
        );
    };

    const toggleKpiAnomaly = (anomalyKey) => {
        setActiveTab('monitor');
        const nextAnomaly = filters.anomaly === anomalyKey ? '' : anomalyKey;
        applyFilters({ anomaly: nextAnomaly, page: 1 }, 'monitor');
    };

    const singleCurrentDate = editTarget ? String(editTarget.payment_date || '').slice(0, 10) : '';
    const singleShiftDays = editTarget && singleNewDate ? calcDaysDiff(singleCurrentDate, singleNewDate) : 0;

    return (
        <AdminLayout activeMenu="مراقب تواريخ السندات">
            <Head title="مراقب وتعديل تواريخ السندات" />

            <div className="space-y-4">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <CheckCircle2 size={17} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors"
                            aria-label="إغلاق التنبيه"
                        >
                            <X size={15} />
                        </button>
                    </div>
                )}

                {!dismissedFlash && flash?.error && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <AlertCircle size={17} className="text-rose-600 dark:text-rose-400 shrink-0" />
                            <span>{flash.error}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors"
                            aria-label="إغلاق التنبيه"
                        >
                            <X size={15} />
                        </button>
                    </div>
                )}

                {/* Header Card */}
                <div className="erp-page-header flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500 dark:text-slate-400">
                            <Link
                                href={route('finance.payments.index')}
                                className="inline-flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                            >
                                <ArrowRight size={13} />
                                سندات القبض والتحصيل
                            </Link>
                            <span className="text-slate-300 dark:text-slate-700">/</span>
                            <span className="text-slate-800 dark:text-slate-200 font-semibold">مراقب تواريخ السندات</span>
                        </div>

                        <div className="flex items-start sm:items-center gap-3">
                            <div className="p-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-amber-600 dark:text-amber-400 border border-slate-200 dark:border-slate-700 shrink-0">
                                <CalendarClock size={22} />
                            </div>
                            <div>
                                <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                                    مراقب وتعديل تواريخ السندات
                                </h1>
                                <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                    رصد السندات المؤرخة بأثر رجعي أو مستقبلي، مع تعديل مضبوط الصلاحيات ومزامنة تلقائية لدفتر الأستاذ وسجل تدقيق دائم.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        {canSwitchBranches && branches.length > 1 && (
                            <div className="relative">
                                <Building2 size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <FinanceSelect
                                    value={filters.branch_id || ''}
                                    onChange={(e) => applyFilter('branch_id', e.target.value)}
                                    className="pr-8 pl-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                                >
                                    {branches.map((b) => (
                                        <option key={b.id} value={b.id}>{b.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                        )}

                        <a
                            href={route('finance.payments.date-monitor.csv', { ...exportParams, tab: activeTab })}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-semibold transition-colors"
                        >
                            <Download size={15} />
                            <span>تصدير CSV</span>
                        </a>

                        <a
                            href={route('finance.payments.date-monitor.pdf', exportParams)}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-slate-900 dark:bg-slate-700 hover:bg-slate-800 dark:hover:bg-slate-600 text-white text-sm font-semibold transition-colors"
                        >
                            <Printer size={15} />
                            <span>تصدير PDF</span>
                        </a>
                    </div>
                </div>

                {/* KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    {/* Backdated */}
                    <button
                        type="button"
                        onClick={() => toggleKpiAnomaly('backdated')}
                        className={`text-right bg-white dark:bg-slate-900 p-4 rounded-lg border transition-colors ${
                            filters.anomaly === 'backdated'
                                ? 'border-amber-500 bg-amber-50/40 dark:bg-amber-950/20'
                                : 'border-slate-200 dark:border-slate-800 hover:border-amber-300 dark:hover:border-amber-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-medium text-slate-500 dark:text-slate-400">سندات بأثر رجعي</div>
                                <div className="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">
                                    {kpis.backdated_count ?? 0}
                                </div>
                                <div className="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-1">
                                    {filters.anomaly === 'backdated' ? 'مُفعّل — انقر لعرض الكل' : 'تاريخ السند أقدم من الإدخال'}
                                </div>
                            </div>
                            <div className="p-2 rounded-md bg-amber-50 dark:bg-amber-900/25 text-amber-600 dark:text-amber-400 border border-amber-200/70 dark:border-amber-800/50">
                                <AlertTriangle size={18} />
                            </div>
                        </div>
                    </button>

                    {/* Future */}
                    <button
                        type="button"
                        onClick={() => toggleKpiAnomaly('future')}
                        className={`text-right bg-white dark:bg-slate-900 p-4 rounded-lg border transition-colors ${
                            filters.anomaly === 'future'
                                ? 'border-rose-500 bg-rose-50/40 dark:bg-rose-950/20'
                                : 'border-slate-200 dark:border-slate-800 hover:border-rose-300 dark:hover:border-rose-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-medium text-slate-500 dark:text-slate-400">سندات بتاريخ مستقبلي</div>
                                <div className="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">
                                    {kpis.future_count ?? 0}
                                </div>
                                <div className="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-1">
                                    {filters.anomaly === 'future' ? 'مُفعّل — انقر لعرض الكل' : 'تاريخ السند بعد الإدخال'}
                                </div>
                            </div>
                            <div className="p-2 rounded-md bg-rose-50 dark:bg-rose-900/25 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-800/50">
                                <ShieldAlert size={18} />
                            </div>
                        </div>
                    </button>

                    {/* Modified */}
                    <button
                        type="button"
                        onClick={() => toggleKpiAnomaly('modified')}
                        className={`text-right bg-white dark:bg-slate-900 p-4 rounded-lg border transition-colors ${
                            filters.anomaly === 'modified'
                                ? 'border-indigo-500 bg-indigo-50/40 dark:bg-indigo-950/20'
                                : 'border-slate-200 dark:border-slate-800 hover:border-indigo-300 dark:hover:border-indigo-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-medium text-slate-500 dark:text-slate-400">سندات معدّل تاريخها</div>
                                <div className="flex items-baseline gap-2 mt-1">
                                    <span className="text-2xl font-bold text-indigo-600 dark:text-indigo-400 tabular-nums">
                                        {kpis.modified_count ?? 0}
                                    </span>
                                    <span className="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/70 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/50 tabular-nums">
                                        {kpis.total_changes_count ?? 0} تعديل
                                    </span>
                                </div>
                                <div className="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-1">
                                    {filters.anomaly === 'modified' ? 'مُفعّل — انقر لعرض الكل' : 'انقر لتصفية المعدّلة فقط'}
                                </div>
                            </div>
                            <div className="p-2 rounded-md bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-800/50">
                                <History size={18} />
                            </div>
                        </div>
                    </button>

                    {/* Accounting Lock Date & Status Summary */}
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-medium text-slate-500 dark:text-slate-400">تاريخ الإقفال المحاسبي</div>
                                <div className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums font-mono">
                                    {kpis.accounting_lock_date || 'غير محدد'}
                                </div>
                                <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    {kpis.accounting_lock_date ? (
                                        <span className="inline-flex items-center gap-1 text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                            <Lock size={11} className="text-slate-400" />
                                            مقفل حتى هذا التاريخ
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                            <ShieldCheck size={12} />
                                            لا يوجد إقفال فترة
                                        </span>
                                    )}
                                </div>
                            </div>
                            <div className="p-2 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                <Lock size={18} />
                            </div>
                        </div>
                        {(Number(kpis.reviewed_locked_count || 0) > 0 || Number(kpis.voided_count || 0) > 0) && (
                            <div className="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center gap-1.5 text-[11px]">
                                {Number(kpis.reviewed_locked_count || 0) > 0 && (
                                    <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/70 dark:bg-indigo-900/25 dark:text-indigo-300 dark:border-indigo-800/50 font-medium tabular-nums">
                                        <ShieldCheck size={11} />
                                        مقفل بمراجعة: {kpis.reviewed_locked_count}
                                    </span>
                                )}
                                {Number(kpis.voided_count || 0) > 0 && (
                                    <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 font-medium tabular-nums">
                                        ملغى: {kpis.voided_count}
                                    </span>
                                )}
                            </div>
                        )}
                    </div>
                </div>

                {/* Tabs + Contextual Selection Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div className="inline-flex p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 w-fit">
                        <button
                            type="button"
                            onClick={() => switchTab('monitor')}
                            className={`inline-flex items-center gap-2 px-3.5 py-1.5 rounded-md text-sm font-semibold transition-colors ${
                                activeTab === 'monitor'
                                    ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-transparent'
                            }`}
                        >
                            <Clock size={15} />
                            <span>مراقبة وتعديل التواريخ</span>
                            <span className={`px-1.5 py-0.5 rounded text-[11px] tabular-nums ${
                                activeTab === 'monitor'
                                    ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'
                                    : 'bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-300'
                            }`}>
                                {report?.payments?.total ?? rows.length}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={() => switchTab('audit')}
                            className={`inline-flex items-center gap-2 px-3.5 py-1.5 rounded-md text-sm font-semibold transition-colors ${
                                activeTab === 'audit'
                                    ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-transparent'
                            }`}
                        >
                            <History size={15} />
                            <span>سجل التدقيق</span>
                            <span className={`px-1.5 py-0.5 rounded text-[11px] tabular-nums ${
                                activeTab === 'audit'
                                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                    : 'bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-300'
                            }`}>
                                {auditLogs?.total ?? 0}
                            </span>
                        </button>
                    </div>

                    {canEditDates && activeTab === 'monitor' && selectedIds.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2.5 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 px-3 py-1.5 rounded-lg">
                            <span className="text-xs font-semibold text-amber-900 dark:text-amber-200">
                                تم تحديد <span className="tabular-nums font-bold">{selectedIds.length}</span> سند
                                <span className="mx-1.5 text-amber-400">•</span>
                                <span className="tabular-nums font-bold">{fmt(selectedTotalAmount, symbol)}</span>
                            </span>
                            <button
                                type="button"
                                onClick={() => setSelectedIds([])}
                                className="text-xs font-semibold text-amber-700 dark:text-amber-300 hover:underline px-1"
                            >
                                إلغاء
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowBulkModal(true)}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold transition-colors"
                            >
                                <CheckSquare size={14} />
                                تعديل التاريخ جماعياً
                            </button>
                        </div>
                    )}
                </div>

                {/* Filter Toolbar (shared for monitor & audit tabs) */}
                <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800 space-y-3">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                            <Filter size={14} className="text-slate-400" />
                            <span>أدوات البحث والتصفية</span>
                        </div>
                        {hasActiveFilters && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400 transition-colors"
                            >
                                <RotateCcw size={13} />
                                مسح الفلاتر
                            </button>
                        )}
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                        {/* Search */}
                        <div className={activeTab === 'monitor' ? 'lg:col-span-4' : 'lg:col-span-6'}>
                            <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">
                                بحث سريع
                            </label>
                            <div className="flex gap-1.5">
                                <div className="relative flex-1">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        placeholder={activeTab === 'audit' ? 'رقم السند، الطالب، السبب، أو المنفّذ...' : 'رقم السند، المرجع، أو اسم الطالب...'}
                                        value={searchInput}
                                        onChange={(e) => setSearchInput(e.target.value)}
                                        onKeyDown={(e) => e.key === 'Enter' && applyFilter('search', searchInput)}
                                        className="w-full pr-9 pl-8 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                                    />
                                    {searchInput && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setSearchInput('');
                                                if (filters.search) applyFilter('search', '');
                                            }}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                            aria-label="مسح البحث"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                                <button
                                    type="button"
                                    onClick={() => applyFilter('search', searchInput)}
                                    className="px-3.5 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shrink-0 transition-colors"
                                >
                                    بحث
                                </button>
                            </div>
                        </div>

                        {activeTab === 'monitor' && (
                            <>
                                {/* Anomaly */}
                                <div className="lg:col-span-2">
                                    <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">
                                        نوع المطابقة
                                    </label>
                                    <FinanceSelect
                                        value={filters.anomaly || ''}
                                        onChange={(e) => applyFilter('anomaly', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                                    >
                                        <option value="">كل السندات</option>
                                        <option value="backdated">بأثر رجعي فقط</option>
                                        <option value="future">بتاريخ مستقبلي فقط</option>
                                        <option value="modified">المعدّل تاريخها فقط</option>
                                    </FinanceSelect>
                                </div>

                                {/* Cashier */}
                                <div className="lg:col-span-2">
                                    <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">
                                        المحصّل
                                    </label>
                                    <FinanceSelect
                                        value={filters.received_by || ''}
                                        onChange={(e) => applyFilter('received_by', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                                    >
                                        <option value="">كل المحصلين</option>
                                        {cashiers.map((c) => (
                                            <option key={c.id} value={c.id}>{c.name}</option>
                                        ))}
                                    </FinanceSelect>
                                </div>
                            </>
                        )}

                        {/* From date */}
                        <div className={activeTab === 'monitor' ? 'lg:col-span-2' : 'lg:col-span-3'}>
                            <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">
                                {activeTab === 'audit' ? 'تعديل من تاريخ' : 'من تاريخ'}
                            </label>
                            <FinanceDateInput
                                type="date"
                                value={filters.from_date || ''}
                                onChange={(e) => applyFilter('from_date', e.target.value)}
                                className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                            />
                        </div>

                        {/* To date */}
                        <div className={activeTab === 'monitor' ? 'lg:col-span-2' : 'lg:col-span-3'}>
                            <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">
                                {activeTab === 'audit' ? 'تعديل إلى تاريخ' : 'إلى تاريخ'}
                            </label>
                            <FinanceDateInput
                                type="date"
                                value={filters.to_date || ''}
                                onChange={(e) => applyFilter('to_date', e.target.value)}
                                className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                            />
                        </div>
                    </div>
                </div>

                {/* TAB 1: MONITOR */}
                {activeTab === 'monitor' && (
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-3 w-10">
                                            <input
                                                type="checkbox"
                                                className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40"
                                                disabled={editableIdsOnPage.length === 0}
                                                checked={allEditableSelected}
                                                onChange={(e) => setSelectedIds(e.target.checked ? editableIdsOnPage : [])}
                                                title={editableIdsOnPage.length === 0 ? 'لا توجد سندات قابلة للتعديل في هذه الصفحة' : 'تحديد كل السندات القابلة للتعديل'}
                                            />
                                        </th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">رقم السند</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">المبلغ والطريقة</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">تاريخ السند</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">تاريخ الإدخال</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">المطابقة</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">المحصّل</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap">الحالة / القفل</th>
                                        <th className="px-3.5 py-3 whitespace-nowrap text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                    {rows.length === 0 ? (
                                        <tr>
                                            <td colSpan={10} className="text-center py-14 px-4">
                                                <div className="flex flex-col items-center justify-center gap-2.5">
                                                    <div className="p-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                        <FileText size={28} />
                                                    </div>
                                                    <div>
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            لا توجد سندات مطابقة لمعايير البحث
                                                        </p>
                                                        <p className="text-xs text-slate-400 mt-0.5">
                                                            جرّب تعديل الفلاتر أو مسحها لعرض جميع السندات.
                                                        </p>
                                                    </div>
                                                    {hasActiveFilters && (
                                                        <button
                                                            type="button"
                                                            onClick={resetFilters}
                                                            className="mt-1 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold transition-colors"
                                                        >
                                                            <RotateCcw size={13} />
                                                            عرض كل السندات
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ) : (
                                        rows.map((row) => {
                                            const isSelected = selectedIds.includes(row.id);
                                            const isVoided = row.status === 'voided';
                                            const isReviewed = row.review_status === 'reviewed';
                                            const rowAccent = isVoided
                                                ? 'border-r-2 border-r-slate-300 dark:border-r-slate-700 bg-slate-50/50 dark:bg-slate-800/20 opacity-80'
                                                : row.is_future
                                                    ? 'border-r-2 border-r-rose-500 bg-rose-50/20 dark:bg-rose-950/10'
                                                    : row.is_backdated
                                                        ? 'border-r-2 border-r-amber-500 bg-amber-50/20 dark:bg-amber-950/10'
                                                        : 'border-r-2 border-r-transparent';
                                            const logsCount = row.date_logs?.length || 0;

                                            return (
                                                <tr
                                                    key={row.id}
                                                    className={`${rowAccent} ${
                                                        isSelected ? '!bg-indigo-50/60 dark:!bg-indigo-950/30' : ''
                                                    } hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors`}
                                                >
                                                    <td className="px-3.5 py-3">
                                                        {canEditDates && row.can_edit_date ? (
                                                            <input
                                                                type="checkbox"
                                                                className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                                checked={isSelected}
                                                                onChange={() => toggleSelect(row.id)}
                                                            />
                                                        ) : (
                                                            <span className="inline-flex w-4 h-4 items-center justify-center text-slate-300 dark:text-slate-600" title={row.lock_reason}>
                                                                <Lock size={12} />
                                                            </span>
                                                        )}
                                                    </td>

                                                    {/* Receipt */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <div className="font-bold text-slate-900 dark:text-white font-mono text-[13px]">
                                                            {row.receipt_number}
                                                        </div>
                                                        <div className="flex flex-wrap items-center gap-1.5 mt-0.5">
                                                            {row.reference_no && (
                                                                <span className="text-[10px] font-mono text-slate-400 dark:text-slate-500">
                                                                    #{row.reference_no}
                                                                </span>
                                                            )}
                                                            {logsCount > 0 && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setHistoryTarget(row)}
                                                                    className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/35 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 text-[10px] font-semibold transition-colors"
                                                                    title="عرض سجل تعديلات هذا السند"
                                                                >
                                                                    <History size={10} />
                                                                    عُدّل ({logsCount})
                                                                </button>
                                                            )}
                                                        </div>
                                                    </td>

                                                    {/* Student */}
                                                    <td className="px-3.5 py-3">
                                                        <div className="flex items-center gap-2">
                                                            <InitialAvatar name={row.student?.user?.name} tone="indigo" />
                                                            <div className="min-w-0">
                                                                <div className="font-semibold text-slate-800 dark:text-slate-100 truncate max-w-[190px]">
                                                                    {row.student?.user?.name || '—'}
                                                                </div>
                                                                {row.student?.user?.username && (
                                                                    <div className="text-[10px] text-slate-400 font-mono truncate">
                                                                        {row.student.user.username}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>

                                                    {/* Amount & Method */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <div className="font-bold text-slate-900 dark:text-white tabular-nums">
                                                            {fmt(row.amount, symbol)}
                                                        </div>
                                                        <div className="text-[11px] text-slate-400 mt-0.5">
                                                            {methodLabel(row.payment_method)}
                                                        </div>
                                                    </td>

                                                    {/* Payment Date */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <span className="inline-flex items-center gap-1.5 font-bold text-slate-900 dark:text-white font-mono text-[13px] tabular-nums">
                                                            <Calendar size={13} className="text-slate-400" />
                                                            {String(row.payment_date || '').slice(0, 10) || '—'}
                                                        </span>
                                                    </td>

                                                    {/* Entry Date */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <span className="text-slate-500 dark:text-slate-400 font-mono text-xs tabular-nums">
                                                            {row.entry_date || '—'}
                                                        </span>
                                                    </td>

                                                    {/* Diff Badge */}
                                                    <td className="px-3.5 py-3">
                                                        <DiffBadge diff={row.entry_date_diff_days} isVoided={isVoided} />
                                                    </td>

                                                    {/* Cashier */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <div className="flex items-center gap-1.5 text-xs font-medium text-slate-600 dark:text-slate-300">
                                                            <User size={13} className="text-slate-400 shrink-0" />
                                                            <span>{row.received_by?.name || '—'}</span>
                                                        </div>
                                                    </td>

                                                    {/* Lock / Review Status */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        {canEditDates && row.can_edit_date ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60">
                                                                <ShieldCheck size={11} />
                                                                قابل للتعديل
                                                            </span>
                                                        ) : isReviewed && !isVoided && !row.posting_batch_id ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-indigo-50 text-indigo-800 border border-indigo-200 dark:bg-indigo-900/25 dark:text-indigo-300 dark:border-indigo-800/60">
                                                                <ShieldCheck size={11} />
                                                                {row.lock_reason || 'تمت المراجعة التدقيقية'}
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                                <Lock size={11} />
                                                                {row.lock_reason || 'مقفل'}
                                                            </span>
                                                        )}
                                                    </td>

                                                    {/* Action */}
                                                    <td className="px-3.5 py-3 whitespace-nowrap text-center">
                                                        {canEditDates && row.can_edit_date ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => openEditModal(row)}
                                                                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-indigo-50 hover:bg-indigo-600 text-indigo-700 hover:text-white border border-indigo-200/80 hover:border-indigo-600 dark:bg-indigo-900/30 dark:hover:bg-indigo-600 dark:text-indigo-300 dark:border-indigo-800 dark:hover:text-white text-xs font-semibold transition-colors"
                                                            >
                                                                <Edit3 size={12} />
                                                                تعديل
                                                            </button>
                                                        ) : (
                                                            <span className="text-[11px] text-slate-400 font-medium">—</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {report?.payments?.last_page > 1 && (
                            <div className="px-4 py-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/60">
                                <Pagination data={report.payments} />
                            </div>
                        )}
                    </div>
                )}

                {/* TAB 2: AUDIT LOGS */}
                {activeTab === 'audit' && (
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3 whitespace-nowrap">رقم السند</th>
                                        <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                        <th className="px-4 py-3 whitespace-nowrap">تغيّر التاريخ</th>
                                        <th className="px-4 py-3">السبب الموثّق</th>
                                        <th className="px-4 py-3 whitespace-nowrap">المنفّذ</th>
                                        <th className="px-4 py-3 whitespace-nowrap">وقت التعديل</th>
                                        <th className="px-4 py-3 whitespace-nowrap">عنوان IP</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                    {(auditLogs?.data || []).length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="text-center py-14 px-4">
                                                <div className="flex flex-col items-center justify-center gap-2.5">
                                                    <div className="p-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                        <History size={28} />
                                                    </div>
                                                    <div>
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            لا توجد تعديلات مطابقة للفلاتر
                                                        </p>
                                                        <p className="text-xs text-slate-400 mt-0.5">
                                                            ستظهر جميع عمليات تعديل تواريخ السندات هنا بشكل تلقائي ودائم.
                                                        </p>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    ) : (
                                        auditLogs.data.map((log) => {
                                            const oldYmd = String(log.old_date || '').slice(0, 10);
                                            const newYmd = String(log.new_date || '').slice(0, 10);
                                            const delta = calcDaysDiff(oldYmd, newYmd);
                                            const ts = formatTimestamp(log.created_at);

                                            return (
                                                <tr key={log.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="font-bold font-mono text-slate-900 dark:text-white text-[13px]">
                                                            {log.payment?.receipt_number || '—'}
                                                        </div>
                                                        {log.payment?.amount != null && (
                                                            <div className="text-[11px] text-slate-400 tabular-nums mt-0.5">
                                                                {fmt(log.payment.amount, symbol)}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <span className="font-semibold text-slate-800 dark:text-slate-100">
                                                            {log.payment?.student?.user?.name || '—'}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-mono text-xs font-semibold tabular-nums">
                                                            <span className="text-slate-500 line-through decoration-slate-400/70">{oldYmd}</span>
                                                            <ArrowLeft size={12} className="text-indigo-500 shrink-0" />
                                                            <span className="text-emerald-700 dark:text-emerald-400">{newYmd}</span>
                                                        </div>
                                                        {delta !== 0 && (
                                                            <span className="mr-2 text-[10px] font-semibold text-slate-400 tabular-nums">
                                                                ({delta > 0 ? `+${delta}` : delta} يوم)
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-slate-700 dark:text-slate-300 leading-relaxed max-w-xs">
                                                        {log.reason}
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="flex items-center gap-2">
                                                            <InitialAvatar name={log.changed_by?.name} tone="emerald" />
                                                            <span className="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                                {log.changed_by?.name || '—'}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap font-mono text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                                                        <div>{ts.date}</div>
                                                        {ts.time && <div className="text-[10px] text-slate-400">{ts.time}</div>}
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        {log.ip_address ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700 text-slate-500 dark:text-slate-400 font-mono text-[11px]">
                                                                <Globe size={11} />
                                                                {log.ip_address}
                                                            </span>
                                                        ) : (
                                                            <span className="text-slate-400 text-xs">—</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {auditLogs?.last_page > 1 && (
                            <div className="px-4 py-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/60">
                                <Pagination data={auditLogs} />
                            </div>
                        )}
                    </div>
                )}
            </div>

            {/* Single Edit Modal */}
            {editTarget && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
                    onClick={(e) => e.target === e.currentTarget && setEditTarget(null)}
                >
                    <form
                        onSubmit={submitSingleChange}
                        className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-lg border border-slate-200 dark:border-slate-700 overflow-hidden"
                    >
                        {/* Modal Header */}
                        <div className="flex items-center justify-between px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-md bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-800/60">
                                    <Edit3 size={16} />
                                </div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        تعديل تاريخ السند
                                    </h3>
                                    <p className="text-[11px] text-slate-500 font-mono">{editTarget.receipt_number}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setEditTarget(null)}
                                className="p-1.5 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            {/* Summary Info */}
                            <div className="grid grid-cols-2 gap-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/70 p-3 rounded-lg text-xs">
                                <div>
                                    <span className="text-slate-400 block">الطالب</span>
                                    <span className="font-bold text-slate-800 dark:text-slate-100 mt-0.5 block truncate">
                                        {editTarget.student?.user?.name || '—'}
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">المبلغ</span>
                                    <span className="font-bold text-slate-800 dark:text-slate-100 mt-0.5 block tabular-nums">
                                        {fmt(editTarget.amount, symbol)}
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">التاريخ الحالي</span>
                                    <span className="font-bold font-mono text-slate-800 dark:text-slate-100 mt-0.5 block tabular-nums">
                                        {singleCurrentDate || '—'}
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">تاريخ الإدخال</span>
                                    <span className="font-semibold font-mono text-slate-600 dark:text-slate-300 mt-0.5 block tabular-nums">
                                        {editTarget.entry_date || '—'}
                                    </span>
                                </div>
                            </div>

                            {/* New Date */}
                            <div>
                                <div className="flex items-center justify-between mb-1">
                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">
                                        التاريخ الجديد
                                    </label>
                                    {minEditableDate && (
                                        <span className="text-[11px] text-slate-400">
                                            المسموح من: <span className="font-mono tabular-nums">{minEditableDate}</span>
                                        </span>
                                    )}
                                </div>
                                <FinanceDateInput
                                    required
                                    type="date"
                                    min={minEditableDate || undefined}
                                    max={today}
                                    value={singleNewDate}
                                    onChange={(e) => setSingleNewDate(e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                                />
                                <FieldError message={errors?.new_date} />
                                {singleNewDate && singleNewDate !== singleCurrentDate && (
                                    <div className="mt-2 inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200/70 dark:border-indigo-800/50 text-indigo-700 dark:text-indigo-300 text-[11px] font-semibold tabular-nums">
                                        <span className="font-mono">{singleCurrentDate}</span>
                                        <ArrowLeft size={12} />
                                        <span className="font-mono">{singleNewDate}</span>
                                        <span className="text-indigo-400">•</span>
                                        <span>
                                            {singleShiftDays < 0
                                                ? `تقديم للخلف ${Math.abs(singleShiftDays)} يوم`
                                                : `ترحيل للأمام ${singleShiftDays} يوم`}
                                        </span>
                                    </div>
                                )}
                            </div>

                            {/* Reason */}
                            <div>
                                <label className="text-xs font-bold text-slate-700 dark:text-slate-200 block mb-1">
                                    سبب التعديل <span className="text-rose-500">*</span>
                                </label>
                                <div className="flex flex-wrap gap-1.5 mb-2">
                                    {QUICK_REASONS.map((r) => (
                                        <button
                                            key={r}
                                            type="button"
                                            onClick={() => setSingleReason(r)}
                                            className="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 hover:bg-indigo-50 text-slate-600 hover:text-indigo-700 border border-slate-200/70 dark:bg-slate-800 dark:hover:bg-indigo-900/30 dark:text-slate-300 dark:border-slate-700 dark:hover:text-indigo-300 transition-colors"
                                        >
                                            {r}
                                        </button>
                                    ))}
                                </div>
                                <textarea
                                    required
                                    rows={3}
                                    value={singleReason}
                                    onChange={(e) => setSingleReason(e.target.value)}
                                    placeholder="اكتب سبباً واضحاً وموثقاً لسجل التدقيق..."
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-colors"
                                />
                                <FieldError message={errors?.reason} />
                            </div>

                            {/* Sync Notice */}
                            <div className="flex items-start gap-2 p-3 rounded-lg bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/50 text-[11px] text-amber-800 dark:text-amber-300 font-medium leading-relaxed">
                                <RefreshCw size={13} className="shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" />
                                <span>
                                    سيتم تلقائياً تحديث تاريخ القيد في دفتر الأستاذ وإعادة احتساب الأرصدة التراكمية للطالب وتوثيق العملية في سجل التدقيق.
                                </span>
                            </div>
                        </div>

                        {/* Actions */}
                        <div className="flex items-center justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setEditTarget(null)}
                                className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 text-xs font-semibold hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={savingSingle || !singleReason.trim() || singleNewDate === singleCurrentDate}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {savingSingle && <RefreshCw size={14} className="animate-spin" />}
                                {savingSingle ? 'جارٍ الحفظ والمزامنة...' : 'حفظ التعديل ومزامنة الأستاذ'}
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Bulk Edit Modal */}
            {showBulkModal && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
                    onClick={(e) => e.target === e.currentTarget && setShowBulkModal(false)}
                >
                    <form
                        onSubmit={submitBulkChange}
                        className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-lg border border-slate-200 dark:border-slate-700 overflow-hidden"
                    >
                        <div className="flex items-center justify-between px-5 py-3.5 bg-amber-50/70 dark:bg-amber-950/30 border-b border-amber-200 dark:border-amber-800/50">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-md bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-800/50">
                                    <CheckSquare size={16} />
                                </div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        تعديل جماعي لتواريخ السندات
                                    </h3>
                                    <p className="text-[11px] text-amber-800 dark:text-amber-300 font-semibold tabular-nums">
                                        {selectedIds.length} سند محدد • إجمالي {fmt(selectedTotalAmount, symbol)}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowBulkModal(false)}
                                className="p-1.5 rounded-md text-slate-400 hover:text-slate-600 hover:bg-amber-100/70 dark:hover:bg-slate-800 transition-colors"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            <FieldError message={errors?.payment_ids} />

                            <div>
                                <div className="flex items-center justify-between mb-1">
                                    <label className="text-xs font-bold text-slate-700 dark:text-slate-200">
                                        التاريخ الموحّد الجديد
                                    </label>
                                    {minEditableDate && (
                                        <span className="text-[11px] text-slate-400">
                                            المسموح من: <span className="font-mono tabular-nums">{minEditableDate}</span>
                                        </span>
                                    )}
                                </div>
                                <FinanceDateInput
                                    required
                                    type="date"
                                    min={minEditableDate || undefined}
                                    max={today}
                                    value={bulkNewDate}
                                    onChange={(e) => setBulkNewDate(e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition-colors"
                                />
                                <FieldError message={errors?.new_date} />
                            </div>

                            <div>
                                <label className="text-xs font-bold text-slate-700 dark:text-slate-200 block mb-1">
                                    سبب التعديل الجماعي <span className="text-rose-500">*</span>
                                </label>
                                <div className="flex flex-wrap gap-1.5 mb-2">
                                    {QUICK_REASONS.map((r) => (
                                        <button
                                            key={r}
                                            type="button"
                                            onClick={() => setBulkReason(r)}
                                            className="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 hover:bg-amber-50 text-slate-600 hover:text-amber-800 border border-slate-200/70 dark:bg-slate-800 dark:hover:bg-amber-900/30 dark:text-slate-300 dark:border-slate-700 dark:hover:text-amber-300 transition-colors"
                                        >
                                            {r}
                                        </button>
                                    ))}
                                </div>
                                <textarea
                                    required
                                    rows={3}
                                    value={bulkReason}
                                    onChange={(e) => setBulkReason(e.target.value)}
                                    placeholder="اكتب سبب التعديل الجماعي لتوثيقه لكل سند..."
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition-colors"
                                />
                                <FieldError message={errors?.reason} />
                            </div>

                            <div className="flex items-start gap-2 p-3 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-[11px] text-slate-600 dark:text-slate-300 font-medium leading-relaxed">
                                <AlertTriangle size={13} className="shrink-0 mt-0.5 text-amber-500" />
                                <span>
                                    سيتم تخطي أي سند مقفل أو مطابق للتاريخ الجديد تلقائياً، ومزامنة دفتر الأستاذ لكل سند يتم تعديله.
                                </span>
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowBulkModal(false)}
                                className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 text-xs font-semibold hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={savingBulk || !bulkReason.trim()}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {savingBulk && <RefreshCw size={14} className="animate-spin" />}
                                {savingBulk ? 'جارٍ التعديل...' : 'تأكيد التعديل الجماعي'}
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Voucher Date History Modal */}
            {historyTarget && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
                    onClick={(e) => e.target === e.currentTarget && setHistoryTarget(null)}
                >
                    <div className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-lg border border-slate-200 dark:border-slate-700 overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-md bg-indigo-50 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/50">
                                    <History size={16} />
                                </div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        سجل تعديلات السند {historyTarget.receipt_number}
                                    </h3>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                        الطالب: {historyTarget.student?.user?.name || '—'}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setHistoryTarget(null)}
                                className="p-1.5 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-200/70 dark:hover:bg-slate-700 transition-colors"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="p-5 max-h-[65vh] overflow-y-auto space-y-2.5">
                            {(historyTarget.date_logs || []).length === 0 ? (
                                <p className="text-center text-sm text-slate-400 py-6">لا توجد تعديلات مسجلة لهذا السند.</p>
                            ) : (
                                historyTarget.date_logs.map((log) => {
                                    const oldYmd = String(log.old_date || '').slice(0, 10);
                                    const newYmd = String(log.new_date || '').slice(0, 10);
                                    const ts = formatTimestamp(log.created_at);
                                    return (
                                        <div
                                            key={log.id}
                                            className="p-3 rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 space-y-2"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="inline-flex items-center gap-1.5 font-mono text-xs font-semibold tabular-nums">
                                                    <span className="text-slate-500 line-through">{oldYmd}</span>
                                                    <ArrowLeft size={12} className="text-indigo-500" />
                                                    <span className="text-emerald-700 dark:text-emerald-400">{newYmd}</span>
                                                </div>
                                                <span className="text-[11px] font-mono text-slate-400 tabular-nums">
                                                    {ts.date} {ts.time}
                                                </span>
                                            </div>
                                            <p className="text-xs text-slate-700 dark:text-slate-300 leading-relaxed">
                                                {log.reason}
                                            </p>
                                            <div className="flex items-center justify-between text-[11px] text-slate-500 pt-1.5 border-t border-slate-200/70 dark:border-slate-700/70">
                                                <span className="font-medium">بواسطة: {log.changed_by?.name || '—'}</span>
                                                {log.ip_address && <span className="font-mono text-slate-400">{log.ip_address}</span>}
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>

                        <div className="px-5 py-3 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-800 flex justify-end">
                            <button
                                type="button"
                                onClick={() => setHistoryTarget(null)}
                                className="px-3.5 py-1.5 rounded-md bg-slate-900 dark:bg-slate-700 text-white text-xs font-semibold hover:bg-slate-800 dark:hover:bg-slate-600 transition-colors"
                            >
                                إغلاق
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
