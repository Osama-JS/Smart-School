import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Wallet, ShieldAlert, FileText, Receipt, Landmark, Printer, Upload } from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

export default function StudentFinancePortalIndex({
    student,
    childrenSummary = [],
    familyTotals = null,
    activeChildId = null,
    isParent = false,
    isResultBlocked = false,
    invoices = [],
    payments = [],
    bankTransfers = [],
    statement = { entries: [], closing_balance: 0 },
    setting = null,
}) {
    const [tab, setTab] = useState('invoices');
    const [manualBank, setManualBank] = useState(false);
    const symbol = setting?.currency_symbol || 'ريال';
    const activeBanks = (setting?.bank_accounts || []).filter((acc) => acc && String(acc.bank_name || '').trim() !== '' && acc.is_active !== false);

    const activeInvoices = invoices.filter((i) => i.status !== 'cancelled');
    const totalNet = activeInvoices.reduce((s, i) => s + Number(i.net_total || 0), 0);
    const totalPaid = activeInvoices.reduce((s, i) => s + Number(i.paid_total || 0), 0);
    const totalRemaining = activeInvoices.reduce((s, i) => s + Number(i.remaining_balance || 0), 0);

    const transferForm = useForm({
        student_id: student?.id || '',
        invoice_id: '',
        amount: '',
        transfer_date: new Date().toISOString().slice(0, 10),
        bank_name: '',
        reference_no: '',
        receipt_image: null,
        notes: '',
    });

    const switchChild = (childId) => {
        router.get(route(isParent ? 'parent.finance' : 'student.finance'), { student_id: childId });
    };

    const receiptPdfRoute = (paymentId) =>
        route(isParent ? 'parent.finance.receipt.pdf' : 'student.finance.receipt.pdf', paymentId);

    const statementPdfUrl = route(isParent ? 'parent.finance.statement.pdf' : 'student.finance.statement.pdf', isParent && student ? { student_id: student.id } : {});

    return (
        <AdminLayout activeMenu="المالية والأقساط">
            <Head title="المالية والأقساط" />

            <div className="space-y-6">
                <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600"><Wallet size={22} /></div>
                        <div>
                            <h1 className="text-xl font-extrabold text-slate-900 dark:text-white">المالية والأقساط الدراسية</h1>
                            <p className="text-xs text-slate-500">{student?.user?.name || 'لم يتم تحديد طالب'}</p>
                        </div>
                    </div>

                    {isParent && childrenSummary.length > 1 && (
                        <select value={activeChildId || ''} onChange={(e) => switchChild(e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            {childrenSummary.map((c) => (
                                <option key={c.student_id} value={c.student_id}>{c.name} — المتبقي {Number(c.total_remaining).toLocaleString('en-US')}</option>
                            ))}
                        </select>
                    )}
                </div>

                {/* Family Totals for Parents with Multiple Children */}
                {isParent && familyTotals && childrenSummary.length > 1 && (
                    <div className="bg-indigo-50/70 dark:bg-indigo-950/20 border border-indigo-200 dark:border-indigo-900 p-4 rounded-2xl grid grid-cols-2 md:grid-cols-4 gap-3 text-center">
                        <div><p className="text-[11px] text-indigo-700 font-bold">إجمالي الأسرة</p><p className="font-extrabold">{fmt(familyTotals.total_billed, symbol)}</p></div>
                        <div><p className="text-[11px] text-emerald-700 font-bold">المدفوع</p><p className="font-extrabold text-emerald-700">{fmt(familyTotals.total_paid, symbol)}</p></div>
                        <div><p className="text-[11px] text-rose-700 font-bold">المتبقي</p><p className="font-extrabold text-rose-700">{fmt(familyTotals.total_remaining, symbol)}</p></div>
                        <div><p className="text-[11px] text-amber-700 font-bold">المتأخر</p><p className="font-extrabold text-amber-700">{fmt(familyTotals.overdue_amount, symbol)}</p></div>
                    </div>
                )}

                {isResultBlocked && (
                    <div className="p-4 rounded-2xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-bold flex items-center gap-2">
                        <ShieldAlert size={18} /> تنبيه: تم حجب النتائج والشهادات مؤقتاً بسبب وجود أقساط متأخرة. يرجى السداد أو التواصل مع قسم الحسابات.
                    </div>
                )}

                {/* Student KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800"><p className="text-xs text-slate-500">إجمالي الرسوم</p><p className="text-lg font-extrabold">{fmt(totalNet, symbol)}</p></div>
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800"><p className="text-xs text-slate-500">المدفوع</p><p className="text-lg font-extrabold text-emerald-600">{fmt(totalPaid, symbol)}</p></div>
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800"><p className="text-xs text-slate-500">المتبقي</p><p className="text-lg font-extrabold text-rose-600">{fmt(totalRemaining, symbol)}</p></div>
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800"><p className="text-xs text-slate-500">رصيد كشف الحساب</p><p className="text-lg font-extrabold text-indigo-600">{fmt(statement?.closing_balance, symbol)}</p></div>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-2">
                    <button onClick={() => setTab('invoices')} className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold ${tab === 'invoices' ? 'bg-emerald-600 text-white' : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800'}`}><FileText size={15} /> الفواتير والأقساط</button>
                    <button onClick={() => setTab('payments')} className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold ${tab === 'payments' ? 'bg-emerald-600 text-white' : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800'}`}><Receipt size={15} /> سندات القبض</button>
                    <button onClick={() => setTab('statement')} className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold ${tab === 'statement' ? 'bg-emerald-600 text-white' : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800'}`}><Printer size={15} /> كشف الحساب</button>
                    {isParent && (
                        <button onClick={() => setTab('transfer')} className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold ${tab === 'transfer' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800'}`}><Landmark size={15} /> التحويل البنكي</button>
                    )}
                </div>

                {/* Invoices Tab */}
                {tab === 'invoices' && (
                    <div className="space-y-4">
                        {invoices.length === 0 ? (
                            <div className="bg-white dark:bg-slate-900 p-8 rounded-2xl text-center text-slate-400">لا توجد فواتير مسجلة حالياً</div>
                        ) : (
                            invoices.map((inv) => (
                                <div key={inv.id} className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 overflow-hidden">
                                    <div className="p-4 bg-slate-50 dark:bg-slate-800/60 flex flex-wrap justify-between gap-2 text-sm font-bold">
                                        <span>{inv.invoice_number} — {inv.academic_year?.name}</span>
                                        <span className="text-rose-600">المتبقي: {fmt(inv.remaining_balance, symbol)}</span>
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-xs text-right">
                                            <thead className="bg-slate-50/50 dark:bg-slate-800/30">
                                                <tr>
                                                    <th className="px-4 py-2">القسط</th>
                                                    <th className="px-4 py-2">تاريخ الاستحقاق</th>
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
                )}

                {/* Payments Tab */}
                {tab === 'payments' && (
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800 text-xs">
                                <tr>
                                    <th className="px-4 py-3">رقم السند</th>
                                    <th className="px-4 py-3">التاريخ</th>
                                    <th className="px-4 py-3">الطريقة</th>
                                    <th className="px-4 py-3">المبلغ</th>
                                    <th className="px-4 py-3">تحميل</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {payments.length === 0 ? (
                                    <tr><td colSpan={5} className="text-center py-8 text-slate-400">لا توجد سندات مسجلة</td></tr>
                                ) : (
                                    payments.map((p) => (
                                        <tr key={p.id}>
                                            <td className="px-4 py-3 font-bold">{p.receipt_number}</td>
                                            <td className="px-4 py-3">{String(p.payment_date || '').slice(0, 10)}</td>
                                            <td className="px-4 py-3">{p.payment_method}</td>
                                            <td className="px-4 py-3 font-bold text-emerald-600">{fmt(p.amount, symbol)}</td>
                                            <td className="px-4 py-3"><a href={receiptPdfRoute(p.id)} target="_blank" rel="noreferrer" className="text-xs font-bold text-emerald-600 inline-flex items-center gap-1"><Printer size={14} /> PDF</a></td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Statement Tab */}
                {tab === 'statement' && (
                    <div className="space-y-3">
                        <div className="flex justify-end">
                            <a href={statementPdfUrl} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-800 text-white text-xs font-bold"><Printer size={14} /> تحميل كشف الحساب PDF</a>
                        </div>
                        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 overflow-x-auto">
                            <table className="w-full text-xs text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800">
                                    <tr>
                                        <th className="px-4 py-2.5">التاريخ</th>
                                        <th className="px-4 py-2.5">البيان</th>
                                        <th className="px-4 py-2.5">مدين</th>
                                        <th className="px-4 py-2.5">دائن</th>
                                        <th className="px-4 py-2.5">الرصيد</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {(statement?.entries || []).map((e) => (
                                        <tr key={e.id}>
                                            <td className="px-4 py-2">{String(e.entry_date || '').slice(0, 10)}</td>
                                            <td className="px-4 py-2">{e.description}</td>
                                            <td className="px-4 py-2 text-rose-600">{Number(e.debit) > 0 ? fmt(e.debit, symbol) : '—'}</td>
                                            <td className="px-4 py-2 text-emerald-600">{Number(e.credit) > 0 ? fmt(e.credit, symbol) : '—'}</td>
                                            <td className="px-4 py-2 font-bold">{fmt(e.running_balance, symbol)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* Bank Transfer Tab (Parent Only) */}
                {tab === 'transfer' && isParent && (
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div className="space-y-4">
                            {(setting?.bank_accounts || []).length > 0 && (
                                <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 space-y-2">
                                    <h3 className="font-bold text-sm">الحسابات البنكية للمدرسة</h3>
                                    {setting.bank_accounts.map((acc, idx) => (
                                        <div key={idx} className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800 text-xs space-y-1">
                                            <p className="font-bold">{acc.bank_name}</p>
                                            <p>{acc.account_name} — رقم الحساب: <span className="font-mono">{acc.account_number}</span></p>
                                            {acc.iban && <p className="font-mono text-slate-500">IBAN: {acc.iban}</p>}
                                        </div>
                                    ))}
                                </div>
                            )}

                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    transferForm.post(route('parent.finance.bank-transfer'), {
                                        forceFormData: true,
                                        onSuccess: () => transferForm.reset('amount', 'bank_name', 'reference_no', 'receipt_image', 'notes'),
                                    });
                                }}
                                className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 space-y-3"
                            >
                                <h3 className="font-bold text-sm flex items-center gap-2"><Upload size={16} /> رفع إيصال تحويل بنكي</h3>
                                <select value={transferForm.data.invoice_id} onChange={(e) => transferForm.setData('invoice_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">توزيع تلقائي على الأقساط</option>
                                    {invoices.filter((i) => Number(i.remaining_balance) > 0).map((i) => (
                                        <option key={i.id} value={i.id}>{i.invoice_number} (متبقي {i.remaining_balance})</option>
                                    ))}
                                </select>
                                <input required type="number" step="0.01" placeholder="المبلغ المحوّل" value={transferForm.data.amount} onChange={(e) => transferForm.setData('amount', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                <input required type="date" value={transferForm.data.transfer_date} onChange={(e) => transferForm.setData('transfer_date', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                {activeBanks.length > 0 ? (
                                    <div className="space-y-2">
                                        <select
                                            required={!manualBank}
                                            value={manualBank ? '__custom__' : transferForm.data.bank_name}
                                            onChange={(e) => {
                                                const v = e.target.value;
                                                if (v === '__custom__') {
                                                    setManualBank(true);
                                                    transferForm.setData('bank_name', '');
                                                } else {
                                                    setManualBank(false);
                                                    transferForm.setData('bank_name', v);
                                                }
                                            }}
                                            className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm"
                                        >
                                            <option value="">اختر البنك المحوَّل إليه...</option>
                                            {activeBanks.map((acc, idx) => (
                                                <option key={`${acc.bank_name}-${idx}`} value={acc.bank_name}>
                                                    {acc.bank_name}{acc.account_number ? ` — ${acc.account_number}` : ''}
                                                </option>
                                            ))}
                                            <option value="__custom__">بنك آخر (إدخال يدوي)</option>
                                        </select>
                                        {manualBank && (
                                            <input required placeholder="اكتب اسم البنك يدوياً" value={transferForm.data.bank_name} onChange={(e) => transferForm.setData('bank_name', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                        )}
                                    </div>
                                ) : (
                                    <input required placeholder="اسم البنك" value={transferForm.data.bank_name} onChange={(e) => transferForm.setData('bank_name', e.target.value)} className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                )}
                                <input placeholder="رقم الحوالة / المرجع" value={transferForm.data.reference_no} onChange={(e) => transferForm.setData('reference_no', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                <input required type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" onChange={(e) => transferForm.setData('receipt_image', e.target.files[0])} className="w-full text-xs" />
                                <textarea placeholder="ملاحظات (اختياري)" value={transferForm.data.notes} onChange={(e) => transferForm.setData('notes', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                <button type="submit" disabled={transferForm.processing} className="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-bold text-sm">إرسال الإيصال للمراجعة</button>
                            </form>
                        </div>

                        <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 space-y-3">
                            <h3 className="font-bold text-sm">سجل الإيصالات المرفوعة</h3>
                            {bankTransfers.length === 0 ? (
                                <p className="text-sm text-slate-400 text-center py-6">لم يتم رفع أي إيصالات بعد</p>
                            ) : (
                                bankTransfers.map((tr) => (
                                    <div key={tr.id} className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800 text-xs flex justify-between items-center">
                                        <div>
                                            <p className="font-bold">{tr.bank_name} — {fmt(tr.amount, symbol)}</p>
                                            <p className="text-slate-500">{String(tr.transfer_date || '').slice(0, 10)} {tr.review_notes ? `• ${tr.review_notes}` : ''}</p>
                                        </div>
                                        <span className="px-2 py-0.5 rounded-full font-bold bg-slate-200 dark:bg-slate-700">{tr.status}</span>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
