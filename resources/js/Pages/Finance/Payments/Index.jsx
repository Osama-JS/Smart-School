import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import Pagination from '@/Components/Pagination';
import {
    AlertCircle,
    AlertTriangle,
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    Ban,
    Building2,
    Calendar,
    CalendarClock,
    Check,
    CheckCircle2,
    ChevronDown,
    Clock,
    CreditCard,
    Eye,
    FileText,
    Filter,
    Flag,
    Landmark,
    Lock,
    LockOpen,
    Pencil,
    Plus,
    Printer,
    Receipt,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    Trash2,
    User,
    Users,
    Vault,
    Wallet,
    X,
} from 'lucide-react';
import TransfersTab from './components/TransfersTab';
import VoucherReviewInspectTab from './components/VoucherReviewInspectTab';
import VoucherReviewReleaseTab from './components/VoucherReviewReleaseTab';
import VoucherDiagnosticsTab from './components/VoucherDiagnosticsTab';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const needsBankField = (method) => method === 'bank_transfer' || method === 'cheque';

function BankNameSelect({ bankAccounts = [], value = '', onChange, error }) {
    const activeBanks = useMemo(
        () => (bankAccounts || []).filter((acc) => acc && String(acc.bank_name || '').trim() !== '' && acc.is_active !== false),
        [bankAccounts]
    );
    const knownNames = useMemo(() => activeBanks.map((b) => String(b.bank_name).trim()), [activeBanks]);
    const isCustomValue = value !== '' && !knownNames.includes(String(value).trim());
    const [manualMode, setManualMode] = useState(isCustomValue);

    useEffect(() => {
        if (value !== '' && !knownNames.includes(String(value).trim())) {
            setManualMode(true);
        }
    }, [value, knownNames]);

    if (activeBanks.length === 0) {
        return (
            <div>
                <label className={labelCls}>اسم البنك</label>
                <input
                    placeholder="مثال: بنك الكريمي / البنك الأهلي..."
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className={inputCls}
                />
                <p className="text-[10px] text-slate-500 mt-1">
                    يمكنك إضافة أسماء البنوك كقائمة منسدلة من{' '}
                    <Link href={route('finance.settings.index')} className="text-emerald-700 dark:text-emerald-400 font-bold hover:underline">
                        الإعدادات المالية
                    </Link>
                    .
                </p>
                <FieldError message={error} />
            </div>
        );
    }

    return (
        <div className="space-y-1.5">
            <label className={labelCls}>اسم البنك</label>
            <FinanceSelect
                value={manualMode ? '__custom__' : value}
                onChange={(e) => {
                    const v = e.target.value;
                    if (v === '__custom__') {
                        setManualMode(true);
                        if (knownNames.includes(String(value).trim())) onChange('');
                    } else {
                        setManualMode(false);
                        onChange(v);
                    }
                }}
                className={inputCls}
            >
                <option value="">اختر البنك...</option>
                {activeBanks.map((acc, idx) => (
                    <option key={`${acc.bank_name}-${idx}`} value={acc.bank_name}>
                        {acc.bank_name}{acc.account_number ? ` — ${acc.account_number}` : ''}
                    </option>
                ))}
                <option value="__custom__">بنك آخر (إدخال يدوي)</option>
            </FinanceSelect>
            {manualMode && (
                <input
                    placeholder="اكتب اسم البنك يدوياً..."
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className={inputCls}
                />
            )}
            <FieldError message={error} />
        </div>
    );
}

