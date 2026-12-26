import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileSpreadsheet,
    Layers,
    Percent,
    PieChart,
    Printer,
    Search,
    Users,
    UserX,
    X,
    XCircle,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';
import FinanceExcelButton from '@/Components/Finance/FinanceExcelButton';

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const STATUS_META = {
    approved: {
        label: 'معتمد',
        cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60',
        Icon: CheckCircle2,
    },
    pending: {
        label: 'بانتظار الاعتماد',
        cls: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60',
        Icon: Clock,
    },
    rejected: {
        label: 'مرفوض / ملغى',
        cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60',
        Icon: XCircle,
    },
};

const VARIANCE_BADGE = {
    none: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60',
    cap_applied: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800/60',
    rate_mismatch: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60',
    rate_and_amount: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60',
    over_discounted: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60',
    under_discounted: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60',
};

const HEADER_META = {
    discounts: {
        title: 'كشف التخفيضات الشامل',
        subtitle: 'ملخص وتفاصيل جميع الخصومات المعتمدة والمعلقة والمرفوضة مع أسبابها ومعتمديها.',
        Icon: Percent,
        excelKey: 'discounts',
        csvRoute: 'finance.reports.discounts.csv',
        pdfRoute: 'finance.reports.discounts.pdf',
    },
    discounts_summary: {
        title: 'كشف التخفيضات مختصر',
        subtitle: 'ملخص تنفيذي مجمّع حسب الصف الدراسي ولكل طالب مع فصل المبالغ المقطوعة عن النسب.',
        Icon: FileSpreadsheet,
        excelKey: 'discounts-summary',
        csvRoute: 'finance.reports.discounts-summary.csv',
        pdfRoute: 'finance.reports.discounts-summary.pdf',
    },
    discounts_fixed: {
        title: 'كشف تفصيلي بتخفيضات المبالغ المقطوعة',
        subtitle: 'جميع الخصومات المسجّلة كمبلغ ثابت (مقطوع) مع النسبة المكافئة من الفاتورة.',
        Icon: Banknote,
        excelKey: 'discounts-fixed',
        csvRoute: 'finance.reports.discounts-fixed.csv',
        pdfRoute: 'finance.reports.discounts-fixed.pdf',
    },
    discounts_percentage: {
        title: 'كشف تفصيلي بالتخفيضات حسب النسب',
        subtitle: 'توزيع شرائح النسب المئوية (مثل 10%، 25%، 50%) والتفاصيل لكل طالب.',
        Icon: Percent,
        excelKey: 'discounts-percentage',
        csvRoute: 'finance.reports.discounts-percentage.csv',
        pdfRoute: 'finance.reports.discounts-percentage.pdf',
    },
    discounts_variances: {
        title: 'كشف فوارق تخفيضات النسب (رقابي)',
        subtitle: 'مقارنة الخصم النسبي النظري المتوقع مع المبلغ الفعلي المسجّل واكتشاف اختلافات النسب والسقوف.',
        Icon: AlertTriangle,
        excelKey: 'discounts-variances',
        csvRoute: 'finance.reports.discounts-variances.csv',
        pdfRoute: 'finance.reports.discounts-variances.pdf',
    },
    discounts_digest_summary: {
        title: 'خلاصة التخفيضات مختصر',
        subtitle: 'نظرة تنفيذية حسب تصنيف الخصم والحالة والنوع مع نسبة تغطية الطلاب من إجمالي الفواتير.',
        Icon: PieChart,
        excelKey: 'discounts-digest-summary',
        csvRoute: 'finance.reports.discounts-digest-summary.csv',
        pdfRoute: 'finance.reports.discounts-digest-summary.pdf',
    },
    discounts_digest_detailed: {
        title: 'خلاصة التخفيضات تفصيلي',
        subtitle: 'توزيع التخفيضات عبر الصفوف والشعب وتقاطع قواعد الخصم مع الصفوف الدراسية.',
        Icon: Layers,
        excelKey: 'discounts-digest-detailed',
        csvRoute: 'finance.reports.discounts-digest-detailed.csv',
        pdfRoute: 'finance.reports.discounts-digest-detailed.pdf',
    },
    students_without_discounts: {
        title: 'الطلاب الذين ليس لديهم تخفيضات',
        subtitle: 'كشف بالطلاب المفوترين الذين لا يوجد لهم أي تخفيض معتمد مع تمييز أصحاب الطلبات المعلقة.',
        Icon: UserX,
        excelKey: 'students-without-discounts',
        csvRoute: 'finance.reports.students-without-discounts.csv',
        pdfRoute: 'finance.reports.students-without-discounts.pdf',
    },
};

