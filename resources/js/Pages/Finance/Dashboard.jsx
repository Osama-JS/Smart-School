import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    Wallet, TrendingUp, Clock, AlertTriangle, CheckCircle2,
    ShieldAlert, ArrowLeft, Receipt, FileText, Sliders,
    Layers, CalendarClock, Vault, Printer, Eye, CheckSquare,
    Sparkles, Lock, Banknote, CreditCard, ArrowUpRight, GraduationCap,
} from 'lucide-react';

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const shortMoney = (v) => {
    const n = Number(v || 0);
    if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1)}M`;
    if (n >= 1_000) return `${(n / 1_000).toFixed(1)}K`;
    return n.toLocaleString('en-US');
};

const methodMeta = (m) => ({
    cash: { label: 'نقدي', cls: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', bar: 'bg-emerald-500' },
    bank_transfer: { label: 'تحويل بنكي', cls: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300', bar: 'bg-sky-500' },
    pos_card: { label: 'بطاقة / POS', cls: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300', bar: 'bg-indigo-500' },
    cheque: { label: 'شيك', cls: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', bar: 'bg-amber-500' },
    online: { label: 'إلكتروني', cls: 'bg-purple-50 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300', bar: 'bg-purple-500' },
}[m] || { label: m, cls: 'bg-slate-100 text-slate-600', bar: 'bg-slate-400' });

function DonutGauge({ percent = 0, label = 'نسبة التحصيل' }) {
    const clamped = Math.max(0, Math.min(100, Number(percent || 0)));
    const r = 52;
    const c = 2 * Math.PI * r;
    const offset = c - (clamped / 100) * c;
    const strokeColor = clamped >= 75 ? '#10b981' : clamped >= 45 ? '#f59e0b' : '#f43f5e';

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
                    className="transition-all duration-700"
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center">
                <span className="text-2xl font-black text-slate-900 dark:text-white tabular-nums">{clamped.toFixed(1)}%</span>
                <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">{label}</span>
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
    filters = {},
}) {
    const symbol = setting?.currency_symbol || 'ريال';
    const [inboxTab, setInboxTab] = useState(pendingTransfers.length > 0 ? 'transfers' : 'discounts');

    const monthly = stats?.monthly_collections || [];
    const maxMonthly = Math.max(...monthly.map((m) => Number(m.amount || 0)), 1);
    const sixMonthTotal = useMemo(() => monthly.reduce((acc, m) => acc + Number(m.amount || 0), 0), [monthly]);
    const sixMonthAvg = monthly.length > 0 ? sixMonthTotal / monthly.length : 0;

    const methodRows = stats?.payment_method_breakdown || [];
    const methodTotal = useMemo(() => methodRows.reduce((acc, r) => acc + Number(r.total || 0), 0), [methodRows]);

    const pendingTotal = Number(stats?.pending_transfers_count || 0) + Number(stats?.pending_discounts_count || 0);
    const collectionRate = Number(stats?.collection_rate || 0);

    const handleFilter = (key, value) => {
        router.get(route('finance.dashboard'), { ...filters, [key]: value }, { preserveState: true });
    };

    const quickActions = [
        {
            title: 'إنزال الرسوم الدراسية',
            desc: 'معاينة، دفعات، واحتساب جزئي',
            href: route('finance.billing.index'),
            icon: Layers,
            badge: operational.unbilled_students_count > 0 ? `${operational.unbilled_students_count} غير مفوتر` : null,
            badgeCls: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
            accent: 'text-indigo-600 bg-indigo-50 dark:bg-indigo-900/30 group-hover:bg-indigo-600 group-hover:text-white',
        },
        {
            title: 'التحصيل وسندات القبض',
            desc: 'تحصيل، ترحيل، وإقفال صندوق',
            href: route('finance.payments.index'),
            icon: Banknote,
            badge: operational.draft_vouchers_count > 0 ? `${operational.draft_vouchers_count} مسودة` : null,
            badgeCls: 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
            accent: 'text-emerald-600 bg-emerald-50 dark:bg-emerald-900/30 group-hover:bg-emerald-600 group-hover:text-white',
        },
        {
            title: 'فواتير وحسابات الطلاب',
            desc: 'ملفات الطلاب، أقساط، وPDF',
            href: route('finance.invoices.index'),
            icon: FileText,
            badge: null,
            accent: 'text-sky-600 bg-sky-50 dark:bg-sky-900/30 group-hover:bg-sky-600 group-hover:text-white',
        },
        {
            title: 'مركز الاعتمادات المالية',
            desc: 'التحويلات البنكية والخصومات',
            href: route('finance.approvals.index'),
            icon: CheckSquare,
            badge: pendingTotal > 0 ? `${pendingTotal} معلق` : null,
            badgeCls: 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-200',
            accent: 'text-rose-600 bg-rose-50 dark:bg-rose-900/30 group-hover:bg-rose-600 group-hover:text-white',
        },
        {
            title: 'رفع وخفض الرسوم',
            desc: 'قرارات الزيادة والتخفيض',
            href: route('finance.fee-adjustments.index'),
            icon: TrendingUp,
            badge: null,
            accent: 'text-purple-600 bg-purple-50 dark:bg-purple-900/30 group-hover:bg-purple-600 group-hover:text-white',
        },
        {
            title: 'مراقب تواريخ السندات',
            desc: 'كشف الأثر الرجعي والتدقيق',
            href: route('finance.payments.date-monitor.index'),
            icon: CalendarClock,
            badge: operational.backdated_vouchers_count > 0 ? `${operational.backdated_vouchers_count} أثر رجعي` : null,
            badgeCls: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
            accent: 'text-amber-600 bg-amber-50 dark:bg-amber-900/30 group-hover:bg-amber-600 group-hover:text-white',
        },
    ];

    const kpis = [
        {
            label: 'إجمالي الفواتير الصادرة',
            sub: 'صافي المستحقات للعام المحدد',
            value: money(stats?.total_billed, symbol),
            icon: FileText,
            border: 'border-t-sky-500',
            iconCls: 'text-sky-600 bg-sky-50 dark:bg-sky-900/30',
        },
        {
            label: 'إجمالي المحصّل',
            sub: 'سندات قبض مرحّلة ومعتمدة',
            value: money(stats?.total_collected, symbol),
            icon: CheckCircle2,
            border: 'border-t-emerald-500',
            iconCls: 'text-emerald-600 bg-emerald-50 dark:bg-emerald-900/30',
        },
        {
            label: 'المتبقي للتحصيل',
            sub: 'أرصدة مفتوحة قابلة للسداد',
            value: money(stats?.total_remaining, symbol),
            icon: Clock,
            border: 'border-t-amber-500',
            iconCls: 'text-amber-600 bg-amber-50 dark:bg-amber-900/30',
        },
        {
            label: 'إجمالي المتأخرات',
            sub: 'أقساط تجاوزت تاريخ الاستحقاق',
            value: money(stats?.total_overdue, symbol),
            icon: AlertTriangle,
            border: 'border-t-rose-500',
            iconCls: 'text-rose-600 bg-rose-50 dark:bg-rose-900/30',
        },
        {
            label: 'نسبة التحصيل العامة',
            sub: collectionRate >= 75 ? 'أداء تحصيل ممتاز' : collectionRate >= 45 ? 'أداء متوسط — يحتاج متابعة' : 'يتطلب حملة تحصيل عاجلة',
            value: `${collectionRate.toFixed(1)}%`,
            icon: TrendingUp,
            border: 'border-t-indigo-500',
            iconCls: 'text-indigo-600 bg-indigo-50 dark:bg-indigo-900/30',
            progress: collectionRate,
        },
        {
            label: 'طلاب محجوبون مالياً',
            sub: 'بانتظار السداد أو الاستثناء',
            value: `${stats?.blocked_students_count ?? 0} طالب`,
            icon: ShieldAlert,
            border: 'border-t-red-500',
            iconCls: 'text-red-600 bg-red-50 dark:bg-red-900/30',
        },
    ];

    return (
        <AdminLayout activeMenu="لوحة المالية">
            <Head title="لوحة المالية - النظام المالي للطلاب" />

            <div className="space-y-6">
                {/* 1. Executive Gradient Hero Header */}
                <div className="relative overflow-hidden rounded-3xl bg-gradient-to-l from-slate-900 via-emerald-950 to-slate-900 p-6 text-white shadow-lg border border-emerald-900/40">
                    <div className="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-emerald-500/15 blur-3xl" />
                    <div className="pointer-events-none absolute -bottom-24 right-12 h-56 w-56 rounded-full bg-sky-500/10 blur-3xl" />

                    <div className="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-200 text-xs font-bold">
                                    <Sparkles size={13} /> لوحة القيادة المالية
                                </span>
                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/10 text-slate-200 text-xs font-semibold">
                                    {setting?.currency_code || 'YER'} • {setting?.vat_enabled ? `ضريبة ${setting.vat_rate}%` : 'بدون ضريبة'}
                                </span>
                                {operational.accounting_lock_date && (
                                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-semibold">
                                        <Lock size={12} /> إقفال حتى {operational.accounting_lock_date}
                                    </span>
                                )}
                            </div>
                            <h1 className="text-2xl font-black tracking-tight flex items-center gap-3">
                                <span className="p-2.5 rounded-2xl bg-emerald-500/20 text-emerald-300 border border-emerald-400/20">
                                    <Wallet size={24} />
                                </span>
                                لوحة النظام المالي للطلاب
                            </h1>
                            <p className="text-xs text-slate-300 max-w-2xl">
                                نظرة تنفيذية شاملة على الفوترة، التحصيل اليومي والشهري، أداء الصفوف، الاعتمادات المعلقة، وإدارة الصندوق.
                            </p>
                        </div>

                        <div className="flex flex-col sm:flex-row lg:flex-col xl:flex-row items-stretch sm:items-center gap-3">
                            <div className="px-4 py-3 rounded-2xl bg-white/10 backdrop-blur-sm border border-white/15 text-right min-w-[190px]">
                                <p className="text-[11px] font-semibold text-emerald-200">تحصيل اليوم (سندات مرحّلة)</p>
                                <p className="text-xl font-black text-white tabular-nums mt-0.5">{money(operational.today_collected, symbol)}</p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {canSwitchBranches && branches.length > 1 && (
                                    <select
                                        value={filters.branch_id || ''}
                                        onChange={(e) => handleFilter('branch_id', e.target.value)}
                                        className="rounded-xl border border-white/20 bg-white/10 backdrop-blur-sm text-sm px-3 py-2.5 text-white focus:outline-none focus:ring-2 focus:ring-emerald-400"
                                    >
                                        {branches.map((b) => (
                                            <option key={b.id} value={b.id} className="text-slate-900">{b.name}</option>
                                        ))}
                                    </select>
                                )}
                                <select
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => handleFilter('academic_year_id', e.target.value)}
                                    className="rounded-xl border border-white/20 bg-white/10 backdrop-blur-sm text-sm px-3 py-2.5 text-white focus:outline-none focus:ring-2 focus:ring-emerald-400"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id} className="text-slate-900">{y.name}{y.is_active ? ' (الحالية)' : ''}</option>
                                    ))}
                                </select>
                                <Link
                                    href={route('finance.settings.index')}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-emerald-500 text-slate-950 text-sm font-extrabold hover:bg-emerald-400 transition shadow-sm"
                                >
                                    <Sliders size={16} /> الإعدادات
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                {/* 2. Quick Actions Launchpad */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
                    {quickActions.map((act) => (
                        <Link
                            key={act.href}
                            href={act.href}
                            className="group bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md hover:border-emerald-200 dark:hover:border-emerald-800 transition flex flex-col justify-between gap-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className={`p-2.5 rounded-xl transition-colors ${act.accent}`}>
                                    <act.icon size={18} />
                                </div>
                                {act.badge && (
                                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-extrabold whitespace-nowrap ${act.badgeCls}`}>
                                        {act.badge}
                                    </span>
                                )}
                            </div>
                            <div>
                                <p className="text-sm font-extrabold text-slate-900 dark:text-white group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors flex items-center justify-between gap-1">
                                    <span className="truncate">{act.title}</span>
                                    <ArrowUpRight size={14} className="shrink-0 opacity-40 group-hover:opacity-100 transition-opacity" />
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">{act.desc}</p>
                            </div>
                        </Link>
                    ))}
                </div>

                {/* 3. Contextual Operational Alerts */}
                {(pendingTotal > 0 || operational.unbilled_students_count > 0 || operational.open_cashbox_net > 0) && (
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                        {pendingTotal > 0 && (
                            <Link href={route('finance.approvals.index')} className="flex items-center justify-between p-4 rounded-2xl bg-amber-50/90 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 hover:shadow-sm transition">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="p-2 rounded-xl bg-amber-500/15 text-amber-600"><CheckSquare size={18} /></div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-extrabold text-amber-900 dark:text-amber-200 truncate">اعتمادات بانتظار المراجعة</p>
                                        <p className="text-[11px] text-amber-700 dark:text-amber-300">{stats?.pending_transfers_count || 0} تحويل • {stats?.pending_discounts_count || 0} خصم</p>
                                    </div>
                                </div>
                                <ArrowLeft size={16} className="text-amber-600 shrink-0" />
                            </Link>
                        )}
                        {operational.unbilled_students_count > 0 && (
                            <Link href={route('finance.billing.index', { tab: 'unbilled' })} className="flex items-center justify-between p-4 rounded-2xl bg-indigo-50/90 dark:bg-indigo-900/20 border border-indigo-200 dark:border-indigo-800 hover:shadow-sm transition">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="p-2 rounded-xl bg-indigo-500/15 text-indigo-600"><Layers size={18} /></div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-extrabold text-indigo-900 dark:text-indigo-200 truncate">طلاب غير مفوترين</p>
                                        <p className="text-[11px] text-indigo-700 dark:text-indigo-300">{operational.unbilled_students_count} طالب نشط بلا فاتورة للعام الحالي</p>
                                    </div>
                                </div>
                                <ArrowLeft size={16} className="text-indigo-600 shrink-0" />
                            </Link>
                        )}
                        {operational.open_cashbox_net > 0 && (
                            <Link href={route('finance.payments.index')} className="flex items-center justify-between p-4 rounded-2xl bg-emerald-50/90 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 hover:shadow-sm transition">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="p-2 rounded-xl bg-emerald-500/15 text-emerald-600"><Vault size={18} /></div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-extrabold text-emerald-900 dark:text-emerald-200 truncate">رصيد الصندوق المفتوح</p>
                                        <p className="text-[11px] text-emerald-700 dark:text-emerald-300 tabular-nums">{money(operational.open_cashbox_net, symbol)} ({operational.open_cashbox_count} سند)</p>
                                    </div>
                                </div>
                                <ArrowLeft size={16} className="text-emerald-600 shrink-0" />
                            </Link>
                        )}
                    </div>
                )}

                {/* 4. Refined 6 KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    {kpis.map((kpi, idx) => (
                        <div key={idx} className={`bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 ${kpi.border} shadow-sm hover:shadow-md transition`}>
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="text-xs text-slate-500 dark:text-slate-400 font-bold">{kpi.label}</p>
                                    <p className="text-xl font-black text-slate-900 dark:text-white mt-1.5 tabular-nums truncate">{kpi.value}</p>
                                    <p className="text-[11px] text-slate-400 dark:text-slate-500 mt-1">{kpi.sub}</p>
                                </div>
                                <div className={`p-3 rounded-2xl shrink-0 ${kpi.iconCls}`}>
                                    <kpi.icon size={22} />
                                </div>
                            </div>
                            {kpi.progress !== undefined && (
                                <div className="mt-3 h-2 w-full rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                    <div
                                        className={`h-full rounded-full transition-all duration-700 ${kpi.progress >= 75 ? 'bg-emerald-500' : kpi.progress >= 45 ? 'bg-amber-500' : 'bg-rose-500'}`}
                                        style={{ width: `${Math.min(100, Math.max(0, kpi.progress))}%` }}
                                    />
                                </div>
                            )}
                        </div>
                    ))}
                </div>

                {/* 5. Analytics Row 1: Monthly Chart + Collection Donut & Payment Methods */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2 bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm flex flex-col">
                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
                            <div>
                                <h2 className="text-sm font-extrabold text-slate-900 dark:text-white">التحصيل الشهري (آخر 6 أشهر)</h2>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">مقارنة التدفقات النقدية المرحّلة شهرياً</p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <span className="px-3 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold tabular-nums">
                                    الإجمالي: {money(sixMonthTotal, symbol)}
                                </span>
                                <span className="px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold tabular-nums">
                                    المتوسط: {shortMoney(sixMonthAvg)} {symbol}
                                </span>
                            </div>
                        </div>

                        <div className="relative flex-1 min-h-[210px] pt-6">
                            <div className="absolute inset-x-0 top-6 bottom-8 flex flex-col justify-between pointer-events-none">
                                {[0, 1, 2, 3].map((line) => (
                                    <div key={line} className="border-t border-dashed border-slate-100 dark:border-slate-800 w-full" />
                                ))}
                            </div>
                            <div className="relative flex items-end justify-between gap-3 h-52">
                                {monthly.map((m) => {
                                    const val = Number(m.amount || 0);
                                    const heightPct = val > 0 ? Math.max(6, Math.round((val / maxMonthly) * 100)) : 2;
                                    return (
                                        <div key={m.month} className="group flex-1 flex flex-col items-center gap-2 h-full justify-end">
                                            <span className="text-[11px] font-bold text-slate-600 dark:text-slate-300 tabular-nums opacity-80 group-hover:opacity-100 group-hover:text-emerald-600 transition">
                                                {shortMoney(val)}
                                            </span>
                                            <div className="w-full max-w-[52px] flex-1 flex items-end justify-center">
                                                <div
                                                    title={`${m.month}: ${money(val, symbol)}`}
                                                    className={`w-full rounded-t-2xl transition-all duration-500 ${val > 0 ? 'bg-gradient-to-t from-emerald-600 via-emerald-500 to-teal-300 group-hover:from-emerald-500 group-hover:to-teal-200 shadow-sm' : 'bg-slate-200 dark:bg-slate-800'}`}
                                                    style={{ height: `${heightPct}%` }}
                                                />
                                            </div>
                                            <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 whitespace-nowrap">{m.month}</span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm space-y-5">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                <CreditCard size={17} className="text-emerald-600" /> كفاءة التحصيل وطرق الدفع
                            </h2>
                        </div>

                        <DonutGauge percent={collectionRate} label="نسبة التحصيل" />

                        <div className="space-y-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                            {methodRows.length === 0 ? (
                                <p className="text-xs text-slate-400 text-center py-4">لا توجد مدفوعات مسجلة بعد</p>
                            ) : (
                                methodRows.map((row) => {
                                    const meta = methodMeta(row.method);
                                    const total = Number(row.total || 0);
                                    const pct = methodTotal > 0 ? Math.round((total / methodTotal) * 100) : 0;
                                    return (
                                        <div key={row.method} className="space-y-1.5">
                                            <div className="flex items-center justify-between text-xs">
                                                <div className="flex items-center gap-2">
                                                    <span className={`px-2 py-0.5 rounded-full font-bold text-[10px] ${meta.cls}`}>{meta.label}</span>
                                                    <span className="text-slate-400 text-[11px]">{row.count} سند</span>
                                                </div>
                                                <span className="font-extrabold text-slate-800 dark:text-slate-100 tabular-nums">{money(total, symbol)} <span className="text-slate-400 font-semibold">({pct}%)</span></span>
                                            </div>
                                            <div className="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                <div className={`h-full rounded-full ${meta.bar}`} style={{ width: `${pct}%` }} />
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>
                </div>

                {/* 6. Analytics Row 2: Grade Collection Performance + Pending Approvals Inbox */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div className="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm space-y-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <h2 className="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                    <GraduationCap size={18} className="text-indigo-600" /> أداء التحصيل حسب الصف الدراسي
                                </h2>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">أعلى 6 صفوف حسب إجمالي الفوترة للعام المحدد</p>
                            </div>
                            <Link href={route('finance.reports.index')} className="text-xs font-bold text-indigo-600 hover:underline">التقرير الكامل</Link>
                        </div>

                        {gradeBreakdown.length === 0 ? (
                            <div className="py-10 text-center text-sm text-slate-400">لا توجد فواتير مرتبطة بصفوف لهذا العام الدراسي بعد</div>
                        ) : (
                            <div className="space-y-4">
                                {gradeBreakdown.map((g, idx) => {
                                    const barCls = g.rate >= 75 ? 'bg-emerald-500' : g.rate >= 45 ? 'bg-amber-500' : 'bg-rose-500';
                                    return (
                                        <div key={idx} className="space-y-1.5">
                                            <div className="flex items-center justify-between gap-2 text-xs">
                                                <span className="font-extrabold text-slate-800 dark:text-slate-100">{g.grade_name}</span>
                                                <div className="flex items-center gap-3 tabular-nums">
                                                    <span className="text-emerald-600 font-bold">{shortMoney(g.collected)}</span>
                                                    <span className="text-slate-400">/ {shortMoney(g.billed)} {symbol}</span>
                                                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-black ${g.rate >= 75 ? 'bg-emerald-100 text-emerald-700' : g.rate >= 45 ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700'}`}>
                                                        {g.rate}%
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                <div className={`h-full rounded-full transition-all duration-700 ${barCls}`} style={{ width: `${Math.min(100, g.rate)}%` }} />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                <CheckSquare size={18} className="text-amber-600" /> صندوق الاعتمادات المعلقة
                            </h2>
                            <div className="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl text-xs font-bold">
                                <button
                                    type="button"
                                    onClick={() => setInboxTab('transfers')}
                                    className={`px-3 py-1 rounded-lg transition ${inboxTab === 'transfers' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500'}`}
                                >
                                    تحويلات ({stats?.pending_transfers_count || 0})
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setInboxTab('discounts')}
                                    className={`px-3 py-1 rounded-lg transition ${inboxTab === 'discounts' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500'}`}
                                >
                                    خصومات ({stats?.pending_discounts_count || 0})
                                </button>
                            </div>
                        </div>

                        {inboxTab === 'transfers' ? (
                            <div className="space-y-2.5">
                                {pendingTransfers.length === 0 ? (
                                    <div className="py-10 text-center text-sm text-emerald-600 font-semibold">لا توجد تحويلات بنكية معلقة حالياً</div>
                                ) : pendingTransfers.map((tr) => (
                                    <div key={tr.id} className="flex items-center justify-between gap-3 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800">
                                        <div className="min-w-0">
                                            <p className="text-sm font-bold text-slate-800 dark:text-slate-100 truncate">{tr.student?.user?.name || '—'}</p>
                                            <p className="text-[11px] text-slate-500 truncate">ولي الأمر: {tr.parent_user?.name || '—'}</p>
                                        </div>
                                        <span className="text-sm font-black text-amber-600 tabular-nums shrink-0">{money(tr.amount, symbol)}</span>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="space-y-2.5">
                                {pendingDiscounts.length === 0 ? (
                                    <div className="py-10 text-center text-sm text-emerald-600 font-semibold">لا توجد طلبات خصم معلقة حالياً</div>
                                ) : pendingDiscounts.map((dc) => (
                                    <div key={dc.id} className="flex items-center justify-between gap-3 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800">
                                        <div className="min-w-0">
                                            <p className="text-sm font-bold text-slate-800 dark:text-slate-100 truncate">{dc.student?.user?.name || '—'}</p>
                                            <p className="text-[11px] text-slate-500 truncate">{dc.title} • {dc.invoice?.invoice_number || ''}</p>
                                        </div>
                                        <span className="text-sm font-black text-indigo-600 tabular-nums shrink-0">{money(dc.calculated_amount, symbol)}</span>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="pt-2 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                            <Link href={route('finance.approvals.index')} className="inline-flex items-center gap-1.5 text-xs font-extrabold text-emerald-600 hover:underline">
                                فتح مركز المراجعة والاعتماد <ArrowLeft size={14} />
                            </Link>
                        </div>
                    </div>
                </div>

                {/* 7. Enhanced Latest Vouchers Table */}
                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="p-5 flex items-center justify-between border-b border-slate-100 dark:border-slate-800">
                        <div>
                            <h2 className="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                <Receipt size={18} className="text-emerald-600" /> أحدث سندات القبض والاسترداد المرحّلة
                            </h2>
                            <p className="text-[11px] text-slate-500 dark:text-slate-400">آخر 10 عمليات تحصيل واسترداد مع روابط الطباعة والملف المالي</p>
                        </div>
                        <Link href={route('finance.payments.index')} className="inline-flex items-center gap-1 text-xs font-extrabold text-emerald-600 hover:underline">
                            عرض السجل الكامل <ArrowLeft size={14} />
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs">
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
                                        const isRefund = p.direction === 'refund';
                                        const meta = methodMeta(p.payment_method);
                                        return (
                                            <tr key={p.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition">
                                                <td className="px-4 py-3 font-extrabold text-slate-900 dark:text-white tabular-nums">{p.receipt_number}</td>
                                                <td className="px-4 py-3">
                                                    <span className={`px-2 py-0.5 rounded-full text-[11px] font-bold ${isRefund ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'}`}>
                                                        {isRefund ? 'استرداد' : 'قبض'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 font-semibold">{p.student?.user?.name || '—'}</td>
                                                <td className="px-4 py-3 text-slate-500 tabular-nums text-xs">{String(p.payment_date || '').slice(0, 10)}</td>
                                                <td className="px-4 py-3"><span className={`px-2 py-0.5 rounded-full text-[11px] font-bold ${meta.cls}`}>{meta.label}</span></td>
                                                <td className={`px-4 py-3 font-black tabular-nums ${isRefund ? 'text-rose-600' : 'text-emerald-600'}`}>
                                                    {isRefund ? '-' : ''}{money(p.amount, symbol)}
                                                </td>
                                                <td className="px-4 py-3 text-slate-500 text-xs">{p.received_by?.name || '—'}</td>
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-3 text-xs font-bold">
                                                        {p.student_id && (
                                                            <Link href={route('finance.students.show', p.student_id)} className="inline-flex items-center gap-1 text-indigo-600 hover:underline">
                                                                <Eye size={13} /> الملف
                                                            </Link>
                                                        )}
                                                        <a href={route('finance.payments.pdf', p.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-emerald-600 hover:underline">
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
