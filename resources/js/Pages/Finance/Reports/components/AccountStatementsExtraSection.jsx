import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Download, Eye, Printer, Search, ShieldAlert } from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';
const inputCls =
    'rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 pr-8 pl-3 py-1.5 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500';

export default function AccountStatementsExtraSection({
    tab,
    batchStatementsReport,
    creditBalancesReport,
    collectorStatementReport,
    bankStatementReport,
    filters = {},
    symbol = 'ريال',
}) {
    const [search, setSearch] = useState('');

    const qs = useMemo(
        () =>
            new URLSearchParams(
                Object.entries({
                    branch_id: filters.branch_id,
                    academic_year_id: filters.academic_year_id,
                    grade_id: filters.grade_id,
                    division_id: filters.division_id,
                    batch_with_balance_only: filters.batch_with_balance_only,
                    from_date: filters.from_date,
                    to_date: filters.to_date,
                    received_by: filters.received_by,
                    bank_name: filters.bank_name,
                    payment_method: filters.payment_method,
                }).filter(([, v]) => v !== '' && v !== null && v !== undefined)
            ).toString(),
        [
            filters.branch_id,
            filters.academic_year_id,
            filters.grade_id,
            filters.division_id,
            filters.batch_with_balance_only,
            filters.from_date,
            filters.to_date,
            filters.received_by,
            filters.bank_name,
            filters.payment_method,
        ]
    );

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

    if (tab === 'batch_statements') {
        const students = batchStatementsReport?.students || [];
        const t = batchStatementsReport?.totals || {};
        const q = search.trim().toLowerCase();
        const visible = q
            ? students.filter((s) =>
                [s.student_name, s.username, s.grade_name, s.division_name, s.parent_name, s.parent_phone].some((v) =>
                    String(v || '').toLowerCase().includes(q)
                )
            )
            : students;

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">كشوفات الحساب الجماعية لصف / شعبة</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">يُنتج ملف PDF واحد يضم كشف حساب مستقل لكل طالب في صفحة منفصلة جاهز للتوزيع على أولياء الأمور.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative">
                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input placeholder="بحث بالاسم أو ولي الأمر..." value={search} onChange={(e) => setSearch(e.target.value)} className={inputCls} />
                        </div>
                        <a
                            href={`${route('finance.reports.batch-statements.csv')}${qs ? `?${qs}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.batch-statements.pdf')}${qs ? `?${qs}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold"
                        >
                            <Printer size={13} /> طباعة جماعية PDF ({t.students_count || 0})
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-indigo-500`}>
                        <p className="text-[11px] font-bold text-slate-500">عدد الطلاب في الكشف</p>
                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{t.students_count || 0}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-slate-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي الصافي</p>
                        <p className="text-sm font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fmt(t.total_net, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي المدفوع</p>
                        <p className="text-sm font-bold text-emerald-700 mt-1 tabular-nums">{fmt(t.total_paid, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-rose-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي المتبقي</p>
                        <p className="text-sm font-bold text-rose-600 mt-1 tabular-nums">{fmt(t.total_remaining, symbol)}</p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-2.5">الطالب</th>
                                    <th className="px-4 py-2.5">الصف / الشعبة</th>
                                    <th className="px-4 py-2.5">ولي الأمر / الهاتف</th>
                                    <th className="px-4 py-2.5">الفواتير</th>
                                    <th className="px-4 py-2.5">الصافي</th>
                                    <th className="px-4 py-2.5">المدفوع</th>
                                    <th className="px-4 py-2.5">المتبقي</th>
                                    <th className="px-4 py-2.5 text-center">إجراء</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {visible.length === 0 ? (
                                    <tr><td colSpan={8} className="text-center py-8 text-slate-400">لا يوجد طلاب مطابقون للمعايير المحددة</td></tr>
                                ) : (
                                    visible.map((row) => (
                                        <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5">
                                                <div className="flex items-center gap-1.5 font-bold text-slate-900 dark:text-white">
                                                    <span>{row.student_name}</span>
                                                    {row.is_result_blocked && (
                                                        <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border border-rose-200 bg-rose-50 text-rose-700 text-[10px] font-bold">
                                                            <ShieldAlert size={10} /> محجوب
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="text-[10px] font-mono text-slate-400">{row.username}</div>
                                            </td>
                                            <td className="px-4 py-2.5">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-4 py-2.5">
                                                <div>{row.parent_name}</div>
                                                {row.parent_phone && <div className="text-[10px] font-mono text-slate-400">{row.parent_phone}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums font-semibold">{row.invoices_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold">{fmt(row.total_net, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-emerald-700 font-bold">{fmt(row.total_paid, symbol)}</td>
                                            <td className={`px-4 py-2.5 tabular-nums font-bold ${row.total_remaining > 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                                                {fmt(row.total_remaining, symbol)}
                                            </td>
                                            <td className="px-4 py-2.5 text-center">
                                                <div className="inline-flex gap-1.5 whitespace-nowrap">
                                                    <Link href={route('finance.students.show', row.student_id)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 border border-indigo-200 text-indigo-700 font-bold">
                                                        <Eye size={11} /> الملف
                                                    </Link>
                                                    <a href={route('finance.students.statement.pdf', row.student_id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-50 border border-slate-200 text-slate-700 font-bold">
                                                        <Printer size={11} /> PDF
                                                    </a>
                                                </div>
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

    if (tab === 'credit_balances') {
        const students = creditBalancesReport?.students || [];
        const t = creditBalancesReport?.totals || {};
        const q = search.trim().toLowerCase();
        const visible = q
            ? students.filter((s) =>
                [s.student_name, s.username, s.grade_name, s.division_name, s.parent_name, s.last_description].some((v) =>
                    String(v || '').toLowerCase().includes(q)
                )
            )
            : students;

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">كشف الأرصدة الدائنة والفوائض للطلاب</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">الطلاب الذين لديهم رصيد دائن (سالب) لصالحهم في دفتر الأستاذ بسبب دفعات زائدة أو خصومات بعد السداد.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative">
                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input placeholder="بحث بالاسم أو البيان..." value={search} onChange={(e) => setSearch(e.target.value)} className={inputCls} />
                        </div>
                        <a
                            href={`${route('finance.reports.credit-balances.csv')}${qs ? `?${qs}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.credit-balances.pdf')}${qs ? `?${qs}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold"
                        >
                            <Printer size={13} /> طباعة PDF
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-indigo-500`}>
                        <p className="text-[11px] font-bold text-slate-500">عدد الطلاب أصحاب الرصيد الدائن</p>
                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{t.students_count || 0}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي الفوائض الدائنة المستحقة للطلاب</p>
                        <p className="text-base font-bold text-emerald-700 mt-1 tabular-nums">{fmt(t.total_credit_balance, symbol)}</p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-2.5">الطالب</th>
                                    <th className="px-4 py-2.5">الصف / الشعبة</th>
                                    <th className="px-4 py-2.5">ولي الأمر</th>
                                    <th className="px-4 py-2.5">آخر حركة</th>
                                    <th className="px-4 py-2.5">آخر بيان</th>
                                    <th className="px-4 py-2.5">مبلغ الفائض الدائن</th>
                                    <th className="px-4 py-2.5 text-center">إجراء</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {visible.length === 0 ? (
                                    <tr><td colSpan={7} className="text-center py-8 text-slate-400">لا توجد أرصدة دائنة للطلاب حالياً</td></tr>
                                ) : (
                                    visible.map((row) => (
                                        <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 font-bold text-slate-900 dark:text-white">
                                                {row.student_name}
                                                <div className="text-[10px] font-mono text-slate-400">{row.username}</div>
                                            </td>
                                            <td className="px-4 py-2.5">{row.grade_name} / {row.division_name}</td>
                                            <td className="px-4 py-2.5">
                                                <div>{row.parent_name}</div>
                                                {row.parent_phone && <div className="text-[10px] font-mono text-slate-400">{row.parent_phone}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 font-mono text-slate-500">{row.last_entry_date}</td>
                                            <td className="px-4 py-2.5 text-slate-600">{row.last_description}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold text-emerald-700">{fmt(row.credit_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 text-center">
                                                <Link href={route('finance.students.show', row.student_id)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 border border-indigo-200 text-indigo-700 font-bold">
                                                    <Eye size={11} /> عرض الملف
                                                </Link>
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

    if (tab === 'collector_statement') {
        const collectors = collectorStatementReport?.collectors || [];
        const vouchers = collectorStatementReport?.vouchers || [];
        const t = collectorStatementReport?.totals || {};
        const q = search.trim().toLowerCase();
        const visibleVouchers = q
            ? vouchers.filter((v) =>
                [v.receipt_number, v.student_name, v.collector_name, v.reference_no].some((val) =>
                    String(val || '').toLowerCase().includes(q)
                )
            )
            : vouchers;

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">كشف حساب المحصّل وعهدة أمين الصندوق</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">يعرض المقبوضات النقدية وغير النقدية والاستردادات والمبالغ المرحلة مقابل العهدة المفتوحة غير المرحلة.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative">
                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input placeholder="بحث برقم السند أو الطالب..." value={search} onChange={(e) => setSearch(e.target.value)} className={inputCls} />
                        </div>
                        <a
                            href={`${route('finance.reports.collector-statement.csv')}${qs ? `?${qs}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.collector-statement.pdf')}${qs ? `?${qs}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold"
                        >
                            <Printer size={13} /> طباعة PDF
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي المقبوضات</p>
                        <p className="text-sm font-bold text-emerald-700 mt-1 tabular-nums">{fmt(t.total_receipts, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-sky-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المقبوضات النقدية</p>
                        <p className="text-sm font-bold text-sky-700 mt-1 tabular-nums">{fmt(t.cash_receipts, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-rose-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الاستردادات</p>
                        <p className="text-sm font-bold text-rose-600 mt-1 tabular-nums">{fmt(t.total_refunds, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-indigo-500`}>
                        <p className="text-[11px] font-bold text-slate-500">المرحّل للصندوق</p>
                        <p className="text-sm font-bold text-indigo-700 mt-1 tabular-nums">{fmt(t.posted_amount, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-amber-500`}>
                        <p className="text-[11px] font-bold text-slate-500">العهدة المفتوحة غير المرحلة</p>
                        <p className="text-sm font-bold text-amber-700 mt-1 tabular-nums">{fmt(t.open_custody_amount, symbol)}</p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                        ملخص عهدة المحصلين ({collectors.length})
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold">
                                <tr>
                                    <th className="px-4 py-2.5">المحصّل</th>
                                    <th className="px-4 py-2.5">السندات</th>
                                    <th className="px-4 py-2.5">نقدي</th>
                                    <th className="px-4 py-2.5">غير نقدي</th>
                                    <th className="px-4 py-2.5">الاستردادات</th>
                                    <th className="px-4 py-2.5">الصافي</th>
                                    <th className="px-4 py-2.5">المرحّل</th>
                                    <th className="px-4 py-2.5">العهدة المفتوحة</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {collectors.length === 0 ? (
                                    <tr><td colSpan={8} className="text-center py-8 text-slate-400">لا توجد حركات محصلين في الفترة المحددة</td></tr>
                                ) : (
                                    collectors.map((c, idx) => (
                                        <tr key={c.collector_id ?? `c_${idx}`} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 font-bold">{c.collector_name}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{c.vouchers_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-sky-700">{fmt(c.cash_receipts, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{fmt(c.non_cash_receipts, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-rose-600">{fmt(c.total_refunds, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold">{fmt(c.net_total, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-emerald-700 font-semibold">{fmt(c.posted_amount, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold text-amber-700">{fmt(c.open_custody_amount, symbol)}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                        تفاصيل السندات ({visibleVouchers.length})
                    </div>
                    <div className="overflow-x-auto max-h-[420px]">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold sticky top-0">
                                <tr>
                                    <th className="px-4 py-2.5">رقم السند</th>
                                    <th className="px-4 py-2.5">التاريخ</th>
                                    <th className="px-4 py-2.5">المحصّل</th>
                                    <th className="px-4 py-2.5">الطالب</th>
                                    <th className="px-4 py-2.5">النوع</th>
                                    <th className="px-4 py-2.5">الطريقة</th>
                                    <th className="px-4 py-2.5">المبلغ</th>
                                    <th className="px-4 py-2.5">الترحيل للصندوق</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {visibleVouchers.length === 0 ? (
                                    <tr><td colSpan={8} className="text-center py-8 text-slate-400">لا توجد سندات مطابقة</td></tr>
                                ) : (
                                    visibleVouchers.map((v) => (
                                        <tr key={v.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2 font-mono font-bold">{v.receipt_number}</td>
                                            <td className="px-4 py-2 font-mono text-slate-500">{v.payment_date}</td>
                                            <td className="px-4 py-2">{v.collector_name}</td>
                                            <td className="px-4 py-2 font-semibold">{v.student_name}</td>
                                            <td className="px-4 py-2">{DIR_LABELS[v.direction] || v.direction}</td>
                                            <td className="px-4 py-2">{METHOD_LABELS[v.payment_method] || v.payment_method}</td>
                                            <td className={`px-4 py-2 tabular-nums font-bold ${v.direction === 'refund' ? 'text-rose-600' : 'text-emerald-700'}`}>{fmt(v.amount, symbol)}</td>
                                            <td className="px-4 py-2">
                                                <span className={`px-2 py-0.5 rounded border text-[10px] font-bold ${v.is_posted ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'}`}>
                                                    {v.is_posted ? 'مرحّل' : 'مفتوح (عهدة)'}
                                                </span>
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

    if (tab === 'bank_statement') {
        const banks = bankStatementReport?.banks || [];
        const transactions = bankStatementReport?.transactions || [];
        const t = bankStatementReport?.totals || {};
        const q = search.trim().toLowerCase();
        const visibleTx = q
            ? transactions.filter((tr) =>
                [tr.receipt_number, tr.student_name, tr.bank_name, tr.reference_no].some((v) =>
                    String(v || '').toLowerCase().includes(q)
                )
            )
            : transactions;

        return (
            <div className="space-y-4">
                <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                    <div>
                        <h3 className="text-xs font-bold text-slate-900 dark:text-white">كشف حساب البنوك والمطابقة البنكية</h3>
                        <p className="text-[11px] text-slate-500 mt-0.5">حركة التحويلات البنكية والشيكات وبطاقات POS مجمّعة لكل بنك لتسهيل المطابقة مع الكشف البنكي الشهري.</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative">
                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input placeholder="بحث بالمرجع أو السند أو الطالب..." value={search} onChange={(e) => setSearch(e.target.value)} className={inputCls} />
                        </div>
                        <a
                            href={`${route('finance.reports.bank-statement.csv')}${qs ? `?${qs}` : ''}`}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold"
                        >
                            <Download size={13} /> تصدير CSV
                        </a>
                        <a
                            href={`${route('finance.reports.bank-statement.pdf')}${qs ? `?${qs}` : ''}`}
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
                        <p className="text-[11px] font-bold text-slate-500">عدد البنوك</p>
                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{t.banks_count || 0}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-indigo-500`}>
                        <p className="text-[11px] font-bold text-slate-500">عدد العمليات</p>
                        <p className="text-lg font-bold text-indigo-700 mt-1 tabular-nums">{t.transactions_count || 0}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                        <p className="text-[11px] font-bold text-slate-500">إجمالي الوارد</p>
                        <p className="text-sm font-bold text-emerald-700 mt-1 tabular-nums">{fmt(t.inflow_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-rose-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الاستردادات</p>
                        <p className="text-sm font-bold text-rose-600 mt-1 tabular-nums">{fmt(t.outflow_total, symbol)}</p>
                    </div>
                    <div className={`${cardCls} p-3.5 border-t-2 border-t-teal-500`}>
                        <p className="text-[11px] font-bold text-slate-500">الصافي البنكي</p>
                        <p className="text-sm font-bold text-teal-700 mt-1 tabular-nums">{fmt(t.net_total, symbol)}</p>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                        ملخص الحسابات البنكية ({banks.length})
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold">
                                <tr>
                                    <th className="px-4 py-2.5">اسم البنك</th>
                                    <th className="px-4 py-2.5">عدد العمليات</th>
                                    <th className="px-4 py-2.5">إجمالي الوارد</th>
                                    <th className="px-4 py-2.5">الاستردادات</th>
                                    <th className="px-4 py-2.5">الصافي</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {banks.length === 0 ? (
                                    <tr><td colSpan={5} className="text-center py-8 text-slate-400">لا توجد حركات بنكية في الفترة المحددة</td></tr>
                                ) : (
                                    banks.map((b) => (
                                        <tr key={b.bank_name} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 font-bold">{b.bank_name}</td>
                                            <td className="px-4 py-2.5 tabular-nums">{b.transactions_count}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-emerald-700 font-semibold">{fmt(b.inflow_total, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-rose-600">{fmt(b.outflow_total, symbol)}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-bold">{fmt(b.net_total, symbol)}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className={`${cardCls} overflow-hidden`}>
                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">
                        تفاصيل العمليات البنكية ({visibleTx.length})
                    </div>
                    <div className="overflow-x-auto max-h-[420px]">
                        <table className="w-full text-xs text-right">
                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold sticky top-0">
                                <tr>
                                    <th className="px-4 py-2.5">التاريخ</th>
                                    <th className="px-4 py-2.5">رقم السند</th>
                                    <th className="px-4 py-2.5">الطالب</th>
                                    <th className="px-4 py-2.5">البنك</th>
                                    <th className="px-4 py-2.5">الطريقة</th>
                                    <th className="px-4 py-2.5">رقم المرجع</th>
                                    <th className="px-4 py-2.5">المبلغ</th>
                                    <th className="px-4 py-2.5">الترحيل</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {visibleTx.length === 0 ? (
                                    <tr><td colSpan={8} className="text-center py-8 text-slate-400">لا توجد عمليات مطابقة</td></tr>
                                ) : (
                                    visibleTx.map((tr) => (
                                        <tr key={tr.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2 font-mono text-slate-500">{tr.payment_date}</td>
                                            <td className="px-4 py-2 font-mono font-bold">{tr.receipt_number}</td>
                                            <td className="px-4 py-2 font-semibold">{tr.student_name}</td>
                                            <td className="px-4 py-2">{tr.bank_name}</td>
                                            <td className="px-4 py-2">{METHOD_LABELS[tr.payment_method] || tr.payment_method}</td>
                                            <td className="px-4 py-2 font-mono">{tr.reference_no}</td>
                                            <td className={`px-4 py-2 tabular-nums font-bold ${tr.direction === 'refund' ? 'text-rose-600' : 'text-emerald-700'}`}>{fmt(tr.amount, symbol)}</td>
                                            <td className="px-4 py-2">
                                                <span className={`px-2 py-0.5 rounded border text-[10px] font-bold ${tr.is_posted ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'}`}>
                                                    {tr.is_posted ? 'مرحّل' : 'مفتوح'}
                                                </span>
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

    return null;
}