function StatusBadge({ status, rejectionReason }) {
    const st = STATUS_META[status] || STATUS_META.pending;
    const StIcon = st.Icon;
    return (
        <div>
            <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[10px] font-semibold ${st.cls}`}>
                <StIcon size={11} />
                {st.label}
            </span>
            {rejectionReason && (
                <div className="text-[10px] text-rose-500 max-w-[140px] truncate mt-0.5" title={rejectionReason}>
                    {rejectionReason}
                </div>
            )}
        </div>
    );
}

function SearchBox({ value, onChange, placeholder }) {
    return (
        <div className="relative w-full sm:w-72">
            <Search size={13} className="absolute right-2.5 top-2 text-slate-400 pointer-events-none" />
            <input
                placeholder={placeholder}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
            />
            {value && (
                <button
                    type="button"
                    onClick={() => onChange('')}
                    className="absolute left-2 top-2 text-slate-400 hover:text-slate-600"
                    aria-label="مسح البحث"
                >
                    <X size={13} />
                </button>
            )}
        </div>
    );
}

export default function DiscountsReportSection({
    tab = 'discounts',
    report = null,
    summaryReport = null,
    fixedReport = null,
    percentageReport = null,
    variancesReport = null,
    digestSummaryReport = null,
    digestDetailedReport = null,
    withoutDiscountsReport = null,
    discountRules = [],
    academicYears = [],
    grades = [],
    divisions = [],
    filters = {},
    symbol = 'ريال',
    onApplyFilter,
}) {
    const [search, setSearch] = useState('');
    const meta = HEADER_META[tab] || HEADER_META.discounts;
    const HeaderIcon = meta.Icon;

    const exportQuery = useMemo(
        () =>
            new URLSearchParams(
                Object.entries({
                    branch_id: filters.branch_id,
                    academic_year_id: filters.academic_year_id,
                    grade_id: filters.grade_id,
                    division_id: filters.division_id,
                    discount_status: filters.discount_status,
                    discount_rule_id: filters.discount_rule_id,
                    discount_percent: tab === 'discounts_percentage' ? filters.discount_percent : '',
                    only_variances: tab === 'discounts_variances' ? (filters.only_variances ?? '1') : '',
                    exclude_pending: tab === 'students_without_discounts' ? (filters.exclude_pending || '') : '',
                    from_date: filters.from_date,
                    to_date: filters.to_date,
                }).filter(([, v]) => v !== '' && v !== null && v !== undefined)
            ).toString(),
        [filters, tab]
    );

    const filterRows = (list, fieldsFn) => {
        const q = search.trim().toLowerCase();
        if (!q) return list;
        return list.filter((item) => fieldsFn(item).some((val) => String(val || '').toLowerCase().includes(q)));
    };

    const fullRows = useMemo(
        () => filterRows(report?.rows || [], (r) => [r.student_name, r.username, r.invoice_number, r.rule_name, r.title, r.grade_name, r.reason, r.approved_by_name]),
        [report?.rows, search]
    );
    const summaryStudents = useMemo(
        () => filterRows(summaryReport?.students || [], (s) => [s.student_name, s.username, s.grade_name, s.division_name]),
        [summaryReport?.students, search]
    );
    const fixedRows = useMemo(
        () => filterRows(fixedReport?.rows || [], (r) => [r.student_name, r.username, r.invoice_number, r.rule_name, r.title, r.reason]),
        [fixedReport?.rows, search]
    );
    const percentageRows = useMemo(
        () => filterRows(percentageReport?.rows || [], (r) => [r.student_name, r.username, r.invoice_number, r.rule_name, r.title, r.reason]),
        [percentageReport?.rows, search]
    );
    const varianceRows = useMemo(
        () => filterRows(variancesReport?.rows || [], (r) => [r.student_name, r.username, r.invoice_number, r.rule_name, r.variance_label]),
        [variancesReport?.rows, search]
    );
    const withoutRows = useMemo(
        () => filterRows(withoutDiscountsReport?.rows || [], (r) => [r.student_name, r.username, r.grade_name, r.division_name, r.parent_name, r.parent_phone, r.invoice_numbers]),
        [withoutDiscountsReport?.rows, search]
    );

    const onlyVariancesChecked = String(filters.only_variances ?? '1') !== '0';
    const excludePendingChecked = Boolean(filters.exclude_pending && filters.exclude_pending !== '0');

    return (
        <div className="space-y-4">
            {/* Shared Filter & Export Bar */}
            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <HeaderIcon size={16} className={tab === 'discounts_variances' ? 'text-amber-600 dark:text-amber-400' : 'text-sky-600 dark:text-sky-400'} />
                            <span>{meta.title}</span>
                        </h2>
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{meta.subtitle}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <FinanceExcelButton
                            reportKey={meta.excelKey}
                            csvUrl={`${route(meta.csvRoute)}${exportQuery ? `?${exportQuery}` : ''}`}
                            branchId={filters.branch_id}
                        />
                        <a
                            href={`${route(meta.pdfRoute)}${exportQuery ? `?${exportQuery}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-slate-900 dark:bg-slate-700 hover:bg-slate-800 dark:hover:bg-slate-600 text-white text-xs font-semibold transition-colors"
                        >
                            <Printer size={14} />
                            <span>تصدير PDF</span>
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-2.5 items-end">
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">السنة الدراسية</label>
                        <FinanceSelect value={filters.academic_year_id || ''} onChange={(e) => onApplyFilter('academic_year_id', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs">
                            <option value="">كل السنوات</option>
                            {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">الصف</label>
                        <FinanceSelect value={filters.grade_id || ''} onChange={(e) => onApplyFilter('grade_id', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs">
                            <option value="">كل الصفوف</option>
                            {grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                        <FinanceSelect value={filters.division_id || ''} onChange={(e) => onApplyFilter('division_id', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs">
                            <option value="">كل الشعب</option>
                            {divisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">قاعدة الخصم</label>
                        <FinanceSelect value={filters.discount_rule_id || ''} onChange={(e) => onApplyFilter('discount_rule_id', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs">
                            <option value="">كل القواعد</option>
                            {discountRules.map((dr) => <option key={dr.id} value={dr.id}>{dr.name}</option>)}
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">الحالة</label>
                        <FinanceSelect value={filters.discount_status || ''} onChange={(e) => onApplyFilter('discount_status', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs">
                            <option value="">كل الحالات</option>
                            <option value="approved">معتمد</option>
                            <option value="pending">بانتظار الاعتماد</option>
                            <option value="rejected">مرفوض / ملغى</option>
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                        <FinanceDateInput type="date" value={filters.from_date || ''} onChange={(e) => onApplyFilter('from_date', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs font-mono" />
                    </div>
                    <div>
                        <label className="block text-[11px] font-medium text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                        <FinanceDateInput type="date" value={filters.to_date || ''} onChange={(e) => onApplyFilter('to_date', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 text-xs font-mono" />
                    </div>
                </div>

                {tab === 'discounts_percentage' && (
                    <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <span className="text-[11px] font-semibold text-slate-500">تصفية سريعة بالنسبة:</span>
                        <button
                            type="button"
                            onClick={() => onApplyFilter('discount_percent', '')}
                            className={`px-2.5 py-1 rounded text-[11px] font-semibold border transition-colors ${!filters.discount_percent ? 'bg-sky-600 text-white border-sky-600' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                        >
                            كل النسب
                        </button>
                        {(percentageReport?.available_percents || []).map((p) => (
                            <button
                                key={p}
                                type="button"
                                onClick={() => onApplyFilter('discount_percent', String(p))}
                                className={`px-2.5 py-1 rounded text-[11px] font-semibold border tabular-nums transition-colors ${String(filters.discount_percent) === String(p) ? 'bg-sky-600 text-white border-sky-600' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                            >
                                {p}%
                            </button>
                        ))}
                    </div>
                )}

                {tab === 'discounts_variances' && (
                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                checked={onlyVariancesChecked}
                                onChange={(e) => onApplyFilter('only_variances', e.target.checked ? '1' : '0')}
                            />
                            <span>إظهار حالات الفوارق والاختلافات فقط</span>
                        </label>
                        <span className="text-[11px] text-slate-500">
                            يُحسب المتوقع على الوعاء القابل للخصم في الفاتورة (أو البنود المحددة بالقاعدة).
                        </span>
                    </div>
                )}

                {tab === 'students_without_discounts' && (
                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                                checked={excludePendingChecked}
                                onChange={(e) => onApplyFilter('exclude_pending', e.target.checked ? '1' : '')}
                            />
                            <span>استبعاد الطلاب الذين لديهم طلب خصم معلق قيد الانتظار</span>
                        </label>
                        <span className="text-[11px] text-slate-500 tabular-nums">
                            لديهم طلب معلق فقط: {withoutDiscountsReport?.totals?.pending_only_count ?? 0}
                        </span>
                    </div>
                )}
            </div>

            {/* 1. FULL DISCOUNTS */}
            {tab === 'discounts' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <div className="flex items-center justify-between text-xs text-slate-500 font-medium"><span>إجمالي الخصومات المعتمدة</span><CheckCircle2 size={15} className="text-emerald-600" /></div>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(report?.totals?.approved_amount, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{report?.totals?.approved_count ?? 0} معتمد • متوسط {money(report?.totals?.avg_approved_amount, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <div className="flex items-center justify-between text-xs text-slate-500 font-medium"><span>بانتظار الاعتماد</span><Clock size={15} className="text-amber-600" /></div>
                            <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">{money(report?.totals?.pending_amount, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{report?.totals?.pending_count ?? 0} طلب معلق</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <div className="flex items-center justify-between text-xs text-slate-500 font-medium"><span>مرفوضة / ملغاة</span><XCircle size={15} className="text-rose-600" /></div>
                            <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1 tabular-nums">{money(report?.totals?.rejected_amount, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{report?.totals?.rejected_count ?? 0} سجل</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <div className="flex items-center justify-between text-xs text-slate-500 font-medium"><span>الطلاب المستفيدون</span><Users size={15} className="text-sky-600" /></div>
                            <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{report?.totals?.students_count ?? 0}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">من إجمالي {report?.totals?.total_count ?? 0} حركة</p>
                        </div>
                    </div>

                    {(report?.by_rule || []).length > 0 && (
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                            <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                                ملخص التخفيضات حسب القاعدة / البند
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                        <tr><th className="px-4 py-2">القاعدة / البند</th><th className="px-4 py-2">السجلات</th><th className="px-4 py-2">المعتمدة</th><th className="px-4 py-2">إجمالي المعتمد</th><th className="px-4 py-2">إجمالي المعلق</th><th className="px-4 py-2 w-44">النسبة</th></tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {report.by_rule.map((r, i) => (
                                            <tr key={i}>
                                                <td className="px-4 py-2 font-semibold">{r.rule_name}</td>
                                                <td className="px-4 py-2 tabular-nums">{r.count}</td>
                                                <td className="px-4 py-2 tabular-nums">{r.approved_count}</td>
                                                <td className="px-4 py-2 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{money(r.approved_amount, symbol)}</td>
                                                <td className="px-4 py-2 text-amber-700 dark:text-amber-400 tabular-nums">{money(r.pending_amount, symbol)}</td>
                                                <td className="px-4 py-2">
                                                    <div className="flex items-center gap-2">
                                                        <div className="flex-1 h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden"><div className="h-full rounded bg-sky-600" style={{ width: `${Math.min(100, Number(r.share_percent || 0))}%` }} /></div>
                                                        <span className="font-semibold tabular-nums w-10 text-left">{r.share_percent}%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">سجل التخفيضات التفصيلي ({fullRows.length})</div>
                            <SearchBox value={search} onChange={setSearch} placeholder="بحث بالطالب، الفاتورة، القاعدة، السبب..." />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-2.5">الطالب</th><th className="px-3.5 py-2.5">الصف / الشعبة</th><th className="px-3.5 py-2.5">الفاتورة</th>
                                        <th className="px-3.5 py-2.5">القاعدة</th><th className="px-3.5 py-2.5">النوع / القيمة</th><th className="px-3.5 py-2.5">مبلغ الخصم</th>
                                        <th className="px-3.5 py-2.5">الحالة</th><th className="px-3.5 py-2.5">السبب</th><th className="px-3.5 py-2.5">المعتمد</th><th className="px-3.5 py-2.5">التاريخ</th><th className="px-3.5 py-2.5 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {fullRows.length === 0 ? (
                                        <tr><td colSpan={11} className="text-center py-10 text-slate-400">لا توجد تخفيضات مطابقة.</td></tr>
                                    ) : fullRows.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><div className="font-semibold">{row.student_name}</div><div className="text-[10px] font-mono text-slate-400">{row.username}</div></td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-3.5 py-2.5 font-mono font-semibold tabular-nums">{row.invoice_number}</td>
                                            <td className="px-3.5 py-2.5 font-semibold">{row.rule_name}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums whitespace-nowrap">{row.value} {row.type === 'percentage' ? '%' : symbol}</td>
                                            <td className="px-3.5 py-2.5 font-bold tabular-nums whitespace-nowrap">{money(row.calculated_amount, symbol)}</td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><StatusBadge status={row.status} rejectionReason={row.rejection_reason} /></td>
                                            <td className="px-3.5 py-2.5 max-w-[180px] text-slate-600 dark:text-slate-300">{row.reason || '—'}</td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">{row.approved_by_name}</td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums whitespace-nowrap">{row.date}</td>
                                            <td className="px-3.5 py-2.5 text-center">{row.student_id && <Link href={route('finance.students.show', row.student_id)} className="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 font-semibold hover:underline"><Eye size={12} /> الملف</Link>}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 2. SUMMARY DISCOUNTS */}
            {tab === 'discounts_summary' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي الرسوم قبل الخصم</p>
                            <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{money(summaryReport?.totals?.gross_total, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{summaryReport?.totals?.students_count ?? 0} طالب</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">تخفيضات المبالغ المقطوعة</p>
                            <p className="text-lg font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{money(summaryReport?.totals?.fixed_total, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">تخفيضات النسب المئوية</p>
                            <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1 tabular-nums">{money(summaryReport?.totals?.percentage_total, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي التخفيضات والصافي</p>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(summaryReport?.totals?.total_discounts, symbol)} <span className="text-xs text-slate-400">({summaryReport?.totals?.effective_percent ?? 0}%)</span></p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">الصافي: {money(summaryReport?.totals?.net_total, symbol)}</p>
                        </div>
                    </div>

                    {(summaryReport?.by_grade || []).length > 0 && (
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                            <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                                ملخص التخفيضات حسب الصف الدراسي
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                        <tr><th className="px-4 py-2">الصف</th><th className="px-4 py-2">الطلاب</th><th className="px-4 py-2">عدد التخفيضات</th><th className="px-4 py-2">مبالغ مقطوعة</th><th className="px-4 py-2">تخفيضات نسب</th><th className="px-4 py-2">الإجمالي</th></tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {summaryReport.by_grade.map((g, i) => (
                                            <tr key={i}>
                                                <td className="px-4 py-2 font-semibold">{g.grade_name}</td>
                                                <td className="px-4 py-2 tabular-nums">{g.students_count}</td>
                                                <td className="px-4 py-2 tabular-nums">{g.discounts_count}</td>
                                                <td className="px-4 py-2 tabular-nums text-indigo-700 dark:text-indigo-400">{money(g.fixed_total, symbol)}</td>
                                                <td className="px-4 py-2 tabular-nums text-sky-700 dark:text-sky-400">{money(g.percentage_total, symbol)}</td>
                                                <td className="px-4 py-2 font-bold tabular-nums">{money(g.total_discounts, symbol)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">ملخص التخفيضات لكل طالب ({summaryStudents.length})</div>
                            <SearchBox value={search} onChange={setSearch} placeholder="بحث بالطالب أو الصف..." />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-2.5">الطالب</th><th className="px-4 py-2.5">الصف / الشعبة</th><th className="px-4 py-2.5">قبل الخصم</th>
                                        <th className="px-4 py-2.5">مبالغ مقطوعة</th><th className="px-4 py-2.5">تخفيضات نسب</th><th className="px-4 py-2.5">إجمالي الخصم</th>
                                        <th className="px-4 py-2.5">النسبة الفعلية</th><th className="px-4 py-2.5">الصافي</th><th className="px-4 py-2.5 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {summaryStudents.length === 0 ? (
                                        <tr><td colSpan={9} className="text-center py-10 text-slate-400">لا توجد بيانات مطابقة.</td></tr>
                                    ) : summaryStudents.map((s) => (
                                        <tr key={s.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5"><div className="font-semibold">{s.student_name}</div><div className="text-[10px] font-mono text-slate-400">{s.username}</div></td>
                                            <td className="px-4 py-2.5">{s.grade_name} / {s.division_name}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{money(s.gross_total, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-indigo-700 dark:text-indigo-400">{money(s.fixed_total, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-sky-700 dark:text-sky-400">{money(s.percentage_total, symbol)}</td>
                                            <td className="px-4 py-2.5 font-bold tabular-nums">{money(s.total_discounts, symbol)}</td>
                                            <td className="px-4 py-2.5 font-semibold tabular-nums">{s.effective_percent}%</td>
                                            <td className="px-4 py-2.5 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{money(s.net_total, symbol)}</td>
                                            <td className="px-4 py-2.5 text-center"><Link href={route('finance.students.show', s.student_id)} className="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 font-semibold hover:underline"><Eye size={12} /> الملف</Link></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 3. FIXED AMOUNTS DETAILED */}
            {tab === 'discounts_fixed' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي المبالغ المقطوعة المعتمدة</p>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(fixedReport?.totals?.approved_amount, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{fixedReport?.totals?.approved_count ?? 0} تخفيض معتمد</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">مبالغ مقطوعة معلقة</p>
                            <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">{money(fixedReport?.totals?.pending_amount, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{fixedReport?.totals?.pending_count ?? 0} طلب</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">متوسط المبلغ المقطوع</p>
                            <p className="text-lg font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{money(fixedReport?.totals?.avg_amount, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">الطلاب المستفيدون</p>
                            <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fixedReport?.totals?.students_count ?? 0}</p>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">تفاصيل تخفيضات المبالغ المقطوعة ({fixedRows.length})</div>
                            <SearchBox value={search} onChange={setSearch} placeholder="بحث بالطالب، الفاتورة، السبب..." />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-2.5">الطالب</th><th className="px-3.5 py-2.5">الصف / الشعبة</th><th className="px-3.5 py-2.5">الفاتورة</th>
                                        <th className="px-3.5 py-2.5">قبل الخصم</th><th className="px-3.5 py-2.5">القاعدة / العنوان</th><th className="px-3.5 py-2.5">المبلغ المقطوع</th>
                                        <th className="px-3.5 py-2.5">النسبة المكافئة</th><th className="px-3.5 py-2.5">الحالة</th><th className="px-3.5 py-2.5">السبب</th><th className="px-3.5 py-2.5">التاريخ</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {fixedRows.length === 0 ? (
                                        <tr><td colSpan={10} className="text-center py-10 text-slate-400">لا توجد تخفيضات مبالغ مقطوعة.</td></tr>
                                    ) : fixedRows.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><div className="font-semibold">{row.student_name}</div><div className="text-[10px] font-mono text-slate-400">{row.username}</div></td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums">{row.invoice_number}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(row.invoice_subtotal, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-semibold">{row.rule_name}</td>
                                            <td className="px-3.5 py-2.5 font-bold text-indigo-700 dark:text-indigo-400 tabular-nums whitespace-nowrap">{money(row.fixed_amount, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{row.effective_percent}%</td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><StatusBadge status={row.status} rejectionReason={row.rejection_reason} /></td>
                                            <td className="px-3.5 py-2.5 max-w-[180px] text-slate-600 dark:text-slate-300">{row.reason || '—'}</td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums whitespace-nowrap">{row.date}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 4. PERCENTAGE DETAILED */}
            {tab === 'discounts_percentage' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي تخفيضات النسب المعتمدة</p>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(percentageReport?.totals?.approved_amount, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{percentageReport?.totals?.approved_count ?? 0} تخفيض معتمد</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">متوسط النسبة المطبّقة</p>
                            <p className="text-2xl font-bold text-sky-700 dark:text-sky-400 mt-1 tabular-nums">{percentageReport?.totals?.avg_percent ?? 0}%</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">الطلاب المستفيدون</p>
                            <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{percentageReport?.totals?.students_count ?? 0}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي السجلات</p>
                            <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{percentageReport?.totals?.total_count ?? 0}</p>
                            <p className="text-[11px] text-amber-600 mt-0.5 tabular-nums">معلق: {percentageReport?.totals?.pending_count ?? 0}</p>
                        </div>
                    </div>

                    {(percentageReport?.tiers || []).length > 0 && (
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                            <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                                توزيع شرائح النسب المئوية
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                        <tr><th className="px-4 py-2">الشريحة (%)</th><th className="px-4 py-2">العدد</th><th className="px-4 py-2">المعتمد</th><th className="px-4 py-2">الطلاب</th><th className="px-4 py-2">إجمالي المعتمد</th><th className="px-4 py-2 w-44">الحصة</th></tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {percentageReport.tiers.map((t) => (
                                            <tr key={t.percent}>
                                                <td className="px-4 py-2 font-bold text-sky-700 dark:text-sky-400 tabular-nums">{t.percent}%</td>
                                                <td className="px-4 py-2 tabular-nums">{t.count}</td>
                                                <td className="px-4 py-2 tabular-nums">{t.approved_count}</td>
                                                <td className="px-4 py-2 tabular-nums">{t.students_count}</td>
                                                <td className="px-4 py-2 font-bold tabular-nums">{money(t.approved_amount, symbol)}</td>
                                                <td className="px-4 py-2">
                                                    <div className="flex items-center gap-2">
                                                        <div className="flex-1 h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden"><div className="h-full rounded bg-sky-600" style={{ width: `${Math.min(100, Number(t.share_percent || 0))}%` }} /></div>
                                                        <span className="font-semibold tabular-nums w-10 text-left">{t.share_percent}%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">تفاصيل التخفيضات حسب النسب ({percentageRows.length})</div>
                            <SearchBox value={search} onChange={setSearch} placeholder="بحث بالطالب، الفاتورة، القاعدة..." />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-2.5">الطالب</th><th className="px-3.5 py-2.5">الصف / الشعبة</th><th className="px-3.5 py-2.5">الفاتورة</th>
                                        <th className="px-3.5 py-2.5">الوعاء الخاضع</th><th className="px-3.5 py-2.5">النسبة</th><th className="px-3.5 py-2.5">مبلغ الخصم</th>
                                        <th className="px-3.5 py-2.5">الصافي</th><th className="px-3.5 py-2.5">القاعدة</th><th className="px-3.5 py-2.5">الحالة</th><th className="px-3.5 py-2.5">التاريخ</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {percentageRows.length === 0 ? (
                                        <tr><td colSpan={10} className="text-center py-10 text-slate-400">لا توجد تخفيضات نسب مطابقة.</td></tr>
                                    ) : percentageRows.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><div className="font-semibold">{row.student_name}</div><div className="text-[10px] font-mono text-slate-400">{row.username}</div></td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums">{row.invoice_number}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(row.base_amount, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-bold text-sky-700 dark:text-sky-400 tabular-nums">{row.percent}%</td>
                                            <td className="px-3.5 py-2.5 font-bold tabular-nums">{money(row.calculated_amount, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(row.invoice_net_total, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-semibold">{row.rule_name}</td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><StatusBadge status={row.status} /></td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums whitespace-nowrap">{row.date}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 5. PERCENTAGE VARIANCES (AUDIT) */}
            {tab === 'discounts_variances' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">حالات الفوارق المكتشفة</p>
                            <p className="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{variancesReport?.totals?.variances_count ?? 0}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">من أصل {variancesReport?.totals?.checked_count ?? 0} خصم نسبي مفحوص</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">اختلاف نسبة عن القاعدة</p>
                            <p className="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{variancesReport?.totals?.rate_mismatch_count ?? 0}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">مقيّد بسقف: {variancesReport?.totals?.cap_count ?? 0}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">المتوقع مقابل الفعلي</p>
                            <p className="text-xs font-semibold text-slate-500 mt-1 tabular-nums">المتوقع: {money(variancesReport?.totals?.total_expected, symbol)}</p>
                            <p className="text-sm font-bold text-slate-900 dark:text-white tabular-nums">الفعلي: {money(variancesReport?.totals?.total_actual, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">صافي الفارق</p>
                            <p className={`text-lg font-bold mt-1 tabular-nums ${Number(variancesReport?.totals?.net_variance || 0) === 0 ? 'text-emerald-700' : 'text-rose-700 dark:text-rose-400'}`}>
                                {Number(variancesReport?.totals?.net_variance || 0) > 0 ? '+' : ''}{money(variancesReport?.totals?.net_variance, symbol)}
                            </p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">أعلى: {variancesReport?.totals?.over_count ?? 0} | أقل: {variancesReport?.totals?.under_count ?? 0}</p>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">سجل فوارق تخفيضات النسب ({varianceRows.length})</div>
                            <SearchBox value={search} onChange={setSearch} placeholder="بحث بالطالب، الفاتورة، التصنيف..." />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-2.5">الطالب</th><th className="px-3.5 py-2.5">الفاتورة</th><th className="px-3.5 py-2.5">القاعدة</th>
                                        <th className="px-3.5 py-2.5">الوعاء الخاضع</th><th className="px-3.5 py-2.5">المطبّقة / القياسية</th>
                                        <th className="px-3.5 py-2.5">المتوقع</th><th className="px-3.5 py-2.5">الفعلي</th><th className="px-3.5 py-2.5">الفارق</th>
                                        <th className="px-3.5 py-2.5">التصنيف</th><th className="px-3.5 py-2.5">التاريخ</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {varianceRows.length === 0 ? (
                                        <tr><td colSpan={10} className="text-center py-10 text-emerald-700 dark:text-emerald-400 font-medium">لا توجد فوارق مسجلة — جميع تخفيضات النسب مطابقة.</td></tr>
                                    ) : varianceRows.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><div className="font-semibold">{row.student_name}</div><div className="text-[10px] font-mono text-slate-400">{row.username}</div></td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums">{row.invoice_number}</td>
                                            <td className="px-3.5 py-2.5 font-semibold">{row.rule_name}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(row.base_amount, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums whitespace-nowrap">
                                                <span className="font-bold">{row.applied_rate}%</span>
                                                <span className="text-slate-400"> / {row.rule_rate !== null ? `${row.rule_rate}%` : '—'}</span>
                                            </td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(row.expected_amount, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-bold tabular-nums">{money(row.actual_amount, symbol)}</td>
                                            <td className={`px-3.5 py-2.5 font-bold tabular-nums whitespace-nowrap ${row.variance_amount > 0 ? 'text-rose-700 dark:text-rose-400' : row.variance_amount < 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500'}`}>
                                                {row.variance_amount > 0 ? '+' : ''}{money(row.variance_amount, symbol)}
                                            </td>
                                            <td className="px-3.5 py-2.5">
                                                <span className={`inline-block px-2 py-0.5 rounded border text-[10px] font-semibold whitespace-nowrap ${VARIANCE_BADGE[row.variance_type] || VARIANCE_BADGE.none}`}>
                                                    {row.variance_label}
                                                </span>
                                            </td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums whitespace-nowrap">{row.date}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 6. DIGEST SUMMARY */}
            {tab === 'discounts_digest_summary' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي الفواتير قبل الخصم</p>
                            <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{money(digestSummaryReport?.totals?.branch_gross_total, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{digestSummaryReport?.totals?.billed_students_count ?? 0} طالب مفوتر</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي التخفيضات المعتمدة</p>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(digestSummaryReport?.totals?.approved_total, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{digestSummaryReport?.totals?.discount_of_gross_percent ?? 0}% من إجمالي الفواتير</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">نسبة تغطية الطلاب</p>
                            <p className="text-2xl font-bold text-sky-700 dark:text-sky-400 mt-1 tabular-nums">{digestSummaryReport?.totals?.coverage_percent ?? 0}%</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{digestSummaryReport?.totals?.discounted_students_count ?? 0} / {digestSummaryReport?.totals?.billed_students_count ?? 0} طالب</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">مبالغ معلقة / مرفوضة</p>
                            <p className="text-sm font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">معلق: {money(digestSummaryReport?.totals?.pending_total, symbol)}</p>
                            <p className="text-xs font-semibold text-rose-600 dark:text-rose-400 mt-0.5 tabular-nums">مرفوض: {money(digestSummaryReport?.totals?.rejected_total, symbol)}</p>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                            الخلاصة حسب تصنيف الخصم (Rule Kind)
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr><th className="px-4 py-2.5">التصنيف</th><th className="px-4 py-2.5">الطلاب</th><th className="px-4 py-2.5">العدد</th><th className="px-4 py-2.5">مبالغ مقطوعة</th><th className="px-4 py-2.5">تخفيضات نسب</th><th className="px-4 py-2.5">إجمالي المعتمد</th><th className="px-4 py-2.5">المعلق</th><th className="px-4 py-2.5 w-40">الحصة</th></tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {(digestSummaryReport?.by_kind || []).length === 0 ? (
                                        <tr><td colSpan={8} className="text-center py-8 text-slate-400">لا توجد بيانات.</td></tr>
                                    ) : digestSummaryReport.by_kind.map((k) => (
                                        <tr key={k.kind_key} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 font-semibold">{k.kind_label}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{k.students_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{k.discounts_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-indigo-700 dark:text-indigo-400">{money(k.fixed_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-sky-700 dark:text-sky-400">{money(k.percentage_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{money(k.approved_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-amber-700 dark:text-amber-400">{money(k.pending_amount, symbol)}</td>
                                            <td className="px-4 py-2.5">
                                                <div className="flex items-center gap-2">
                                                    <div className="flex-1 h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden"><div className="h-full rounded bg-sky-600" style={{ width: `${Math.min(100, Number(k.share_percent || 0))}%` }} /></div>
                                                    <span className="font-semibold tabular-nums w-10 text-left">{k.share_percent}%</span>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                            الخلاصة حسب الحالة والنوع (مقطوع × نسبي)
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr><th className="px-4 py-2.5">الحالة</th><th className="px-4 py-2.5">مقطوع (عدد)</th><th className="px-4 py-2.5">مقطوع (مبلغ)</th><th className="px-4 py-2.5">نسبي (عدد)</th><th className="px-4 py-2.5">نسبي (مبلغ)</th><th className="px-4 py-2.5">الإجمالي (عدد)</th><th className="px-4 py-2.5">الإجمالي (مبلغ)</th></tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {(digestSummaryReport?.by_status_type || []).map((st) => (
                                        <tr key={st.status}>
                                            <td className="px-4 py-2.5"><StatusBadge status={st.status} /></td>
                                            <td className="px-4 py-2.5 tabular-nums">{st.fixed_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{money(st.fixed_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{st.percentage_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{money(st.percentage_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 font-semibold tabular-nums">{st.total_count}</td>
                                            <td className="px-4 py-2.5 font-bold tabular-nums">{money(st.total_amount, symbol)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 7. DIGEST DETAILED */}
            {tab === 'discounts_digest_detailed' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي الفواتير قبل الخصم</p>
                            <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{money(digestDetailedReport?.totals?.gross_billed, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{digestDetailedReport?.totals?.divisions_count ?? 0} شعبة</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي التخفيضات المعتمدة</p>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(digestDetailedReport?.totals?.approved_total, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">{digestDetailedReport?.totals?.effective_percent ?? 0}% من الفواتير</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">مقطوع × نسبي (معتمد)</p>
                            <p className="text-xs font-semibold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">مقطوع: {money(digestDetailedReport?.totals?.fixed_approved, symbol)}</p>
                            <p className="text-xs font-semibold text-sky-700 dark:text-sky-400 mt-0.5 tabular-nums">نسبي: {money(digestDetailedReport?.totals?.percentage_approved, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">الصافي بعد الخصم</p>
                            <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{money(digestDetailedReport?.totals?.net_after_discounts, symbol)}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">تغطية: {digestDetailedReport?.totals?.coverage_percent ?? 0}%</p>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                            خلاصة التخفيضات التفصيلية حسب الصف والشعبة
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-2.5">الصف / الشعبة</th><th className="px-3.5 py-2.5">المفوترون</th><th className="px-3.5 py-2.5">مخفضون</th>
                                        <th className="px-3.5 py-2.5">التغطية</th><th className="px-3.5 py-2.5">قبل الخصم</th><th className="px-3.5 py-2.5">مقطوع</th>
                                        <th className="px-3.5 py-2.5">نسب</th><th className="px-3.5 py-2.5">المعتمد</th><th className="px-3.5 py-2.5">المعلق</th>
                                        <th className="px-3.5 py-2.5">الصافي</th><th className="px-3.5 py-2.5">نسبة الخصم</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {(digestDetailedReport?.by_division || []).length === 0 ? (
                                        <tr><td colSpan={11} className="text-center py-8 text-slate-400">لا توجد بيانات.</td></tr>
                                    ) : digestDetailedReport.by_division.map((r, i) => (
                                        <tr key={i} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3.5 py-2.5 font-semibold whitespace-nowrap">{r.grade_name} / {r.division_name}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{r.billed_students_count}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{r.discounted_students_count}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{r.coverage_percent}%</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(r.gross_billed, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums text-indigo-700 dark:text-indigo-400">{money(r.fixed_approved, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums text-sky-700 dark:text-sky-400">{money(r.percentage_approved, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{money(r.approved_total, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums text-amber-700 dark:text-amber-400">{money(r.pending_total, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-bold tabular-nums">{money(r.net_after_discounts, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-semibold tabular-nums">{r.effective_percent}%</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-xs font-bold text-slate-700 dark:text-slate-200">
                            توزيع قواعد التخفيضات عبر الصفوف الدراسية
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr><th className="px-4 py-2.5">القاعدة / البند</th><th className="px-4 py-2.5">الصف</th><th className="px-4 py-2.5">الطلاب</th><th className="px-4 py-2.5">العدد</th><th className="px-4 py-2.5">المعتمد</th><th className="px-4 py-2.5">المعلق</th></tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {(digestDetailedReport?.by_rule_grade || []).length === 0 ? (
                                        <tr><td colSpan={6} className="text-center py-8 text-slate-400">لا توجد بيانات.</td></tr>
                                    ) : digestDetailedReport.by_rule_grade.map((rg, i) => (
                                        <tr key={i} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 font-semibold">{rg.rule_name}</td>
                                            <td className="px-4 py-2.5">{rg.grade_name}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{rg.students_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{rg.discounts_count}</td>
                                            <td className="px-4 py-2.5 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{money(rg.approved_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-amber-700 dark:text-amber-400">{money(rg.pending_amount, symbol)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* 8. STUDENTS WITHOUT DISCOUNTS */}
            {tab === 'students_without_discounts' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">طلاب بدون تخفيضات معتمدة</p>
                            <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{withoutDiscountsReport?.totals?.without_discounts_count ?? 0}</p>
                            <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">من أصل {withoutDiscountsReport?.totals?.total_billed_students ?? 0} مفوتر ({withoutDiscountsReport?.totals?.without_discounts_percent ?? 0}%)</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي الرسوم</p>
                            <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{money(withoutDiscountsReport?.totals?.gross_total, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي المدفوع</p>
                            <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{money(withoutDiscountsReport?.totals?.paid_total, symbol)}</p>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <p className="text-xs text-slate-500 font-medium">إجمالي المتبقي</p>
                            <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1 tabular-nums">{money(withoutDiscountsReport?.totals?.remaining_total, symbol)}</p>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">قائمة الطلاب بدون تخفيضات ({withoutRows.length})</div>
                            <SearchBox value={search} onChange={setSearch} placeholder="بحث بالطالب، الصف، ولي الأمر، الفاتورة..." />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-3.5 py-2.5">الطالب</th><th className="px-3.5 py-2.5">الصف / الشعبة</th><th className="px-3.5 py-2.5">ولي الأمر</th>
                                        <th className="px-3.5 py-2.5">الجوال</th><th className="px-3.5 py-2.5">الفواتير</th><th className="px-3.5 py-2.5">الإجمالي</th>
                                        <th className="px-3.5 py-2.5">المدفوع</th><th className="px-3.5 py-2.5">المتبقي</th><th className="px-3.5 py-2.5">حالة الخصم</th><th className="px-3.5 py-2.5 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {withoutRows.length === 0 ? (
                                        <tr><td colSpan={10} className="text-center py-10 text-emerald-700 dark:text-emerald-400 font-medium">جميع الطلاب المفوترين لديهم تخفيضات معتمدة.</td></tr>
                                    ) : withoutRows.map((row) => (
                                        <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3.5 py-2.5 whitespace-nowrap"><div className="font-semibold">{row.student_name}</div><div className="text-[10px] font-mono text-slate-400">{row.username}</div></td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">{row.parent_name}</td>
                                            <td className="px-3.5 py-2.5 font-mono tabular-nums whitespace-nowrap">{row.parent_phone || '—'}</td>
                                            <td className="px-3.5 py-2.5 font-mono text-[11px]">{row.invoice_numbers}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums">{money(row.gross_total, symbol)}</td>
                                            <td className="px-3.5 py-2.5 tabular-nums text-emerald-700 dark:text-emerald-400">{money(row.paid_total, symbol)}</td>
                                            <td className="px-3.5 py-2.5 font-bold tabular-nums text-rose-700 dark:text-rose-400">{money(row.remaining_balance, symbol)}</td>
                                            <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                {row.has_pending_discount ? (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[10px] font-semibold bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60">
                                                        <Clock size={11} /> طلب معلق
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center px-2 py-0.5 rounded border text-[10px] font-medium bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                        بدون تخفيض
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3.5 py-2.5 text-center"><Link href={route('finance.students.show', row.student_id)} className="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 font-semibold hover:underline"><Eye size={12} /> الملف</Link></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
