import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    ArrowRight,
    Award,
    Ban,
    BookOpen,
    CheckCircle2,
    FileText,
    Percent,
    Printer,
    Receipt,
    RefreshCw,
    ShieldAlert,
    ShieldCheck,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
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

const INVOICE_STATUS = {
    paid: ['مدفوعة', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    partial: ['جزئية', 'bg-amber-50 text-amber-800 border-amber-200'],
    overdue: ['متأخرة', 'bg-rose-50 text-rose-700 border-rose-200'],
    issued: ['صادرة', 'bg-sky-50 text-sky-700 border-sky-200'],
    cancelled: ['ملغاة', 'bg-slate-100 text-slate-600 border-slate-200'],
    draft: ['مسودة', 'bg-slate-50 text-slate-500 border-slate-200'],
};

const INSTALLMENT_STATUS = {
    paid: ['مدفوع', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    partial: ['جزئي', 'bg-amber-50 text-amber-800 border-amber-200'],
    overdue: ['متأخر', 'bg-rose-50 text-rose-700 border-rose-200'],
    pending: ['قيد السداد', 'bg-sky-50 text-sky-700 border-sky-200'],
    waived: ['معفى', 'bg-slate-100 text-slate-600 border-slate-200'],
};

const DISCOUNT_STATUS = {
    approved: ['معتمد', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    pending: ['بانتظار الاعتماد', 'bg-amber-50 text-amber-800 border-amber-200'],
    rejected: ['مرفوض', 'bg-rose-50 text-rose-700 border-rose-200'],
};

const PAYMENT_STATUS = {
    posted: ['مرحّل', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    draft: ['مسودة', 'bg-slate-100 text-slate-600 border-slate-200'],
    voided: ['ملغى', 'bg-rose-50 text-rose-700 border-rose-200'],
};

const TRANSFER_STATUS = {
    approved: ['مقبول', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    pending: ['قيد المراجعة', 'bg-amber-50 text-amber-800 border-amber-200'],
    rejected: ['مرفوض', 'bg-rose-50 text-rose-700 border-rose-200'],
};

const SPONSORSHIP_STATUS = {
    active: ['نشطة', 'bg-amber-50 text-amber-700 border-amber-200'],
    suspended: ['معلقة', 'bg-slate-100 text-slate-700 border-slate-300'],
    completed: ['مسددة', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    cancelled: ['ملغاة', 'bg-rose-50 text-rose-700 border-rose-200'],
};

const LEDGER_TYPES = {
    invoice: 'فاتورة',
    payment: 'سند قبض',
    discount: 'خصم / منحة',
    void: 'إلغاء / عكس',
    refund: 'استرداد',
    adjustment: 'تسوية',
    transfer: 'تحويل',
    carry_forward: 'ترحيل سابق',
};

const PAYMENT_METHODS = {
    cash: 'نقدي',
    bank_transfer: 'تحويل بنكي',
    pos_card: 'بطاقة / POS',
    cheque: 'شيك',
    online: 'إلكتروني',
};

const StatusBadge = ({ map, value }) => {
    const [label, cls] = map[value] || [value || '—', 'bg-slate-100 text-slate-600 border-slate-200'];
    return <span className={`inline-flex px-2 py-0.5 rounded border text-[10px] font-bold ${cls}`}>{label}</span>;
};

export default function FinanceStudentShow({
    student,
    invoices = [],
    payments = [],
    bankTransfers = [],
    sponsorships = [],
    statement,
    setting,
    discountRules = [],
    can = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const enrollment = student?.current_enrollment;
    const isBlocked = Boolean(enrollment?.is_result_blocked);
    const hasOverride = Boolean(enrollment?.financial_block_override);
    const today = new Date().toISOString().slice(0, 10);

    const activeBanks = useMemo(
        () => (setting?.bank_accounts || []).filter((a) => a && String(a.bank_name || '').trim() !== '' && a.is_active !== false),
        [setting?.bank_accounts]
    );

    const [tab, setTab] = useState('invoices');
    const [dismissedFlash, setDismissedFlash] = useState(false);
    const [showPayModal, setShowPayModal] = useState(false);
    const [manualBank, setManualBank] = useState(false);
    const [discountInvoice, setDiscountInvoice] = useState(null);
    const [revokeDiscountTarget, setRevokeDiscountTarget] = useState(null);
    const [cancelInvoiceTarget, setCancelInvoiceTarget] = useState(null);
    const [showOverrideModal, setShowOverrideModal] = useState(false);
    const [showRevokeConfirm, setShowRevokeConfirm] = useState(false);
    const [ledgerFrom, setLedgerFrom] = useState('');
    const [ledgerTo, setLedgerTo] = useState('');

    useEffect(() => setDismissedFlash(false), [flash?.success, flash?.error]);

    const activeInvoices = useMemo(() => invoices.filter((i) => i.status !== 'cancelled'), [invoices]);
    const totalNet = useMemo(() => activeInvoices.reduce((s, i) => s + Number(i.net_total || 0), 0), [activeInvoices]);
    const totalPaid = useMemo(() => activeInvoices.reduce((s, i) => s + Number(i.paid_total || 0), 0), [activeInvoices]);
    const totalRemaining = useMemo(() => activeInvoices.reduce((s, i) => s + Number(i.remaining_balance || 0), 0), [activeInvoices]);

    const payableInvoices = useMemo(
        () => activeInvoices.filter((i) => Number(i.remaining_balance || 0) > 0),
        [activeInvoices]
    );

    const payForm = useForm({
        student_id: student.id,
        invoice_id: '',
        amount: '',
        payment_method: 'cash',
        payment_date: today,
        reference_no: '',
        bank_name: '',
        notes: '',
    });

    const discountForm = useForm({
        discount_rule_id: '',
        title: '',
        type: 'percentage',
        value: '',
        reason: '',
        auto_approve: false,
    });

    const cancelForm = useForm({ cancel_reason: '' });
    const revokeDiscountForm = useForm({ reason: '' });

    const overrideForm = useForm({
        financial_block_override_reason: '',
        financial_block_override_until: '',
    });

    const selectedPayInvoice = useMemo(
        () => payableInvoices.find((i) => String(i.id) === String(payForm.data.invoice_id)) || null,
        [payableInvoices, payForm.data.invoice_id]
    );
    const payQuickFillAmount = selectedPayInvoice
        ? Number(selectedPayInvoice.remaining_balance || 0)
        : Math.max(0, totalRemaining);

    const filteredLedgerEntries = useMemo(() => {
        const list = statement?.entries || [];
        return list.filter((e) => {
            const d = String(e.entry_date || '').slice(0, 10);
            if (ledgerFrom && d < ledgerFrom) return false;
            if (ledgerTo && d > ledgerTo) return false;
            return true;
        });
    }, [statement?.entries, ledgerFrom, ledgerTo]);

    const statementPdfUrl = useMemo(
        () =>
            route('finance.students.statement.pdf', {
                student: student.id,
                from_date: ledgerFrom || undefined,
                to_date: ledgerTo || undefined,
            }),
        [student.id, ledgerFrom, ledgerTo]
    );

    const openPayModal = () => {
        payForm.clearErrors();
        setManualBank(false);
        setShowPayModal(true);
    };

    const openDiscountModal = (inv) => {
        discountForm.clearErrors();
        discountForm.setData({
            discount_rule_id: '',
            title: '',
            type: 'percentage',
            value: '',
            reason: '',
            auto_approve: false,
        });
        setDiscountInvoice(inv);
    };

    const openCancelModal = (inv) => {
        cancelForm.clearErrors();
        cancelForm.reset();
        setCancelInvoiceTarget(inv);
    };

    return (
        <AdminLayout activeMenu="فواتير وحسابات الطلاب">
            <Head title={`الملف المالي - ${student?.user?.name || ''}`} />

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
                <div className="erp-page-header flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                    <div>
                        <Link href={route('finance.invoices.index')} className="inline-flex items-center gap-1 text-xs font-bold text-slate-500 hover:text-emerald-600 mb-1.5">
                            <ArrowRight size={14} /> العودة للفواتير
                        </Link>
                        <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">{student?.user?.name}</h1>
                        <p className="text-xs text-slate-500 mt-0.5">
                            {enrollment?.division?.grade?.name || '—'} / {enrollment?.division?.name || '—'} — {enrollment?.academic_year?.name || '—'}
                            {student?.user?.username && <span className="mx-2 font-mono text-slate-400">({student.user.username})</span>}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {can.collect_payment && (
                            <button type="button" onClick={openPayModal} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors">
                                <Receipt size={15} /> تحصيل دفعة
                            </button>
                        )}
                        <a href={statementPdfUrl} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition-colors">
                            <Printer size={15} /> كشف حساب PDF
                        </a>
                        {enrollment && can.manage_hold && (
                            hasOverride ? (
                                <button type="button" onClick={() => setShowRevokeConfirm(true)} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-amber-50 border border-amber-200 text-amber-800 hover:bg-amber-100 text-xs font-bold transition-colors">
                                    <ShieldCheck size={15} /> إلغاء استثناء فك الحجب
                                </button>
                            ) : (
                                <button type="button" onClick={() => { overrideForm.clearErrors(); setShowOverrideModal(true); }} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 text-xs font-bold transition-colors">
                                    <ShieldAlert size={15} /> {isBlocked ? 'فك الحجب مؤقتاً' : 'إدارة الحجب'}
                                </button>
                            )
                        )}
                    </div>
                </div>

                {/* Hold Banner */}
                {isBlocked && (
                    <div className="p-3.5 rounded-lg bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-bold flex items-center gap-2">
                        <ShieldAlert size={16} /> نتائج وشهادات هذا الطالب محجوبة حالياً بسبب متأخرات مالية.
                    </div>
                )}

                {hasOverride && (
                    <div className="p-3.5 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs font-semibold">
                        يوجد استثناء فك حجب فعّال: {enrollment?.financial_block_override_reason || '—'}
                        {enrollment?.financial_block_override_until && (
                            <span className="mx-2 font-mono">(حتى {String(enrollment.financial_block_override_until).slice(0, 10)})</span>
                        )}
                    </div>
                )}

                {/* Summary KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className={`${cardCls} p-4`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي الفواتير</p>
                        <p className="text-base font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fmt(totalNet, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-4`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي المدفوع</p>
                        <p className="text-base font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{fmt(totalPaid, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-4`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي المتبقي</p>
                        <p className="text-base font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{fmt(totalRemaining, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-4`}>
                        <p className="text-[11px] font-bold text-slate-500">رصيد دفتر الأستاذ</p>
                        <p className="text-base font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{fmt(statement?.closing_balance, symbol)}</p>
                    </div>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 w-fit gap-1">
                    {[
                        { key: 'invoices', label: `الفواتير والأقساط (${invoices.length})`, Icon: FileText },
                        { key: 'payments', label: `السندات والتحويلات (${payments.length + bankTransfers.length})`, Icon: Receipt },
                        { key: 'sponsorships', label: `كفالات الجهات المانحة (${sponsorships.length})`, Icon: Award },
                        { key: 'ledger', label: `دفتر الأستاذ (${(statement?.entries || []).length})`, Icon: BookOpen },
                    ].map(({ key, label, Icon }) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setTab(key)}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold transition-colors ${
                                tab === key
                                    ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Icon size={13} /> {label}
                        </button>
                    ))}
                </div>

                {/* TAB 1: INVOICES */}
                {tab === 'invoices' && (
                    <div className="space-y-4">
                        {invoices.length === 0 ? (
                            <div className={`${cardCls} p-10 text-center text-slate-400 text-sm`}>لا توجد فواتير لهذا الطالب</div>
                        ) : (
                            invoices.map((inv) => {
                                const canCancel = Boolean(can.cancel_invoice) && inv.status !== 'cancelled' && Number(inv.paid_total || 0) <= 0;
                                return (
                                    <div key={inv.id} className={`${cardCls} overflow-hidden`}>
                                        <div className="p-4 flex flex-wrap items-center justify-between gap-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-bold font-mono text-sm text-slate-900 dark:text-white">{inv.invoice_number}</span>
                                                <span className="text-xs text-slate-500">{inv.academic_year?.name}</span>
                                                <StatusBadge map={INVOICE_STATUS} value={inv.status} />
                                            </div>
                                            <div className="flex flex-wrap items-center gap-3 text-xs font-bold">
                                                <span className="tabular-nums">الصافي: {fmt(inv.net_total, symbol)}</span>
                                                <span className="text-emerald-700 tabular-nums">المدفوع: {fmt(inv.paid_total, symbol)}</span>
                                                <span className="text-rose-600 tabular-nums">المتبقي: {fmt(inv.remaining_balance, symbol)}</span>
                                                {inv.status !== 'cancelled' && can.add_discount && (
                                                    <button type="button" onClick={() => openDiscountModal(inv)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100">
                                                        <Percent size={12} /> خصم
                                                    </button>
                                                )}
                                                {canCancel && (
                                                    <button type="button" onClick={() => openCancelModal(inv)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-600 hover:text-white transition-colors">
                                                        <Ban size={12} /> إلغاء
                                                    </button>
                                                )}
                                                <a href={route('finance.invoices.pdf', inv.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100">
                                                    <Printer size={12} /> PDF
                                                </a>
                                            </div>
                                        </div>

                                        {/* Invoice Items */}
                                        {inv.items?.length > 0 && (
                                            <div className="border-b border-slate-100 dark:border-slate-800">
                                                <div className="px-4 py-2 text-[11px] font-bold text-slate-500 bg-slate-50/50 dark:bg-slate-800/30">بنود الفاتورة</div>
                                                <div className="overflow-x-auto">
                                                    <table className="w-full text-xs text-right">
                                                        <thead className="bg-slate-50/40 dark:bg-slate-800/20 text-slate-500">
                                                            <tr>
                                                                <th className="px-4 py-2">البند</th>
                                                                <th className="px-4 py-2">الكمية</th>
                                                                <th className="px-4 py-2">سعر الوحدة</th>
                                                                <th className="px-4 py-2">الخصم</th>
                                                                <th className="px-4 py-2">الإجمالي</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                            {inv.items.map((item) => (
                                                                <tr key={item.id}>
                                                                    <td className="px-4 py-2 font-semibold">{item.description}</td>
                                                                    <td className="px-4 py-2 tabular-nums">{item.quantity}</td>
                                                                    <td className="px-4 py-2 tabular-nums">{fmt(item.unit_amount, symbol)}</td>
                                                                    <td className="px-4 py-2 tabular-nums text-amber-700">{Number(item.discount_amount) > 0 ? fmt(item.discount_amount, symbol) : '—'}</td>
                                                                    <td className="px-4 py-2 font-bold tabular-nums">{fmt(item.line_total, symbol)}</td>
                                                                </tr>
                                                            ))}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        )}

                                        {/* Discounts */}
                                        {inv.discounts?.length > 0 && (
                                            <div className="border-b border-slate-100 dark:border-slate-800 px-4 py-2.5 space-y-1.5 bg-indigo-50/20 dark:bg-indigo-950/10">
                                                <div className="text-[11px] font-bold text-slate-500">الخصومات والمنح المطبقة</div>
                                                <div className="flex flex-wrap gap-2">
                                                    {inv.discounts.map((d) => (
                                                        <div key={d.id} className="inline-flex flex-wrap items-center gap-2 px-2.5 py-1 rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-[11px]">
                                                            <span className="font-bold">{d.title}</span>
                                                            <span className="tabular-nums text-emerald-700 font-bold">{fmt(d.calculated_amount, symbol)}</span>
                                                            <StatusBadge map={DISCOUNT_STATUS} value={d.status} />
                                                            {d.status === 'rejected' && d.rejection_reason && (
                                                                <span className="text-[10px] text-rose-600 font-semibold">({d.rejection_reason})</span>
                                                            )}
                                                            {can.revoke_discount && d.status === 'approved' && inv.status !== 'cancelled' && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        revokeDiscountForm.clearErrors();
                                                                        revokeDiscountForm.reset();
                                                                        setRevokeDiscountTarget({ discount: d, invoice: inv });
                                                                    }}
                                                                    className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border border-rose-200 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white text-[10px] font-bold transition-colors"
                                                                >
                                                                    <Ban size={10} /> عكس/إلغاء
                                                                </button>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {/* Installments */}
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800/50 border-b border-slate-100 dark:border-slate-800 text-slate-600 dark:text-slate-300">
                                                    <tr>
                                                        <th className="px-4 py-2">القسط</th>
                                                        <th className="px-4 py-2">الاستحقاق</th>
                                                        <th className="px-4 py-2">المبلغ</th>
                                                        <th className="px-4 py-2">المدفوع</th>
                                                        <th className="px-4 py-2">المتبقي</th>
                                                        <th className="px-4 py-2">الحالة</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {(inv.installments || []).length === 0 ? (
                                                        <tr><td colSpan={6} className="px-4 py-4 text-center text-slate-400">لا توجد أقساط</td></tr>
                                                    ) : (
                                                        inv.installments.map((inst) => (
                                                            <tr key={inst.id}>
                                                                <td className="px-4 py-2 font-semibold">{inst.installment_number}. {inst.title}</td>
                                                                <td className="px-4 py-2 font-mono text-slate-500">{String(inst.due_date || '').slice(0, 10)}</td>
                                                                <td className="px-4 py-2 tabular-nums">{fmt(inst.amount, symbol)}</td>
                                                                <td className="px-4 py-2 tabular-nums text-emerald-700">{fmt(inst.paid_amount, symbol)}</td>
                                                                <td className="px-4 py-2 tabular-nums text-rose-600 font-bold">{fmt(inst.remaining_amount, symbol)}</td>
                                                                <td className="px-4 py-2"><StatusBadge map={INSTALLMENT_STATUS} value={inst.status} /></td>
                                                            </tr>
                                                        ))
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                )}

                {/* TAB 2: PAYMENTS & BANK TRANSFERS */}
                {tab === 'payments' && (
                    <div className="space-y-4">
                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                                سندات القبض ({payments.length})
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs text-right">
                                    <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80">
                                        <tr>
                                            <th className="px-4 py-2.5">رقم السند</th>
                                            <th className="px-4 py-2.5">التاريخ</th>
                                            <th className="px-4 py-2.5">الطريقة / البنك</th>
                                            <th className="px-4 py-2.5">المبلغ</th>
                                            <th className="px-4 py-2.5">الحالة</th>
                                            <th className="px-4 py-2.5">طباعة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {payments.length === 0 ? (
                                            <tr><td colSpan={6} className="text-center py-8 text-slate-400">لا توجد سندات قبض مسجلة</td></tr>
                                        ) : (
                                            payments.map((p) => (
                                                <tr key={p.id}>
                                                    <td className="px-4 py-2.5 font-mono font-bold">{p.receipt_number}</td>
                                                    <td className="px-4 py-2.5 font-mono text-slate-500">{String(p.payment_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-2.5">{PAYMENT_METHODS[p.payment_method] || p.payment_method}{p.bank_name ? ` — ${p.bank_name}` : ''}</td>
                                                    <td className="px-4 py-2.5 font-bold tabular-nums text-emerald-700">{fmt(p.amount, symbol)}</td>
                                                    <td className="px-4 py-2.5"><StatusBadge map={PAYMENT_STATUS} value={p.status} /></td>
                                                    <td className="px-4 py-2.5">
                                                        <div className="inline-flex gap-1.5">
                                                            <a href={route('finance.payments.pdf', p.id)} target="_blank" rel="noreferrer" className="px-2 py-1 rounded bg-slate-50 border border-slate-200 hover:bg-slate-100 font-bold">PDF</a>
                                                            <a href={route('finance.payments.thermal', p.id)} target="_blank" rel="noreferrer" className="px-2 py-1 rounded bg-sky-50 border border-sky-200 text-sky-700 hover:bg-sky-100 font-bold">حراري</a>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                                التحويلات البنكية المرفوعة ({bankTransfers.length})
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs text-right">
                                    <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80">
                                        <tr>
                                            <th className="px-4 py-2.5">التاريخ</th>
                                            <th className="px-4 py-2.5">المبلغ</th>
                                            <th className="px-4 py-2.5">البنك</th>
                                            <th className="px-4 py-2.5">المرجع</th>
                                            <th className="px-4 py-2.5">الحالة</th>
                                            <th className="px-4 py-2.5">المراجع</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {bankTransfers.length === 0 ? (
                                            <tr><td colSpan={6} className="text-center py-8 text-slate-400">لا توجد تحويلات بنكية مرفوعة</td></tr>
                                        ) : (
                                            bankTransfers.map((tr) => (
                                                <tr key={tr.id}>
                                                    <td className="px-4 py-2.5 font-mono text-slate-500">{String(tr.transfer_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-2.5 font-bold tabular-nums">{fmt(tr.amount, symbol)}</td>
                                                    <td className="px-4 py-2.5">{tr.bank_name || '—'}</td>
                                                    <td className="px-4 py-2.5 font-mono">{tr.reference_no || '—'}</td>
                                                    <td className="px-4 py-2.5"><StatusBadge map={TRANSFER_STATUS} value={tr.status} /></td>
                                                    <td className="px-4 py-2.5">{tr.reviewed_by?.name || '—'}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* TAB 3: SPONSORSHIPS */}
                {tab === 'sponsorships' && (
                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3">الجهة المانحة</th>
                                        <th className="px-4 py-3">السنة الدراسية</th>
                                        <th className="px-4 py-3">الفاتورة</th>
                                        <th className="px-4 py-3">التغطية</th>
                                        <th className="px-4 py-3">المبلغ المكفول</th>
                                        <th className="px-4 py-3">المدفوع</th>
                                        <th className="px-4 py-3">المتبقي</th>
                                        <th className="px-4 py-3">الحالة</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {sponsorships.length === 0 ? (
                                        <tr><td colSpan={8} className="text-center py-10 text-slate-400">لا توجد كفالات جهات مانحة مسجلة لهذا الطالب</td></tr>
                                    ) : (
                                        sponsorships.map((sp) => (
                                            <tr key={sp.id}>
                                                <td className="px-4 py-3 font-bold">{sp.sponsor?.name || '—'}</td>
                                                <td className="px-4 py-3">{sp.academic_year?.name || '—'}</td>
                                                <td className="px-4 py-3 font-mono text-slate-500">{sp.invoice?.invoice_number || '—'}</td>
                                                <td className="px-4 py-3 tabular-nums font-semibold">
                                                    {sp.coverage_type === 'percentage' ? `${sp.coverage_value}%` : fmt(sp.coverage_value, symbol)}
                                                </td>
                                                <td className="px-4 py-3 tabular-nums font-bold">{fmt(sp.sponsored_amount, symbol)}</td>
                                                <td className="px-4 py-3 tabular-nums font-bold text-emerald-700">{fmt(sp.paid_amount, symbol)}</td>
                                                <td className="px-4 py-3 tabular-nums font-bold text-rose-600">{fmt(sp.remaining_amount, symbol)}</td>
                                                <td className="px-4 py-3"><StatusBadge map={SPONSORSHIP_STATUS} value={sp.status} /></td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* TAB 4: LEDGER */}
                {tab === 'ledger' && (
                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="p-3.5 border-b border-slate-200 dark:border-slate-700/80 flex flex-wrap items-end justify-between gap-3">
                            <div className="flex flex-wrap items-end gap-2.5">
                                <div>
                                    <label className={labelCls}>من تاريخ</label>
                                    <FinanceDateInput type="date" value={ledgerFrom} onChange={(e) => setLedgerFrom(e.target.value)} className={`${inputCls} text-xs`} />
                                </div>
                                <div>
                                    <label className={labelCls}>إلى تاريخ</label>
                                    <FinanceDateInput type="date" value={ledgerTo} onChange={(e) => setLedgerTo(e.target.value)} className={`${inputCls} text-xs`} />
                                </div>
                                {(ledgerFrom || ledgerTo) && (
                                    <button type="button" onClick={() => { setLedgerFrom(''); setLedgerTo(''); }} className="px-2.5 py-2 rounded-md border border-slate-200 bg-slate-100 text-xs font-bold text-slate-600">
                                        مسح
                                    </button>
                                )}
                            </div>
                            <a href={statementPdfUrl} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold">
                                <Printer size={13} /> طباعة كشف PDF
                            </a>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold">
                                    <tr>
                                        <th className="px-4 py-2.5">التاريخ</th>
                                        <th className="px-4 py-2.5">النوع</th>
                                        <th className="px-4 py-2.5">البيان</th>
                                        <th className="px-4 py-2.5">مدين (+)</th>
                                        <th className="px-4 py-2.5">دائن (-)</th>
                                        <th className="px-4 py-2.5">الرصيد التراكمي</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {filteredLedgerEntries.length === 0 ? (
                                        <tr><td colSpan={6} className="text-center py-8 text-slate-400">لا توجد قيود مطابقة</td></tr>
                                    ) : (
                                        filteredLedgerEntries.map((e) => (
                                            <tr key={e.id}>
                                                <td className="px-4 py-2 font-mono text-slate-500">{String(e.entry_date || '').slice(0, 10)}</td>
                                                <td className="px-4 py-2 font-semibold">{LEDGER_TYPES[e.entry_type] || e.entry_type}</td>
                                                <td className="px-4 py-2">{e.description}</td>
                                                <td className="px-4 py-2 text-rose-600 tabular-nums font-semibold">{Number(e.debit) > 0 ? fmt(e.debit, symbol) : '—'}</td>
                                                <td className="px-4 py-2 text-emerald-700 tabular-nums font-semibold">{Number(e.credit) > 0 ? fmt(e.credit, symbol) : '—'}</td>
                                                <td className="px-4 py-2 font-bold tabular-nums">{fmt(e.running_balance, symbol)}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>

            {/* Collect Payment Modal */}
            {showPayModal && (
                <ModalShell title="تحصيل سند قبض" subtitle={student?.user?.name} onClose={() => setShowPayModal(false)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            payForm.post(route('finance.payments.store'), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setShowPayModal(false);
                                    payForm.reset('amount', 'reference_no', 'bank_name', 'notes');
                                },
                            });
                        }}
                        className="space-y-3"
                    >
                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-2 text-xs">
                            <span>المتبقي المستحق: <strong className="text-rose-600 tabular-nums">{fmt(payQuickFillAmount, symbol)}</strong></span>
                            {payQuickFillAmount > 0 && (
                                <button type="button" onClick={() => payForm.setData('amount', payQuickFillAmount.toFixed(2))} className="px-2 py-1 rounded border border-emerald-200 bg-emerald-50 text-emerald-700 font-bold text-[11px]">
                                    تعبئة المتبقي
                                </button>
                            )}
                        </div>
                        <div>
                            <label className={labelCls}>الفاتورة المستهدفة</label>
                            <FinanceSelect value={payForm.data.invoice_id} onChange={(e) => payForm.setData('invoice_id', e.target.value)} className={inputCls}>
                                <option value="">توزيع تلقائي (الأقدم أولاً FIFO)</option>
                                {payableInvoices.map((i) => (
                                    <option key={i.id} value={i.id}>{i.invoice_number} — المتبقي {fmt(i.remaining_balance, symbol)}</option>
                                ))}
                            </FinanceSelect>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>المبلغ *</label>
                                <input required type="number" step="0.01" min="0.01" value={payForm.data.amount} onChange={(e) => payForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums font-bold`} />
                                <FieldError message={payForm.errors.amount} />
                            </div>
                            <div>
                                <label className={labelCls}>تاريخ السند *</label>
                                <FinanceDateInput required type="date" value={payForm.data.payment_date} onChange={(e) => payForm.setData('payment_date', e.target.value)} className={inputCls} />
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
                                    <option value="online">دفع إلكتروني</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className={labelCls}>رقم المرجع</label>
                                <input value={payForm.data.reference_no} onChange={(e) => payForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} />
                                <FieldError message={payForm.errors.reference_no} />
                            </div>
                        </div>
                        {(payForm.data.payment_method === 'bank_transfer' || payForm.data.payment_method === 'cheque') && (
                            <div className="space-y-1.5">
                                <label className={labelCls}>اسم البنك</label>
                                {activeBanks.length > 0 ? (
                                    <>
                                        <FinanceSelect
                                            value={manualBank ? '__custom__' : payForm.data.bank_name}
                                            onChange={(e) => {
                                                if (e.target.value === '__custom__') {
                                                    setManualBank(true);
                                                    payForm.setData('bank_name', '');
                                                } else {
                                                    setManualBank(false);
                                                    payForm.setData('bank_name', e.target.value);
                                                }
                                            }}
                                            className={inputCls}
                                        >
                                            <option value="">اختر البنك...</option>
                                            {activeBanks.map((b, i) => (
                                                <option key={i} value={b.bank_name}>{b.bank_name}{b.account_number ? ` — ${b.account_number}` : ''}</option>
                                            ))}
                                            <option value="__custom__">بنك آخر (إدخال يدوي)</option>
                                        </FinanceSelect>
                                        {manualBank && <input placeholder="اسم البنك يدوياً" value={payForm.data.bank_name} onChange={(e) => payForm.setData('bank_name', e.target.value)} className={inputCls} />}
                                    </>
                                ) : (
                                    <input placeholder="اسم البنك" value={payForm.data.bank_name} onChange={(e) => payForm.setData('bank_name', e.target.value)} className={inputCls} />
                                )}
                                <FieldError message={payForm.errors.bank_name} />
                            </div>
                        )}
                        <button type="submit" disabled={payForm.processing} className="w-full py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50">
                            {payForm.processing && <RefreshCw size={14} className="inline animate-spin ml-1" />} حفظ وإصدار سند القبض
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Add Discount Modal */}
            {discountInvoice && (
                <ModalShell title="إضافة خصم" subtitle={discountInvoice.invoice_number} onClose={() => setDiscountInvoice(null)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            discountForm.post(route('finance.invoices.discounts.store', discountInvoice.id), {
                                preserveScroll: true,
                                onSuccess: () => setDiscountInvoice(null),
                            });
                        }}
                        className="space-y-3"
                    >
                        <div>
                            <label className={labelCls}>قاعدة خصم (اختياري)</label>
                            <FinanceSelect
                                value={discountForm.data.discount_rule_id}
                                onChange={(e) => {
                                    const rule = discountRules.find((r) => String(r.id) === e.target.value);
                                    discountForm.setData({
                                        ...discountForm.data,
                                        discount_rule_id: e.target.value,
                                        title: rule ? rule.name : discountForm.data.title,
                                        type: rule ? rule.type : discountForm.data.type,
                                        value: rule ? rule.value : discountForm.data.value,
                                    });
                                }}
                                className={inputCls}
                            >
                                <option value="">خصم مخصص</option>
                                {discountRules.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>عنوان الخصم *</label>
                            <input required value={discountForm.data.title} onChange={(e) => discountForm.setData('title', e.target.value)} className={inputCls} />
                            <FieldError message={discountForm.errors.title} />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>النوع</label>
                                <FinanceSelect value={discountForm.data.type} onChange={(e) => discountForm.setData('type', e.target.value)} className={inputCls}>
                                    <option value="percentage">نسبة %</option>
                                    <option value="fixed">مبلغ ثابت</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className={labelCls}>القيمة *</label>
                                <input required type="number" step="0.01" min="0.01" value={discountForm.data.value} onChange={(e) => discountForm.setData('value', e.target.value)} className={`${inputCls} tabular-nums`} />
                                <FieldError message={discountForm.errors.value} />
                            </div>
                        </div>
                        <div>
                            <label className={labelCls}>سبب الخصم</label>
                            <textarea rows={2} value={discountForm.data.reason} onChange={(e) => discountForm.setData('reason', e.target.value)} className={inputCls} />
                        </div>
                        {can.approve_discount && (
                            <label className="flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300">
                                <input type="checkbox" checked={discountForm.data.auto_approve} onChange={(e) => discountForm.setData('auto_approve', e.target.checked)} className="rounded border-slate-300" />
                                اعتماد فوري وتطبيق مباشر على الفاتورة
                            </label>
                        )}
                        <button type="submit" disabled={discountForm.processing} className="w-full py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm disabled:opacity-50">
                            تطبيق الخصم
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Revoke Approved Discount Modal */}
            {revokeDiscountTarget && (
                <ModalShell
                    title="عكس / إلغاء خصم معتمد"
                    subtitle={`${revokeDiscountTarget.discount.title} — ${revokeDiscountTarget.invoice.invoice_number}`}
                    onClose={() => setRevokeDiscountTarget(null)}
                >
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            revokeDiscountForm.post(route('finance.discounts.revoke', revokeDiscountTarget.discount.id), {
                                preserveScroll: true,
                                onSuccess: () => setRevokeDiscountTarget(null),
                            });
                        }}
                        className="space-y-3"
                    >
                        <div className="p-2.5 rounded-md bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-xs font-semibold leading-relaxed">
                            سيتم عكس الخصم بمبلغ <strong className="tabular-nums">{fmt(revokeDiscountTarget.discount.calculated_amount, symbol)}</strong>، وإعادة رفع صافي الفاتورة والأقساط المتبقية، وتسجيل قيد مدين عكسي في دفتر الأستاذ للطالب دون إلغاء الفاتورة.
                        </div>
                        <div>
                            <label className={labelCls}>سبب العكس / الإلغاء الإلزامي *</label>
                            <textarea
                                required
                                rows={3}
                                placeholder="مثال: عدم الالتزام بالسداد خلال مهلة السداد المبكر..."
                                value={revokeDiscountForm.data.reason}
                                onChange={(e) => revokeDiscountForm.setData('reason', e.target.value)}
                                className={inputCls}
                            />
                            <FieldError message={revokeDiscountForm.errors.reason} />
                        </div>
                        <button
                            type="submit"
                            disabled={revokeDiscountForm.processing}
                            className="w-full py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50"
                        >
                            {revokeDiscountForm.processing && <RefreshCw size={14} className="inline animate-spin ml-1" />} تأكيد عكس الخصم المعتمد
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Cancel Invoice Modal */}
            {cancelInvoiceTarget && (
                <ModalShell title="إلغاء فاتورة" subtitle={cancelInvoiceTarget.invoice_number} onClose={() => setCancelInvoiceTarget(null)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            cancelForm.post(route('finance.invoices.cancel', cancelInvoiceTarget.id), {
                                preserveScroll: true,
                                onSuccess: () => setCancelInvoiceTarget(null),
                            });
                        }}
                        className="space-y-3"
                    >
                        <div className="p-2.5 rounded-md bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                            سيتم إلغاء الفاتورة وعكس قيدها المحاسبي في دفتر الأستاذ للطالب. لا يمكن التراجع عن هذا الإجراء.
                        </div>
                        <div>
                            <label className={labelCls}>سبب الإلغاء الإلزامي *</label>
                            <textarea required rows={3} value={cancelForm.data.cancel_reason} onChange={(e) => cancelForm.setData('cancel_reason', e.target.value)} className={inputCls} />
                            <FieldError message={cancelForm.errors.cancel_reason} />
                        </div>
                        <button type="submit" disabled={cancelForm.processing} className="w-full py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50">
                            تأكيد إلغاء الفاتورة
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Hold Override Modal */}
            {showOverrideModal && enrollment && (
                <ModalShell title="منح استثناء فك الحجب المالي" subtitle={student?.user?.name} onClose={() => setShowOverrideModal(false)}>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            overrideForm.post(route('finance.enrollments.override.grant', enrollment.id), {
                                preserveScroll: true,
                                onSuccess: () => setShowOverrideModal(false),
                            });
                        }}
                        className="space-y-3"
                    >
                        <div>
                            <label className={labelCls}>سبب فك الحجب الاستثنائي *</label>
                            <textarea required rows={3} value={overrideForm.data.financial_block_override_reason} onChange={(e) => overrideForm.setData('financial_block_override_reason', e.target.value)} className={inputCls} />
                            <FieldError message={overrideForm.errors.financial_block_override_reason} />
                        </div>
                        <div>
                            <label className={labelCls}>صالح حتى تاريخ (اتركه فارغاً للاستثناء الدائم)</label>
                            <FinanceDateInput type="date" value={overrideForm.data.financial_block_override_until} onChange={(e) => overrideForm.setData('financial_block_override_until', e.target.value)} className={inputCls} />
                        </div>
                        <button type="submit" disabled={overrideForm.processing} className="w-full py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50">
                            اعتماد الاستثناء
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Confirm Revoke Override Modal */}
            {showRevokeConfirm && enrollment && (
                <ModalShell title="تأكيد إلغاء استثناء فك الحجب" subtitle={student?.user?.name} onClose={() => setShowRevokeConfirm(false)}>
                    <div className="space-y-4">
                        <p className="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                            هل أنت متأكد من إلغاء استثناء فك الحجب المالي لهذا الطالب؟ ستتم إعادة تقييم حالة الحجب فوراً بناءً على الرصيد المتبقي.
                        </p>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => router.delete(route('finance.enrollments.override.revoke', enrollment.id), {
                                    preserveScroll: true,
                                    onSuccess: () => setShowRevokeConfirm(false),
                                })}
                                className="flex-1 py-2 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs"
                            >
                                تأكيد الإلغاء
                            </button>
                            <button type="button" onClick={() => setShowRevokeConfirm(false)} className="flex-1 py-2 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs">
                                تراجع
                            </button>
                        </div>
                    </div>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
