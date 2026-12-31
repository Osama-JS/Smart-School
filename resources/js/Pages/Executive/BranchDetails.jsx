import React, { useState, useEffect } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    Building2, ArrowRight, Users, GraduationCap, Clock, UserCheck,
    MapPin, Phone, Mail, CheckCircle2, XCircle, Layers, FileText,
    ClipboardList, Activity, ShieldAlert, Trophy, Eye, ArrowLeft,
    Wallet, Bus, Stethoscope, Search, ChevronRight, ChevronLeft, RotateCcw
} from 'lucide-react';

export default function BranchDetails({
    branch,
    stats = {},
    finance = {},
    transport = {},
    clinic = {},
    employees = { data: [], current_page: 1, last_page: 1, per_page: 20, total: 0, from: 0, to: 0 },
    empSearch = '',
    divisions = [],
    pendingRequests = [],
    recentReports = [],
    recentActivities = [],
}) {
    const [activeTab, setActiveTab] = useState(empSearch ? 'employees' : 'divisions');
    const [empSearchInput, setEmpSearchInput] = useState(empSearch || '');

    useEffect(() => {
        setEmpSearchInput(empSearch || '');
    }, [empSearch]);

    const handleActivateBranch = (redirectTo = '/academic/students') => {
        router.post(route('executive.switch-branch'), {
            branch_id: branch.id,
            redirect_to: redirectTo,
        });
    };

    const visitEmployees = (overrides = {}) => {
        const params = {
            emp_search: empSearchInput.trim() || undefined,
            emp_page: 1,
            ...overrides,
        };
        if (!params.emp_search) delete params.emp_search;
        if (!params.emp_page || params.emp_page <= 1) delete params.emp_page;

        router.get(route('executive.branches.show', branch.id), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleEmpSearchSubmit = (e) => {
        e.preventDefault();
        setActiveTab('employees');
        visitEmployees({ emp_search: empSearchInput.trim(), emp_page: 1 });
    };

    const handleResetEmpSearch = () => {
        setEmpSearchInput('');
        visitEmployees({ emp_search: undefined, emp_page: 1 });
    };

    const empRows = employees?.data || [];
    const empCurrentPage = employees?.current_page || 1;
    const empLastPage = employees?.last_page || 1;
    const empTotal = employees?.total ?? empRows.length;
    const empFrom = employees?.from || 0;
    const empTo = employees?.to || 0;

    return (
        <AdminLayout activeMenu="إدارة فروع المدرسة">
            <Head title={`ملف الفرع — ${branch.name}`} />

            <div className="space-y-5 pb-10" dir="rtl">
                {/* Header */}
                <div className="rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 p-5">
                    <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div className="flex items-start gap-3.5">
                            <div className="w-12 h-12 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                <Building2 size={24} />
                            </div>
                            <div>
                                <div className="flex items-center gap-2 flex-wrap">
                                    <h1 className="text-xl font-bold text-slate-900 dark:text-white">{branch.name}</h1>
                                    {branch.is_active ? (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-emerald-200 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-300 text-[11px] font-bold">
                                            <CheckCircle2 size={12} /> فرع نشط
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-rose-200 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:border-rose-800 dark:text-rose-300 text-[11px] font-bold">
                                            <XCircle size={12} /> فرع متوقف
                                        </span>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-3.5 mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                                    {branch.address && (
                                        <span className="flex items-center gap-1"><MapPin size={13} /> {branch.address}</span>
                                    )}
                                    {branch.phone && (
                                        <span className="flex items-center gap-1 tabular-nums" dir="ltr"><Phone size={13} /> {branch.phone}</span>
                                    )}
                                    {branch.academic_year && (
                                        <span>العام النشط: <strong className="text-slate-700 dark:text-slate-200">{branch.academic_year}</strong> {branch.active_semester ? `(${branch.active_semester})` : ''}</span>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Link
                                href={route('executive.dashboard')}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                            >
                                <ArrowRight size={14} />
                                لوحة رئيس مجلس الإدارة
                            </Link>
                            <button
                                type="button"
                                onClick={() => handleActivateBranch('/hr/employees')}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                            >
                                <span>تفعيل وإدارة هذا الفرع بالكامل</span>
                                <ArrowLeft size={14} />
                            </button>
                        </div>
                    </div>

                    {/* Manager Strip + Quick Operational Entry */}
                    <div className="mt-4 pt-4 border-t border-slate-200/80 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 text-xs">
                            <span className="font-bold text-slate-500">مدير الفرع:</span>
                            {branch.manager ? (
                                <span className="font-bold text-slate-900 dark:text-white flex items-center gap-3 flex-wrap">
                                    <span>{branch.manager.name}</span>
                                    {branch.manager.phone && <span className="text-slate-500 tabular-nums font-medium" dir="ltr">{branch.manager.phone}</span>}
                                    {branch.manager.email && <span className="text-slate-500 font-medium flex items-center gap-1"><Mail size={12} /> {branch.manager.email}</span>}
                                </span>
                            ) : (
                                <span className="text-amber-600 font-bold">لم يتم تعيين مدير لهذا الفرع</span>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                            <button type="button" onClick={() => handleActivateBranch('/academic/students')} className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-sky-50 hover:border-sky-200 text-sky-700 dark:text-sky-300 text-xs font-bold transition-colors">الطلاب</button>
                            <button type="button" onClick={() => handleActivateBranch('/hr/employees')} className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-indigo-50 hover:border-indigo-200 text-indigo-700 dark:text-indigo-300 text-xs font-bold transition-colors">الموظفون</button>
                            <button type="button" onClick={() => handleActivateBranch('/hr/attendance')} className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-emerald-50 hover:border-emerald-200 text-emerald-700 dark:text-emerald-300 text-xs font-bold transition-colors">الحضور</button>
                            <button type="button" onClick={() => handleActivateBranch('/hr/requests')} className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-amber-50 hover:border-amber-200 text-amber-700 dark:text-amber-300 text-xs font-bold transition-colors">الطلبات</button>
                            <button type="button" onClick={() => handleActivateBranch('/academic/monthly-grades')} className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-purple-50 hover:border-purple-200 text-purple-700 dark:text-purple-300 text-xs font-bold transition-colors">الدرجات</button>
                            <button type="button" onClick={() => handleActivateBranch('/finance')} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/30 hover:bg-emerald-100 text-emerald-700 dark:text-emerald-300 text-xs font-bold transition-colors">
                                <Wallet size={12} /> المالية
                            </button>
                            <button type="button" onClick={() => handleActivateBranch('/transport')} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/30 hover:bg-sky-100 text-sky-700 dark:text-sky-300 text-xs font-bold transition-colors">
                                <Bus size={12} /> النقل
                            </button>
                            <button type="button" onClick={() => handleActivateBranch('/clinic')} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 hover:bg-rose-100 text-rose-700 dark:text-rose-300 text-xs font-bold transition-colors">
                                <Stethoscope size={12} /> العيادة
                            </button>
                        </div>
                    </div>
                </div>

                {/* Branch KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
                    {[
                        { label: 'الطلاب', val: stats.students_count ?? 0, icon: GraduationCap, color: 'text-sky-600' },
                        { label: 'الشعب', val: stats.divisions_count ?? 0, icon: Layers, color: 'text-indigo-600' },
                        { label: 'الموظفون / المعلمون', val: `${stats.employees_count ?? 0} / ${stats.teachers_count ?? 0}`, icon: Users, color: 'text-emerald-600' },
                        { label: 'حضور الطلاب اليوم', val: `${stats.student_attendance_rate ?? 0}%`, icon: UserCheck, color: 'text-green-600' },
                        { label: 'حضور الموظفين اليوم', val: `${stats.employee_attendance_rate ?? 0}%`, icon: Clock, color: 'text-amber-600' },
                        { label: 'طلبات معلقة', val: (stats.pending_requests_count ?? 0) + (stats.pending_leaves_count ?? 0), icon: ClipboardList, color: 'text-rose-600' },
                    ].map((k, i) => {
                        const Icon = k.icon;
                        return (
                            <div key={i} className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4">
                                <div className="flex items-center justify-between mb-1.5">
                                    <span className="text-[11px] font-bold text-slate-500 dark:text-slate-400">{k.label}</span>
                                    <Icon size={15} className={k.color} />
                                </div>
                                <div className="text-lg font-bold text-slate-900 dark:text-white tabular-nums">{k.val}</div>
                            </div>
                        );
                    })}
                </div>

                {/* Sector Summaries: Finance, Transport, Clinic */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    {/* Finance Summary */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 space-y-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Wallet size={16} className="text-emerald-600" />
                                <h3 className="text-xs font-bold text-slate-900 dark:text-white">الملخص المالي للفرع</h3>
                            </div>
                            <button
                                type="button"
                                onClick={() => handleActivateBranch('/finance')}
                                className="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline"
                            >
                                فتح المالية
                            </button>
                        </div>
                        <div className="grid grid-cols-2 gap-2 text-xs">
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <div className="text-[11px] text-slate-500">إجمالي الفواتير</div>
                                <div className="font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{Number(finance.total_billed ?? 0).toLocaleString('en-US')}</div>
                            </div>
                            <div className="p-2.5 rounded-md bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/70 dark:border-emerald-800/70">
                                <div className="text-[11px] text-emerald-700 dark:text-emerald-300">المحصّل ({Number(finance.collection_rate ?? 0).toFixed(1)}%)</div>
                                <div className="font-bold text-emerald-800 dark:text-emerald-200 tabular-nums mt-0.5">{Number(finance.total_collected ?? 0).toLocaleString('en-US')}</div>
                            </div>
                            <div className="p-2.5 rounded-md bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70 dark:border-amber-800/70">
                                <div className="text-[11px] text-amber-700 dark:text-amber-300">المتبقي</div>
                                <div className="font-bold text-amber-800 dark:text-amber-200 tabular-nums mt-0.5">{Number(finance.total_remaining ?? 0).toLocaleString('en-US')}</div>
                            </div>
                            <div className="p-2.5 rounded-md bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-800/70">
                                <div className="text-[11px] text-rose-700 dark:text-rose-300">المتأخر</div>
                                <div className="font-bold text-rose-800 dark:text-rose-200 tabular-nums mt-0.5">{Number(finance.total_overdue ?? 0).toLocaleString('en-US')}</div>
                            </div>
                        </div>
                        <div className="flex items-center justify-between text-[11px] pt-2 border-t border-slate-100 dark:border-slate-800 text-slate-600 dark:text-slate-400">
                            <span>الطلاب المحجوبون: <strong className="text-rose-600 tabular-nums">{finance.blocked_students_count ?? 0}</strong></span>
                            <span>تحويلات/خصومات معلقة: <strong className="tabular-nums">{(finance.pending_transfers_count ?? 0) + (finance.pending_discounts_count ?? 0)}</strong></span>
                        </div>
                    </div>

                    {/* Transport Summary */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 space-y-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Bus size={16} className="text-sky-600" />
                                <h3 className="text-xs font-bold text-slate-900 dark:text-white">ملخص النقل والمواصلات</h3>
                            </div>
                            <button
                                type="button"
                                onClick={() => handleActivateBranch('/transport')}
                                className="text-[11px] font-bold text-sky-700 dark:text-sky-400 hover:underline"
                            >
                                فتح النقل
                            </button>
                        </div>
                        <div className="grid grid-cols-2 gap-2 text-xs">
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <div className="text-[11px] text-slate-500">الحافلات النشطة</div>
                                <div className="font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{transport.active_vehicles ?? 0} <span className="text-[10px] font-normal text-slate-400">(سعة {transport.total_capacity ?? 0})</span></div>
                            </div>
                            <div className="p-2.5 rounded-md bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/70 dark:border-sky-800/70">
                                <div className="text-[11px] text-sky-700 dark:text-sky-300">المشتركون ({Number(transport.occupancy_rate ?? 0).toFixed(1)}%)</div>
                                <div className="font-bold text-sky-800 dark:text-sky-200 tabular-nums mt-0.5">{transport.subscribers ?? 0}</div>
                            </div>
                            <div className="p-2.5 rounded-md bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/70 dark:border-emerald-800/70">
                                <div className="text-[11px] text-emerald-700 dark:text-emerald-300">رحلات اليوم</div>
                                <div className="font-bold text-emerald-800 dark:text-emerald-200 tabular-nums mt-0.5">{transport.today_trips ?? 0}</div>
                            </div>
                            <div className={`p-2.5 rounded-md border ${
                                (transport.expired_docs_total ?? 0) > 0
                                    ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800'
                                    : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/70 dark:border-slate-700/70'
                            }`}>
                                <div className={`text-[11px] ${(transport.expired_docs_total ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500'}`}>وثائق منتهية</div>
                                <div className={`font-bold tabular-nums mt-0.5 ${(transport.expired_docs_total ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`}>{transport.expired_docs_total ?? 0}</div>
                            </div>
                        </div>
                        <div className="flex items-center justify-between text-[11px] pt-2 border-t border-slate-100 dark:border-slate-800 text-slate-600 dark:text-slate-400">
                            <span>وثائق حافلات منتهية: <strong className="tabular-nums">{transport.expired_vehicle_docs ?? 0}</strong></span>
                            <span>رخص سائقين منتهية: <strong className="tabular-nums">{transport.expired_driver_licenses ?? 0}</strong></span>
                        </div>
                    </div>

                    {/* Clinic Summary */}
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 space-y-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Stethoscope size={16} className="text-rose-600" />
                                <h3 className="text-xs font-bold text-slate-900 dark:text-white">ملخص العيادة المدرسية</h3>
                            </div>
                            <button
                                type="button"
                                onClick={() => handleActivateBranch('/clinic')}
                                className="text-[11px] font-bold text-rose-700 dark:text-rose-400 hover:underline"
                            >
                                فتح العيادة
                            </button>
                        </div>
                        <div className="grid grid-cols-2 gap-2 text-xs">
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <div className="text-[11px] text-slate-500">زيارات اليوم</div>
                                <div className="font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{clinic.today_visits ?? 0}</div>
                            </div>
                            <div className="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                <div className="text-[11px] text-slate-500">زيارات الشهر</div>
                                <div className="font-bold text-slate-900 dark:text-white tabular-nums mt-0.5">{clinic.month_visits ?? 0}</div>
                            </div>
                            <div className={`p-2.5 rounded-md border ${
                                (clinic.month_emergencies ?? 0) > 0
                                    ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800'
                                    : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200/70 dark:border-slate-700/70'
                            }`}>
                                <div className={`text-[11px] ${(clinic.month_emergencies ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500'}`}>حالات طارئة</div>
                                <div className={`font-bold tabular-nums mt-0.5 ${(clinic.month_emergencies ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white'}`}>{clinic.month_emergencies ?? 0}</div>
                            </div>
                            <div className="p-2.5 rounded-md bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70 dark:border-amber-800/70">
                                <div className="text-[11px] text-amber-700 dark:text-amber-300">إرسال للمنزل</div>
                                <div className="font-bold text-amber-800 dark:text-amber-200 tabular-nums mt-0.5">{clinic.month_sent_home ?? 0}</div>
                            </div>
                        </div>
                        <div className="flex items-center justify-between text-[11px] pt-2 border-t border-slate-100 dark:border-slate-800 text-slate-600 dark:text-slate-400">
                            <span>عائدون للصف: <strong className="text-emerald-600 tabular-nums">{clinic.month_returned_to_class ?? 0}</strong></span>
                            <span>النطاق: الشهر الحالي</span>
                        </div>
                    </div>
                </div>

                {/* Monthly Oversight Strip */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 flex items-center gap-3">
                        <Eye size={18} className="text-emerald-600" />
                        <div>
                            <div className="text-xs font-bold text-slate-500">الزيارات الصفية (هذا الشهر)</div>
                            <div className="text-base font-bold text-slate-900 dark:text-white tabular-nums">{stats.classroom_visits_month ?? 0}</div>
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 flex items-center gap-3">
                        <Trophy size={18} className="text-amber-500" />
                        <div>
                            <div className="text-xs font-bold text-slate-500">إنجازات الطلاب (هذا الشهر)</div>
                            <div className="text-base font-bold text-slate-900 dark:text-white tabular-nums">{stats.achievements_month ?? 0}</div>
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 flex items-center gap-3">
                        <ShieldAlert size={18} className="text-rose-500" />
                        <div>
                            <div className="text-xs font-bold text-slate-500">المخالفات السلوكية (هذا الشهر)</div>
                            <div className="text-base font-bold text-slate-900 dark:text-white tabular-nums">{stats.violations_month ?? 0}</div>
                        </div>
                    </div>
                </div>

                {/* Tabs Section */}
                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                    <div className="px-4 pt-2 border-b border-slate-200 dark:border-slate-700/80 flex overflow-x-auto sm:flex-wrap gap-1 whitespace-nowrap bg-slate-50/70 dark:bg-slate-800/30">
                        {[
                            { id: 'divisions', label: `الصفوف والشعب (${divisions.length})`, icon: Layers },
                            { id: 'employees', label: `الكادر والموظفون (${stats.employees_count ?? empTotal})`, icon: Users },
                            { id: 'requests', label: `الطلبات والتقارير (${pendingRequests.length + recentReports.length})`, icon: FileText },
                            { id: 'activities', label: 'سجل النشاطات', icon: Activity },
                        ].map((tab) => {
                            const Icon = tab.icon;
                            const active = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`inline-flex items-center gap-1.5 px-3.5 py-2.5 text-xs font-bold border-b-2 transition-colors shrink-0 ${
                                        active
                                            ? 'border-emerald-600 text-emerald-700 dark:text-emerald-400 bg-white dark:bg-slate-900 rounded-t-md'
                                            : 'border-transparent text-slate-500 hover:text-slate-700'
                                    }`}
                                >
                                    <Icon size={14} />
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="p-5">
                        {activeTab === 'divisions' && (
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                {divisions.map((d) => (
                                    <div key={d.id} className="p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/30">
                                        <div className="text-[11px] font-bold text-slate-500">{d.grade_name}</div>
                                        <div className="text-sm font-bold text-slate-900 dark:text-white mt-0.5">{d.name}</div>
                                        <div className="text-xs font-bold text-emerald-600 mt-1.5 tabular-nums">{d.students_count} طالب نشط</div>
                                    </div>
                                ))}
                                {divisions.length === 0 && (
                                    <p className="col-span-full text-center py-8 text-xs font-bold text-slate-400">لا توجد شعب مسجلة في هذا الفرع.</p>
                                )}
                            </div>
                        )}

                        {activeTab === 'employees' && (
                            <div className="space-y-4">
                                <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
                                    <form onSubmit={handleEmpSearchSubmit} className="flex items-center gap-2 flex-1 max-w-md">
                                        <div className="relative flex-1">
                                            <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                            <input
                                                type="text"
                                                value={empSearchInput}
                                                onChange={(e) => setEmpSearchInput(e.target.value)}
                                                placeholder="بحث بالاسم أو الهاتف أو القسم أو الدور..."
                                                className="w-full pr-9 pl-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs focus:border-emerald-500 focus:ring-emerald-500"
                                            />
                                        </div>
                                        <button
                                            type="submit"
                                            className="px-3.5 py-1.5 rounded-md bg-slate-800 dark:bg-slate-700 hover:bg-slate-900 text-white text-xs font-bold"
                                        >
                                            بحث
                                        </button>
                                        {empSearch && (
                                            <button
                                                type="button"
                                                onClick={handleResetEmpSearch}
                                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800"
                                            >
                                                <RotateCcw size={12} />
                                                مسح
                                            </button>
                                        )}
                                    </form>

                                    <button
                                        type="button"
                                        onClick={() => handleActivateBranch('/hr/employees')}
                                        className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold hover:bg-emerald-100 transition-colors shrink-0"
                                    >
                                        <span>فتح قائمة موظفي الفرع الكاملة</span>
                                        <ArrowLeft size={13} />
                                    </button>
                                </div>

                                <div className="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700/80">
                                    <table className="w-full text-right text-xs">
                                        <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold border-b border-slate-200 dark:border-slate-700/80">
                                            <tr>
                                                <th className="px-4 py-2.5">الاسم</th>
                                                <th className="px-4 py-2.5">الدور الوظيفي</th>
                                                <th className="px-4 py-2.5">القسم</th>
                                                <th className="px-4 py-2.5">الدرجة</th>
                                                <th className="px-4 py-2.5">الهاتف</th>
                                                <th className="px-4 py-2.5 text-center">الحالة</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {empRows.map((e) => (
                                                <tr key={e.id} className="hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                                                    <td className="px-4 py-2.5 font-bold text-slate-900 dark:text-white">{e.name}</td>
                                                    <td className="px-4 py-2.5 text-slate-600 dark:text-slate-300">{e.role}</td>
                                                    <td className="px-4 py-2.5 text-slate-500">{e.department}</td>
                                                    <td className="px-4 py-2.5 text-slate-500">{e.job_grade}</td>
                                                    <td className="px-4 py-2.5 tabular-nums text-slate-500" dir="ltr">{e.phone}</td>
                                                    <td className="px-4 py-2.5 text-center">
                                                        <span className={`px-2 py-0.5 rounded border text-[11px] font-bold ${
                                                            e.is_active
                                                                ? 'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-300'
                                                                : 'bg-rose-50 border-rose-200 text-rose-700 dark:bg-rose-950/40 dark:border-rose-800 dark:text-rose-300'
                                                        }`}>
                                                            {e.is_active ? 'نشط' : 'موقوف'}
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))}
                                            {empRows.length === 0 && (
                                                <tr>
                                                    <td colSpan={6} className="px-4 py-8 text-center text-slate-400 font-bold">
                                                        لا يوجد موظفون مطابقون للبحث.
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>

                                {empLastPage > 1 && (
                                    <div className="flex flex-wrap items-center justify-between gap-3 text-xs font-bold text-slate-500 pt-1">
                                        <span className="tabular-nums">
                                            عرض {empFrom} - {empTo} من أصل {empTotal}
                                        </span>
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                disabled={empCurrentPage <= 1}
                                                onClick={() => visitEmployees({ emp_page: Math.max(1, empCurrentPage - 1) })}
                                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 disabled:opacity-40 hover:bg-slate-50 dark:hover:bg-slate-800"
                                            >
                                                <ChevronRight size={14} />
                                                السابق
                                            </button>
                                            <span className="px-2 text-slate-700 dark:text-slate-200 tabular-nums">
                                                {empCurrentPage} / {empLastPage}
                                            </span>
                                            <button
                                                type="button"
                                                disabled={empCurrentPage >= empLastPage}
                                                onClick={() => visitEmployees({ emp_page: Math.min(empLastPage, empCurrentPage + 1) })}
                                                className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 disabled:opacity-40 hover:bg-slate-50 dark:hover:bg-slate-800"
                                            >
                                                التالي
                                                <ChevronLeft size={14} />
                                            </button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        {activeTab === 'requests' && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <h4 className="text-xs font-bold text-slate-600 dark:text-slate-300 mb-3">الطلبات الإدارية المعلقة</h4>
                                    <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {pendingRequests.map((r) => (
                                            <div key={r.id} className="py-2.5 flex items-center justify-between text-xs">
                                                <div>
                                                    <div className="font-bold text-slate-900 dark:text-white">{r.user_name}</div>
                                                    <div className="text-slate-500">{r.type} • {r.created_at}</div>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => handleActivateBranch('/hr/requests')}
                                                    className="px-2.5 py-1 rounded-md border border-amber-200 bg-amber-50 text-amber-800 font-bold"
                                                >
                                                    اعتماد
                                                </button>
                                            </div>
                                        ))}
                                        {pendingRequests.length === 0 && (
                                            <p className="py-6 text-center text-xs font-bold text-slate-400">لا توجد طلبات معلقة.</p>
                                        )}
                                    </div>
                                </div>
                                <div>
                                    <h4 className="text-xs font-bold text-slate-600 dark:text-slate-300 mb-3">أحدث التقارير المرفوعة</h4>
                                    <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {recentReports.map((rep) => (
                                            <div key={rep.id} className="py-2.5 flex items-center justify-between text-xs">
                                                <div>
                                                    <div className="font-bold text-slate-900 dark:text-white">{rep.template_name}</div>
                                                    <div className="text-slate-500">{rep.submitter} • {rep.created_at}</div>
                                                </div>
                                                <Link href={route('reports.show', rep.id)} className="px-2.5 py-1 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 font-bold text-slate-700 dark:text-slate-200">
                                                    عرض
                                                </Link>
                                            </div>
                                        ))}
                                        {recentReports.length === 0 && (
                                            <p className="py-6 text-center text-xs font-bold text-slate-400">لا توجد تقارير مرفوعة مؤخراً.</p>
                                        )}
                                    </div>
                                </div>
                            </div>
                        )}

                        {activeTab === 'activities' && (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {recentActivities.map((act) => (
                                    <div key={act.id} className="py-2.5 flex items-center justify-between text-xs">
                                        <span className="font-bold text-slate-700 dark:text-slate-200">{act.action} — <span className="text-slate-400 font-normal">{act.user}</span></span>
                                        <span className="text-slate-400">{act.time}</span>
                                    </div>
                                ))}
                                {recentActivities.length === 0 && (
                                    <p className="py-6 text-center text-xs font-bold text-slate-400">لا توجد نشاطات مسجلة مؤخراً لهذا الفرع.</p>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
