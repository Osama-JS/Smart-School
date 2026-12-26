import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowUpRight,
    Banknote,
    BarChart3,
    CalendarClock,
    CheckCircle2,
    CheckSquare,
    Clock,
    CreditCard,
    Eye,
    FileCheck,
    FileText,
    GraduationCap,
    Handshake,
    Layers,
    Lock,
    Printer,
    Receipt,
    ShieldAlert,
    Sliders,
    TrendingUp,
    Vault,
    Wallet,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const shortMoney = (v) => {
    const n = Number(v || 0);
    if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1)}M`;
    if (n >= 1_000) return `${(n / 1_000).toFixed(1)}K`;
    return n.toLocaleString('en-US');
};

const methodMeta = (m) => ({
    cash: { label: 'نقدي', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/60', bar: 'bg-emerald-600' },
    bank_transfer: { label: 'تحويل بنكي', cls: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800/60', bar: 'bg-sky-600' },
    pos_card: { label: 'بطاقة / POS', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/60', bar: 'bg-indigo-600' },
    cheque: { label: 'شيك', cls: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/60', bar: 'bg-amber-600' },
    online: { label: 'إلكتروني', cls: 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-900/30 dark:text-purple-300 dark:border-purple-800/60', bar: 'bg-purple-600' },
}[m] || { label: m || '—', cls: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700', bar: 'bg-slate-500' });

const directionMeta = (d) => ({
    refund: { label: 'استرداد', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/60', sign: '-' },
    credit_note: { label: 'إشعار دائن', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/60', sign: '' },
    payment: { label: 'قبض', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/60', sign: '' },
}[d] || { label: 'قبض', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/60', sign: '' });

function DonutGauge({ percent = 0, label = 'نسبة التحصيل' }) {
    const clamped = Math.max(0, Math.min(100, Number(percent || 0)));
    const r = 52;
    const c = 2 * Math.PI * r;
    const offset = c - (clamped / 100) * c;
    const strokeColor = clamped >= 75 ? '#059669' : clamped >= 45 ? '#d97706' : '#e11d48';

    return (
        <div className="relative flex flex-col items-center justify-center py-2">
            <svg width="136" height="136" viewBox="0 0 136 136" className="-rotate-90">
                <circle cx="68" cy="68" r={r} fill="none" stroke="currentColor" strokeWidth="12" className="text-slate-100 dark:text-slate-800" />
                <circle
                    cx="68"
                    cy="68"
                    r={r}
                    fill="none"
                    stroke={strokeColor}
                    strokeWidth="12"
                    strokeLinecap="round"
                    strokeDasharray={c}
                    strokeDashoffset={offset}
                    className="transition-all duration-500"
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center">
                <span className="text-2xl font-bold text-slate-900 dark:text-white tabular-nums">{clamped.toFixed(1)}%</span>
                <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">{label}</span>
            </div>
        </div>
    );
}

export default function FinanceDashboard({
    stats,
    setting,
    operational = {},
    gradeBreakdown = [],
    latestPayments = [],
    pendingTransfers = [],
    pendingDiscounts = [],
    academicYears = [],
    branches = [],
    canSwitchBranches = false,
    can = {},
    filters = {},
}) {
    const symbol = setting?.currency_symbol || 'ريال';
    const [inboxTab, setInboxTab] = useState(pendingTransfers.length > 0 ? 'transfers' : 'discounts');

    useEffect(() => {
        setInboxTab(pendingTransfers.length > 0 ? 'transfers' : 'discounts');
    }, [filters.branch_id]);

    const monthly = stats?.monthly_collections || [];
    const maxMonthly = Math.max(...monthly.map((m) => Number(m.amount || 0)), 1);
    const sixMonthTotal = useMemo(() => monthly.reduce((acc, m) => acc + Number(m.amount || 0), 0), [monthly]);
    const sixMonthAvg = monthly.length > 0 ? sixMonthTotal / monthly.length : 0;

    const methodRows = stats?.payment_method_breakdown || [];
    const methodTotal = useMemo(() => methodRows.reduce((acc, r) => acc + Number(r.total || 0), 0), [methodRows]);

    const pendingTotal = Number(stats?.pending_transfers_count || 0) + Number(stats?.pending_discounts_count || 0);
    const collectionRate = Number(stats?.collection_rate || 0);

    const handleFilter = (key, value) => {
        const next = { ...filters, [key]: value };
        if (key === 'branch_id') {
            next.academic_year_id = '';
        }
        router.get(route('finance.dashboard'), next, { preserveState: true });
    };

    const quickActions = [
        {
            title: 'إنزال الرسوم الدراسية',
            desc: 'معاينة، دفعات، واحتساب جزئي',
            href: route('finance.billing.index'),
            icon: Layers,
            allowed: can.manage_billing !== false && can.manage_billing,
            badge: operational.unbilled_students_count > 0 ? `${operational.unbilled_students_count} غير مفوتر` : null,
            badgeCls: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-200 dark:border-amber-800/60',
            accent: 'text-indigo-600 bg-indigo-50 border-indigo-200/70 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/50',
        },
        {
            title: 'التحصيل وسندات القبض',
            desc: 'تحصيل، ترحيل، وإقفال صندوق',
            href: route('finance.payments.index'),
            icon: Banknote,
            allowed: Boolean(can.manage_payments),
            badge: operational.draft_vouchers_count > 0 ? `${operational.draft_vouchers_count} مسودة` : null,
            badgeCls: 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-900/30 dark:text-sky-200 dark:border-sky-800/60',
            accent: 'text-emerald-600 bg-emerald-50 border-emerald-200/70 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/50',
        },
        {
            title: 'فواتير وحسابات الطلاب',
            desc: 'ملفات الطلاب، أقساط، وPDF',
            href: route('finance.invoices.index'),
            icon: FileText,
            allowed: Boolean(can.view_invoices),
            badge: null,
            accent: 'text-sky-600 bg-sky-50 border-sky-200/70 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800/50',
        },
        {
            title: 'مركز الاعتمادات المالية',
            desc: 'التحويلات البنكية والخصومات',
            href: route('finance.approvals.index'),
            icon: CheckSquare,
            allowed: Boolean(can.manage_approvals),
            badge: pendingTotal > 0 ? `${pendingTotal} معلق` : null,
            badgeCls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/30 dark:text-rose-200 dark:border-rose-800/60',
            accent: 'text-rose-600 bg-rose-50 border-rose-200/70 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/50',
        },
        {
            title: 'رفع وخفض الرسوم',
            desc: 'قرارات الزيادة والتخفيض',
            href: route('finance.fee-adjustments.index'),
            icon: TrendingUp,
            allowed: Boolean(can.manage_adjustments),
            badge: null,
            accent: 'text-purple-600 bg-purple-50 border-purple-200/70 dark:bg-purple-900/30 dark:text-purple-300 dark:border-purple-800/50',
        },
        {
            title: 'مراقب تواريخ السندات',
            desc: 'كشف الأثر الرجعي والتدقيق',
            href: route('finance.payments.date-monitor.index'),
            icon: CalendarClock,
            allowed: Boolean(can.manage_voucher_dates),
            badge: operational.backdated_vouchers_count > 0 ? `${operational.backdated_vouchers_count} أثر رجعي` : null,
            badgeCls: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-200 dark:border-amber-800/60',
            accent: 'text-amber-600 bg-amber-50 border-amber-200/70 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/50',
        },
        {
            title: 'الجهات المانحة والمنح',
            desc: 'كفالات الطلاب وكشوف الجهات',
            href: route('finance.sponsors.index'),
            icon: Handshake,
            allowed: Boolean(can.manage_sponsors || can.view_reports),
            badge: null,
            accent: 'text-teal-600 bg-teal-50 border-teal-200/70 dark:bg-teal-900/30 dark:text-teal-300 dark:border-teal-800/50',
        },
        {
            title: 'التقارير المالية',
            desc: 'الموازنات، التحصيل، وكشوف الحساب',
            href: route('finance.reports.index'),
            icon: BarChart3,
            allowed: Boolean(can.view_reports),
            badge: null,
            accent: 'text-slate-700 bg-slate-100 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        },
    ].filter((a) => a.allowed);

    const kpis = [
        {
            label: 'إجمالي الفواتير الصادرة',
            sub: 'صافي المستحقات للعام المحدد',
            value: money(stats?.total_billed, symbol),
            icon: FileText,
            iconCls: 'text-sky-600 bg-sky-50 border-sky-200/70 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800/50',
        },
        {
            label: 'إجمالي المحصّل',
            sub: 'سندات قبض مرحّلة ومعتمدة',
            value: money(stats?.total_collected, symbol),
            icon: CheckCircle2,
            iconCls: 'text-emerald-600 bg-emerald-50 border-emerald-200/70 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/50',
        },
        {
            label: 'المتبقي للتحصيل',
            sub: 'أرصدة مفتوحة قابلة للسداد',
            value: money(stats?.total_remaining, symbol),
            icon: Clock,
            iconCls: 'text-amber-600 bg-amber-50 border-amber-200/70 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/50',
        },
        {
            label: 'إجمالي المتأخرات',
            sub: 'أقساط تجاوزت تاريخ الاستحقاق',
            value: money(stats?.total_overdue, symbol),
            icon: AlertTriangle,
            iconCls: 'text-rose-600 bg-rose-50 border-rose-200/70 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/50',
        },
        {
            label: 'نسبة التحصيل العامة',
            sub: collectionRate >= 75 ? 'أداء تحصيل ممتاز' : collectionRate >= 45 ? 'أداء متوسط — يحتاج متابعة' : 'يتطلب حملة تحصيل عاجلة',
            value: `${collectionRate.toFixed(1)}%`,
            icon: TrendingUp,
            iconCls: 'text-indigo-600 bg-indigo-50 border-indigo-200/70 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800/50',
            progress: collectionRate,
        },
        {
            label: 'طلاب محجوبون مالياً',
            sub: 'بانتظار السداد أو الاستثناء',
            value: `${stats?.blocked_students_count ?? 0} طالب`,
            icon: ShieldAlert,
            iconCls: 'text-rose-600 bg-rose-50 border-rose-200/70 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/50',
        },
    ];

    const hasOperationalAlerts =
        (pendingTotal > 0 && can.manage_approvals)
        || (operational.unbilled_students_count > 0 && can.manage_billing)
        || (operational.open_cashbox_net > 0 && can.manage_payments)
        || (operational.unreviewed_vouchers_count > 0 && can.manage_payments);

    return (
        <AdminLayout activeMenu="لوحة المالية">
            <Head title="لوحة المالية - النظام المالي للطلاب" />

            <div className="space-y-4">
                {/* 1. Flat Enterprise Header */}
                <div className="erp-page-header">
                    <div className="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2 text-xs font-medium">
                                <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60">
                                    لوحة القيادة المالية
                                </span>
                                <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                    {setting?.currency_code || 'YER'} • {setting?.vat_enabled ? `ضريبة ${setting.vat_rate}%` : 'بدون ضريبة'}
                                </span>
                                {operational.accounting_lock_date && (
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60 font-mono tabular-nums">
                                        <Lock size={11} /> إقفال حتى {operational.accounting_lock_date}
                                    </span>
                                )}
                            </div>
                            <div className="flex items-start sm:items-center gap-3">
                                <div className="p-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-emerald-600 dark:text-emerald-400 border border-slate-200 dark:border-slate-700 shrink-0">
                                    <Wallet size={22} />
                                </div>
                                <div>
                                    <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                                        لوحة النظام المالي للطلاب
                                    </h1>
                                    <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                        نظرة تنفيذية شاملة على الفوترة، التحصيل اليومي والشهري، أداء الصفوف، الاعتمادات المعلقة، وإدارة الصندوق.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 shrink-0">
                            <div className="px-3.5 py-2 rounded-lg bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 text-right min-w-[180px]">
                                <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                    تحصيل اليوم ({operational.today_vouchers_count ?? 0} سند مرحّل)
                                </p>
                                <p className="text-base font-bold text-emerald-700 dark:text-emerald-400 tabular-nums mt-0.5">
                                    {money(operational.today_collected, symbol)}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {canSwitchBranches && branches.length > 1 && (
                                    <FinanceSelect
                                        value={filters.branch_id || ''}
                                        onChange={(e) => handleFilter('branch_id', e.target.value)}
                                        className="rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm px-3 py-2 font-medium focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                    >
                                        {branches.map((b) => (
                                            <option key={b.id} value={b.id}>{b.name}</option>
                                        ))}
                                    </FinanceSelect>
                                )}
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => handleFilter('academic_year_id', e.target.value)}
                                    className="rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm px-3 py-2 font-medium focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}{y.is_active ? ' (الحالية)' : ''}</option>
                                    ))}
                                </FinanceSelect>
                                {can.manage_settings && (
                                    <Link
                                        href={route('finance.settings.index')}
                                        className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors"
                                    >
                                        <Sliders size={15} /> الإعدادات
                                    </Link>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* 2. Quick Actions Launchpad */}
                {quickActions.length > 0 && (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        {quickActions.map((act) => (
                            <Link
                                key={act.href}
                                href={act.href}
                                className="group bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800 hover:border-emerald-300 dark:hover:border-emerald-700 transition-colors flex flex-col justify-between gap-2.5"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className={`p-2 rounded-md border ${act.accent}`}>
                                        <act.icon size={17} />
                                    </div>
                                    {act.badge && (
                                        <span className={`px-2 py-0.5 rounded border text-[10px] font-semibold whitespace-nowrap tabular-nums ${act.badgeCls}`}>
                                            {act.badge}
                                        </span>
                                    )}
                                </div>
                                <div>
                                    <p className="text-sm font-bold text-slate-900 dark:text-white group-hover:text-emerald-700 dark:group-hover:text-emerald-400 transition-colors flex items-center justify-between gap-1">
                                        <span className="truncate">{act.title}</span>
                                        <ArrowUpRight size={14} className="shrink-0 text-slate-400 group-hover:text-emerald-600 transition-colors" />
                                    </p>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">{act.desc}</p>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}

                {/* 3. Operational Alerts */}
                {hasOperationalAlerts && (
                    <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        {pendingTotal > 0 && can.manage_approvals && (
                            <Link href={route('finance.approvals.index')} className="flex items-center justify-between p-3.5 rounded-lg bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200 dark:border-amber-800/60 hover:border-amber-300 transition-colors">
                                <div className="flex items-center gap-2.5 min-w-0">
                                    <div className="p-2 rounded-md bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300"><CheckSquare size={16} /></div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold text-amber-900 dark:text-amber-200 truncate">اعتمادات بانتظار المراجعة</p>
                                        <p className="text-[11px] text-amber-700 dark:text-amber-300 tabular-nums">{stats?.pending_transfers_count || 0} تحويل • {stats?.pending_discounts_count || 0} خصم</p>
                                    </div>
                                </div>
                                <ArrowLeft size={15} className="text-amber-600 shrink-0" />
                            </Link>
                        )}
                        {operational.unbilled_students_count > 0 && can.manage_billing && (
                            <Link href={route('finance.billing.index', { tab: 'unbilled' })} className="flex items-center justify-between p-3.5 rounded-lg bg-indigo-50/70 dark:bg-indigo-950/25 border border-indigo-200 dark:border-indigo-800/60 hover:border-indigo-300 transition-colors">
                                <div className="flex items-center gap-2.5 min-w-0">
                                    <div className="p-2 rounded-md bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300"><Layers size={16} /></div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold text-indigo-900 dark:text-indigo-200 truncate">طلاب غير مفوترين</p>
                                        <p className="text-[11px] text-indigo-700 dark:text-indigo-300 tabular-nums">{operational.unbilled_students_count} طالب نشط بلا فاتورة</p>
                                    </div>
                                </div>
                                <ArrowLeft size={15} className="text-indigo-600 shrink-0" />
                            </Link>
                        )}
                        {operational.open_cashbox_net > 0 && can.manage_payments && (
                            <Link href={route('finance.payments.index')} className="flex items-center justify-between p-3.5 rounded-lg bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200 dark:border-emerald-800/60 hover:border-emerald-300 transition-colors">
                                <div className="flex items-center gap-2.5 min-w-0">
                                    <div className="p-2 rounded-md bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300"><Vault size={16} /></div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold text-emerald-900 dark:text-emerald-200 truncate">رصيد الصندوق المفتوح</p>
                                        <p className="text-[11px] text-emerald-700 dark:text-emerald-300 tabular-nums">{money(operational.open_cashbox_net, symbol)} ({operational.open_cashbox_count} سند)</p>
                                    </div>
                                </div>
                                <ArrowLeft size={15} className="text-emerald-600 shrink-0" />
                            </Link>
                        )}
                        {operational.unreviewed_vouchers_count > 0 && can.manage_payments && (
                            <Link href={route('finance.payments.index')} className="flex items-center justify-between p-3.5 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 hover:border-slate-300 transition-colors">
                                <div className="flex items-center gap-2.5 min-w-0">
                                    <div className="p-2 rounded-md bg-slate-200/70 dark:bg-slate-700 text-slate-700 dark:text-slate-200"><FileCheck size={16} /></div>
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold text-slate-900 dark:text-slate-100 truncate">سندات بانتظار المراجعة التدقيقية</p>
                                        <p className="text-[11px] text-slate-600 dark:text-slate-400 tabular-nums">{operational.unreviewed_vouchers_count} سند مرحّل غير مراجع</p>
                                    </div>
                                </div>
                                <ArrowLeft size={15} className="text-slate-500 shrink-0" />
                            </Link>
                        )}
                    </div>
                )}

                {/* 4. KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    {kpis.map((kpi, idx) => (
                        <div key={idx} className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="text-xs text-slate-500 dark:text-slate-400 font-medium">{kpi.label}</p>
                                    <p className="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums truncate">{kpi.value}</p>
                                    <p className="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">{kpi.sub}</p>
                                </div>
                                <div className={`p-2 rounded-md border shrink-0 ${kpi.iconCls}`}>
                                    <kpi.icon size={18} />
                                </div>
                            </div>
                            {kpi.progress !== undefined && (
                                <div className="mt-3 h-1.5 w-full rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                    <div
                                        className={`h-full rounded transition-all duration-500 ${kpi.progress >= 75 ? 'bg-emerald-600' : kpi.progress >= 45 ? 'bg-amber-600' : 'bg-rose-600'}`}
                                        style={{ width: `${Math.min(100, Math.max(0, kpi.progress))}%` }}
                                    />
                                </div>
                            )}
                        </div>
                    ))}
                </div>

                {/* 5. Analytics Row 1: Monthly Chart + Collection Donut & Payment Methods */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <div className="lg:col-span-2 bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200 dark:border-slate-800 flex flex-col">
                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                            <div>
                                <h2 className="text-sm font-bold text-slate-900 dark:text-white">التحصيل الشهري (آخر 6 أشهر)</h2>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">مقارنة التدفقات النقدية المرحّلة شهرياً</p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <span className="px-2.5 py-1 rounded bg-emerald-50 border border-emerald-200/70 dark:bg-emerald-900/30 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-300 text-xs font-semibold tabular-nums">
                                    الإجمالي: {money(sixMonthTotal, symbol)}
                                </span>
                                <span className="px-2.5 py-1 rounded bg-slate-100 border border-slate-200 dark:bg-slate-800 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold tabular-nums">
                                    المتوسط: {shortMoney(sixMonthAvg)} {symbol}
                                </span>
                            </div>
                        </div>

                        <div className="relative flex-1 min-h-[210px] pt-6">
                            <div className="absolute inset-x-0 top-6 bottom-8 flex flex-col justify-between pointer-events-none">
                                {[0, 1, 2, 3].map((line) => (
                                    <div key={line} className="border-t border-dashed border-slate-200/70 dark:border-slate-800 w-full" />
                                ))}
                            </div>
                            <div className="relative flex items-end justify-between gap-3 h-52">
                                {monthly.map((m) => {
                                    const val = Number(m.amount || 0);
                                    const heightPct = val > 0 ? Math.max(6, Math.round((val / maxMonthly) * 100)) : 2;
                                    return (
                                        <div key={m.month} className="group flex-1 flex flex-col items-center gap-2 h-full justify-end">
                                            <span className="text-[11px] font-semibold text-slate-600 dark:text-slate-300 tabular-nums">
                                                {shortMoney(val)}
                                            </span>
                                            <div className="w-full max-w-[48px] flex-1 flex items-end justify-center">
                                                <div
                                                    title={`${m.month}: ${money(val, symbol)}`}
                                                    className={`w-full rounded-t transition-colors ${val > 0 ? 'bg-emerald-600 group-hover:bg-emerald-500' : 'bg-slate-200 dark:bg-slate-800'}`}
                                                    style={{ height: `${heightPct}%` }}
                                                />
                                            </div>
                                            <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400 whitespace-nowrap">{m.month}</span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200 dark:border-slate-800 space-y-4">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <CreditCard size={16} className="text-emerald-600" /> كفاءة التحصيل وطرق الدفع
                        </h2>

                        <DonutGauge percent={collectionRate} label="نسبة التحصيل" />

                        <div className="space-y-2.5 pt-3 border-t border-slate-200 dark:border-slate-800">
                            {methodRows.length === 0 ? (
                                <p className="text-xs text-slate-400 text-center py-4">لا توجد مدفوعات مسجلة بعد</p>
                            ) : (
                                methodRows.map((row) => {
                                    const meta = methodMeta(row.method);
                                    const total = Number(row.total || 0);
                                    const pct = methodTotal > 0 ? Math.round((total / methodTotal) * 100) : 0;
                                    return (
                                        <div key={row.method} className="space-y-1">
                                            <div className="flex items-center justify-between text-xs">
                                                <div className="flex items-center gap-2">
                                                    <span className={`px-1.5 py-0.5 rounded border font-semibold text-[10px] ${meta.cls}`}>{meta.label}</span>
                                                    <span className="text-slate-400 text-[11px] tabular-nums">{row.count} سند</span>
                                                </div>
                                                <span className="font-bold text-slate-800 dark:text-slate-100 tabular-nums">
                                                    {money(total, symbol)} <span className="text-slate-400 font-medium">({pct}%)</span>
                                                </span>
                                            </div>
                                            <div className="h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                <div className={`h-full rounded ${meta.bar}`} style={{ width: `${pct}%` }} />
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>
                </div>

                {/* 6. Analytics Row 2: Grade Collection Performance + Pending Approvals Inbox */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200 dark:border-slate-800 space-y-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                    <GraduationCap size={17} className="text-indigo-600" /> أداء التحصيل حسب الصف الدراسي
                                </h2>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">أعلى 6 صفوف حسب إجمالي الفوترة للعام المحدد</p>
                            </div>
                            {can.view_reports && (
                                <Link href={route('finance.reports.index')} className="text-xs font-semibold text-indigo-600 hover:underline">
                                    التقرير الكامل
                                </Link>
                            )}
                        </div>

                        {gradeBreakdown.length === 0 ? (
                            <div className="py-10 text-center text-sm text-slate-400">لا توجد فواتير مرتبطة بصفوف لهذا العام الدراسي بعد</div>
                        ) : (
                            <div className="space-y-3.5">
                                {gradeBreakdown.map((g, idx) => {
                                    const barCls = g.rate >= 75 ? 'bg-emerald-600' : g.rate >= 45 ? 'bg-amber-600' : 'bg-rose-600';
                                    return (
                                        <div key={idx} className="space-y-1">
                                            <div className="flex items-center justify-between gap-2 text-xs">
                                                <span className="font-bold text-slate-800 dark:text-slate-100">{g.grade_name}</span>
                                                <div className="flex items-center gap-2.5 tabular-nums">
                                                    <span className="text-emerald-600 font-semibold">{shortMoney(g.collected)}</span>
                                                    <span className="text-slate-400">/ {shortMoney(g.billed)} {symbol}</span>
                                                    <span className={`px-1.5 py-0.5 rounded border text-[10px] font-bold ${g.rate >= 75 ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/50' : g.rate >= 45 ? 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/50' : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/50'}`}>
                                                        {g.rate}%
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                <div className={`h-full rounded transition-all duration-500 ${barCls}`} style={{ width: `${Math.min(100, g.rate)}%` }} />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200 dark:border-slate-800 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <CheckSquare size={17} className="text-amber-600" /> صندوق الاعتمادات المعلقة
                            </h2>
                            <div className="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-1 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-semibold">
                                <button
                                    type="button"
                                    onClick={() => setInboxTab('transfers')}
                                    className={`px-2.5 py-1 rounded transition-colors ${inboxTab === 'transfers' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white border border-slate-200/80 dark:border-slate-700' : 'text-slate-500 border border-transparent'}`}
                                >
                                    تحويلات ({stats?.pending_transfers_count || 0})
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setInboxTab('discounts')}
                                    className={`px-2.5 py-1 rounded transition-colors ${inboxTab === 'discounts' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white border border-slate-200/80 dark:border-slate-700' : 'text-slate-500 border border-transparent'}`}
                                >
                                    خصومات ({stats?.pending_discounts_count || 0})
                                </button>
                            </div>
                        </div>

                        {inboxTab === 'transfers' ? (
                            <div className="space-y-2">
                                {pendingTransfers.length === 0 ? (
                                    <div className="py-10 text-center text-sm text-emerald-700 dark:text-emerald-400 font-medium">لا توجد تحويلات بنكية معلقة حالياً</div>
                                ) : pendingTransfers.map((tr) => (
                                    <div key={tr.id} className="flex items-center justify-between gap-3 p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-800">
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">{tr.student?.user?.name || '—'}</p>
                                            <p className="text-[11px] text-slate-500 truncate">ولي الأمر: {tr.parent_user?.name || '—'}</p>
                                        </div>
                                        <span className="text-sm font-bold text-amber-700 dark:text-amber-400 tabular-nums shrink-0">{money(tr.amount, symbol)}</span>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {pendingDiscounts.length === 0 ? (
                                    <div className="py-10 text-center text-sm text-emerald-700 dark:text-emerald-400 font-medium">لا توجد طلبات خصم معلقة حالياً</div>
                                ) : pendingDiscounts.map((dc) => (
                                    <div key={dc.id} className="flex items-center justify-between gap-3 p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-800">
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">{dc.student?.user?.name || '—'}</p>
                                            <p className="text-[11px] text-slate-500 truncate">{dc.title} • {dc.invoice?.invoice_number || ''}</p>
                                        </div>
                                        <span className="text-sm font-bold text-indigo-700 dark:text-indigo-400 tabular-nums shrink-0">{money(dc.calculated_amount, symbol)}</span>
                                    </div>
                                ))}
                            </div>
                        )}

                        {can.manage_approvals && (
                            <div className="pt-2.5 border-t border-slate-200 dark:border-slate-800 flex justify-end">
                                <Link href={route('finance.approvals.index')} className="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">
                                    فتح مركز المراجعة والاعتماد <ArrowLeft size={13} />
                                </Link>
                            </div>
                        )}
                    </div>
                </div>

                {/* 7. Latest Vouchers Table */}
                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                    <div className="p-4 flex items-center justify-between border-b border-slate-200 dark:border-slate-800">
                        <div>
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <Receipt size={17} className="text-emerald-600" /> أحدث سندات القبض والاسترداد المرحّلة
                            </h2>
                            <p className="text-[11px] text-slate-500 dark:text-slate-400">آخر 10 عمليات تحصيل واسترداد مع روابط الطباعة والملف المالي</p>
                        </div>
                        {can.manage_payments && (
                            <Link href={route('finance.payments.index')} className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">
                                عرض السجل الكامل <ArrowLeft size={13} />
                            </Link>
                        )}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold">
                                <tr>
                                    <th className="px-4 py-3">رقم السند</th>
                                    <th className="px-4 py-3">النوع</th>
                                    <th className="px-4 py-3">الطالب</th>
                                    <th className="px-4 py-3">التاريخ</th>
                                    <th className="px-4 py-3">طريقة الدفع</th>
                                    <th className="px-4 py-3">المبلغ</th>
                                    <th className="px-4 py-3">المحصّل</th>
                                    <th className="px-4 py-3">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {latestPayments.length === 0 ? (
                                    <tr><td colSpan={8} className="text-center py-10 text-slate-400">لا توجد سندات مسجلة بعد</td></tr>
                                ) : (
                                    latestPayments.map((p) => {
                                        const dir = directionMeta(p.direction);
                                        const isRefund = p.direction === 'refund';
                                        const meta = methodMeta(p.payment_method);
                                        return (
                                            <tr key={p.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                <td className="px-4 py-3 font-bold font-mono text-slate-900 dark:text-white tabular-nums text-[13px]">{p.receipt_number}</td>
                                                <td className="px-4 py-3">
                                                    <span className={`px-2 py-0.5 rounded border text-[11px] font-semibold ${dir.cls}`}>
                                                        {dir.label}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 font-medium">{p.student?.user?.name || '—'}</td>
                                                <td className="px-4 py-3 text-slate-500 font-mono tabular-nums text-xs">{String(p.payment_date || '').slice(0, 10)}</td>
                                                <td className="px-4 py-3"><span className={`px-2 py-0.5 rounded border text-[11px] font-semibold ${meta.cls}`}>{meta.label}</span></td>
                                                <td className={`px-4 py-3 font-bold tabular-nums ${isRefund ? 'text-rose-600' : p.direction === 'credit_note' ? 'text-indigo-600' : 'text-emerald-600'}`}>
                                                    {dir.sign}{money(p.amount, symbol)}
                                                </td>
                                                <td className="px-4 py-3 text-slate-500 text-xs">{p.received_by?.name || '—'}</td>
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-3 text-xs font-semibold">
                                                        {p.student_id && can.view_invoices && (
                                                            <Link href={route('finance.students.show', p.student_id)} className="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 hover:underline">
                                                                <Eye size={13} /> الملف
                                                            </Link>
                                                        )}
                                                        <a href={route('finance.payments.pdf', p.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400 hover:underline">
                                                            <Printer size={13} /> PDF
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
                </div>
            </div>
        </AdminLayout>
    );
}
