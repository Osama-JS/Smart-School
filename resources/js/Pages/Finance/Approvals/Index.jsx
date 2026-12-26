import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    AlertTriangle,
    ArrowRight,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    Download,
    ExternalLink,
    Eye,
    FileCheck2,
    FileSpreadsheet,
    Landmark,
    Percent,
    Phone,
    Printer,
    Receipt,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    User,
    X,
    XCircle,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const TRANSFER_REJECT_REASONS = [
    'صورة الإيصال غير واضحة أو مقصوصة',
    'المبلغ المحوّل لا يطابق قيمة السند',
    'رقم المرجع غير موجود في كشف البنك',
    'إيصال مكرر سبق اعتماده',
];

const DISCOUNT_REJECT_REASONS = [
    'لا يستوفي شروط لائحة الخصومات والمنح',
    'المستندات المؤيدة غير مكتملة',
    'تم الوصول للحد الأقصى للخصم المسموح',
    'يتطلب موافقة الإدارة العليا أولاً',
];

const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';
const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-colors duration-150';
const labelCls = 'block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1';

const StatusBadge = ({ status }) => {
    const map = {
        pending: {
            label: 'بانتظار المراجعة',
            cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
            Icon: Clock,
        },
        approved: {
            label: 'معتمد',
            cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
            Icon: CheckCircle2,
        },
        rejected: {
            label: 'مرفوض',
            cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60',
            Icon: XCircle,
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

const InitialAvatar = ({ name, tone = 'emerald' }) => {
    const tones = {
        emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
        indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300',
    };
    const ch = (name || '؟').trim().charAt(0);
    return (
        <span className={`inline-flex items-center justify-center w-8 h-8 rounded-full text-xs font-bold shrink-0 ${tones[tone] || tones.emerald}`}>
            {ch}
        </span>
    );
};

export default function FinanceApprovalsIndex({
    transfers = [],
    discounts = [],
    stats = {},
    can = {},
    setting,
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const today = new Date().toISOString().slice(0, 10);

    const canReviewTransfers = Boolean(can.review_transfers);
    const canManageDiscounts = Boolean(can.manage_discounts);
    const canViewStudent = Boolean(can.view_student);

    const defaultTab = canReviewTransfers ? 'transfers' : 'discounts';
    const [tab, setTab] = useState(filters.tab || defaultTab);
    const [statusFilter, setStatusFilter] = useState('all');
    const [searchQuery, setSearchQuery] = useState('');
    const [dismissedFlash, setDismissedFlash] = useState(false);

    const [selectedIds, setSelectedIds] = useState([]);
    const [previewTransfer, setPreviewTransfer] = useState(null);
    const [approveTarget, setApproveTarget] = useState(null); // { type: 'transfer'|'discount', item }
    const [approveNotes, setApproveNotes] = useState('');
    const [postingDate, setPostingDate] = useState(today);
    const [submittingApprove, setSubmittingApprove] = useState(false);

    const [rejectTarget, setRejectTarget] = useState(null); // { type: 'transfer'|'discount', item }
    const [rejectReason, setRejectReason] = useState('');
    const [submittingReject, setSubmittingReject] = useState(false);

    const isPdfFile = (path) => String(path || '').toLowerCase().endsWith('.pdf');

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        if (filters.tab) {
            setTab(filters.tab);
        }
    }, [filters.tab]);

    useEffect(() => {
        setSelectedIds([]);
    }, [tab, filters.branch_id]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                if (rejectTarget) setRejectTarget(null);
                else if (approveTarget) setApproveTarget(null);
                else setPreviewTransfer(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [rejectTarget, approveTarget]);

    const totalApproved = (Number(stats.approved_transfers_count || 0) + Number(stats.approved_discounts_count || 0));
    const totalRejected = (Number(stats.rejected_transfers_count || 0) + Number(stats.rejected_discounts_count || 0));

    const filteredTransfers = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return transfers.filter((t) => {
            if (statusFilter !== 'all' && t.status !== statusFilter) return false;
            if (!q) return true;
            return [
                t.student?.user?.name,
                t.student?.user?.username,
                t.parent_user?.name,
                t.parent_user?.phone,
                t.bank_name,
                t.reference_no,
                t.invoice?.invoice_number,
                t.payment?.receipt_number,
            ].some((val) => String(val || '').toLowerCase().includes(q));
        });
    }, [transfers, statusFilter, searchQuery]);

    const filteredDiscounts = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return discounts.filter((d) => {
            if (statusFilter !== 'all' && d.status !== statusFilter) return false;
            if (!q) return true;
            return [
                d.student?.user?.name,
                d.student?.user?.username,
                d.invoice?.invoice_number,
                d.title,
                d.reason,
                d.discount_rule?.name,
                d.requested_by?.name,
            ].some((val) => String(val || '').toLowerCase().includes(q));
        });
    }, [discounts, statusFilter, searchQuery]);

    const currentRows = tab === 'transfers' ? filteredTransfers : filteredDiscounts;
    const pendingIdsOnView = useMemo(
        () => currentRows.filter((r) => r.status === 'pending').map((r) => r.id),
        [currentRows]
    );
    const allPendingSelected = pendingIdsOnView.length > 0 && pendingIdsOnView.every((id) => selectedIds.includes(id));

    const currentItems = tab === 'transfers' ? transfers : discounts;
    const currentCounts = useMemo(
        () => ({
            all: currentItems.length,
            pending: currentItems.filter((x) => x.status === 'pending').length,
            approved: currentItems.filter((x) => x.status === 'approved').length,
            rejected: currentItems.filter((x) => x.status === 'rejected').length,
        }),
        [currentItems]
    );

    const applyServerFilter = (overrides = {}) => {
        const next = { ...filters, tab, ...overrides };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined) delete next[k];
        });
        router.get(route('finance.approvals.index'), next, { preserveState: true, preserveScroll: true });
    };

    const switchTab = (nextTab) => {
        setTab(nextTab);
        setSelectedIds([]);
        applyServerFilter({ tab: nextTab });
    };

    const toggleId = (id) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const openApproveModal = (type, item) => {
        setApproveTarget({ type, item });
        setApproveNotes('');
        setPostingDate(type === 'transfer' ? String(item.transfer_date || today).slice(0, 10) : today);
    };

    const submitApprove = (e) => {
        e.preventDefault();
        if (!approveTarget) return;
        setSubmittingApprove(true);

        const { type, item } = approveTarget;
        const url =
            type === 'transfer'
                ? route('finance.approvals.transfers.approve', item.id)
                : route('finance.approvals.discounts.approve', item.id);
        const payload =
            type === 'transfer'
                ? { review_notes: approveNotes.trim() || null, posting_date: postingDate || null }
                : {};

        router.post(url, payload, {
            preserveScroll: true,
            onFinish: () => setSubmittingApprove(false),
            onSuccess: () => {
                setApproveTarget(null);
                setApproveNotes('');
                if (type === 'transfer') setPreviewTransfer(null);
            },
        });
    };

    const handleBulkApprove = () => {
        if (!selectedIds.length) return;
        const routeName =
            tab === 'transfers'
                ? 'finance.approvals.transfers.bulk-approve'
                : 'finance.approvals.discounts.bulk-approve';

        router.post(
            route(routeName),
            { branch_id: filters.branch_id, ids: selectedIds },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedIds([]),
            }
        );
    };

    const openRejectModal = (type, item) => {
        setRejectTarget({ type, item });
        setRejectReason('');
    };

    const submitReject = (e) => {
        e.preventDefault();
        if (!rejectTarget || !rejectReason.trim()) return;
        setSubmittingReject(true);

        const { type, item } = rejectTarget;
        const url =
            type === 'transfer'
                ? route('finance.approvals.transfers.reject', item.id)
                : route('finance.approvals.discounts.reject', item.id);
        const payload =
            type === 'transfer'
                ? { review_notes: rejectReason.trim() }
                : { rejection_reason: rejectReason.trim() };

        router.post(url, payload, {
            preserveScroll: true,
            onFinish: () => setSubmittingReject(false),
            onSuccess: () => {
                setRejectTarget(null);
                setRejectReason('');
                if (type === 'transfer') setPreviewTransfer(null);
            },
        });
    };

    const resetLocalFilters = () => {
        setStatusFilter('all');
        setSearchQuery('');
    };

    const hasLocalFilters = statusFilter !== 'all' || searchQuery.trim() !== '';

    return (
        <AdminLayout activeMenu="مراجعة التحويلات والخصومات">
            <Head title="مراجعة التحويلات والخصومات" />

            <div className="space-y-4">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <CheckCircle2 size={16} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors" aria-label="إغلاق التنبيه">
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
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors" aria-label="إغلاق التنبيه">
                            <X size={15} />
                        </button>
                    </div>
                )}

                {/* Header Card */}
                <div className="erp-page-header flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400">
                            <Link href={route('finance.payments.index')} className="inline-flex items-center gap-1 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors">
                                <ArrowRight size={13} />
                                المالية وسندات القبض
                            </Link>
                            <span className="text-slate-300 dark:text-slate-700">/</span>
                            <span className="text-emerald-700 dark:text-emerald-400">مركز المراجعة والاعتمادات</span>
                        </div>
                        <div className="flex items-center gap-3">
                            <div className="p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60 shrink-0">
                                <FileCheck2 size={22} />
                            </div>
                            <div>
                                <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                                    مركز مراجعة التحويلات والخصومات
                                </h1>
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    معاينة واعتماد إيصالات التحويل البنكي مع كشف المراجع المكررة ومراجعة طلبات الخصم والمنح.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        {canSwitchBranches && branches.length > 1 && (
                            <div className="relative">
                                <Building2 size={14} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <FinanceSelect
                                    value={filters.branch_id || ''}
                                    onChange={(e) => applyServerFilter({ branch_id: e.target.value })}
                                    className="pr-8 pl-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold text-slate-800 dark:text-slate-100"
                                >
                                    {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                </FinanceSelect>
                            </div>
                        )}
                        <a
                            href={route('finance.approvals.export.csv', {
                                branch_id: filters.branch_id,
                                type: tab,
                                from_date: filters.from_date || undefined,
                                to_date: filters.to_date || undefined,
                            })}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 text-xs font-bold transition-colors duration-150"
                        >
                            <Download size={14} />
                            تصدير CSV
                        </a>
                    </div>
                </div>

                {/* KPI Summary Cards (DB-computed) */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    {canReviewTransfers && (
                        <button
                            type="button"
                            onClick={() => { switchTab('transfers'); setStatusFilter('pending'); }}
                            className={`text-right ${cardCls} p-4 transition-colors duration-150 ${
                                tab === 'transfers' && statusFilter === 'pending'
                                    ? 'border-amber-400 ring-1 ring-amber-400/40'
                                    : 'hover:border-amber-300 dark:hover:border-amber-700'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <div className="text-xs font-bold text-slate-500 dark:text-slate-400">تحويلات معلّقة</div>
                                    <div className="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{stats.pending_transfers_count || 0}</div>
                                    <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{fmt(stats.pending_transfers_amount, symbol)}</div>
                                </div>
                                <div className="p-2 rounded-md bg-amber-50 dark:bg-amber-900/25 text-amber-600 dark:text-amber-400 border border-amber-200/70 dark:border-amber-800/50">
                                    <Landmark size={18} />
                                </div>
                            </div>
                        </button>
                    )}

                    {canManageDiscounts && (
                        <button
                            type="button"
                            onClick={() => { switchTab('discounts'); setStatusFilter('pending'); }}
                            className={`text-right ${cardCls} p-4 transition-colors duration-150 ${
                                tab === 'discounts' && statusFilter === 'pending'
                                    ? 'border-indigo-400 ring-1 ring-indigo-400/40'
                                    : 'hover:border-indigo-300 dark:hover:border-indigo-700'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <div className="text-xs font-bold text-slate-500 dark:text-slate-400">خصومات معلّقة</div>
                                    <div className="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{stats.pending_discounts_count || 0}</div>
                                    <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{fmt(stats.pending_discounts_amount, symbol)}</div>
                                </div>
                                <div className="p-2 rounded-md bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-800/50">
                                    <Percent size={18} />
                                </div>
                            </div>
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={() => setStatusFilter(statusFilter === 'approved' ? 'all' : 'approved')}
                        className={`text-right ${cardCls} p-4 transition-colors duration-150 ${
                            statusFilter === 'approved'
                                ? 'border-emerald-400 ring-1 ring-emerald-400/40'
                                : 'hover:border-emerald-300 dark:hover:border-emerald-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المعتمد</div>
                                <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{totalApproved}</div>
                                <div className="text-[11px] text-slate-500 mt-0.5">حسب قاعدة البيانات</div>
                            </div>
                            <div className="p-2 rounded-md bg-emerald-50 dark:bg-emerald-900/25 text-emerald-700 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-800/50">
                                <ShieldCheck size={18} />
                            </div>
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => setStatusFilter(statusFilter === 'rejected' ? 'all' : 'rejected')}
                        className={`text-right ${cardCls} p-4 transition-colors duration-150 ${
                            statusFilter === 'rejected'
                                ? 'border-rose-400 ring-1 ring-rose-400/40'
                                : 'hover:border-rose-300 dark:hover:border-rose-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المرفوض</div>
                                <div className="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{totalRejected}</div>
                                <div className="text-[11px] text-slate-500 mt-0.5">طلبات مرفوضة مع أسبابها</div>
                            </div>
                            <div className="p-2 rounded-md bg-rose-50 dark:bg-rose-900/25 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-800/50">
                                <XCircle size={18} />
                            </div>
                        </div>
                    </button>
                </div>

                {/* Tabs + Bulk Bar */}
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div className="inline-flex p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 w-fit gap-1">
                        {canReviewTransfers && (
                            <button
                                type="button"
                                onClick={() => switchTab('transfers')}
                                className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                    tab === 'transfers'
                                        ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                }`}
                            >
                                <Landmark size={14} />
                                <span>التحويلات البنكية</span>
                                <span className={`px-1.5 py-0.5 rounded text-[10px] tabular-nums ${stats.pending_transfers_count > 0 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300'}`}>
                                    {stats.pending_transfers_count || 0}
                                </span>
                            </button>
                        )}
                        {canManageDiscounts && (
                            <button
                                type="button"
                                onClick={() => switchTab('discounts')}
                                className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                    tab === 'discounts'
                                        ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                        : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                }`}
                            >
                                <Percent size={14} />
                                <span>طلبات الخصومات</span>
                                <span className={`px-1.5 py-0.5 rounded text-[10px] tabular-nums ${stats.pending_discounts_count > 0 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300'}`}>
                                    {stats.pending_discounts_count || 0}
                                </span>
                            </button>
                        )}
                    </div>

                    {selectedIds.length > 0 && (
                        <div className="flex items-center gap-2.5 px-3 py-1.5 rounded-md bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/60">
                            <span className="text-xs font-bold text-emerald-900 dark:text-emerald-200 tabular-nums">
                                تم تحديد {selectedIds.length} طلب معلّق
                            </span>
                            <button type="button" onClick={() => setSelectedIds([])} className="text-xs font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">
                                إلغاء
                            </button>
                            <button
                                type="button"
                                onClick={handleBulkApprove}
                                className="inline-flex items-center gap-1 px-3 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors duration-150"
                            >
                                <CheckCircle2 size={13} /> اعتماد المحدد
                            </button>
                        </div>
                    )}
                </div>

                {/* Filter Bar */}
                <div className={`${cardCls} p-3.5 flex flex-wrap items-end gap-2.5`}>
                    <div className="inline-flex items-center gap-1 p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80">
                        {[
                            ['all', 'الكل', currentCounts.all],
                            ['pending', 'معلّق', currentCounts.pending],
                            ['approved', 'معتمد', currentCounts.approved],
                            ['rejected', 'مرفوض', currentCounts.rejected],
                        ].map(([key, label, count]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setStatusFilter(key)}
                                className={`inline-flex items-center gap-1 px-2.5 py-1 rounded text-xs font-bold transition-colors duration-150 ${
                                    statusFilter === key
                                        ? 'bg-slate-900 dark:bg-slate-700 text-white'
                                        : 'text-slate-600 dark:text-slate-400 hover:bg-white dark:hover:bg-slate-900'
                                }`}
                            >
                                <span>{label}</span>
                                <span className={`text-[10px] tabular-nums ${statusFilter === key ? 'text-slate-300' : 'text-slate-400'}`}>{count}</span>
                            </button>
                        ))}
                    </div>

                    <div className="relative flex-1 min-w-[200px]">
                        <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                        <input
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder={tab === 'transfers' ? 'بحث بالطالب، البنك، المرجع...' : 'بحث بالطالب، الفاتورة، الخصم، السبب...'}
                            className={`${inputCls} pr-8 pl-7 text-xs`}
                        />
                        {searchQuery && (
                            <button type="button" onClick={() => setSearchQuery('')} className="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                <X size={13} />
                            </button>
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        <FinanceDateInput
                            type="date"
                            value={filters.from_date || ''}
                            onChange={(e) => applyServerFilter({ from_date: e.target.value })}
                            className={`${inputCls} text-xs w-36`}
                            title="من تاريخ"
                        />
                        <FinanceDateInput
                            type="date"
                            value={filters.to_date || ''}
                            onChange={(e) => applyServerFilter({ to_date: e.target.value })}
                            className={`${inputCls} text-xs w-36`}
                            title="إلى تاريخ"
                        />
                    </div>

                    {hasLocalFilters && (
                        <button type="button" onClick={resetLocalFilters} className="inline-flex items-center gap-1 px-2.5 py-2 rounded-md text-xs font-bold text-rose-600 hover:bg-rose-50 dark:text-rose-400">
                            <RotateCcw size={12} /> مسح
                        </button>
                    )}
                </div>

                {/* TAB 1: BANK TRANSFERS */}
                {tab === 'transfers' && canReviewTransfers && (
                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3 py-3 w-10">
                                            <input
                                                type="checkbox"
                                                className="rounded border-slate-300 text-emerald-600 disabled:opacity-40"
                                                disabled={pendingIdsOnView.length === 0}
                                                checked={allPendingSelected}
                                                onChange={(e) => setSelectedIds(e.target.checked ? pendingIdsOnView : [])}
                                            />
                                        </th>
                                        <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                        <th className="px-4 py-3 whitespace-nowrap">ولي الأمر</th>
                                        <th className="px-4 py-3 whitespace-nowrap">البنك والمرجع</th>
                                        <th className="px-4 py-3 whitespace-nowrap">المبلغ</th>
                                        <th className="px-4 py-3 whitespace-nowrap">تاريخ التحويل</th>
                                        <th className="px-4 py-3 whitespace-nowrap">الحالة</th>
                                        <th className="px-4 py-3 whitespace-nowrap text-center">الإيصال والإجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {filteredTransfers.length === 0 ? (
                                        <tr>
                                            <td colSpan={8} className="text-center py-14 text-slate-400 text-sm">
                                                {hasLocalFilters ? 'لا توجد تحويلات مطابقة للبحث' : 'لا توجد إيصالات تحويل بنكي'}
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredTransfers.map((t) => {
                                            const rowBorder =
                                                t.status === 'pending'
                                                    ? 'border-r-[3px] border-r-amber-400 bg-amber-50/15 dark:bg-amber-950/10'
                                                    : 'border-r-[3px] border-r-transparent';

                                            return (
                                                <tr key={t.id} className={`${rowBorder} hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors duration-150`}>
                                                    <td className="px-3 py-3">
                                                        {t.status === 'pending' && (
                                                            <input
                                                                type="checkbox"
                                                                className="rounded border-slate-300 text-emerald-600"
                                                                checked={selectedIds.includes(t.id)}
                                                                onChange={() => toggleId(t.id)}
                                                            />
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center gap-2.5">
                                                            <InitialAvatar name={t.student?.user?.name} tone="emerald" />
                                                            <div className="min-w-0">
                                                                {canViewStudent && t.student_id ? (
                                                                    <Link href={route('finance.students.show', t.student_id)} className="font-bold text-slate-900 dark:text-white hover:text-emerald-600 hover:underline truncate block max-w-[180px]">
                                                                        {t.student?.user?.name || '—'}
                                                                    </Link>
                                                                ) : (
                                                                    <div className="font-bold text-slate-900 dark:text-white truncate max-w-[180px]">
                                                                        {t.student?.user?.name || '—'}
                                                                    </div>
                                                                )}
                                                                {t.invoice?.invoice_number && (
                                                                    <div className="text-[10px] font-mono text-slate-400 mt-0.5 flex items-center gap-1">
                                                                        <Receipt size={10} /> {t.invoice.invoice_number}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="font-semibold text-slate-700 dark:text-slate-200 text-xs">{t.parent_user?.name || '—'}</div>
                                                        {t.parent_user?.phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 mt-0.5 inline-flex items-center gap-1" dir="ltr">
                                                                <Phone size={10} /> {t.parent_user.phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="font-bold text-slate-800 dark:text-slate-100 text-xs">{t.bank_name || '—'}</div>
                                                        <div className="text-[11px] font-mono text-slate-400 mt-0.5">مرجع: {t.reference_no || '—'}</div>
                                                        {t.is_duplicate_reference && (
                                                            <span
                                                                title={t.duplicate_info}
                                                                className="inline-flex items-center gap-1 mt-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 text-[10px] font-bold"
                                                            >
                                                                <AlertTriangle size={10} /> مرجع مكرر
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{fmt(t.amount, symbol)}</div>
                                                        {t.invoice?.remaining_balance != null && (
                                                            <div className="text-[10px] text-slate-400 tabular-nums mt-0.5">المتبقي: {fmt(t.invoice.remaining_balance, symbol)}</div>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <span className="inline-flex items-center gap-1 font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums">
                                                            <Calendar size={12} className="text-slate-400" />
                                                            {String(t.transfer_date || '').slice(0, 10) || '—'}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <StatusBadge status={t.status} />
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="flex items-center justify-center gap-1">
                                                            {t.receipt_image_path && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setPreviewTransfer(t)}
                                                                    className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold"
                                                                >
                                                                    <Eye size={12} /> معاينة
                                                                </button>
                                                            )}
                                                            {t.status === 'pending' ? (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => openApproveModal('transfer', t)}
                                                                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold"
                                                                    >
                                                                        <CheckCircle2 size={12} /> اعتماد
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => openRejectModal('transfer', t)}
                                                                        className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 text-xs font-bold transition-colors duration-150"
                                                                    >
                                                                        <XCircle size={12} /> رفض
                                                                    </button>
                                                                </>
                                                            ) : (
                                                                <div className="text-[11px] text-slate-500 text-right max-w-[160px] truncate">
                                                                    {t.payment?.receipt_number && t.student_payment_id ? (
                                                                        <a
                                                                            href={route('finance.payments.pdf', t.student_payment_id)}
                                                                            target="_blank"
                                                                            rel="noreferrer"
                                                                            className="inline-flex items-center gap-1 font-mono font-bold text-emerald-700 dark:text-emerald-400 hover:underline"
                                                                        >
                                                                            <Printer size={11} /> {t.payment.receipt_number}
                                                                        </a>
                                                                    ) : (
                                                                        <span title={t.review_notes || ''}>{t.review_notes || '—'}</span>
                                                                    )}
                                                                </div>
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
                    </div>
                )}

                {/* TAB 2: DISCOUNTS */}
                {tab === 'discounts' && canManageDiscounts && (
                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3 py-3 w-10">
                                            <input
                                                type="checkbox"
                                                className="rounded border-slate-300 text-indigo-600 disabled:opacity-40"
                                                disabled={pendingIdsOnView.length === 0}
                                                checked={allPendingSelected}
                                                onChange={(e) => setSelectedIds(e.target.checked ? pendingIdsOnView : [])}
                                            />
                                        </th>
                                        <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                        <th className="px-4 py-3 whitespace-nowrap">الفاتورة</th>
                                        <th className="px-4 py-3 whitespace-nowrap">تفاصيل الخصم والسبب</th>
                                        <th className="px-4 py-3 whitespace-nowrap">المبلغ المحسوب</th>
                                        <th className="px-4 py-3 whitespace-nowrap">مقدّم الطلب</th>
                                        <th className="px-4 py-3 whitespace-nowrap">الحالة</th>
                                        <th className="px-4 py-3 whitespace-nowrap text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {filteredDiscounts.length === 0 ? (
                                        <tr>
                                            <td colSpan={8} className="text-center py-14 text-slate-400 text-sm">
                                                {hasLocalFilters ? 'لا توجد طلبات خصم مطابقة للبحث' : 'لا توجد طلبات خصم أو منح'}
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredDiscounts.map((d) => {
                                            const rowBorder =
                                                d.status === 'pending'
                                                    ? 'border-r-[3px] border-r-indigo-400 bg-indigo-50/15 dark:bg-indigo-950/10'
                                                    : 'border-r-[3px] border-r-transparent';

                                            return (
                                                <tr key={d.id} className={`${rowBorder} hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors duration-150`}>
                                                    <td className="px-3 py-3">
                                                        {d.status === 'pending' && (
                                                            <input
                                                                type="checkbox"
                                                                className="rounded border-slate-300 text-indigo-600"
                                                                checked={selectedIds.includes(d.id)}
                                                                onChange={() => toggleId(d.id)}
                                                            />
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center gap-2.5">
                                                            <InitialAvatar name={d.student?.user?.name} tone="indigo" />
                                                            <div className="min-w-0">
                                                                {canViewStudent && d.student_id ? (
                                                                    <Link href={route('finance.students.show', d.student_id)} className="font-bold text-slate-900 dark:text-white hover:text-emerald-600 hover:underline truncate block max-w-[180px]">
                                                                        {d.student?.user?.name || '—'}
                                                                    </Link>
                                                                ) : (
                                                                    <div className="font-bold text-slate-900 dark:text-white truncate max-w-[180px]">{d.student?.user?.name || '—'}</div>
                                                                )}
                                                                {d.student?.user?.username && <div className="text-[10px] font-mono text-slate-400">{d.student.user.username}</div>}
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1 font-mono text-xs font-bold text-slate-700 dark:text-slate-200">
                                                            <FileSpreadsheet size={12} className="text-slate-400" />
                                                            {d.invoice?.invoice_number || '—'}
                                                        </div>
                                                        {d.invoice?.net_total != null && (
                                                            <div className="text-[10px] text-slate-400 tabular-nums mt-0.5">صافي: {fmt(d.invoice.net_total, symbol)}</div>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="font-bold text-slate-800 dark:text-slate-100 text-xs">{d.title || d.discount_rule?.name || '—'}</div>
                                                        <div className="mt-0.5 inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60 text-[10px] font-bold tabular-nums">
                                                            {d.type === 'percentage' ? `${d.value}% نسبة` : `${fmt(d.value, symbol)} ثابت`}
                                                        </div>
                                                        {d.reason && <p className="text-[11px] text-slate-500 mt-1 max-w-[240px] truncate" title={d.reason}>السبب: {d.reason}</p>}
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap font-bold text-indigo-700 dark:text-indigo-400 tabular-nums">
                                                        {fmt(d.calculated_amount, symbol)}
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                            <User size={12} className="text-slate-400 shrink-0" />
                                                            <span>{d.requested_by?.name || '—'}</span>
                                                        </div>
                                                        <div className="text-[10px] font-mono text-slate-400 mt-0.5">{String(d.created_at || '').slice(0, 10)}</div>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <StatusBadge status={d.status} />
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <div className="flex items-center justify-center gap-1">
                                                            {d.status === 'pending' ? (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => openApproveModal('discount', d)}
                                                                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold"
                                                                    >
                                                                        <CheckCircle2 size={12} /> اعتماد
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => openRejectModal('discount', d)}
                                                                        className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 text-xs font-bold transition-colors duration-150"
                                                                    >
                                                                        <XCircle size={12} /> رفض
                                                                    </button>
                                                                </>
                                                            ) : (
                                                                <div className="text-[10px] text-slate-500 text-right max-w-[160px]" title={d.rejection_reason || ''}>
                                                                    <div className="font-semibold truncate">{d.approved_by?.name || '—'}</div>
                                                                    <div className="font-mono text-slate-400">{String(d.approved_at || '').slice(0, 10)}</div>
                                                                    {d.rejection_reason && <div className="text-rose-600 truncate">{d.rejection_reason}</div>}
                                                                </div>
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
                    </div>
                )}
            </div>

            {/* Receipt Lightbox Preview Modal */}
            {previewTransfer && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-[2px]" onClick={() => setPreviewTransfer(null)}>
                    <div className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-4xl max-h-[92vh] overflow-hidden flex flex-col shadow-lg border border-slate-200 dark:border-slate-700/80" onClick={(e) => e.stopPropagation()}>
                        <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex items-start justify-between gap-4">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        معاينة إيصال التحويل — {previewTransfer.student?.user?.name || '—'}
                                    </h3>
                                    <StatusBadge status={previewTransfer.status} />
                                    {previewTransfer.is_duplicate_reference && (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">
                                            <AlertTriangle size={10} /> {previewTransfer.duplicate_info || 'مرجع مكرر'}
                                        </span>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                                    <span>البنك: <strong className="text-slate-700 dark:text-slate-200">{previewTransfer.bank_name || '—'}</strong></span>
                                    <span>المرجع: <strong className="font-mono text-slate-700 dark:text-slate-200">{previewTransfer.reference_no || '—'}</strong></span>
                                    <span>المبلغ: <strong className="text-emerald-700 dark:text-emerald-400 tabular-nums">{fmt(previewTransfer.amount, symbol)}</strong></span>
                                    <span>التاريخ: <strong className="font-mono text-slate-700 dark:text-slate-200">{String(previewTransfer.transfer_date || '').slice(0, 10) || '—'}</strong></span>
                                </div>
                            </div>
                            <div className="flex items-center gap-1.5 shrink-0">
                                <a href={`/storage/${previewTransfer.receipt_image_path}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold">
                                    <ExternalLink size={13} /> فتح منفصل
                                </a>
                                <button type="button" onClick={() => setPreviewTransfer(null)} className="p-1.5 rounded hover:bg-slate-200/70 dark:hover:bg-slate-700 text-slate-500">
                                    <X size={16} />
                                </button>
                            </div>
                        </div>

                        <div className="flex-1 overflow-auto bg-slate-100 dark:bg-slate-950 p-4 flex items-center justify-center min-h-[340px]">
                            {isPdfFile(previewTransfer.receipt_image_path) ? (
                                <iframe src={`/storage/${previewTransfer.receipt_image_path}`} title="Receipt PDF" className="w-full h-[62vh] rounded-md bg-white border border-slate-200" />
                            ) : (
                                <img src={`/storage/${previewTransfer.receipt_image_path}`} alt="إيصال التحويل البنكي" className="max-h-[65vh] max-w-full rounded-md object-contain bg-white border border-slate-200" />
                            )}
                        </div>

                        {previewTransfer.status === 'pending' && (
                            <div className="px-5 py-3.5 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-slate-900">
                                <div className="text-xs text-slate-500">{previewTransfer.notes || 'تحقق من مطابقة المبلغ وتاريخ التحويل ورقم المرجع قبل الاعتماد.'}</div>
                                <div className="flex items-center gap-2 shrink-0">
                                    <button type="button" onClick={() => openRejectModal('transfer', previewTransfer)} className="inline-flex items-center gap-1 px-3.5 py-2 rounded-md bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-xs font-bold">
                                        <XCircle size={14} /> رفض
                                    </button>
                                    <button type="button" onClick={() => openApproveModal('transfer', previewTransfer)} className="inline-flex items-center gap-1 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                                        <CheckCircle2 size={14} /> اعتماد وإصدار السند
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* Approve Confirmation Modal */}
            {approveTarget && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-[2px]" onClick={() => setApproveTarget(null)}>
                    <form onSubmit={submitApprove} onClick={(e) => e.stopPropagation()} className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                        <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <div className="p-1.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200"><CheckCircle2 size={16} /></div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        {approveTarget.type === 'transfer' ? 'تأكيد اعتماد التحويل البنكي' : 'تأكيد اعتماد طلب الخصم'}
                                    </h3>
                                    <p className="text-[11px] text-slate-500">الطالب: {approveTarget.item.student?.user?.name || '—'}</p>
                                </div>
                            </div>
                            <button type="button" onClick={() => setApproveTarget(null)} className="p-1 rounded text-slate-400 hover:bg-slate-200/70"><X size={16} /></button>
                        </div>

                        <div className="p-5 space-y-3.5 text-xs">
                            {approveTarget.type === 'transfer' ? (
                                <>
                                    {approveTarget.item.is_duplicate_reference && (
                                        <div className="p-2.5 rounded-md bg-rose-50 border border-rose-200 text-rose-800 font-semibold flex items-start gap-2">
                                            <AlertTriangle size={15} className="shrink-0 mt-0.5" />
                                            <span>تحذير تكرار مرجع: {approveTarget.item.duplicate_info}. تأكد قبل الاعتماد!</span>
                                        </div>
                                    )}
                                    <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-1">
                                        <div className="flex justify-between"><span className="text-slate-500">مبلغ التحويل:</span><strong className="text-emerald-700 tabular-nums">{fmt(approveTarget.item.amount, symbol)}</strong></div>
                                        {approveTarget.item.invoice?.remaining_balance != null && (
                                            <div className="flex justify-between"><span className="text-slate-500">المتبقي على الفاتورة:</span><strong className="tabular-nums">{fmt(approveTarget.item.invoice.remaining_balance, symbol)}</strong></div>
                                        )}
                                        <div className="flex justify-between"><span className="text-slate-500">البنك / المرجع:</span><strong>{approveTarget.item.bank_name} ({approveTarget.item.reference_no || 'بدون مرجع'})</strong></div>
                                    </div>
                                    <div>
                                        <div className="flex items-center justify-between mb-1">
                                            <label className="text-[11px] font-bold text-slate-600 dark:text-slate-400">تاريخ ترحيل السند</label>
                                            <button type="button" onClick={() => setPostingDate(today)} className="text-[10px] font-bold text-emerald-700 hover:underline">تاريخ اليوم</button>
                                        </div>
                                        <FinanceDateInput type="date" value={postingDate} onChange={(e) => setPostingDate(e.target.value)} className={inputCls} />
                                    </div>
                                    <div>
                                        <label className={labelCls}>ملاحظات المراجعة (اختياري)</label>
                                        <textarea rows={2} value={approveNotes} onChange={(e) => setApproveNotes(e.target.value)} placeholder="ملاحظات تظهر في السند..." className={inputCls} />
                                    </div>
                                </>
                            ) : (
                                <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-1.5">
                                    <div className="flex justify-between"><span className="text-slate-500">الفاتورة:</span><strong className="font-mono">{approveTarget.item.invoice?.invoice_number || '—'}</strong></div>
                                    <div className="flex justify-between"><span className="text-slate-500">صافي الفاتورة الحالي:</span><strong className="tabular-nums">{fmt(approveTarget.item.invoice?.net_total, symbol)}</strong></div>
                                    <div className="flex justify-between"><span className="text-slate-500">قيمة الخصم المحسوبة:</span><strong className="text-indigo-700 tabular-nums">{fmt(approveTarget.item.calculated_amount, symbol)}</strong></div>
                                    {approveTarget.item.reason && (
                                        <div className="pt-1 border-t border-slate-200 dark:border-slate-700">
                                            <span className="text-slate-500">السبب: </span>
                                            <span className="text-slate-800 dark:text-slate-200">{approveTarget.item.reason}</span>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="flex items-center justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700/80">
                            <button type="button" onClick={() => setApproveTarget(null)} className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold">إلغاء</button>
                            <button type="submit" disabled={submittingApprove} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold disabled:opacity-50">
                                {submittingApprove && <RefreshCw size={13} className="animate-spin" />}
                                تأكيد الاعتماد
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Reject Reason Modal */}
            {rejectTarget && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-[2px]" onClick={() => setRejectTarget(null)}>
                    <form onSubmit={submitReject} onClick={(e) => e.stopPropagation()} className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                        <div className="px-5 py-3.5 bg-rose-50/70 dark:bg-rose-950/30 border-b border-rose-200 dark:border-rose-800/60 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <div className="p-1.5 rounded-md bg-rose-100 text-rose-700"><XCircle size={16} /></div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        {rejectTarget.type === 'transfer' ? 'رفض إيصال التحويل البنكي' : 'رفض طلب الخصم'}
                                    </h3>
                                    <p className="text-[11px] text-rose-700 dark:text-rose-300 font-semibold">الطالب: {rejectTarget.item.student?.user?.name || '—'}</p>
                                </div>
                            </div>
                            <button type="button" onClick={() => setRejectTarget(null)} className="p-1 rounded text-slate-400 hover:bg-rose-100/70"><X size={16} /></button>
                        </div>

                        <div className="p-5 space-y-3">
                            <label className="block text-xs font-bold text-slate-700 dark:text-slate-200">
                                سبب الرفض <span className="text-rose-500">*</span>
                            </label>
                            <div className="flex flex-wrap gap-1.5">
                                {(rejectTarget.type === 'transfer' ? TRANSFER_REJECT_REASONS : DISCOUNT_REJECT_REASONS).map((r) => (
                                    <button key={r} type="button" onClick={() => setRejectReason(r)} className="px-2 py-1 rounded text-[11px] font-semibold bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                        {r}
                                    </button>
                                ))}
                            </div>
                            <textarea required rows={3} value={rejectReason} onChange={(e) => setRejectReason(e.target.value)} placeholder="اكتب سبب الرفض بوضوح ليظهر في سجل المراجعة..." className={inputCls} />
                        </div>

                        <div className="flex items-center justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700/80">
                            <button type="button" onClick={() => setRejectTarget(null)} className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold">إلغاء</button>
                            <button type="submit" disabled={submittingReject || !rejectReason.trim()} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold disabled:opacity-50">
                                {submittingReject && <RefreshCw size={13} className="animate-spin" />}
                                تأكيد الرفض
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
