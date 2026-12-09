import React, { useState, useEffect } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    Bell,
    CheckCircle2,
    Settings,
    ShieldCheck,
    Sliders,
    X,
} from 'lucide-react';

export default function NotificationHubHeader({
    title,
    subtitle,
    icon: Icon = Bell,
    activeKey = 'campaigns',
    actions = null,
    badgeText = null,
}) {
    const {
        auth,
        isAdmin,
        isSystemAdmin,
        isChairman,
        flash,
        pending_notification_approvals_count = 0,
    } = usePage().props;

    const [dismissedFlash, setDismissedFlash] = useState(null);

    useEffect(() => {
        setDismissedFlash(null);
    }, [flash?.success, flash?.error]);

    const hasAnyPermission = (permStr) => {
        if (isAdmin || isSystemAdmin || isChairman) return true;
        if (!permStr) return true;
        const list = String(permStr).split('|').map((p) => p.trim()).filter(Boolean);
        return list.some((p) => auth?.permissions?.includes(p));
    };

    const navItems = [
        {
            key: 'campaigns',
            label: 'الطلبات والحملات',
            href: route('admin.notifications.campaigns.index'),
            icon: Bell,
            perm: 'إنشاء إشعار|إرسال إشعار مباشر',
        },
        {
            key: 'approvals',
            label: 'صندوق الاعتمادات',
            href: route('admin.notifications.approvals.index'),
            icon: ShieldCheck,
            perm: 'اعتماد الإشعارات|الاعتماد النهائي للإشعارات',
            badge: pending_notification_approvals_count,
        },
        {
            key: 'policies',
            label: 'السياسات والقوالب',
            href: route('admin.notifications.policies.index'),
            icon: Sliders,
            perm: 'إدارة سياسات الاعتماد|إدارة قوالب الإشعارات',
        },
        {
            key: 'monitor',
            label: 'المراقبة الشاملة',
            href: route('admin.notifications.global-monitor'),
            icon: Activity,
            perm: 'مراقبة الإشعارات الشاملة',
        },
        {
            key: 'settings',
            label: 'الإعدادات التلقائية',
            href: route('admin.notifications.settings'),
            icon: Settings,
            perm: 'إدارة إعدادات الإشعارات التلقائية',
        },
    ].filter((item) => hasAnyPermission(item.perm));

    return (
        <div className="space-y-4">
            <div className="relative overflow-hidden bg-white/80 dark:bg-slate-900/80 backdrop-blur-2xl border border-slate-200/70 dark:border-slate-800/80 rounded-[2rem] p-6 md:p-8 shadow-sm">
                {/* Brand top accent line */}
                <div className="absolute top-0 right-0 left-0 h-1.5 bg-gradient-to-r from-primary-400 via-primary-500 to-emerald-600" />

                {/* Ambient decorative glows */}
                <div className="absolute inset-0 pointer-events-none overflow-hidden opacity-40 dark:opacity-25">
                    <div className="absolute -top-12 right-1/4 w-64 h-64 bg-primary-400/20 blur-3xl rounded-full" />
                    <div className="absolute -bottom-16 left-10 w-56 h-56 bg-emerald-400/20 blur-3xl rounded-full" />
                </div>

                <div className="relative z-10 space-y-6">
                    <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div className="flex items-start sm:items-center gap-4">
                            <div className="w-14 h-14 rounded-2xl bg-gradient-to-br from-primary-500 to-primary-700 text-white flex items-center justify-center shadow-lg shadow-primary-500/25 shrink-0">
                                <Icon className="w-7 h-7" strokeWidth={2.2} />
                            </div>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <h1 className="text-2xl md:text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                                        {title}
                                    </h1>
                                    {badgeText && (
                                        <span className="px-3 py-1 rounded-full text-xs font-extrabold bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800">
                                            {badgeText}
                                        </span>
                                    )}
                                </div>
                                {subtitle && (
                                    <p className="text-sm text-slate-500 dark:text-slate-400 mt-1.5 font-medium leading-relaxed max-w-2xl">
                                        {subtitle}
                                    </p>
                                )}
                            </div>
                        </div>

                        {actions && (
                            <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                                {actions}
                            </div>
                        )}
                    </div>

                    {/* Segmented Navigation Bar */}
                    {navItems.length > 0 && (
                        <div className="flex items-center gap-1.5 p-1.5 bg-slate-100/80 dark:bg-slate-800/70 rounded-2xl border border-slate-200/70 dark:border-slate-700/70 overflow-x-auto">
                            {navItems.map((item) => {
                                const NavIcon = item.icon;
                                const isActive = activeKey === item.key || (activeKey === 'create' && item.key === 'campaigns');
                                return (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-extrabold whitespace-nowrap transition-all duration-200 ${
                                            isActive
                                                ? 'bg-white dark:bg-slate-900 text-primary-700 dark:text-primary-400 shadow-sm ring-1 ring-slate-200/70 dark:ring-slate-700'
                                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-white/60 dark:hover:bg-slate-700/50'
                                        }`}
                                    >
                                        <NavIcon className="w-4 h-4 shrink-0" />
                                        <span>{item.label}</span>
                                        {item.badge > 0 && (
                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white shadow-sm">
                                                {item.badge}
                                            </span>
                                        )}
                                    </Link>
                                );
                            })}
                        </div>
                    )}
                </div>
            </div>

            {/* Flash Alerts */}
            {flash?.success && dismissedFlash !== 'success' && (
                <div className="flex items-center justify-between gap-3 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 shadow-sm">
                    <div className="flex items-center gap-2.5 text-sm font-bold">
                        <CheckCircle2 className="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setDismissedFlash('success')}
                        className="p-1 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/60 transition"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>
            )}

            {flash?.error && dismissedFlash !== 'error' && (
                <div className="flex items-center justify-between gap-3 p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 shadow-sm">
                    <div className="flex items-center gap-2.5 text-sm font-bold">
                        <AlertTriangle className="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0" />
                        <span>{flash.error}</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setDismissedFlash('error')}
                        className="p-1 rounded-lg hover:bg-rose-100 dark:hover:bg-rose-900/60 transition"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>
            )}
        </div>
    );
}
