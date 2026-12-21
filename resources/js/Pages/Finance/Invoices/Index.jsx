import React, { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    FileText, Plus, Layers, Printer, Eye, X, Search,
    CheckCircle2, Clock, AlertTriangle, ShieldAlert, Banknote,
    RotateCcw, FileSpreadsheet, Users, Sparkles,
} from 'lucide-react';

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const statusBadge = (s) => {
    const map = {
        paid: ['مدفوعة', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'],
        partial: ['جزئية', 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'],
        overdue: ['متأخرة', 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'],
        issued: ['صادرة', 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300'],
        cancelled: ['ملغاة', 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400'],
        draft: ['مسودة', 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'],
    };
    const [label, cls] = map[s] || [s, 'bg-slate-100 text-slate-600'];
    return <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold ${cls}`}>{label}</span>;
};

export default function FinanceInvoicesIndex({
    invoices,
    summary = {},
    unbilledCount = 0,
    setting,
    academicYears = [],
    sections = [],
    grades = [],
    divisions = [],
    installmentPlans = [],
    feePlans = [],
    students = [],
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const [showSingle, setShowSingle] = useState(false);
    const [showBulk, setShowBulk] = useState(false);
    const [quickPayInvoice, setQuickPayInvoice] = useState(null);
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [studentQuery, setStudentQuery] = useState('');

    const symbol = setting?.currency_symbol || 'ريال';
    const statusCounts = summary?.status_counts || {};
    const rows = invoices?.data || [];

    const singleForm = useForm({
        branch_id: filters.branch_id,
        student_id: '',
        academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
        fee_plan_id: '',
        installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        issue_date: new Date().toISOString().slice(0, 10),
        include_carry_forward: false,
        apply_sibling_discount: true,
        is_tax_exempt: false,
        notes: '',
    });

    const bulkForm = useForm({
        branch_id: filters.branch_id,
        academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
        section_id: '',
        grade_id: '',
        division_id: '',
        fee_plan_id: '',
        installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        include_carry_forward: false,
        apply_sibling_discount: true,
    });

    const quickPayForm = useForm({
        branch_id: filters.branch_id,
        student_id: '',
        invoice_id: '',
        amount: '',
        payment_method: 'cash',
        payment_date: new Date().toISOString().slice(0, 10),
        reference_no: '',
        bank_name: '',
        notes: '',
    });

    const filteredDivisions = useMemo(
        () => filters.grade_id ? divisions.filter((d) => String(d.grade_id) === String(filters.grade_id)) : divisions,
        [divisions, filters.grade_id]
    );

    const bulkFilteredGrades = useMemo(
        () => bulkForm.data.section_id ? grades.filter((g) => String(g.section_id) === String(bulkForm.data.section_id)) : grades,
        [grades, bulkForm.data.section_id]
    );

    const bulkFilteredDivisions = useMemo(
        () => bulkForm.data.grade_id ? divisions.filter((d) => String(d.grade_id) === String(bulkForm.data.grade_id)) : divisions,
        [divisions, bulkForm.data.grade_id]
    );

    const filteredStudents = useMemo(() => {
        const q = studentQuery.trim().toLowerCase();
        if (!q) return students.slice(0, 80);
        return students
            .filter((s) => (s.name || '').toLowerCase().includes(q) || (s.username || '').toLowerCase().includes(q))
            .slice(0, 80);
    }, [students, studentQuery]);

    const applyFilter = (patch) => {
        router.get(route('finance.invoices.index'), { ...filters, ...patch, page: 1 }, { preserveState: true });
    };

    const resetFilters = () => {
        setSearchTerm('');
        router.get(route('finance.invoices.index'), {
            branch_id: filters.branch_id,
            academic_year_id: filters.academic_year_id,
        }, { preserveState: true });
    };

    const openQuickPay = (inv) => {
        setQuickPayInvoice(inv);
        quickPayForm.setData({
            branch_id: filters.branch_id,
            student_id: inv.student_id,
            invoice_id: inv.id,
            amount: Number(inv.remaining_balance || 0),
            payment_method: 'cash',
            payment_date: new Date().toISOString().slice(0, 10),
            reference_no: '',
            bank_name: '',
            notes: `تحصيل سريع للفاتورة ${inv.invoice_number}`,
        });
    };

    const submitQuickPay = (e) => {
        e.preventDefault();
        quickPayForm.post(route('finance.payments.store'), {
            preserveScroll: true,
            onSuccess: () => setQuickPayInvoice(null),
        });
    };

    const statusPills = [
        { key: '', label: 'الكل', count: statusCounts.all ?? 0, activeCls: 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' },
        { key: 'issued', label: 'صادرة', count: statusCounts.issued ?? 0, activeCls: 'bg-sky-600 text-white' },
        { key: 'partial', label: 'جزئية', count: statusCounts.partial ?? 0, activeCls: 'bg-amber-600 text-white' },
        { key: 'paid', label: 'مدفوعة', count: statusCounts.paid ?? 0, activeCls: 'bg-emerald-600 text-white' },
        { key: 'overdue', label: 'متأخرة', count: statusCounts.overdue ?? 0, activeCls: 'bg-rose-600 text-white' },
        { key: 'cancelled', label: 'ملغاة', count: statusCounts.cancelled ?? 0, activeCls: 'bg-slate-600 text-white' },
    ];

    const hasActiveFilters = Boolean(filters.status || filters.grade_id || filters.division_id || filters.blocked_only || filters.search);

    return (
        <AdminLayout activeMenu="فواتير وحسابات الطلاب">
            <Head title="فواتير وحسابات الطلاب" />

            <div className="space-y-5">
                {flash?.success && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold">{flash.success}</div>}
                {flash?.error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-bold">{flash.error}</div>}

                {/* 1. Executive Hero Header */}
                <div className="relative overflow-hidden rounded-3xl bg-gradient-to-l from-slate-900 via-sky-950 to-slate-900 p-6 text-white shadow-lg border border-sky-900/40">
                    <div className="pointer-events-none absolute -top-20 -left-20 h-56 w-56 rounded-full bg-sky-500/15 blur-3xl" />
                    <div className="pointer-events-none absolute -bottom-24 right-16 h-52 w-52 rounded-full bg-emerald-500/10 blur-3xl" />

                    <div className="relative flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sky-500/20 border border-sky-400/30 text-sky-200 text-xs font-bold">
                                    <Sparkles size={13} /> إدارة الذمم والفوترة
                                </span>
                                <span className="px-2.5 py-1 rounded-full bg-white/10 text-slate-200 text-xs font-semibold">
                                    {setting?.currency_code || 'YER'} ({symbol})
                                </span>
                                {unbilledCount > 0 && (
                                    <Link
                                        href={route('finance.billing.index', { tab: 'unbilled', branch_id: filters.branch_id, academic_year_id: filters.academic_year_id })}
                                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-bold hover:bg-amber-500/30 transition"
                                    >
                                        <Users size={12} /> {unbilledCount} طالب غير مفوتر
                                    </Link>
                                )}
                            </div>
                            <h1 className="text-2xl font-black tracking-tight flex items-center gap-3">
                                <span className="p-2.5 rounded-2xl bg-sky-500/20 text-sky-300 border border-sky-400/20">
                                    <FileText size={23} />
                                </span>
                                فواتير وحسابات الطلاب
                            </h1>
                            <p className="text-xs text-slate-300">
                                إصدار ومتابعة الفواتير، التحصيل السريع، نسبة السداد، وكشوف الحسابات وحالة الحجب المالي للطلاب.
                            </p>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <Link
                                href={route('finance.billing.index')}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-white/10 border border-white/20 text-white text-sm font-bold hover:bg-white/20 transition"
                            >
                                <Layers size={16} /> معالج إنزال الرسوم والدفعات
                            </Link>
                            <button
                                onClick={() => setShowSingle(true)}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-500 text-slate-950 text-sm font-extrabold hover:bg-emerald-400 transition shadow-sm"
                            >
                                <Plus size={16} /> فاتورة فردية
                            </button>
                            <button
                                onClick={() => setShowBulk(true)}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-500 text-white text-sm font-bold hover:bg-indigo-400 transition shadow-sm"
                            >
                                <Layers size={16} /> إصدار جماعي سريع
                            </button>
                        </div>
                    </div>
                </div>

                {/* 2. Live Summary KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-slate-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>الفواتير المطابقة</span>
                            <FileText size={16} className="text-slate-400" />
                        </div>
                        <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">{summary.invoices_count ?? 0}</p>
                        <p className="text-[11px] text-emerald-600 font-bold mt-0.5">{summary.paid_count ?? 0} مدفوعة بالكامل</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-sky-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>إجمالي الصافي</span>
                            <FileSpreadsheet size={16} className="text-sky-500" />
                        </div>
                        <p className="text-lg font-black text-slate-900 dark:text-white mt-1.5 tabular-nums truncate">{money(summary.total_net, symbol)}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">{summary.active_count ?? 0} فاتورة نشطة</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-emerald-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>إجمالي المحصّل</span>
                            <CheckCircle2 size={16} className="text-emerald-500" />
                        </div>
                        <p className="text-lg font-black text-emerald-600 mt-1.5 tabular-nums truncate">{money(summary.total_paid, symbol)}</p>
                        <div className="mt-1.5 flex items-center gap-2">
                            <div className="flex-1 h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                <div className="h-full bg-emerald-500 rounded-full" style={{ width: `${Math.min(100, summary.collection_rate || 0)}%` }} />
                            </div>
                            <span className="text-[10px] font-black text-emerald-700 tabular-nums">{summary.collection_rate ?? 0}%</span>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-amber-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>المتبقي للتحصيل</span>
                            <Clock size={16} className="text-amber-500" />
                        </div>
                        <p className="text-lg font-black text-amber-600 mt-1.5 tabular-nums truncate">{money(summary.total_remaining, symbol)}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">أرصدة قيد السداد</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-rose-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>متأخرات ومحجوبون</span>
                            <ShieldAlert size={16} className="text-rose-500" />
                        </div>
                        <div className="flex items-baseline gap-3 mt-1.5">
                            <button type="button" onClick={() => applyFilter({ status: 'overdue' })} className="text-lg font-black text-rose-600 hover:underline tabular-nums">
                                {summary.overdue_count ?? 0} <span className="text-[11px] font-bold">متأخرة</span>
                            </button>
                            <span className="text-slate-300">|</span>
                            <button type="button" onClick={() => applyFilter({ blocked_only: !filters.blocked_only })} className="text-lg font-black text-red-600 hover:underline tabular-nums">
                                {summary.blocked_count ?? 0} <span className="text-[11px] font-bold">محجوب</span>
                            </button>
                        </div>
                        <p className="text-[11px] text-slate-400 mt-0.5">انقر للفلترة السريعة</p>
                    </div>
                </div>

                {/* 3. Smart Filter Bar + Status Pills */}
                <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap gap-1.5">
                            {statusPills.map((pill) => {
                                const isActive = String(filters.status || '') === pill.key;
                                return (
                                    <button
                                        key={pill.key || 'all'}
                                        type="button"
                                        onClick={() => applyFilter({ status: pill.key })}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition ${
                                            isActive
                                                ? pill.activeCls
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'
                                        }`}
                                    >
                                        <span>{pill.label}</span>
                                        <span className={`px-1.5 py-0.2 rounded-full text-[10px] ${isActive ? 'bg-white/20 text-current' : 'bg-white dark:bg-slate-900 text-slate-500'}`}>
                                            {pill.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => applyFilter({ blocked_only: !filters.blocked_only })}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition ${
                                    filters.blocked_only
                                        ? 'bg-red-600 text-white border-red-600'
                                        : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50'
                                }`}
                            >
                                <ShieldAlert size={14} /> المحجوبون مالياً فقط
                            </button>
                            {hasActiveFilters && (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 dark:bg-rose-900/20 hover:bg-rose-100"
                                >
                                    <RotateCcw size={13} /> تصفير
                                </button>
                            )}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-6 gap-2.5 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div className="relative md:col-span-2">
                            <Search size={15} className="absolute right-3 top-2.5 text-slate-400" />
                            <input
                                placeholder="بحث باسم الطالب، الرقم الأكاديمي، أو رقم الفاتورة..."
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilter({ search: searchTerm })}
                                className="w-full pr-9 pl-8 py-2 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-sm"
                            />
                            {searchTerm && (
                                <button
                                    type="button"
                                    onClick={() => { setSearchTerm(''); applyFilter({ search: '' }); }}
                                    className="absolute left-2.5 top-2.5 text-slate-400 hover:text-slate-600"
                                >
                                    <X size={14} />
                                </button>
                            )}
                        </div>
                        {canSwitchBranches && branches.length > 1 && (
                            <select value={filters.branch_id || ''} onChange={(e) => applyFilter({ branch_id: e.target.value })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </select>
                        )}
                        <select value={filters.academic_year_id || ''} onChange={(e) => applyFilter({ academic_year_id: e.target.value, division_id: '' })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                        </select>
                        <select value={filters.grade_id || ''} onChange={(e) => applyFilter({ grade_id: e.target.value, division_id: '' })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">كل الصفوف</option>
                            {grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                        </select>
                        <select value={filters.division_id || ''} onChange={(e) => applyFilter({ division_id: e.target.value })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">كل الشعب</option>
                            {filteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                        </select>
                    </div>
                </div>

                {/* 4. Professional Invoices Table + Pagination */}
                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800 text-xs text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-3.5">الفاتورة</th>
                                    <th className="px-4 py-3.5">الطالب</th>
                                    <th className="px-4 py-3.5">الصف / الشعبة</th>
                                    <th className="px-4 py-3.5">الصافي</th>
                                    <th className="px-4 py-3.5">نسبة السداد</th>
                                    <th className="px-4 py-3.5">المتبقي</th>
                                    <th className="px-4 py-3.5">الحالة</th>
                                    <th className="px-4 py-3.5">إجراءات سريعة</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.length === 0 ? (
                                    <tr>
                                        <td colSpan={8} className="text-center py-12 text-slate-400">
                                            <div className="flex flex-col items-center gap-2">
                                                <AlertTriangle size={28} className="text-slate-300" />
                                                <p className="font-bold">لا توجد فواتير مطابقة لمعايير البحث</p>
                                            </div>
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((inv) => {
                                        const net = Number(inv.net_total || 0);
                                        const paid = Number(inv.paid_total || 0);
                                        const rem = Number(inv.remaining_balance || 0);
                                        const pct = net > 0 ? Math.min(100, Math.round((paid / net) * 100)) : (inv.status === 'paid' ? 100 : 0);
                                        const isBlocked = Boolean(inv.enrollment?.is_result_blocked);
                                        const canQuickPay = inv.status !== 'cancelled' && inv.status !== 'paid' && rem > 0;

                                        return (
                                            <tr key={inv.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition">
                                                <td className="px-4 py-3">
                                                    <div className="font-extrabold text-slate-900 dark:text-white tabular-nums">{inv.invoice_number}</div>
                                                    <div className="text-[11px] text-slate-400 tabular-nums">{String(inv.issue_date || '').slice(0, 10)}</div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <span className="font-bold text-slate-800 dark:text-slate-100">{inv.student?.user?.name || '—'}</span>
                                                        {isBlocked && (
                                                            <span className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300 text-[10px] font-extrabold">
                                                                <ShieldAlert size={10} /> محجوب
                                                            </span>
                                                        )}
                                                    </div>
                                                    {inv.student?.user?.username && (
                                                        <div className="text-[11px] text-slate-400">{inv.student.user.username}</div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                                    {inv.enrollment?.division?.grade?.name || '—'} / {inv.enrollment?.division?.name || '—'}
                                                </td>
                                                <td className="px-4 py-3 font-extrabold tabular-nums text-slate-900 dark:text-white">
                                                    {money(net, symbol)}
                                                </td>
                                                <td className="px-4 py-3 min-w-[140px]">
                                                    <div className="flex justify-between text-[11px] font-bold mb-1 tabular-nums">
                                                        <span className="text-emerald-600">{Number(paid).toLocaleString('en-US')}</span>
                                                        <span className="text-slate-400">{pct}%</span>
                                                    </div>
                                                    <div className="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                        <div
                                                            className={`h-full rounded-full ${pct >= 100 ? 'bg-emerald-500' : pct > 0 ? 'bg-amber-500' : 'bg-slate-300'}`}
                                                            style={{ width: `${pct}%` }}
                                                        />
                                                    </div>
                                                </td>
                                                <td className={`px-4 py-3 font-extrabold tabular-nums ${rem > 0 ? 'text-rose-600' : 'text-emerald-600'}`}>
                                                    {money(rem, symbol)}
                                                </td>
                                                <td className="px-4 py-3">{statusBadge(inv.status)}</td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-2.5 text-xs font-bold">
                                                        {canQuickPay && (
                                                            <button
                                                                type="button"
                                                                onClick={() => openQuickPay(inv)}
                                                                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 transition"
                                                            >
                                                                <Banknote size={13} /> تحصيل
                                                            </button>
                                                        )}
                                                        <Link href={route('finance.students.show', inv.student_id)} className="inline-flex items-center gap-1 text-indigo-600 hover:underline">
                                                            <Eye size={13} /> الملف
                                                        </Link>
                                                        <a href={route('finance.invoices.pdf', inv.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-emerald-600 hover:underline">
                                                            <Printer size={13} /> فاتورة
                                                        </a>
                                                        <a href={route('finance.students.statement.pdf', inv.student_id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sky-600 hover:underline">
                                                            <FileSpreadsheet size={13} /> كشف
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination Bar */}
                    {invoices?.links && invoices.links.length > 3 && (
                        <div className="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                            <div className="text-slate-500">
                                عرض <strong>{invoices.from || 0}</strong> إلى <strong>{invoices.to || 0}</strong> من أصل <strong>{invoices.total || 0}</strong> فاتورة
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {invoices.links.map((link, idx) => (
                                    <button
                                        key={idx}
                                        type="button"
                                        disabled={!link.url || link.active}
                                        onClick={() => link.url && router.visit(link.url, { preserveState: true })}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        className={`px-3 py-1.5 rounded-lg font-bold transition ${
                                            link.active
                                                ? 'bg-indigo-600 text-white'
                                                : link.url
                                                    ? 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200'
                                                    : 'text-slate-300 dark:text-slate-600 cursor-not-allowed'
                                        }`}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Quick Pay Modal */}
            {quickPayInvoice && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form onSubmit={submitQuickPay} className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-4 shadow-xl">
                        <div className="flex items-center justify-between">
                            <h3 className="font-extrabold flex items-center gap-2 text-emerald-700 dark:text-emerald-300">
                                <Banknote size={18} /> تحصيل سريع — {quickPayInvoice.invoice_number}
                            </h3>
                            <button type="button" onClick={() => setQuickPayInvoice(null)}><X size={18} /></button>
                        </div>
                        <div className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800 text-xs space-y-1">
                            <div>الطالب: <strong>{quickPayInvoice.student?.user?.name}</strong></div>
                            <div>المتبقي على الفاتورة: <strong className="text-rose-600">{money(quickPayInvoice.remaining_balance, symbol)}</strong></div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-bold text-slate-500 block mb-1">المبلغ المحصّل</label>
                                <input required type="number" step="0.01" min="0.01" value={quickPayForm.data.amount} onChange={(e) => quickPayForm.setData('amount', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm font-bold" />
                            </div>
                            <div>
                                <label className="text-xs font-bold text-slate-500 block mb-1">تاريخ السند</label>
                                <input required type="date" value={quickPayForm.data.payment_date} onChange={(e) => quickPayForm.setData('payment_date', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-bold text-slate-500 block mb-1">طريقة الدفع</label>
                                <select value={quickPayForm.data.payment_method} onChange={(e) => quickPayForm.setData('payment_method', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-bold text-slate-500 block mb-1">رقم المرجع (اختياري)</label>
                                <input value={quickPayForm.data.reference_no} onChange={(e) => quickPayForm.setData('reference_no', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                            </div>
                        </div>
                        <input placeholder="ملاحظات..." value={quickPayForm.data.notes} onChange={(e) => quickPayForm.setData('notes', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <button type="submit" disabled={quickPayForm.processing} className="w-full py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-sm hover:bg-emerald-700 disabled:opacity-50">
                            {quickPayForm.processing ? 'جارٍ التسجيل...' : 'تأكيد التحصيل وإصدار السند'}
                        </button>
                    </form>
                </div>
            )}

            {/* Single Invoice Modal (with student search) */}
            {showSingle && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            singleForm.post(route('finance.invoices.store'), { onSuccess: () => setShowSingle(false) });
                        }}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-3.5 shadow-xl"
                    >
                        <div className="flex items-center justify-between">
                            <h3 className="font-extrabold">إصدار فاتورة فردية</h3>
                            <button type="button" onClick={() => setShowSingle(false)}><X size={18} /></button>
                        </div>
                        <div className="space-y-1.5">
                            <div className="relative">
                                <Search size={14} className="absolute right-3 top-2.5 text-slate-400" />
                                <input
                                    placeholder="ابحث عن الطالب بالاسم أو المعرف..."
                                    value={studentQuery}
                                    onChange={(e) => setStudentQuery(e.target.value)}
                                    className="w-full pr-8 pl-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs"
                                />
                            </div>
                            <select required value={singleForm.data.student_id} onChange={(e) => singleForm.setData('student_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                <option value="">اختر الطالب ({filteredStudents.length})...</option>
                                {filteredStudents.map((s) => <option key={s.id} value={s.id}>{s.name} ({s.username})</option>)}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <select value={singleForm.data.academic_year_id} onChange={(e) => singleForm.setData('academic_year_id', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                            </select>
                            <input type="date" value={singleForm.data.issue_date} onChange={(e) => singleForm.setData('issue_date', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        </div>
                        <select value={singleForm.data.fee_plan_id} onChange={(e) => singleForm.setData('fee_plan_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">حسب تسعيرة الصف تلقائياً (أو اختر خطة رسوم)</option>
                            {feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}
                        </select>
                        <select value={singleForm.data.installment_plan_id} onChange={(e) => singleForm.setData('installment_plan_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">الخطة الافتراضية / دفعة واحدة</option>
                            {installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </select>
                        <input placeholder="ملاحظات (اختياري)" value={singleForm.data.notes} onChange={(e) => singleForm.setData('notes', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <div className="space-y-1 text-xs font-semibold">
                            <label className="flex items-center gap-2"><input type="checkbox" checked={singleForm.data.apply_sibling_discount} onChange={(e) => singleForm.setData('apply_sibling_discount', e.target.checked)} /> تطبيق خصم الإخوة التلقائي</label>
                            <label className="flex items-center gap-2"><input type="checkbox" checked={singleForm.data.include_carry_forward} onChange={(e) => singleForm.setData('include_carry_forward', e.target.checked)} /> ترحيل المتأخرات من السنوات السابقة</label>
                            <label className="flex items-center gap-2"><input type="checkbox" checked={singleForm.data.is_tax_exempt} onChange={(e) => singleForm.setData('is_tax_exempt', e.target.checked)} /> إعفاء ضريبي للطالب</label>
                        </div>
                        <button type="submit" disabled={singleForm.processing} className="w-full py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-sm">إصدار الفاتورة</button>
                    </form>
                </div>
            )}

            {/* Bulk Generate Modal (cascading Section -> Grade -> Division) */}
            {showBulk && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            bulkForm.post(route('finance.invoices.bulk'), { onSuccess: () => setShowBulk(false) });
                        }}
                        className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-3.5 shadow-xl"
                    >
                        <div className="flex items-center justify-between">
                            <h3 className="font-extrabold">إصدار فواتير جماعي سريع</h3>
                            <button type="button" onClick={() => setShowBulk(false)}><X size={18} /></button>
                        </div>
                        <div className="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-900/20 text-[11px] text-indigo-700 dark:text-indigo-300">
                            للمعاينة قبل الإنزال أو تطبيق احتساب جزئي أو استثناء طلاب، استخدم <Link href={route('finance.billing.index')} className="underline font-bold">معالج إنزال الرسوم والدفعات</Link>.
                        </div>
                        <select required value={bulkForm.data.academic_year_id} onChange={(e) => bulkForm.setData('academic_year_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                        </select>
                        <select value={bulkForm.data.section_id} onChange={(e) => bulkForm.setData({ ...bulkForm.data, section_id: e.target.value, grade_id: '', division_id: '' })} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">كل المراحل</option>
                            {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </select>
                        <div className="grid grid-cols-2 gap-2">
                            <select value={bulkForm.data.grade_id} onChange={(e) => bulkForm.setData({ ...bulkForm.data, grade_id: e.target.value, division_id: '' })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                <option value="">كل الصفوف</option>
                                {bulkFilteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                            </select>
                            <select value={bulkForm.data.division_id} onChange={(e) => bulkForm.setData('division_id', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                <option value="">كل الشعب</option>
                                {bulkFilteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </select>
                        </div>
                        <select value={bulkForm.data.fee_plan_id} onChange={(e) => bulkForm.setData('fee_plan_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                            <option value="">حسب تسعيرة الصف تلقائياً (أو اختر خطة رسوم)</option>
                            {feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}
                        </select>
                        <div className="space-y-1 text-xs font-semibold">
                            <label className="flex items-center gap-2"><input type="checkbox" checked={bulkForm.data.apply_sibling_discount} onChange={(e) => bulkForm.setData('apply_sibling_discount', e.target.checked)} /> تطبيق خصم الإخوة التلقائي</label>
                            <label className="flex items-center gap-2"><input type="checkbox" checked={bulkForm.data.include_carry_forward} onChange={(e) => bulkForm.setData('include_carry_forward', e.target.checked)} /> ترحيل المتأخرات السابقة</label>
                        </div>
                        <button type="submit" disabled={bulkForm.processing} className="w-full py-2.5 rounded-xl bg-indigo-600 text-white font-bold text-sm">تنفيذ الإصدار الجماعي</button>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
