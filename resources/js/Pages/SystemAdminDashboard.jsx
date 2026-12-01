import React, { useState, useEffect } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import NewsWidget from '@/Components/NewsWidget';
import { Head, Link, usePage } from '@inertiajs/react';
import { 
    Users, Store, Calendar, Activity, Clock, ShieldAlert, AlertCircle, Building2, UserCog, Database, Server, HardDrive, Cpu, MemoryStick, GraduationCap, ClipboardList, RefreshCw 
} from 'lucide-react';

export default function SystemAdminDashboard({
    stats,
    systemSummary = {},
    branchOverview = [],
    recentActivities = [],
    serverMetrics,
    latestNews = [],
}) {
    const { auth, logo_url } = usePage().props;

    // Live digital clock state
    const [timeStr, setTimeStr] = useState('');
    useEffect(() => {
        const updateTime = () => {
            const now = new Date();
            setTimeStr(now.toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }));
        };
        updateTime();
        const timer = setInterval(updateTime, 1000);
        return () => clearInterval(timer);
    }, []);

    const [activityFilter, setActivityFilter] = useState('all');

    const statCards = [
        { 
            title: 'إجمالي الفروع', value: stats?.branches || '0', 
            icon: Store, color: 'primary',
            iconBg: 'bg-primary-50 text-primary-600 dark:bg-primary-950/20 dark:text-primary-400',
            glowBg: 'bg-primary-500/5',
            hoverBorder: 'hover:border-primary-200 dark:hover:border-primary-800/30',
            topLineHover: 'group-hover:bg-primary-500/20',
            ringColor: 'border-primary-500/20'
        },
        { 
            title: 'الفروع النشطة', value: stats?.active_branches || '0', 
            icon: Building2, color: 'emerald',
            iconBg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/20 dark:text-emerald-400',
            glowBg: 'bg-emerald-500/5',
            hoverBorder: 'hover:border-emerald-200 dark:hover:border-emerald-800/30',
            topLineHover: 'group-hover:bg-emerald-500/20',
            ringColor: 'border-emerald-500/20'
        },
        { 
            title: 'مدراء الفروع', value: stats?.managers || '0', 
            icon: UserCog, color: 'accent',
            iconBg: 'bg-accent-50 text-accent-600 dark:bg-accent-950/20 dark:text-accent-400',
            glowBg: 'bg-accent-500/5',
            hoverBorder: 'hover:border-accent-200 dark:hover:border-accent-800/30',
            topLineHover: 'group-hover:bg-accent-500/20',
            ringColor: 'border-accent-500/20'
        },
        { 
            title: 'إجمالي المستخدمين', value: stats?.users || '0', 
            icon: Users, color: 'dark',
            iconBg: 'bg-dark-100 text-dark-700 dark:bg-dark-900/40 dark:text-dark-300',
            glowBg: 'bg-dark-500/5',
            hoverBorder: 'hover:border-dark-300 dark:hover:border-dark-800/30',
            topLineHover: 'group-hover:bg-dark-500/20',
            ringColor: 'border-dark-500/20'
        },
    ];

    const safeActivities = Array.isArray(recentActivities) ? recentActivities : [];
    const filteredActivities = safeActivities.filter(act => {
        if (activityFilter === 'all') return true;
        return act.type === activityFilter;
    });

    const getActivityColor = (type) => {
        switch (type) {
            case 'success': return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.4)]';
            case 'warning': return 'bg-amber-500 shadow-[0_0_8px_rgba(245,158,11,0.4)]';
            case 'info': return 'bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.4)]';
            default: return 'bg-slate-400';
        }
    };

    return (
        <AdminLayout activeMenu="الرئيسية">
            <Head title="لوحة التحكم الإدارية" />

            <div className="max-w-[100rem] mx-auto p-4 sm:p-6 lg:p-8 space-y-8 animate-in fade-in slide-in-from-bottom-8 duration-700">
                
                {/* Premium Welcome Header */}
                <div className="relative overflow-hidden bg-gradient-to-br from-primary-50/70 via-white to-white dark:from-primary-500/10 dark:via-[#121820]/95 dark:to-[#121820]/95 border border-primary-100 dark:border-primary-500/10 rounded-3xl p-6 md:p-8 mb-8 shadow-sm dark:shadow-none bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:20px_20px]">
                    <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700" />
                    
                    {/* Visual geometric lines */}
                    <div className="absolute inset-0 opacity-10 pointer-events-none overflow-hidden">
                        <svg className="w-full h-full" viewBox="0 0 800 200" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M-50 120 C 150 20, 250 280, 450 120 C 650 -40, 750 220, 950 120" stroke="currentColor" strokeWidth="2.5" className="text-primary-600" />
                            <circle cx="250" cy="90" r="4" className="fill-primary-500" />
                            <circle cx="500" cy="160" r="6" className="fill-primary-400" />
                        </svg>
                    </div>

                    <div className="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-6">
                        <div className="flex items-center gap-4">
                            <img src={logo_url || '/images/logo.png'} alt="شعار النظام" 
                                className="h-16 w-16 rounded-2xl object-contain bg-white p-2 shadow-md shrink-0 border border-slate-100/10" />
                            <div>
                                <h1 className="text-xl sm:text-2xl font-black text-slate-805 dark:text-white tracking-tight flex items-center gap-2">
                                    <span>مرحباً، {auth?.user?.name || 'مدير النظام'}</span>
                                    <span className="animate-bounce">👑</span>
                                </h1>
                                <p className="text-primary-705/80 dark:text-primary-300/80 mt-1.5 text-xs sm:text-sm font-semibold">إليك نظرة عامة على حالة النظام والفروع المسجلة</p>
                            </div>
                        </div>
                        
                        {/* Live Digital Clock & Calendar Widget */}
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 shrink-0">
                            <div className="flex items-center gap-2 text-xs sm:text-sm text-primary-700 dark:text-primary-300 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-4 py-2.5 rounded-2xl shadow-sm backdrop-blur">
                                <Calendar size={14} className="text-primary-500 shrink-0" />
                                <span className="font-semibold">{new Date().toLocaleDateString('ar-SA', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}</span>
                            </div>
                            {timeStr && (
                                <div className="flex items-center gap-2 text-xs sm:text-sm text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-4 py-2.5 rounded-2xl shadow-sm backdrop-blur font-mono font-bold tracking-wider">
                                    <Clock size={14} className="text-primary-500 animate-pulse shrink-0" />
                                    <span>{timeStr}</span>
                                </div>
                            )}
                        </div>
                    </div>
                </div>


                {/* Refined Stats Cards Grid */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                    {statCards.map((stat, index) => (
                        <div key={index} className={`bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 p-5 rounded-3xl shadow-[0_8px_30px_rgb(0,0,0,0.015)] dark:shadow-none hover:shadow-[0_8px_30px_rgb(0,0,0,0.04)] dark:hover:shadow-none hover:-translate-y-1.5 transition-all duration-300 flex flex-col justify-between gap-4 relative overflow-hidden group cursor-default bg-[radial-gradient(#f1f5f9_1.2px,transparent_1.2px)] dark:bg-[radial-gradient(#1e293b_1.2px,transparent_1.2px)] [background-size:16px_16px] ${stat.hoverBorder}`}>
                            <div className={`absolute -left-6 -top-6 w-24 h-24 ${stat.glowBg} rounded-full blur-xl group-hover:scale-150 transition-all duration-500 pointer-events-none`} />
                            <div className={`absolute top-0 right-0 left-0 h-1 bg-transparent ${stat.topLineHover} transition-colors`} />

                            <div className="relative z-10 flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">{stat.title}</p>
                                    <h3 className="text-3xl font-black text-slate-900 dark:text-white mt-1 leading-none font-mono tracking-tight">{stat.value}</h3>
                                </div>
                                <div className={`relative h-12 w-12 rounded-2xl ${stat.iconBg} flex items-center justify-center shrink-0 border border-transparent dark:border-white/5 transition-all duration-350 group-hover:scale-110 group-hover:-rotate-3`}>
                                    <span className={`absolute inset-0 rounded-2xl border ${stat.ringColor} scale-100 group-hover:scale-125 opacity-0 group-hover:opacity-100 transition-all duration-300`} />
                                    <stat.icon size={22} strokeWidth={2.5} />
                                </div>
                            </div>
                        </div>
                    ))}
                </div>

                {/* Operational Summary Strip */}
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-3 sm:gap-4">
                    <div className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <p className="text-[11px] font-bold text-slate-500">إجمالي الطلاب</p>
                            <p className="text-xl font-black text-slate-800 dark:text-white font-mono mt-0.5">{systemSummary.total_students ?? 0}</p>
                        </div>
                        <GraduationCap size={20} className="text-blue-500 shrink-0" />
                    </div>
                    <div className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <p className="text-[11px] font-bold text-slate-500">إجمالي المعلمين</p>
                            <p className="text-xl font-black text-slate-800 dark:text-white font-mono mt-0.5">{systemSummary.total_teachers ?? 0}</p>
                        </div>
                        <Users size={20} className="text-emerald-500 shrink-0" />
                    </div>
                    <Link href={route('hr.requests.index')} className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-2xl p-4 flex items-center justify-between hover:border-amber-300 transition-colors">
                        <div>
                            <p className="text-[11px] font-bold text-slate-500">طلبات إدارية معلقة</p>
                            <p className="text-xl font-black text-amber-600 dark:text-amber-400 font-mono mt-0.5">{systemSummary.pending_requests ?? 0}</p>
                        </div>
                        <ClipboardList size={20} className="text-amber-500 shrink-0" />
                    </Link>
                    <Link href={route('hr.appraisals.cycles.index')} className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-2xl p-4 flex items-center justify-between hover:border-indigo-300 transition-colors">
                        <div>
                            <p className="text-[11px] font-bold text-slate-500">دورات تقييم نشطة</p>
                            <p className="text-xl font-black text-indigo-600 dark:text-indigo-400 font-mono mt-0.5">{systemSummary.active_appraisal_cycles ?? 0}</p>
                        </div>
                        <RefreshCw size={20} className="text-indigo-500 shrink-0" />
                    </Link>
                    <Link href={route('hr.appraisals.index')} className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-2xl p-4 flex items-center justify-between hover:border-rose-300 transition-colors col-span-2 md:col-span-1">
                        <div>
                            <p className="text-[11px] font-bold text-slate-500">تقييمات قيد الإجراء</p>
                            <p className="text-xl font-black text-rose-600 dark:text-rose-400 font-mono mt-0.5">{systemSummary.pending_appraisals ?? 0}</p>
                        </div>
                        <Activity size={20} className="text-rose-500 shrink-0" />
                    </Link>
                </div>

                {latestNews && latestNews.length > 0 && <NewsWidget news={latestNews} />}

                {/* Main Content Grid */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    
                    {/* System Alerts and Quick Info */}
                    <div className="space-y-6 lg:col-span-1">
                        <div className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-3xl p-6 shadow-[0_8px_30px_rgb(0,0,0,0.015)] space-y-5 bg-[radial-gradient(#f8fafc_1px,transparent_1px)] dark:bg-[radial-gradient(#1e293b_1px,transparent_1px)] [background-size:16px_16px]">
                            <div className="flex items-center justify-between border-b border-slate-100/80 dark:border-slate-800/60 pb-3">
                                <div className="flex items-center gap-2">
                                    <ShieldAlert size={18} className="text-primary-500" />
                                    <h3 className="font-black text-slate-800 dark:text-white text-sm sm:text-base">حالة النظام العامة</h3>
                                </div>
                            </div>
                            <div className="space-y-3">
                                {/* Database Status */}
                                <div className={`flex items-start gap-3.5 p-3.5 rounded-2xl border ${
                                    serverMetrics?.system_health?.database?.type === 'success' ? 'bg-emerald-50/40 dark:bg-emerald-500/10 border-emerald-100 dark:border-emerald-500/20' : 
                                    (serverMetrics?.system_health?.database?.type === 'warning' ? 'bg-amber-50/40 dark:bg-amber-500/10 border-amber-100 dark:border-amber-500/20' : 
                                    'bg-red-50/40 dark:bg-red-500/10 border-red-100 dark:border-red-500/20')
                                }`}>
                                    <Database size={16} className={`mt-0.5 shrink-0 ${
                                        serverMetrics?.system_health?.database?.type === 'success' ? 'text-emerald-600 dark:text-emerald-400' :
                                        (serverMetrics?.system_health?.database?.type === 'warning' ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400')
                                    }`} />
                                    <div className="min-w-0">
                                        <p className={`text-xs sm:text-sm font-bold ${
                                            serverMetrics?.system_health?.database?.type === 'success' ? 'text-emerald-800 dark:text-emerald-400' :
                                            (serverMetrics?.system_health?.database?.type === 'warning' ? 'text-amber-800 dark:text-amber-400' : 'text-red-800 dark:text-red-400')
                                        }`}>
                                            قاعدة البيانات: {serverMetrics?.system_health?.database?.status || 'جاري التحقق...'}
                                        </p>
                                        <p className={`text-[10px] mt-1 font-semibold ${
                                            serverMetrics?.system_health?.database?.type === 'success' ? 'text-emerald-600/90 dark:text-emerald-500/80' :
                                            (serverMetrics?.system_health?.database?.type === 'warning' ? 'text-amber-600/90 dark:text-amber-500/80' : 'text-red-600/90 dark:text-red-500/80')
                                        }`}>
                                            سرعة الاستجابة: <span className="dir-ltr inline-block">{serverMetrics?.system_health?.database?.latency || 'N/A'}</span>
                                        </p>
                                    </div>
                                </div>

                                {/* System Errors */}
                                <div className={`flex items-start gap-3.5 p-3.5 rounded-2xl border ${
                                    serverMetrics?.system_health?.errors?.type === 'success' ? 'bg-primary-50/40 dark:bg-primary-500/10 border-primary-100 dark:border-primary-500/20' : 
                                    (serverMetrics?.system_health?.errors?.type === 'warning' ? 'bg-amber-50/40 dark:bg-amber-500/10 border-amber-100 dark:border-amber-500/20' : 
                                    'bg-red-50/40 dark:bg-red-500/10 border-red-100 dark:border-red-500/20')
                                }`}>
                                    <AlertCircle size={16} className={`mt-0.5 shrink-0 ${
                                        serverMetrics?.system_health?.errors?.type === 'success' ? 'text-primary-600 dark:text-primary-400' :
                                        (serverMetrics?.system_health?.errors?.type === 'warning' ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400')
                                    }`} />
                                    <div className="min-w-0">
                                        <p className={`text-xs sm:text-sm font-bold ${
                                            serverMetrics?.system_health?.errors?.type === 'success' ? 'text-primary-800 dark:text-primary-400' :
                                            (serverMetrics?.system_health?.errors?.type === 'warning' ? 'text-amber-800 dark:text-amber-400' : 'text-red-800 dark:text-red-400')
                                        }`}>
                                            سجل أخطاء النظام (اليوم)
                                        </p>
                                        <p className={`text-[10px] mt-1 font-semibold ${
                                            serverMetrics?.system_health?.errors?.type === 'success' ? 'text-primary-600/90 dark:text-primary-500/80' :
                                            (serverMetrics?.system_health?.errors?.type === 'warning' ? 'text-amber-600/90 dark:text-amber-500/80' : 'text-red-600/90 dark:text-red-500/80')
                                        }`}>
                                            {serverMetrics?.system_health?.errors?.status || 'جاري التحقق...'}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Server Infrastructure Monitoring */}
                        {serverMetrics && (
                            <div className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-3xl p-6 shadow-[0_8px_30px_rgb(0,0,0,0.015)] space-y-6 bg-[radial-gradient(#f8fafc_1px,transparent_1px)] dark:bg-[radial-gradient(#1e293b_1px,transparent_1px)] [background-size:16px_16px]">
                                <div className="flex items-center justify-between border-b border-slate-100/80 dark:border-slate-800/60 pb-3">
                                    <div className="flex items-center gap-2">
                                        <Server size={18} className="text-primary-500" />
                                        <h3 className="font-black text-slate-800 dark:text-white text-sm sm:text-base">البنية التحتية والخوادم</h3>
                                    </div>
                                    <div className="flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 rounded-lg border border-emerald-100 dark:border-emerald-500/20 text-[10px] font-bold">
                                        <span className="relative flex h-2 w-2">
                                          <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                          <span className="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                                        </span>
                                        متصل (Live)
                                    </div>
                                </div>

                                <div className="space-y-5">
                                    {/* Uptime */}
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-2 text-slate-600 dark:text-slate-400">
                                            <Clock size={14} className="text-primary-500" />
                                            <span className="text-xs font-bold">زمن التشغيل (Uptime):</span>
                                        </div>
                                        <span className="text-xs font-semibold text-slate-800 dark:text-slate-200 dir-ltr">{serverMetrics.uptime}</span>
                                    </div>

                                    {/* CPU */}
                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <div className="flex items-center gap-2 text-slate-600 dark:text-slate-400">
                                                <Cpu size={14} className="text-blue-500" />
                                                <span className="text-xs font-bold">استهلاك المعالج (CPU):</span>
                                            </div>
                                            <span className="text-xs font-bold text-slate-800 dark:text-slate-200">{serverMetrics.cpu}%</span>
                                        </div>
                                        <div className="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2.5 overflow-hidden">
                                            <div className="bg-blue-500 h-2.5 rounded-full transition-all duration-1000" style={{ width: `${serverMetrics.cpu === 'N/A' ? 0 : Math.min(100, parseFloat(serverMetrics.cpu))}%` }}></div>
                                        </div>
                                    </div>

                                    {/* RAM */}
                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <div className="flex items-center gap-2 text-slate-600 dark:text-slate-400">
                                                <MemoryStick size={14} className="text-purple-500" />
                                                <span className="text-xs font-bold">استهلاك الذاكرة (RAM):</span>
                                            </div>
                                            <span className="text-xs font-bold text-slate-800 dark:text-slate-200">{serverMetrics.ram}%</span>
                                        </div>
                                        <div className="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2.5 overflow-hidden">
                                            <div className="bg-purple-500 h-2.5 rounded-full transition-all duration-1000" style={{ width: `${serverMetrics.ram === 'N/A' ? 0 : Math.min(100, parseFloat(serverMetrics.ram))}%` }}></div>
                                        </div>
                                    </div>

                                    {/* Storage */}
                                    <div className="space-y-2 pt-1 border-t border-slate-100 dark:border-slate-800">
                                        <div className="flex items-center justify-between">
                                            <div className="flex items-center gap-2 text-slate-600 dark:text-slate-400">
                                                <HardDrive size={14} className={serverMetrics.storage.status === 'danger' ? 'text-red-500' : (serverMetrics.storage.status === 'warning' ? 'text-amber-500' : 'text-emerald-500')} />
                                                <span className="text-xs font-bold">حالة التخزين (Storage):</span>
                                            </div>
                                            <span className={`text-xs font-bold ${serverMetrics.storage.status === 'danger' ? 'text-red-600 dark:text-red-400' : 'text-slate-800 dark:text-slate-200'}`}>
                                                {serverMetrics.storage.used_percent}% ({serverMetrics.storage.used_gb} GB / {serverMetrics.storage.total_gb} GB)
                                            </span>
                                        </div>
                                        <div className="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2.5 overflow-hidden">
                                            <div className={`h-2.5 rounded-full transition-all duration-1000 ${serverMetrics.storage.status === 'danger' ? 'bg-red-500' : (serverMetrics.storage.status === 'warning' ? 'bg-amber-500' : 'bg-emerald-500')}`} style={{ width: `${Math.min(100, serverMetrics.storage.used_percent)}%` }}></div>
                                        </div>
                                        {serverMetrics.storage.status === 'danger' && (
                                            <p className="text-[10px] text-red-500 font-semibold pt-1">⚠️ مساحة التخزين على وشك النفاذ. يُرجى مراجعة الخادم لتجنب توقف النظام.</p>
                                        )}
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Recent Activities & Branch Overview */}
                    <div className="lg:col-span-2 space-y-6">
                        {/* Branch Performance Comparison */}
                        {branchOverview && branchOverview.length > 0 && (
                            <div className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-3xl p-6 shadow-[0_8px_30px_rgb(0,0,0,0.015)] space-y-4">
                                <div className="flex items-center justify-between border-b border-slate-100/80 dark:border-slate-800/60 pb-3">
                                    <div className="flex items-center gap-2">
                                        <Building2 size={18} className="text-primary-500" />
                                        <h3 className="font-black text-slate-800 dark:text-white text-sm sm:text-base">مقارنة أداء الفروع اليوم</h3>
                                    </div>
                                    <span className="text-xs font-bold text-slate-400">{branchOverview.length} فرع</span>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-right text-xs">
                                        <thead>
                                            <tr className="text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-800">
                                                <th className="pb-2.5 font-bold">الفرع</th>
                                                <th className="pb-2.5 font-bold text-center">الحالة</th>
                                                <th className="pb-2.5 font-bold text-center">الطلاب</th>
                                                <th className="pb-2.5 font-bold text-center">المعلمين</th>
                                                <th className="pb-2.5 font-bold text-center">الموظفين</th>
                                                <th className="pb-2.5 font-bold text-center">حضور الموظفين اليوم</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                            {branchOverview.map((branch) => (
                                                <tr key={branch.id} className="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                                    <td className="py-3 font-bold text-slate-800 dark:text-white">{branch.name}</td>
                                                    <td className="py-3 text-center">
                                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${branch.is_active ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400' : 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400'}`}>
                                                            {branch.is_active ? 'نشط' : 'موقوف'}
                                                        </span>
                                                    </td>
                                                    <td className="py-3 text-center font-mono font-bold text-slate-700 dark:text-slate-300">{branch.students_count}</td>
                                                    <td className="py-3 text-center font-mono font-bold text-slate-700 dark:text-slate-300">{branch.teachers_count}</td>
                                                    <td className="py-3 text-center font-mono font-bold text-slate-700 dark:text-slate-300">{branch.employees_count}</td>
                                                    <td className="py-3">
                                                        <div className="flex items-center justify-center gap-2">
                                                            <div className="w-20 bg-slate-100 dark:bg-slate-800 h-2 rounded-full overflow-hidden">
                                                                <div className="bg-primary-500 h-full rounded-full" style={{ width: `${Math.min(100, branch.today_attendance_rate || 0)}%` }} />
                                                            </div>
                                                            <span className="font-mono font-black text-[11px] text-slate-700 dark:text-slate-200">{branch.today_attendance_rate}%</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}

                        <div className="bg-white dark:bg-slate-900/60 border border-slate-100 dark:border-slate-800/80 rounded-3xl p-6 shadow-[0_8px_30px_rgb(0,0,0,0.015)] space-y-5">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-100/80 dark:border-slate-800/60 pb-4">
                                <div className="flex items-center gap-2">
                                    <Activity size={18} className="text-primary-500" />
                                    <h3 className="font-black text-slate-800 dark:text-white text-sm sm:text-base">نشاط النظام الشامل</h3>
                                </div>

                                <div className="relative flex items-center gap-1 bg-slate-50 dark:bg-slate-950/80 p-1 border border-slate-100 dark:border-slate-800/80 rounded-2xl w-fit select-none font-sans">
                                    {[
                                        { key: 'all', label: 'الكل' },
                                        { key: 'success', label: 'نجاح' },
                                        { key: 'info', label: 'تغييرات' },
                                        { key: 'warning', label: 'تنبيهات' }
                                    ].map(preset => (
                                        <button
                                            key={preset.key}
                                            onClick={() => setActivityFilter(preset.key)}
                                            className={`px-3 py-1.5 rounded-xl text-xs font-black transition-all duration-200 cursor-pointer ${
                                                activityFilter === preset.key
                                                    ? 'bg-primary-500 text-white shadow-sm font-bold'
                                                    : 'text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-white/50 dark:hover:bg-slate-900/30'
                                            }`}>
                                            {preset.label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            
                            <div className="p-2 relative min-h-[150px]">
                                <div className="absolute right-9 top-4 bottom-4 w-0.5 bg-slate-100 dark:bg-slate-800/60" />
                                
                                {filteredActivities.length === 0 ? (
                                    <div className="text-center py-12 text-slate-400 dark:text-slate-500">
                                        <Clock size={32} className="mx-auto mb-2 opacity-30 animate-pulse" />
                                        <p className="font-bold">لا توجد نشاطات مسجلة مؤخراً</p>
                                    </div>
                                ) : (
                                    <div className="space-y-6">
                                        {filteredActivities.map((activity, index) => (
                                            <div key={index} className="relative pl-2 pr-10 group animate-fade-in">
                                                <div className={`absolute right-[30px] top-4 w-3.5 h-3.5 rounded-full border-2 border-white dark:border-slate-900 z-10 transition-transform duration-300 group-hover:scale-125 ${getActivityColor(activity.type)}`} />
                                                
                                                <div className="bg-slate-50/30 hover:bg-slate-50/70 border border-slate-100/80 dark:bg-slate-900/30 dark:hover:bg-slate-900/50 dark:border-slate-800/40 p-4 rounded-2xl transition-all duration-250 hover:shadow-sm">
                                                    <p className="text-xs sm:text-sm text-slate-700 dark:text-slate-300 font-bold leading-relaxed">{activity.text}</p>
                                                    <span className="text-[10px] text-slate-400 dark:text-slate-500 mt-2 flex items-center gap-1.5 font-bold font-sans">
                                                        <Clock size={11} /> {activity.time}
                                                    </span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
