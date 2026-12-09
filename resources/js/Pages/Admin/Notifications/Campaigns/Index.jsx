import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import NotificationHubHeader from '@/Components/Notifications/NotificationHubHeader';
import Modal from '@/Components/Modal';
import {
    AlertTriangle,
    Bell,
    Calendar,
    CheckCircle,
    Clock,
    History,
    Mail,
    MessageSquare,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Send,
    Smartphone,
    Users,
    X,
    XCircle,
    Zap,
} from 'lucide-react';

const STATUS_META = {
    draft: { label: 'مسودة', bar: 'bg-slate-400', cls: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' },
    pending_approval: { label: 'قيد الاعتماد', bar: 'bg-amber-500', cls: 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800' },
    returned: { label: 'معاد للتعديل', bar: 'bg-orange-500', cls: 'bg-orange-50 dark:bg-orange-950/40 text-orange-700 dark:text-orange-300 border-orange-200 dark:border-orange-800' },
    rejected: { label: 'مرفوض', bar: 'bg-rose-500', cls: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800' },
    approved: { label: 'معتمد', bar: 'bg-sky-500', cls: 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800' },
    scheduled: { label: 'مجدول', bar: 'bg-indigo-500', cls: 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800' },
    sending: { label: 'جارٍ الإرسال', bar: 'bg-cyan-500', cls: 'bg-cyan-50 dark:bg-cyan-950/40 text-cyan-700 dark:text-cyan-300 border-cyan-200 dark:border-cyan-800' },
    sent: { label: 'تم الإرسال', bar: 'bg-emerald-500', cls: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' },
    partially_failed: { label: 'فشل جزئي', bar: 'bg-rose-500', cls: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800' },
    recalled: { label: 'تم السحب', bar: 'bg-purple-500', cls: 'bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800' },
    cancelled: { label: 'ملغى', bar: 'bg-gray-400', cls: 'bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border-gray-200 dark:border-gray-700' },
};

const TYPE_BADGE = {
    general: { label: 'عادي', cls: 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800' },
    important: { label: 'هام', cls: 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800' },
    warning: { label: 'تحذيري', cls: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800' },
};

const ACTION_LABELS = {
    created: 'إنشاء المسودة',
    updated: 'تحديث البيانات',
    submitted: 'تقديم للاعتماد',
    auto_approved: 'اعتماد مباشر / تلقائي',
    step_approved: 'اعتماد مرحلة وسيطة',
    approved: 'اعتماد نهائي',
    rejected: 'رفض الطلب',
    returned: 'إعادة للتعديل',
    escalated: 'تصعيد تلقائي (SLA)',
    content_edited_by_approver: 'تعديل من المعتمِد',
    approval_invalidated: 'إبطال الاعتماد لتعديل المحتوى',
    scheduled: 'جدولة للإرسال',
    dispatched: 'بدء التنفيذ في الطابور',
    sent: 'اكتمال الإرسال',
    recalled: 'سحب الإشعار',
    cancelled: 'إلغاء الطلب',
    emergency_sent: 'إرسال طارئ',
};

const CHANNEL_ICONS = [
    { key: 'in_app', label: 'داخلي', icon: Bell },
    { key: 'firebase', label: 'جوال', icon: Smartphone },
    { key: 'email', label: 'بريد', icon: Mail },
    { key: 'whatsapp', label: 'واتساب', icon: MessageSquare },
];

export default function CampaignsIndex({ campaigns, stats = {}, filters = {}, capabilities = {} }) {
    const [search, setSearch] = useState(filters.search || '');
    const [timelineCampaign, setTimelineCampaign] = useState(null);
    const [recallTarget, setRecallTarget] = useState(null);
    const [recallReason, setRecallReason] = useState('');

    const applyFilter = (overrides = {}) => {
        router.get(
            route('admin.notifications.campaigns.index'),
            {
                scope: overrides.scope ?? filters.scope ?? 'mine',
                status: overrides.status ?? filters.status ?? 'all',
                search: overrides.search ?? search,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleRecallSubmit = (e) => {
        e.preventDefault();
        if (!recallTarget || !recallReason.trim()) return;
        router.post(
            route('admin.notifications.campaigns.recall', recallTarget.id),
            { reason: recallReason },
            {
                onSuccess: () => {
                    setRecallTarget(null);
                    setRecallReason('');
                },
            }
        );
    };

    const statusTabs = [
        { key: 'all', label: 'الكل', count: stats.all || 0 },
        { key: 'draft', label: 'مسودات', count: stats.draft || 0 },
        { key: 'pending_approval', label: 'قيد الاعتماد', count: stats.pending_approval || 0 },
        { key: 'returned', label: 'معاد للتعديل', count: stats.returned || 0 },
        { key: 'scheduled', label: 'مجدولة', count: stats.scheduled || 0 },
        { key: 'sent', label: 'مرسلة', count: stats.sent || 0 },
        { key: 'rejected', label: 'مرفوضة', count: stats.rejected || 0 },
        { key: 'recalled', label: 'مسحوبة', count: stats.recalled || 0 },
    ];

    return (
        <AdminLayout activeMenu="إنشاء إشعار وطلباتي">
            <Head title="طلباتي وحملات الإشعارات" />

            <div className="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6">
                <NotificationHubHeader
                    title="طلباتي وحملات الإشعارات"
                    subtitle="إدارة متكاملة لطلبات الإشعارات، متابعة سلاسل الاعتماد، الجدولة، والسحب الفوري."
                    icon={Bell}
                    activeKey="campaigns"
                    actions={
                        <Link
                            href={route('admin.notifications.campaigns.create')}
                            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-extrabold bg-gradient-to-l from-primary-600 to-primary-700 text-white hover:from-primary-700 hover:to-primary-800 shadow-lg shadow-primary-500/25 transition"
                        >
                            <Plus className="w-4 h-4" />
                            <span>إنشاء إشعار جديد</span>
                        </Link>
                    }
                />

                {/* 4 KPI Stat Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-primary-500 to-primary-700 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">إجمالي الطلبات والحملات</div>
                        <div className="text-3xl font-black mt-1.5">{stats.all || 0}</div>
                        <Bell className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">بانتظار الاعتماد</div>
                        <div className="text-3xl font-black mt-1.5">{stats.pending_approval || 0}</div>
                        <Clock className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">مرسلة ومجدولة</div>
                        <div className="text-3xl font-black mt-1.5">{(stats.sent || 0) + (stats.scheduled || 0)}</div>
                        <CheckCircle className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-rose-500 to-red-600 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">معادة / مرفوضة / مسحوبة</div>
                        <div className="text-3xl font-black mt-1.5">{(stats.returned || 0) + (stats.rejected || 0) + (stats.recalled || 0)}</div>
                        <AlertTriangle className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                </div>

                {/* Filter & Scope Bar */}
                <div className="bg-white dark:bg-slate-900 rounded-[1.75rem] border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 space-y-4 shadow-sm">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div className="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700 self-start">
                            <button
                                type="button"
                                onClick={() => applyFilter({ scope: 'mine' })}
                                className={`px-4 py-2 rounded-lg text-xs font-extrabold transition ${
                                    (filters.scope || 'mine') === 'mine'
                                        ? 'bg-white dark:bg-slate-900 text-primary-700 dark:text-primary-400 shadow-sm'
                                        : 'text-slate-600 dark:text-slate-400'
                                }`}
                            >
                                طلباتي فقط
                            </button>
                            {capabilities.canViewBranchScope && (
                                <button
                                    type="button"
                                    onClick={() => applyFilter({ scope: 'branch' })}
                                    className={`px-4 py-2 rounded-lg text-xs font-extrabold transition ${
                                        filters.scope === 'branch'
                                            ? 'bg-white dark:bg-slate-900 text-primary-700 dark:text-primary-400 shadow-sm'
                                            : 'text-slate-600 dark:text-slate-400'
                                    }`}
                                >
                                    جميع حملات الفرع
                                </button>
                            )}
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                applyFilter({ search });
                            }}
                            className="flex items-center gap-2"
                        >
                            <div className="relative flex-1 sm:flex-none">
                                <Search className="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="بحث بالعنوان أو النص..."
                                    className="erp-input pr-9 pl-8 text-sm w-full sm:w-64 rounded-xl"
                                />
                                {search && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearch('');
                                            applyFilter({ search: '' });
                                        }}
                                        className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    >
                                        <X className="w-3.5 h-3.5" />
                                    </button>
                                )}
                            </div>
                            <button type="submit" className="px-4 py-2.5 rounded-xl bg-slate-900 dark:bg-slate-700 text-white text-xs font-extrabold hover:bg-slate-800 transition">
                                بحث
                            </button>
                        </form>
                    </div>

                    <div className="flex flex-wrap gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        {statusTabs.map((tab) => {
                            const active = (filters.status || 'all') === tab.key;
                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() => applyFilter({ status: tab.key })}
                                    className={`px-3.5 py-1.5 rounded-xl text-xs font-extrabold border transition flex items-center gap-1.5 ${
                                        active
                                            ? 'bg-primary-50 dark:bg-primary-950/40 border-primary-400 dark:border-primary-700 text-primary-700 dark:text-primary-300'
                                            : 'bg-slate-50/60 dark:bg-slate-800/40 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    <span className={`px-1.5 py-0.5 rounded-full text-[10px] ${
                                        active ? 'bg-primary-600 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'
                                    }`}>
                                        {tab.count}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Campaigns List */}
                <div className="space-y-4">
                    {(campaigns?.data || []).map((c) => {
                        const st = STATUS_META[c.status] || { label: c.status, bar: 'bg-slate-400', cls: 'bg-slate-100 text-slate-700' };
                        const typeBadge = TYPE_BADGE[c.type] || TYPE_BADGE.general;
                        const canEdit = ['draft', 'returned', 'pending_approval'].includes(c.status);
                        const canSubmit = ['draft', 'returned'].includes(c.status);
                        const canCancel = ['draft', 'pending_approval', 'returned', 'scheduled'].includes(c.status);
                        const canRecall = capabilities.canRecall && ['sent', 'partially_failed'].includes(c.status);

                        const sentTotal = (c.deliveries_sent_count || 0) + (c.deliveries_failed_count || 0) + (c.deliveries_pending_count || 0) + (c.deliveries_skipped_count || 0);
                        const sentPct = sentTotal > 0 ? Math.round(((c.deliveries_sent_count || 0) / sentTotal) * 100) : 0;

                        return (
                            <div
                                key={c.id}
                                className="relative overflow-hidden bg-white dark:bg-slate-900 rounded-[1.5rem] border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6 shadow-sm hover:shadow-md transition-all"
                            >
                                {/* Right-side status stripe */}
                                <div className={`absolute top-0 right-0 bottom-0 w-1.5 ${st.bar}`} />

                                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pr-2">
                                    <div className="space-y-2.5 flex-1 min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className={`px-2.5 py-1 rounded-lg border text-xs font-extrabold ${st.cls}`}>
                                                {st.label}
                                            </span>
                                            <span className={`px-2.5 py-1 rounded-lg border text-[11px] font-bold ${typeBadge.cls}`}>
                                                {typeBadge.label}
                                            </span>
                                            {c.is_emergency && (
                                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-600 text-white text-xs font-extrabold">
                                                    <Zap className="w-3 h-3" /> طارئ
                                                </span>
                                            )}
                                            {c.source === 'automatic' && (
                                                <span className="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-[11px] font-bold">
                                                    تلقائي
                                                </span>
                                            )}
                                            <span className="text-xs text-slate-400 font-medium">
                                                {new Date(c.created_at).toLocaleString('ar-EG')}
                                            </span>
                                        </div>

                                        <div>
                                            <h3 className="text-base sm:text-lg font-black text-slate-900 dark:text-white truncate">{c.title}</h3>
                                            <p className="text-sm text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5 leading-relaxed">{c.message}</p>
                                        </div>

                                        {/* Meta + Channels */}
                                        <div className="flex flex-wrap items-center gap-3 text-xs text-slate-500 dark:text-slate-400 pt-1">
                                            <span className="inline-flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-300">
                                                <Users className="w-3.5 h-3.5 text-primary-600" />
                                                {c.estimated_recipients} مستلم
                                            </span>
                                            {c.creator?.name && (
                                                <span>بواسطة: <strong className="text-slate-700 dark:text-slate-300">{c.creator.name}</strong></span>
                                            )}
                                            {c.scheduled_at && (
                                                <span className="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 font-bold">
                                                    <Calendar className="w-3.5 h-3.5" />
                                                    {new Date(c.scheduled_at).toLocaleString('ar-EG')}
                                                </span>
                                            )}
                                            <div className="flex items-center gap-1">
                                                {CHANNEL_ICONS.filter((ch) => c.channels?.[ch.key]).map((ch) => {
                                                    const CIcon = ch.icon;
                                                    return (
                                                        <span key={ch.key} className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">
                                                            <CIcon className="w-3 h-3" /> {ch.label}
                                                        </span>
                                                    );
                                                })}
                                            </div>
                                        </div>

                                        {/* Inline Approval Progress Chain */}
                                        {c.approval_steps?.length > 0 && (
                                            <div className="flex flex-wrap items-center gap-1.5 pt-1">
                                                {c.approval_steps.map((s, idx) => (
                                                    <React.Fragment key={s.id}>
                                                        <span
                                                            className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold border ${
                                                                s.status === 'approved'
                                                                    ? 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800'
                                                                    : s.status === 'pending'
                                                                    ? 'bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300 border-amber-300 dark:border-amber-700'
                                                                    : s.status === 'rejected' || s.status === 'returned'
                                                                    ? 'bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800'
                                                                    : 'bg-slate-50 dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-700'
                                                            }`}
                                                        >
                                                            <span>{s.step_order}. {s.title || s.approver_value}</span>
                                                        </span>
                                                        {idx < c.approval_steps.length - 1 && (
                                                            <span className="text-slate-300 dark:text-slate-600 text-xs">←</span>
                                                        )}
                                                    </React.Fragment>
                                                ))}
                                            </div>
                                        )}

                                        {/* Delivery Progress Bar */}
                                        {sentTotal > 0 && (
                                            <div className="pt-1.5 max-w-md space-y-1">
                                                <div className="flex items-center justify-between text-[11px] font-bold">
                                                    <span className="text-emerald-600 dark:text-emerald-400">نجاح التسليم: {c.deliveries_sent_count} / {sentTotal} ({sentPct}%)</span>
                                                    {c.deliveries_failed_count > 0 && (
                                                        <span className="text-rose-600">فشل: {c.deliveries_failed_count}</span>
                                                    )}
                                                </div>
                                                <div className="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                    <div className="h-full bg-emerald-500 rounded-full transition-all" style={{ width: `${sentPct}%` }} />
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    {/* Actions */}
                                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                                        <button
                                            type="button"
                                            onClick={() => setTimelineCampaign(c)}
                                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-extrabold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                                        >
                                            <History className="w-3.5 h-3.5" />
                                            <span>المسار والسجل</span>
                                        </button>

                                        {canEdit && (
                                            <Link
                                                href={route('admin.notifications.campaigns.edit', c.id)}
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-extrabold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 hover:bg-sky-100 transition"
                                            >
                                                <Pencil className="w-3.5 h-3.5" />
                                                <span>تعديل</span>
                                            </Link>
                                        )}

                                        {canSubmit && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(route('admin.notifications.campaigns.submit', c.id))}
                                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold bg-primary-600 text-white hover:bg-primary-700 shadow-sm transition"
                                            >
                                                <Send className="w-3.5 h-3.5" />
                                                <span>تقديم</span>
                                            </button>
                                        )}

                                        {canCancel && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(route('admin.notifications.campaigns.cancel', c.id))}
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-extrabold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 hover:bg-rose-100 transition"
                                            >
                                                <XCircle className="w-3.5 h-3.5" />
                                                <span>إلغاء</span>
                                            </button>
                                        )}

                                        {canRecall && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setRecallTarget(c);
                                                    setRecallReason('');
                                                }}
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-extrabold bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800 hover:bg-purple-100 transition"
                                            >
                                                <RotateCcw className="w-3.5 h-3.5" />
                                                <span>سحب</span>
                                            </button>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })}

                    {(campaigns?.data || []).length === 0 && (
                        <div className="bg-white dark:bg-slate-900 rounded-[2rem] border border-dashed border-slate-300 dark:border-slate-700 p-14 text-center space-y-3">
                            <div className="w-16 h-16 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto">
                                <Bell className="w-8 h-8" />
                            </div>
                            <h3 className="text-base font-black text-slate-800 dark:text-white">لا توجد حملات إشعارات مطابقة</h3>
                            <p className="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                                يمكنك إنشاء إشعار جديد وتقديمه لمسار الاعتماد أو تغيير معايير التصفية أعلاه.
                            </p>
                            <div className="pt-2">
                                <Link
                                    href={route('admin.notifications.campaigns.create')}
                                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-extrabold bg-primary-600 text-white hover:bg-primary-700"
                                >
                                    <Plus className="w-4 h-4" />
                                    <span>إنشاء إشعار جديد</span>
                                </Link>
                            </div>
                        </div>
                    )}
                </div>

                {/* Pagination */}
                {campaigns?.links?.length > 3 && (
                    <div className="flex flex-wrap gap-1.5 justify-center pt-2">
                        {campaigns.links.map((link, idx) => (
                            <Link
                                key={idx}
                                href={link.url || '#'}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                                className={`px-3.5 py-2 rounded-xl text-xs font-bold border transition ${
                                    link.active
                                        ? 'bg-primary-600 text-white border-primary-600 shadow-sm'
                                        : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'
                                } ${!link.url ? 'opacity-40 pointer-events-none' : ''}`}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Timeline & Audit Modal */}
            <Modal show={Boolean(timelineCampaign)} onClose={() => setTimelineCampaign(null)} maxWidth="2xl">
                {timelineCampaign && (
                    <div className="p-6 space-y-6 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <div className="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-4">
                            <div>
                                <div className="text-xs font-bold text-primary-600 dark:text-primary-400">التتبع والتدقيق</div>
                                <h3 className="text-lg font-black mt-0.5">{timelineCampaign.title}</h3>
                            </div>
                            <button
                                onClick={() => setTimelineCampaign(null)}
                                className="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 hover:text-slate-800 dark:hover:text-white"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        {timelineCampaign.approval_steps?.length > 0 && (
                            <div className="space-y-3">
                                <div className="text-xs font-black text-slate-500 dark:text-slate-400">مراحل سلسلة الاعتماد</div>
                                <div className="space-y-2.5">
                                    {timelineCampaign.approval_steps.map((s) => (
                                        <div key={s.id} className="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between gap-3">
                                            <div className="flex items-start gap-3">
                                                <span className="w-7 h-7 rounded-full bg-primary-600 text-white font-black flex items-center justify-center shrink-0">
                                                    {s.step_order}
                                                </span>
                                                <div>
                                                    <div className="font-black text-slate-900 dark:text-white">
                                                        {s.title || s.approver_value}
                                                    </div>
                                                    {s.decider?.name && (
                                                        <div className="text-slate-500 dark:text-slate-400 mt-0.5">
                                                            بواسطة: <strong>{s.decider.name}</strong>
                                                            {s.on_behalf_of?.name ? ` (نيابة عن ${s.on_behalf_of.name})` : ''}
                                                        </div>
                                                    )}
                                                    {s.comment && <div className="text-slate-600 dark:text-slate-300 mt-1">ملاحظة: {s.comment}</div>}
                                                </div>
                                            </div>
                                            <span className="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-bold shrink-0">
                                                {s.status}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="space-y-3">
                            <div className="text-xs font-black text-slate-500 dark:text-slate-400">سجل التدقيق الزمني</div>
                            <div className="space-y-2 max-h-64 overflow-y-auto pl-1">
                                {(timelineCampaign.audit_logs || []).map((log) => (
                                    <div key={log.id} className="p-3.5 rounded-2xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between gap-3">
                                        <div>
                                            <span className="font-black text-slate-900 dark:text-white">
                                                {ACTION_LABELS[log.action] || log.action}
                                            </span>
                                            {log.user?.name && <span className="text-slate-500 dark:text-slate-400"> — {log.user.name}</span>}
                                            {log.meta?.reason && <div className="text-slate-500 dark:text-slate-400 mt-0.5">{log.meta.reason}</div>}
                                        </div>
                                        <span className="text-[11px] text-slate-400 shrink-0">
                                            {new Date(log.created_at).toLocaleString('ar-EG')}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                )}
            </Modal>

            {/* Recall Modal */}
            <Modal show={Boolean(recallTarget)} onClose={() => setRecallTarget(null)} maxWidth="md">
                {recallTarget && (
                    <form onSubmit={handleRecallSubmit} className="p-6 space-y-4 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <h3 className="text-lg font-black">سحب الإشعار: {recallTarget.title}</h3>
                        <p className="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                            سيتم إخفاء الإشعار فوراً من صناديق المستلمين في المنصة والتطبيق، وتوثيق عملية السحب في سجل التدقيق.
                        </p>
                        <textarea
                            rows={3}
                            required
                            value={recallReason}
                            onChange={(e) => setRecallReason(e.target.value)}
                            placeholder="اذكر سبب السحب بشكل واضح..."
                            className="erp-input w-full rounded-xl"
                        />
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setRecallTarget(null)} className="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                إلغاء
                            </button>
                            <button type="submit" className="px-5 py-2 rounded-xl text-xs font-extrabold bg-purple-600 text-white hover:bg-purple-700">
                                تأكيد السحب
                            </button>
                        </div>
                    </form>
                )}
            </Modal>
        </AdminLayout>
    );
}
