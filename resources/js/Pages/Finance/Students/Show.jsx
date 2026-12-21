import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    ArrowRight, Printer, Plus, ShieldAlert, ShieldCheck, Receipt, Percent, X,
} from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

export default function FinanceStudentShow({
    student,
    invoices = [],
    payments = [],
    bankTransfers = [],
    statement,
    setting,
    discountRules = [],
}) {
    const symbol = setting?.currency_symbol || 'ريال';
    const enrollment = student?.current_enrollment;
    const isBlocked = Boolean(enrollment?.is_result_blocked);
    const hasOverride = Boolean(enrollment?.financial_block_override);

    const [showPayModal, setShowPayModal] = useState(false);
    const [discountInvoice, setDiscountInvoice] = useState(null);
    const [showOverrideModal, setShowOverrideModal] = useState(false);

    const totalNet = invoices.filter((i) => i.status !== 'cancelled').reduce((s, i) => s + Number(i.net_total || 0), 0);
    const totalPaid = invoices.filter((i) => i.status !== 'cancelled').reduce((s, i) => s + Number(i.paid_total || 0), 0);
    const totalRemaining = invoices.filter((i) => i.status !== 'cancelled').reduce((s, i) => s + Number(i.remaining_balance || 0), 0);

    const payForm = useForm({
        student_id: student.id,
        invoice_id: '',
        amount: '',
        payment_method: 'cash',
        payment_date: new Date().toISOString().slice(0, 10),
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

    const overrideForm = useForm({
        financial_block_override_reason: '',
        financial_block_override_until: '',
    });

    return (
        <AdminLayout activeMenu="فواتير وحسابات الطلاب">
            <Head title={`الملف المالي - ${student?.user?.name || ''}`} />

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800">
                    <div>
                        <Link href={route('finance.invoices.index')} className="inline-flex items-center gap-1 text-xs font-bold text-slate-500 hover:text-emerald-600 mb-1">
                            <ArrowRight size={14} /> العودة للفواتير
                        </Link>
                        <h1 className="text-xl font-extrabold text-slate-900 dark:text-white">{student?.user?.name}</h1>
                        <p className="text-xs text-slate-500">
                            {enrollment?.division?.grade?.name || '—'} / {enrollment?.division?.name || '—'} — {enrollment?.academic_year?.name || '—'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <button onClick={() => setShowPayModal(true)} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-bold">
                            <Receipt size={16} /> تحصيل دفعة
                        </button>
                        <a href={route('finance.students.statement.pdf', student.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-800 text-white text-sm font-bold">
                            <Printer size={16} /> كشف حساب PDF
                        </a>
                        {enrollment && (
                            hasOverride ? (
                                <button onClick={() => router.delete(route('finance.enrollments.override.revoke', enrollment.id))} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-100 text-amber-800 text-sm font-bold">
                                    <ShieldCheck size={16} /> إلغاء استثناء فك الحجب
                                </button>
                            ) : (
                                <button onClick={() => setShowOverrideModal(true)} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-50 text-rose-700 text-sm font-bold">
                                    <ShieldAlert size={16} /> {isBlocked ? 'فك الحجب مؤقتاً' : 'إدارة الحجب'}
                                </button>
                            )
                        )}
                    </div>
                </div>

                {/* Hold Banner */}
                {isBlocked && (
                    <div className="p-4 rounded-2xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-bold flex items-center gap-2">
                        <ShieldAlert size={18} /> نتائج وشهادات هذا الطالب محجوبة حالياً بسبب متأخرات مالية.
                    </div>
                )}

                {/* Summary Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                        <p className="text-xs text-slate-500">إجمالي الفواتير</p>
                        <p className="text-lg font-extrabold">{fmt(totalNet, symbol)}</p>
                    </div>
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                        <p className="text-xs text-slate-500">إجمالي المدفوع</p>
                        <p className="text-lg font-extrabold text-emerald-600">{fmt(totalPaid, symbol)}</p>
                    </div>
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                        <p className="text-xs text-slate-500">إجمالي المتبقي</p>
                        <p className="text-lg font-extrabold text-rose-600">{fmt(totalRemaining, symbol)}</p>
                    </div>
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                        <p className="text-xs text-slate-500">رصيد دفتر الأستاذ</p>
                        <p className="text-lg font-extrabold text-indigo-600">{fmt(statement?.closing_balance, symbol)}</p>
                    </div>
                </div>

                {/* Invoices & Installments */}
                <div className="space-y-4">
                    <h2 className="font-bold text-slate-800 dark:text-slate-100">الفواتير والأقساط</h2>
                    {invoices.length === 0 ? (
                        <div className="bg-white dark:bg-slate-900 p-8 rounded-2xl text-center text-slate-400">لا توجد فواتير لهذا الطالب</div>
                    ) : (
                        invoices.map((inv) => (
                            <div key={inv.id} className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 overflow-hidden">
                                <div className="p-4 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70 dark:bg-slate-800/50 border-b border-slate-100 dark:border-slate-800">
                                    <div>
                                        <span className="font-extrabold">{inv.invoice_number}</span>
                                        <span className="mx-2 text-xs text-slate-500">{inv.academic_year?.name}</span>
                                        <span className="text-xs font-bold px-2 py-0.5 rounded-full bg-slate-200 dark:bg-slate-700">{inv.status}</span>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3 text-xs font-bold">
                                        <span>الصافي: {fmt(inv.net_total, symbol)}</span>
                                        <span className="text-emerald-600">المدفوع: {fmt(inv.paid_total, symbol)}</span>
                                        <span className="text-rose-600">المتبقي: {fmt(inv.remaining_balance, symbol)}</span>
                                        {inv.status !== 'cancelled' && (
                                            <button onClick={() => setDiscountInvoice(inv)} className="inline-flex items-center gap-1 text-indigo-600 hover:underline">
                                                <Percent size={13} /> خصم
                                            </button>
                                        )}
                                        <a href={route('finance.invoices.pdf', inv.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-emerald-600 hover:underline">
                                            <Printer size={13} /> PDF
                                        </a>
                                    </div>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-xs text-right">
                                        <thead className="bg-slate-50 dark:bg-slate-800">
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
                                            {(inv.installments || []).map((inst) => (
                                                <tr key={inst.id}>
                                                    <td className="px-4 py-2 font-semibold">{inst.installment_number}. {inst.title}</td>
                                                    <td className="px-4 py-2">{String(inst.due_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-2">{fmt(inst.amount, symbol)}</td>
                                                    <td className="px-4 py-2 text-emerald-600">{fmt(inst.paid_amount, symbol)}</td>
                                                    <td className="px-4 py-2 text-rose-600">{fmt(inst.remaining_amount, symbol)}</td>
                                                    <td className="px-4 py-2">{inst.status}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        ))
                    )}
                </div>

                {/* Ledger Statement */}
                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 overflow-hidden">
                    <div className="p-4 border-b border-slate-100 dark:border-slate-800 font-bold">دفتر الأستاذ وكشف الحساب (Ledger)</div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800">
                                <tr>
                                    <th className="px-4 py-2">التاريخ</th>
                                    <th className="px-4 py-2">النوع</th>
                                    <th className="px-4 py-2">البيان</th>
                                    <th className="px-4 py-2">مدين (+)</th>
                                    <th className="px-4 py-2">دائن (-)</th>
                                    <th className="px-4 py-2">الرصيد التراكمي</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {(statement?.entries || []).map((e) => (
                                    <tr key={e.id}>
                                        <td className="px-4 py-2">{String(e.entry_date || '').slice(0, 10)}</td>
                                        <td className="px-4 py-2">{e.entry_type}</td>
                                        <td className="px-4 py-2">{e.description}</td>
                                        <td className="px-4 py-2 text-rose-600">{Number(e.debit) > 0 ? fmt(e.debit, symbol) : '—'}</td>
                                        <td className="px-4 py-2 text-emerald-600">{Number(e.credit) > 0 ? fmt(e.credit, symbol) : '—'}</td>
                                        <td className="px-4 py-2 font-extrabold">{fmt(e.running_balance, symbol)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {/* Quick Collect Payment Modal */}
            {showPayModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            payForm.post(route('finance.payments.store'), { onSuccess: () => { setShowPayModal(false); payForm.reset('amount', 'reference_no', 'notes'); } });
                        }}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-4"
                    >
                        <div className="flex justify-between items-center"><h3 className="font-extrabold">تحصيل سند قبض</h3><button type="button" onClick={() => setShowPayModal(false)}><X size={18} /></button></div>
                        <select value={payForm.data.invoice_id} onChange={(e) => payForm.setData('invoice_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">توزيع تلقائي (الأقدم أولاً FIFO)</option>
                            {invoices.filter((i) => i.status !== 'cancelled' && Number(i.remaining_balance) > 0).map((i) => (
                                <option key={i.id} value={i.id}>{i.invoice_number} — المتبقي {i.remaining_balance}</option>
                            ))}
                        </select>
                        <input required type="number" step="0.01" placeholder="المبلغ" value={payForm.data.amount} onChange={(e) => payForm.setData('amount', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <select value={payForm.data.payment_method} onChange={(e) => payForm.setData('payment_method', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="cash">نقدي</option>
                            <option value="bank_transfer">تحويل بنكي</option>
                            <option value="pos_card">بطاقة / POS</option>
                            <option value="cheque">شيك</option>
                            <option value="online">دفع إلكتروني</option>
                        </select>
                        <input type="date" value={payForm.data.payment_date} onChange={(e) => payForm.setData('payment_date', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <input placeholder="رقم المرجع (اختياري)" value={payForm.data.reference_no} onChange={(e) => payForm.setData('reference_no', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <button type="submit" disabled={payForm.processing} className="w-full py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-sm">حفظ وإصدار سند القبض</button>
                    </form>
                </div>
            )}

            {/* Add Discount Modal */}
            {discountInvoice && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            discountForm.post(route('finance.invoices.discounts.store', discountInvoice.id), { onSuccess: () => setDiscountInvoice(null) });
                        }}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-4"
                    >
                        <div className="flex justify-between items-center"><h3 className="font-extrabold">إضافة خصم على {discountInvoice.invoice_number}</h3><button type="button" onClick={() => setDiscountInvoice(null)}><X size={18} /></button></div>
                        <select value={discountForm.data.discount_rule_id} onChange={(e) => {
                            const rule = discountRules.find((r) => String(r.id) === e.target.value);
                            discountForm.setData({
                                ...discountForm.data,
                                discount_rule_id: e.target.value,
                                title: rule ? rule.name : discountForm.data.title,
                                type: rule ? rule.type : discountForm.data.type,
                                value: rule ? rule.value : discountForm.data.value,
                            });
                        }} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">خصم مخصص (أو اختر قاعدة)</option>
                            {discountRules.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                        </select>
                        <input required placeholder="عنوان الخصم" value={discountForm.data.title} onChange={(e) => discountForm.setData('title', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <div className="grid grid-cols-2 gap-2">
                            <select value={discountForm.data.type} onChange={(e) => discountForm.setData('type', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                <option value="percentage">نسبة %</option>
                                <option value="fixed">مبلغ ثابت</option>
                            </select>
                            <input required type="number" step="0.01" placeholder="القيمة" value={discountForm.data.value} onChange={(e) => discountForm.setData('value', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        </div>
                        <textarea placeholder="سبب الخصم" value={discountForm.data.reason} onChange={(e) => discountForm.setData('reason', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={discountForm.data.auto_approve} onChange={(e) => discountForm.setData('auto_approve', e.target.checked)} /> اعتماد فوري</label>
                        <button type="submit" disabled={discountForm.processing} className="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-bold text-sm">تطبيق الخصم</button>
                    </form>
                </div>
            )}

            {/* Hold Override Modal */}
            {showOverrideModal && enrollment && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            overrideForm.post(route('finance.enrollments.override.grant', enrollment.id), { onSuccess: () => setShowOverrideModal(false) });
                        }}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-4"
                    >
                        <div className="flex justify-between items-center"><h3 className="font-extrabold">منح استثناء فك الحجب المالي</h3><button type="button" onClick={() => setShowOverrideModal(false)}><X size={18} /></button></div>
                        <textarea required placeholder="سبب فك الحجب الاستثنائي..." value={overrideForm.data.financial_block_override_reason} onChange={(e) => overrideForm.setData('financial_block_override_reason', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <div>
                            <label className="block text-xs font-bold mb-1">صالح حتى تاريخ (اتركه فارغاً للاستثناء الدائم)</label>
                            <input type="date" value={overrideForm.data.financial_block_override_until} onChange={(e) => overrideForm.setData('financial_block_override_until', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        </div>
                        <button type="submit" disabled={overrideForm.processing} className="w-full py-2.5 rounded-xl bg-rose-600 text-white font-bold text-sm">اعتماد الاستثناء</button>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
