import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    ExternalLink,
    Eye,
    FileCheck2,
    FileSpreadsheet,
    Landmark,
    Percent,
    Phone,
    Receipt,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    User,
    X,
    XCircle,
} from 'lucide-react';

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

const StatusBadge = ({ status }) => {
    const map = {
        pending: {
            label: 'بانتظار المراجعة',
            cls: 'bg-amber-50 text-amber-700 border-amber-200/80 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
            Icon: Clock,
        },
        approved: {
            label: 'معتمد',
            cls: 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
            Icon: CheckCircle2,
        },
        rejected: {
            label: 'مرفوض',
            cls: 'bg-rose-50 text-rose-700 border-rose-200/80 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60',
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
        <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold border whitespace-nowrap ${cfg.cls}`}>
            <Icon size={12} className="shrink-0" />
            {cfg.label}
        </span>
    );
};

const InitialAvatar = ({ name, tone = 'emerald' }) => {
    const tones = {
        emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
        indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300',
        amber: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    };
    const ch = (name || '؟').trim().charAt(0);
    return (
        <span className={`inline-flex items-center justify-center w-8 h-8 rounded-full text-xs font-extrabold shrink-0 ${tones[tone] || tones.emerald}`}>
            {ch}
        </span>
    );
};

export default function FinanceApprovalsIndex({
    transfers = [],
    discounts = [],
    setting,
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';

    const [tab, setTab] = useState('transfers');
    const [statusFilter, setStatusFilter] = useState('all'); // all | pending | approved | rejected
    const [searchQuery, setSearchQuery] = useState('');
    const [dismissedFlash, setDismissedFlash] = useState(false);

    const [previewTransfer, setPreviewTransfer] = useState(null);
    const [busyKey, setBusyKey] = useState(null);

    // Reject modal: { type: 'transfer' | 'discount', item }
    const [rejectTarget, setRejectTarget] = useState(null);
    const [rejectReason, setRejectReason] = useState('');
    const [submittingReject, setSubmittingReject] = useState(false);

    const isPdfFile = (path) => String(path || '').toLowerCase().endsWith('.pdf');

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                if (rejectTarget) {
                    setRejectTarget(null);
                } else {
                    setPreviewTransfer(null);
                }
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [rejectTarget]);

    // Summary metrics
    const stats = useMemo(() => {
        const pendingTransfers = transfers.filter((t) => t.status === 'pending');
        const pendingDiscounts = discounts.filter((d) => d.status === 'pending');
        const approvedCount =
            transfers.filter((t) => t.status === 'approved').length +
            discounts.filter((d) => d.status === 'approved').length;
        const rejectedCount =
            transfers.filter((t) => t.status === 'rejected').length +
            discounts.filter((d) => d.status === 'rejected').length;

        return {
            pendingTransfersCount: pendingTransfers.length,
            pendingTransfersAmount: pendingTransfers.reduce((s, t) => s + Number(t.amount || 0), 0),
            pendingDiscountsCount: pendingDiscounts.length,
            pendingDiscountsAmount: pendingDiscounts.reduce((s, d) => s + Number(d.calculated_amount || 0), 0),
            approvedCount,
            rejectedCount,
        };
    }, [transfers, discounts]);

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
                d.discount_rule?.name,
                d.requested_by?.name,
            ].some((val) => String(val || '').toLowerCase().includes(q));
        });
    }, [discounts, statusFilter, searchQuery]);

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

    const handleBranchChange = (branchId) => {
        router.get(route('finance.approvals.index'), { branch_id: branchId }, { preserveState: true });
    };

    const handleApproveTransfer = (id) => {
        setBusyKey(`transfer-${id}`);
        router.post(
            route('finance.approvals.transfers.approve', id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyKey(null),
                onSuccess: () => setPreviewTransfer(null),
            }
        );
    };

    const handleApproveDiscount = (id) => {
        setBusyKey(`discount-${id}`);
        router.post(
            route('finance.approvals.discounts.approve', id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyKey(null),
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
                            aria-label="إغلاق التنبيه"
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
                            aria-label="إغلاق التنبيه"
                        >
                            <X size={16} />
                        </button>
                    </div>
                )}

                {/* Hero Header Card */}
                <div className="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm">
                    <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-l from-emerald-500 via-teal-500 to-indigo-600" />
                    <div className="p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400">
                                <Link
                                    href={route('finance.payments.index')}
                                    className="inline-flex items-center gap-1 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors"
                                >
                                    <ArrowRight size={13} />
                                    المالية وسندات القبض
                                </Link>
                                <span className="text-slate-300 dark:text-slate-700">/</span>
                                <span className="text-emerald-600 dark:text-emerald-400">مركز المراجعة والاعتمادات</span>
                            </div>

                            <div className="flex items-start sm:items-center gap-3.5">
                                <div className="p-3 rounded-2xl bg-gradient-to-br from-emerald-50 to-teal-100/70 dark:from-emerald-900/30 dark:to-teal-900/20 text-emerald-600 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/50 shadow-sm shrink-0">
                                    <FileCheck2 size={24} />
                                </div>
                                <div>
                                    <h1 className="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                        مركز مراجعة التحويلات والخصومات
                                    </h1>
                                    <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                        معاينة واعتماد إيصالات التحويل البنكي المرفوعة من أولياء الأمور ومراجعة طلبات الخصم والمنح قبل ترحيلها.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {canSwitchBranches && branches.length > 1 && (
                            <div className="relative shrink-0">
                                <Building2 size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <select
                                    value={filters.branch_id || ''}
                                    onChange={(e) => handleBranchChange(e.target.value)}
                                    className="pr-9 pl-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-semibold focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    {branches.map((b) => (
                                        <option key={b.id} value={b.id}>{b.name}</option>
                                    ))}
                                </select>
                            </div>
                        )}
                    </div>
                </div>

                {/* Interactive KPI Summary Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
                    <button
                        type="button"
                        onClick={() => { setTab('transfers'); setStatusFilter('pending'); }}
                        className={`group text-right bg-white dark:bg-slate-900 p-4 rounded-2xl border transition-all duration-200 hover:shadow-md ${
                            tab === 'transfers' && statusFilter === 'pending'
                                ? 'border-amber-400 ring-2 ring-amber-400/25 shadow-sm'
                                : 'border-slate-200/70 dark:border-slate-800 hover:border-amber-300 dark:hover:border-amber-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-bold text-slate-500 dark:text-slate-400">تحويلات معلّقة</div>
                                <div className="text-3xl font-extrabold text-amber-600 dark:text-amber-400 mt-1.5 tabular-nums">
                                    {stats.pendingTransfersCount}
                                </div>
                                <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                                    {fmt(stats.pendingTransfersAmount, symbol)}
                                </div>
                            </div>
                            <div className="p-3 rounded-xl bg-amber-50 dark:bg-amber-900/25 text-amber-600 dark:text-amber-400 group-hover:scale-105 transition-transform">
                                <Landmark size={20} />
                            </div>
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => { setTab('discounts'); setStatusFilter('pending'); }}
                        className={`group text-right bg-white dark:bg-slate-900 p-4 rounded-2xl border transition-all duration-200 hover:shadow-md ${
                            tab === 'discounts' && statusFilter === 'pending'
                                ? 'border-indigo-400 ring-2 ring-indigo-400/25 shadow-sm'
                                : 'border-slate-200/70 dark:border-slate-800 hover:border-indigo-300 dark:hover:border-indigo-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-bold text-slate-500 dark:text-slate-400">خصومات معلّقة</div>
                                <div className="text-3xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1.5 tabular-nums">
                                    {stats.pendingDiscountsCount}
                                </div>
                                <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                                    {fmt(stats.pendingDiscountsAmount, symbol)}
                                </div>
                            </div>
                            <div className="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400 group-hover:scale-105 transition-transform">
                                <Percent size={20} />
                            </div>
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => setStatusFilter(statusFilter === 'approved' ? 'all' : 'approved')}
                        className={`group text-right bg-white dark:bg-slate-900 p-4 rounded-2xl border transition-all duration-200 hover:shadow-md ${
                            statusFilter === 'approved'
                                ? 'border-emerald-400 ring-2 ring-emerald-400/25 shadow-sm'
                                : 'border-slate-200/70 dark:border-slate-800 hover:border-emerald-300 dark:hover:border-emerald-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المعتمد</div>
                                <div className="text-3xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5 tabular-nums">
                                    {stats.approvedCount}
                                </div>
                                <div className="text-[11px] font-semibold text-emerald-700/80 dark:text-emerald-400/80 mt-1">
                                    تحويلات وخصومات معتمدة
                                </div>
                            </div>
                            <div className="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-900/25 text-emerald-600 dark:text-emerald-400 group-hover:scale-105 transition-transform">
                                <ShieldCheck size={20} />
                            </div>
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => setStatusFilter(statusFilter === 'rejected' ? 'all' : 'rejected')}
                        className={`group text-right bg-white dark:bg-slate-900 p-4 rounded-2xl border transition-all duration-200 hover:shadow-md ${
                            statusFilter === 'rejected'
                                ? 'border-rose-400 ring-2 ring-rose-400/25 shadow-sm'
                                : 'border-slate-200/70 dark:border-slate-800 hover:border-rose-300 dark:hover:border-rose-700'
                        }`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المرفوض</div>
                                <div className="text-3xl font-extrabold text-rose-600 dark:text-rose-400 mt-1.5 tabular-nums">
                                    {stats.rejectedCount}
                                </div>
                                <div className="text-[11px] font-semibold text-rose-700/80 dark:text-rose-400/80 mt-1">
                                    طلبات مرفوضة مع أسبابها
                                </div>
                            </div>
                            <div className="p-3 rounded-xl bg-rose-50 dark:bg-rose-900/25 text-rose-600 dark:text-rose-400 group-hover:scale-105 transition-transform">
                                <XCircle size={20} />
                            </div>
                        </div>
                    </button>
                </div>

                {/* Segmented Tabs */}
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div className="inline-flex p-1 rounded-2xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/60 w-fit">
                        <button
                            type="button"
                            onClick={() => setTab('transfers')}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
                                tab === 'transfers'
                                    ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Landmark size={16} />
                            <span>التحويلات البنكية</span>
                            <span className={`px-2 py-0.5 rounded-full text-[11px] tabular-nums ${
                                stats.pendingTransfersCount > 0
                                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
                                    : 'bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-300'
                            }`}>
                                {stats.pendingTransfersCount} معلق
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setTab('discounts')}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
                                tab === 'discounts'
                                    ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 shadow-sm'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Percent size={16} />
                            <span>طلبات الخصومات</span>
                            <span className={`px-2 py-0.5 rounded-full text-[11px] tabular-nums ${
                                stats.pendingDiscountsCount > 0
                                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
                                    : 'bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-300'
                            }`}>
                                {stats.pendingDiscountsCount} معلق
                            </span>
                        </button>
                    </div>

                    {/* Search & Status Pills */}
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="inline-flex items-center gap-1 p-1 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800">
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
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                                        statusFilter === key
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white shadow-sm'
                                            : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
                                    }`}
                                >
                                    <span>{label}</span>
                                    <span className={`text-[10px] tabular-nums ${statusFilter === key ? 'text-slate-300' : 'text-slate-400'}`}>
                                        {count}
                                    </span>
                                </button>
                            ))}
                        </div>

                        <div className="relative flex-1 sm:flex-none sm:w-64">
                            <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                            <input
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder={tab === 'transfers' ? 'بحث بالطالب، البنك، المرجع...' : 'بحث بالطالب، الفاتورة، الخصم...'}
                                className="w-full pr-8 pl-7 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => setSearchQuery('')}
                                    className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                >
                                    <X size={13} />
                                </button>
                            )}
                        </div>

                        {hasLocalFilters && (
                            <button
                                type="button"
                                onClick={resetLocalFilters}
                                className="inline-flex items-center gap-1 px-2.5 py-2 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/30 transition-colors"
                            >
                                <RotateCcw size={13} />
                                مسح
                            </button>
                        )}
                    </div>
                </div>

                {/* TAB 1: BANK TRANSFERS */}
                {tab === 'transfers' && (
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">ولي الأمر</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">البنك والمرجع</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">المبلغ</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">تاريخ التحويل</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">الحالة</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap text-center">الإيصال والإجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                    {filteredTransfers.length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="text-center py-16 px-4">
                                                <div className="flex flex-col items-center justify-center gap-3">
                                                    <div className="p-4 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                        <Landmark size={32} />
                                                    </div>
                                                    <div>
                                                        <p className="text-sm font-extrabold text-slate-700 dark:text-slate-200">
                                                            {hasLocalFilters ? 'لا توجد تحويلات مطابقة للبحث' : 'لا توجد إيصالات تحويل بنكي'}
                                                        </p>
                                                        <p className="text-xs text-slate-400 mt-1">
                                                            {hasLocalFilters
                                                                ? 'جرّب تغيير حالة التصفية أو مسح عبارة البحث.'
                                                                : 'ستظهر هنا إيصالات التحويل البنكي التي يرفعها أولياء الأمور.'}
                                                        </p>
                                                    </div>
                                                    {hasLocalFilters && (
                                                        <button
                                                            type="button"
                                                            onClick={resetLocalFilters}
                                                            className="mt-1 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold transition-colors"
                                                        >
                                                            <RotateCcw size={13} />
                                                            عرض كل التحويلات
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredTransfers.map((t) => {
                                            const isBusy = busyKey === `transfer-${t.id}`;
                                            const rowBorder =
                                                t.status === 'pending'
                                                    ? 'border-r-4 border-r-amber-400 bg-amber-50/15 dark:bg-amber-950/10'
                                                    : 'border-r-4 border-r-transparent';

                                            return (
                                                <tr key={t.id} className={`${rowBorder} hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors`}>
                                                    <td className="px-4 py-3.5">
                                                        <div className="flex items-center gap-2.5">
                                                            <InitialAvatar name={t.student?.user?.name} tone="emerald" />
                                                            <div className="min-w-0">
                                                                <div className="font-bold text-slate-900 dark:text-white truncate max-w-[180px]">
                                                                    {t.student?.user?.name || '—'}
                                                                </div>
                                                                {t.invoice?.invoice_number && (
                                                                    <div className="text-[10px] font-mono text-slate-400 mt-0.5 flex items-center gap-1">
                                                                        <Receipt size={10} />
                                                                        {t.invoice.invoice_number}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-3.5">
                                                        <div className="font-semibold text-slate-700 dark:text-slate-200 text-xs">
                                                            {t.parent_user?.name || '—'}
                                                        </div>
                                                        {t.parent_user?.phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 mt-0.5 inline-flex items-center gap-1" dir="ltr">
                                                                <Phone size={10} />
                                                                {t.parent_user.phone}
                                                            </div>
                                                        )}
                                                    </td>

                                                    <td className="px-4 py-3.5">
                                                        <div className="font-bold text-slate-800 dark:text-slate-100 text-xs">
                                                            {t.bank_name || '—'}
                                                        </div>
                                                        <div className="text-[11px] font-mono text-slate-400 mt-0.5">
                                                            مرجع: {t.reference_no || '—'}
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <div className="font-extrabold text-emerald-600 dark:text-emerald-400 tabular-nums">
                                                            {fmt(t.amount, symbol)}
                                                        </div>
                                                        {t.invoice?.remaining_balance != null && (
                                                            <div className="text-[10px] text-slate-400 tabular-nums mt-0.5">
                                                                المتبقي: {fmt(t.invoice.remaining_balance, symbol)}
                                                            </div>
                                                        )}
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <span className="inline-flex items-center gap-1.5 font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums">
                                                            <Calendar size={13} className="text-slate-400" />
                                                            {String(t.transfer_date || '').slice(0, 10) || '—'}
                                                        </span>
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <StatusBadge status={t.status} />
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <div className="flex items-center justify-center gap-1.5">
                                                            {t.receipt_image_path && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setPreviewTransfer(t)}
                                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                                                                >
                                                                    <Eye size={13} />
                                                                    معاينة
                                                                </button>
                                                            )}

                                                            {t.status === 'pending' ? (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        disabled={isBusy}
                                                                        onClick={() => handleApproveTransfer(t.id)}
                                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm disabled:opacity-50 transition-colors"
                                                                    >
                                                                        {isBusy ? <RefreshCw size={13} className="animate-spin" /> : <CheckCircle2 size={13} />}
                                                                        اعتماد
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        disabled={isBusy}
                                                                        onClick={() => openRejectModal('transfer', t)}
                                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 dark:hover:text-white text-xs font-bold disabled:opacity-50 transition-colors"
                                                                    >
                                                                        <XCircle size={13} />
                                                                        رفض
                                                                    </button>
                                                                </>
                                                            ) : (
                                                                <div className="text-[11px] text-slate-400 text-right max-w-[160px] truncate" title={t.review_notes || t.payment?.receipt_number || ''}>
                                                                    {t.payment?.receipt_number ? (
                                                                        <span className="font-mono font-bold text-emerald-600 dark:text-emerald-400">
                                                                            سند: {t.payment.receipt_number}
                                                                        </span>
                                                                    ) : (
                                                                        <span>{t.review_notes || '—'}</span>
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
                {tab === 'discounts' && (
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/70 dark:border-slate-800 shadow-sm overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">الفاتورة</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">تفاصيل الخصم</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">المبلغ المحسوب</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">مقدّم الطلب</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap">الحالة</th>
                                        <th className="px-4 py-3.5 whitespace-nowrap text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                    {filteredDiscounts.length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="text-center py-16 px-4">
                                                <div className="flex flex-col items-center justify-center gap-3">
                                                    <div className="p-4 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                        <Percent size={32} />
                                                    </div>
                                                    <div>
                                                        <p className="text-sm font-extrabold text-slate-700 dark:text-slate-200">
                                                            {hasLocalFilters ? 'لا توجد طلبات خصم مطابقة للبحث' : 'لا توجد طلبات خصم أو منح'}
                                                        </p>
                                                        <p className="text-xs text-slate-400 mt-1">
                                                            {hasLocalFilters
                                                                ? 'جرّب تغيير حالة التصفية أو مسح عبارة البحث.'
                                                                : 'ستظهر هنا طلبات الخصومات والمنح المرفوعة للاعتماد.'}
                                                        </p>
                                                    </div>
                                                    {hasLocalFilters && (
                                                        <button
                                                            type="button"
                                                            onClick={resetLocalFilters}
                                                            className="mt-1 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-xs font-bold transition-colors"
                                                        >
                                                            <RotateCcw size={13} />
                                                            عرض كل الخصومات
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredDiscounts.map((d) => {
                                            const isBusy = busyKey === `discount-${d.id}`;
                                            const rowBorder =
                                                d.status === 'pending'
                                                    ? 'border-r-4 border-r-indigo-400 bg-indigo-50/15 dark:bg-indigo-950/10'
                                                    : 'border-r-4 border-r-transparent';

                                            return (
                                                <tr key={d.id} className={`${rowBorder} hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors`}>
                                                    <td className="px-4 py-3.5">
                                                        <div className="flex items-center gap-2.5">
                                                            <InitialAvatar name={d.student?.user?.name} tone="indigo" />
                                                            <div className="min-w-0">
                                                                <div className="font-bold text-slate-900 dark:text-white truncate max-w-[180px]">
                                                                    {d.student?.user?.name || '—'}
                                                                </div>
                                                                {d.student?.user?.username && (
                                                                    <div className="text-[10px] font-mono text-slate-400">
                                                                        {d.student.user.username}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1 font-mono text-xs font-bold text-slate-700 dark:text-slate-200">
                                                            <FileSpreadsheet size={13} className="text-slate-400" />
                                                            {d.invoice?.invoice_number || '—'}
                                                        </div>
                                                        {d.invoice?.net_total != null && (
                                                            <div className="text-[10px] text-slate-400 tabular-nums mt-0.5">
                                                                صافي: {fmt(d.invoice.net_total, symbol)}
                                                            </div>
                                                        )}
                                                    </td>

                                                    <td className="px-4 py-3.5">
                                                        <div className="font-bold text-slate-800 dark:text-slate-100 text-xs">
                                                            {d.title || d.discount_rule?.name || '—'}
                                                        </div>
                                                        <div className="mt-0.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold tabular-nums">
                                                            {d.type === 'percentage' ? `${d.value}% نسبة` : `${fmt(d.value, symbol)} ثابت`}
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <div className="font-extrabold text-indigo-600 dark:text-indigo-400 tabular-nums">
                                                            {fmt(d.calculated_amount, symbol)}
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300">
                                                            <User size={13} className="text-slate-400 shrink-0" />
                                                            <span>{d.requested_by?.name || '—'}</span>
                                                        </div>
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <StatusBadge status={d.status} />
                                                    </td>

                                                    <td className="px-4 py-3.5 whitespace-nowrap">
                                                        <div className="flex items-center justify-center gap-1.5">
                                                            {d.status === 'pending' ? (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        disabled={isBusy}
                                                                        onClick={() => handleApproveDiscount(d.id)}
                                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm disabled:opacity-50 transition-colors"
                                                                    >
                                                                        {isBusy ? <RefreshCw size={13} className="animate-spin" /> : <CheckCircle2 size={13} />}
                                                                        اعتماد
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        disabled={isBusy}
                                                                        onClick={() => openRejectModal('discount', d)}
                                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 dark:hover:text-white text-xs font-bold disabled:opacity-50 transition-colors"
                                                                    >
                                                                        <XCircle size={13} />
                                                                        رفض
                                                                    </button>
                                                                </>
                                                            ) : (
                                                                <span
                                                                    className="text-[11px] text-slate-400 max-w-[160px] truncate"
                                                                    title={d.rejection_reason || d.approved_by?.name || ''}
                                                                >
                                                                    {d.approved_by?.name || d.rejection_reason || '—'}
                                                                </span>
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
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm"
                    onClick={() => setPreviewTransfer(null)}
                >
                    <div
                        className="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-4xl max-h-[92vh] overflow-hidden flex flex-col shadow-2xl border border-slate-200/60 dark:border-slate-800"
                        onClick={(e) => e.stopPropagation()}
                    >
                        {/* Modal Header */}
                        <div className="px-6 py-4 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200/70 dark:border-slate-800 flex items-start justify-between gap-4">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="font-extrabold text-slate-900 dark:text-white text-base">
                                        معاينة إيصال التحويل — {previewTransfer.student?.user?.name || '—'}
                                    </h3>
                                    <StatusBadge status={previewTransfer.status} />
                                </div>
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                                    <span>البنك: <strong className="text-slate-700 dark:text-slate-200">{previewTransfer.bank_name || '—'}</strong></span>
                                    <span>المرجع: <strong className="font-mono text-slate-700 dark:text-slate-200">{previewTransfer.reference_no || '—'}</strong></span>
                                    <span>المبلغ: <strong className="text-emerald-600 dark:text-emerald-400 tabular-nums">{fmt(previewTransfer.amount, symbol)}</strong></span>
                                    <span>التاريخ: <strong className="font-mono text-slate-700 dark:text-slate-200">{String(previewTransfer.transfer_date || '').slice(0, 10) || '—'}</strong></span>
                                </div>
                            </div>
                            <div className="flex items-center gap-1.5 shrink-0">
                                <a
                                    href={`/storage/${previewTransfer.receipt_image_path}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors"
                                    title="فتح في تبويب جديد"
                                >
                                    <ExternalLink size={14} />
                                    <span className="hidden sm:inline">فتح منفصل</span>
                                </a>
                                <button
                                    type="button"
                                    onClick={() => setPreviewTransfer(null)}
                                    className="p-2 rounded-xl hover:bg-slate-200/70 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-300 transition-colors"
                                >
                                    <X size={18} />
                                </button>
                            </div>
                        </div>

                        {/* Preview Canvas */}
                        <div className="flex-1 overflow-auto bg-slate-100 dark:bg-slate-950 p-4 sm:p-6 flex items-center justify-center min-h-[340px]">
                            {isPdfFile(previewTransfer.receipt_image_path) ? (
                                <iframe
                                    src={`/storage/${previewTransfer.receipt_image_path}`}
                                    title="Receipt PDF"
                                    className="w-full h-[62vh] rounded-2xl bg-white shadow-inner border border-slate-200"
                                />
                            ) : (
                                <img
                                    src={`/storage/${previewTransfer.receipt_image_path}`}
                                    alt="إيصال التحويل البنكي"
                                    className="max-h-[65vh] max-w-full rounded-2xl shadow-lg object-contain bg-white"
                                />
                            )}
                        </div>

                        {/* Modal Footer */}
                        {previewTransfer.status === 'pending' && (
                            <div className="px-6 py-4 border-t border-slate-200/70 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-slate-900">
                                <div className="text-xs text-slate-500 dark:text-slate-400">
                                    {previewTransfer.notes || 'تحقق من مطابقة المبلغ وتاريخ التحويل ورقم المرجع قبل الاعتماد.'}
                                </div>
                                <div className="flex items-center gap-2 shrink-0">
                                    <button
                                        type="button"
                                        disabled={busyKey === `transfer-${previewTransfer.id}`}
                                        onClick={() => openRejectModal('transfer', previewTransfer)}
                                        className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:hover:bg-rose-600 dark:text-rose-300 dark:hover:text-white text-xs font-bold transition-colors disabled:opacity-50"
                                    >
                                        <XCircle size={15} />
                                        رفض الإيصال
                                    </button>
                                    <button
                                        type="button"
                                        disabled={busyKey === `transfer-${previewTransfer.id}`}
                                        onClick={() => handleApproveTransfer(previewTransfer.id)}
                                        className="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-colors disabled:opacity-50"
                                    >
                                        {busyKey === `transfer-${previewTransfer.id}` ? (
                                            <RefreshCw size={15} className="animate-spin" />
                                        ) : (
                                            <CheckCircle2 size={15} />
                                        )}
                                        اعتماد وإصدار السند
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* Reject Reason Modal (replaces window.prompt) */}
            {rejectTarget && (
                <div
                    className="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm"
                    onClick={() => setRejectTarget(null)}
                >
                    <form
                        onSubmit={submitReject}
                        onClick={(e) => e.stopPropagation()}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md shadow-2xl border border-slate-200/70 dark:border-slate-800 overflow-hidden"
                    >
                        <div className="px-6 py-4 bg-rose-50/70 dark:bg-rose-950/30 border-b border-rose-200/70 dark:border-rose-800/50 flex items-center justify-between">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-xl bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-300">
                                    <XCircle size={18} />
                                </div>
                                <div>
                                    <h3 className="font-extrabold text-slate-900 dark:text-white text-sm">
                                        {rejectTarget.type === 'transfer' ? 'رفض إيصال التحويل البنكي' : 'رفض طلب الخصم'}
                                    </h3>
                                    <p className="text-[11px] text-rose-700 dark:text-rose-300 font-semibold">
                                        الطالب: {rejectTarget.item.student?.user?.name || '—'}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setRejectTarget(null)}
                                className="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-rose-100/70 dark:hover:bg-slate-800 transition-colors"
                            >
                                <X size={17} />
                            </button>
                        </div>

                        <div className="p-6 space-y-4">
                            <div>
                                <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-200 mb-2">
                                    سبب الرفض <span className="text-rose-500">*</span>
                                </label>
                                <div className="flex flex-wrap gap-1.5 mb-2.5">
                                    {(rejectTarget.type === 'transfer' ? TRANSFER_REJECT_REASONS : DISCOUNT_REJECT_REASONS).map((r) => (
                                        <button
                                            key={r}
                                            type="button"
                                            onClick={() => setRejectReason(r)}
                                            className="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-700 dark:bg-slate-800 dark:hover:bg-rose-900/30 dark:text-slate-300 dark:hover:text-rose-300 transition-colors"
                                        >
                                            {r}
                                        </button>
                                    ))}
                                </div>
                                <textarea
                                    required
                                    rows={3}
                                    value={rejectReason}
                                    onChange={(e) => setRejectReason(e.target.value)}
                                    placeholder="اكتب سبب الرفض بوضوح ليظهر في سجل المراجعة..."
                                    className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                />
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2 px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200/70 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setRejectTarget(null)}
                                className="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={submittingReject || !rejectReason.trim()}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {submittingReject && <RefreshCw size={14} className="animate-spin" />}
                                {submittingReject ? 'جارٍ الرفض...' : 'تأكيد الرفض'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
