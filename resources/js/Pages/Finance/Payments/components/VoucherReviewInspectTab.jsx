import React, { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Flag,
    Printer,
    RefreshCw,
    Search,
    ShieldCheck,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';

export default function VoucherReviewInspectTab({
    reviewInspect = { summary: {}, items: [] },
    branchId,
    symbol = 'ريال',
    filters = {},
    onFilterChange,
    ui,
}) {
    const { fmt, inputCls, labelCls, cardCls, FieldError, ModalShell, ReviewBadge } = ui;
    const summary = reviewInspect?.summary || {};
    const items = reviewInspect?.items || [];

    const [searchInput, setSearchInput] = useState(filters.review_search || '');
    const [selectedKeys, setSelectedKeys] = useState([]);
    const [flagTarget, setFlagTarget] = useState(null);

    const flagForm = useForm({
        branch_id: branchId,
        voucher_type: '',
        voucher_id: '',
        review_notes: '',
    });

    const keyOf = (row) => `${row.voucher_type}:${row.voucher_id}`;
    const selectableItems = useMemo(() => items.filter((r) => r.review_status !== 'reviewed'), [items]);
    const allSelected = selectableItems.length > 0 && selectableItems.every((r) => selectedKeys.includes(keyOf(r)));

    const toggleKey = (key) => {
        setSelectedKeys((prev) => (prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key]));
    };

    const handleApproveSingle = (row) => {
        router.post(
            route('finance.voucher-review.mark-reviewed'),
            {
                branch_id: branchId,
                voucher_type: row.voucher_type,
                voucher_id: row.voucher_id,
            },
            { preserveScroll: true }
        );
    };

    const handleBulkApprove = () => {
        const payload = selectedKeys.map((k) => {
            const [voucher_type, voucher_id] = k.split(':');
            return { voucher_type, voucher_id: Number(voucher_id) };
        });
        if (!payload.length) return;
        router.post(
            route('finance.voucher-review.bulk-review'),
            { branch_id: branchId, items: payload },
            { preserveScroll: true, onSuccess: () => setSelectedKeys([]) }
        );
    };

    const openFlagModal = (row) => {
        flagForm.clearErrors();
        flagForm.setData({
            branch_id: branchId,
            voucher_type: row.voucher_type,
            voucher_id: row.voucher_id,
            review_notes: row.review_notes || '',
        });
        setFlagTarget(row);
    };

    const submitFlag = (e) => {
        e.preventDefault();
        flagForm.post(route('finance.voucher-review.flag'), {
            preserveScroll: true,
            onSuccess: () => {
                setFlagTarget(null);
                flagForm.reset('review_notes');
            },
        });
    };

    return (
        <div className="space-y-4">
            {/* Summary KPIs */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div className={`${cardCls} p-3.5 text-center`}>
                    <p className="text-[11px] font-bold text-slate-500">غير مراجعة</p>
                    <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{summary.unreviewed_count || 0}</p>
                </div>
                <div className={`${cardCls} p-3.5 text-center`}>
                    <p className="text-[11px] font-bold text-slate-500">بها تنبيهات فحص</p>
                    <p className="text-xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{summary.anomalies_count || 0}</p>
                </div>
                <div className={`${cardCls} p-3.5 text-center`}>
                    <p className="text-[11px] font-bold text-slate-500">معلّمة بملاحظة</p>
                    <p className="text-xl font-bold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{summary.flagged_count || 0}</p>
                </div>
                <div className={`${cardCls} p-3.5 text-center`}>
                    <p className="text-[11px] font-bold text-slate-500">مراجَعة ومعتمدة</p>
                    <p className="text-xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{summary.reviewed_count || 0}</p>
                </div>
            </div>

            {/* Filter Bar */}
            <div className={`${cardCls} p-4 flex flex-col lg:flex-row lg:items-end justify-between gap-3`}>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 flex-1">
                    <div>
                        <label className={labelCls}>بحث</label>
                        <div className="flex gap-1.5">
                            <div className="relative flex-1">
                                <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    value={searchInput}
                                    onChange={(e) => setSearchInput(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && onFilterChange({ tab: 'review_inspect', review_search: searchInput })}
                                    placeholder="رقم السند أو الطالب..."
                                    className={`${inputCls} pr-8 text-xs`}
                                />
                            </div>
                            <button
                                type="button"
                                onClick={() => onFilterChange({ tab: 'review_inspect', review_search: searchInput })}
                                className="px-2.5 py-2 rounded-md bg-emerald-600 text-white text-xs font-bold"
                            >
                                بحث
                            </button>
                        </div>
                    </div>
                    <div>
                        <label className={labelCls}>نوع السند</label>
                        <FinanceSelect
                            value={filters.review_voucher_type || ''}
                            onChange={(e) => onFilterChange({ tab: 'review_inspect', review_voucher_type: e.target.value })}
                            className={`${inputCls} text-xs`}
                        >
                            <option value="">الكل</option>
                            <option value="student_payment">سندات القبض والاسترداد</option>
                            <option value="transfer_voucher">سندات التحويل</option>
                        </FinanceSelect>
                    </div>
                    <div>
                        <label className={labelCls}>حالة المراجعة</label>
                        <FinanceSelect
                            value={filters.review_status || ''}
                            onChange={(e) => onFilterChange({ tab: 'review_inspect', review_status: e.target.value })}
                            className={`${inputCls} text-xs`}
                        >
                            <option value="">كل الحالات</option>
                            <option value="unreviewed">غير مراجع</option>
                            <option value="flagged">به ملاحظة</option>
                            <option value="reviewed">مراجع ومعتمد</option>
                        </FinanceSelect>
                    </div>
                    <div className="flex items-end pb-1">
                        <label className="inline-flex items-center gap-2 text-xs font-bold text-amber-800 dark:text-amber-300 cursor-pointer">
                            <input
                                type="checkbox"
                                className="rounded text-amber-600"
                                checked={Boolean(filters.anomaly_only)}
                                onChange={(e) => onFilterChange({ tab: 'review_inspect', anomaly_only: e.target.checked ? '1' : '' })}
                            />
                            عرض التنبيهات فقط
                        </label>
                    </div>
                </div>

                <div className="flex items-center gap-2 shrink-0">
                    {selectedKeys.length > 0 && (
                        <button
                            type="button"
                            onClick={handleBulkApprove}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold"
                        >
                            <ShieldCheck size={14} /> اعتماد المحدد ({selectedKeys.length})
                        </button>
                    )}
                    <a
                        href={route('finance.voucher-review.audit.pdf', { branch_id: branchId })}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold"
                    >
                        <Printer size={14} /> تقرير PDF
                    </a>
                </div>
            </div>

            {/* Table */}
            <div className={`${cardCls} overflow-hidden`}>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm text-right">
                        <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                            <tr>
                                <th className="px-3 py-3 w-10">
                                    <input
                                        type="checkbox"
                                        className="rounded border-slate-300 text-emerald-600"
                                        disabled={selectableItems.length === 0}
                                        checked={allSelected}
                                        onChange={(e) => setSelectedKeys(e.target.checked ? selectableItems.map(keyOf) : [])}
                                    />
                                </th>
                                <th className="px-4 py-3">رقم السند</th>
                                <th className="px-4 py-3">الأطراف</th>
                                <th className="px-4 py-3">المبلغ</th>
                                <th className="px-4 py-3">التاريخ</th>
                                <th className="px-4 py-3">نتائج الفحص التلقائي</th>
                                <th className="px-4 py-3">حالة المراجعة</th>
                                <th className="px-4 py-3 text-center">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {items.length === 0 ? (
                                <tr><td colSpan={8} className="text-center py-12 text-slate-400 text-sm">لا توجد سندات مطابقة للفحص</td></tr>
                            ) : (
                                items.map((row) => {
                                    const k = keyOf(row);
                                    const isReviewed = row.review_status === 'reviewed';
                                    return (
                                        <tr key={k} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3 py-3">
                                                {!isReviewed && (
                                                    <input
                                                        type="checkbox"
                                                        className="rounded border-slate-300 text-emerald-600"
                                                        checked={selectedKeys.includes(k)}
                                                        onChange={() => toggleKey(k)}
                                                    />
                                                )}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="font-mono font-bold text-slate-900 dark:text-white text-xs">{row.voucher_number}</div>
                                                <div className="text-[10px] text-slate-500 mt-0.5">
                                                    {row.voucher_type === 'transfer_voucher' ? 'سند تحويل' : 'سند قبض/استرداد'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-xs font-semibold text-slate-800 dark:text-slate-200">{row.party_label}</td>
                                            <td className="px-4 py-3 font-bold tabular-nums whitespace-nowrap text-xs">{fmt(row.amount, symbol)}</td>
                                            <td className="px-4 py-3 font-mono text-xs text-slate-500 whitespace-nowrap tabular-nums">{row.voucher_date}</td>
                                            <td className="px-4 py-3">
                                                {row.anomalies?.length > 0 ? (
                                                    <div className="flex flex-wrap gap-1">
                                                        {row.anomalies.map((a, i) => (
                                                            <span
                                                                key={i}
                                                                className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[10px] font-bold ${
                                                                    a.severity === 'error'
                                                                        ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'
                                                                        : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60'
                                                                }`}
                                                            >
                                                                <AlertTriangle size={10} /> {a.label}
                                                            </span>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                                        <CheckCircle2 size={12} /> سليم محاسبياً
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="space-y-0.5">
                                                    <ReviewBadge status={row.review_status} />
                                                    {row.review_notes && (
                                                        <p className="text-[10px] text-slate-500 max-w-[180px] truncate" title={row.review_notes}>
                                                            {row.review_notes}
                                                        </p>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="flex items-center justify-center gap-1">
                                                    {!isReviewed && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleApproveSingle(row)}
                                                            className="inline-flex items-center gap-1 px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold"
                                                        >
                                                            <ShieldCheck size={11} /> اعتماد
                                                        </button>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() => openFlagModal(row)}
                                                        className="inline-flex items-center gap-1 px-2 py-1 rounded bg-amber-50 hover:bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 text-[11px] font-bold"
                                                    >
                                                        <Flag size={11} /> ملاحظة
                                                    </button>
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

            {/* Flag Modal */}
            {flagTarget && (
                <ModalShell
                    title="تسجيل ملاحظة تدقيقية"
                    subtitle={flagTarget.voucher_number}
                    tone="amber"
                    icon={Flag}
                    onClose={() => setFlagTarget(null)}
                >
                    <form onSubmit={submitFlag} className="space-y-3.5">
                        <div>
                            <label className={labelCls}>ملاحظة المراجع (إلزامية)</label>
                            <textarea
                                required
                                rows={3}
                                value={flagForm.data.review_notes}
                                onChange={(e) => flagForm.setData('review_notes', e.target.value)}
                                className={inputCls}
                                placeholder="اذكر سبب التعليق أو المطلوب مراجعته..."
                            />
                            <FieldError message={flagForm.errors.review_notes} />
                        </div>
                        <button
                            type="submit"
                            disabled={flagForm.processing || !flagForm.data.review_notes.trim()}
                            className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-amber-600 hover:bg-amber-700 text-white font-bold text-sm disabled:opacity-50"
                        >
                            {flagForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            حفظ الملاحظة وتعليم السند
                        </button>
                    </form>
                </ModalShell>
            )}
        </div>
    );
}
