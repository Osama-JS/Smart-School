import React, { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    Copy,
    Download,
    Flag,
    Layers,
    Printer,
    Search,
    ShieldAlert,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';
import FinanceExcelButton from '@/Components/Finance/FinanceExcelButton';

const METHOD_LABELS = {
    cash: 'نقدي',
    bank_transfer: 'تحويل بنكي',
    pos_card: 'بطاقة / POS',
    cheque: 'شيك',
    online: 'إلكتروني',
};

const ERROR_OPTIONS = [
    { value: '', label: 'كل أنواع الأخطاء' },
    { value: 'alloc_over', label: 'توزيع زائد عن مبلغ السند' },
    { value: 'alloc_under', label: 'توزيع ناقص عن مبلغ السند' },
    { value: 'unallocated', label: 'غير موزّع على فاتورة' },
    { value: 'cancelled_invoice_alloc', label: 'موزّع على فاتورة ملغاة' },
    { value: 'wrong_student_alloc', label: 'موزّع على فاتورة طالب آخر' },
    { value: 'missing_ledger', label: 'قيد أستاذ ناقص/غير متوازن' },
    { value: 'duplicate_ledger', label: 'تكرار قيد أستاذ' },
    { value: 'void_missing_reversal', label: 'ملغى بدون قيد عكسي' },
    { value: 'future_date', label: 'تاريخ مستقبلي' },
    { value: 'backdated', label: 'تاريخ رجعي' },
    { value: 'stale_draft', label: 'مسودة عالقة (+3 أيام)' },
    { value: 'missing_bank_meta', label: 'بيانات مرجع/بنك ناقصة' },
    { value: 'missing_actor', label: 'بيانات محصّل/مرحّل ناقصة' },
];

export default function VoucherDiagnosticsTab({
    diagnostics = {},
    branchId,
    symbol = 'ريال',
    can = {},
    filters = {},
    onFilterChange,
    ui,
}) {
    const { fmt, inputCls, labelCls, cardCls } = ui;
    const section = diagnostics?.section || filters.diag_section || 'errors';
    const errorsReport = diagnostics?.errors || { summary: {}, sequence_gaps: [], items: [] };
    const duplicatesReport = diagnostics?.duplicates || { summary: {}, groups: [] };
    const diffReport = diagnostics?.different_items || { summary: {}, items: [] };
    const feeTypes = diagnostics?.feeTypes || [];

    const [searchInput, setSearchInput] = useState(filters.diag_search || '');

    useEffect(() => {
        setSearchInput(filters.diag_search || '');
    }, [filters.diag_search]);

    const switchSection = (nextSection) => {
        onFilterChange({ tab: 'diagnostics', diag_section: nextSection });
    };

    const buildExportQuery = () => ({
        branch_id: branchId,
        diag_from_date: filters.diag_from_date || undefined,
        diag_to_date: filters.diag_to_date || undefined,
        diag_search: filters.diag_search || undefined,
        severity: filters.severity || undefined,
        error_code: filters.error_code || undefined,
        dup_mode: filters.dup_mode || 'all',
        window_days: filters.window_days || 3,
        include_voided: filters.include_voided ? 1 : undefined,
        diff_type: filters.diff_type || 'all',
        fee_type_id: filters.fee_type_id || undefined,
        diag_payment_method: filters.diag_payment_method || undefined,
    });

    const handleQuickFlag = (voucherId) => {
        if (!can.review_vouchers) return;
        router.post(
            route('finance.voucher-review.flag'),
            {
                branch_id: branchId,
                voucher_type: 'student_payment',
                voucher_id: voucherId,
                review_notes: 'سند مشتبه به بالتكرار — تم تعليمه من شاشة تدقيق السندات',
            },
            { preserveScroll: true }
        );
    };

    return (
        <div className="space-y-4">
            {/* Sub-section Switcher */}
            <div className={`${cardCls} p-3 flex flex-wrap items-center justify-between gap-3`}>
                <div className="flex flex-wrap gap-1.5">
                    {[
                        { key: 'errors', label: 'أخطاء السندات', Icon: ShieldAlert },
                        { key: 'duplicates', label: 'بحث السندات المكررة', Icon: Copy },
                        { key: 'different_items', label: 'سندات مختلفة بنود التسديد', Icon: Layers },
                    ].map(({ key, label, Icon }) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => switchSection(key)}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border transition-colors duration-150 ${
                                section === key
                                    ? 'bg-slate-900 text-white border-slate-900 dark:bg-emerald-600 dark:border-emerald-600'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300 dark:border-slate-700'
                            }`}
                        >
                            <Icon size={13} />
                            {label}
                        </button>
                    ))}
                </div>

                <div className="flex items-center gap-2">
                    <a
                        href={route(
                            section === 'errors'
                                ? 'finance.voucher-diagnostics.errors.pdf'
                                : section === 'duplicates'
                                    ? 'finance.voucher-diagnostics.duplicates.pdf'
                                    : 'finance.voucher-diagnostics.different-items.pdf',
                            buildExportQuery()
                        )}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 text-xs font-bold"
                    >
                        <Printer size={13} /> PDF
                    </a>
                    <FinanceExcelButton
                        reportKey={
                            section === 'errors'
                                ? 'voucher-errors'
                                : section === 'duplicates'
                                    ? 'voucher-duplicates'
                                    : 'voucher-different-items'
                        }
                        csvUrl={route(
                            section === 'errors'
                                ? 'finance.voucher-diagnostics.errors.csv'
                                : section === 'duplicates'
                                    ? 'finance.voucher-diagnostics.duplicates.csv'
                                    : 'finance.voucher-diagnostics.different-items.csv',
                            buildExportQuery()
                        )}
                        branchId={branchId}
                    />
                </div>
            </div>

            {/* Common Date & Search Filters */}
            <div className={`${cardCls} p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-3 items-end`}>
                <div className="lg:col-span-2">
                    <label className={labelCls}>بحث سريع</label>
                    <div className="flex gap-1.5">
                        <div className="relative flex-1">
                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                value={searchInput}
                                onChange={(e) => setSearchInput(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && onFilterChange({ tab: 'diagnostics', diag_section: section, diag_search: searchInput })}
                                placeholder="رقم السند أو المرجع أو الطالب..."
                                className={`${inputCls} pr-8 text-xs`}
                            />
                        </div>
                        <button
                            type="button"
                            onClick={() => onFilterChange({ tab: 'diagnostics', diag_section: section, diag_search: searchInput })}
                            className="px-3 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold"
                        >
                            بحث
                        </button>
                    </div>
                </div>
                <div>
                    <label className={labelCls}>من تاريخ</label>
                    <FinanceDateInput
                        type="date"
                        value={filters.diag_from_date || ''}
                        onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: section, diag_from_date: e.target.value })}
                        className={`${inputCls} text-xs`}
                    />
                </div>
                <div>
                    <label className={labelCls}>إلى تاريخ</label>
                    <FinanceDateInput
                        type="date"
                        value={filters.diag_to_date || ''}
                        onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: section, diag_to_date: e.target.value })}
                        className={`${inputCls} text-xs`}
                    />
                </div>

                {section === 'errors' && (
                    <>
                        <div>
                            <label className={labelCls}>الخطورة</label>
                            <FinanceSelect
                                value={filters.severity || ''}
                                onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'errors', severity: e.target.value })}
                                className={`${inputCls} text-xs`}
                            >
                                <option value="">الكل</option>
                                <option value="critical">حرج فقط</option>
                                <option value="warning">تحذير فقط</option>
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>نوع الخطأ</label>
                            <FinanceSelect
                                value={filters.error_code || ''}
                                onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'errors', error_code: e.target.value })}
                                className={`${inputCls} text-xs`}
                            >
                                {ERROR_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                            </FinanceSelect>
                        </div>
                    </>
                )}

                {section === 'duplicates' && (
                    <>
                        <div>
                            <label className={labelCls}>معيار البحث</label>
                            <FinanceSelect
                                value={filters.dup_mode || 'all'}
                                onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'duplicates', dup_mode: e.target.value })}
                                className={`${inputCls} text-xs`}
                            >
                                <option value="all">جميع المعايير</option>
                                <option value="reference">تكرار رقم المرجع</option>
                                <option value="exact">تكرار مطابق تماماً</option>
                                <option value="window">نفس الطالب والمبلغ خلال أيام</option>
                                <option value="rapid">تسجيل مزدوج سريع (5 دقائق)</option>
                            </FinanceSelect>
                        </div>
                        <div className="flex gap-2 items-end">
                            <div className="flex-1">
                                <label className={labelCls}>نافذة الأيام</label>
                                <input
                                    type="number"
                                    min={0}
                                    max={30}
                                    value={filters.window_days ?? 3}
                                    onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'duplicates', window_days: e.target.value })}
                                    className={`${inputCls} text-xs tabular-nums`}
                                />
                            </div>
                            <label className="inline-flex items-center gap-1.5 text-[11px] font-bold text-slate-600 dark:text-slate-300 pb-2 cursor-pointer whitespace-nowrap">
                                <input
                                    type="checkbox"
                                    className="rounded text-amber-600"
                                    checked={Boolean(filters.include_voided)}
                                    onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'duplicates', include_voided: e.target.checked ? '1' : '' })}
                                />
                                الملغاة
                            </label>
                        </div>
                    </>
                )}

                {section === 'different_items' && (
                    <>
                        <div>
                            <label className={labelCls}>نوع الاختلاف</label>
                            <FinanceSelect
                                value={filters.diff_type || 'all'}
                                onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'different_items', diff_type: e.target.value })}
                                className={`${inputCls} text-xs`}
                            >
                                <option value="all">كل الاختلافات</option>
                                <option value="multi_invoice">تعدد فواتير</option>
                                <option value="multi_fee_type">تعدد بنود رسوم</option>
                                <option value="multi_installment">تعدد أقساط</option>
                                <option value="cross_year">اختلاف سنة دراسية</option>
                            </FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>بند الرسوم</label>
                            <FinanceSelect
                                value={filters.fee_type_id || ''}
                                onChange={(e) => onFilterChange({ tab: 'diagnostics', diag_section: 'different_items', fee_type_id: e.target.value })}
                                className={`${inputCls} text-xs`}
                            >
                                <option value="">كل البنود</option>
                                {feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}
                            </FinanceSelect>
                        </div>
                    </>
                )}
            </div>

            {/* ==================== SECTION 1: VOUCHER ERRORS ==================== */}
            {section === 'errors' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">سندات بها أخطاء</p>
                            <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{errorsReport.summary?.total_errors_vouchers || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">أخطاء حرجة</p>
                            <p className="text-xl font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{errorsReport.summary?.critical_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">تحذيرات</p>
                            <p className="text-xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{errorsReport.summary?.warning_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">فجوات التسلسل الرقمي</p>
                            <p className="text-xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{errorsReport.summary?.sequence_gaps_count || 0}</p>
                        </div>
                    </div>

                    {errorsReport.sequence_gaps?.length > 0 && (
                        <div className="p-3.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 space-y-2">
                            <p className="text-xs font-bold text-amber-900 dark:text-amber-200 flex items-center gap-1.5">
                                <AlertTriangle size={14} /> فجوات في تسلسل أرقام السندات ({errorsReport.sequence_gaps.length})
                            </p>
                            <div className="flex flex-wrap gap-1.5">
                                {errorsReport.sequence_gaps.map((g, idx) => (
                                    <span
                                        key={idx}
                                        className="px-2 py-0.5 rounded bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-700 font-mono text-[11px] font-bold text-rose-700 dark:text-rose-300"
                                        title={`مفقود بين ${g.between_from} و ${g.between_to}`}
                                    >
                                        {g.missing_number}
                                    </span>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3">رقم السند</th>
                                        <th className="px-4 py-3">الطالب / الأطراف</th>
                                        <th className="px-4 py-3">المبلغ</th>
                                        <th className="px-4 py-3">التاريخ</th>
                                        <th className="px-4 py-3">الأخطاء المكتشفة</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {!errorsReport.items?.length ? (
                                        <tr><td colSpan={5} className="text-center py-12 text-emerald-700 dark:text-emerald-400 text-sm font-semibold">لا توجد أخطاء مكتشفة ضمن المعايير الحالية</td></tr>
                                    ) : (
                                        errorsReport.items.map((row) => (
                                            <tr key={`${row.voucher_type}:${row.voucher_id}`} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-3 font-mono font-bold text-xs text-slate-900 dark:text-white whitespace-nowrap">
                                                    <div>{row.voucher_number}</div>
                                                    <span className={`inline-flex mt-1 px-1.5 py-0.5 rounded border text-[10px] font-bold ${row.highest_severity === 'critical' ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300' : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300'}`}>
                                                        {row.highest_severity === 'critical' ? 'حرج' : 'تحذير'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-xs font-semibold">
                                                    {can.view_student && row.student_id && row.voucher_type === 'student_payment' ? (
                                                        <Link href={route('finance.students.show', row.student_id)} className="hover:text-emerald-600 hover:underline">
                                                            {row.student_name}
                                                        </Link>
                                                    ) : (
                                                        row.student_name
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs whitespace-nowrap">{fmt(row.amount, symbol)}</td>
                                                <td className="px-4 py-3 font-mono text-xs text-slate-500 whitespace-nowrap">{row.voucher_date}</td>
                                                <td className="px-4 py-3 space-y-1">
                                                    {row.errors.map((e, i) => (
                                                        <div key={i} className="text-xs flex flex-wrap items-center gap-1.5">
                                                            <span className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold ${e.severity === 'critical' ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300' : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300'}`}>
                                                                <AlertCircle size={10} /> {e.label}
                                                            </span>
                                                            <span className="text-[11px] text-slate-600 dark:text-slate-400">{e.detail}</span>
                                                        </div>
                                                    ))}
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

            {/* ==================== SECTION 2: DUPLICATES ==================== */}
            {section === 'duplicates' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">مجموعات التكرار</p>
                            <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{duplicatesReport.summary?.groups_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">تكرار مؤكد (ثقة عالية)</p>
                            <p className="text-xl font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{duplicatesReport.summary?.high_confidence_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">تكرار محتمل (متوسطة)</p>
                            <p className="text-xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{duplicatesReport.summary?.medium_confidence_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">إجمالي المبالغ المشتبهة</p>
                            <p className="text-base font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(duplicatesReport.summary?.suspected_amount_total, symbol)}</p>
                        </div>
                    </div>

                    {!duplicatesReport.groups?.length ? (
                        <div className={`${cardCls} p-12 text-center text-emerald-700 dark:text-emerald-400 text-sm font-semibold`}>
                            لم يتم العثور على سندات مكررة مطابقة للمعايير المختارة
                        </div>
                    ) : (
                        duplicatesReport.groups.map((g) => (
                            <div key={g.group_key} className={`${cardCls} overflow-hidden`}>
                                <div className="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div className="flex items-center gap-2 font-bold text-slate-800 dark:text-white">
                                        <span className={`px-2 py-0.5 rounded border text-[10px] font-bold ${g.confidence === 'high' ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300' : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300'}`}>
                                            {g.confidence === 'high' ? 'ثقة عالية' : 'ثقة متوسطة'}
                                        </span>
                                        <span>{g.label}</span>
                                    </div>
                                    <div className="text-slate-600 dark:text-slate-300 tabular-nums font-bold">
                                        {g.count} سندات • الإجمالي: {fmt(g.total_amount, symbol)}
                                    </div>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-xs text-right">
                                        <thead className="bg-slate-50/50 dark:bg-slate-800/40 border-b border-slate-100 dark:border-slate-800 text-slate-500">
                                            <tr>
                                                <th className="px-4 py-2">رقم السند</th>
                                                <th className="px-4 py-2">الطالب</th>
                                                <th className="px-4 py-2">المبلغ</th>
                                                <th className="px-4 py-2">الطريقة</th>
                                                <th className="px-4 py-2">تاريخ السند</th>
                                                <th className="px-4 py-2">وقت التسجيل الدقيق</th>
                                                <th className="px-4 py-2">المرجع</th>
                                                <th className="px-4 py-2">المحصّل</th>
                                                <th className="px-4 py-2 text-center">إجراء</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {g.vouchers.map((v) => (
                                                <tr key={v.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-2 font-mono font-bold text-slate-900 dark:text-white">{v.receipt_number}</td>
                                                    <td className="px-4 py-2 font-semibold">{v.student_name}</td>
                                                    <td className="px-4 py-2 font-bold tabular-nums">{fmt(v.amount, symbol)}</td>
                                                    <td className="px-4 py-2">{METHOD_LABELS[v.payment_method] || v.payment_method}</td>
                                                    <td className="px-4 py-2 font-mono text-slate-500">{v.payment_date}</td>
                                                    <td className="px-4 py-2 font-mono text-slate-500">{v.created_at}</td>
                                                    <td className="px-4 py-2 font-mono text-slate-500">{v.reference_no || '—'}</td>
                                                    <td className="px-4 py-2">{v.received_by_name}</td>
                                                    <td className="px-4 py-2 text-center">
                                                        <div className="inline-flex items-center gap-1">
                                                            <a href={route('finance.payments.pdf', v.id)} target="_blank" rel="noreferrer" className="px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-bold">
                                                                PDF
                                                            </a>
                                                            {can.review_vouchers && v.status !== 'draft' && v.review_status !== 'flagged' && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleQuickFlag(v.id)}
                                                                    className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold"
                                                                    title="تعليم بملاحظة في المراجعة"
                                                                >
                                                                    <Flag size={10} /> تعليم
                                                                </button>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        ))
                    )}
                </div>
            )}

            {/* ==================== SECTION 3: DIFFERENT PAYMENT ITEMS ==================== */}
            {section === 'different_items' && (
                <div className="space-y-4">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">إجمالي السندات</p>
                            <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{diffReport.summary?.total_vouchers || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">تعدد فواتير</p>
                            <p className="text-xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{diffReport.summary?.multi_invoice_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">تعدد بنود رسوم</p>
                            <p className="text-xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{diffReport.summary?.multi_fee_type_count || 0}</p>
                        </div>
                        <div className={`${cardCls} p-3.5 text-center`}>
                            <p className="text-[11px] font-bold text-slate-500">اختلاف سنة دراسية</p>
                            <p className="text-xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{diffReport.summary?.cross_year_count || 0}</p>
                        </div>
                    </div>

                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3">رقم السند</th>
                                        <th className="px-4 py-3">الطالب</th>
                                        <th className="px-4 py-3">المبلغ</th>
                                        <th className="px-4 py-3">التاريخ</th>
                                        <th className="px-4 py-3">أسباب الإدراج</th>
                                        <th className="px-4 py-3">بنود الرسوم</th>
                                        <th className="px-4 py-3">تفصيل التوزيع</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {!diffReport.items?.length ? (
                                        <tr><td colSpan={7} className="text-center py-12 text-slate-400 text-sm">لا توجد سندات مطابقة للمعايير المختارة</td></tr>
                                    ) : (
                                        diffReport.items.map((row) => (
                                            <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 align-top">
                                                <td className="px-4 py-3 font-mono font-bold text-xs whitespace-nowrap">
                                                    <div className="text-slate-900 dark:text-white">{row.receipt_number}</div>
                                                    <div className="text-[10px] font-sans text-slate-500 mt-0.5">{METHOD_LABELS[row.payment_method] || row.payment_method}</div>
                                                </td>
                                                <td className="px-4 py-3 text-xs font-semibold">
                                                    {can.view_student && row.student_id ? (
                                                        <Link href={route('finance.students.show', row.student_id)} className="hover:text-emerald-600 hover:underline">
                                                            {row.student_name}
                                                        </Link>
                                                    ) : (
                                                        row.student_name
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs whitespace-nowrap text-emerald-700 dark:text-emerald-400">{fmt(row.amount, symbol)}</td>
                                                <td className="px-4 py-3 font-mono text-xs text-slate-500 whitespace-nowrap">{row.payment_date}</td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap gap-1">
                                                        {row.reasons.map((r, i) => (
                                                            <span key={i} className="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/60 text-[10px] font-bold">
                                                                {r.label}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap gap-1">
                                                        {row.fee_types.map((ft) => (
                                                            <span key={ft.id} className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 text-[10px] font-semibold">
                                                                {ft.name}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 text-[11px] space-y-0.5">
                                                    {row.allocations_detail.map((a, i) => (
                                                        <div key={i} className="flex items-center justify-between gap-2 whitespace-nowrap">
                                                            <span className="font-mono text-slate-600 dark:text-slate-400">{a.invoice_number} ({a.installment})</span>
                                                            <span className="font-bold tabular-nums">{fmt(a.allocated_amount, symbol)}</span>
                                                        </div>
                                                    ))}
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
    );
}
