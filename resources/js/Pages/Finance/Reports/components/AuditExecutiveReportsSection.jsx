import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Ban,
    Building2,
    Download,
    FileSpreadsheet,
    Search,
    ShieldAlert,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';
import FinanceExcelButton from '@/Components/Finance/FinanceExcelButton';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const METHOD_LABELS = {
    cash: 'نقدي',
    bank_transfer: 'تحويل بنكي',
    pos_card: 'بطاقة / POS',
    cheque: 'شيك',
    online: 'إلكتروني',
};

const DIR_LABELS = {
    payment: 'قبض',
    refund: 'استرداد',
    credit_note: 'إشعار دائن',
};

const PAYMENT_STATUS_LABELS = {
    draft: 'مسودة',
    posted: 'مرحّل',
    voided: 'ملغى',
};

const TRANSFER_TYPE_LABELS = {
    remaining_fees: 'تحويل رسوم متبقية',
    paid_amount: 'تحويل مبلغ مدفوع',
};

const REVIEW_META = {
    unreviewed: {
        label: 'غير مراجع',
        cls: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    },
    reviewed: {
        label: 'مراجع',
        cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
    },
    flagged: {
        label: 'معلّم',
        cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
    },
};

const HOLD_STATUS_META = {
    blocked: {
        label: 'محجوب حالياً',
        cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60',
    },
    active_override: {
        label: 'استثناء ساري',
        cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
    },
    expired_override: {
        label: 'استثناء منتهي',
        cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
    },
};

const KpiCard = ({ label, value, sub, tone = 'default' }) => {
    const toneClasses = {
        default: 'text-slate-900 dark:text-white',
        emerald: 'text-emerald-700 dark:text-emerald-400',
        rose: 'text-rose-700 dark:text-rose-400',
        amber: 'text-amber-700 dark:text-amber-400',
        indigo: 'text-indigo-700 dark:text-indigo-400',
    };
    return (
        <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
            <div className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">{label}</div>
            <div className={`text-lg font-extrabold tabular-nums ${toneClasses[tone] || toneClasses.default}`}>{value}</div>
            {sub && <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{sub}</div>}
        </div>
    );
};

const ExportButtons = ({ reportKey, csvUrl, pdfUrl, branchId }) => (
    <div className="flex items-center gap-2">
        <FinanceExcelButton
            reportKey={reportKey}
            csvUrl={csvUrl}
            branchId={branchId}
        />
        <a
            href={pdfUrl}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 border border-slate-900 dark:border-slate-100 hover:bg-slate-800 dark:hover:bg-white transition-colors"
        >
            <Download size={14} />
            <span>PDF</span>
        </a>
    </div>
);

const buildQuery = (params) => {
    const clean = {};
    Object.entries(params).forEach(([k, v]) => {
        if (v !== undefined && v !== null && String(v).trim() !== '') {
            clean[k] = v;
        }
    });
    return clean;
};