const METHOD_META = {
    cash: { label: 'نقدي', soft: 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/60', Icon: Wallet },
    bank_transfer: { label: 'تحويل بنكي', soft: 'bg-sky-50 text-sky-700 border-sky-200/80 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800/60', Icon: Landmark },
    pos_card: { label: 'بطاقة / POS', soft: 'bg-indigo-50 text-indigo-700 border-indigo-200/80 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/60', Icon: CreditCard },
    cheque: { label: 'شيك', soft: 'bg-amber-50 text-amber-700 border-amber-200/80 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/60', Icon: FileText },
    online: { label: 'إلكتروني', soft: 'bg-violet-50 text-violet-700 border-violet-200/80 dark:bg-violet-900/30 dark:text-violet-300 dark:border-violet-800/60', Icon: CreditCard },
};

const getMethodMeta = (m) =>
    METHOD_META[m] || {
        label: m || 'غير محدد',
        soft: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        Icon: Wallet,
    };

const VOID_REASONS = [
    'خطأ في المبلغ المسجّل',
    'خطأ في اختيار اسم الطالب',
    'سند مكرر تم تسجيله مرتين',
    'إلغاء العملية بطلب ولي الأمر',
];

const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-colors duration-150';
const labelCls = 'block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1';
const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';

const FieldError = ({ message }) =>
    message ? <p className="text-[11px] font-semibold text-rose-600 dark:text-rose-400 mt-1">{message}</p> : null;

const StatusBadge = ({ status }) => {
    const map = {
        draft: {
            label: 'مسودة',
            cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
            Icon: Clock,
        },
        posted: {
            label: 'مرحّل',
            cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
            Icon: CheckCircle2,
        },
        voided: {
            label: 'ملغى',
            cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60',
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
        <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold border whitespace-nowrap ${cfg.cls}`}>
            <Icon size={11} className="shrink-0" />
            {cfg.label}
        </span>
    );
};

const ReviewBadge = ({ status }) => {
    if (status === 'reviewed') {
        return (
            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50 text-emerald-700 dark:bg-emerald-900/25 dark:text-emerald-300 text-[10px] font-bold">
                <ShieldCheck size={10} /> مراجَع
            </span>
        );
    }
    if (status === 'flagged') {
        return (
            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-amber-200 dark:border-amber-800/60 bg-amber-50 text-amber-700 dark:bg-amber-900/25 dark:text-amber-300 text-[10px] font-bold">
                <Flag size={10} /> ملاحظة
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-slate-200 dark:border-slate-700 bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400 text-[10px] font-semibold">
            غير مراجع
        </span>
    );
};

const DirectionBadge = ({ direction }) => {
    if (direction === 'refund') {
        return (
            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-rose-200/80 dark:border-rose-800/60 text-[10px] font-bold bg-rose-50 text-rose-700 dark:bg-rose-900/25 dark:text-rose-300">
                <ArrowUpRight size={10} /> استرداد
            </span>
        );
    }
    if (direction === 'credit_note') {
        return (
            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-indigo-200/80 dark:border-indigo-800/60 text-[10px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/25 dark:text-indigo-300">
                <FileText size={10} /> دائن
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-emerald-200/80 dark:border-emerald-800/60 text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/25 dark:text-emerald-300">
            <ArrowDownLeft size={10} /> قبض
        </span>
    );
};

function ModalShell({ title, subtitle, tone = 'emerald', size = 'md', icon: Icon, onClose, children }) {
    const headerTones = {
        emerald: 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700/80',
        indigo: 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700/80',
        rose: 'bg-rose-50/70 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800/60',
        amber: 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/60',
    };
    const iconTones = {
        emerald: 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-900/40 dark:text-emerald-300 dark:border-emerald-800/60',
        indigo: 'bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-900/40 dark:text-indigo-300 dark:border-indigo-800/60',
        rose: 'bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-900/40 dark:text-rose-300 dark:border-rose-800/60',
        amber: 'bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-900/40 dark:text-amber-300 dark:border-amber-800/60',
    };
    const sizeCls = size === 'lg' ? 'max-w-2xl' : 'max-w-md';

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50 backdrop-blur-[2px]"
            onClick={onClose}
        >
            <div
                onClick={(e) => e.stopPropagation()}
                className={`bg-white dark:bg-slate-900 rounded-[10px] w-full ${sizeCls} max-h-[92vh] flex flex-col shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden`}
            >
                <div className={`px-5 py-3.5 border-b flex items-center justify-between gap-3 ${headerTones[tone] || headerTones.emerald}`}>
                    <div className="flex items-center gap-2.5 min-w-0">
                        {Icon && (
                            <div className={`p-2 rounded-md shrink-0 ${iconTones[tone] || iconTones.emerald}`}>
                                <Icon size={16} />
                            </div>
                        )}
                        <div className="min-w-0">
                            <h3 className="font-bold text-slate-900 dark:text-white text-sm truncate">{title}</h3>
                            {subtitle && <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 font-mono truncate">{subtitle}</p>}
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 dark:hover:bg-slate-800 dark:hover:text-slate-200 transition-colors duration-150"
                        aria-label="إغلاق"
                    >
                        <X size={16} />
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

function SearchableSelect({
    options = [],
    value,
    onChange,
    placeholder = 'ابحث واختر...',
    emptyText = 'لا توجد نتائج مطابقة',
    symbol = 'ريال',
    showBalance = true,
    required = false,
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const wrapperRef = useRef(null);

    const selected = useMemo(
        () => options.find((opt) => String(opt.id) === String(value)) || null,
        [options, value]
    );

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return options.slice(0, 60);
        return options
            .filter((opt) => {
                const hay = [opt.name, opt.username, opt.phone].filter(Boolean).join(' ').toLowerCase();
                return hay.includes(q);
            })
            .slice(0, 60);
    }, [options, query]);

    useEffect(() => {
        const onDocClick = (e) => {
            if (wrapperRef.current && !wrapperRef.current.contains(e.target)) {
                setOpen(false);
            }
        };
        document.addEventListener('mousedown', onDocClick);
        return () => document.removeEventListener('mousedown', onDocClick);
    }, []);

    return (
        <div ref={wrapperRef} className="relative">
            {required && (
                <input
                    tabIndex={-1}
                    autoComplete="off"
                    className="sr-only"
                    value={value || ''}
                    onChange={() => {}}
                    required
                />
            )}
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                className={`${inputCls} flex items-center justify-between gap-2 text-right`}
            >
                <span className={`truncate ${selected ? 'text-slate-900 dark:text-slate-100 font-semibold' : 'text-slate-400'}`}>
                    {selected ? selected.name : placeholder}
                </span>
                <div className="flex items-center gap-1.5 shrink-0">
                    {selected && showBalance && Number(selected.remaining_balance || 0) > 0 && (
                        <span className="text-[10px] font-bold px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200/80 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60 tabular-nums">
                            {fmt(selected.remaining_balance, symbol)}
                        </span>
                    )}
                    <ChevronDown size={14} className="text-slate-400" />
                </div>
            </button>

            {open && (
                <div className="absolute z-40 mt-1 w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-md shadow-lg overflow-hidden">
                    <div className="p-2 border-b border-slate-100 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50">
                        <div className="relative">
                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                            <input
                                autoFocus
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="ابحث بالاسم أو الرقم..."
                                className="w-full rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 pr-8 pl-2.5 py-1.5 text-xs focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                            />
                        </div>
                    </div>
                    <div className="max-h-56 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/70">
                        {filtered.length === 0 ? (
                            <p className="text-center text-xs text-slate-400 py-4">{emptyText}</p>
                        ) : (
                            filtered.map((opt) => {
                                const isSelected = String(opt.id) === String(value);
                                const bal = Number(opt.remaining_balance || 0);
                                return (
                                    <button
                                        key={opt.id}
                                        type="button"
                                        onClick={() => {
                                            onChange(String(opt.id));
                                            setOpen(false);
                                            setQuery('');
                                        }}
                                        className={`w-full px-3 py-2 text-right flex items-center justify-between gap-2 text-xs transition-colors duration-150 ${
                                            isSelected
                                                ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-200'
                                                : 'hover:bg-slate-50 dark:hover:bg-slate-800/60 text-slate-800 dark:text-slate-200'
                                        }`}
                                    >
                                        <div className="min-w-0">
                                            <div className="font-bold truncate flex items-center gap-1.5">
                                                {isSelected && <Check size={12} className="text-emerald-600 shrink-0" />}
                                                <span className="truncate">{opt.name}</span>
                                            </div>
                                            <div className="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 flex items-center gap-2 font-mono">
                                                {opt.username && <span>{opt.username}</span>}
                                                {opt.phone && <span>{opt.phone}</span>}
                                                {typeof opt.children_count === 'number' && (
                                                    <span className="font-sans">{opt.children_count} أبناء</span>
                                                )}
                                            </div>
                                        </div>
                                        {showBalance && (
                                            <span className={`shrink-0 text-[10px] font-bold px-1.5 py-0.5 rounded tabular-nums border ${
                                                bal > 0
                                                    ? 'bg-rose-50 text-rose-700 border-rose-200/80 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'
                                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60'
                                            }`}>
                                                {bal > 0 ? `متبقي ${fmt(bal, symbol)}` : 'خالص'}
                                            </span>
                                        )}
                                    </button>
                                );
                            })
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}

export default function FinancePaymentsIndex({
    payments,
    draftCount = 0,
    openCashbox = {},
    postingBatches = [],
    transfers = [],
    studentInvoices = {},
    reviewInspect = { summary: {}, items: [] },
    reviewLocked = [],
    reviewLogs = [],
    diagnostics = {},
    setting,
    students = [],
    parents = [],
    branches = [],
    canSwitchBranches = false,
    can = {},
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const rows = payments?.data || [];
    const openPayments = openCashbox?.payments || [];
    const today = new Date().toISOString().slice(0, 10);

    const canCollect = Boolean(can.collect);
    const canManageDrafts = Boolean(can.manage_drafts ?? can.collect);
    const canPost = Boolean(can.post);
    const canCloseCashbox = Boolean(can.close_cashbox);
    const canVoid = Boolean(can.void ?? can.void_refund);
    const canRefund = Boolean(can.refund ?? can.void_refund);
    const canVoidRefund = Boolean(can.void_refund);
    const canMonitorDates = Boolean(can.monitor_dates);
    const canViewStudent = Boolean(can.view_student);
    const canTransfers = Boolean(can.transfer_fees || can.transfer_paid);
    const canReviewVouchers = Boolean(can.review_vouchers);
    const canReleaseReviews = Boolean(can.release_reviews);
    const canDiagnostics = Boolean(can.view_diagnostics);

    const allowedTabs = ['vouchers', 'cashbox', 'transfers', 'review_inspect', 'review_release', 'diagnostics'];
    const [tab, setTab] = useState(allowedTabs.includes(filters.tab) ? filters.tab : 'vouchers');
    const [selectedDrafts, setSelectedDrafts] = useState([]);
    const [searchInput, setSearchInput] = useState(filters.search || '');
    const [dismissedFlash, setDismissedFlash] = useState(false);

    const [showPay, setShowPay] = useState(false);
    const [showBulk, setShowBulk] = useState(false);
    const [showRefund, setShowRefund] = useState(false);
    const [voidTarget, setVoidTarget] = useState(null);
    const [editDraftTarget, setEditDraftTarget] = useState(null);
    const [viewVoucher, setViewVoucher] = useState(null);
    const [confirmAction, setConfirmAction] = useState(null);
    const [confirmBusy, setConfirmBusy] = useState(false);
    const [showOpenPreview, setShowOpenPreview] = useState(true);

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

    const editDraftForm = useForm({
        amount: '',
        payment_method: 'cash',
        payment_date: today,
        reference_no: '',
        bank_name: '',
        notes: '',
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
        reference_no: '',
        bank_name: '',
        notes: '',
    });

    const voidForm = useForm({ void_reason: '' });

    const closeBoxForm = useForm({
        branch_id: filters.branch_id,
        batch_date: filters.cashbox_date || today,
        notes: '',
    });

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        setSearchInput(filters.search || '');
    }, [filters.search]);

    useEffect(() => {
        setTab(allowedTabs.includes(filters.tab) ? filters.tab : 'vouchers');
    }, [filters.tab]);

    // Sync branch_id across all forms when switching branch
    useEffect(() => {
        if (!filters.branch_id) return;
        payForm.setData('branch_id', filters.branch_id);
        bulkForm.setData('branch_id', filters.branch_id);
        refundForm.setData('branch_id', filters.branch_id);
        closeBoxForm.setData('branch_id', filters.branch_id);
        setSelectedDrafts([]);
    }, [filters.branch_id]);

    // Sync default draft mode when branch settings change
    useEffect(() => {
        payForm.setData('save_as_draft', setting?.voucher_posting_mode === 'draft_then_post');
    }, [setting?.voucher_posting_mode]);

    // Sync cashbox date with server filter
    useEffect(() => {
        closeBoxForm.setData('batch_date', filters.cashbox_date || today);
    }, [filters.cashbox_date]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setShowPay(false);
                setShowBulk(false);
                setShowRefund(false);
                setVoidTarget(null);
                setEditDraftTarget(null);
                setViewVoucher(null);
                setConfirmAction(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const applyFilters = (overrides = {}) => {
        const next = { ...filters, tab, ...overrides };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined) delete next[k];
        });
        router.get(route('finance.payments.index'), next, { preserveState: true, preserveScroll: true });
    };

    const applyFilter = (key, val) => applyFilters({ [key]: val });

    const switchTab = (nextTab) => {
        setTab(nextTab);
        applyFilters({ tab: nextTab });
    };

    const resetFilters = () => {
        setSearchInput('');
        setSelectedDrafts([]);
        router.get(
            route('finance.payments.index'),
            { branch_id: filters.branch_id, tab },
            { preserveState: true }
        );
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

    const selectedPayStudent = useMemo(
        () => students.find((s) => String(s.id) === String(payForm.data.student_id)) || null,
        [students, payForm.data.student_id]
    );

    const selectedBulkParent = useMemo(
        () => parents.find((p) => String(p.id) === String(bulkForm.data.parent_user_id)) || null,
        [parents, bulkForm.data.parent_user_id]
    );

    const toggleDraft = (id) => {
        setSelectedDrafts((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const openEditDraft = (p) => {
        editDraftForm.clearErrors();
        editDraftForm.setData({
            amount: p.amount ?? '',
            payment_method: p.payment_method || 'cash',
            payment_date: String(p.payment_date || '').slice(0, 10) || today,
            reference_no: p.reference_no || '',
            bank_name: p.bank_name || '',
            notes: p.notes || '',
        });
        setEditDraftTarget(p);
    };

    const requestPostSingle = (p) => {
        setConfirmAction({
            title: 'تأكيد ترحيل السند',
            tone: 'emerald',
            icon: CheckCircle2,
            description: `سيتم ترحيل السند رقم ${p.receipt_number} بمبلغ ${fmt(p.amount, symbol)} للطالب (${p.student?.user?.name || '—'}) وتحديث الفواتير والأقساط ودفتر الأستاذ فوراً.`,
            confirmLabel: 'تأكيد الترحيل',
            onConfirm: () => {
                setConfirmBusy(true);
                router.post(
                    route('finance.payments.post', p.id),
                    {},
                    {
                        preserveScroll: true,
                        onFinish: () => {
                            setConfirmBusy(false);
                            setConfirmAction(null);
                        },
                    }
                );
            },
        });
    };

    const requestPostBatch = () => {
        if (selectedDrafts.length === 0) return;
        setConfirmAction({
            title: 'تأكيد ترحيل المسودات المحددة',
            tone: 'amber',
            icon: CheckCircle2,
            description: `سيتم ترحيل ${selectedDrafts.length} مسودة بإجمالي ${fmt(selectedDraftsTotal, symbol)} وتحديث أرصدة الطلاب ودفتر الأستاذ.`,
            confirmLabel: `ترحيل (${selectedDrafts.length}) مسودة`,
            onConfirm: () => {
                setConfirmBusy(true);
                router.post(
                    route('finance.payments.post-batch'),
                    { branch_id: filters.branch_id, payment_ids: selectedDrafts },
                    {
                        preserveScroll: true,
                        onSuccess: () => setSelectedDrafts([]),
                        onFinish: () => {
                            setConfirmBusy(false);
                            setConfirmAction(null);
                        },
                    }
                );
            },
        });
    };

    const requestDeleteDraft = (p) => {
        setConfirmAction({
            title: 'تأكيد حذف المسودة',
            tone: 'rose',
            icon: Trash2,
            description: `هل أنت متأكد من حذف مسودة السند رقم ${p.receipt_number} بمبلغ ${fmt(p.amount, symbol)} نهائياً؟ لا يمكن التراجع عن هذا الإجراء.`,
            confirmLabel: 'حذف المسودة',
            onConfirm: () => {
                setConfirmBusy(true);
                router.delete(route('finance.payments.draft.destroy', p.id), {
                    preserveScroll: true,
                    onSuccess: () => setSelectedDrafts((prev) => prev.filter((id) => id !== p.id)),
                    onFinish: () => {
                        setConfirmBusy(false);
                        setConfirmAction(null);
                    },
                });
            },
        });
    };

    const requestCloseCashbox = (e) => {
        e.preventDefault();
        if (!openCashbox?.payments_count) return;
        setConfirmAction({
            title: 'تأكيد إقفال الصندوق اليومي',
            tone: 'indigo',
            icon: Lock,
            description: `سيتم إقفال ${openCashbox.payments_count} سنداً مرحّلاً مفتوحاً حتى تاريخ ${closeBoxForm.data.batch_date} بصافي قدره ${fmt(openCashbox.net_total, symbol)}. بعد الإقفال يُمنع تعديل أو إلغاء هذه السندات.`,
            confirmLabel: 'تأكيد الإقفال وإصدار الكشف',
            onConfirm: () => {
                setConfirmBusy(true);
                closeBoxForm.post(route('finance.payments.close-cashbox'), {
                    preserveScroll: true,
                    onFinish: () => {
                        setConfirmBusy(false);
                        setConfirmAction(null);
                    },
                });
            },
        });
    };

    const policyLabel =
        setting?.voucher_posting_mode === 'draft_then_post'
            ? 'مسودة ثم ترحيل'
            : setting?.voucher_posting_mode === 'threshold_post'
                ? `فوري حتى ${fmt(setting?.posting_approval_threshold, symbol)}`
                : 'ترحيل فوري';

    const handleCashboxDateChange = (val) => {
        closeBoxForm.setData('batch_date', val);
        applyFilters({ tab: 'cashbox', cashbox_date: val });
    };

    return (
        <AdminLayout activeMenu="التحصيل وسندات القبض">
            <Head title="التحصيل وسندات القبض" />

            <div className="space-y-4">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <CheckCircle2 size={16} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors">
                            <X size={15} />
                        </button>
                    </div>
                )}

                {!dismissedFlash && flash?.error && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <AlertCircle size={16} className="text-rose-600 dark:text-rose-400 shrink-0" />
                            <span>{flash.error}</span>
                        </div>
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors">
                            <X size={15} />
                        </button>
                    </div>
                )}

                {/* Header Card */}
                <div className="erp-page-header !p-0">
                    <div className="p-5 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 border-b border-slate-100 dark:border-slate-800">
                        <div className="flex items-center gap-3">
                            <div className="p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60 shrink-0">
                                <Receipt size={22} />
                            </div>
                            <div>
                                <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                                    التحصيل وترحيل السندات وإقفال الصندوق
                                </h1>
                                <div className="flex flex-wrap items-center gap-2 mt-1 text-xs text-slate-500 dark:text-slate-400">
                                    <span>سياسة الترحيل:</span>
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-bold border border-indigo-200/80 dark:border-indigo-800/60">
                                        <ShieldCheck size={11} />
                                        {policyLabel}
                                    </span>
                                    {setting?.accounting_lock_date && (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-mono text-[11px] border border-slate-200 dark:border-slate-700">
                                            <Lock size={10} /> مقفل حتى: {String(setting.accounting_lock_date).slice(0, 10)}
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                            {canSwitchBranches && branches.length > 1 && (
                                <div className="relative">
                                    <Building2 size={14} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <FinanceSelect
                                        value={filters.branch_id || ''}
                                        onChange={(e) => applyFilter('branch_id', e.target.value)}
                                        className="pr-8 pl-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500/20"
                                    >
                                        {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                    </FinanceSelect>
                                </div>
                            )}

                            {canMonitorDates && (
                                <Link
                                    href={route('finance.payments.date-monitor.index')}
                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-amber-50 hover:bg-amber-100 dark:bg-amber-900/30 dark:hover:bg-amber-900/50 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 text-xs font-bold transition-colors duration-150"
                                >
                                    <CalendarClock size={14} />
                                    مراقب التواريخ
                                </Link>
                            )}
                            {canCollect && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => { payForm.clearErrors(); setShowPay(true); }}
                                        className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors duration-150"
                                    >
                                        <Plus size={14} />
                                        سند قبض
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => { bulkForm.clearErrors(); setShowBulk(true); }}
                                        className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors duration-150"
                                    >
                                        <Users size={14} />
                                        دفع مجمّع
                                    </button>
                                </>
                            )}
                            {canRefund && (
                                <button
                                    type="button"
                                    onClick={() => { refundForm.clearErrors(); setShowRefund(true); }}
                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 dark:hover:text-white border border-rose-200 dark:border-rose-800/60 text-xs font-bold transition-colors duration-150"
                                >
                                    <RotateCcw size={13} />
                                    استرداد / دائن
                                </button>
                            )}
                        </div>
                    </div>

                    {/* KPI Strip */}
                    <div className="p-4 grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="flex items-center justify-between p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200/80 dark:border-slate-700/70">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">مسودات بانتظار الترحيل</p>
                                <p className="text-xl font-bold text-amber-600 dark:text-amber-400 mt-0.5 tabular-nums">{draftCount}</p>
                            </div>
                            <div className="p-2 rounded-md bg-amber-50 dark:bg-amber-900/25 text-amber-600 dark:text-amber-400 border border-amber-200/70 dark:border-amber-800/50"><Clock size={17} /></div>
                        </div>
                        <div className="flex items-center justify-between p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200/80 dark:border-slate-700/70">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">سندات مفتوحة بالصندوق</p>
                                <p className="text-xl font-bold text-indigo-600 dark:text-indigo-400 mt-0.5 tabular-nums">{openCashbox?.payments_count || 0}</p>
                            </div>
                            <div className="p-2 rounded-md bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-800/50"><Vault size={17} /></div>
                        </div>
                        <div className="flex items-center justify-between p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200/80 dark:border-slate-700/70">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">صافي الصندوق المفتوح</p>
                                <p className="text-base font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{fmt(openCashbox?.net_total, symbol)}</p>
                            </div>
                            <div className="p-2 rounded-md bg-emerald-50 dark:bg-emerald-900/25 text-emerald-600 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-800/50"><Wallet size={17} /></div>
                        </div>
                        <div className="flex items-center justify-between p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200/80 dark:border-slate-700/70">
                            <div>
                                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">دفعات الإقفال السابقة</p>
                                <p className="text-xl font-bold text-slate-800 dark:text-white mt-0.5 tabular-nums">{postingBatches.length}</p>
                            </div>
                            <div className="p-2 rounded-md bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300 border border-slate-300/70 dark:border-slate-600"><Lock size={17} /></div>
                        </div>
                    </div>
                </div>

                {/* Tabs + Contextual Draft Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div className="flex flex-wrap p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 w-fit gap-1">
                        <button
                            type="button"
                            onClick={() => switchTab('vouchers')}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                tab === 'vouchers'
                                    ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Receipt size={14} />
                            <span>سجل السندات والترحيل</span>
                            {draftCount > 0 && (
                                <span className="px-1.5 py-0.5 rounded text-[10px] bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 tabular-nums">
                                    {draftCount}
                                </span>
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={() => switchTab('cashbox')}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                tab === 'cashbox'
                                    ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Lock size={14} />
                            <span>إقفال الصندوق اليومي</span>
                            <span className="px-1.5 py-0.5 rounded text-[10px] bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200 tabular-nums">
                                {openCashbox?.payments_count || 0}
                            </span>
                        </button>
                        {canTransfers && (
                            <button
                                type="button"
                                onClick={() => switchTab('transfers')}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                    tab === 'transfers'
                                        ? 'bg-white dark:bg-slate-900 text-sky-700 dark:text-sky-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                }`}
                            >
                                <ArrowLeftRight size={14} />
                                <span>سندات التحويل</span>
                                <span className="px-1.5 py-0.5 rounded text-[10px] bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200 tabular-nums">
                                    {transfers.length}
                                </span>
                            </button>
                        )}
                        {canReviewVouchers && (
                            <button
                                type="button"
                                onClick={() => switchTab('review_inspect')}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                    tab === 'review_inspect'
                                        ? 'bg-white dark:bg-slate-900 text-amber-700 dark:text-amber-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                }`}
                            >
                                <ShieldCheck size={14} />
                                <span>فحص مراجعة السندات</span>
                                {Number(reviewInspect?.summary?.unreviewed_count || 0) > 0 && (
                                    <span className="px-1.5 py-0.5 rounded text-[10px] bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 tabular-nums">
                                        {reviewInspect.summary.unreviewed_count}
                                    </span>
                                )}
                            </button>
                        )}
                        {canReleaseReviews && (
                            <button
                                type="button"
                                onClick={() => switchTab('review_release')}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                    tab === 'review_release'
                                        ? 'bg-white dark:bg-slate-900 text-rose-700 dark:text-rose-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                }`}
                            >
                                <LockOpen size={14} />
                                <span>تحرير مراجعة السندات</span>
                                <span className="px-1.5 py-0.5 rounded text-[10px] bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200 tabular-nums">
                                    {reviewLocked.length}
                                </span>
                            </button>
                        )}
                        {canDiagnostics && (
                            <button
                                type="button"
                                onClick={() => switchTab('diagnostics')}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                    tab === 'diagnostics'
                                        ? 'bg-white dark:bg-slate-900 text-rose-700 dark:text-rose-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                }`}
                            >
                                <ShieldAlert size={14} />
                                <span>تدقيق وأخطاء السندات</span>
                            </button>
                        )}
                    </div>

                    {canPost && tab === 'vouchers' && selectedDrafts.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2.5 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 px-3 py-1.5 rounded-md">
                            <span className="text-xs font-bold text-amber-900 dark:text-amber-200">
                                تم تحديد <span className="tabular-nums">{selectedDrafts.length}</span> مسودة
                                <span className="mx-1.5 text-amber-400">•</span>
                                <span className="tabular-nums">{fmt(selectedDraftsTotal, symbol)}</span>
                            </span>
                            <button type="button" onClick={() => setSelectedDrafts([])} className="text-xs font-semibold text-amber-700 dark:text-amber-300 hover:underline px-1">إلغاء</button>
                            <button
                                type="button"
                                onClick={requestPostBatch}
                                className="inline-flex items-center gap-1 px-3 py-1 rounded bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors duration-150"
                            >
                                <CheckCircle2 size={13} /> ترحيل المحدد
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
                                <div className="flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-300">
                                    <Filter size={13} className="text-emerald-600" />
                                    <span>تصفية سجل السندات</span>
                                </div>
                                {hasActiveFilters && (
                                    <button type="button" onClick={resetFilters} className="inline-flex items-center gap-1 text-xs font-bold text-rose-600 hover:text-rose-700 dark:text-rose-400">
                                        <RotateCcw size={12} /> مسح الفلاتر
                                    </button>
                                )}
                            </div>
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                <div className="lg:col-span-3">
                                    <label className={labelCls}>بحث سريع</label>
                                    <div className="flex gap-1.5">
                                        <div className="relative flex-1">
                                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                            <input
                                                placeholder="رقم السند أو المرجع أو الطالب..."
                                                value={searchInput}
                                                onChange={(e) => setSearchInput(e.target.value)}
                                                onKeyDown={(e) => e.key === 'Enter' && applyFilter('search', searchInput)}
                                                className={`${inputCls} pr-8 pl-7 text-xs`}
                                            />
                                            {searchInput && (
                                                <button type="button" onClick={() => { setSearchInput(''); if (filters.search) applyFilter('search', ''); }} className="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                                    <X size={13} />
                                                </button>
                                            )}
                                        </div>
                                        <button type="button" onClick={() => applyFilter('search', searchInput)} className="px-3 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shrink-0 transition-colors duration-150">بحث</button>
                                    </div>
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>الحالة</label>
                                    <FinanceSelect value={filters.status || ''} onChange={(e) => applyFilter('status', e.target.value)} className={`${inputCls} text-xs`}>
                                        <option value="">كل الحالات</option>
                                        <option value="draft">مسودات بانتظار الترحيل</option>
                                        <option value="posted">مرحّلة</option>
                                        <option value="voided">ملغاة</option>
                                    </FinanceSelect>
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>طريقة الدفع</label>
                                    <FinanceSelect value={filters.payment_method || ''} onChange={(e) => applyFilter('payment_method', e.target.value)} className={`${inputCls} text-xs`}>
                                        <option value="">كل الطرق</option>
                                        <option value="cash">نقدي</option>
                                        <option value="bank_transfer">تحويل بنكي</option>
                                        <option value="pos_card">بطاقة / POS</option>
                                        <option value="cheque">شيك</option>
                                        <option value="online">إلكتروني</option>
                                    </FinanceSelect>
                                </div>
                                <div className="lg:col-span-1">
                                    <label className={labelCls}>النوع</label>
                                    <FinanceSelect value={filters.direction || ''} onChange={(e) => applyFilter('direction', e.target.value)} className={`${inputCls} text-xs px-2`}>
                                        <option value="">الكل</option>
                                        <option value="payment">قبض</option>
                                        <option value="refund">استرداد</option>
                                        <option value="credit_note">دائن</option>
                                    </FinanceSelect>
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>من تاريخ</label>
                                    <FinanceDateInput type="date" value={filters.from_date || ''} onChange={(e) => applyFilter('from_date', e.target.value)} className={`${inputCls} text-xs`} />
                                </div>
                                <div className="lg:col-span-2">
                                    <label className={labelCls}>إلى تاريخ</label>
                                    <FinanceDateInput type="date" value={filters.to_date || ''} onChange={(e) => applyFilter('to_date', e.target.value)} className={`${inputCls} text-xs`} />
                                </div>
                            </div>
                        </div>

                        {/* Vouchers Table */}
                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            {canPost && (
                                                <th className="px-3 py-3 w-10">
                                                    <input
                                                        type="checkbox"
                                                        className="rounded border-slate-300 text-amber-600 focus:ring-amber-500 disabled:opacity-40"
                                                        disabled={draftIdsOnPage.length === 0}
                                                        checked={allDraftsSelected}
                                                        onChange={(e) => setSelectedDrafts(e.target.checked ? draftIdsOnPage : [])}
                                                        title={draftIdsOnPage.length === 0 ? 'لا توجد مسودات في هذه الصفحة' : 'تحديد كل المسودات'}
                                                    />
                                                </th>
                                            )}
                                            <th className="px-4 py-3 whitespace-nowrap">رقم السند</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الطريقة</th>
                                            <th className="px-4 py-3 whitespace-nowrap">المبلغ</th>
                                            <th className="px-4 py-3 whitespace-nowrap">التاريخ</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الحالة / الدفعة</th>
                                            <th className="px-4 py-3 whitespace-nowrap text-center">إجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {rows.length === 0 ? (
                                            <tr>
                                                <td colSpan={canPost ? 8 : 7} className="text-center py-14 px-4">
                                                    <div className="flex flex-col items-center gap-2.5">
                                                        <div className="p-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                            <Receipt size={26} />
                                                        </div>
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">لا توجد سندات مسجلة</p>
                                                        {hasActiveFilters && (
                                                            <button type="button" onClick={resetFilters} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">
                                                                <RotateCcw size={12} /> عرض كل السندات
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
                                                        ? 'border-r-[3px] border-r-amber-400 bg-amber-50/20 dark:bg-amber-950/10'
                                                        : p.status === 'voided'
                                                            ? 'border-r-[3px] border-r-rose-300 opacity-75'
                                                            : 'border-r-[3px] border-r-transparent';

                                                return (
                                                    <tr key={p.id} className={`${rowAccent} hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors duration-150`}>
                                                        {canPost && (
                                                            <td className="px-3 py-3">
                                                                {p.status === 'draft' && (
                                                                    <input
                                                                        type="checkbox"
                                                                        className="rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                                                        checked={selectedDrafts.includes(p.id)}
                                                                        onChange={() => toggleDraft(p.id)}
                                                                    />
                                                                )}
                                                            </td>
                                                        )}
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="font-bold font-mono text-[13px] text-slate-900 dark:text-white">{p.receipt_number}</div>
                                                            <div className="flex items-center gap-1.5 mt-1">
                                                                <DirectionBadge direction={p.direction} />
                                                                {p.reference_no && <span className="text-[10px] font-mono text-slate-400">#{p.reference_no}</span>}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {canViewStudent && p.student_id ? (
                                                                <Link
                                                                    href={route('finance.students.show', p.student_id)}
                                                                    className="font-bold text-slate-900 dark:text-white hover:text-emerald-600 dark:hover:text-emerald-400 hover:underline transition-colors"
                                                                >
                                                                    {p.student?.user?.name || '—'}
                                                                </Link>
                                                            ) : (
                                                                <div className="font-bold text-slate-900 dark:text-white">{p.student?.user?.name || '—'}</div>
                                                            )}
                                                            {p.received_by?.name && (
                                                                <div className="text-[10px] text-slate-400 mt-0.5 inline-flex items-center gap-1">
                                                                    <User size={10} /> {p.received_by.name}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[11px] font-bold ${meta.soft}`}>
                                                                <MethodIcon size={11} /> {meta.label}
                                                            </span>
                                                        </td>
                                                        <td className={`px-4 py-3 whitespace-nowrap font-bold tabular-nums ${isRefund ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                                            {isRefund ? '-' : ''}{fmt(p.amount, symbol)}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap font-mono text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                                                            <span className="inline-flex items-center gap-1">
                                                                <Calendar size={12} className="text-slate-400" />
                                                                {String(p.payment_date || '').slice(0, 10) || '—'}
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="flex flex-col gap-1 items-start">
                                                                <StatusBadge status={p.status} />
                                                                {p.status !== 'draft' && (p.review_status === 'reviewed' || p.review_status === 'flagged') && (
                                                                    <ReviewBadge status={p.review_status} />
                                                                )}
                                                                {p.posting_batch?.batch_number && (
                                                                    <span className="inline-flex items-center gap-1 text-[10px] text-slate-500 font-mono">
                                                                        <Lock size={9} /> {p.posting_batch.batch_number}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="flex flex-wrap items-center justify-center gap-1">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setViewVoucher(p)}
                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-[11px] font-bold transition-colors duration-150"
                                                                    title="تفاصيل السند"
                                                                >
                                                                    <Eye size={12} /> تفاصيل
                                                                </button>

                                                                {p.status === 'draft' ? (
                                                                    <>
                                                                        {canPost && (
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => requestPostSingle(p)}
                                                                                className="inline-flex items-center gap-1 px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition-colors duration-150"
                                                                            >
                                                                                <CheckCircle2 size={12} /> ترحيل
                                                                            </button>
                                                                        )}
                                                                        {canManageDrafts && (
                                                                            <>
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => openEditDraft(p)}
                                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60 text-[11px] font-bold transition-colors duration-150"
                                                                                >
                                                                                    <Pencil size={11} /> تعديل
                                                                                </button>
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => requestDeleteDraft(p)}
                                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/60 text-[11px] font-bold transition-colors duration-150"
                                                                                    title="حذف المسودة"
                                                                                >
                                                                                    <Trash2 size={11} />
                                                                                </button>
                                                                            </>
                                                                        )}
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <a
                                                                            href={route('finance.payments.pdf', p.id)}
                                                                            target="_blank"
                                                                            rel="noreferrer"
                                                                            className="inline-flex items-center gap-1 px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60 text-[11px] font-bold transition-colors duration-150"
                                                                        >
                                                                            <Printer size={11} /> PDF
                                                                        </a>
                                                                        <a
                                                                            href={route('finance.payments.thermal', p.id)}
                                                                            target="_blank"
                                                                            rel="noreferrer"
                                                                            className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-[11px] font-bold transition-colors duration-150"
                                                                        >
                                                                            <Receipt size={11} /> حراري
                                                                        </a>
                                                                        {canVoid && p.status === 'posted' && !p.posting_batch_id && (
                                                                            <button
                                                                                type="button"
                                                                                disabled={p.review_status === 'reviewed'}
                                                                                title={p.review_status === 'reviewed' ? 'محمي بالمراجعة — يجب تحرير المراجعة أولاً' : 'إلغاء السند'}
                                                                                onClick={() => { voidForm.clearErrors(); voidForm.reset(); setVoidTarget(p); }}
                                                                                className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/60 text-[11px] font-bold disabled:opacity-40 disabled:cursor-not-allowed transition-colors duration-150"
                                                                            >
                                                                                {p.review_status === 'reviewed' ? <Lock size={11} /> : <Ban size={11} />} إلغاء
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
                                <div className="px-4 py-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/50">
                                    <Pagination data={payments} />
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* ==================== TAB 2: DAILY CASHBOX CLOSING ==================== */}
                {tab === 'cashbox' && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3">
                            <div className={`${cardCls} p-3.5 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">سندات مفتوحة</p>
                                <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{openCashbox?.payments_count || 0}</p>
                            </div>
                            <div className={`${cardCls} p-3.5 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">نقدي</p>
                                <p className="text-sm font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">{fmt(openCashbox?.total_cash, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-3.5 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">تحويل بنكي</p>
                                <p className="text-sm font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">{fmt(openCashbox?.total_bank_transfer, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-3.5 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">بطاقة / POS</p>
                                <p className="text-sm font-bold text-indigo-700 dark:text-indigo-400 mt-1.5 tabular-nums">{fmt(openCashbox?.total_pos_card, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-3.5 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">أخرى (شيك / إلكتروني)</p>
                                <p className="text-sm font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">{fmt(openCashbox?.total_other, symbol)}</p>
                            </div>
                            <div className={`${cardCls} p-3.5 text-center`}>
                                <p className="text-[11px] font-bold text-slate-500">استردادات</p>
                                <p className="text-sm font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(openCashbox?.total_refunds, symbol)}</p>
                            </div>
                            <div className="bg-emerald-700 dark:bg-emerald-800 border border-emerald-800 dark:border-emerald-700 p-3.5 rounded-lg shadow-sm text-center text-white">
                                <p className="text-[11px] font-bold text-emerald-100">صافي الصندوق</p>
                                <p className="text-base font-bold mt-1.5 tabular-nums">{fmt(openCashbox?.net_total, symbol)}</p>
                            </div>
                        </div>

                        <form onSubmit={requestCloseCashbox} className={`${cardCls} p-4 space-y-4`}>
                            <div className="flex items-center justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                                <div className="flex items-center gap-2.5">
                                    <div className="p-2 rounded-md bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60"><Vault size={16} /></div>
                                    <div>
                                        <h3 className="font-bold text-sm text-slate-900 dark:text-white">تنفيذ إقفال الصندوق اليومي</h3>
                                        <p className="text-[11px] text-slate-500">تُحدَّث البطاقات والمعاينة أدناه مباشرة لتطابق السندات المفتوحة حتى التاريخ المختار</p>
                                    </div>
                                </div>
                                {!canPost && (
                                    <span className="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                        <Lock size={11} /> للعرض فقط
                                    </span>
                                )}
                            </div>
                            <div className="flex flex-col md:flex-row gap-3 items-end">
                                <div className="flex-1 w-full">
                                    <label className={labelCls}>إقفال جميع السندات المرحّلة حتى تاريخ</label>
                                    <FinanceDateInput
                                        type="date"
                                        value={closeBoxForm.data.batch_date}
                                        onChange={(e) => handleCashboxDateChange(e.target.value)}
                                        className={inputCls}
                                    />
                                    <FieldError message={closeBoxForm.errors.batch_date} />
                                </div>
                                <div className="flex-[2] w-full">
                                    <label className={labelCls}>ملاحظات الإقفال / الجرد</label>
                                    <input
                                        placeholder="مثال: تم مطابقة الصندوق النقدي وكشف الحساب..."
                                        value={closeBoxForm.data.notes}
                                        onChange={(e) => closeBoxForm.setData('notes', e.target.value)}
                                        className={inputCls}
                                    />
                                    <FieldError message={closeBoxForm.errors.notes} />
                                </div>
                                {canCloseCashbox && (
                                    <button
                                        type="submit"
                                        disabled={!openCashbox?.payments_count || closeBoxForm.processing}
                                        className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs disabled:opacity-50 whitespace-nowrap transition-colors duration-150"
                                    >
                                        {closeBoxForm.processing ? <RefreshCw size={14} className="animate-spin" /> : <Lock size={14} />}
                                        إقفال الصندوق وإصدار كشف اليومية
                                    </button>
                                )}
                            </div>
                        </form>

                        {/* Open Vouchers Preview Table */}
                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <h3 className="text-xs font-bold text-slate-800 dark:text-white">
                                        معاينة السندات المفتوحة المشمولة في الإقفال (حتى {closeBoxForm.data.batch_date})
                                    </h3>
                                    <span className="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60 text-[10px] font-bold tabular-nums">
                                        {openPayments.length}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setShowOpenPreview((v) => !v)}
                                    className="text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white"
                                >
                                    {showOpenPreview ? 'إخفاء القائمة' : 'عرض القائمة'}
                                </button>
                            </div>
                            {showOpenPreview && (
                                <div className="overflow-x-auto max-h-80 overflow-y-auto">
                                    <table className="w-full text-xs text-right">
                                        <thead className="bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700/80 text-slate-600 dark:text-slate-300 sticky top-0">
                                            <tr>
                                                <th className="px-4 py-2.5">رقم السند</th>
                                                <th className="px-4 py-2.5">الطالب</th>
                                                <th className="px-4 py-2.5">النوع</th>
                                                <th className="px-4 py-2.5">الطريقة</th>
                                                <th className="px-4 py-2.5">التاريخ</th>
                                                <th className="px-4 py-2.5">المحصّل</th>
                                                <th className="px-4 py-2.5">المبلغ</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {openPayments.length === 0 ? (
                                                <tr>
                                                    <td colSpan={7} className="text-center py-8 text-slate-400">
                                                        لا توجد سندات مرحّلة مفتوحة حتى هذا التاريخ
                                                    </td>
                                                </tr>
                                            ) : (
                                                openPayments.map((op) => {
                                                    const meta = getMethodMeta(op.payment_method);
                                                    const isRefund = op.direction === 'refund';
                                                    return (
                                                        <tr key={op.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                            <td className="px-4 py-2 font-mono font-bold text-slate-900 dark:text-white">{op.receipt_number}</td>
                                                            <td className="px-4 py-2 text-slate-700 dark:text-slate-200">{op.student?.user?.name || '—'}</td>
                                                            <td className="px-4 py-2"><DirectionBadge direction={op.direction} /></td>
                                                            <td className="px-4 py-2">{meta.label}</td>
                                                            <td className="px-4 py-2 font-mono text-slate-500 tabular-nums">{String(op.payment_date || '').slice(0, 10)}</td>
                                                            <td className="px-4 py-2 text-slate-500">{op.received_by?.name || '—'}</td>
                                                            <td className={`px-4 py-2 font-bold tabular-nums ${isRefund ? 'text-rose-600' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                                                {isRefund ? '-' : ''}{fmt(op.amount, symbol)}
                                                            </td>
                                                        </tr>
                                                    );
                                                })
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        {/* Previous Closing Batches */}
                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between">
                                <h3 className="text-xs font-bold text-slate-800 dark:text-white">سجل دفعات الإقفال السابقة</h3>
                                <span className="px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-200 tabular-nums">{postingBatches.length}</span>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3">رقم الدفعة</th>
                                            <th className="px-4 py-3">التاريخ</th>
                                            <th className="px-4 py-3">السندات</th>
                                            <th className="px-4 py-3">نقدي</th>
                                            <th className="px-4 py-3">تحويل</th>
                                            <th className="px-4 py-3">بطاقة</th>
                                            <th className="px-4 py-3">أخرى</th>
                                            <th className="px-4 py-3">استردادات</th>
                                            <th className="px-4 py-3">الصافي</th>
                                            <th className="px-4 py-3">بواسطة</th>
                                            <th className="px-4 py-3 text-center">الكشف</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {postingBatches.length === 0 ? (
                                            <tr><td colSpan={11} className="text-center py-10 text-slate-400 text-sm">لا توجد دفعات إقفال سابقة</td></tr>
                                        ) : (
                                            postingBatches.map((b) => (
                                                <tr key={b.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3 font-bold font-mono text-slate-900 dark:text-white whitespace-nowrap">{b.batch_number}</td>
                                                    <td className="px-4 py-3 font-mono text-xs text-slate-500 whitespace-nowrap">{String(b.batch_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-3 font-bold tabular-nums">{b.payments_count}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums whitespace-nowrap">{fmt(b.total_cash, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums whitespace-nowrap">{fmt(b.total_bank_transfer, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums whitespace-nowrap">{fmt(b.total_pos_card, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums whitespace-nowrap text-amber-700 dark:text-amber-400">{fmt(b.total_other, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums whitespace-nowrap text-rose-600">{fmt(b.total_refunds, symbol)}</td>
                                                    <td className="px-4 py-3 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">{fmt(b.net_total, symbol)}</td>
                                                    <td className="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">{b.posted_by?.name || '—'}</td>
                                                    <td className="px-4 py-3 text-center">
                                                        <a href={route('finance.payments.batches.pdf', b.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60 text-xs font-bold">
                                                            <Printer size={12} /> PDF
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

                {/* ==================== TAB 3: TRANSFER VOUCHERS ==================== */}
                {tab === 'transfers' && canTransfers && (
                    <TransfersTab
                        transfers={transfers}
                        students={students}
                        studentInvoices={studentInvoices}
                        branchId={filters.branch_id}
                        symbol={symbol}
                        can={can}
                        filters={filters}
                        onFilterChange={applyFilters}
                        ui={{ fmt, inputCls, labelCls, cardCls, FieldError, ModalShell, SearchableSelect, ReviewBadge }}
                    />
                )}

                {/* ==================== TAB 4: VOUCHER REVIEW INSPECT ==================== */}
                {tab === 'review_inspect' && canReviewVouchers && (
                    <VoucherReviewInspectTab
                        reviewInspect={reviewInspect}
                        branchId={filters.branch_id}
                        symbol={symbol}
                        filters={filters}
                        onFilterChange={applyFilters}
                        ui={{ fmt, inputCls, labelCls, cardCls, FieldError, ModalShell, ReviewBadge }}
                    />
                )}

                {/* ==================== TAB 5: VOUCHER REVIEW RELEASE ==================== */}
                {tab === 'review_release' && canReleaseReviews && (
                    <VoucherReviewReleaseTab
                        reviewLocked={reviewLocked}
                        reviewLogs={reviewLogs}
                        branchId={filters.branch_id}
                        symbol={symbol}
                        filters={filters}
                        onFilterChange={applyFilters}
                        ui={{ fmt, inputCls, labelCls, cardCls, FieldError, ModalShell }}
                    />
                )}

                {/* ==================== TAB 6: VOUCHER DIAGNOSTICS ==================== */}
                {tab === 'diagnostics' && canDiagnostics && (
                    <VoucherDiagnosticsTab
                        diagnostics={diagnostics}
                        branchId={filters.branch_id}
                        symbol={symbol}
                        can={can}
                        filters={filters}
                        onFilterChange={applyFilters}
                        ui={{ fmt, inputCls, labelCls, cardCls }}
                    />
                )}
            </div>

            {/* ==================== MODALS ==================== */}
            {showPay && (
                <ModalShell title="تسجيل سند قبض جديد" tone="emerald" icon={Receipt} onClose={() => setShowPay(false)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            payForm.post(route('finance.payments.store'), {
                                onSuccess: () => {
                                    setShowPay(false);
                                    payForm.reset('student_id', 'amount', 'reference_no', 'bank_name', 'notes');
                                },
                            });
                        }}
                        className="space-y-3.5"
                    >
                        <div>
                            <label className={labelCls}>الطالب</label>
                            <SearchableSelect
                                options={students}
                                value={payForm.data.student_id}
                                onChange={(val) => payForm.setData('student_id', val)}
                                placeholder="ابحث عن الطالب بالاسم أو الرقم..."
                                symbol={symbol}
                                required
                            />
                            <FieldError message={payForm.errors.student_id} />
                            {selectedPayStudent && (
                                <div className="mt-1.5 flex items-center justify-between px-2.5 py-1.5 rounded bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-[11px]">
                                    <span className="text-slate-600 dark:text-slate-300">
                                        الرصيد المتبقي: <strong className={`tabular-nums ${Number(selectedPayStudent.remaining_balance) > 0 ? 'text-rose-600' : 'text-emerald-600'}`}>{fmt(selectedPayStudent.remaining_balance, symbol)}</strong>
                                    </span>
                                    {Number(selectedPayStudent.remaining_balance) > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => payForm.setData('amount', String(selectedPayStudent.remaining_balance))}
                                            className="font-bold text-emerald-700 dark:text-emerald-400 hover:underline"
                                        >
                                            تعبئة المتبقي
                                        </button>
                                    )}
                                </div>
                            )}
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>المبلغ</label>
                                <input required type="number" step="0.01" min="0.01" placeholder="0.00" value={payForm.data.amount} onChange={(e) => payForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                                <FieldError message={payForm.errors.amount} />
                            </div>
                            <div>
                                <label className={labelCls}>التاريخ</label>
                                <FinanceDateInput type="date" value={payForm.data.payment_date} onChange={(e) => payForm.setData('payment_date', e.target.value)} className={inputCls} />
                                <FieldError message={payForm.errors.payment_date} />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع</label>
                                <FinanceSelect value={payForm.data.payment_method} onChange={(e) => payForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                                <FieldError message={payForm.errors.payment_method} />
                            </div>
                            <div>
                                <label className={labelCls}>رقم المرجع (اختياري)</label>
                                <input placeholder="مرجع العملية" value={payForm.data.reference_no} onChange={(e) => payForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                                <FieldError message={payForm.errors.reference_no} />
                            </div>
                        </div>
                        {needsBankField(payForm.data.payment_method) && (
                            <BankNameSelect
                                bankAccounts={setting?.bank_accounts}
                                value={payForm.data.bank_name}
                                onChange={(val) => payForm.setData('bank_name', val)}
                                error={payForm.errors.bank_name}
                            />
                        )}
                        <div>
                            <label className={labelCls}>ملاحظات (اختياري)</label>
                            <textarea rows={2} placeholder="ملاحظات إضافية..." value={payForm.data.notes} onChange={(e) => payForm.setData('notes', e.target.value)} className={inputCls} />
                            <FieldError message={payForm.errors.notes} />
                        </div>
                        <label className="flex items-center gap-2 p-2.5 rounded-md bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200 dark:border-amber-800/50 text-xs font-bold text-amber-800 dark:text-amber-300 cursor-pointer">
                            <input type="checkbox" className="rounded text-amber-600" checked={payForm.data.save_as_draft} onChange={(e) => payForm.setData('save_as_draft', e.target.checked)} />
                            حفظ كمسودة للمراجعة والترحيل لاحقاً
                        </label>
                        <button type="submit" disabled={payForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50 transition-colors duration-150">
                            {payForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            حفظ السند
                        </button>
                    </form>
                </ModalShell>
            )}

            {editDraftTarget && (
                <ModalShell title="تعديل مسودة السند" subtitle={editDraftTarget.receipt_number} tone="indigo" icon={Pencil} onClose={() => setEditDraftTarget(null)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            editDraftForm.put(route('finance.payments.draft.update', editDraftTarget.id), {
                                onSuccess: () => setEditDraftTarget(null),
                            });
                        }}
                        className="space-y-3.5"
                    >
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>المبلغ</label>
                                <input required type="number" step="0.01" min="0.01" value={editDraftForm.data.amount} onChange={(e) => editDraftForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                                <FieldError message={editDraftForm.errors.amount} />
                            </div>
                            <div>
                                <label className={labelCls}>التاريخ</label>
                                <FinanceDateInput required type="date" value={editDraftForm.data.payment_date} onChange={(e) => editDraftForm.setData('payment_date', e.target.value)} className={inputCls} />
                                <FieldError message={editDraftForm.errors.payment_date} />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع</label>
                                <FinanceSelect value={editDraftForm.data.payment_method} onChange={(e) => editDraftForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                                <FieldError message={editDraftForm.errors.payment_method} />
                            </div>
                            <div>
                                <label className={labelCls}>رقم المرجع</label>
                                <input placeholder="المرجع" value={editDraftForm.data.reference_no} onChange={(e) => editDraftForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                                <FieldError message={editDraftForm.errors.reference_no} />
                            </div>
                        </div>
                        {needsBankField(editDraftForm.data.payment_method) && (
                            <BankNameSelect
                                bankAccounts={setting?.bank_accounts}
                                value={editDraftForm.data.bank_name}
                                onChange={(val) => editDraftForm.setData('bank_name', val)}
                                error={editDraftForm.errors.bank_name}
                            />
                        )}
                        <div>
                            <label className={labelCls}>ملاحظات</label>
                            <textarea rows={2} value={editDraftForm.data.notes} onChange={(e) => editDraftForm.setData('notes', e.target.value)} className={inputCls} />
                            <FieldError message={editDraftForm.errors.notes} />
                        </div>
                        <button type="submit" disabled={editDraftForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm disabled:opacity-50 transition-colors duration-150">
                            {editDraftForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            حفظ التعديل
                        </button>
                    </form>
                </ModalShell>
            )}

            {showBulk && (
                <ModalShell title="دفع مجمّع لولي الأمر" subtitle="توزيع تلقائي بالأقدمية (FIFO)" tone="indigo" icon={Users} onClose={() => setShowBulk(false)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            bulkForm.post(route('finance.payments.parent-bulk'), {
                                onSuccess: () => {
                                    setShowBulk(false);
                                    bulkForm.reset('parent_user_id', 'amount', 'reference_no', 'bank_name', 'notes');
                                },
                            });
                        }}
                        className="space-y-3.5"
                    >
                        <div>
                            <label className={labelCls}>ولي الأمر</label>
                            <SearchableSelect
                                options={parents}
                                value={bulkForm.data.parent_user_id}
                                onChange={(val) => bulkForm.setData('parent_user_id', val)}
                                placeholder="ابحث عن ولي الأمر بالاسم أو الجوال..."
                                symbol={symbol}
                                required
                            />
                            <FieldError message={bulkForm.errors.parent_user_id} />
                            {selectedBulkParent && (
                                <div className="mt-1.5 flex items-center justify-between px-2.5 py-1.5 rounded bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-[11px]">
                                    <span className="text-slate-600 dark:text-slate-300">
                                        {selectedBulkParent.children_count || 0} أبناء • المتبقي: <strong className={`tabular-nums ${Number(selectedBulkParent.remaining_balance) > 0 ? 'text-rose-600' : 'text-emerald-600'}`}>{fmt(selectedBulkParent.remaining_balance, symbol)}</strong>
                                    </span>
                                    {Number(selectedBulkParent.remaining_balance) > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => bulkForm.setData('amount', String(selectedBulkParent.remaining_balance))}
                                            className="font-bold text-indigo-700 dark:text-indigo-400 hover:underline"
                                        >
                                            تعبئة الإجمالي
                                        </button>
                                    )}
                                </div>
                            )}
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>إجمالي المبلغ</label>
                                <input required type="number" step="0.01" min="0.01" placeholder="0.00" value={bulkForm.data.amount} onChange={(e) => bulkForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                                <FieldError message={bulkForm.errors.amount} />
                            </div>
                            <div>
                                <label className={labelCls}>التاريخ</label>
                                <FinanceDateInput type="date" value={bulkForm.data.payment_date} onChange={(e) => bulkForm.setData('payment_date', e.target.value)} className={inputCls} />
                                <FieldError message={bulkForm.errors.payment_date} />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع</label>
                                <FinanceSelect value={bulkForm.data.payment_method} onChange={(e) => bulkForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                                <FieldError message={bulkForm.errors.payment_method} />
                            </div>
                            <div>
                                <label className={labelCls}>رقم المرجع (اختياري)</label>
                                <input placeholder="مرجع العملية" value={bulkForm.data.reference_no} onChange={(e) => bulkForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                                <FieldError message={bulkForm.errors.reference_no} />
                            </div>
                        </div>
                        {needsBankField(bulkForm.data.payment_method) && (
                            <BankNameSelect
                                bankAccounts={setting?.bank_accounts}
                                value={bulkForm.data.bank_name}
                                onChange={(val) => bulkForm.setData('bank_name', val)}
                                error={bulkForm.errors.bank_name}
                            />
                        )}
                        <div>
                            <label className={labelCls}>ملاحظات (اختياري)</label>
                            <textarea rows={2} placeholder="ملاحظات إضافية..." value={bulkForm.data.notes} onChange={(e) => bulkForm.setData('notes', e.target.value)} className={inputCls} />
                            <FieldError message={bulkForm.errors.notes} />
                        </div>
                        <button type="submit" disabled={bulkForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm disabled:opacity-50 transition-colors duration-150">
                            {bulkForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            تنفيذ التوزيع
                        </button>
                    </form>
                </ModalShell>
            )}

            {showRefund && (
                <ModalShell title="إصدار سند استرداد / إشعار دائن" tone="rose" icon={RotateCcw} onClose={() => setShowRefund(false)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            refundForm.post(route('finance.payments.refund'), {
                                onSuccess: () => {
                                    setShowRefund(false);
                                    refundForm.reset('student_id', 'amount', 'reference_no', 'bank_name', 'notes');
                                },
                            });
                        }}
                        className="space-y-3.5"
                    >
                        <div>
                            <label className={labelCls}>الطالب</label>
                            <SearchableSelect
                                options={students}
                                value={refundForm.data.student_id}
                                onChange={(val) => refundForm.setData('student_id', val)}
                                placeholder="ابحث عن الطالب..."
                                symbol={symbol}
                                required
                            />
                            <FieldError message={refundForm.errors.student_id} />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>نوع السند</label>
                                <FinanceSelect value={refundForm.data.direction} onChange={(e) => refundForm.setData('direction', e.target.value)} className={inputCls}>
                                    <option value="refund">سند استرداد</option>
                                    <option value="credit_note">إشعار دائن</option>
                                </FinanceSelect>
                                <FieldError message={refundForm.errors.direction} />
                            </div>
                            <div>
                                <label className={labelCls}>المبلغ</label>
                                <input required type="number" step="0.01" min="0.01" placeholder="0.00" value={refundForm.data.amount} onChange={(e) => refundForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                                <FieldError message={refundForm.errors.amount} />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع / التسوية</label>
                                <FinanceSelect value={refundForm.data.payment_method} onChange={(e) => refundForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                                <FieldError message={refundForm.errors.payment_method} />
                            </div>
                            <div>
                                <label className={labelCls}>التاريخ</label>
                                <FinanceDateInput type="date" value={refundForm.data.payment_date} onChange={(e) => refundForm.setData('payment_date', e.target.value)} className={inputCls} />
                                <FieldError message={refundForm.errors.payment_date} />
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-3">
                            <div>
                                <label className={labelCls}>رقم المرجع (اختياري)</label>
                                <input placeholder="مرجع العملية" value={refundForm.data.reference_no} onChange={(e) => refundForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                                <FieldError message={refundForm.errors.reference_no} />
                            </div>
                            {needsBankField(refundForm.data.payment_method) && (
                                <BankNameSelect
                                    bankAccounts={setting?.bank_accounts}
                                    value={refundForm.data.bank_name}
                                    onChange={(val) => refundForm.setData('bank_name', val)}
                                    error={refundForm.errors.bank_name}
                                />
                            )}
                        </div>
                        <div>
                            <label className={labelCls}>السبب (إلزامي)</label>
                            <textarea required rows={3} placeholder="اكتب سبب الاسترداد أو الإشعار الدائن..." value={refundForm.data.notes} onChange={(e) => refundForm.setData('notes', e.target.value)} className={inputCls} />
                            <FieldError message={refundForm.errors.notes} />
                        </div>
                        <button type="submit" disabled={refundForm.processing} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50 transition-colors duration-150">
                            {refundForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            إصدار السند
                        </button>
                    </form>
                </ModalShell>
            )}

            {voidTarget && (
                <ModalShell title="إلغاء السند (قيد عكسي)" subtitle={voidTarget.receipt_number} tone="rose" icon={Ban} onClose={() => setVoidTarget(null)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            voidForm.post(route('finance.payments.void', voidTarget.id), {
                                onSuccess: () => {
                                    setVoidTarget(null);
                                    voidForm.reset();
                                },
                            });
                        }}
                        className="space-y-3.5"
                    >
                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs flex justify-between">
                            <span>الطالب: <strong>{voidTarget.student?.user?.name || '—'}</strong></span>
                            <span className="font-bold text-rose-600 tabular-nums">{fmt(voidTarget.amount, symbol)}</span>
                        </div>
                        <div>
                            <label className={labelCls}>سبب الإلغاء الإلزامي</label>
                            <div className="flex flex-wrap gap-1.5 mb-2">
                                {VOID_REASONS.map((r) => (
                                    <button key={r} type="button" onClick={() => voidForm.setData('void_reason', r)} className="px-2 py-1 rounded text-[11px] font-semibold bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700 transition-colors duration-150">{r}</button>
                                ))}
                            </div>
                            <textarea required rows={3} placeholder="اكتب سبب الإلغاء لتوثيقه في السجل..." value={voidForm.data.void_reason} onChange={(e) => voidForm.setData('void_reason', e.target.value)} className={inputCls} />
                            <FieldError message={voidForm.errors.void_reason} />
                        </div>
                        <button type="submit" disabled={voidForm.processing || !voidForm.data.void_reason.trim()} className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50 transition-colors duration-150">
                            {voidForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            تأكيد الإلغاء العكسي
                        </button>
                    </form>
                </ModalShell>
            )}

            {viewVoucher && (
                <ModalShell
                    title="تفاصيل السند المالي"
                    subtitle={viewVoucher.receipt_number}
                    tone="indigo"
                    size="lg"
                    icon={FileText}
                    onClose={() => setViewVoucher(null)}
                >
                    <div className="space-y-4 text-xs">
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                            <div>
                                <p className="text-slate-500">الحالة</p>
                                <div className="mt-1"><StatusBadge status={viewVoucher.status} /></div>
                            </div>
                            <div>
                                <p className="text-slate-500">النوع</p>
                                <div className="mt-1"><DirectionBadge direction={viewVoucher.direction} /></div>
                            </div>
                            <div>
                                <p className="text-slate-500">المبلغ</p>
                                <p className={`mt-1 text-sm font-bold tabular-nums ${viewVoucher.direction === 'refund' ? 'text-rose-600' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                    {viewVoucher.direction === 'refund' ? '-' : ''}{fmt(viewVoucher.amount, symbol)}
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-500">التاريخ</p>
                                <p className="mt-1 font-mono font-bold text-slate-800 dark:text-slate-100">{String(viewVoucher.payment_date || '').slice(0, 10) || '—'}</p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-700/80 space-y-1.5">
                                <p className="text-[11px] font-bold text-slate-500">بيانات الطالب والدفع</p>
                                <div className="flex justify-between gap-2">
                                    <span className="text-slate-500">الطالب:</span>
                                    {canViewStudent && viewVoucher.student_id ? (
                                        <Link href={route('finance.students.show', viewVoucher.student_id)} className="font-bold text-emerald-700 dark:text-emerald-400 hover:underline">
                                            {viewVoucher.student?.user?.name || '—'}
                                        </Link>
                                    ) : (
                                        <span className="font-bold text-slate-900 dark:text-white">{viewVoucher.student?.user?.name || '—'}</span>
                                    )}
                                </div>
                                <div className="flex justify-between gap-2">
                                    <span className="text-slate-500">طريقة الدفع:</span>
                                    <span className="font-bold">{getMethodMeta(viewVoucher.payment_method).label}</span>
                                </div>
                                {viewVoucher.bank_name && (
                                    <div className="flex justify-between gap-2">
                                        <span className="text-slate-500">البنك:</span>
                                        <span className="font-bold">{viewVoucher.bank_name}</span>
                                    </div>
                                )}
                                {viewVoucher.reference_no && (
                                    <div className="flex justify-between gap-2">
                                        <span className="text-slate-500">رقم المرجع:</span>
                                        <span className="font-mono font-bold">{viewVoucher.reference_no}</span>
                                    </div>
                                )}
                            </div>

                            <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-700/80 space-y-1.5">
                                <p className="text-[11px] font-bold text-slate-500">بيانات التحصيل والترحيل</p>
                                <div className="flex justify-between gap-2">
                                    <span className="text-slate-500">المحصّل:</span>
                                    <span className="font-bold">{viewVoucher.received_by?.name || '—'}</span>
                                </div>
                                <div className="flex justify-between gap-2">
                                    <span className="text-slate-500">المرحّل:</span>
                                    <span className="font-bold">{viewVoucher.posted_by?.name || '—'}</span>
                                </div>
                                <div className="flex justify-between gap-2">
                                    <span className="text-slate-500">تاريخ الترحيل:</span>
                                    <span className="font-mono">{viewVoucher.posted_at ? String(viewVoucher.posted_at).slice(0, 16).replace('T', ' ') : '—'}</span>
                                </div>
                                <div className="flex justify-between gap-2">
                                    <span className="text-slate-500">دفعة الإقفال:</span>
                                    <span className="font-mono font-bold">{viewVoucher.posting_batch?.batch_number || 'غير مقفل'}</span>
                                </div>
                            </div>
                        </div>

                        {viewVoucher.status === 'voided' && (
                            <div className="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-rose-800 dark:text-rose-200 space-y-1">
                                <p className="font-bold flex items-center gap-1.5"><Ban size={13} /> تفاصيل الإلغاء</p>
                                <p>السبب: {viewVoucher.void_reason || '—'}</p>
                                <p className="text-[11px] text-rose-700/80 dark:text-rose-300/80">
                                    بواسطة: {viewVoucher.voided_by?.name || '—'} • {viewVoucher.voided_at ? String(viewVoucher.voided_at).slice(0, 16).replace('T', ' ') : '—'}
                                </p>
                            </div>
                        )}

                        {viewVoucher.notes && (
                            <div className="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/80">
                                <p className="text-[11px] font-bold text-slate-500 mb-1">الملاحظات</p>
                                <p className="text-slate-700 dark:text-slate-200 whitespace-pre-line">{viewVoucher.notes}</p>
                            </div>
                        )}

                        <div className="border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                            <div className="px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-700 dark:text-slate-200">
                                توزيع السند على الفواتير والأقساط ({viewVoucher.allocations?.length || 0})
                            </div>
                            <table className="w-full text-right text-xs">
                                <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-100 dark:border-slate-800 text-slate-500">
                                    <tr>
                                        <th className="px-3 py-2">رقم الفاتورة</th>
                                        <th className="px-3 py-2">القسط</th>
                                        <th className="px-3 py-2">المبلغ الموزّع</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {!viewVoucher.allocations?.length ? (
                                        <tr><td colSpan={3} className="text-center py-4 text-slate-400">لا توجد توزيعات مسجلة لهذا السند</td></tr>
                                    ) : (
                                        viewVoucher.allocations.map((a) => (
                                            <tr key={a.id}>
                                                <td className="px-3 py-2 font-mono font-bold text-slate-800 dark:text-slate-100">{a.invoice?.invoice_number || '—'}</td>
                                                <td className="px-3 py-2 text-slate-600 dark:text-slate-300">{a.installment?.title || (a.installment?.installment_number ? `القسط ${a.installment.installment_number}` : 'على الفاتورة')}</td>
                                                <td className="px-3 py-2 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{fmt(a.allocated_amount, symbol)}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </ModalShell>
            )}

            {confirmAction && (
                <ModalShell
                    title={confirmAction.title}
                    tone={confirmAction.tone || 'amber'}
                    icon={confirmAction.icon || AlertTriangle}
                    onClose={() => !confirmBusy && setConfirmAction(null)}
                >
                    <div className="space-y-4">
                        <p className="text-sm text-slate-700 dark:text-slate-200 leading-relaxed">{confirmAction.description}</p>
                        <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                            <button
                                type="button"
                                disabled={confirmBusy}
                                onClick={() => setConfirmAction(null)}
                                className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 disabled:opacity-50"
                            >
                                إلغاء
                            </button>
                            <button
                                type="button"
                                disabled={confirmBusy}
                                onClick={confirmAction.onConfirm}
                                className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-md text-xs font-bold text-white disabled:opacity-50 transition-colors duration-150 ${
                                    confirmAction.tone === 'rose'
                                        ? 'bg-rose-600 hover:bg-rose-700'
                                        : confirmAction.tone === 'indigo'
                                            ? 'bg-indigo-600 hover:bg-indigo-700'
                                            : confirmAction.tone === 'emerald'
                                                ? 'bg-emerald-600 hover:bg-emerald-700'
                                                : 'bg-amber-600 hover:bg-amber-700'
                                }`}
                            >
                                {confirmBusy && <RefreshCw size={13} className="animate-spin" />}
                                {confirmAction.confirmLabel}
                            </button>
                        </div>
                    </div>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
