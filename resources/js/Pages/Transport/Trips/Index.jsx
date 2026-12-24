import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { ClipboardList, Play, Eye, XCircle, Plus, Search, X, AlertCircle } from 'lucide-react';

export default function TransportTripsIndex({
    trips = [],
    stats = {},
    filters = {},
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const { errors = {} } = usePage().props;
    const [date, setDate] = useState(filters.date || '');
    const [search, setSearch] = useState(filters.search || '');
    const [genPeriod, setGenPeriod] = useState('');
    const [cancelTarget, setCancelTarget] = useState(null);
    const [cancelNotes, setCancelNotes] = useState('');
    const [cancelling, setCancelling] = useState(false);

    const errorList = Object.values(errors || {}).filter(Boolean);

    const applyFilters = (patch) => {
        router.get(route('transport.trips.index'), {
            branch_id: branchId,
            date,
            period: filters.period || '',
            status: filters.status || '',
            search,
            ...patch,
        }, { preserveState: true, replace: true });
    };

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        applyFilters({ search });
    };

    const generateTrips = () => {
        router.post(route('transport.trips.generate'), {
            branch_id: branchId,
            date,
            period: genPeriod || null,
        });
    };

    const openCancelModal = (trip) => {
        setCancelTarget(trip);
        setCancelNotes('');
    };

    const closeCancelModal = () => {
        if (cancelling) return;
        setCancelTarget(null);
        setCancelNotes('');
    };

    const confirmCancel = (e) => {
        e.preventDefault();
        if (!cancelTarget) return;
        setCancelling(true);
        router.post(
            route('transport.trips.cancel', cancelTarget.id),
            { notes: cancelNotes.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCancelTarget(null);
                    setCancelNotes('');
                },
                onFinish: () => setCancelling(false),
            }
        );
    };

    const statusBadge = (s) => {
        const map = {
            scheduled: ['مجدولة', 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'],
            in_progress: ['جارية', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'],
            completed: ['مكتملة', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'],
            cancelled: ['ملغاة', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'],
        };
        const [label, cls] = map[s] || map.scheduled;
        return <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${cls}`}>{label}</span>;
    };

    const kpiCards = [
        {
            label: 'رحلات التاريخ',
            value: stats.total ?? trips.length,
            tone: 'border-slate-200 dark:border-slate-700/80 text-slate-900 dark:text-white',
        },
        {
            label: 'جارية الآن',
            value: stats.in_progress ?? 0,
            tone: 'border-sky-200 dark:border-sky-800/70 text-sky-700 dark:text-sky-300',
        },
        {
            label: 'مكتملة',
            value: stats.completed ?? 0,
            tone: 'border-emerald-200 dark:border-emerald-800/70 text-emerald-700 dark:text-emerald-300',
        },
        {
            label: 'طلاب بالحافلات الآن',
            value: stats.currently_boarded ?? 0,
            tone: 'border-amber-200 dark:border-amber-800/70 text-amber-700 dark:text-amber-300',
        },
    ];

    return (
        <AdminLayout activeMenu="الرحلات والتحضير">
            <Head title="الرحلات والتحضير" />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <ClipboardList size={20} className="text-primary-600" />
                            الرحلات اليومية والتحضير
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">توليد رحلات اليوم ومتابعة صعود ونزول الطلاب وإغلاق الرحلة بعد التأكد من خلو الحافلة</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[170px]"
                                value={branchId || ''}
                                onChange={(val) => applyFilters({ branch_id: val })}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <TransportSelect
                            className="min-w-[140px]"
                            value={genPeriod}
                            onChange={(val) => setGenPeriod(val)}
                            options={[
                                { value: '', label: 'صباحي + مسائي' },
                                { value: 'morning', label: 'صباحي فقط' },
                                { value: 'evening', label: 'مسائي فقط' },
                            ]}
                            placeholder="صباحي + مسائي"
                        />
                        <button onClick={generateTrips} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white transition-colors">
                            <Plus size={15} /> توليد رحلات التاريخ
                        </button>
                    </div>
                </div>

                {errorList.length > 0 && (
                    <div className="bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 rounded-lg px-4 py-3 text-xs text-rose-700 dark:text-rose-300 space-y-1">
                        {errorList.map((msg, idx) => (
                            <div key={idx} className="flex items-center gap-2 font-semibold">
                                <AlertCircle size={14} className="shrink-0" />
                                <span>{msg}</span>
                            </div>
                        ))}
                    </div>
                )}

                {/* KPI Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    {kpiCards.map((card) => (
                        <div key={card.label} className={`bg-white dark:bg-slate-900 border rounded-lg p-3.5 ${card.tone}`}>
                            <div className="text-xs text-slate-500 dark:text-slate-400">{card.label}</div>
                            <div className="text-2xl font-bold mt-1 tabular-nums">{card.value}</div>
                        </div>
                    ))}
                </div>

                {/* Filters */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3">
                    <form onSubmit={handleSearchSubmit} className="relative flex items-center">
                        <Search size={14} className="absolute right-3 text-slate-400 pointer-events-none" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onBlur={() => {
                                if (search !== (filters.search || '')) applyFilters({ search });
                            }}
                            placeholder="بحث باسم المسار أو رقم الحافلة..."
                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                        />
                    </form>
                    <input type="date" value={date} onChange={(e) => { setDate(e.target.value); applyFilters({ date: e.target.value }); }} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                    <TransportSelect
                        value={filters.period || ''}
                        onChange={(val) => applyFilters({ period: val })}
                        options={[
                            { value: '', label: 'جميع الفترات' },
                            { value: 'morning', label: 'صباحي' },
                            { value: 'evening', label: 'مسائي' },
                        ]}
                        placeholder="جميع الفترات"
                    />
                    <TransportSelect
                        value={filters.status || ''}
                        onChange={(val) => applyFilters({ status: val })}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'scheduled', label: 'مجدولة' },
                            { value: 'in_progress', label: 'جارية' },
                            { value: 'completed', label: 'مكتملة' },
                            { value: 'cancelled', label: 'ملغاة' },
                        ]}
                        placeholder="جميع الحالات"
                    />
                </div>

                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">المسار</th>
                                    <th className="px-4 py-2.5 font-semibold">الفترة</th>
                                    <th className="px-4 py-2.5 font-semibold">الحافلة / السائق</th>
                                    <th className="px-4 py-2.5 font-semibold">انتظار</th>
                                    <th className="px-4 py-2.5 font-semibold">بالحافلة</th>
                                    <th className="px-4 py-2.5 font-semibold">نزل</th>
                                    <th className="px-4 py-2.5 font-semibold">غائب</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {trips.length === 0 ? (
                                    <tr><td colSpan={9} className="px-4 py-8 text-center text-slate-400">لا توجد رحلات لهذا التاريخ — اضغط "توليد رحلات التاريخ" لإنشائها</td></tr>
                                ) : trips.map((t) => (
                                    <tr key={t.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                        <td className="px-4 py-2.5 font-bold">
                                            <Link href={route('transport.trips.show', t.id)} className="hover:text-primary-600">{t.route?.name || '—'}</Link>
                                            {t.route?.code && <div className="text-xs font-normal text-slate-400 tabular-nums">{t.route.code}</div>}
                                        </td>
                                        <td className="px-4 py-2.5 text-xs">{t.period === 'morning' ? 'صباحي' : 'مسائي'}</td>
                                        <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400">
                                            <div className="tabular-nums font-medium">{t.vehicle?.bus_number || t.vehicle?.school_bus_number || '—'}</div>
                                            <div>{t.driver?.employee?.user?.name || '—'}</div>
                                        </td>
                                        <td className="px-4 py-2.5 tabular-nums">{t.pending_count ?? 0}</td>
                                        <td className="px-4 py-2.5 tabular-nums font-semibold text-sky-600">{t.boarded_count ?? 0}</td>
                                        <td className="px-4 py-2.5 tabular-nums font-semibold text-emerald-600">{t.dropped_count ?? 0}</td>
                                        <td className="px-4 py-2.5 tabular-nums text-rose-600">{t.absent_count ?? 0}</td>
                                        <td className="px-4 py-2.5">{statusBadge(t.status)}</td>
                                        <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                            <Link title="عرض الكشف" href={route('transport.trips.show', t.id)} className="inline-flex p-1.5 rounded-md border border-slate-200 dark:border-slate-700 hover:text-primary-600 transition-colors"><Eye size={14} /></Link>
                                            {t.status === 'scheduled' && (
                                                <button title="بدء الرحلة" onClick={() => router.post(route('transport.trips.start', t.id))} className="p-1.5 rounded-md border border-slate-200 dark:border-slate-700 hover:text-sky-600 transition-colors"><Play size={14} /></button>
                                            )}
                                            {t.status !== 'completed' && t.status !== 'cancelled' && (
                                                <button title="إلغاء الرحلة" onClick={() => openCancelModal(t)} className="p-1.5 rounded-md border border-slate-200 dark:border-slate-700 hover:text-rose-600 transition-colors"><XCircle size={14} /></button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {/* Cancel Trip Reason Modal */}
            {cancelTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <form
                        onSubmit={confirmCancel}
                        className="w-full max-w-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden"
                    >
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <XCircle size={16} className="text-rose-600" />
                                إلغاء الرحلة
                            </h2>
                            <button type="button" onClick={closeCancelModal} className="p-1 rounded-md text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                                <X size={16} />
                            </button>
                        </div>
                        <div className="p-4 space-y-3">
                            <p className="text-xs text-slate-600 dark:text-slate-300">
                                هل أنت متأكد من إلغاء رحلة <span className="font-bold">{cancelTarget.route?.name || `#${cancelTarget.id}`}</span> ({cancelTarget.period === 'morning' ? 'صباحي' : 'مسائي'})؟
                            </p>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    سبب الإلغاء (اختياري)
                                </label>
                                <textarea
                                    rows={3}
                                    value={cancelNotes}
                                    onChange={(e) => setCancelNotes(e.target.value)}
                                    maxLength={500}
                                    placeholder="مثال: تعليق الدراسة، عطل طارئ، دمج الرحلة..."
                                    className="w-full px-3 py-2 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                                />
                            </div>
                        </div>
                        <div className="flex items-center justify-end gap-2 px-4 py-3 bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200 dark:border-slate-700">
                            <button type="button" onClick={closeCancelModal} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100">
                                تراجع
                            </button>
                            <button type="submit" disabled={cancelling} className="px-3 py-1.5 text-sm font-semibold rounded-md bg-rose-600 hover:bg-rose-700 text-white disabled:opacity-50">
                                تأكيد الإلغاء
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
