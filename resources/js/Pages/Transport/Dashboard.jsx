import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { Bus, Layers, Users, ClipboardList, AlertTriangle, ArrowLeft, CheckCircle2, Clock } from 'lucide-react';

export default function TransportDashboard({
    branchId,
    branches = [],
    canSwitchBranches = false,
    kpis = {},
    todayTripsSummary = {},
    expiringVehicles = [],
    expiringDrivers = [],
    recentTrips = [],
}) {
    const handleBranchChange = (val) => {
        router.get(route('transport.dashboard'), { branch_id: val }, { preserveState: false });
    };

    const statusBadge = (status) => {
        const map = {
            scheduled: { label: 'مجدولة', cls: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700' },
            in_progress: { label: 'جارية', cls: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800' },
            completed: { label: 'مكتملة', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' },
            cancelled: { label: 'ملغاة', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800' },
        };
        const cfg = map[status] || map.scheduled;
        return <span className={`inline-flex items-center px-2 py-0.5 text-xs font-semibold rounded border ${cfg.cls}`}>{cfg.label}</span>;
    };

    const formatDate = (val) => (val ? String(val).slice(0, 10) : '—');

    return (
        <AdminLayout activeMenu="لوحة النقل">
            <Head title="لوحة النقل والمواصلات" />

            <div className="space-y-5">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Bus size={20} className="text-primary-600" />
                            لوحة النقل والمواصلات
                        </h1>
                        <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            ملخص الحافلات والمسارات والاشتراكات ورحلات اليوم
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[180px]"
                                value={branchId || ''}
                                onChange={handleBranchChange}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <Link
                            href={route('transport.trips.index')}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white transition-colors"
                        >
                            <ClipboardList size={15} />
                            إدارة الرحلات
                        </Link>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">الحافلات النشطة</span>
                            <Bus size={18} className="text-primary-600" />
                        </div>
                        <p className="text-2xl font-bold text-slate-900 dark:text-white mt-2 tabular-nums">
                            {kpis.activeVehicles ?? 0}
                            <span className="text-sm font-normal text-slate-400"> / {kpis.totalVehicles ?? 0}</span>
                        </p>
                        <Link href={route('transport.vehicles.index')} className="text-xs text-primary-600 hover:underline mt-2 inline-block">
                            عرض الأسطول
                        </Link>
                    </div>

                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">المسارات النشطة</span>
                            <Layers size={18} className="text-indigo-600" />
                        </div>
                        <p className="text-2xl font-bold text-slate-900 dark:text-white mt-2 tabular-nums">
                            {kpis.routesCount ?? 0}
                        </p>
                        <Link href={route('transport.routes.index')} className="text-xs text-primary-600 hover:underline mt-2 inline-block">
                            إدارة المسارات
                        </Link>
                    </div>

                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">الاشتراكات النشطة</span>
                            <Users size={18} className="text-emerald-600" />
                        </div>
                        <p className="text-2xl font-bold text-slate-900 dark:text-white mt-2 tabular-nums">
                            {kpis.activeSubscriptions ?? 0}
                            <span className="text-sm font-normal text-slate-400"> / {kpis.totalCapacity ?? 0}</span>
                        </p>
                        <p className="text-xs text-slate-500 dark:text-slate-400 mt-2 tabular-nums">
                            نسبة الإشغال: <strong className="text-slate-800 dark:text-slate-200">{kpis.occupancyPercent ?? 0}%</strong>
                        </p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">رحلات اليوم</span>
                            <ClipboardList size={18} className="text-amber-600" />
                        </div>
                        <p className="text-2xl font-bold text-slate-900 dark:text-white mt-2 tabular-nums">
                            {todayTripsSummary.total ?? 0}
                        </p>
                        <div className="flex items-center gap-3 text-xs text-slate-500 mt-2 tabular-nums">
                            <span className="inline-flex items-center gap-1"><Clock size={12} /> {todayTripsSummary.scheduled ?? 0}</span>
                            <span className="inline-flex items-center gap-1 text-sky-600">{todayTripsSummary.in_progress ?? 0} جارية</span>
                            <span className="inline-flex items-center gap-1 text-emerald-600"><CheckCircle2 size={12} /> {todayTripsSummary.completed ?? 0}</span>
                        </div>
                    </div>
                </div>

                {/* Recent Trips & Expiring Licenses */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <div className="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60">
                            <h2 className="text-sm font-bold text-slate-800 dark:text-slate-100">أحدث الرحلات</h2>
                            <Link href={route('transport.trips.index')} className="text-xs font-semibold text-primary-600 hover:underline inline-flex items-center gap-1">
                                عرض الكل <ArrowLeft size={13} />
                            </Link>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/40 text-xs text-slate-600 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700/80">
                                    <tr>
                                        <th className="px-4 py-2.5 font-semibold">التاريخ</th>
                                        <th className="px-4 py-2.5 font-semibold">المسار</th>
                                        <th className="px-4 py-2.5 font-semibold">الفترة</th>
                                        <th className="px-4 py-2.5 font-semibold">الحافلة</th>
                                        <th className="px-4 py-2.5 font-semibold">الركاب</th>
                                        <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {recentTrips.length === 0 ? (
                                        <tr>
                                            <td colSpan={6} className="px-4 py-8 text-center text-sm text-slate-400">
                                                لا توجد رحلات مسجلة بعد
                                            </td>
                                        </tr>
                                    ) : recentTrips.map((trip) => (
                                        <tr key={trip.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5 tabular-nums text-slate-700 dark:text-slate-300">{formatDate(trip.trip_date)}</td>
                                            <td className="px-4 py-2.5 font-semibold text-slate-900 dark:text-slate-100">
                                                <Link href={route('transport.trips.show', trip.id)} className="hover:text-primary-600">
                                                    {trip.route?.name || '—'}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-600 dark:text-slate-400">
                                                {trip.period === 'morning' ? 'صباحي' : 'مسائي'}
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-600 dark:text-slate-400 tabular-nums">
                                                {trip.vehicle?.bus_number || '—'}
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-700 dark:text-slate-300 tabular-nums">
                                                {trip.dropped_count ?? 0} / {trip.attendances_count ?? 0}
                                            </td>
                                            <td className="px-4 py-2.5">{statusBadge(trip.status)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                        <div className="flex items-center gap-2 px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60">
                            <AlertTriangle size={15} className="text-amber-600" />
                            <h2 className="text-sm font-bold text-slate-800 dark:text-slate-100">تنبيهات انتهاء الوثائق (30 يوماً)</h2>
                        </div>
                        <div className="p-4 space-y-3">
                            {expiringVehicles.length === 0 && expiringDrivers.length === 0 ? (
                                <p className="text-sm text-slate-400 text-center py-6">لا توجد وثائق قريبة من الانتهاء</p>
                            ) : (
                                <>
                                    {expiringVehicles.map((v) => (
                                        <div key={`v-${v.id}`} className="p-2.5 rounded-md border border-amber-200 dark:border-amber-800/60 bg-amber-50/50 dark:bg-amber-950/20 text-xs">
                                            <p className="font-bold text-slate-800 dark:text-slate-100">حافلة {v.bus_number} ({v.plate_number})</p>
                                            <p className="text-slate-600 dark:text-slate-400 mt-1 tabular-nums">
                                                الكرت: {formatDate(v.card_expiry_date)} | الرخصة: {formatDate(v.license_expiry_date)} | التأمين: {formatDate(v.insurance_expiry_date)}
                                            </p>
                                        </div>
                                    ))}
                                    {expiringDrivers.map((d) => (
                                        <div key={`d-${d.id}`} className="p-2.5 rounded-md border border-rose-200 dark:border-rose-800/60 bg-rose-50/50 dark:bg-rose-950/20 text-xs">
                                            <p className="font-bold text-slate-800 dark:text-slate-100">السائق: {d.employee?.user?.name || `#${d.id}`}</p>
                                            <p className="text-slate-600 dark:text-slate-400 mt-1 tabular-nums">
                                                انتهاء رخصة القيادة: {formatDate(d.license_expiry_date)}
                                            </p>
                                        </div>
                                    ))}
                                </>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