export default function AuditExecutiveReportsSection({
    tab,
    canSwitchBranches = false,
    branchesComparisonReport = null,
    voidedRefundsReport = null,
    transfersReport = null,
    financialHoldsReport = null,
    academicYears = [],
    grades = [],
    divisions = [],
    collectors = [],
    filters = {},
    symbol = 'ريال',
    onApplyFilter,
}) {
    const [search, setSearch] = useState('');

    const yearQuery = { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id };

    const filteredVoidedRows = useMemo(() => {
        const rows = voidedRefundsReport?.rows || [];
        const q = search.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter(
            (r) =>
                (r.receipt_number || '').toLowerCase().includes(q) ||
                (r.student_name || '').toLowerCase().includes(q) ||
                (r.student_number || '').toLowerCase().includes(q) ||
                (r.void_reason || '').toLowerCase().includes(q)
        );
    }, [voidedRefundsReport, search]);

    const filteredTransferRows = useMemo(() => {
        const rows = transfersReport?.rows || [];
        const q = search.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter(
            (r) =>
                (r.voucher_number || '').toLowerCase().includes(q) ||
                (r.source_student_name || '').toLowerCase().includes(q) ||
                (r.target_student_name || '').toLowerCase().includes(q) ||
                (r.source_invoice_number || '').toLowerCase().includes(q) ||
                (r.target_invoice_number || '').toLowerCase().includes(q) ||
                (r.reason || '').toLowerCase().includes(q)
        );
    }, [transfersReport, search]);

    const filteredHoldRows = useMemo(() => {
        const rows = financialHoldsReport?.rows || [];
        const q = search.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter(
            (r) =>
                (r.student_name || '').toLowerCase().includes(q) ||
                (r.student_number || '').toLowerCase().includes(q) ||
                (r.parent_name || '').toLowerCase().includes(q) ||
                (r.parent_phone || '').toLowerCase().includes(q) ||
                (r.override_reason || '').toLowerCase().includes(q)
        );
    }, [financialHoldsReport, search]);

    // ── 1. مقارنة الفروع التنفيذي ──
    if (tab === 'branches_comparison' && canSwitchBranches) {
        const gt = branchesComparisonReport?.grand_totals || {};
        const rows = branchesComparisonReport?.branches || [];
        const q = buildQuery({ academic_year_id: filters.academic_year_id });

        return (
            <div className="space-y-4">
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex flex-wrap items-end justify-between gap-3">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-200 pb-2">
                            <Building2 size={15} className="text-slate-500" />
                            <span>مقارنة الفروع التنفيذي</span>
                            {branchesComparisonReport?.academic_year_name && (
                                <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                    مطابقة: {branchesComparisonReport.academic_year_name}
                                </span>
                            )}
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">السنة الدراسية (مطابقة بالاسم)</label>
                            <FinanceSelect
                                value={filters.academic_year_id || ''}
                                onChange={(e) => onApplyFilter('academic_year_id', e.target.value)}
                                className="px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-200"
                            >
                                <option value="">جميع الأعوام</option>
                                {academicYears.map((y) => (
                                    <option key={y.id} value={y.id}>{y.name}</option>
                                ))}
                            </FinanceSelect>
                        </div>
                    </div>
                    <ExportButtons
                        reportKey="branches-comparison"
                        csvUrl={route('finance.reports.branches-comparison.csv', q)}
                        pdfUrl={route('finance.reports.branches-comparison.pdf', q)}
                        branchId={filters.branch_id}
                    />
                </div>

                <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
                    <KpiCard label="إجمالي المفوتر الصافي" value={fmt(gt.total_billed, symbol)} />
                    <KpiCard label="إجمالي الخصومات" value={fmt(gt.total_discounts, symbol)} tone="indigo" />
                    <KpiCard label="إجمالي المحصّل" value={fmt(gt.total_collected, symbol)} sub={`نسبة التحصيل: ${Number(gt.collection_rate || 0).toFixed(1)}%`} tone="emerald" />
                    <KpiCard label="إجمالي المتبقي" value={fmt(gt.total_remaining, symbol)} tone="amber" />
                    <KpiCard label="إجمالي المتأخر" value={fmt(gt.total_overdue, symbol)} tone="rose" />
                    <KpiCard label="طلاب محجوبون" value={Number(gt.blocked_students_count || 0)} sub={`تحويلات: ${gt.pending_transfers_count || 0} | خصومات: ${gt.pending_discounts_count || 0}`} tone="rose" />
                </div>

                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-3 py-2.5 font-bold">الفرع</th>
                                    <th className="px-3 py-2.5 font-bold">السنة المطابقة</th>
                                    <th className="px-3 py-2.5 font-bold">المفوتر الصافي</th>
                                    <th className="px-3 py-2.5 font-bold">الخصومات</th>
                                    <th className="px-3 py-2.5 font-bold">المحصّل</th>
                                    <th className="px-3 py-2.5 font-bold">المتبقي</th>
                                    <th className="px-3 py-2.5 font-bold">المتأخر</th>
                                    <th className="px-3 py-2.5 font-bold">نسبة التحصيل</th>
                                    <th className="px-3 py-2.5 font-bold">محجوبون</th>
                                    <th className="px-3 py-2.5 font-bold">معلّقات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.length === 0 ? (
                                    <tr>
                                        <td colSpan={10} className="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                            لا توجد فروع نشطة لعرض المقارنة.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((row) => (
                                        <tr key={row.branch_id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                            <td className="px-3 py-2.5 font-bold text-slate-900 dark:text-white">{row.branch_name}</td>
                                            <td className="px-3 py-2.5">
                                                <span className={`inline-flex px-2 py-0.5 rounded text-[11px] font-semibold border ${
                                                    row.year_matched
                                                        ? 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'
                                                        : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60'
                                                }`}>
                                                    {row.academic_year_name}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5 tabular-nums font-semibold">{fmt(row.total_billed, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-indigo-700 dark:text-indigo-300">{fmt(row.total_discounts, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-emerald-700 dark:text-emerald-400 font-semibold">{fmt(row.total_collected, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-amber-700 dark:text-amber-400">{fmt(row.total_remaining, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-rose-700 dark:text-rose-400 font-semibold">{fmt(row.total_overdue, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums">
                                                <div className="flex items-center gap-2">
                                                    <div className="w-14 h-1.5 bg-slate-100 dark:bg-slate-800 rounded overflow-hidden">
                                                        <div
                                                            className="h-full bg-emerald-600"
                                                            style={{ width: `${Math.min(100, Math.max(0, Number(row.collection_rate || 0)))}%` }}
                                                        />
                                                    </div>
                                                    <span className="font-bold">{Number(row.collection_rate || 0).toFixed(1)}%</span>
                                                </div>
                                            </td>
                                            <td className="px-3 py-2.5 tabular-nums font-bold text-rose-600 dark:text-rose-400">{row.blocked_students_count}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-[11px] text-slate-600 dark:text-slate-300">
                                                تحويلات: {row.pending_transfers_count} / خصومات: {row.pending_discounts_count}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            {rows.length > 0 && (
                                <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 font-extrabold">
                                    <tr>
                                        <td colSpan={2} className="px-3 py-2.5 text-slate-900 dark:text-white">الإجمالي الكلي</td>
                                        <td className="px-3 py-2.5 tabular-nums">{fmt(gt.total_billed, symbol)}</td>
                                        <td className="px-3 py-2.5 tabular-nums text-indigo-700 dark:text-indigo-300">{fmt(gt.total_discounts, symbol)}</td>
                                        <td className="px-3 py-2.5 tabular-nums text-emerald-700 dark:text-emerald-400">{fmt(gt.total_collected, symbol)}</td>
                                        <td className="px-3 py-2.5 tabular-nums text-amber-700 dark:text-amber-400">{fmt(gt.total_remaining, symbol)}</td>
                                        <td className="px-3 py-2.5 tabular-nums text-rose-700 dark:text-rose-400">{fmt(gt.total_overdue, symbol)}</td>
                                        <td className="px-3 py-2.5 tabular-nums">{Number(gt.collection_rate || 0).toFixed(1)}%</td>
                                        <td className="px-3 py-2.5 tabular-nums text-rose-600 dark:text-rose-400">{gt.blocked_students_count || 0}</td>
                                        <td className="px-3 py-2.5 tabular-nums text-[11px]">
                                            تحويلات: {gt.pending_transfers_count || 0} / خصومات: {gt.pending_discounts_count || 0}
                                        </td>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </div>
            </div>
        );
    }

    // ── 2. السندات الملغاة والمستردات ──
    if (tab === 'voided_refunds') {
        const s = voidedRefundsReport?.summary || {};
        const q = buildQuery({
            ...yearQuery,
            from_date: filters.from_date,
            to_date: filters.to_date,
            audit_record_type: filters.audit_record_type,
            payment_method: filters.payment_method,
            received_by: filters.received_by,
        });

        return (
            <div className="space-y-4">
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 text-xs font-bold text-slate-800 dark:text-slate-100">
                            <Ban size={15} className="text-rose-600" />
                            <span>فلاتر السندات الملغاة والمستردات</span>
                        </div>
                        <ExportButtons
                            reportKey="voided-refunds"
                            csvUrl={route('finance.reports.voided-refunds.csv', q)}
                            pdfUrl={route('finance.reports.voided-refunds.pdf', q)}
                            branchId={filters.branch_id}
                        />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">نوع السجل</label>
                            <FinanceSelect
                                value={filters.audit_record_type || 'all'}
                                onChange={(e) => onApplyFilter('audit_record_type', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            >
                                <option value="all">الكل (ملغاة + مستردات)</option>
                                <option value="voided">السندات الملغاة فقط</option>
                                <option value="refund">المستردات فقط</option>
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">من تاريخ</label>
                            <FinanceDateInput
                                type="date"
                                value={filters.from_date || ''}
                                onChange={(e) => onApplyFilter('from_date', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            />
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">إلى تاريخ</label>
                            <FinanceDateInput
                                type="date"
                                value={filters.to_date || ''}
                                onChange={(e) => onApplyFilter('to_date', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            />
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">طريقة الدفع</label>
                            <FinanceSelect
                                value={filters.payment_method || ''}
                                onChange={(e) => onApplyFilter('payment_method', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            >
                                <option value="">الكل</option>
                                {Object.entries(METHOD_LABELS).map(([k, v]) => (
                                    <option key={k} value={k}>{v}</option>
                                ))}
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">المحصّل</label>
                            <FinanceSelect
                                value={filters.received_by || ''}
                                onChange={(e) => onApplyFilter('received_by', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            >
                                <option value="">الكل</option>
                                {collectors.map((c) => (
                                    <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">بحث سريع</label>
                            <div className="relative">
                                <Search size={13} className="absolute right-2.5 top-2 text-slate-400" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="رقم السند / الطالب / السبب"
                                    className="w-full pr-8 pl-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <KpiCard label="إجمالي السجلات" value={Number(s.total_count || 0)} />
                    <KpiCard label="السندات الملغاة" value={fmt(s.voided_amount, symbol)} sub={`العدد: ${s.voided_count || 0}`} tone="rose" />
                    <KpiCard label="المستردات السارية" value={fmt(s.refund_amount, symbol)} sub={`العدد: ${s.refund_count || 0}`} tone="amber" />
                    <KpiCard label="إجمالي الأثر الرقابي" value={fmt(s.total_impact_amount, symbol)} tone="indigo" />
                </div>

                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-3 py-2.5 font-bold">رقم السند</th>
                                    <th className="px-3 py-2.5 font-bold">الطالب</th>
                                    <th className="px-3 py-2.5 font-bold">النوع</th>
                                    <th className="px-3 py-2.5 font-bold">الحالة</th>
                                    <th className="px-3 py-2.5 font-bold">طريقة الدفع</th>
                                    <th className="px-3 py-2.5 font-bold">المبلغ</th>
                                    <th className="px-3 py-2.5 font-bold">التاريخ</th>
                                    <th className="px-3 py-2.5 font-bold">المحصّل</th>
                                    <th className="px-3 py-2.5 font-bold">ألغي بواسطة</th>
                                    <th className="px-3 py-2.5 font-bold">السبب / الملاحظات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {filteredVoidedRows.length === 0 ? (
                                    <tr>
                                        <td colSpan={10} className="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                            لا توجد سندات ملغاة أو مستردات مطابقة للفلاتر الحالية.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredVoidedRows.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                            <td className="px-3 py-2.5 font-mono font-bold text-slate-900 dark:text-white">{row.receipt_number}</td>
                                            <td className="px-3 py-2.5">
                                                {row.student_id ? (
                                                    <Link href={route('finance.students.show', row.student_id)} className="font-semibold text-indigo-700 dark:text-indigo-400 hover:underline">
                                                        {row.student_name}
                                                    </Link>
                                                ) : (
                                                    <span>{row.student_name}</span>
                                                )}
                                                <div className="text-[10px] text-slate-400 tabular-nums">{row.student_number}</div>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <span className={`inline-flex px-2 py-0.5 rounded text-[10px] font-bold border ${
                                                    row.direction === 'refund'
                                                        ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60'
                                                        : 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'
                                                }`}>
                                                    {DIR_LABELS[row.direction] || row.direction}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <span className={`inline-flex px-2 py-0.5 rounded text-[10px] font-bold border ${
                                                    row.status === 'voided'
                                                        ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'
                                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60'
                                                }`}>
                                                    {PAYMENT_STATUS_LABELS[row.status] || row.status}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5">{METHOD_LABELS[row.payment_method] || row.payment_method}</td>
                                            <td className="px-3 py-2.5 tabular-nums font-bold text-slate-900 dark:text-white">{fmt(row.amount, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums">{row.payment_date}</td>
                                            <td className="px-3 py-2.5">{row.received_by_name}</td>
                                            <td className="px-3 py-2.5">
                                                <div>{row.voided_by_name}</div>
                                                {row.voided_at !== '—' && <div className="text-[10px] text-slate-400 tabular-nums">{row.voided_at}</div>}
                                            </td>
                                            <td className="px-3 py-2.5 max-w-[220px] text-slate-600 dark:text-slate-300">
                                                {row.void_reason || row.notes || '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        );
    }

    // ── 3. تقرير سندات التحويل ──
    if (tab === 'transfers_report') {
        const s = transfersReport?.summary || {};
        const q = buildQuery({
            ...yearQuery,
            from_date: filters.from_date,
            to_date: filters.to_date,
            transfer_type: filters.transfer_type,
            transfer_status: filters.transfer_status,
            transfer_review_status: filters.transfer_review_status,
        });

        return (
            <div className="space-y-4">
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 text-xs font-bold text-slate-800 dark:text-slate-100">
                            <ArrowLeftRight size={15} className="text-indigo-600" />
                            <span>فلاتر سندات التحويل</span>
                        </div>
                        <ExportButtons
                            reportKey="transfers"
                            csvUrl={route('finance.reports.transfers.csv', q)}
                            pdfUrl={route('finance.reports.transfers.pdf', q)}
                            branchId={filters.branch_id}
                        />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">نوع التحويل</label>
                            <FinanceSelect
                                value={filters.transfer_type || 'all'}
                                onChange={(e) => onApplyFilter('transfer_type', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            >
                                <option value="all">الكل</option>
                                <option value="remaining_fees">تحويل رسوم متبقية</option>
                                <option value="paid_amount">تحويل مبلغ مدفوع</option>
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">الحالة</label>
                            <FinanceSelect
                                value={filters.transfer_status || 'all'}
                                onChange={(e) => onApplyFilter('transfer_status', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            >
                                <option value="all">الكل</option>
                                <option value="posted">مرحّل</option>
                                <option value="reversed">معكوس</option>
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">حالة المراجعة</label>
                            <FinanceSelect
                                value={filters.transfer_review_status || 'all'}
                                onChange={(e) => onApplyFilter('transfer_review_status', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            >
                                <option value="all">الكل</option>
                                <option value="unreviewed">غير مراجع</option>
                                <option value="reviewed">مراجع</option>
                                <option value="flagged">معلّم</option>
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">من تاريخ</label>
                            <FinanceDateInput
                                type="date"
                                value={filters.from_date || ''}
                                onChange={(e) => onApplyFilter('from_date', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            />
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">إلى تاريخ</label>
                            <FinanceDateInput
                                type="date"
                                value={filters.to_date || ''}
                                onChange={(e) => onApplyFilter('to_date', e.target.value)}
                                className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            />
                        </div>
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-500 mb-1">بحث سريع</label>
                            <div className="relative">
                                <Search size={13} className="absolute right-2.5 top-2 text-slate-400" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="رقم السند / الطالب / الفاتورة"
                                    className="w-full pr-8 pl-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <KpiCard label="تحويل رسوم متبقية (مرحّل)" value={fmt(s.remaining_fees_amount, symbol)} sub={`العدد: ${s.remaining_fees_count || 0}`} tone="indigo" />
                    <KpiCard label="تحويل مبالغ مدفوعة (مرحّل)" value={fmt(s.paid_amount_total, symbol)} sub={`العدد: ${s.paid_amount_count || 0}`} tone="emerald" />
                    <KpiCard label="السندات المعكوسة" value={Number(s.reversed_count || 0)} sub={`من أصل ${s.total_count || 0}`} tone="rose" />
                    <KpiCard label="غير مراجعة / معلّمة" value={`${s.unreviewed_count || 0} / ${s.flagged_count || 0}`} tone="amber" />
                </div>

                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-3 py-2.5 font-bold">رقم السند</th>
                                    <th className="px-3 py-2.5 font-bold">النوع</th>
                                    <th className="px-3 py-2.5 font-bold">التاريخ</th>
                                    <th className="px-3 py-2.5 font-bold">من (الطالب / الفاتورة)</th>
                                    <th className="px-3 py-2.5 font-bold">إلى (الطالب / الفاتورة)</th>
                                    <th className="px-3 py-2.5 font-bold">المبلغ</th>
                                    <th className="px-3 py-2.5 font-bold">الحالة</th>
                                    <th className="px-3 py-2.5 font-bold">المراجعة</th>
                                    <th className="px-3 py-2.5 font-bold">المنشئ / المراجع</th>
                                    <th className="px-3 py-2.5 font-bold">السبب</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {filteredTransferRows.length === 0 ? (
                                    <tr>
                                        <td colSpan={10} className="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                            لا توجد سندات تحويل مطابقة للفلاتر الحالية.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredTransferRows.map((row) => {
                                        const rm = REVIEW_META[row.review_status] || REVIEW_META.unreviewed;
                                        return (
                                            <tr key={row.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                                <td className="px-3 py-2.5 font-mono font-bold text-slate-900 dark:text-white">{row.voucher_number}</td>
                                                <td className="px-3 py-2.5">{TRANSFER_TYPE_LABELS[row.transfer_type] || row.transfer_type}</td>
                                                <td className="px-3 py-2.5 tabular-nums">{row.transfer_date}</td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-semibold text-slate-800 dark:text-slate-200">{row.source_student_name}</div>
                                                    <div className="text-[10px] text-slate-400 tabular-nums">{row.source_invoice_number}</div>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-semibold text-slate-800 dark:text-slate-200">{row.target_student_name}</div>
                                                    <div className="text-[10px] text-slate-400 tabular-nums">{row.target_invoice_number}</div>
                                                </td>
                                                <td className="px-3 py-2.5 tabular-nums font-bold text-slate-900 dark:text-white">{fmt(row.amount, symbol)}</td>
                                                <td className="px-3 py-2.5">
                                                    <span className={`inline-flex px-2 py-0.5 rounded text-[10px] font-bold border ${
                                                        row.status === 'reversed'
                                                            ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'
                                                            : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60'
                                                    }`}>
                                                        {row.status === 'reversed' ? 'معكوس' : 'مرحّل'}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <span className={`inline-flex px-2 py-0.5 rounded text-[10px] font-bold border ${rm.cls}`}>
                                                        {rm.label}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-2.5 text-[11px]">
                                                    <div>{row.created_by_name}</div>
                                                    <div className="text-slate-400">{row.reviewed_by_name}</div>
                                                </td>
                                                <td className="px-3 py-2.5 max-w-[200px] text-slate-600 dark:text-slate-300">
                                                    {row.status === 'reversed' && row.reversal_reason
                                                        ? `عكس: ${row.reversal_reason}`
                                                        : (row.reason || '—')}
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
        );
    }

    // ── 4. الحجب المالي والاستثناءات ──
    const hs = financialHoldsReport?.summary || {};
    const hq = buildQuery({
        ...yearQuery,
        grade_id: filters.grade_id,
        division_id: filters.division_id,
        hold_status: filters.hold_status,
    });

    return (
        <div className="space-y-4">
            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2 text-xs font-bold text-slate-800 dark:text-slate-100">
                        <ShieldAlert size={15} className="text-amber-600" />
                        <span>فلاتر الحجب المالي والاستثناءات</span>
                    </div>
                    <ExportButtons
                        reportKey="financial-holds"
                        csvUrl={route('finance.reports.financial-holds.csv', hq)}
                        pdfUrl={route('finance.reports.financial-holds.pdf', hq)}
                        branchId={filters.branch_id}
                    />
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 mb-1">حالة الحجب</label>
                        <FinanceSelect
                            value={filters.hold_status || 'all'}
                            onChange={(e) => onApplyFilter('hold_status', e.target.value)}
                            className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                        >
                            <option value="all">الكل</option>
                            <option value="blocked">محجوب حالياً</option>
                            <option value="active_override">استثناء ساري</option>
                            <option value="expired_override">استثناء منتهي</option>
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 mb-1">السنة الدراسية</label>
                        <FinanceSelect
                            value={filters.academic_year_id || ''}
                            onChange={(e) => onApplyFilter('academic_year_id', e.target.value)}
                            className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                        >
                            <option value="">الكل</option>
                            {academicYears.map((y) => (
                                <option key={y.id} value={y.id}>{y.name}</option>
                            ))}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 mb-1">الصف الدراسي</label>
                        <FinanceSelect
                            value={filters.grade_id || ''}
                            onChange={(e) => onApplyFilter('grade_id', e.target.value)}
                            className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                        >
                            <option value="">الكل</option>
                            {grades.map((g) => (
                                <option key={g.id} value={g.id}>{g.name}</option>
                            ))}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 mb-1">الشعبة</label>
                        <FinanceSelect
                            value={filters.division_id || ''}
                            onChange={(e) => onApplyFilter('division_id', e.target.value)}
                            className="w-full px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                        >
                            <option value="">الكل</option>
                            {divisions.map((d) => (
                                <option key={d.id} value={d.id}>{d.name}</option>
                            ))}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 mb-1">بحث سريع</label>
                        <div className="relative">
                            <Search size={13} className="absolute right-2.5 top-2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="الطالب / ولي الأمر / السبب"
                                className="w-full pr-8 pl-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
                <KpiCard label="محجوبون حالياً" value={Number(hs.blocked_count || 0)} tone="rose" />
                <KpiCard label="استثناءات سارية" value={Number(hs.active_override_count || 0)} tone="emerald" />
                <KpiCard label="استثناءات منتهية" value={Number(hs.expired_override_count || 0)} tone="amber" />
                <KpiCard label="إجمالي المتأخر" value={fmt(hs.total_overdue_amount, symbol)} tone="rose" />
                <KpiCard label="إجمالي المتبقي الكلي" value={fmt(hs.total_remaining_balance, symbol)} tone="indigo" />
            </div>

            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-xs text-right">
                        <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-slate-600 dark:text-slate-300">
                            <tr>
                                <th className="px-3 py-2.5 font-bold">الطالب</th>
                                <th className="px-3 py-2.5 font-bold">الصف / الشعبة</th>
                                <th className="px-3 py-2.5 font-bold">ولي الأمر / الجوال</th>
                                <th className="px-3 py-2.5 font-bold">الحالة</th>
                                <th className="px-3 py-2.5 font-bold">المتأخر</th>
                                <th className="px-3 py-2.5 font-bold">المتبقي الكلي</th>
                                <th className="px-3 py-2.5 font-bold">مانح الاستثناء</th>
                                <th className="px-3 py-2.5 font-bold">ينتهي في</th>
                                <th className="px-3 py-2.5 font-bold">سبب الاستثناء</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {filteredHoldRows.length === 0 ? (
                                <tr>
                                    <td colSpan={9} className="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                        لا توجد حالات حجب مالي أو استثناءات مطابقة للفلاتر الحالية.
                                    </td>
                                </tr>
                            ) : (
                                filteredHoldRows.map((row) => {
                                    const hm = HOLD_STATUS_META[row.hold_status] || HOLD_STATUS_META.blocked;
                                    return (
                                        <tr key={row.enrollment_id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                            <td className="px-3 py-2.5">
                                                <Link href={route('finance.students.show', row.student_id)} className="font-bold text-indigo-700 dark:text-indigo-400 hover:underline">
                                                    {row.student_name}
                                                </Link>
                                                <div className="text-[10px] text-slate-400 tabular-nums">{row.student_number}</div>
                                            </td>
                                            <td className="px-3 py-2.5">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-3 py-2.5">
                                                <div>{row.parent_name}</div>
                                                {row.parent_phone && <div className="text-[10px] text-slate-400 tabular-nums" dir="ltr">{row.parent_phone}</div>}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <span className={`inline-flex px-2 py-0.5 rounded text-[10px] font-bold border ${hm.cls}`}>
                                                    {hm.label}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5 tabular-nums font-bold text-rose-700 dark:text-rose-400">{fmt(row.overdue_amount, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums">{fmt(row.remaining_balance, symbol)}</td>
                                            <td className="px-3 py-2.5">{row.override_by_name}</td>
                                            <td className="px-3 py-2.5 tabular-nums">{row.override_until}</td>
                                            <td className="px-3 py-2.5 max-w-[200px] text-slate-600 dark:text-slate-300">{row.override_reason || '—'}</td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
