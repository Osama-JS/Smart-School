import React, { useMemo, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Download, Pencil, Printer, RefreshCw, X } from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';
const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500';

const SPONSOR_TYPES = {
    charity: 'مؤسسة خيرية',
    company: 'شركة / قطاع خاص',
    government: 'جهة حكومية',
    individual: 'متبرع فرد',
};

export default function GeneralBudgetReportsSection({
    tab,
    revenueBudgetReport,
    cashFlowBudgetReport,
    discountsBudgetReport,
    canManageBudgets = false,
    filters = {},
    symbol = 'ريال',
}) {
    const [showBudgetModal, setShowBudgetModal] = useState(false);

    const budgetQuery = useMemo(
        () =>
            new URLSearchParams(
                Object.entries({
                    branch_id: filters.branch_id,
                    academic_year_id: filters.academic_year_id,
                }).filter(([, v]) => v !== '' && v !== null && v !== undefined)
            ).toString(),
        [filters.branch_id, filters.academic_year_id]
    );

    const budgetForm = useForm({
        branch_id: filters.branch_id || '',
        academic_year_id: filters.academic_year_id || '',
        budgets: [],
    });

    const openBudgetModal = () => {
        const rows = revenueBudgetReport?.rows || [];
        budgetForm.clearErrors();
        budgetForm.setData({
            branch_id: filters.branch_id || '',
            academic_year_id: filters.academic_year_id || '',
            budgets: rows.map((r) => ({
                fee_type_id: r.fee_type_id,
                fee_type_name: r.fee_type_name,
                target_amount: r.target_amount ?? 0,
                notes: r.notes || '',
            })),
        });
        setShowBudgetModal(true);
    };

    const updateBudgetRow = (idx, field, value) => {
        const next = [...budgetForm.data.budgets];
        next[idx] = { ...next[idx], [field]: value };
        budgetForm.setData('budgets', next);
    };

    const submitBudgets = (e) => {
        e.preventDefault();
        budgetForm.post(route('finance.reports.revenue-budgets.save'), {
            preserveScroll: true,
            onSuccess: () => setShowBudgetModal(false),
        });
    };

    if (tab === 'general_revenue_budget') {
        const rows = revenueBudgetReport?.rows || [];
        const t = revenueBudgetReport?.totals || {};

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">موازنة الإيرادات (المخطط مقابل المفوتر والمحصّل)</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">مقارنة المبالغ المستهدفة لكل بند رسوم مع الفعلي المحصّل والانحرافات.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {canManageBudgets && filters.academic_year_id && (
                            <button
                                type="button"
                                onClick={openBudgetModal}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold transition-colors"
                            >
                                <Pencil size={13} /> تحديد / تعديل الموازنة المستهدفة
                            </button>
                        )}
                        <a
                            href={`${route('finance.reports.revenue-budget.csv')}${budgetQuery ? `?${budgetQuery}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.revenue-budget.pdf')}${budgetQuery ? `?${budgetQuery}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold"
                        >
                            <Printer size={13} /> طباعة PDF
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-slate-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المستهدف (الموازنة)</p>
                        <p className="text-sm font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fmt(t.target_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-sky-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المفوتر فعلياً</p>
                        <p className="text-sm font-bold text-sky-700 dark:text-sky-400 mt-1 tabular-nums">{fmt(t.billed_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المحصّل فعلياً</p>
                        <p className="text-sm font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{fmt(t.collected_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-amber-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الانحراف (المحصّل − المخطط)</p>
                        <p className={`text-sm font-bold mt-1 tabular-nums ${Number(t.variance_total || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'}`}>
                            {fmt(t.variance_total, symbol)}
                        </p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-teal-500`}>
                        <p className="text-[11px] font-bold text-slate-500">نسبة التحقق</p>
                        <p className="text-lg font-bold text-teal-700 dark:text-teal-400 mt-1 tabular-nums">{t.achievement_rate || 0}%</p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-2.5">بند الرسوم</th>
                                    <th className="px-4 py-2.5">المستهدف (الموازنة)</th>
                                    <th className="px-4 py-2.5">المفوتر فعلياً</th>
                                    <th className="px-4 py-2.5">المحصّل فعلياً</th>
                                    <th className="px-4 py-2.5">الانحراف</th>
                                    <th className="px-4 py-2.5 w-44">نسبة التحقق</th>
                                    <th className="px-4 py-2.5">ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.length === 0 ? (
                                    <tr><td colSpan={7} className="text-center py-8 text-slate-400">لا توجد بنود رسوم مسجلة</td></tr>
                                ) : (
                                    rows.map((row, idx) => (
                                        <tr key={row.fee_type_id ?? `gen_${idx}`} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 font-bold text-slate-900 dark:text-white">
                                                {row.fee_type_name}
                                                {row.fee_type_code && <span className="block text-[10px] font-mono text-slate-400">{row.fee_type_code}</span>}
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums font-semibold">{fmt(row.target_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-sky-700 font-semibold">{fmt(row.billed_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-emerald-700 font-bold">{fmt(row.collected_amount, symbol)}</td>
                                            <td className={`px-4 py-2.5 tabular-nums font-bold ${Number(row.variance_vs_target || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'}`}>
                                                {fmt(row.variance_vs_target, symbol)}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <div className="flex items-center gap-2">
                                                    <div className="flex-1 h-1.5 bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                        <div
                                                            className={`h-full ${row.achievement_rate >= 100 ? 'bg-emerald-600' : row.achievement_rate >= 60 ? 'bg-teal-600' : 'bg-amber-500'}`}
                                                            style={{ width: `${Math.min(100, Math.max(0, row.achievement_rate || 0))}%` }}
                                                        />
                                                    </div>
                                                    <span className="tabular-nums font-bold text-[11px]">{row.achievement_rate}%</span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-500">{row.notes || '—'}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 font-bold">
                                <tr>
                                    <td className="px-4 py-2.5">الإجمالي العام</td>
                                    <td className="px-4 py-2.5 tabular-nums">{fmt(t.target_total, symbol)}</td>
                                    <td className="px-4 py-2.5 tabular-nums text-sky-700">{fmt(t.billed_total, symbol)}</td>
                                    <td className="px-4 py-2.5 tabular-nums text-emerald-700">{fmt(t.collected_total, symbol)}</td>
                                    <td className={`px-4 py-2.5 tabular-nums ${Number(t.variance_total || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'}`}>{fmt(t.variance_total, symbol)}</td>
                                    <td className="px-4 py-2.5 tabular-nums">{t.achievement_rate || 0}%</td>
                                    <td>—</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                {showBudgetModal && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-[2px]" onClick={() => setShowBudgetModal(false)}>
                        <div onClick={(e) => e.stopPropagation()} className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-2xl max-h-[90vh] flex flex-col shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex items-center justify-between">
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">تحديد الموازنة المستهدفة لبنود الرسوم</h3>
                                    <p className="text-[11px] text-slate-500 mt-0.5">أدخل المبلغ المستهدف للعام الدراسي المحدد لكل بند رسوم.</p>
                                </div>
                                <button type="button" onClick={() => setShowBudgetModal(false)} className="p-1.5 rounded text-slate-400 hover:bg-slate-200/70 dark:hover:bg-slate-700">
                                    <X size={16} />
                                </button>
                            </div>
                            <form onSubmit={submitBudgets} className="p-5 overflow-y-auto space-y-3">
                                <div className="space-y-2">
                                    {budgetForm.data.budgets.map((row, idx) => (
                                        <div key={row.fee_type_id ?? `b_${idx}`} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center p-2.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/40">
                                            <div className="sm:col-span-4 text-xs font-bold text-slate-800 dark:text-slate-100">
                                                {row.fee_type_name}
                                            </div>
                                            <div className="sm:col-span-3">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    required
                                                    value={row.target_amount}
                                                    onChange={(e) => updateBudgetRow(idx, 'target_amount', e.target.value)}
                                                    placeholder="المستهدف"
                                                    className={`${inputCls} tabular-nums font-bold`}
                                                />
                                            </div>
                                            <div className="sm:col-span-5">
                                                <input
                                                    type="text"
                                                    value={row.notes}
                                                    onChange={(e) => updateBudgetRow(idx, 'notes', e.target.value)}
                                                    placeholder="ملاحظات (اختياري)"
                                                    className={inputCls}
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-700">
                                    <button type="button" onClick={() => setShowBudgetModal(false)} className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        إلغاء
                                    </button>
                                    <button type="submit" disabled={budgetForm.processing} className="inline-flex items-center gap-1.5 px-5 py-2 rounded-md bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold disabled:opacity-50">
                                        {budgetForm.processing && <RefreshCw size={13} className="animate-spin" />}
                                        حفظ الموازنة
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}
            </div>
        );
    }

    if (tab === 'general_cashflow_budget') {
        const months = cashFlowBudgetReport?.months || [];
        const t = cashFlowBudgetReport?.totals || {};

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">موازنة التدفقات النقدية الشهرية</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">مقارنة الأقساط المستحقة شهرياً مع صافي سندات القبض المرحلة بعد الاستردادات.</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <a
                            href={`${route('finance.reports.cashflow-budget.csv')}${budgetQuery ? `?${budgetQuery}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.cashflow-budget.pdf')}${budgetQuery ? `?${budgetQuery}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold"
                        >
                            <Printer size={13} /> طباعة PDF
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-sky-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المتوقع (الأقساط)</p>
                        <p className="text-sm font-bold text-sky-700 dark:text-sky-400 mt-1 tabular-nums">{fmt(t.expected_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي المقبوضات</p>
                        <p className="text-sm font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{fmt(t.receipts_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-rose-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الاستردادات</p>
                        <p className="text-sm font-bold text-rose-600 mt-1 tabular-nums">{fmt(t.refunds_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-teal-500`}>
                        <p className="text-[11px] font-bold text-slate-500">صافي التدفق الفعلي</p>
                        <p className="text-sm font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fmt(t.actual_net_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-amber-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الفجوة الإجمالية</p>
                        <p className={`text-sm font-bold mt-1 tabular-nums ${Number(t.variance_total || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'}`}>
                            {fmt(t.variance_total, symbol)}
                        </p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-3 py-2.5">الشهر</th>
                                    <th className="px-3 py-2.5">الأقساط</th>
                                    <th className="px-3 py-2.5">المتوقع تحصيله</th>
                                    <th className="px-3 py-2.5">السندات</th>
                                    <th className="px-3 py-2.5">المحصّل</th>
                                    <th className="px-3 py-2.5">الاستردادات</th>
                                    <th className="px-3 py-2.5">صافي الفعلي</th>
                                    <th className="px-3 py-2.5">الفجوة</th>
                                    <th className="px-3 py-2.5">التحقيق</th>
                                    <th className="px-3 py-2.5">المتوقع التراكمي</th>
                                    <th className="px-3 py-2.5">الفعلي التراكمي</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {months.length === 0 ? (
                                    <tr><td colSpan={11} className="text-center py-8 text-slate-400">لا توجد بيانات أقساط أو سندات لهذا العام</td></tr>
                                ) : (
                                    months.map((m) => (
                                        <tr key={m.month} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3 py-2.5 font-mono font-bold text-slate-900 dark:text-white">{m.month}</td>
                                            <td className="px-3 py-2.5 tabular-nums">{m.installments_count}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-sky-700 font-semibold">{fmt(m.expected_amount, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums">{m.receipts_count}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-emerald-700">{fmt(m.receipts_amount, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums text-rose-600">{fmt(m.refunds_amount, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums font-bold">{fmt(m.actual_net, symbol)}</td>
                                            <td className={`px-3 py-2.5 tabular-nums font-bold ${Number(m.variance || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'}`}>{fmt(m.variance, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums font-bold">{m.achievement_rate}%</td>
                                            <td className="px-3 py-2.5 tabular-nums text-slate-600">{fmt(m.cumulative_expected, symbol)}</td>
                                            <td className="px-3 py-2.5 tabular-nums font-bold text-teal-700">{fmt(m.cumulative_actual, symbol)}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                            <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 font-bold">
                                <tr>
                                    <td colSpan={2} className="px-3 py-2.5">الإجمالي</td>
                                    <td className="px-3 py-2.5 tabular-nums text-sky-700">{fmt(t.expected_total, symbol)}</td>
                                    <td>—</td>
                                    <td className="px-3 py-2.5 tabular-nums text-emerald-700">{fmt(t.receipts_total, symbol)}</td>
                                    <td className="px-3 py-2.5 tabular-nums text-rose-600">{fmt(t.refunds_total, symbol)}</td>
                                    <td className="px-3 py-2.5 tabular-nums">{fmt(t.actual_net_total, symbol)}</td>
                                    <td className={`px-3 py-2.5 tabular-nums ${Number(t.variance_total || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'}`}>{fmt(t.variance_total, symbol)}</td>
                                    <td className="px-3 py-2.5 tabular-nums">{t.achievement_rate || 0}%</td>
                                    <td colSpan={2}>—</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        );
    }

    if (tab === 'general_discounts_budget') {
        const s = discountsBudgetReport?.summary || {};
        const discountsByRule = discountsBudgetReport?.discounts_by_rule || [];
        const sponsors = discountsBudgetReport?.sponsors || [];

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">موازنة الخصومات والمنح وكفالات الجهات المانحة</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">
                            خطة التخفيضات النشطة: <strong>{s.discount_plan_name || 'غير محددة'}</strong>
                            {s.discount_plan_max_percent !== null && s.discount_plan_max_percent !== undefined && (
                                <span className="mx-2">(السقف الأقصى للنسبة: {s.discount_plan_max_percent}%)</span>
                            )}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <a
                            href={`${route('finance.reports.discounts-budget.csv')}${budgetQuery ? `?${budgetQuery}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.discounts-budget.pdf')}${budgetQuery ? `?${budgetQuery}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold"
                        >
                            <Printer size={13} /> طباعة PDF
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-indigo-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي الخصومات المعتمدة</p>
                        <p className="text-sm font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{fmt(s.discounts_total, symbol)}</p>
                        <p className="text-[10px] text-slate-400 mt-0.5 tabular-nums">{s.discount_percent_of_gross || 0}% من إجمالي الرسوم</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-slate-500`}>
                        <p className="text-[11px] font-bold text-slate-500">سقف خطة التخفيضات</p>
                        <p className="text-sm font-bold text-slate-900 dark:text-white mt-1 tabular-nums">
                            {s.discount_plan_budget_cap ? fmt(s.discount_plan_budget_cap, symbol) : 'غير محدد'}
                        </p>
                        {s.discount_plan_utilization !== null && s.discount_plan_utilization !== undefined && (
                            <p className="text-[10px] font-bold text-indigo-700 mt-0.5 tabular-nums">استهلاك: {s.discount_plan_utilization}%</p>
                        )}
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-teal-500`}>
                        <p className="text-[11px] font-bold text-slate-500">مجموع سقوف الجهات المانحة</p>
                        <p className="text-sm font-bold text-teal-700 dark:text-teal-400 mt-1 tabular-nums">{fmt(s.sponsors_cap_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-amber-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الكفالات الممنوحة</p>
                        <p className="text-sm font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">{fmt(s.sponsors_sponsored_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المحصّل من الجهات</p>
                        <p className="text-sm font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{fmt(s.sponsors_paid_total, symbol)}</p>
                        <p className="text-[10px] text-rose-600 mt-0.5 tabular-nums">متبقي: {fmt(s.sponsors_remaining_total, symbol)}</p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                        توزيع الخصومات المعتمدة حسب القاعدة
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-2.5">قاعدة / عنوان الخصم</th>
                                    <th className="px-4 py-2.5">النوع</th>
                                    <th className="px-4 py-2.5">العدد</th>
                                    <th className="px-4 py-2.5">الإجمالي</th>
                                    <th className="px-4 py-2.5">النسبة من الخصومات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {discountsByRule.length === 0 ? (
                                    <tr><td colSpan={5} className="text-center py-8 text-slate-400">لا توجد خصومات معتمدة لهذا العام</td></tr>
                                ) : (
                                    discountsByRule.map((row) => (
                                        <tr key={row.rule_name}>
                                            <td className="px-4 py-2.5 font-bold">{row.rule_name}</td>
                                            <td className="px-4 py-2.5">
                                                <span className={`px-2 py-0.5 rounded border text-[10px] font-bold ${row.is_rule ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-100 text-slate-600 border-slate-200'}`}>
                                                    {row.is_rule ? 'قاعدة معتمدة' : 'مخصص'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums">{row.discounts_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold text-indigo-700">{fmt(row.total_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold">{row.share_percent}%</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                        موازنة سقوف الجهات المانحة واستهلاكها
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-2.5">الجهة المانحة</th>
                                    <th className="px-4 py-2.5">النوع</th>
                                    <th className="px-4 py-2.5">الطلاب</th>
                                    <th className="px-4 py-2.5">السقف السنوي</th>
                                    <th className="px-4 py-2.5">الممنوح</th>
                                    <th className="px-4 py-2.5">المحصّل</th>
                                    <th className="px-4 py-2.5">المتبقي</th>
                                    <th className="px-4 py-2.5 w-44">نسبة الاستهلاك</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {sponsors.length === 0 ? (
                                    <tr><td colSpan={8} className="text-center py-8 text-slate-400">لا توجد جهات مانحة مسجلة</td></tr>
                                ) : (
                                    sponsors.map((sp) => {
                                        const pctVal = sp.utilization_percent;
                                        const barCls = pctVal >= 100 ? 'bg-rose-600' : pctVal >= 85 ? 'bg-amber-500' : 'bg-teal-600';
                                        return (
                                            <tr key={sp.sponsor_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-2.5 font-bold">{sp.name}</td>
                                                <td className="px-4 py-2.5">{SPONSOR_TYPES[sp.sponsor_type] || sp.sponsor_type}</td>
                                                <td className="px-4 py-2.5 tabular-nums font-semibold">{sp.students_count}</td>
                                                <td className="px-4 py-2.5 tabular-nums">{sp.annual_budget_cap !== null ? fmt(sp.annual_budget_cap, symbol) : 'غير محدد'}</td>
                                                <td className="px-4 py-2.5 tabular-nums font-bold">{fmt(sp.sponsored_amount, symbol)}</td>
                                                <td className="px-4 py-2.5 tabular-nums font-bold text-emerald-700">{fmt(sp.paid_amount, symbol)}</td>
                                                <td className="px-4 py-2.5 tabular-nums font-bold text-rose-600">{fmt(sp.remaining_amount, symbol)}</td>
                                                <td className="px-4 py-2.5">
                                                    {pctVal !== null && pctVal !== undefined ? (
                                                        <div className="space-y-1">
                                                            <div className="flex justify-between text-[10px] font-bold tabular-nums">
                                                                <span>المتاح: {fmt(sp.budget_remaining, symbol)}</span>
                                                                <span>{pctVal}%</span>
                                                            </div>
                                                            <div className="h-1.5 bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                                <div className={`h-full ${barCls}`} style={{ width: `${Math.min(100, pctVal)}%` }} />
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <span className="text-slate-400">غير محدد</span>
                                                    )}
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

    return null;
}
