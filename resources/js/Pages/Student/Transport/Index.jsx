import React from 'react';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import ChildSelector from '@/Components/ChildSelector';
import QRCode from 'react-qr-code';
import { Bus, MapPin, Phone, Clock, User } from 'lucide-react';

export default function StudentTransportIndex({
    student,
    children,
    activeChildId,
    isParent = false,
    subscription = null,
    recentAttendances = [],
}) {
    const directionLabel = (d) => ({ round_trip: 'ذهاب وعودة', pickup_only: 'ذهاب فقط', dropoff_only: 'عودة فقط' }[d] || d);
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

    const formatTime = (val) => (val ? String(val).slice(0, 5) : '—');
    const formatDateTime = (val) => (val ? String(val).slice(11, 16) : '—');

    return (
        <AdminLayout activeMenu="النقل والمواصلات">
            <Head title="النقل والمواصلات" />

            <div className="space-y-4">
                {isParent && <ChildSelector children={children} activeChildId={activeChildId} />}

                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <Bus size={20} className="text-primary-600" />
                        بيانات النقل والمواصلات {student?.user?.name ? `— ${student.user.name}` : ''}
                    </h1>
                </div>

                {!subscription ? (
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-10 text-center text-slate-400">
                        <Bus size={36} className="mx-auto mb-2 opacity-40" />
                        <p className="text-sm font-medium">لا يوجد اشتراك نقل نشط حالياً</p>
                    </div>
                ) : (
                    <>
                        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                            <div className="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                <div>
                                    <div className="text-xs text-slate-500">المسار / المنطقة</div>
                                    <div className="font-bold text-slate-900 dark:text-white mt-0.5">{subscription.route?.name || '—'}</div>
                                    <div className="text-xs text-slate-500">{subscription.route?.zone?.name || ''} ({directionLabel(subscription.direction)})</div>
                                </div>
                                <div>
                                    <div className="text-xs text-slate-500">الحافلة والمقعد</div>
                                    <div className="font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                        {subscription.route?.vehicle ? `${subscription.route.vehicle.bus_number} (${subscription.route.vehicle.plate_number})` : '—'}
                                    </div>
                                    {subscription.seat_number && <div className="text-xs text-slate-500">رقم المقعد: {subscription.seat_number}</div>}
                                </div>
                                <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                                    <div className="text-xs font-semibold text-slate-600 dark:text-slate-300 flex items-center gap-1"><MapPin size={13} /> محطة الصعود</div>
                                    <div className="font-bold mt-1">{subscription.pickup_stop?.name || '—'}</div>
                                    <div className="text-xs text-slate-500 mt-0.5 flex items-center gap-1 tabular-nums"><Clock size={12} /> {formatTime(subscription.pickup_stop?.morning_time)}</div>
                                </div>
                                <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                                    <div className="text-xs font-semibold text-slate-600 dark:text-slate-300 flex items-center gap-1"><MapPin size={13} /> محطة النزول</div>
                                    <div className="font-bold mt-1">{subscription.dropoff_stop?.name || '—'}</div>
                                    <div className="text-xs text-slate-500 mt-0.5 flex items-center gap-1 tabular-nums"><Clock size={12} /> {formatTime(subscription.dropoff_stop?.evening_time)}</div>
                                </div>
                                <div>
                                    <div className="text-xs text-slate-500 flex items-center gap-1"><User size={12} /> السائق</div>
                                    <div className="font-semibold mt-0.5">{subscription.route?.driver?.employee?.user?.name || '—'}</div>
                                    {subscription.route?.driver?.employee?.user?.phone && (
                                        <div className="text-xs text-slate-500 flex items-center gap-1 tabular-nums" dir="ltr"><Phone size={11} /> {subscription.route.driver.employee.user.phone}</div>
                                    )}
                                </div>
                                <div>
                                    <div className="text-xs text-slate-500 flex items-center gap-1"><User size={12} /> مشرف الحافلة</div>
                                    <div className="font-semibold mt-0.5">{subscription.route?.attendant?.employee?.user?.name || '—'}</div>
                                    {subscription.route?.attendant?.employee?.user?.phone && (
                                        <div className="text-xs text-slate-500 flex items-center gap-1 tabular-nums" dir="ltr"><Phone size={11} /> {subscription.route.attendant.employee.user.phone}</div>
                                    )}
                                </div>
                            </div>

                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex flex-col items-center justify-center text-center">
                                <div className="text-xs font-bold text-slate-700 dark:text-slate-300 mb-2">بطاقة الصعود (QR)</div>
                                <div className="p-2.5 bg-white border border-slate-200 rounded-md">
                                    <QRCode value={`TRANSPORT:STU:${student.id}`} size={130} />
                                </div>
                                <span className="mt-2 text-[11px] font-mono bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded">
                                    TRANSPORT:STU:{student.id}
                                </span>
                            </div>
                        </div>

                        <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                            <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/60">
                                <h2 className="text-sm font-bold">سجل الرحلات الأخير</h2>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/40 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                        <tr>
                                            <th className="px-4 py-2.5 font-semibold">التاريخ</th>
                                            <th className="px-4 py-2.5 font-semibold">الفترة</th>
                                            <th className="px-4 py-2.5 font-semibold">المسار</th>
                                            <th className="px-4 py-2.5 font-semibold">المحطة</th>
                                            <th className="px-4 py-2.5 font-semibold">وقت الصعود</th>
                                            <th className="px-4 py-2.5 font-semibold">وقت النزول</th>
                                            <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {recentAttendances.length === 0 ? (
                                            <tr><td colSpan={7} className="px-4 py-6 text-center text-slate-400">لا توجد سجلات رحلات بعد</td></tr>
                                        ) : recentAttendances.map((a) => (
                                            <tr key={a.id}>
                                                <td className="px-4 py-2.5 tabular-nums">{a.trip?.trip_date ? String(a.trip.trip_date).slice(0, 10) : '—'}</td>
                                                <td className="px-4 py-2.5 text-xs">{a.trip?.period === 'morning' ? 'صباحي' : 'مسائي'}</td>
                                                <td className="px-4 py-2.5 text-xs">{a.trip?.route?.name || '—'}</td>
                                                <td className="px-4 py-2.5 text-xs text-slate-500">{a.stop?.name || '—'}</td>
                                                <td className="px-4 py-2.5 tabular-nums text-xs">{formatDateTime(a.boarded_at)}</td>
                                                <td className="px-4 py-2.5 tabular-nums text-xs">{formatDateTime(a.dropped_at)}</td>
                                                <td className="px-4 py-2.5">{statusBadge(a.status)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
