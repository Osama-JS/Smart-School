import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import {
    History,
    LockOpen,
    Printer,
    RefreshCw,
    Search,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';

export default function VoucherReviewReleaseTab({
    reviewLocked = [],
    reviewLogs = [],
    branchId,
    symbol = 'ريال',
    filters = {},
    onFilterChange,
    ui,
}) {
    const { fmt, inputCls, labelCls, cardCls, FieldError, ModalShell } = ui;

    const [searchInput, setSearchInput] = useState(filters.release_search || '');
    const [selectedKeys, setSelectedKeys] = useState([]);
    const [releaseModal, setReleaseModal] = useState(null); // { mode: 'single'|'bulk', item?, items? }

    const releaseForm = useForm({
        branch_id: branchId,
        voucher_type: '',
        voucher_id: '',
        items: [],
        reason: '',
    });

    const keyOf = (row) => `${row.voucher_type}:${row.voucher_id}`;
    const allSelected = reviewLocked.length > 0 && reviewLocked.every((r) => selectedKeys.includes(keyOf(r)));

    const toggleKey = (key) => {
        setSelectedKeys((prev) => (prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key]));
    };

    const openSingleRelease = (row) => {
        releaseForm.clearErrors();
        releaseForm.setData({
            branch_id: branchId,
            voucher_type: row.voucher_type,
            voucher_id: row.voucher_id,
            items: [],
            reason: '',
        });
        setReleaseModal({ mode: 'single', item: row });
    };

    const openBulkRelease = () => {
        const items = selectedKeys.map((k) => {
            const [voucher_type, voucher_id] = k.split(':');
            return { voucher_type, voucher_id: Number(voucher_id) };
        });
        if (!items.length) return;
        releaseForm.clearErrors();
        releaseForm.setData({
            branch_id: branchId,
            voucher_type: '',
            voucher_id: '',
            items,
            reason: '',
        });
        setReleaseModal({ mode: 'bulk', items });
    };

    const submitRelease = (e) => {
        e.preventDefault();
        const routeName =
            releaseModal?.mode === 'bulk'
                ? 'finance.voucher-review.bulk-release'
                : 'finance.voucher-review.release';

        releaseForm.post(route(routeName), {
            preserveScroll: true,
            onSuccess: () => {
                setReleaseModal(null);
                setSelectedKeys([]);
                releaseForm.reset('reason');
            },
        });
    };

    const actionLabel = (action) => {
        if (action === 'reviewed') return { text: 'اعتماد مراجعة', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60' };
        if (action === 'flagged') return { text: 'تعليم بملاحظة', cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60' };
        return { text: 'تحرير مراجعة', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60' };
    };

    return (
        <div className="space-y-4">
            {/* Toolbar */}
            <div className={`${cardCls} p-4 flex flex-col lg:flex-row lg:items-end justify-between gap-3`}>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 flex-1 max-w-2xl">
                    <div>
                        <label className={labelCls}>بحث في السندات المراجَعة</label>
                        <div className="flex gap-1.5">
                            <div className="relative flex-1">
                                <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    value={searchInput}
                                    onChange={(e) => setSearchInput(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && onFilterChange({ tab: 'review_release', release_search: searchInput })}
                                    placeholder="رقم السند أو الطالب..."
                                    className={`${inputCls} pr-8 text-xs`}
                                />
                            </div>
                            <button
                                type="button"
                                onClick={() => onFilterChange({ tab: 'review_release', release_search: searchInput })}
                                className="px-3 py-2 rounded-md bg-slate-900 dark:bg-emerald-600 text-white text-xs font-bold"
                            >
                                بحث
                            </button>
                        </div>
                    </div>
                    <div>
                        <label className={labelCls}>نوع السند</label>
                        <FinanceSelect
                            value={filters.release_voucher_type || ''}
                            onChange={(e) => onFilterChange({ tab: 'review_release', release_voucher_type: e.target.value })}
                            className={`${inputCls} text-xs`}
                        >
                            <option value="">الكل</option>
                            <option value="student_payment">سندات القبض والاسترداد</option>
                            <option value="transfer_voucher">سندات التحويل</option>
                        </FinanceSelect>
                    </div>
                </div>

                <div className="flex items-center gap-2 shrink-0">
                    {selectedKeys.length > 0 && (
                        <button
                            type="button"
                            onClick={openBulkRelease}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold"
                        >
                            <LockOpen size={14} /> تحرير المحدد ({selectedKeys.length})
                        </button>
                    )}
                    <a
                        href={route('finance.voucher-review.audit.pdf', { branch_id: branchId })}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold"
                    >
                        <Printer size={14} /> سجل التدقيق PDF
                    </a>
                </div>
            </div>

            {/* Locked Reviewed Vouchers */}
            <div className={`${cardCls} overflow-hidden`}>
                <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between">
                    <h3 className="text-xs font-bold text-slate-800 dark:text-white">السندات المراجَعة والمقفلة تدقيقياً</h3>
                    <span className="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 text-[10px] font-bold tabular-nums">
                        {reviewLocked.length}
                    </span>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm text-right">
                        <thead className="bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                            <tr>
                                <th className="px-3 py-3 w-10">
                                    <input
                                        type="checkbox"
                                        className="rounded border-slate-300 text-rose-600"
                                        disabled={reviewLocked.length === 0}
                                        checked={allSelected}
                                        onChange={(e) => setSelectedKeys(e.target.checked ? reviewLocked.map(keyOf) : [])}
                                    />
                                </th>
                                <th className="px-4 py-3">رقم السند</th>
                                <th className="px-4 py-3">النوع</th>
                                <th className="px-4 py-3">الأطراف</th>
                                <th className="px-4 py-3">المبلغ</th>
                                <th className="px-4 py-3">تمت المراجعة بواسطة</th>
                                <th className="px-4 py-3">تاريخ المراجعة</th>
                                <th className="px-4 py-3 text-center">تحرير</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {reviewLocked.length === 0 ? (
                                <tr><td colSpan={8} className="text-center py-10 text-slate-400 text-sm">لا توجد سندات مراجَعة حالياً</td></tr>
                            ) : (
                                reviewLocked.map((row) => {
                                    const k = keyOf(row);
                                    return (
                                        <tr key={k} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-3 py-3">
                                                <input
                                                    type="checkbox"
                                                    className="rounded border-slate-300 text-rose-600"
                                                    checked={selectedKeys.includes(k)}
                                                    onChange={() => toggleKey(k)}
                                                />
                                            </td>
                                            <td className="px-4 py-3 font-mono font-bold text-xs text-slate-900 dark:text-white">{row.voucher_number}</td>
                                            <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                                {row.voucher_type === 'transfer_voucher' ? 'سند تحويل' : 'سند قبض/استرداد'}
                                            </td>
                                            <td className="px-4 py-3 text-xs font-semibold">{row.party_label}</td>
                                            <td className="px-4 py-3 font-bold tabular-nums text-xs">{fmt(row.amount, symbol)}</td>
                                            <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{row.reviewed_by_name || '—'}</td>
                                            <td className="px-4 py-3 font-mono text-[11px] text-slate-500">{row.reviewed_at || '—'}</td>
                                            <td className="px-4 py-3 text-center">
                                                <button
                                                    type="button"
                                                    onClick={() => openSingleRelease(row)}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 text-[11px] font-bold transition-colors duration-150"
                                                >
                                                    <LockOpen size={11} /> تحرير
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Audit Log */}
            <div className={`${cardCls} overflow-hidden`}>
                <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60 flex items-center gap-2">
                    <History size={14} className="text-slate-600 dark:text-slate-300" />
                    <h3 className="text-xs font-bold text-slate-800 dark:text-white">سجل تدقيق المراجعة والتحرير</h3>
                </div>
                <div className="overflow-x-auto max-h-80 overflow-y-auto">
                    <table className="w-full text-xs text-right">
                        <thead className="bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700/80 text-slate-600 dark:text-slate-300 sticky top-0">
                            <tr>
                                <th className="px-4 py-2.5">رقم السند</th>
                                <th className="px-4 py-2.5">الإجراء</th>
                                <th className="px-4 py-2.5">التحول</th>
                                <th className="px-4 py-2.5">السبب / الملاحظة</th>
                                <th className="px-4 py-2.5">بواسطة</th>
                                <th className="px-4 py-2.5">IP</th>
                                <th className="px-4 py-2.5">الوقت</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {reviewLogs.length === 0 ? (
                                <tr><td colSpan={7} className="text-center py-8 text-slate-400">لا توجد سجلات مراجعة بعد</td></tr>
                            ) : (
                                reviewLogs.map((log) => {
                                    const badge = actionLabel(log.action);
                                    return (
                                        <tr key={log.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2 font-mono font-bold text-slate-900 dark:text-white">{log.voucher_number}</td>
                                            <td className="px-4 py-2">
                                                <span className={`inline-flex px-1.5 py-0.5 rounded border text-[10px] font-bold ${badge.cls}`}>
                                                    {badge.text}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2 font-mono text-[10px] text-slate-500">{log.old_status} ← {log.new_status}</td>
                                            <td className="px-4 py-2 text-slate-700 dark:text-slate-300">{log.reason || '—'}</td>
                                            <td className="px-4 py-2">{log.performed_by?.name || '—'}</td>
                                            <td className="px-4 py-2 font-mono text-[10px] text-slate-500">{log.ip_address || '—'}</td>
                                            <td className="px-4 py-2 font-mono text-[10px] text-slate-500 whitespace-nowrap">{String(log.created_at || '').slice(0, 16).replace('T', ' ')}</td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Release Confirmation Modal */}
            {releaseModal && (
                <ModalShell
                    title={releaseModal.mode === 'bulk' ? `تحرير مراجعة (${releaseModal.items.length}) سند` : 'تحرير مراجعة السند'}
                    subtitle={releaseModal.mode === 'single' ? releaseModal.item?.voucher_number : undefined}
                    tone="rose"
                    icon={LockOpen}
                    onClose={() => setReleaseModal(null)}
                >
                    <form onSubmit={submitRelease} className="space-y-3.5">
                        <p className="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                            سيتم فك القفل التدقيقي وإعادة حالة السند إلى <strong>غير مراجع</strong>، مما يسمح بإعادة فحصه أو تعديل تاريخه أو إلغائه وفق الصلاحيات. سيُوثَّق السبب والمستخدم وعنوان IP في سجل التدقيق.
                        </p>
                        <div>
                            <label className={labelCls}>سبب تحرير المراجعة (إلزامي)</label>
                            <textarea
                                required
                                rows={3}
                                value={releaseForm.data.reason}
                                onChange={(e) => releaseForm.setData('reason', e.target.value)}
                                className={inputCls}
                                placeholder="مثال: تصحيح تاريخ السند أو إلغائه بعد اكتشاف خطأ في التخصيص..."
                            />
                            <FieldError message={releaseForm.errors.reason} />
                        </div>
                        <button
                            type="submit"
                            disabled={releaseForm.processing || !releaseForm.data.reason.trim()}
                            className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50"
                        >
                            {releaseForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            تأكيد تحرير المراجعة
                        </button>
                    </form>
                </ModalShell>
            )}
        </div>
    );
}
