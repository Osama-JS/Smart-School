import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { ArrowRight, ArrowUp, ArrowDown, Layers, Plus, Pencil, Trash2, Printer, QrCode, X } from 'lucide-react';

export default function TransportRouteShow({ transportRoute }) {
    const [stopModal, setStopModal] = useState(false);
    const [editingStop, setEditingStop] = useState(null);

    const stopForm = useForm({
        name: '',
        address: '',
        sort_order: '',
        morning_time: '',
        evening_time: '',
        is_active: true,
        notes: '',
    });

    const stops = transportRoute.stops || [];
    const subscriptions = transportRoute.active_subscriptions || [];
    const formatTime = (val) => (val ? String(val).slice(0, 5) : '');
    const directionLabel = (d) => ({ round_trip: 'ذهاب وعودة', pickup_only: 'ذهاب فقط', dropoff_only: 'عودة فقط' }[d] || d);

    const openCreateStop = () => {
        setEditingStop(null);
        stopForm.setData({ name: '', address: '', sort_order: stops.length + 1, morning_time: '', evening_time: '', is_active: true, notes: '' });
        stopForm.clearErrors();
        setStopModal(true);
    };

    const openEditStop = (s) => {
        setEditingStop(s);
        stopForm.setData({
            name: s.name || '',
            address: s.address || '',
            sort_order: s.sort_order ?? 1,
            morning_time: formatTime(s.morning_time),
            evening_time: formatTime(s.evening_time),
            is_active: Boolean(s.is_active),
            notes: s.notes || '',
        });
        stopForm.clearErrors();
        setStopModal(true);
    };

    const submitStop = (e) => {
        e.preventDefault();
        if (editingStop) {
            stopForm.put(route('transport.routes.stops.update', [transportRoute.id, editingStop.id]), { onSuccess: () => setStopModal(false) });
        } else {
            stopForm.post(route('transport.routes.stops.store', transportRoute.id), { onSuccess: () => setStopModal(false) });
        }
    };

    const moveStop = (stop, direction) => {
        router.post(
            route('transport.routes.stops.move', [transportRoute.id, stop.id]),
            { direction },
            { preserveScroll: true }
        );
    };

    const removeStop = (s) => {
        if (confirm(`هل أنت متأكد من حذف المحطة "${s.name}"؟`)) {
            router.delete(route('transport.routes.stops.destroy', [transportRoute.id, s.id]));
        }
    };

    return (
        <AdminLayout activeMenu="المسارات والمحطات">
            <Head title={`مسار: ${transportRoute.name}`} />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <div className="flex items-center gap-2 text-xs text-slate-500 mb-1">
                            <Link href={route('transport.routes.index')} className="hover:text-primary-600 inline-flex items-center gap-1">
                                <ArrowRight size={13} /> المسارات والمحطات
                            </Link>
                        </div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Layers size={20} className="text-primary-600" />
                            {transportRoute.name}
                            {transportRoute.code && <span className="text-xs font-normal text-slate-400">({transportRoute.code})</span>}
                        </h1>
                        <p className="text-xs text-slate-500 mt-1">
                            الحافلة: {transportRoute.vehicle?.bus_number || 'غير محددة'} | السائق: {transportRoute.driver?.employee?.user?.name || 'غير محدد'} | المشرف: {transportRoute.attendant?.employee?.user?.name || 'غير محدد'} | المشتركون: {subscriptions.length} / {transportRoute.vehicle?.capacity ?? '—'}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <a href={route('transport.reports.roster.pdf', { route_id: transportRoute.id })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <Printer size={14} /> كشف الركاب PDF
                        </a>
                        <a href={route('transport.reports.boarding-cards.pdf', { route_id: transportRoute.id })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <QrCode size={14} /> بطاقات QR
                        </a>
                    </div>
                </div>

                {/* Stops */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60">
                        <h2 className="text-sm font-bold">محطات المسار ({stops.length})</h2>
                        <button onClick={openCreateStop} className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">
                            <Plus size={14} /> إضافة محطة
                        </button>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/40 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2 font-semibold">الترتيب</th>
                                    <th className="px-4 py-2 font-semibold">اسم المحطة</th>
                                    <th className="px-4 py-2 font-semibold">العنوان</th>
                                    <th className="px-4 py-2 font-semibold">الوقت الصباحي</th>
                                    <th className="px-4 py-2 font-semibold">الوقت المسائي</th>
                                    <th className="px-4 py-2 font-semibold">الحالة</th>
                                    <th className="px-4 py-2 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {stops.length === 0 ? (
                                    <tr><td colSpan={7} className="px-4 py-6 text-center text-slate-400">لا توجد محطات مضافة لهذا المسار</td></tr>
                                ) : stops.map((s, idx) => (
                                    <tr key={s.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                        <td className="px-4 py-2 tabular-nums font-bold">{s.sort_order}</td>
                                        <td className="px-4 py-2 font-semibold">{s.name}</td>
                                        <td className="px-4 py-2 text-slate-500 text-xs">{s.address || '—'}</td>
                                        <td className="px-4 py-2 tabular-nums">{formatTime(s.morning_time) || '—'}</td>
                                        <td className="px-4 py-2 tabular-nums">{formatTime(s.evening_time) || '—'}</td>
                                        <td className="px-4 py-2">
                                            <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${s.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'}`}>
                                                {s.is_active ? 'نشطة' : 'متوقفة'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                            <button title="تحريك لأعلى" disabled={idx === 0} onClick={() => moveStop(s, 'up')} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-primary-600 disabled:opacity-30"><ArrowUp size={13} /></button>
                                            <button title="تحريك لأسفل" disabled={idx === stops.length - 1} onClick={() => moveStop(s, 'down')} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-primary-600 disabled:opacity-30"><ArrowDown size={13} /></button>
                                            <button title="تعديل" onClick={() => openEditStop(s)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-primary-600"><Pencil size={13} /></button>
                                            <button title="حذف" onClick={() => removeStop(s)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-rose-600"><Trash2 size={13} /></button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Subscribers Roster */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60">
                        <h2 className="text-sm font-bold">ركاب المسار النشطون ({subscriptions.length})</h2>
                        <Link href={route('transport.subscriptions.index', { route_id: transportRoute.id })} className="text-xs font-semibold text-primary-600 hover:underline">
                            إدارة الاشتراكات
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/40 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2 font-semibold">الطالب</th>
                                    <th className="px-4 py-2 font-semibold">الاتجاه</th>
                                    <th className="px-4 py-2 font-semibold">محطة الصعود</th>
                                    <th className="px-4 py-2 font-semibold">محطة النزول</th>
                                    <th className="px-4 py-2 font-semibold">المقعد</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {subscriptions.length === 0 ? (
                                    <tr><td colSpan={5} className="px-4 py-6 text-center text-slate-400">لا يوجد طلاب مشتركون في هذا المسار</td></tr>
                                ) : subscriptions.map((sub) => (
                                    <tr key={sub.id}>
                                        <td className="px-4 py-2 font-semibold">{sub.student?.user?.name || `#${sub.student_id}`}</td>
                                        <td className="px-4 py-2 text-xs">{directionLabel(sub.direction)}</td>
                                        <td className="px-4 py-2 text-xs">{sub.pickup_stop?.name || '—'}</td>
                                        <td className="px-4 py-2 text-xs">{sub.dropoff_stop?.name || '—'}</td>
                                        <td className="px-4 py-2 tabular-nums">{sub.seat_number || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {stopModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-md overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold">{editingStop ? 'تعديل المحطة' : 'إضافة محطة'}</h3>
                            <button onClick={() => setStopModal(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submitStop} className="p-4 space-y-3">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="col-span-2">
                                    <label className="block text-xs font-semibold mb-1">اسم المحطة *</label>
                                    <input type="text" required value={stopForm.data.name} onChange={(e) => stopForm.setData('name', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {stopForm.errors.name && <p className="text-xs text-rose-600 mt-1">{stopForm.errors.name}</p>}
                                </div>
                                <div className="col-span-2">
                                    <label className="block text-xs font-semibold mb-1">العنوان / الوصف</label>
                                    <input type="text" value={stopForm.data.address} onChange={(e) => stopForm.setData('address', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {stopForm.errors.address && <p className="text-xs text-rose-600 mt-1">{stopForm.errors.address}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الترتيب *</label>
                                    <input type="number" min="1" required value={stopForm.data.sort_order} onChange={(e) => stopForm.setData('sort_order', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums" />
                                    {stopForm.errors.sort_order && <p className="text-xs text-rose-600 mt-1">{stopForm.errors.sort_order}</p>}
                                </div>
                                <div className="flex items-end pb-1.5">
                                    <label className="inline-flex items-center gap-2 text-sm">
                                        <input type="checkbox" checked={stopForm.data.is_active} onChange={(e) => stopForm.setData('is_active', e.target.checked)} className="rounded border-slate-300" />
                                        محطة نشطة
                                    </label>
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الوقت الصباحي</label>
                                    <input type="time" value={stopForm.data.morning_time} onChange={(e) => stopForm.setData('morning_time', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {stopForm.errors.morning_time && <p className="text-xs text-rose-600 mt-1">{stopForm.errors.morning_time}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الوقت المسائي</label>
                                    <input type="time" value={stopForm.data.evening_time} onChange={(e) => stopForm.setData('evening_time', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {stopForm.errors.evening_time && <p className="text-xs text-rose-600 mt-1">{stopForm.errors.evening_time}</p>}
                                </div>
                                <div className="col-span-2">
                                    <label className="block text-xs font-semibold mb-1">ملاحظات</label>
                                    <textarea rows={2} value={stopForm.data.notes} onChange={(e) => stopForm.setData('notes', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {stopForm.errors.notes && <p className="text-xs text-rose-600 mt-1">{stopForm.errors.notes}</p>}
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setStopModal(false)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700">إلغاء</button>
                                <button type="submit" disabled={stopForm.processing} className="px-4 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">حفظ</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
