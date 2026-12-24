import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import {
    Activity,
    Bus,
    ClipboardList,
    RefreshCw,
    Search,
    Eye,
    Printer,
    AlertTriangle,
    ShieldAlert,
    CheckCircle2,
    Clock,
} from 'lucide-react';

export default function TransportMonitoringIndex({
    tab = 'movements',
    movements = [],
    movementsStats = {},
    fleet = [],
    fleetStats = {},
    filters = {},
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [activeTab, setActiveTab] = useState(tab || 'movements');
    const [search, setSearch] = useState(filters.search || '');
    const [fleetSearch, setFleetSearch] = useState(filters.fleet_search || '');
    const [date, setDate] = useState(filters.date || '');
    const [refreshing, setRefreshing] = useState(false);

    const applyParams = (patch) => {
        router.get(
            route('transport.monitoring.index'),
            {
                tab: activeTab,
                branch_id: branchId,
                date,
                period: filters.period || '',
                movement_status: filters.movement_status || '',
                search,
                fleet_search: fleetSearch,
                operational_status: filters.operational_status || '',
                docs_status: filters.docs_status || '',
                occupancy_status: filters.occupancy_status || '',
                ...patch,
            },
            { preserveState: true, replace: true, preserveScroll: true }
        );
    };

    const switchTab = (nextTab) => {
        setActiveTab(nextTab);
        applyParams({ tab: nextTab });
    };

    const handleRefresh = () => {
        setRefreshing(true);
        router.reload({
            preserveScroll: true,
            onFinish: () => setRefreshing(false),
        });
    };

    const movementBadge = (s) => {
        const map = {
            in_progress: ['على الطريق الآن', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'],
            scheduled: ['مجدولة', 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'],
            completed: ['مكتملة', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'],
            cancelled: ['ملغاة', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'],
            no_trip: ['بدون رحلة اليوم', 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800'],
        };
        const [label, cls] = map[s] || map.scheduled;
        return (
            <span className={`inline-flex items-center gap-1.5 px-2 py-0.5 text-xs font-semibold rounded border ${cls}`}>
                {s === 'in_progress' && <span className="w-2 h-2 rounded-full bg-sky-500" />}
                {label}
            </span>
        );
    };

    const operationalBadge = (s) => {
        const map = {
            on_trip: ['في رحلة الآن', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'],
            ready: ['جاهزة للعمل', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'],
            inactive: ['متوقفة', 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'],
            unassigned: ['غير مرتبطة بمسار', 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800'],
        };
        const [label, cls] = map[s] || map.ready;
        return (
            <span className={`inline-flex items-center gap-1.5 px-2 py-0.5 text-xs font-semibold rounded border ${cls}`}>
                {s === 'on_trip' && <span className="w-2 h-2 rounded-full bg-sky-500" />}
                {label}
            </span>
        );
    };

    const docBadge = (label, status, dateVal) => {
        const clsMap = {
            expired: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800',
            expiring_soon: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800',
            valid: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800',
            missing: 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700',
        };
        const statusText = { expired: 'منتهي', expiring_soon: 'قريب', valid: 'ساري', missing: 'غير محدد' };
        return (
            <div className="flex items-center gap-1.5 text-[11px]">
                <span className="text-slate-500 min-w-[38px]">{label}:</span>
                <span className={`px-1.5 py-0.5 text-[10px] font-semibold rounded border ${clsMap[status] || clsMap.missing}`}>
                    {statusText[status] || '—'}
                </span>
                {dateVal && <span className="text-slate-400 tabular-nums">{dateVal}</span>}
            </div>
        );
    };

    return (
        <AdminLayout activeMenu="متابعة وحالات الحافلات">
            <Head title="متابعة وحالات الحافلات" />

            <div className="space-y-4">
                {/* Unified Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Activity size={20} className="text-primary-600" />
                            متابعة وحالات الحافلات
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">
                            متابعة تحركات الحافلات اليومية حسب الرحلات وحالة جاهزية الأسطول والوثائق والإشغال في شاشة واحدة
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[170px]"
                                value={branchId || ''}
                                onChange={(val) => applyParams({ branch_id: val })}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <button
                            type="button"
                            onClick={handleRefresh}
                            disabled={refreshing}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors disabled:opacity-60"
                        >
                            <RefreshCw size={14} className={refreshing ? 'animate-spin' : ''} />
                            تحديث البيانات
                        </button>
                        <Link
                            href={route('transport.trips.index')}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white transition-colors"
                        >
                            <ClipboardList size={15} />
                            الرحلات والتحضير
                        </Link>
                    </div>
                </div>

                {/* Tabs Bar */}
                <div className="flex flex-wrap items-center gap-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-2">
                    <button
                        type="button"
                        onClick={() => switchTab('movements')}
                        className={`inline-flex items-center gap-2 px-3.5 py-2 text-sm font-semibold rounded-md border transition-colors ${
                            activeTab === 'movements'
                                ? 'bg-primary-600 text-white border-primary-600'
                                : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/60'
                        }`}
                    >
                        <Activity size={15} />
                        متابعة تحركات الحافلات
                        {(movementsStats.on_road ?? 0) > 0 && (
                            <span
                                className={`px-1.5 py-0.5 text-[11px] rounded font-bold tabular-nums ${
                                    activeTab === 'movements'
                                        ? 'bg-white/20 text-white'
                                        : 'bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'
                                }`}
                            >
                                {movementsStats.on_road}
                            </span>
                        )}
                    </button>

                    <button
                        type="button"
                        onClick={() => switchTab('fleet_status')}
                        className={`inline-flex items-center gap-2 px-3.5 py-2 text-sm font-semibold rounded-md border transition-colors ${
                            activeTab === 'fleet_status'
                                ? 'bg-primary-600 text-white border-primary-600'
                                : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/60'
                        }`}
                    >
                        <Bus size={15} />
                        حالات الحافلات
                        {(fleetStats.needs_attention ?? 0) > 0 && (
                            <span
                                className={`px-1.5 py-0.5 text-[11px] rounded font-bold tabular-nums ${
                                    activeTab === 'fleet_status'
                                        ? 'bg-white/20 text-white'
                                        : 'bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800'
                                }`}
                            >
                                {fleetStats.needs_attention}
                            </span>
                        )}
                    </button>
                </div>

                {/* ── TAB 1: Bus Movements ── */}
                {activeTab === 'movements' && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                            <div className="bg-white dark:bg-slate-900 border border-sky-200 dark:border-sky-800/70 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">حافلات على الطريق الآن</div>
                                <div className="text-2xl font-bold text-sky-700 dark:text-sky-300 mt-1 tabular-nums">{movementsStats.on_road ?? 0}</div>
                            </div>
                            <div className="bg-white dark:bg-slate-900 border border-amber-200 dark:border-amber-800/70 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">طلاب داخل الحافلات الآن</div>
                                <div className="text-2xl font-bold text-amber-700 dark:text-amber-300 mt-1 tabular-nums">{movementsStats.currently_boarded ?? 0}</div>
                            </div>
                            <div className="bg-white dark:bg-slate-900 border border-emerald-200 dark:border-emerald-800/70 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">رحلات مكتملة</div>
                                <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-300 mt-1 tabular-nums">{movementsStats.completed ?? 0}</div>
                            </div>
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">رحلات مجدولة بالانتظار</div>
                                <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{movementsStats.scheduled ?? 0}</div>
                                {(movementsStats.no_trip ?? 0) > 0 && (
                                    <div className="text-[11px] text-amber-600 mt-0.5 tabular-nums">
                                        {movementsStats.no_trip} حافلة نشطة بدون رحلة
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3">
                            <div className="relative">
                                <Search size={14} className="absolute right-3 top-2.5 text-slate-400 pointer-events-none" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && applyParams({ search })}
                                    onBlur={() => search !== (filters.search || '') && applyParams({ search })}
                                    placeholder="بحث بالحافلة، المسار، السائق..."
                                    className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                                />
                            </div>
                            <input
                                type="date"
                                value={date}
                                onChange={(e) => {
                                    setDate(e.target.value);
                                    applyParams({ date: e.target.value });
                                }}
                                className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                            />
                            <TransportSelect
                                value={filters.period || ''}
                                onChange={(val) => applyParams({ period: val })}
                                options={[
                                    { value: '', label: 'جميع الفترات' },
                                    { value: 'morning', label: 'صباحي' },
                                    { value: 'evening', label: 'مسائي' },
                                ]}
                                placeholder="جميع الفترات"
                            />
                            <TransportSelect
                                value={filters.movement_status || ''}
                                onChange={(val) => applyParams({ movement_status: val })}
                                options={[
                                    { value: '', label: 'جميع حالات التحرك' },
                                    { value: 'in_progress', label: 'على الطريق الآن' },
                                    { value: 'scheduled', label: 'مجدولة' },
                                    { value: 'completed', label: 'مكتملة' },
                                    { value: 'cancelled', label: 'ملغاة' },
                                    { value: 'no_trip', label: 'بدون رحلة اليوم' },
                                ]}
                                placeholder="جميع حالات التحرك"
                            />
                        </div>

                        <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                        <tr>
                                            <th className="px-4 py-2.5 font-semibold">الحافلة</th>
                                            <th className="px-4 py-2.5 font-semibold">المسار / الفترة</th>
                                            <th className="px-4 py-2.5 font-semibold">السائق / المشرف</th>
                                            <th className="px-4 py-2.5 font-semibold">حالة التحرك</th>
                                            <th className="px-4 py-2.5 font-semibold">التوقيت والمدة</th>
                                            <th className="px-4 py-2.5 font-semibold">الركاب والسلامة</th>
                                            <th className="px-4 py-2.5 font-semibold text-left">إجراء</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {movements.length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="px-4 py-8 text-center text-slate-400">
                                                    لا توجد حركات أو حافلات مطابقة للتصفية الحالية
                                                </td>
                                            </tr>
                                        ) : movements.map((row) => (
                                            <tr key={row.row_key} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                <td className="px-4 py-2.5">
                                                    <div className="font-bold text-slate-900 dark:text-white tabular-nums">
                                                        {row.bus_number}
                                                        {row.school_bus_number && (
                                                            <span className="text-xs font-normal text-slate-500 mr-1">(مدرسي: {row.school_bus_number})</span>
                                                        )}
                                                    </div>
                                                    <div className="text-xs text-slate-500">{row.plate_number}</div>
                                                </td>
                                                <td className="px-4 py-2.5 text-xs">
                                                    <div className="font-semibold text-slate-900 dark:text-white">{row.route_name}</div>
                                                    {row.period && (
                                                        <div className="text-slate-500 mt-0.5">{row.period === 'morning' ? 'صباحي' : 'مسائي'}</div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400">
                                                    <div>سائق: {row.driver_name}</div>
                                                    <div>مشرف: {row.attendant_name}</div>
                                                </td>
                                                <td className="px-4 py-2.5">{movementBadge(row.movement_status)}</td>
                                                <td className="px-4 py-2.5 text-xs tabular-nums text-slate-600 dark:text-slate-400">
                                                    {row.trip_id ? (
                                                        <div className="space-y-0.5">
                                                            <div className="flex items-center gap-1">
                                                                <Clock size={12} className="text-slate-400" />
                                                                <span>انطلاق: {row.started_at || '—'}</span>
                                                            </div>
                                                            <div>إغلاق: {row.completed_at || '—'}</div>
                                                            {row.duration_minutes !== null && (
                                                                <div className="text-[11px] font-semibold text-slate-700 dark:text-slate-300">
                                                                    المدة: {row.duration_minutes} دقيقة
                                                                </div>
                                                            )}
                                                        </div>
                                                    ) : '—'}
                                                </td>
                                                <td className="px-4 py-2.5 text-xs">
                                                    {row.trip_id ? (
                                                        <div className="space-y-1">
                                                            <div className="flex flex-wrap items-center gap-1.5 tabular-nums">
                                                                <span className="px-1.5 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                                    انتظار: {row.pending_count}
                                                                </span>
                                                                <span className="px-1.5 py-0.5 rounded border border-sky-200 bg-sky-50 text-sky-700 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800 font-semibold">
                                                                    بالحافلة: {row.boarded_count}
                                                                </span>
                                                                <span className="px-1.5 py-0.5 rounded border border-emerald-200 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800">
                                                                    نزل: {row.dropped_count}
                                                                </span>
                                                                <span className="px-1.5 py-0.5 rounded border border-rose-200 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800">
                                                                    غائب: {row.absent_count}
                                                                </span>
                                                            </div>
                                                            {row.all_students_cleared && (
                                                                <div className="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                                                    <CheckCircle2 size={12} /> تم تأكيد خلو الحافلة
                                                                </div>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <span className="text-slate-400">لم تُولَّد رحلة</span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-2.5 text-left whitespace-nowrap">
                                                    {row.trip_id ? (
                                                        <Link
                                                            href={route('transport.trips.show', row.trip_id)}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 dark:border-slate-700 hover:text-primary-600 transition-colors"
                                                        >
                                                            <Eye size={13} /> تفاصيل الرحلة
                                                        </Link>
                                                    ) : (
                                                        <Link
                                                            href={route('transport.trips.index', { date })}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-primary-600 transition-colors"
                                                        >
                                                            توليد الرحلات
                                                        </Link>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ── TAB 2: Fleet Status ── */}
                {activeTab === 'fleet_status' && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                            <div className="bg-white dark:bg-slate-900 border border-emerald-200 dark:border-emerald-800/70 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">حافلات جاهزة للعمل</div>
                                <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-300 mt-1 tabular-nums">{fleetStats.ready ?? 0}</div>
                            </div>
                            <div className="bg-white dark:bg-slate-900 border border-sky-200 dark:border-sky-800/70 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">في رحلة الآن</div>
                                <div className="text-2xl font-bold text-sky-700 dark:text-sky-300 mt-1 tabular-nums">{fleetStats.on_trip ?? 0}</div>
                            </div>
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                                <div className="text-xs text-slate-500">حافلات متوقفة</div>
                                <div className="text-2xl font-bold text-slate-700 dark:text-slate-300 mt-1 tabular-nums">{fleetStats.inactive ?? 0}</div>
                            </div>
                            <div className={`bg-white dark:bg-slate-900 border rounded-lg p-3.5 ${(fleetStats.needs_attention ?? 0) > 0 ? 'border-amber-300 dark:border-amber-700' : 'border-slate-200 dark:border-slate-700/80'}`}>
                                <div className="text-xs text-slate-500 flex items-center gap-1">
                                    {(fleetStats.needs_attention ?? 0) > 0 && <AlertTriangle size={13} className="text-amber-600" />}
                                    تحتاج متابعة وثائق/جاهزية
                                </div>
                                <div className={`text-2xl font-bold mt-1 tabular-nums ${(fleetStats.needs_attention ?? 0) > 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                    {fleetStats.needs_attention ?? 0}
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3">
                            <div className="relative">
                                <Search size={14} className="absolute right-3 top-2.5 text-slate-400 pointer-events-none" />
                                <input
                                    type="text"
                                    value={fleetSearch}
                                    onChange={(e) => setFleetSearch(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && applyParams({ fleet_search: fleetSearch })}
                                    onBlur={() => fleetSearch !== (filters.fleet_search || '') && applyParams({ fleet_search: fleetSearch })}
                                    placeholder="بحث بالحافلة، اللوحة، السائق..."
                                    className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                                />
                            </div>
                            <TransportSelect
                                value={filters.operational_status || ''}
                                onChange={(val) => applyParams({ operational_status: val })}
                                options={[
                                    { value: '', label: 'جميع الحالات التشغيلية' },
                                    { value: 'on_trip', label: 'في رحلة الآن' },
                                    { value: 'ready', label: 'جاهزة للعمل' },
                                    { value: 'unassigned', label: 'غير مرتبطة بمسار' },
                                    { value: 'inactive', label: 'متوقفة' },
                                ]}
                                placeholder="جميع الحالات التشغيلية"
                            />
                            <TransportSelect
                                value={filters.docs_status || ''}
                                onChange={(val) => applyParams({ docs_status: val })}
                                options={[
                                    { value: '', label: 'جميع حالات الوثائق' },
                                    { value: 'expired', label: 'وثائق منتهية' },
                                    { value: 'expiring_soon', label: 'قريبة الانتهاء (30 يوماً)' },
                                    { value: 'valid', label: 'وثائق سارية' },
                                ]}
                                placeholder="جميع حالات الوثائق"
                            />
                            <TransportSelect
                                value={filters.occupancy_status || ''}
                                onChange={(val) => applyParams({ occupancy_status: val })}
                                options={[
                                    { value: '', label: 'جميع حالات الإشغال' },
                                    { value: 'full', label: 'ممتلئ (100%)' },
                                    { value: 'near_full', label: 'شبه ممتلئ (90%+)' },
                                    { value: 'available', label: 'متاح' },
                                ]}
                                placeholder="جميع حالات الإشغال"
                            />
                            <a
                                href={route('transport.reports.documents.pdf', { branch_id: branchId, status: filters.docs_status || 'issues' })}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition-colors"
                            >
                                <Printer size={14} /> تقرير الوثائق PDF
                            </a>
                        </div>

                        <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                        <tr>
                                            <th className="px-4 py-2.5 font-semibold">الحافلة واللوحة</th>
                                            <th className="px-4 py-2.5 font-semibold">الحالة التشغيلية</th>
                                            <th className="px-4 py-2.5 font-semibold">المسارات المرتبطة</th>
                                            <th className="px-4 py-2.5 font-semibold">الإشغال والسعة</th>
                                            <th className="px-4 py-2.5 font-semibold">جاهزية الوثائق والسائق</th>
                                            <th className="px-4 py-2.5 font-semibold text-left">إدارة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {fleet.length === 0 ? (
                                            <tr>
                                                <td colSpan={6} className="px-4 py-8 text-center text-slate-400">
                                                    لا توجد حافلات مطابقة للتصفية الحالية
                                                </td>
                                            </tr>
                                        ) : fleet.map((v) => {
                                            const barPct = Math.min(100, v.occupancy_pct || 0);
                                            const barClass = v.occupancy_status === 'full'
                                                ? 'bg-rose-600'
                                                : v.occupancy_status === 'near_full'
                                                    ? 'bg-amber-500'
                                                    : 'bg-emerald-600';

                                            return (
                                                <tr key={v.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-2.5">
                                                        <div className="font-bold text-slate-900 dark:text-white tabular-nums">
                                                            {v.bus_number}
                                                            {v.school_bus_number && (
                                                                <span className="text-xs font-normal text-slate-500 mr-1">(مدرسي: {v.school_bus_number})</span>
                                                            )}
                                                        </div>
                                                        <div className="text-xs text-slate-500">
                                                            {v.plate_number}{v.model ? ` — ${v.model}` : ''}{v.manufacture_year ? ` (${v.manufacture_year})` : ''}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2.5">{operationalBadge(v.operational_status)}</td>
                                                    <td className="px-4 py-2.5">
                                                        {v.routes.length > 0 ? (
                                                            <div className="flex flex-wrap gap-1">
                                                                {v.routes.map((r) => (
                                                                    <Link
                                                                        key={r.id}
                                                                        href={route('transport.routes.show', r.id)}
                                                                        className="px-1.5 py-0.5 text-[11px] font-medium rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:border-primary-400 hover:text-primary-600"
                                                                    >
                                                                        {r.name}
                                                                    </Link>
                                                                ))}
                                                            </div>
                                                        ) : (
                                                            <span className="text-xs text-slate-400">غير مرتبطة بمسار</span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5 min-w-[160px]">
                                                        <div className="text-xs font-semibold tabular-nums text-slate-800 dark:text-slate-100 mb-1">
                                                            {v.occupied_seats} / {v.capacity} مقعد
                                                        </div>
                                                        <div className="flex items-center gap-2">
                                                            <div className="flex-1 h-2 bg-slate-100 dark:bg-slate-800 rounded overflow-hidden">
                                                                <div className={`h-full rounded ${barClass}`} style={{ width: `${barPct}%` }} />
                                                            </div>
                                                            <span className="text-xs font-semibold tabular-nums w-11 text-left">{v.occupancy_pct}%</span>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2.5 space-y-1">
                                                        {docBadge('الكرت', v.card_status, v.card_expiry_date)}
                                                        {docBadge('رخصة', v.license_status, v.license_expiry_date)}
                                                        {docBadge('تأمين', v.insurance_status, v.insurance_expiry_date)}
                                                        {v.driver ? (
                                                            <div className="pt-1 border-t border-slate-100 dark:border-slate-800 space-y-0.5">
                                                                <div className="text-[11px] font-semibold text-slate-800 dark:text-slate-200">
                                                                    السائق: {v.driver.name}
                                                                    {v.driver.job_grade_name && (
                                                                        <span className="font-normal text-slate-500"> ({v.driver.job_grade_name})</span>
                                                                    )}
                                                                </div>
                                                                {docBadge('قيادة', v.driver.license_status, v.driver.license_expiry_date)}
                                                                {!v.driver.has_trips_permission && (
                                                                    <div className="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold rounded border border-amber-200 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                                                        <ShieldAlert size={11} /> بدون صلاحية رحلات الجوال
                                                                    </div>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <span className="inline-flex px-1.5 py-0.5 text-[10px] font-semibold rounded border border-rose-200 bg-rose-50 text-rose-700">
                                                                بدون سائق معيّن
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-left whitespace-nowrap">
                                                        <Link
                                                            href={route('transport.vehicles.index', { branch_id: branchId, search: v.bus_number })}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 dark:border-slate-700 hover:text-primary-600 transition-colors"
                                                        >
                                                            <Bus size={13} /> إدارة الحافلة
                                                        </Link>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
