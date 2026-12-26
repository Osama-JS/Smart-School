import React, { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeftRight,
    ArrowRight,
    Ban,
    CheckCircle2,
    Eye,
    FileText,
    Lock,
    Plus,
    Printer,
    RefreshCw,
    RotateCcw,
    Wallet,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

export default function TransfersTab({
    transfers = [],
    students = [],
    studentInvoices = {},
    branchId,
    symbol = 'ريال',
    can = {},
    filters = {},
    onFilterChange,
    ui,
}) {
    const { fmt, inputCls, labelCls, cardCls, FieldError, ModalShell, SearchableSelect, ReviewBadge } = ui;
    const today = new Date().toISOString().slice(0, 10);

    const [createType, setCreateType] = useState(null); // remaining_fees | paid_amount
    const [previewData, setPreviewData] = useState(null);
    const [previewError, setPreviewError] = useState('');
    const [previewLoading, setPreviewLoading] = useState(false);
    const [viewTransfer, setViewTransfer] = useState(null);
    const [reverseTarget, setReverseTarget] = useState(null);

    const form = useForm({
        branch_id: branchId,
        source_student_id: '',
        source_invoice_id: '',
        target_student_id: '',
        target_invoice_id: '',
        amount: '',
        transfer_date: today,
        reason: '',
        notes: '',
    });

    const reverseForm = useForm({ reversal_reason: '' });

    const sourceInvoices = useMemo(
        () => studentInvoices[String(form.data.source_student_id)] || [],
        [studentInvoices, form.data.source_student_id]
    );

    const targetInvoices = useMemo(
        () => studentInvoices[String(form.data.target_student_id)] || [],
        [studentInvoices, form.data.target_student_id]
    );

    const openCreateModal = (type) => {
        setCreateType(type);
        setPreviewData(null);
        setPreviewError('');
        form.clearErrors();
        form.setData({
            branch_id: branchId,
            source_student_id: '',
            source_invoice_id: '',
            target_student_id: '',
            target_invoice_id: '',
            amount: '',
            transfer_date: today,
            reason: '',
            notes: '',
        });
    };

    const runPreview = async () => {
        setPreviewError('');
        setPreviewData(null);
        if (!form.data.source_student_id || !form.data.target_student_id || !form.data.amount) {
            setPreviewError('يرجى تحديد الطالب المصدر والهدف وإدخال المبلغ أولاً.');
            return;
        }
        setPreviewLoading(true);
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(route('finance.transfers.preview'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    branch_id: branchId,
                    transfer_type: createType,
                    source_student_id: form.data.source_student_id,
                    source_invoice_id: form.data.source_invoice_id || null,
                    target_student_id: form.data.target_student_id,
                    target_invoice_id: form.data.target_invoice_id || null,
                    amount: form.data.amount,
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                setPreviewError(data?.message || 'تعذر معاينة أثر التحويل.');
            } else {
                setPreviewData(data);
            }
        } catch {
            setPreviewError('حدث خطأ أثناء الاتصال بالخادم للمعاينة.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const submitCreate = (e) => {
        e.preventDefault();
        const routeName =
            createType === 'paid_amount'
                ? 'finance.transfers.paid-amount.store'
                : 'finance.transfers.remaining-fees.store';

        form.post(route(routeName), {
            preserveScroll: true,
            onSuccess: () => {
                setCreateType(null);
                setPreviewData(null);
                setPreviewError('');
            },
        });
    };

    const submitReverse = (e) => {
        e.preventDefault();
        if (!reverseTarget) return;
        reverseForm.post(route('finance.transfers.reverse', reverseTarget.id), {
            preserveScroll: true,
            onSuccess: () => {
                setReverseTarget(null);
                reverseForm.reset();
            },
        });
    };

    return (
        <div className="space-y-4">
            {/* Toolbar */}
            <div className={`${cardCls} p-4 flex flex-col md:flex-row md:items-center justify-between gap-3`}>
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-xs font-bold text-slate-600 dark:text-slate-300">نوع التحويل:</span>
                    {[
                        { key: '', label: 'الكل' },
                        { key: 'remaining_fees', label: 'تحويل رسوم متبقية' },
                        { key: 'paid_amount', label: 'تحويل مبالغ مدفوعة' },
                    ].map((opt) => (
                        <button
                            key={opt.key || 'all'}
                            type="button"
                            onClick={() => onFilterChange({ tab: 'transfers', transfer_type: opt.key })}
                            className={`px-3 py-1.5 rounded-md text-xs font-bold border transition-colors duration-150 ${
                                (filters.transfer_type || '') === opt.key
                                    ? 'bg-slate-900 text-white border-slate-900 dark:bg-emerald-600 dark:border-emerald-600'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300 dark:border-slate-700'
                            }`}
                        >
                            {opt.label}
                        </button>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {can.transfer_fees && (
                        <button
                            type="button"
                            onClick={() => openCreateModal('remaining_fees')}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors duration-150"
                        >
                            <Plus size={14} /> تحويل رسوم متبقية
                        </button>
                    )}
                    {can.transfer_paid && (
                        <button
                            type="button"
                            onClick={() => openCreateModal('paid_amount')}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold transition-colors duration-150"
                        >
                            <ArrowLeftRight size={14} /> تحويل مبالغ مدفوعة
                        </button>
                    )}
                </div>
            </div>

            {/* Transfers Table */}
            <div className={`${cardCls} overflow-hidden`}>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm text-right">
                        <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                            <tr>
                                <th className="px-4 py-3 whitespace-nowrap">رقم السند</th>
                                <th className="px-4 py-3 whitespace-nowrap">النوع</th>
                                <th className="px-4 py-3 whitespace-nowrap">المصدر (من)</th>
                                <th className="px-4 py-3 whitespace-nowrap">الهدف (إلى)</th>
                                <th className="px-4 py-3 whitespace-nowrap">المبلغ</th>
                                <th className="px-4 py-3 whitespace-nowrap">التاريخ</th>
                                <th className="px-4 py-3 whitespace-nowrap">الحالة / المراجعة</th>
                                <th className="px-4 py-3 whitespace-nowrap text-center">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {transfers.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="text-center py-14 text-slate-400 text-sm">
                                        لا توجد سندات تحويل مسجلة
                                    </td>
                                </tr>
                            ) : (
                                transfers.map((t) => {
                                    const isPaid = t.transfer_type === 'paid_amount';
                                    const isReversed = t.status === 'reversed';
                                    const isReviewed = t.review_status === 'reviewed';
                                    const canReverse =
                                        !isReversed &&
                                        !isReviewed &&
                                        ((isPaid && can.transfer_paid) || (!isPaid && can.transfer_fees));

                                    return (
                                        <tr
                                            key={t.id}
                                            className={`hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors duration-150 ${
                                                isReversed ? 'opacity-70' : ''
                                            }`}
                                        >
                                            <td className="px-4 py-3 font-mono font-bold text-slate-900 dark:text-white whitespace-nowrap">
                                                {t.voucher_number}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <span
                                                    className={`inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[11px] font-bold ${
                                                        isPaid
                                                            ? 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800/60'
                                                            : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/60'
                                                    }`}
                                                >
                                                    {isPaid ? <Wallet size={11} /> : <FileText size={11} />}
                                                    {isPaid ? 'مبلغ مدفوع' : 'رسوم متبقية'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <div className="font-bold text-slate-900 dark:text-white">
                                                    {t.source_student?.user?.name || '—'}
                                                </div>
                                                <div className="font-mono text-[10px] text-slate-500">
                                                    {t.source_invoice?.invoice_number || '—'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <div className="font-bold text-slate-900 dark:text-white">
                                                    {t.target_student?.user?.name || '—'}
                                                </div>
                                                <div className="font-mono text-[10px] text-slate-500">
                                                    {t.target_invoice?.invoice_number || '—'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 font-bold tabular-nums whitespace-nowrap text-slate-900 dark:text-white">
                                                {fmt(t.amount, symbol)}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-slate-500 whitespace-nowrap tabular-nums">
                                                {String(t.transfer_date || '').slice(0, 10)}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="flex flex-col gap-1 items-start">
                                                    <span
                                                        className={`inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[10px] font-bold ${
                                                            isReversed
                                                                ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'
                                                                : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60'
                                                        }`}
                                                    >
                                                        {isReversed ? <Ban size={10} /> : <CheckCircle2 size={10} />}
                                                        {isReversed ? 'معكوس' : 'مرحل'}
                                                    </span>
                                                    <ReviewBadge status={t.review_status} />
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="flex items-center justify-center gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => setViewTransfer(t)}
                                                        className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-[11px] font-bold"
                                                    >
                                                        <Eye size={11} /> تفاصيل
                                                    </button>
                                                    <a
                                                        href={route('finance.transfers.pdf', t.id)}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/60 text-[11px] font-bold"
                                                    >
                                                        <Printer size={11} /> PDF
                                                    </a>
                                                    {!isReversed && (isPaid ? can.transfer_paid : can.transfer_fees) && (
                                                        <button
                                                            type="button"
                                                            disabled={!canReverse}
                                                            title={isReviewed ? 'محمي بالمراجعة — يجب تحرير المراجعة أولاً' : 'عكس سند التحويل'}
                                                            onClick={() => {
                                                                reverseForm.clearErrors();
                                                                reverseForm.reset();
                                                                setReverseTarget(t);
                                                            }}
                                                            className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white dark:bg-rose-900/30 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/60 text-[11px] font-bold disabled:opacity-40 disabled:cursor-not-allowed transition-colors duration-150"
                                                        >
                                                            {isReviewed ? <Lock size={11} /> : <RotateCcw size={11} />} عكس
                                                        </button>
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

            {/* Create Transfer Modal */}
            {createType && (
                <ModalShell
                    title={createType === 'paid_amount' ? 'إصدار سند تحويل مبلغ مدفوع' : 'إصدار سند تحويل رسوم متبقية'}
                    subtitle={
                        createType === 'paid_amount'
                            ? 'إعادة توزيع داخلية لمبلغ مسدد مسبقاً (بدون أثر على الصندوق)'
                            : 'نقل مديونية رسوم غير مسددة من حساب طالب إلى آخر (Zero-Sum)'
                    }
                    tone={createType === 'paid_amount' ? 'indigo' : 'amber'}
                    size="lg"
                    icon={ArrowLeftRight}
                    onClose={() => setCreateType(null)}
                >
                    <form onSubmit={submitCreate} className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div className="space-y-2.5 p-3 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-700 dark:text-slate-200">الطالب المصدر (من)</p>
                                <div>
                                    <label className={labelCls}>الطالب</label>
                                    <SearchableSelect
                                        options={students}
                                        value={form.data.source_student_id}
                                        onChange={(val) => {
                                            form.setData((prev) => ({
                                                ...prev,
                                                source_student_id: val,
                                                source_invoice_id: '',
                                            }));
                                            setPreviewData(null);
                                        }}
                                        placeholder="ابحث عن الطالب المصدر..."
                                        symbol={symbol}
                                        required
                                    />
                                    <FieldError message={form.errors.source_student_id} />
                                </div>
                                <div>
                                    <label className={labelCls}>فاتورة المصدر (اختياري)</label>
                                    <FinanceSelect
                                        value={form.data.source_invoice_id}
                                        onChange={(e) => {
                                            form.setData('source_invoice_id', e.target.value);
                                            setPreviewData(null);
                                        }}
                                        className={`${inputCls} text-xs`}
                                    >
                                        <option value="">تلقائي (الأنسب)</option>
                                        {sourceInvoices.map((inv) => (
                                            <option key={inv.id} value={inv.id}>
                                                {inv.invoice_number} —{' '}
                                                {createType === 'paid_amount'
                                                    ? `مدفوع: ${fmt(inv.paid_total, symbol)}`
                                                    : `متبقي: ${fmt(inv.remaining_balance, symbol)}`}
                                            </option>
                                        ))}
                                    </FinanceSelect>
                                    <FieldError message={form.errors.source_invoice_id} />
                                </div>
                            </div>

                            <div className="space-y-2.5 p-3 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-700 dark:text-slate-200">الطالب الهدف (إلى)</p>
                                <div>
                                    <label className={labelCls}>الطالب</label>
                                    <SearchableSelect
                                        options={students}
                                        value={form.data.target_student_id}
                                        onChange={(val) => {
                                            form.setData((prev) => ({
                                                ...prev,
                                                target_student_id: val,
                                                target_invoice_id: '',
                                            }));
                                            setPreviewData(null);
                                        }}
                                        placeholder="ابحث عن الطالب الهدف..."
                                        symbol={symbol}
                                        required
                                    />
                                    <FieldError message={form.errors.target_student_id} />
                                </div>
                                <div>
                                    <label className={labelCls}>فاتورة الهدف (اختياري)</label>
                                    <FinanceSelect
                                        value={form.data.target_invoice_id}
                                        onChange={(e) => {
                                            form.setData('target_invoice_id', e.target.value);
                                            setPreviewData(null);
                                        }}
                                        className={`${inputCls} text-xs`}
                                    >
                                        <option value="">تلقائي (الأنسب)</option>
                                        {targetInvoices.map((inv) => (
                                            <option key={inv.id} value={inv.id}>
                                                {inv.invoice_number} — متبقي: {fmt(inv.remaining_balance, symbol)}
                                            </option>
                                        ))}
                                    </FinanceSelect>
                                    <FieldError message={form.errors.target_invoice_id} />
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>مبلغ التحويل</label>
                                <input
                                    required
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={form.data.amount}
                                    onChange={(e) => {
                                        form.setData('amount', e.target.value);
                                        setPreviewData(null);
                                    }}
                                    className={`${inputCls} tabular-nums`}
                                    placeholder="0.00"
                                />
                                <FieldError message={form.errors.amount} />
                            </div>
                            <div>
                                <label className={labelCls}>تاريخ التحويل</label>
                                <FinanceDateInput
                                    type="date"
                                    value={form.data.transfer_date}
                                    onChange={(e) => form.setData('transfer_date', e.target.value)}
                                    className={inputCls}
                                />
                                <FieldError message={form.errors.transfer_date} />
                            </div>
                        </div>

                        <div>
                            <label className={labelCls}>سبب التحويل (إلزامي)</label>
                            <input
                                required
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                                className={inputCls}
                                placeholder="مثال: نقل رسوم/دفعة بين إخوة بناءً على طلب ولي الأمر..."
                            />
                            <FieldError message={form.errors.reason} />
                        </div>

                        <div>
                            <label className={labelCls}>ملاحظات إضافية (اختياري)</label>
                            <textarea
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                                className={inputCls}
                            />
                        </div>

                        {/* Preview Button & Result */}
                        <div className="space-y-2">
                            <button
                                type="button"
                                onClick={runPreview}
                                disabled={previewLoading}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold"
                            >
                                {previewLoading ? <RefreshCw size={13} className="animate-spin" /> : <Eye size={13} />}
                                معاينة الأثر قبل التنفيذ
                            </button>

                            {previewError && (
                                <div className="p-2.5 rounded-md bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-center gap-1.5">
                                    <AlertCircle size={14} /> {previewError}
                                </div>
                            )}

                            {previewData && (
                                <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 space-y-2.5 text-xs">
                                    {previewData.warnings?.length > 0 && (
                                        <div className="p-2 rounded bg-rose-50 border border-rose-200 text-rose-700 space-y-0.5 font-semibold">
                                            {previewData.warnings.map((w, i) => (
                                                <div key={i}>• {w}</div>
                                            ))}
                                        </div>
                                    )}
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div className="p-2.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                            <div className="font-bold text-slate-800 dark:text-white mb-1">
                                                المصدر: {previewData.source.student_name}
                                            </div>
                                            <div className="text-[11px] text-slate-500 font-mono mb-1">
                                                {previewData.source.invoice_number || '—'}
                                            </div>
                                            <div className="flex justify-between">
                                                <span>المتبقي:</span>
                                                <span className="tabular-nums font-bold">
                                                    {fmt(previewData.source.before_remaining, symbol)} <ArrowRight size={10} className="inline mx-0.5 rotate-180" /> {fmt(previewData.source.after_remaining, symbol)}
                                                </span>
                                            </div>
                                            <div className="flex justify-between mt-0.5">
                                                <span>المدفوع:</span>
                                                <span className="tabular-nums font-bold">
                                                    {fmt(previewData.source.before_paid, symbol)} <ArrowRight size={10} className="inline mx-0.5 rotate-180" /> {fmt(previewData.source.after_paid, symbol)}
                                                </span>
                                            </div>
                                        </div>
                                        <div className="p-2.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                                            <div className="font-bold text-slate-800 dark:text-white mb-1">
                                                الهدف: {previewData.target.student_name}
                                            </div>
                                            <div className="text-[11px] text-slate-500 font-mono mb-1">
                                                {previewData.target.invoice_number || '—'}
                                            </div>
                                            <div className="flex justify-between">
                                                <span>المتبقي:</span>
                                                <span className="tabular-nums font-bold">
                                                    {fmt(previewData.target.before_remaining, symbol)} <ArrowRight size={10} className="inline mx-0.5 rotate-180" /> {fmt(previewData.target.after_remaining, symbol)}
                                                </span>
                                            </div>
                                            <div className="flex justify-between mt-0.5">
                                                <span>المدفوع:</span>
                                                <span className="tabular-nums font-bold">
                                                    {fmt(previewData.target.before_paid, symbol)} <ArrowRight size={10} className="inline mx-0.5 rotate-180" /> {fmt(previewData.target.after_paid, symbol)}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            )}
                        </div>

                        <button
                            type="submit"
                            disabled={form.processing || (previewData && !previewData.can_execute)}
                            className={`w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md text-white font-bold text-sm disabled:opacity-50 transition-colors duration-150 ${
                                createType === 'paid_amount'
                                    ? 'bg-sky-600 hover:bg-sky-700'
                                    : 'bg-amber-600 hover:bg-amber-700'
                            }`}
                        >
                            {form.processing && <RefreshCw size={14} className="animate-spin" />}
                            اعتماد وإصدار سند التحويل
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Transfer Details Modal */}
            {viewTransfer && (
                <ModalShell
                    title="تفاصيل سند التحويل"
                    subtitle={viewTransfer.voucher_number}
                    tone="indigo"
                    size="lg"
                    icon={ArrowLeftRight}
                    onClose={() => setViewTransfer(null)}
                >
                    <div className="space-y-3 text-xs">
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                            <div><p className="text-slate-500">النوع</p><p className="font-bold mt-0.5">{viewTransfer.transfer_type === 'paid_amount' ? 'مبلغ مدفوع' : 'رسوم متبقية'}</p></div>
                            <div><p className="text-slate-500">المبلغ</p><p className="font-bold tabular-nums mt-0.5">{fmt(viewTransfer.amount, symbol)}</p></div>
                            <div><p className="text-slate-500">التاريخ</p><p className="font-mono font-bold mt-0.5">{String(viewTransfer.transfer_date || '').slice(0, 10)}</p></div>
                            <div><p className="text-slate-500">المراجعة</p><div className="mt-0.5"><ReviewBadge status={viewTransfer.review_status} /></div></div>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-700 space-y-1">
                                <p className="font-bold text-slate-500">المصدر (من)</p>
                                <p className="font-bold text-slate-900 dark:text-white">{viewTransfer.source_student?.user?.name || '—'}</p>
                                <p className="font-mono text-slate-500">{viewTransfer.source_invoice?.invoice_number || '—'}</p>
                            </div>
                            <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-700 space-y-1">
                                <p className="font-bold text-slate-500">الهدف (إلى)</p>
                                <p className="font-bold text-slate-900 dark:text-white">{viewTransfer.target_student?.user?.name || '—'}</p>
                                <p className="font-mono text-slate-500">{viewTransfer.target_invoice?.invoice_number || '—'}</p>
                            </div>
                        </div>
                        <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-700 space-y-1">
                            <p className="font-bold text-slate-500">السبب والملاحظات</p>
                            <p className="text-slate-800 dark:text-slate-200">{viewTransfer.reason}</p>
                            {viewTransfer.notes && <p className="text-slate-500 pt-1">{viewTransfer.notes}</p>}
                        </div>
                        {viewTransfer.status === 'reversed' && (
                            <div className="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-rose-800 dark:text-rose-200">
                                <p className="font-bold">تم عكس السند</p>
                                <p>السبب: {viewTransfer.reversal_reason} ({viewTransfer.reversed_by?.name || '—'})</p>
                            </div>
                        )}
                    </div>
                </ModalShell>
            )}

            {/* Reverse Transfer Modal */}
            {reverseTarget && (
                <ModalShell
                    title="عكس سند التحويل"
                    subtitle={reverseTarget.voucher_number}
                    tone="rose"
                    icon={RotateCcw}
                    onClose={() => setReverseTarget(null)}
                >
                    <form onSubmit={submitReverse} className="space-y-3.5">
                        <p className="text-xs text-slate-600 dark:text-slate-300">
                            سيتم إعادة المبلغ <strong className="tabular-nums">{fmt(reverseTarget.amount, symbol)}</strong> وعكس الأثر على الفواتير والأقساط ودفتر الأستاذ لكلا الطالبين.
                        </p>
                        <div>
                            <label className={labelCls}>سبب العكس الإلزامي</label>
                            <textarea
                                required
                                rows={3}
                                value={reverseForm.data.reversal_reason}
                                onChange={(e) => reverseForm.setData('reversal_reason', e.target.value)}
                                className={inputCls}
                                placeholder="اكتب سبب عكس التحويل..."
                            />
                            <FieldError message={reverseForm.errors.reversal_reason} />
                        </div>
                        <button
                            type="submit"
                            disabled={reverseForm.processing || !reverseForm.data.reversal_reason.trim()}
                            className="w-full inline-flex items-center justify-center gap-2 py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm disabled:opacity-50"
                        >
                            {reverseForm.processing && <RefreshCw size={14} className="animate-spin" />}
                            تأكيد عكس السند
                        </button>
                    </form>
                </ModalShell>
            )}
        </div>
    );
}
