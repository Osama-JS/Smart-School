import React, { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    Building2, ArrowRight, Users, GraduationCap, Clock, UserCheck,
    MapPin, Phone, Mail, CheckCircle2, XCircle, Layers, FileText,
    ClipboardList, Activity, ShieldAlert, Trophy, Eye, ArrowLeft
} from 'lucide-react';

export default function BranchDetails({
    branch,
    stats = {},
    employees = [],
    divisions = [],
    pendingRequests = [],
    recentReports = [],
    recentActivities = [],
}) {
    const [activeTab, setActiveTab] = useState('divisions'); // 'divisions' | 'employees' | 'requests' | 'activities'

    const handleActivateBranch = (redirectTo = '/academic/students') => {
        router.post(route('executive.switch-branch'), {
            branch_id: branch.id,
            redirect_to: redirectTo,
        });
    };

    return (
        <AdminLayout activeMenu="إدارة فروع المدرسة">
            <Head title={`ملف الفرع — ${branch.name}`} />

            <div className="space-y-6 pb-10" dir="rtl">
                {/* Header */}
                <div className="rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6 shadow-sm">
                    <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div className="flex items-start gap-4">
                            <div className="w-14 h-14 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-700 text-white flex items-center justify-center shadow-lg shrink-0">
                                <Building2 size={28} />
                            </div>
                            <div>
                                <div className="flex items-center gap-2.5 flex-wrap">
                                    <h1 className="text-2xl font-black text-slate-900 dark:text-white">{branch.name}</h1>
                                    {branch.is_active ? (
                                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-black">
                                            <CheckCircle2 size={13} /> فرع نشط
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 text-xs font-black">
                                            <XCircle size={13} /> فرع متوقف
                                        </span>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-4 mt-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                    {branch.address && (
                                        <span className="flex items-center gap-1"><MapPin size={13} /> {branch.address}</span>
                                    )}
                                    {branch.phone && (
                                        <span className="flex items-center gap-1" dir="ltr"><Phone size={13} /> {branch.phone}</span>
                                    )}
                                    {branch.academic_year && (
                                        <span>العام النشط: <strong className="text-slate-700 dark:text-slate-200">{branch.academic_year}</strong> {branch.active_semester ? `(${branch.active_semester})` : ''}</span>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <Link
                                href={route('executive.dashboard')}
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-700 dark:text-slate-200 text-xs font-black transition-colors"
                            >
                                <ArrowRight size={15} />
                                لوحة رئيس مجلس الإدارة
                            </Link>
                            <button
                                type="button"
                                onClick={() => handleActivateBranch('/hr/employees')}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-md transition-colors"
                            >
                                <span>تفعيل وإدارة هذا الفرع بالكامل</span>
                                <ArrowLeft size={15} />
                            </button>
                        </div>
                    </div>

                    {/* Manager Strip + Quick Operational Entry */}
                    <div className="mt-5 pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-4">
                        <div className="flex items-center gap-3 text-xs">
                            <span className="font-bold text-slate-400">مدير الفرع:</span>
                            {branch.manager ? (
                                <span className="font-black text-slate-800 dark:text-white flex items-center gap-3">
                                    <span>{branch.manager.name}</span>
                                    {branch.manager.phone && <span className="text-slate-500 font-mono" dir="ltr">{branch.manager.phone}</span>}
                                    {branch.manager.email && <span className="text-slate-500 flex items-center gap-1"><Mail size={12} /> {branch.manager.email}</span>}
                                </span>
                            ) : (
                                <span className="text-amber-600 font-bold">لم يتم تعيين مدير لهذا الفرع</span>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <button type="button" onClick={() => handleActivateBranch('/academic/students')} className="px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 text-xs font-black">الطلاب</button>
                            <button type="button" onClick={() => handleActivateBranch('/hr/employees')} className="px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-black">الموظفون</button>
                            <button type="button" onClick={() => handleActivateBranch('/hr/attendance')} className="px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-black">الحضور</button>
                            <button type="button" onClick={() => handleActivateBranch('/hr/requests')} className="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 text-xs font-black">الطلبات</button>
                            <button type="button" onClick={() => handleActivateBranch('/academic/monthly-grades')} className="px-3 py-1.5 rounded-lg bg-purple-50 hover:bg-purple-100 text-purple-700 text-xs font-black">الدرجات</button>
                        </div>
                    </div>
                </div>

                {/* Branch KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4">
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
                            <div key={i} className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 shadow-sm">
                                <div className="flex items-center justify-between mb-2">
                                    <span className="text-[11px] font-bold text-slate-500">{k.label}</span>
                                    <Icon size={16} className={k.color} />
                                </div>
                                <div className="text-xl font-black text-slate-900 dark:text-white">{k.val}</div>
                            </div>
                        );
                    })}
                </div>

                {/* Monthly Oversight Strip */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex items-center gap-3">
                        <Eye size={20} className="text-emerald-600" />
                        <div>
                            <div className="text-xs font-bold text-slate-500">الزيارات الصفية (هذا الشهر)</div>
                            <div className="text-lg font-black text-slate-800 dark:text-white">{stats.classroom_visits_month ?? 0}</div>
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex items-center gap-3">
                        <Trophy size={20} className="text-amber-500" />
                        <div>
                            <div className="text-xs font-bold text-slate-500">إنجازات الطلاب (هذا الشهر)</div>
                            <div className="text-lg font-black text-slate-800 dark:text-white">{stats.achievements_month ?? 0}</div>
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex items-center gap-3">
                        <ShieldAlert size={20} className="text-rose-500" />
                        <div>
                            <div className="text-xs font-bold text-slate-500">المخالفات السلوكية (هذا الشهر)</div>
                            <div className="text-lg font-black text-slate-800 dark:text-white">{stats.violations_month ?? 0}</div>
                        </div>
                    </div>
                </div>

                {/* Tabs Section */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="px-4 sm:px-6 pt-4 border-b border-slate-100 dark:border-slate-800 flex overflow-x-auto sm:flex-wrap gap-2 whitespace-nowrap">
                        {[
                            { id: 'divisions', label: `الصفوف والشعب (${divisions.length})`, icon: Layers },
                            { id: 'employees', label: `الكادر والموظفون (${employees.length})`, icon: Users },
                            { id: 'requests', label: `الطلبات والتقارير (${pendingRequests.length + recentReports.length})`, icon: FileText },
                            { id: 'activities', label: 'سجل النشاطات', icon: Activity },
                        ].map((tab) => {
                            const Icon = tab.icon;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-xs font-black border-b-2 transition-colors shrink-0 ${
                                        activeTab === tab.id
                                            ? 'border-emerald-600 text-emerald-700 dark:text-emerald-400'
                                            : 'border-transparent text-slate-500 hover:text-slate-700'
                                    }`}
                                >
                                    <Icon size={15} />
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="p-6">
                        {activeTab === 'divisions' && (
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                {divisions.map((d) => (
                                    <div key={d.id} className="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30">
                                        <div className="text-xs font-bold text-slate-500">{d.grade_name}</div>
                                        <div className="text-sm font-black text-slate-800 dark:text-white mt-0.5">{d.name}</div>
                                        <div className="text-xs font-black text-emerald-600 mt-2">{d.students_count} طالب نشط</div>
                                    </div>
                                ))}
                                {divisions.length === 0 && (
                                    <p className="col-span-full text-center py-8 text-xs font-bold text-slate-400">لا توجد شعب مسجلة في هذا الفرع.</p>
                                )}
                            </div>
                        )}

                        {activeTab === 'employees' && (
                            <div className="overflow-x-auto">
                                <table className="w-full text-right text-xs">
                                    <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-black">
                                        <tr>
                                            <th className="px-4 py-3">الاسم</th>
                                            <th className="px-4 py-3">الدور الوظيفي</th>
                                            <th className="px-4 py-3">القسم</th>
                                            <th className="px-4 py-3">الهاتف</th>
                                            <th className="px-4 py-3 text-center">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {employees.map((e) => (
                                            <tr key={e.id}>
                                                <td className="px-4 py-3 font-black text-slate-800 dark:text-white">{e.name}</td>
                                                <td className="px-4 py-3 font-semibold text-slate-600 dark:text-slate-300">{e.role}</td>
                                                <td className="px-4 py-3 text-slate-500">{e.department}</td>
                                                <td className="px-4 py-3 font-mono text-slate-500" dir="ltr">{e.phone}</td>
                                                <td className="px-4 py-3 text-center">
                                                    <span className={`px-2 py-0.5 rounded-full text-[11px] font-black ${
                                                        e.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'
                                                    }`}>
                                                        {e.is_active ? 'نشط' : 'موقوف'}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {activeTab === 'requests' && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <h4 className="text-xs font-black text-slate-600 dark:text-slate-300 mb-3">الطلبات الإدارية المعلقة</h4>
                                    <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {pendingRequests.map((r) => (
                                            <div key={r.id} className="py-2.5 flex items-center justify-between text-xs">
                                                <div>
                                                    <div className="font-black text-slate-800 dark:text-white">{r.user_name}</div>
                                                    <div className="text-slate-500">{r.type} • {r.created_at}</div>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => handleActivateBranch('/hr/requests')}
                                                    className="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 font-black"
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
                                    <h4 className="text-xs font-black text-slate-600 dark:text-slate-300 mb-3">أحدث التقارير المرفوعة</h4>
                                    <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {recentReports.map((rep) => (
                                            <div key={rep.id} className="py-2.5 flex items-center justify-between text-xs">
                                                <div>
                                                    <div className="font-black text-slate-800 dark:text-white">{rep.template_name}</div>
                                                    <div className="text-slate-500">{rep.submitter} • {rep.created_at}</div>
                                                </div>
                                                <Link href={route('reports.show', rep.id)} className="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 font-black text-slate-700 dark:text-slate-200">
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
                                        <span className="font-bold text-slate-700 dark:text-slate-200">{act.action} — <span className="text-slate-400">{act.user}</span></span>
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
