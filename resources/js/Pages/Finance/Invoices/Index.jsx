import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    AlertTriangle,
    Banknote,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileSpreadsheet,
    FileText,
    Layers,
    Plus,
    Printer,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldAlert,
    Users,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';
const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-colors duration-150';
const labelCls = 'block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1';

const FieldError = ({ message }) =>
    message ? <p className="text-[11px] font-semibold text-rose-600 mt-1">{message}</p> : null;

function ModalShell({ title, subtitle, onClose, children }) {
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-[2px]" onClick={onClose}>
            <div onClick={(e) => e.stopPropagation()} className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md max-h-[92vh] flex flex-col shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex items-center justify-between gap-3">
                    <div>
                        <h3 className="font-bold text-slate-900 dark:text-white text-sm">{title}</h3>
                        {subtitle && <p className="text-[11px] text-slate-500 mt-0.5">{subtitle}</p>}
                    </div>
                    <button type="button" onClick={onClose} className="p-1.5 rounded text-slate-400 hover:bg-slate-200/70 dark:hover:bg-slate-700">
                        <X size={16} />
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

const statusBadge = (s) => {
    const map = {
        paid: ['مدفوعة', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60'],
        partial: ['جزئية', 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60'],
        overdue: ['متأخرة', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'],
        issued: ['صادرة', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-900/25 dark:text-sky-300 dark:border-sky-800/60'],
        cancelled: ['ملغاة', 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'],
        draft: ['مسودة', 'bg-slate-50 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'],
    };
    const [label, cls] = map[s] || [s, 'bg-slate-100 text-slate-600 border-slate-200'];
    return <span className={`inline-flex px-2 py-0.5 rounded border text-[11px] font-bold ${cls}`}>{label}</span>;
};

export default function FinanceInvoicesIndex({
    invoices,
    summary = {},
    unbilledCount = 0,
    setting,
    academicYears = [],
    sections = [],
    grades = [],
    divisions = [],
    installmentPlans = [],
    feePlans = [],
    students = [],
    branches = [],
    canSwitchBranches = false,
    can = {},
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const [showSingle, setShowSingle] = useState(false);
    const [showBulk, setShowBulk] = useState(false);
    const [quickPayInvoice, setQuickPayInvoice] = useState(null);
    const [manualBank, setManualBank] = useState(false);
    const [dismissedFlash, setDismissedFlash] = useState(false);
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [studentQuery, setStudentQuery] = useState('');

    const symbol = setting?.currency_symbol || 'ريال';
    const statusCounts = summary?.status_counts || {};
    const rows = invoices?.data || [];
    const today = new Date().toISOString().slice(0, 10);

    const activeBanks = useMemo(
        () => (setting?.bank_accounts || []).filter((a) => a && String(a.bank_name || '').trim() !== '' && a.is_active !== false),
        [setting?.bank_accounts]
    );

    const singleForm = useForm({
        branch_id: filters.branch_id,
        student_id: '',
        academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
        fee_plan_id: '',
        installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        issue_date: today,
        include_carry_forward: false,
        apply_sibling_discount: true,
        is_tax_exempt: false,
        notes: '',
    });

    const bulkForm = useForm({
        branch_id: filters.branch_id,
        academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
        section_id: '',
        grade_id: '',
        division_id: '',
        fee_plan_id: '',
        installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        include_carry_forward: false,
        apply_sibling_discount: true,
    });

    const quickPayForm = useForm({
        branch_id: filters.branch_id,
        student_id: '',
        invoice_id: '',
        amount: '',
        payment_method: 'cash',
        payment_date: today,
        reference_no: '',
        bank_name: '',
        notes: '',
    });

    useEffect(() => setDismissedFlash(false), [flash?.success, flash?.error]);
    useEffect(() => setSearchTerm(filters.search || ''), [filters.search]);

    useEffect(() => {
        singleForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: filters.academic_year_id || prev.academic_year_id || '',
        }));
        bulkForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: filters.academic_year_id || prev.academic_year_id || '',
        }));
        quickPayForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
        }));
    }, [filters.branch_id, filters.academic_year_id]);

    const filteredDivisions = useMemo(
        () => (filters.grade_id ? divisions.filter((d) => String(d.grade_id) === String(filters.grade_id)) : divisions),
        [divisions, filters.grade_id]
    );

    const bulkFilteredGrades = useMemo(
        () => (bulkForm.data.section_id ? grades.filter((g) => String(g.section_id) === String(bulkForm.data.section_id)) : grades),
        [grades, bulkForm.data.section_id]
    );

    const bulkFilteredDivisions = useMemo(
        () => (bulkForm.data.grade_id ? divisions.filter((d) => String(d.grade_id) === String(bulkForm.data.grade_id)) : divisions),
        [divisions, bulkForm.data.grade_id]
    );

    const filteredStudents = useMemo(() => {
        const q = studentQuery.trim().toLowerCase();
        if (!q) return students.slice(0, 80);
        return students
            .filter((s) => (s.name || '').toLowerCase().includes(q) || (s.username || '').toLowerCase().includes(q))
            .slice(0, 80);
    }, [students, studentQuery]);

    const cleanFilters = useMemo(() => {
        const next = { ...filters };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined || next[k] === false) delete next[k];
        });
        return next;
    }, [filters]);

    const applyFilter = (patch) => {
        const next = { ...filters, ...patch, page: 1 };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined || next[k] === false) delete next[k];
        });
        router.get(route('finance.invoices.index'), next, { preserveState: true, preserveScroll: true });
    };

    const resetFilters = () => {
        setSearchTerm('');
        router.get(route('finance.invoices.index'), {
            branch_id: filters.branch_id,
            academic_year_id: filters.academic_year_id,
        }, { preserveState: true });
    };

    const openQuickPay = (inv) => {
        quickPayForm.clearErrors();
        setManualBank(false);
        setQuickPayInvoice(inv);
        quickPayForm.setData({
            branch_id: filters.branch_id,
            student_id: inv.student_id,
            invoice_id: inv.id,
            amount: Number(inv.remaining_balance || 0).toFixed(2),
            payment_method: 'cash',
            payment_date: today,
            reference_no: '',
            bank_name: '',
            notes: `تحصيل سريع للفاتورة ${inv.invoice_number}`,
        });
    };

    const submitQuickPay = (e) => {
        e.preventDefault();
        quickPayForm.post(route('finance.payments.store'), {
            preserveScroll: true,
            onSuccess: () => setQuickPayInvoice(null),
        });
    };

    const statusTabs = [
        { key: '', label: 'الكل', count: statusCounts.all ?? 0 },
        { key: 'issued', label: 'صادرة', count: statusCounts.issued ?? 0 },
        { key: 'partial', label: 'جزئية', count: statusCounts.partial ?? 0 },
        { key: 'paid', label: 'مدفوعة', count: statusCounts.paid ?? 0 },
        { key: 'overdue', label: 'متأخرة', count: statusCounts.overdue ?? 0 },
        { key: 'cancelled', label: 'ملغاة', count: statusCounts.cancelled ?? 0 },
    ];

    const hasActiveFilters = Boolean(
        filters.status || filters.grade_id || filters.division_id || filters.blocked_only || filters.search || (filters.sort && filters.sort !== 'newest')
    );

    return (
        <AdminLayout activeMenu="فواتير وحسابات الطلاب">
            <Head title="فواتير وحسابات الطلاب" />

            <div className="space-y-4">
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-center justify-between gap-2 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">
                        <span className="flex items-center gap-2"><CheckCircle2 size={16} /> {flash.success}</span>
                        <button type="button" onClick={() => setDismissedFlash(true)}><X size={15} /></button>
                    </div>
                )}
                {!dismissedFlash && flash?.error && (
                    <div className="flex items-center justify-between gap-2 px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold">
                        <span className="flex items-center gap-2"><AlertCircle size={16} /> {flash.error}</span>
                        <button type="button" onClick={() => setDismissedFlash(true)}><X size={15} /></button>
                    </div>
                )}

                {/* Header */}
                <div className="erp-page-header flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                    <div className="flex items-start gap-3">
                        <div className="p-2.5 rounded-lg bg-sky-50 dark:bg-sky-900/30 text-sky-700 dark:text-sky-400 border border-sky-200/80 dark:border-sky-800/60">
                            <FileText size={22} />
                        </div>
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">فواتير وحسابات الطلاب</h1>
                                <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                    {setting?.currency_code || 'YER'} ({symbol})
                                </span>
                                {unbilledCount > 0 && can.create_invoice && (
                                    <Link
                                        href={route('finance.billing.index', { tab: 'unbilled', branch_id: filters.branch_id, academic_year_id: filters.academic_year_id })}
                                        className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold hover:bg-amber-100 transition-colors"
                                    >
                                        <Users size={11} /> {unbilledCount} طالب غير مفوتر
                                    </Link>
                                )}
                            </div>
                            <p className="text-xs text-slate-500 mt-0.5">
                                إصدار ومتابعة الفواتير، التحصيل السريع، نسبة السداد، وكشوف الحسابات وحالة الحجب المالي للطلاب.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={route('finance.invoices.export-csv', cleanFilters)}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors"
                        >
                            <Download size={14} /> تصدير CSV
                        </a>
                        {can.create_invoice && (
                            <>
                                <Link
                                    href={route('finance.billing.index', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id })}
                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 text-xs font-bold hover:bg-slate-200/70 transition-colors"
                                >
                                    <Layers size={14} /> معالج إنزال الرسوم
                                </Link>
                                <button
                                    type="button"
                                    onClick={() => { singleForm.clearErrors(); setShowSingle(true); }}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                                >
                                    <Plus size={14} /> فاتورة فردية
                                </button>
                                <button
                                    type="button"
                                    onClick={() => { bulkForm.clearErrors(); setShowBulk(true); }}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors"
                                >
                                    <Layers size={14} /> إصدار جماعي سريع
                                </button>
                            </>
                        )}
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className={`${cardCls} p-4 border-t-2 border-t-slate-400`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>الفواتير المطابقة</span>
                            <FileText size={14} className="text-slate-400" />
                        </div>
                        <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{summary.invoices_count ?? 0}</p>
                        <p className="text-[11px] text-emerald-700 font-semibold mt-0.5 tabular-nums">{summary.paid_count ?? 0} مدفوعة بالكامل</p>
                    </div>

                    <div className={`${cardCls} p-4 border-t-2 border-t-sky-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>إجمالي الصافي</span>
                            <FileSpreadsheet size={14} className="text-sky-600" />
                        </div>
                        <p className="text-base font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums truncate">{money(summary.total_net, symbol)}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5 tabular-nums">{summary.active_count ?? 0} فاتورة نشطة</p>
                    </div>

                    <div className={`${cardCls} p-4 border-t-2 border-t-emerald-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>إجمالي المحصّل</span>
                            <CheckCircle2 size={14} className="text-emerald-600" />
                        </div>
                        <p className="text-base font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums truncate">{money(summary.total_paid, symbol)}</p>
                        <div className="mt-1.5 flex items-center gap-2">
                            <div className="flex-1 h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                <div className="h-full bg-emerald-600 rounded" style={{ width: `${Math.min(100, summary.collection_rate || 0)}%` }} />
                            </div>
                            <span className="text-[10px] font-bold text-emerald-700 tabular-nums">{summary.collection_rate ?? 0}%</span>
                        </div>
                    </div>

                    <div className={`${cardCls} p-4 border-t-2 border-t-amber-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>المتبقي للتحصيل</span>
                            <Clock size={14} className="text-amber-600" />
                        </div>
                        <p className="text-base font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums truncate">{money(summary.total_remaining, symbol)}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">أرصدة قيد السداد</p>
                    </div>

                    <div className={`${cardCls} p-4 border-t-2 border-t-rose-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>متأخرات ومحجوبون</span>
                            <ShieldAlert size={14} className="text-rose-600" />
                        </div>
                        <div className="flex items-baseline gap-2.5 mt-1.5">
                            <button type="button" onClick={() => applyFilter({ status: 'overdue' })} className="text-base font-bold text-rose-600 hover:underline tabular-nums">
                                {summary.overdue_count ?? 0} <span className="text-[11px] font-semibold">متأخرة</span>
                            </button>
                            <span className="text-slate-300">|</span>
                            <button type="button" onClick={() => applyFilter({ blocked_only: !filters.blocked_only })} className="text-base font-bold text-rose-700 hover:underline tabular-nums">
                                {summary.blocked_count ?? 0} <span className="text-[11px] font-semibold">محجوب</span>
                            </button>
                        </div>
                        <p className="text-[11px] text-slate-400 mt-0.5">انقر للتصفية السريعة</p>
                    </div>
                </div>

                {/* Filter Bar */}
                <div className={`${cardCls} p-4 space-y-3`}>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap gap-1 p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80">
                            {statusTabs.map((t) => {
                                const isActive = String(filters.status || '') === t.key;
                                return (
                                    <button
                                        key={t.key || 'all'}
                                        type="button"
                                        onClick={() => applyFilter({ status: t.key })}
                                        className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded text-xs font-bold transition-colors ${
                                            isActive
                                                ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm border border-slate-200/80 dark:border-slate-700'
                                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                        }`}
                                    >
                                        <span>{t.label}</span>
                                        <span className="px-1.5 py-0.2 rounded bg-slate-100 dark:bg-slate-800 text-[10px] tabular-nums text-slate-600 dark:text-slate-300">
                                            {t.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => applyFilter({ blocked_only: !filters.blocked_only })}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border transition-colors ${
                                    filters.blocked_only
                                        ? 'bg-rose-600 text-white border-rose-600'
                                        : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50'
                                }`}
                            >
                                <ShieldAlert size={13} /> المحجوبون مالياً فقط
                            </button>
                            {hasActiveFilters && (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md text-xs font-bold text-rose-700 bg-rose-50 border border-rose-200 hover:bg-rose-100 transition-colors"
                                >
                                    <RotateCcw size={12} /> تصفير
                                </button>
                            )}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-2.5 pt-2.5 border-t border-slate-100 dark:border-slate-800">
                        <div className="relative lg:col-span-2 flex gap-1.5">
                            <div className="relative flex-1">
                                <Search size={14} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    placeholder="بحث باسم الطالب أو رقم الفاتورة..."
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && applyFilter({ search: searchTerm })}
                                    className={`${inputCls} pr-8 pl-7 text-xs`}
                                />
                                {searchTerm && (
                                    <button
                                        type="button"
                                        onClick={() => { setSearchTerm(''); applyFilter({ search: '' }); }}
                                        className="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    >
                                        <X size={13} />
                                    </button>
                                )}
                            </div>
                            <button type="button" onClick={() => applyFilter({ search: searchTerm })} className="px-3 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                                بحث
                            </button>
                        </div>

                        {canSwitchBranches && branches.length > 1 && (
                            <FinanceSelect
                                value={filters.branch_id || ''}
                                onChange={(e) => applyFilter({ branch_id: e.target.value, academic_year_id: '', grade_id: '', division_id: '' })}
                                className={`${inputCls} text-xs`}
                            >
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </FinanceSelect>
                        )}
                        <FinanceSelect value={filters.academic_year_id || ''} onChange={(e) => applyFilter({ academic_year_id: e.target.value, division_id: '' })} className={`${inputCls} text-xs`}>
                            {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                        </FinanceSelect>
                        <FinanceSelect value={filters.grade_id || ''} onChange={(e) => applyFilter({ grade_id: e.target.value, division_id: '' })} className={`${inputCls} text-xs`}>
                            <option value="">كل الصفوف</option>
                            {grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                        </FinanceSelect>
                        <FinanceSelect value={filters.division_id || ''} onChange={(e) => applyFilter({ division_id: e.target.value })} className={`${inputCls} text-xs`}>
                            <option value="">كل الشعب</option>
                            {filteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                        </FinanceSelect>
                        <FinanceSelect value={filters.sort || 'newest'} onChange={(e) => applyFilter({ sort: e.target.value })} className={`${inputCls} text-xs`}>
                            <option value="newest">الترتيب: الأحدث</option>
                            <option value="highest_remaining">الأعلى متبقي</option>
                            <option value="highest_net">الأعلى صافي</option>
                            <option value="oldest">الأقدم</option>
                        </FinanceSelect>
                    </div>
                </div>

                {/* Invoices Table */}
                <div className={`${cardCls} overflow-hidden`}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-3">الفاتورة</th>
                                    <th className="px-4 py-3">الطالب</th>
                                    <th className="px-4 py-3">الصف / الشعبة</th>
                                    <th className="px-4 py-3">الصافي</th>
                                    <th className="px-4 py-3">نسبة السداد</th>
                                    <th className="px-4 py-3">المتبقي</th>
                                    <th className="px-4 py-3">الحالة</th>
                                    <th className="px-4 py-3">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.length === 0 ? (
                                    <tr>
                                        <td colSpan={8} className="text-center py-12 text-slate-400">
                                            <div className="flex flex-col items-center gap-2">
                                                <AlertTriangle size={24} className="text-slate-300" />
                                                <p className="font-semibold text-sm">لا توجد فواتير مطابقة لمعايير البحث</p>
                                            </div>
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((inv) => {
                                        const net = Number(inv.net_total || 0);
                                        const paid = Number(inv.paid_total || 0);
                                        const rem = Number(inv.remaining_balance || 0);
                                        const pct = net > 0 ? Math.min(100, Math.round((paid / net) * 100)) : (inv.status === 'paid' ? 100 : 0);
                                        const isBlocked = Boolean(inv.enrollment?.is_result_blocked);
                                        const canQuickPay = Boolean(can.collect_payment) && inv.status !== 'cancelled' && inv.status !== 'paid' && rem > 0;

                                        return (
                                            <tr key={inv.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                <td className="px-4 py-3">
                                                    <div className="font-bold font-mono text-xs text-slate-900 dark:text-white">{inv.invoice_number}</div>
                                                    <div className="text-[11px] font-mono text-slate-400">{String(inv.issue_date || '').slice(0, 10)}</div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-1.5 flex-wrap">
                                                        <Link href={route('finance.students.show', inv.student_id)} className="font-bold text-slate-900 dark:text-white hover:text-emerald-600 hover:underline">
                                                            {inv.student?.user?.name || '—'}
                                                        </Link>
                                                        {isBlocked && (
                                                            <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-rose-200 bg-rose-50 text-rose-700 text-[10px] font-bold">
                                                                <ShieldAlert size={10} /> محجوب
                                                            </span>
                                                        )}
                                                    </div>
                                                    {inv.student?.user?.username && (
                                                        <div className="text-[11px] font-mono text-slate-400">{inv.student.user.username}</div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                                    {inv.enrollment?.division?.grade?.name || '—'} / {inv.enrollment?.division?.name || '—'}
                                                </td>
                                                <td className="px-4 py-3 text-xs font-bold tabular-nums text-slate-900 dark:text-white">
                                                    {money(net, symbol)}
                                                </td>
                                                <td className="px-4 py-3 min-w-[130px]">
                                                    <div className="flex justify-between text-[11px] font-bold mb-1 tabular-nums">
                                                        <span className="text-emerald-700">{Number(paid).toLocaleString('en-US')}</span>
                                                        <span className="text-slate-400">{pct}%</span>
                                                    </div>
                                                    <div className="h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                        <div className={`h-full rounded ${pct >= 100 ? 'bg-emerald-600' : pct > 0 ? 'bg-amber-500' : 'bg-slate-300'}`} style={{ width: `${pct}%` }} />
                                                    </div>
                                                </td>
                                                <td className={`px-4 py-3 text-xs font-bold tabular-nums ${rem > 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                                                    {money(rem, symbol)}
                                                </td>
                                                <td className="px-4 py-3">{statusBadge(inv.status)}</td>
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-1.5 whitespace-nowrap text-xs font-bold">
                                                        {canQuickPay && (
                                                            <button
                                                                type="button"
                                                                onClick={() => openQuickPay(inv)}
                                                                className="inline-flex items-center gap-1 px-2 py-1 rounded bg-emerald-50 border border-emerald-200 text-emerald-700 hover:bg-emerald-600 hover:text-white transition-colors"
                                                            >
                                                                <Banknote size={12} /> تحصيل
                                                            </button>
                                                        )}
                                                        <Link href={route('finance.students.show', inv.student_id)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 transition-colors">
                                                            <Eye size={12} /> الملف
                                                        </Link>
                                                        <a href={route('finance.invoices.pdf', inv.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-50 border border-slate-200 text-slate-700 hover:bg-slate-100 transition-colors">
                                                            <Printer size={12} /> PDF
                                                        </a>
                                                        <a href={route('finance.students.statement.pdf', inv.student_id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-sky-50 border border-sky-200 text-sky-700 hover:bg-sky-100 transition-colors">
                                                            <FileSpreadsheet size={12} /> كشف
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    {invoices?.links && invoices.links.length > 3 && (
                        <div className="px-4 py-3 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                            <div className="text-slate-500 tabular-nums">
                                عرض <strong>{invoices.from || 0}</strong> إلى <strong>{invoices.to || 0}</strong> من أصل <strong>{invoices.total || 0}</strong> فاتورة
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {invoices.links.map((link, idx) => (
                                    <button
                                        key={idx}
                                        type="button"
                                        disabled={!link.url || link.active}
                                        onClick={() => link.url && router.visit(link.url, { preserveState: true })}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        className={`px-2.5 py-1 rounded border text-xs font-bold transition-colors ${
                                            link.active
                                                ? 'bg-emerald-600 text-white border-emerald-600'
                                                : link.url
                                                    ? 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50'
                                                    : 'text-slate-300 dark:text-slate-600 border-transparent cursor-not-allowed'
                                        }`}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Quick Pay Modal */}
            {quickPayInvoice && (
                <ModalShell title="تحصيل سريع" subtitle={quickPayInvoice.invoice_number} onClose={() => setQuickPayInvoice(null)}>
                    <form onSubmit={submitQuickPay} className="space-y-3">
                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div>الطالب: <strong>{quickPayInvoice.student?.user?.name}</strong></div>
                                <div>المتبقي: <strong className="text-rose-600 tabular-nums">{money(quickPayInvoice.remaining_balance, symbol)}</strong></div>
                            </div>
                            <button
                                type="button"
                                onClick={() => quickPayForm.setData('amount', Number(quickPayInvoice.remaining_balance || 0).toFixed(2))}
                                className="px-2.5 py-1 rounded border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold text-[11px]"
                            >
                                تعبئة المتبقي
                            </button>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>المبلغ المحصّل *</label>
                                <input required type="number" step="0.01" min="0.01" value={quickPayForm.data.amount} onChange={(e) => quickPayForm.setData('amount', e.target.value)} className={`${inputCls} font-bold tabular-nums`} />
                                <FieldError message={quickPayForm.errors.amount} />
                            </div>
                            <div>
                                <label className={labelCls}>تاريخ السند *</label>
                                <FinanceDateInput required type="date" value={quickPayForm.data.payment_date} onChange={(e) => quickPayForm.setData('payment_date', e.target.value)} className={inputCls} />
                                <FieldError message={quickPayForm.errors.payment_date} />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع</label>
                                <FinanceSelect value={quickPayForm.data.payment_method} onChange={(e) => quickPayForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className={labelCls}>رقم المرجع (اختياري)</label>
                                <input value={quickPayForm.data.reference_no} onChange={(e) => quickPayForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                                <FieldError message={quickPayForm.errors.reference_no} />
                            </div>
                        </div>
                        {(quickPayForm.data.payment_method === 'bank_transfer' || quickPayForm.data.payment_method === 'cheque') && (
                            <div className="space-y-1.5">
                                <label className={labelCls}>اسم البنك</label>
                                {activeBanks.length > 0 ? (
                                    <>
                                        <FinanceSelect
                                            value={manualBank ? '__custom__' : quickPayForm.data.bank_name}
                                            onChange={(e) => {
                                                if (e.target.value === '__custom__') {
                                                    setManualBank(true);
                                                    quickPayForm.setData('bank_name', '');
                                                } else {
                                                    setManualBank(false);
                                                    quickPayForm.setData('bank_name', e.target.value);
                                                }
                                            }}
                                            className={inputCls}
                                        >
                                            <option value="">اختر البنك...</option>
                                            {activeBanks.map((b, i) => (
                                                <option key={i} value={b.bank_name}>
                                                    {b.bank_name}{b.account_number ? ` — ${b.account_number}` : ''}
                                                </option>
                                            ))}
                                            <option value="__custom__">بنك آخر (إدخال يدوي)</option>
                                        </FinanceSelect>
                                        {manualBank && (
                                            <input placeholder="اسم البنك يدوياً" value={quickPayForm.data.bank_name} onChange={(e) => quickPayForm.setData('bank_name', e.target.value)} className={inputCls} />
                                        )}
                                    </>
                                ) : (
                                    <input placeholder="اسم البنك" value={quickPayForm.data.bank_name} onChange={(e) => quickPayForm.setData('bank_name', e.target.value)} className={inputCls} />
                                )}
                                <FieldError message={quickPayForm.errors.bank_name} />
                            </div>
                        )}
                        <div>
                            <label className={labelCls}>ملاحظات</label>
                            <input placeholder="ملاحظات..." value={quickPayForm.data.notes} onChange={(e) => quickPayForm.setData('notes', e.target.value)} className={inputCls} />
                        </div>
                        <button type="submit" disabled={quickPayForm.processing} className="w-full py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50">
                            {quickPayForm.processing && <RefreshCw size={14} className="inline animate-spin ml-1" />} تأكيد التحصيل وإصدار السند
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Single Invoice Modal */}
            {showSingle && (
                <ModalShell title="إصدار فاتورة فردية" onClose={() => setShowSingle(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); singleForm.post(route('finance.invoices.store'), { onSuccess: () => setShowSingle(false) }); }} className="space-y-3">
                        <div className="space-y-1.5">
                            <label className={labelCls}>بحث واختيار الطالب *</label>
                            <div className="relative">
                                <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input placeholder="ابحث باسم الطالب أو المعرف..." value={studentQuery} onChange={(e) => setStudentQuery(e.target.value)} className={`${inputCls} pr-8 text-xs`} />
                            </div>
                            <FinanceSelect required value={singleForm.data.student_id} onChange={(e) => singleForm.setData('student_id', e.target.value)} className={inputCls}>
                                <option value="">اختر الطالب ({filteredStudents.length})...</option>
                                {filteredStudents.map((s) => <option key={s.id} value={s.id}>{s.name} ({s.username})</option>)}
                            </FinanceSelect>
                            <FieldError message={singleForm.errors.student_id} />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>السنة الدراسية *</label>
                                <FinanceSelect value={singleForm.data.academic_year_id} onChange={(e) => singleForm.setData('academic_year_id', e.target.value)} className={inputCls}>
                                    {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                                </FinanceSelect>
                                <FieldError message={singleForm.errors.academic_year_id} />
                            </div>
                            <div>
                                <label className={labelCls}>تاريخ الإصدار</label>
                                <FinanceDateInput type="date" value={singleForm.data.issue_date} onChange={(e) => singleForm.setData('issue_date', e.target.value)} className={inputCls} />
                            </div>
                        </div>
                        <div>
                            <label className={labelCls}>خطة الرسوم</label>
                            <FinanceSelect value={singleForm.data.fee_plan_id} onChange={(e) => singleForm.setData('fee_plan_id', e.target.value)} className={inputCls}>
                                <option value="">حسب تسعيرة الصف تلقائياً</option>
                                {feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>خطة الأقساط</label>
                            <FinanceSelect value={singleForm.data.installment_plan_id} onChange={(e) => singleForm.setData('installment_plan_id', e.target.value)} className={inputCls}>
                                <option value="">الخطة الافتراضية / دفعة واحدة</option>
                                {installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>ملاحظات</label>
                            <input placeholder="ملاحظات (اختياري)" value={singleForm.data.notes} onChange={(e) => singleForm.setData('notes', e.target.value)} className={inputCls} />
                        </div>
                        <div className="space-y-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                            <label className="flex items-center gap-2"><input type="checkbox" checked={singleForm.data.apply_sibling_discount} onChange={(e) => singleForm.setData('apply_sibling_discount', e.target.checked)} className="rounded border-slate-300" /> تطبيق خصم الإخوة التلقائي</label>
                            <label className="flex items-center gap-2"><input type="checkbox" checked={singleForm.data.include_carry_forward} onChange={(e) => singleForm.setData('include_carry_forward', e.target.checked)} className="rounded border-slate-300" /> ترحيل المتأخرات من السنوات السابقة</label>
                            <label className="flex items-center gap-2"><input type="checkbox" checked={singleForm.data.is_tax_exempt} onChange={(e) => singleForm.setData('is_tax_exempt', e.target.checked)} className="rounded border-slate-300" /> إعفاء ضريبي للطالب</label>
                        </div>
                        <button type="submit" disabled={singleForm.processing} className="w-full py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50">
                            {singleForm.processing && <RefreshCw size={14} className="inline animate-spin ml-1" />} إصدار الفاتورة
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Bulk Generate Modal */}
            {showBulk && (
                <ModalShell title="إصدار فواتير جماعي سريع" onClose={() => setShowBulk(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); bulkForm.post(route('finance.invoices.bulk'), { onSuccess: () => setShowBulk(false) }); }} className="space-y-3">
                        <div className="p-2.5 rounded-md bg-indigo-50 border border-indigo-200 dark:bg-indigo-900/20 dark:border-indigo-800 text-[11px] text-indigo-800 dark:text-indigo-300">
                            للمعاينة قبل الإنزال أو تطبيق احتساب جزئي، استخدم{' '}
                            <Link href={route('finance.billing.index')} className="underline font-bold">معالج إنزال الرسوم والدفعات</Link>.
                        </div>
                        <div>
                            <label className={labelCls}>السنة الدراسية *</label>
                            <FinanceSelect required value={bulkForm.data.academic_year_id} onChange={(e) => bulkForm.setData('academic_year_id', e.target.value)} className={inputCls}>
                                {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                            </FinanceSelect>
                            <FieldError message={bulkForm.errors.academic_year_id} />
                        </div>
                        <div>
                            <label className={labelCls}>المرحلة</label>
                            <FinanceSelect value={bulkForm.data.section_id} onChange={(e) => bulkForm.setData({ ...bulkForm.data, section_id: e.target.value, grade_id: '', division_id: '' })} className={inputCls}>
                                <option value="">كل المراحل</option>
                                {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </FinanceSelect>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>الصف</label>
                                <FinanceSelect value={bulkForm.data.grade_id} onChange={(e) => bulkForm.setData({ ...bulkForm.data, grade_id: e.target.value, division_id: '' })} className={inputCls}>
                                    <option value="">كل الصفوف</option>
                                    {bulkFilteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className={labelCls}>الشعبة</label>
                                <FinanceSelect value={bulkForm.data.division_id} onChange={(e) => bulkForm.setData('division_id', e.target.value)} className={inputCls}>
                                    <option value="">كل الشعب</option>
                                    {bulkFilteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                </FinanceSelect>
                            </div>
                        </div>
                        <div>
                            <label className={labelCls}>خطة الرسوم</label>
                            <FinanceSelect value={bulkForm.data.fee_plan_id} onChange={(e) => bulkForm.setData('fee_plan_id', e.target.value)} className={inputCls}>
                                <option value="">حسب تسعيرة الصف تلقائياً</option>
                                {feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>خطة الأقساط</label>
                            <FinanceSelect value={bulkForm.data.installment_plan_id} onChange={(e) => bulkForm.setData('installment_plan_id', e.target.value)} className={inputCls}>
                                <option value="">الخطة الافتراضية</option>
                                {installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                            </FinanceSelect>
                        </div>
                        <div className="space-y-1.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                            <label className="flex items-center gap-2"><input type="checkbox" checked={bulkForm.data.apply_sibling_discount} onChange={(e) => bulkForm.setData('apply_sibling_discount', e.target.checked)} className="rounded border-slate-300" /> تطبيق خصم الإخوة التلقائي</label>
                            <label className="flex items-center gap-2"><input type="checkbox" checked={bulkForm.data.include_carry_forward} onChange={(e) => bulkForm.setData('include_carry_forward', e.target.checked)} className="rounded border-slate-300" /> ترحيل المتأخرات السابقة</label>
                        </div>
                        <button type="submit" disabled={bulkForm.processing} className="w-full py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm disabled:opacity-50">
                            {bulkForm.processing && <RefreshCw size={14} className="inline animate-spin ml-1" />} تنفيذ الإصدار الجماعي
                        </button>
                    </form>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
