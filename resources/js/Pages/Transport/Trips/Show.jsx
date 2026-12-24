import React, { useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import {
    ArrowRight,
    Play,
    CheckCircle2,
    QrCode,
    Printer,
    AlertTriangle,
    AlertCircle,
    Users,
    ArrowLeftRight,
    Search,
    X,
} from 'lucide-react';

export default function TransportTripShow({
    trip,
    vehicles = [],
    drivers = [],
    attendants = [],
}) {
    const { errors = {} } = usePage().props;
    const [qrInput, setQrInput] = useState('');
    const [confirmCleared, setConfirmCleared] = useState(false);
    const [rosterSearch, setRosterSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [showReassign, setShowReassign] = useState(false);
    const [reassigning, setReassigning] = useState(false);
    const [reassignForm, setReassignForm] = useState({
        vehicle_id: trip.vehicle_id || '',
        driver_id: trip.driver_id || '',
        attendant_id: trip.attendant_id || '',
        notes: trip.notes || '',
    });

    const attendances = trip.attendances || [];
    const pendingCount = attendances.filter((a) => a.status === 'pending').length;
    const boardedCount = attendances.filter((a) => a.status === 'boarded').length;
    const droppedCount = attendances.filter((a) => a.status === 'dropped_off').length;
    const absentCount = attendances.filter((a) => a.status === 'absent').length;
    const isClosed = trip.status === 'completed' || trip.status === 'cancelled';
    const isScheduled = trip.status === 'scheduled';
    const isInProgress = trip.status === 'in_progress';

    const topErrorKeys = ['trip', 'qr_code', 'confirm_bus_cleared', 'student_id', 'vehicle_id', 'driver_id', 'attendant_id', 'status'];
    const visibleErrors = topErrorKeys
        .map((k) => errors[k])
        .filter(Boolean);

    const filteredAttendances = useMemo(() => {
        const q = rosterSearch.trim().toLowerCase();
        return attendances.filter((a) => {
            if (statusFilter !== 'all' && a.status !== statusFilter) return false;
            if (!q) return true;
            const name = (a.student?.user?.name || '').toLowerCase();
            const stop = (a.stop?.name || '').toLowerCase();
            const idStr = String(a.student_id || '');
            return name.includes(q) || stop.includes(q) || idStr.includes(q);
        });
    }, [attendances, rosterSearch, statusFilter]);

    const formatTime = (val) => (val ? String(val).slice(11, 16) : '—');

    const statusBadge = (s) => {
        const map = {
            pending: ['انتظار', 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'],
            boarded: ['صعد الحافلة', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'],
            dropped_off: ['نزل بأمان', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'],
            absent: ['غائب', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'],
        };
        const [label, cls] = map[s] || map.pending;
        return <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${cls}`}>{label}</span>;
    };

    const tripStatusBadge = (s) => {
        const map = {
            scheduled: ['مجدولة', 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'],
            in_progress: ['جارية الآن', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800'],
            completed: ['مكتملة', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'],
            cancelled: ['ملغاة', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'],
        };
        const [label, cls] = map[s] || map.scheduled;
        return <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${cls}`}>{label}</span>;
    };

    const setStatus = (studentId, status) => {
        if (!isInProgress) return;
        router.post(route('transport.trips.attendance', trip.id), { student_id: studentId, status }, { preserveScroll: true });
    };

    const handleQrSubmit = (e) => {
        e.preventDefault();
        if (!isInProgress || !qrInput.trim()) return;
        router.post(route('transport.trips.scan-qr', trip.id), { qr_code: qrInput.trim() }, {
            preserveScroll: true,
            onSuccess: () => setQrInput(''),
        });
    };

    const handleDropAll = () => {
        if (!isInProgress || boardedCount === 0) return;
        router.post(route('transport.trips.drop-all-boarded', trip.id), {}, { preserveScroll: true });
    };

    const handleComplete = () => {
        if (!isInProgress) return;
        router.post(route('transport.trips.complete', trip.id), { confirm_bus_cleared: confirmCleared });
    };

    const openReassignModal = () => {
        setReassignForm({
            vehicle_id: trip.vehicle_id || '',
            driver_id: trip.driver_id || '',
            attendant_id: trip.attendant_id || '',
            notes: trip.notes || '',
        });
        setShowReassign(true);
    };

    const submitReassign = (e) => {
        e.preventDefault();
        setReassigning(true);
        router.put(
            route('transport.trips.reassign', trip.id),
            {
                vehicle_id: reassignForm.vehicle_id || null,
                driver_id: reassignForm.driver_id || null,
                attendant_id: reassignForm.attendant_id || null,
                notes: reassignForm.notes || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setShowReassign(false),
                onFinish: () => setReassigning(false),
            }
        );
    };

    const filterTabs = [
        { key: 'all', label: 'الكل', count: attendances.length },
        { key: 'pending', label: 'انتظار', count: pendingCount },
        { key: 'boarded', label: 'صعد', count: boardedCount },
        { key: 'dropped_off', label: 'نزل', count: droppedCount },
        { key: 'absent', label: 'غائب', count: absentCount },
    ];

    return (
        <AdminLayout activeMenu="الرحلات والتحضير">
            <Head title={`رحلة: ${trip.route?.name || trip.id}`} />

            <div className="space-y-4">
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <Link href={route('transport.trips.index')} className="text-xs text-slate-500 hover:text-primary-600 inline-flex items-center gap-1 mb-1">
                                <ArrowRight size={13} /> العودة للرحلات
                            </Link>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-lg font-bold text-slate-900 dark:text-white">
                                    {trip.route?.name} — {trip.period === 'morning' ? 'صباحي' : 'مسائي'} ({String(trip.trip_date).slice(0, 10)})
                                </h1>
                                {tripStatusBadge(trip.status)}
                            </div>
                            <p className="text-xs text-slate-500 mt-0.5">
                                الحافلة: <span className="tabular-nums font-medium">{trip.vehicle?.bus_number || trip.vehicle?.school_bus_number || '—'}</span> | السائق: {trip.driver?.employee?.user?.name || '—'} | المشرف: {trip.attendant?.employee?.user?.name || '—'}
                            </p>
                            {trip.notes && (
                                <p className="text-xs text-slate-600 dark:text-slate-400 mt-1">ملاحظات: {trip.notes}</p>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {isScheduled && (
                                <button onClick={() => router.post(route('transport.trips.start', trip.id))} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-sky-600 hover:bg-sky-700 text-white transition-colors">
                                    <Play size={14} /> بدء الرحلة
                                </button>
                            )}
                            {!isClosed && (
                                <button onClick={openReassignModal} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                    <ArrowLeftRight size={14} /> تعيين بديل للرحلة
                                </button>
                            )}
                            {isInProgress && boardedCount > 0 && (
                                <button onClick={handleDropAll} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-emerald-600 hover:bg-emerald-700 text-white transition-colors">
                                    <Users size={14} /> إنزال جميع الركاب بالحافلة ({boardedCount})
                                </button>
                            )}
                            <a href={route('transport.reports.trip.pdf', trip.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                <Printer size={14} /> طباعة PDF
                            </a>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2 border-t border-slate-100 dark:border-slate-800 text-center">
                        <div className="p-2 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                            <div className="text-xs text-slate-500">إجمالي الركاب</div>
                            <div className="text-lg font-bold tabular-nums">{attendances.length}</div>
                        </div>
                        <div className="p-2 rounded-md bg-sky-50/60 dark:bg-sky-950/20 border border-sky-200 dark:border-sky-800/60">
                            <div className="text-xs text-sky-700 dark:text-sky-300">داخل الحافلة الآن</div>
                            <div className="text-lg font-bold text-sky-700 dark:text-sky-300 tabular-nums">{boardedCount}</div>
                        </div>
                        <div className="p-2 rounded-md bg-emerald-50/60 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/60">
                            <div className="text-xs text-emerald-700 dark:text-emerald-300">نزلوا بأمان</div>
                            <div className="text-lg font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">{droppedCount}</div>
                        </div>
                        <div className="p-2 rounded-md bg-rose-50/60 dark:bg-rose-950/20 border border-rose-200 dark:border-rose-800/60">
                            <div className="text-xs text-rose-700 dark:text-rose-300">غائبون</div>
                            <div className="text-lg font-bold text-rose-700 dark:text-rose-300 tabular-nums">{absentCount}</div>
                        </div>
                    </div>
                </div>

                {/* Validation Errors */}
                {visibleErrors.length > 0 && (
                    <div className="bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 rounded-lg px-4 py-3 text-xs text-rose-700 dark:text-rose-300 space-y-1">
                        {visibleErrors.map((msg, idx) => (
                            <div key={idx} className="flex items-center gap-2 font-semibold">
                                <AlertCircle size={14} className="shrink-0" />
                                <span>{msg}</span>
                            </div>
                        ))}
                    </div>
                )}

                {/* Scheduled Notice */}
                {isScheduled && (
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-3 rounded-lg border border-sky-200 bg-sky-50 dark:bg-sky-950/30 dark:border-sky-800 text-xs font-semibold text-sky-800 dark:text-sky-200">
                        <div className="flex items-center gap-2">
                            <AlertCircle size={16} className="shrink-0" />
                            هذه الرحلة مجدولة ولم تبدأ بعد — يجب بدء الرحلة أولاً قبل تسجيل التحضير أو مسح QR.
                        </div>
                        <button onClick={() => router.post(route('transport.trips.start', trip.id))} className="inline-flex items-center gap-1.5 px-3 py-1 rounded-md bg-sky-600 hover:bg-sky-700 text-white shrink-0">
                            <Play size={13} /> بدء الرحلة الآن
                        </button>
                    </div>
                )}

                {/* QR Scan & Safety Completion */}
                {!isClosed && (
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <form onSubmit={handleQrSubmit} className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-2">
                            <div className="flex items-center gap-2">
                                <QrCode size={18} className="text-primary-600 shrink-0" />
                                <input
                                    type="text"
                                    value={qrInput}
                                    onChange={(e) => setQrInput(e.target.value)}
                                    disabled={!isInProgress}
                                    placeholder={isInProgress ? 'امسح أو أدخل رمز QR (مثال: TRANSPORT:STU:1)' : 'ابدأ الرحلة أولاً لتفعيل مسح QR'}
                                    className="flex-1 px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 disabled:opacity-60 disabled:cursor-not-allowed"
                                />
                                <button type="submit" disabled={!isInProgress || !qrInput.trim()} className="px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white disabled:opacity-50 disabled:cursor-not-allowed">
                                    تسجيل
                                </button>
                            </div>
                            {errors.qr_code && <p className="text-xs text-rose-600 font-semibold">{errors.qr_code}</p>}
                        </form>

                        <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300">
                                <input
                                    type="checkbox"
                                    checked={confirmCleared}
                                    disabled={!isInProgress}
                                    onChange={(e) => setConfirmCleared(e.target.checked)}
                                    className="rounded border-slate-300 disabled:opacity-50"
                                />
                                أؤكد فحص وخلو الحافلة من جميع الطلاب
                            </label>
                            <button
                                onClick={handleComplete}
                                disabled={!isInProgress || boardedCount > 0 || !confirmCleared}
                                className="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-emerald-600 hover:bg-emerald-700 text-white disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <CheckCircle2 size={14} /> إغلاق الرحلة
                            </button>
                        </div>
                    </div>
                )}

                {boardedCount > 0 && !isClosed && (
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-2.5 rounded-lg border border-amber-300 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-800 text-xs font-semibold text-amber-800 dark:text-amber-200">
                        <div className="flex items-center gap-2">
                            <AlertTriangle size={16} className="shrink-0" />
                            لا يمكن إغلاق الرحلة حالياً لوجود ({boardedCount}) طالب لم يتم تسجيل نزولهم من الحافلة.
                        </div>
                    </div>
                )}

                {/* Roster Filters */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {filterTabs.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setStatusFilter(tab.key)}
                                className={`px-2.5 py-1 text-xs font-semibold rounded-md border transition-colors ${
                                    statusFilter === tab.key
                                        ? 'bg-primary-600 text-white border-primary-600'
                                        : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/60'
                                }`}
                            >
                                {tab.label} <span className="tabular-nums opacity-85">({tab.count})</span>
                            </button>
                        ))}
                    </div>
                    <div className="relative w-full md:w-72">
                        <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                        <input
                            type="text"
                            value={rosterSearch}
                            onChange={(e) => setRosterSearch(e.target.value)}
                            placeholder="بحث باسم الطالب أو المحطة..."
                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                        />
                    </div>
                </div>

                {/* Roster */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">الطالب</th>
                                    <th className="px-4 py-2.5 font-semibold">المحطة</th>
                                    <th className="px-4 py-2.5 font-semibold">الصعود</th>
                                    <th className="px-4 py-2.5 font-semibold">النزول</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    {!isClosed && <th className="px-4 py-2.5 font-semibold text-left">تحديث سريع</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {filteredAttendances.length === 0 ? (
                                    <tr><td colSpan={isClosed ? 5 : 6} className="px-4 py-8 text-center text-slate-400">لا يوجد طلاب مطابقون للبحث أو التصفية</td></tr>
                                ) : filteredAttendances.map((a) => (
                                    <tr key={a.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                        <td className="px-4 py-2.5 font-semibold">{a.student?.user?.name || `#${a.student_id}`}</td>
                                        <td className="px-4 py-2.5 text-xs text-slate-500">
                                            {a.stop?.name || '—'}
                                            {a.stop?.sort_order != null && (
                                                <span className="mr-1 text-slate-400 tabular-nums">(#{a.stop.sort_order})</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2.5 tabular-nums text-xs">{formatTime(a.boarded_at)}</td>
                                        <td className="px-4 py-2.5 tabular-nums text-xs">{formatTime(a.dropped_at)}</td>
                                        <td className="px-4 py-2.5">{statusBadge(a.status)}</td>
                                        {!isClosed && (
                                            <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                                <button disabled={!isInProgress} onClick={() => setStatus(a.student_id, 'pending')} className="px-2 py-1 text-xs font-semibold rounded border border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed">انتظار</button>
                                                <button disabled={!isInProgress} onClick={() => setStatus(a.student_id, 'boarded')} className="px-2 py-1 text-xs font-semibold rounded border border-sky-200 bg-sky-50 text-sky-700 hover:bg-sky-100 disabled:opacity-40 disabled:cursor-not-allowed">صعد</button>
                                                <button disabled={!isInProgress} onClick={() => setStatus(a.student_id, 'dropped_off')} className="px-2 py-1 text-xs font-semibold rounded border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 disabled:opacity-40 disabled:cursor-not-allowed">نزل</button>
                                                <button disabled={!isInProgress} onClick={() => setStatus(a.student_id, 'absent')} className="px-2 py-1 text-xs font-semibold rounded border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 disabled:opacity-40 disabled:cursor-not-allowed">غائب</button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {/* Reassign Substitute Resources Modal */}
            {showReassign && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <form
                        onSubmit={submitReassign}
                        className="w-full max-w-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden"
                    >
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <ArrowLeftRight size={16} className="text-primary-600" />
                                تعيين بديل لهذه الرحلة فقط
                            </h2>
                            <button type="button" onClick={() => !reassigning && setShowReassign(false)} className="p-1 rounded-md text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                                <X size={16} />
                            </button>
                        </div>
                        <div className="p-4 space-y-3">
                            <p className="text-xs text-slate-500">
                                التغييرات هنا تطبق على هذه الرحلة فقط ولا تعدّل بيانات المسار الدائم.
                            </p>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">الحافلة البديلة</label>
                                <TransportSelect
                                    value={reassignForm.vehicle_id}
                                    onChange={(val) => setReassignForm((prev) => ({ ...prev, vehicle_id: val }))}
                                    options={[
                                        { value: '', label: 'بدون حافلة' },
                                        ...vehicles.map((v) => ({
                                            value: v.id,
                                            label: `${v.bus_number || v.school_bus_number || `#${v.id}`}${v.plate_number ? ` — ${v.plate_number}` : ''} (${v.capacity} مقعد)`,
                                        })),
                                    ]}
                                    placeholder="اختر الحافلة..."
                                />
                                {errors.vehicle_id && <p className="text-xs text-rose-600 mt-1">{errors.vehicle_id}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">السائق البديل</label>
                                <TransportSelect
                                    value={reassignForm.driver_id}
                                    onChange={(val) => setReassignForm((prev) => ({ ...prev, driver_id: val }))}
                                    options={[
                                        { value: '', label: 'بدون سائق' },
                                        ...drivers.map((d) => ({
                                            value: d.id,
                                            label: d.employee?.user?.name || `سائق #${d.id}`,
                                        })),
                                    ]}
                                    placeholder="اختر السائق..."
                                />
                                {errors.driver_id && <p className="text-xs text-rose-600 mt-1">{errors.driver_id}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">مشرف الحافلة البديل</label>
                                <TransportSelect
                                    value={reassignForm.attendant_id}
                                    onChange={(val) => setReassignForm((prev) => ({ ...prev, attendant_id: val }))}
                                    options={[
                                        { value: '', label: 'بدون مشرف' },
                                        ...attendants.map((att) => ({
                                            value: att.id,
                                            label: att.employee?.user?.name || `مشرف #${att.id}`,
                                        })),
                                    ]}
                                    placeholder="اختر المشرف..."
                                />
                                {errors.attendant_id && <p className="text-xs text-rose-600 mt-1">{errors.attendant_id}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">ملاحظات (اختياري)</label>
                                <textarea
                                    rows={2}
                                    maxLength={500}
                                    value={reassignForm.notes}
                                    onChange={(e) => setReassignForm((prev) => ({ ...prev, notes: e.target.value }))}
                                    placeholder="سبب التبديل المؤقت..."
                                    className="w-full px-3 py-2 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                                />
                            </div>
                        </div>
                        <div className="flex items-center justify-end gap-2 px-4 py-3 bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200 dark:border-slate-700">
                            <button type="button" onClick={() => !reassigning && setShowReassign(false)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100">
                                إلغاء
                            </button>
                            <button type="submit" disabled={reassigning} className="px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white disabled:opacity-50">
                                حفظ البديل للرحلة
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
