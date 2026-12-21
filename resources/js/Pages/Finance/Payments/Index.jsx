import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import Pagination from '@/Components/Pagination';
import {
    AlertCircle,
    ArrowDownLeft,
    ArrowUpRight,
    Ban,
    Building2,
    Calendar,
    CalendarClock,
    CheckCircle2,
    Clock,
    CreditCard,
    FileText,
    Filter,
    Landmark,
    Lock,
    Pencil,
    Plus,
    Printer,
    Receipt,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    Trash2,
    User,
    Users,
    Vault,
    Wallet,
    X,
} from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const METHOD_META = {
    cash: { label: 'نقدي', soft: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', Icon: Wallet },
    bank_transfer: { label: 'تحويل بنكي', soft: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300', Icon: Landmark },
    pos_card: { label: 'بطاقة / POS', soft: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300', Icon: CreditCard },
    cheque: { label: 'شيك', soft: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', Icon: FileText },
    online: { label: 'إلكتروني', soft: 'bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300', Icon: CreditCard },
};

const getMethodMeta = (m) =>
    METHOD_META[m] || { label: m || 'غير محدد', soft: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300', Icon: Wallet };

const VOID_REASONS = [
    'خطأ في المبلغ المسجّل',
    'خطأ في اختيار اسم الطالب',
    'سند مكرر تم تسجيله مرتين',
    'إلغاء العملية بطلب ولي الأمر',
];

const inputCls =
    'w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3.5 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all';
const labelCls = 'block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1';
const cardCls = 'bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm';

const StatusBadge = ({ status }) => {
    const map = {
        draft: {
            label: 'مسودة',
            cls: 'bg-amber-50 text-amber-700 border-amber-200/80 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
            Icon: Clock,
        },
        posted: {
            label: 'مرحّل',
            cls: 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
            Icon: CheckCircle2,
        },
        voided: {
            label: 'ملغى',
            cls: 'bg-rose-50 text-rose-700 border-rose-200/80 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60',
            Icon: Ban,
        },
    };
    const cfg = map[status] || {
        label: status || '—',
        cls: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        Icon: AlertCircle,
    };
    const Icon = cfg.Icon;
    return (
        <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border whitespace-nowrap ${cfg.cls}`}>
            <Icon size={11} className="shrink-0" />
            {cfg.label}
        </span>
    );
};

const DirectionBadge = ({ direction }) => {
    if (direction === 'refund') {
        return (
            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 dark:bg-rose-900/25 dark:text-rose-300">
                <ArrowUpRight size={10} /> استرداد
            </span>
        );
    }
    if (direction === 'credit_note') {
        return (
            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/25 dark:text-indigo-300">
                <FileText size={10} /> دائن
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/25 dark:text-emerald-300">
            <ArrowDownLeft size={10} /> قبض
        </span>
    );
};

function ModalShell({ title, subtitle, tone = 'emerald', icon: Icon, onClose, children }) {
    const headerTones = {
        emerald: 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-200/70 dark:border-emerald-800/50',
        indigo: 'bg-indigo-50/70 dark:bg-indigo-950/30 border-indigo-200/70 dark:border-indigo-800/50',
        rose: 'bg-rose-50/70 dark:bg-rose-950/30 border-rose-200/70 dark:border-rose-800/50',
    };
    const iconTones = {
        emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300',
        indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300',
        rose: 'bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-300',
    };
    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-sm"
            onClick={onClose}
        >
            <div
                onClick={(e) => e.stopPropagation()}
                className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md max-h-[92vh] flex flex-col shadow-2xl border border-slate-200/70 dark:border-slate-800 overflow-hidden"
            >
                <div className={`px-6 py-4 border-b flex items-center justify-between gap-3 ${headerTones[tone] || headerTones.emerald}`}>
                    <div className="flex items-center gap-2.5">
                        {Icon && (
                            <div className={`p-2 rounded-xl ${iconTones[tone] || iconTones.emerald}`}>
                                <Icon size={17} />
                            </div>
                        )}
                        <div>
                            <h3 className="font-extrabold text-slate-900 dark:text-white text-sm">{title}</h3>
                            {subtitle && <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 font-mono">{subtitle}</p>}
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-white/70 dark:hover:bg-slate-800 transition-colors"
                    >
                        <X size={17} />
                    </button>
                </div>
                <div className="p-6 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

export default function FinancePaymentsIndex({
    payments,
    draftCount = 0,
    openCashbox = {},
    postingBatches = [],
    setting,
    students = [],
    parents = [],
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const rows = payments?.data || [];

    const [tab, setTab] = useState('vouchers');
    const [selectedDrafts, setSelectedDrafts] = useState([]);
    const [searchInput, setSearchInput] = useState(filters.search || '');
    const [dismissedFlash, setDismissedFlash] = useState(false);

    const [showPay, setShowPay] = useState(false);
    const [showBulk, setShowBulk] = useState(false);
    const [showRefund, setShowRefund] = useState(false);
    const [voidTarget, setVoidTarget] = useState(null);
    const [editDraft, setEditDraft] = useState(null);

    const today = new Date().toISOString().slice(0, 10);

    const payForm = useForm({
        branch_id: filters.branch_id,
        student_id: '',
        amount: '',
        payment_method: 'cash',
        payment_date: today,
        reference_no: '',
        bank_name: '',
        notes: '',
        save_as_draft: setting?.voucher_posting_mode === 'draft_then_post',
    });

    const bulkForm = useForm({
        branch_id: filters.branch_id,
        parent_user_id: '',
        amount: '',
        payment_method: 'cash',
        payment_date: today,
        reference_no: '',
        bank_name: '',
        notes: '',
    });

    const refundForm = useForm({
        branch_id: filters.branch_id,
        student_id: '',
        direction: 'refund',
        amount: '',
        payment_method: 'cash',
        payment_date: today,
        notes: '',
    });

    const voidForm = useForm({ void_reason: '' });
    const closeBoxForm = useForm({
        branch_id: filters.branch_id,
        batch_date: today,
        notes: '',
    });

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        setSearchInput(filters.search || '');
    }, [filters.search]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setShowPay(false);
                setShowBulk(false);
                setShowRefund(false);
                setVoidTarget(null);
                setEditDraft(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const applyFilter = (key, val) => {
        const next = { ...filters, [key]: val };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined) delete next[k];
        });
        router.get(route('finance.payments.index'), next, { preserveState: true, preserveScroll: true });
    };

    const resetFilters = () => {
        setSearchInput('');
        setSelectedDrafts([]);
        router.get(route('finance.payments.index'), { branch_id: filters.branch_id }, { preserveState: true });
    };

    const hasActiveFilters = Boolean(
        filters.search || filters.status || filters.payment_method || filters.direction || filters.from_date || filters.to_date
    );

    const draftIdsOnPage = useMemo(() => rows.filter((p) => p.status === 'draft').map((p) => p.id), [rows]);
    const allDraftsSelected = draftIdsOnPage.length > 0 && draftIdsOnPage.every((id) => selectedDrafts.includes(id));

    const selectedDraftsTotal = useMemo(() => {
        const set = new Set(selectedDrafts);
        return rows.reduce((sum, p) => (set.has(p.id) ? sum + Number(p.amount || 0) : sum), 0);
    }, [rows, selectedDrafts]);

    const toggleDraft = (id) => {
        setSelectedDrafts((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const handlePostBatch = () => {
        if (selectedDrafts.length === 0) return;
        router.post(
            route('finance.payments.post-batch'),
            { branch_id: filters.branch_id, payment_ids: selectedDrafts },
            { preserveScroll: true, onSuccess: () => setSelectedDrafts([]) }
        );
    };

    const policyLabel =
        setting?.voucher_posting_mode === 'draft_then_post'
            ? 'مسودة ثم ترحيل'
            : setting?.voucher_posting_mode === 'threshold_post'
                ? `فوري حتى ${fmt(setting?.posting_approval_threshold, symbol)}`
                : 'ترحيل فوري';

    return (
        <AdminLayout activeMenu="التحصيل وسندات القبض">
            <Head title="التحصيل وسندات القبض" />

            <div className="space-y-5">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200 shadow-sm">
                        <div className="flex items-center gap-2.5 text-sm font-bold">
                            <CheckCircle2 size={18} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/50">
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
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded-lg hover:bg-rose-100 dark:hover:bg-rose-900/50">
                            <X size={16} />
                        </button>
                    </div>
                )}

                {/* Hero Header Card */}
                <div className={`relative overflow-hidden ${cardCls}`}>
                    <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-l from-emerald-500 via-teal-500 to-indigo-600" />
                    <div className="p-5 sm:p-6 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                        <div className="flex items-start sm:items-center gap-3.5">
                            <div className="p-3 rounded-2xl bg-gradient-to-br from-emerald-50 to-teal-100/70 dark:from-emerald-900/30 dark:to-teal-900/20 text-emerald-600 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/50 shadow-sm shrink-0">
                                <Receipt size={24} />
                            </div>
                            <div className="space-y-1">
                                <h1 className="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                    التحصيل وترحيل السندات وإقفال الصندوق
                                </h1>
                                <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                    <span>سياسة الترحيل الحالية:</span>
                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-bold border border-indigo-200/60 dark:border-indigo-800/50">
                                        <ShieldCheck size={12} />
                                        {policyLabel}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                            {canSwitchBranches && branches.length > 1 && (
                                <div className="relative">
                                    <Building2 size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <select
                                        value={filters.branch_id || ''}
                                        onChange={(e) => applyFilter('branch_id', e.target.value)}
                                        className="pr-8 pl-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-semibold focus:ring-2 focus:ring-emerald-500/20"
                                    >
                                        {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                    </select>
                                </div>
                            )}

                            <Link
                                href={route('finance.payments.date-monitor.index')}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-amber-50 hover:bg-amber-100 dark:bg-amber-900/30 dark:hover:bg-amber-900/50 text-amber-800 dark:text-amber-300 border border-amber-200/70 dark:border-amber-800/60 text-xs font-bold transition-colors"
                            >
                                <CalendarClock size={15} />
                                مراقب التواريخ
                            </Link>
                            <button
                                type="button"
                                onClick={() => setShowPay(true)}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-colors"
                            >
                                <Plus size={15} />
                                سند قبض
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowBulk(true)}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-colors"
                            >
                                <Users size={15} />
                                دفع مجمّع
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowRefund(true)}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 dark:hover:text-white border border-rose-200/70 dark:border-rose-800/60 text-xs font-bold transition-colors"
                            >
                                <RotateCcw size={14} />
                                استرداد / دائن
                            </button>
                        </div>
                    </div>

                    {/* Quick KPI Strip */}
                    <div className="px-5 sm:px-6 pb-5 grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="flex items-center justify-between p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">مسودات بانتظار الترحيل</p>
                                <p className="text-xl font-extrabold text-amber-600 dark:text-amber-400 mt-0.5 tabular-nums">{draftCount}</p>
                            </div>
                            <div className="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-900/25 text-amber-600 dark:text-amber-400"><Clock size={18} /></div>
                        </div>
                        <div className="flex items-center justify-between p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">سندات مفتوحة بالصندوق</p>
                                <p className="text-xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-0.5 tabular-nums">{openCashbox?.payments_count || 0}</p>
                            </div>
                            <div className="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400"><Vault size={18} /></div>
                        </div>
                        <div className="flex items-center justify-between p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">صافي الصندوق المفتوح</p>
                                <p className="text-lg font-extrabold text-emerald-600 dark:text-emerald-400 mt-0.5 tabular-nums">{fmt(openCashbox?.net_total, symbol)}</p>
                            </div>
                            <div className="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-900/25 text-emerald-600 dark:text-emerald-400"><Wallet size={18} /></div>
                        </div>
                        <div className="flex items-center justify-between p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">دفعات الإقفال السابقة</p>
                                <p className="text-xl font-extrabold text-slate-800 dark:text-white mt-0.5 tabular-nums">{postingBatches.length}</p>
                            </div>
                            <div className="p-2.5 rounded-xl bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300"><Lock size={18} /></div>
                        </div>
                    </div>
                </div>

                {/* Segmented Tabs + Contextual Draft Posting Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div className="inline-flex p-1 rounded-2xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/60 w-fit">
                        <button
                            type="button"
                            onClick={() => setTab('vouchers')}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
                                tab === 'vouchers'
                                    ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Receipt size={15} />
                            <span>سجل السندات والترحيل</span>
                            {draftCount > 0 && (
                                <span className="px-2 py-0.5 rounded-full text-[11px] bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 tabular-nums">
                                    {draftCount} مسودة
                                </span>
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={() => setTab('cashbox')}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
                                tab === 'cashbox'
                                    ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 shadow-sm'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Lock size={15} />
                            <span>إقفال الصندوق اليومي</span>
                            <span className="px-2 py-0.5 rounded-full text-[11px] bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-300 tabular-nums">
                                {openCashbox?.payments_count || 0}
                            </span>
                        </button>
                    </div>

                    {tab === 'vouchers' && selectedDrafts.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2.5 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 px-3.5 py-2 rounded-2xl shadow-sm">
                            <span className="text-xs font-extrabold text-amber-900 dark:text-amber-200">
                                تم تحديد <span className="tabular-nums">{selectedDrafts.length}</span> مسودة
                                <span className="mx-1.5 text-amber-400">•</span>
                                <span className="tabular-nums">{fmt(selectedDraftsTotal, symbol)}</span>
                            </span>
                            <button type="button" onClick={() => setSelectedDrafts([])} className="text-xs font-bold text-amber-700 dark:text-amber-300 hover:underline px-1">إلغاء</button>
                            <button
                                type="button"
                                onClick={handlePostBatch}
                                className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-sm transition-colors"
                            >
                                <CheckCircle2 size={14} /> ترحيل المحدد
                            </button>
                        </div>
                    )}
                </div>

                {/* ==================== TAB 1: VOUCHERS & POSTING ==================== */}
                {tab === 'vouchers' && (
                    <div className="space-y-4">
                        {/* Filter Toolbar */}
                        <div className={`${cardCls} p-4 space-y-3`}>
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                    <Filter size={14} className="text-emerald-600" />
                                    <span>تصفية سجل السندات</span>
                                </div>
                                {hasActiveFilters && (
                                    <button type="button" onClick={resetFilters} className="inline-flex items-center gap-1 text-xs font-bold text-rose-600 hover:text-rose-700 dark:text-rose-400">
                                        <RotateCcw size={13} /> مسح الفلاتر
                                    </button>
                                )}
                            </div>
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                <div className="lg:col-span-3">
                                    <label className={labelCls}>بحث سريع</label>
                                    <div className="flex gap-1.5">
                                        <div className="relative flex-1">
                                            <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                            <input
                                                placeholder="رقم السند أو الطالب..."
                                                value={searchInput}
                                                onChange={(e) => setSearchInput(e.target.value)}
                                                onKeyDown={(e) => e.key === 'Enter' && applyFilter('search', searchInput)}
                                                className={`${inputCls} pr-8 pl-7 text-xs`}
                                            />
                                            {searchInput && (
                                                <button type="button" onClick={() => { setSearchInput(''); if (filters.search) applyFilter('search', ''); }} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                                    <X size={13} />
                                                </button>
                                            )}
                                        </div>
                                        <button type="button" onClick={() => applyFilter('search', searchInput)} className="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shrink-0">بحث</button>
                                    </div>
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>الحالة</label>
                                    <select value={filters.status || ''} onChange={(e) => applyFilter('status', e.target.value)} className={`${inputCls} text-xs`}>
                                        <option value="">كل الحالات</option>
                                        <option value="draft">مسودات بانتظار الترحيل</option>
                                        <option value="posted">مرحّلة</option>
                                        <option value="voided">ملغاة</option>
                                    </select>
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>طريقة الدفع</label>
                                    <select value={filters.payment_method || ''} onChange={(e) => applyFilter('payment_method', e.target.value)} className={`${inputCls} text-xs`}>
                                        <option value="">كل الطرق</option>
                                        <option value="cash">نقدي</option>
                                        <option value="bank_transfer">تحويل بنكي</option>
                                        <option value="pos_card">بطاقة / POS</option>
                                        <option value="cheque">شيك</option>
                                    </select>
                                </div>
                                <div className="lg:col-span-1">
                                    <label className={labelCls}>النوع</label>
                                    <select value={filters.direction || ''} onChange={(e) => applyFilter('direction', e.target.value)} className={`${inputCls} text-xs px-2`}>
                                        <option value="">الكل</option>
                                        <option value="payment">قبض</option>
                                        <option value="refund">استرداد</option>
                                        <option value="credit_note">دائن</option>
                                    </select>
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>من تاريخ</label>
                                    <input type="date" value={filters.from_date || ''} onChange={(e) => applyFilter('from_date', e.target.value)} className={`${inputCls} text-xs`} />
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>إلى تاريخ</label>
                                    <input type="date" value={filters.to_date || ''} onChange={(e) => applyFilter('to_date', e.target.value)} className={`${inputCls} text-xs`} />
                                </div>
                            </div>
                        </div>

                        {/* Vouchers Table */}
                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3.5 w-10">
                                                <input
                                                    type="checkbox"
                                                    className="rounded border-slate-300 text-amber-600 focus:ring-amber-500 disabled:opacity-40"
                                                    disabled={draftIdsOnPage.length === 0}
                                                    checked={allDraftsSelected}
                                                    onChange={(e) => setSelectedDrafts(e.target.checked ? draftIdsOnPage : [])}
                                                    title={draftIdsOnPage.length === 0 ? 'لا توجد مسودات في هذه الصفحة' : 'تحديد كل المسودات'}
                                                />
                                            </th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">رقم السند</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الطريقة</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">المبلغ</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">التاريخ</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الحالة / الدفعة</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap text-center">إجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {rows.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="text-center py-16 px-4">
                                                    <div className="flex flex-col items-center gap-3">
                                                        <div className="p-4 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                            <Receipt size={32} />
                                                        </div>
                                                        <p className="text-sm font-extrabold text-slate-700 dark:text-slate-200">
                                                            لا توجد سندات مسجلة
                                                        </p>
                                                        {hasActiveFilters && (
                                                            <button type="button" onClick={resetFilters} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-50 text-emerald-700 text-xs font-bold">
                                                                <RotateCcw size={13} /> عرض كل السندات
                                                            </button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            rows.map((p) => {
                                                const meta = getMethodMeta(p.payment_method);
                                                const MethodIcon = meta.Icon;
                                                const isRefund = p.direction === 'refund';
                                                const rowAccent =
                                                    p.status === 'draft'
                                                        ? 'border-r-4 border-r-amber-400 bg-amber-50/15 dark:bg-amber-950/10'
                                                        : p.status === 'voided'
                                                            ? 'border-r-4 border-r-rose-300 opacity-75'
                                                            : 'border-r-4 border-r-transparent';

                                                return (
                                                    <tr key={p.id} className={`${rowAccent} hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors`}>
                                                        <td className="px-3.5 py-3.5">
                                                            {p.status === 'draft' && (
                                                                <input
                                                                    type="checkbox"
                                                                    className="rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                                                    checked={selectedDrafts.includes(p.id)}
                                                                    onChange={() => toggleDraft(p.id)}
                                                                />
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3.5 whitespace-nowrap">
                                                            <div className="font-extrabold font-mono text-[13px] text-slate-900 dark:text-white">{p.receipt_number}</div>
                                                            <div className="flex items-center gap-1.5 mt-1">
                                                                <DirectionBadge direction={p.direction} />
                                                                {p.reference_no && <span className="text-[10px] font-mono text-slate-400">#{p.reference_no}</span>}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3.5">
                                                            <div className="font-bold text-slate-900 dark:text-white">{p.student?.user?.name || '—'}</div>
                                                            {p.received_by?.name && (
                                                                <div className="text-[10px] text-slate-400 mt-0.5 inline-flex items-center gap-1">
                                                                    <User size={10} /> {p.received_by.name}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3.5 whitespace-nowrap">
                                                            <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold ${meta.soft}`}>
                                                                <MethodIcon size={12} /> {meta.label}
                                                            </span>
                                                        </td>
                                                        <td className={`px-4 py-3.5 whitespace-nowrap font-extrabold tabular-nums ${isRefund ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'}`}>
                                                            {isRefund ? '-' : ''}{fmt(p.amount, symbol)}
                                                        </td>
                                                        <td className="px-4 py-3.5 whitespace-nowrap font-mono text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                                                            <span className="inline-flex items-center gap-1">
                                                                <Calendar size={12} className="text-slate-400" />
                                                                {String(p.payment_date || '').slice(0, 10) || '—'}
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-3.5 whitespace-nowrap">
                                                            <div className="flex flex-col gap-1 items-start">
                                                                <StatusBadge status={p.status} />
                                                                {p.posting_batch?.batch_number && (
                                                                    <span className="inline-flex items-center gap-1 text-[10px] text-slate-500 font-mono">
                                                                        <Lock size={9} /> {p.posting_batch.batch_number}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3.5 whitespace-nowrap">
                                                            <div className="flex flex-wrap items-center justify-center gap-1.5">
                                                                {p.status === 'draft' ? (
                                                                    <>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => router.post(route('finance.payments.post', p.id))}
                                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition-colors"
                                                                        >
                                                                            <CheckCircle2 size={13} /> ترحيل
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => setEditDraft({
                                                                                id: p.id,
                                                                                receipt_number: p.receipt_number,
                                                                                amount: p.amount,
                                                                                payment_method: p.payment_method,
                                                                                payment_date: String(p.payment_date || '').slice(0, 10),
                                                                                reference_no: p.reference_no || '',
                                                                                bank_name: p.bank_name || '',
                                                                                notes: p.notes || '',
                                                                            })}
                                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold"
                                                                        >
                                                                            <Pencil size={12} /> تعديل
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => router.delete(route('finance.payments.draft.destroy', p.id))}
                                                                            className="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-300 text-[11px] font-bold"
                                                                        >
                                                                            <Trash2 size={12} />
                                                                        </button>
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <a
                                                                            href={route('finance.payments.pdf', p.id)}
                                                                            target="_blank"
                                                                            rel="noreferrer"
                                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold"
                                                                        >
                                                                            <Printer size={12} /> PDF
                                                                        </a>
                                                                        <a
                                                                            href={route('finance.payments.thermal', p.id)}
                                                                            target="_blank"
                                                                            rel="noreferrer"
                                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-bold"
                                                                        >
                                                                            <Receipt size={12} /> حراري
                                                                        </a>
                                                                        {p.status === 'posted' && !p.posting_batch_id && (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => setVoidTarget(p)}
                                                                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 text-[11px] font-bold transition-colors"
                                                                            >
                                                                                <Ban size={12} /> إلغاء
                                                                            </button>
                                                                        )}
                                                                    </>
                                                                )}
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {payments?.last_page > 1 && (
                                <div className="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50">
                                    <Pagination data={payments} />
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* ==================== TAB 2: DAILY CASHBOX CLOSING ==================== */}
                {tab === 'cashbox' && (
                    <div className="space-y-5">
                        <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
                            <div className={`${cardCls} p-4 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">سندات مفتوحة</p>
                                <p className="text-2xl font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{openCashbox?.payments_count || 0}</p>
                            </div>
                            <div className={`${cardCls} p-4 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">نقدي</p>
                                <p className="text-base font-extrabold text-emerald-600 dark:text-emerald-400 mt-2 tabular-nums">{fmt(openCashbox?.total_cash, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-4 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">تحويل بنكي</p>
                                <p className="text-base font-extrabold text-sky-600 dark:text-sky-400 mt-2 tabular-nums">{fmt(openCashbox?.total_bank_transfer, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-4 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">بطاقة / POS</p>
                                <p className="text-base font-extrabold text-indigo-600 dark:text-indigo-400 mt-2 tabular-nums">{fmt(openCashbox?.total_pos_card, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-4 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">استردادات</p>
                                <p className="text-base font-extrabold text-rose-600 dark:text-rose-400 mt-2 tabular-nums">{fmt(openCashbox?.total_refunds, symbol)}</p>
                            </div>
                            <div className="bg-gradient-to-br from-emerald-600 to-teal-700 p-4 rounded-2xl shadow-sm text-center text-white">
                                <p className="text-[11px] font-bold text-emerald-100">صافي الصندوق</p>
                                <p className="text-lg font-extrabold mt-2 tabular-nums">{fmt(openCashbox?.net_total, symbol)}</p>
                            </div>
                        </div>

                        <form
                            onSubmit={(e) => { e.preventDefault(); closeBoxForm.post(route('finance.payments.close-cashbox')); }}
                            className={`${cardCls} p-5 space-y-4`}
                        >
                            <div className="flex items-center gap-2.5 pb-3 border-b border-slate-100 dark:border-slate-800">
                                <div className="p-2 rounded-xl bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400"><Vault size={18} /></div>
                                <div>
                                    <h3 className="font-extrabold text-sm text-slate-900 dark:text-white">تنفيذ إقفال الصندوق اليومي</h3>
                                    <p className="text-[11px] text-slate-500">سيتم قفل جميع السندات المرحّلة المفتوحة ومنع تعديلها أو إلغائها لاحقاً</p>
                                </div>
                            </div>
                            <div className="flex flex-col md:flex-row gap-3 items-end">
                                <div className="flex-1 w-full">
                                    <label className={labelCls}>إقفال جميع السندات المرحّلة حتى تاريخ</label>
                                    <input type="date" value={closeBoxForm.data.batch_date} onChange={(e) => closeBoxForm.setData('batch_date', e.target.value)} className={inputCls} />
                                </div>
                                <div className="flex-[2] w-full">
                                    <label className={labelCls}>ملاحظات الإقفال / الجرد</label>
                                    <input placeholder="مثال: تم مطابقة الصندوق النقدي وكشف الحساب..." value={closeBoxForm.data.notes} onChange={(e) => closeBoxForm.setData('notes', e.target.value)} className={inputCls} />
                                </div>
                                <button
                                    type="submit"
                                    disabled={!openCashbox?.payments_count || closeBoxForm.processing}
                                    className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm shadow-sm disabled:opacity-50 whitespace-nowrap transition-colors"
                                >
                                    {closeBoxForm.processing ? <RefreshCw size={16} className="animate-spin" /> : <Lock size={16} />}
                                    إقفال الصندوق وإصدار كشف اليومية
                                </button>
                            </div>
                        </form>

                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                                <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">سجل دفعات الإقفال السابقة</h3>
                                <span className="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-600 dark:text-slate-300 tabular-nums">{postingBatches.length}</span>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3.5">رقم الدفعة</th>
                                            <th className="px-4 py-3.5">التاريخ</th>
                                            <th className="px-4 py-3.5">عدد السندات</th>
                                            <th className="px-4 py-3.5">نقدي</th>
                                            <th className="px-4 py-3.5">تحويل</th>
                                            <th className="px-4 py-3.5">الصافي</th>
                                            <th className="px-4 py-3.5">بواسطة</th>
                                            <th className="px-4 py-3.5 text-center">الكشف</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {postingBatches.length === 0 ? (
                                            <tr><td colSpan={8} className="text-center py-12 text-slate-400 text-sm">لا توجد دفعات إقفال سابقة</td></tr>
                                        ) : (
                                            postingBatches.map((b) => (
                                                <tr key={b.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3 font-extrabold font-mono text-slate-900 dark:text-white">{b.batch_number}</td>
                                                    <td className="px-4 py-3 font-mono text-xs text-slate-500">{String(b.batch_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-3 font-bold tabular-nums">{b.payments_count}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums">{fmt(b.total_cash, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums">{fmt(b.total_bank_transfer, symbol)}</td>
                                                    <td className="px-4 py-3 font-extrabold text-emerald-600 dark:text-emerald-400 tabular-nums">{fmt(b.net_total, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs text-slate-500">{b.posted_by?.name || '—'}</td>
                                                    <td className="px-4 py-3 text-center">
                                                        <a href={route('finance.payments.batches.pdf', b.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-xs font-bold">
                                                            <Printer size={13} /> PDF
                                                        </a>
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

            {/* ==================== MODALS ==================== */}
            {showPay && (
                <ModalShell title="تسجيل سند قبض جديد" tone="emerald" icon={Receipt} onClose={() => setShowPay(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); payForm.post(route('finance.payments.store'), { onSuccess: () => { setShowPay(false); payForm.reset('student_id', 'amount', 'reference_no', 'bank_name', 'notes'); } }); }} className="space-y-3.5">
                        <div>
                            <label className={labelCls}>الطالب</label>
                            <select required value={payForm.data.student_id} onChange={(e) => payForm.setData('student_id', e.target.value)} className={inputCls}>
                                <option value="">اختر الطالب...</option>
                                {students.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>المبلغ</label>
                                <input required type="number" step="0.01" placeholder="0.00" value={payForm.data.amount} onChange={(e) => payForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                            </div>
                            <div>
                                <label className={labelCls}>التاريخ</label>
                                <input type="date" value={payForm.data.payment_date} onChange={(e) => payForm.setData('payment_date', e.target.value)} className={inputCls} />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع</label>
                                <select value={payForm.data.payment_method} onChange={(e) => payForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                </select>
                            </div>
                            <div>
                                <label className={labelCls}>رقم المرجع (اختياري)</label>
                                <input placeholder="مرجع العملية" value={payForm.data.reference_no} onChange={(e) => payForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                            </div>
                        </div>
                        <div>
                            <label className={labelCls}>ملاحظات (اختياري)</label>
                            <textarea rows={2} placeholder="ملاحظات إضافية..." value={payForm.data.notes} onChange={(e) => payForm.setData('notes', e.target.value)} className={inputCls} />
                        </div>
                        <label className="flex items-center gap-2 p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200/70 dark:border-amber-800/50 text-xs font-bold text-amber-800 dark:text-amber-300 cursor-pointer">
                            <input type="checkbox" className="rounded text-amber-600" checked={payForm.data.save_as_draft} onChange={(e) => payForm.setData('save_as_draft', e.target.checked)} />
                            حفظ كمسودة للمراجعة والترحيل لاحقاً
                        </label>
                        <button type="submit" disabled={payForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-sm disabled:opacity-50 transition-colors">
                            {payForm.processing && <RefreshCw size={15} className="animate-spin" />}
                            حفظ السند
                        </button>
                    </form>
                </ModalShell>
            )}

            {editDraft && (
                <ModalShell title="تعديل مسودة السند" subtitle={editDraft.receipt_number} tone="indigo" icon={Pencil} onClose={() => setEditDraft(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); router.put(route('finance.payments.draft.update', editDraft.id), editDraft, { onSuccess: () => setEditDraft(null) }); }} className="space-y-3.5">
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>المبلغ</label><input required type="number" step="0.01" value={editDraft.amount} onChange={(e) => setEditDraft({ ...editDraft, amount: e.target.value })} className={`${inputCls} tabular-nums`} /></div>
                            <div><label className={labelCls}>التاريخ</label><input type="date" value={editDraft.payment_date} onChange={(e) => setEditDraft({ ...editDraft, payment_date: e.target.value })} className={inputCls} /></div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>طريقة الدفع</label><select value={editDraft.payment_method} onChange={(e) => setEditDraft({ ...editDraft, payment_method: e.target.value })} className={inputCls}><option value="cash">نقدي</option><option value="bank_transfer">تحويل بنكي</option><option value="pos_card">بطاقة / POS</option><option value="cheque">شيك</option></select></div>
                            <div><label className={labelCls}>المرجع</label><input placeholder="المرجع" value={editDraft.reference_no} onChange={(e) => setEditDraft({ ...editDraft, reference_no: e.target.value })} className={`${inputCls} font-mono`} /></div>
                        </div>
                        <div><label className={labelCls}>ملاحظات</label><textarea rows={2} value={editDraft.notes} onChange={(e) => setEditDraft({ ...editDraft, notes: e.target.value })} className={inputCls} /></div>
                        <button type="submit" className="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm transition-colors">حفظ التعديل</button>
                    </form>
                </ModalShell>
            )}

            {showBulk && (
                <ModalShell title="دفع مجمّع لولي الأمر" subtitle="توزيع تلقائي بالأقدمية (FIFO)" tone="indigo" icon={Users} onClose={() => setShowBulk(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); bulkForm.post(route('finance.payments.parent-bulk'), { onSuccess: () => { setShowBulk(false); bulkForm.reset('parent_user_id', 'amount', 'reference_no', 'notes'); } }); }} className="space-y-3.5">
                        <div>
                            <label className={labelCls}>ولي الأمر</label>
                            <select required value={bulkForm.data.parent_user_id} onChange={(e) => bulkForm.setData('parent_user_id', e.target.value)} className={inputCls}>
                                <option value="">اختر ولي الأمر...</option>
                                {parents.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.phone || '—'})</option>)}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>إجمالي المبلغ</label><input required type="number" step="0.01" placeholder="0.00" value={bulkForm.data.amount} onChange={(e) => bulkForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                            <div><label className={labelCls}>التاريخ</label><input type="date" value={bulkForm.data.payment_date} onChange={(e) => bulkForm.setData('payment_date', e.target.value)} className={inputCls} /></div>
                        </div>
                        <div>
                            <label className={labelCls}>طريقة الدفع</label>
                            <select value={bulkForm.data.payment_method} onChange={(e) => bulkForm.setData('payment_method', e.target.value)} className={inputCls}>
                                <option value="cash">نقدي</option>
                                <option value="bank_transfer">تحويل بنكي</option>
                                <option value="pos_card">بطاقة / POS</option>
                            </select>
                        </div>
                        <button type="submit" disabled={bulkForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm shadow-sm disabled:opacity-50 transition-colors">
                            {bulkForm.processing && <RefreshCw size={15} className="animate-spin" />}
                            تنفيذ التوزيع
                        </button>
                    </form>
                </ModalShell>
            )}

            {showRefund && (
                <ModalShell title="إصدار سند استرداد / إشعار دائن" tone="rose" icon={RotateCcw} onClose={() => setShowRefund(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); refundForm.post(route('finance.payments.refund'), { onSuccess: () => { setShowRefund(false); refundForm.reset('student_id', 'amount', 'notes'); } }); }} className="space-y-3.5">
                        <div>
                            <label className={labelCls}>الطالب</label>
                            <select required value={refundForm.data.student_id} onChange={(e) => refundForm.setData('student_id', e.target.value)} className={inputCls}>
                                <option value="">اختر الطالب...</option>
                                {students.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>نوع السند</label>
                                <select value={refundForm.data.direction} onChange={(e) => refundForm.setData('direction', e.target.value)} className={inputCls}>
                                    <option value="refund">سند استرداد</option>
                                    <option value="credit_note">إشعار دائن</option>
                                </select>
                            </div>
                            <div>
                                <label className={labelCls}>المبلغ</label>
                                <input required type="number" step="0.01" placeholder="0.00" value={refundForm.data.amount} onChange={(e) => refundForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                            </div>
                        </div>
                        <div>
                            <label className={labelCls}>السبب (إلزامي)</label>
                            <textarea required rows={3} placeholder="اكتب سبب الاسترداد أو الإشعار الدائن..." value={refundForm.data.notes} onChange={(e) => refundForm.setData('notes', e.target.value)} className={inputCls} />
                        </div>
                        <button type="submit" disabled={refundForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm shadow-sm disabled:opacity-50 transition-colors">
                            {refundForm.processing && <RefreshCw size={15} className="animate-spin" />}
                            إصدار السند
                        </button>
                    </form>
                </ModalShell>
            )}

            {voidTarget && (
                <ModalShell title="إلغاء السند (قيد عكسي)" subtitle={voidTarget.receipt_number} tone="rose" icon={Ban} onClose={() => setVoidTarget(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); voidForm.post(route('finance.payments.void', voidTarget.id), { onSuccess: () => { setVoidTarget(null); voidForm.reset(); } }); }} className="space-y-3.5">
                        <div className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700 text-xs flex justify-between">
                            <span>الطالب: <strong>{voidTarget.student?.user?.name || '—'}</strong></span>
                            <span className="font-extrabold text-rose-600 tabular-nums">{fmt(voidTarget.amount, symbol)}</span>
                        </div>
                        <div>
                            <label className={labelCls}>سبب الإلغاء الإلزامي</label>
                            <div className="flex flex-wrap gap-1.5 mb-2">
                                {VOID_REASONS.map((r) => (
                                    <button key={r} type="button" onClick={() => voidForm.setData('void_reason', r)} className="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-700 dark:bg-slate-800 dark:text-slate-300 transition-colors">{r}</button>
                                ))}
                            </div>
                            <textarea required rows={3} placeholder="اكتب سبب الإلغاء لتوثيقه في السجل..." value={voidForm.data.void_reason} onChange={(e) => voidForm.setData('void_reason', e.target.value)} className={inputCls} />
                        </div>
                        <button type="submit" disabled={voidForm.processing || !voidForm.data.void_reason.trim()} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm shadow-sm disabled:opacity-50 transition-colors">
                            {voidForm.processing && <RefreshCw size={15} className="animate-spin" />}
                            تأكيد الإلغاء العكسي
                        </button>
                    </form>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
