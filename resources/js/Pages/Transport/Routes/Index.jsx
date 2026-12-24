import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { Layers, Plus, Pencil, Trash2, Eye, X, Search, AlertTriangle } from 'lucide-react';

export default function TransportRoutesIndex({
    routes = [],
    stats = {},
    filters = {},
    academicYears = [],
    academicYearId,
    zones = [],
    vehicles = [],
    drivers = [],
    attendants = [],
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters.search || '');

    const form = useForm({
        academic_year_id: academicYearId || '',
        transport_zone_id: '',
        vehicle_id: '',
        driver_id: '',
        attendant_id: '',
        name: '',
        code: '',
        route_type: 'both',
        is_active: true,
        notes: '',
        branch_id: branchId || '',
    });

    const typeLabel = (t) => ({ morning: 'صباحي', evening: 'مسائي', both: 'صباحي ومسائي' }[t] || t);

    const openCreate = () => {
        setEditing(null);
        form.setData({
            academic_year_id: academicYearId || '',
            transport_zone_id: '',
            vehicle_id: '',
            driver_id: '',
            attendant_id: '',
            name: '',
            code: '',
            route_type: 'both',
            is_active: true,
            notes: '',
            branch_id: branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (r) => {
        setEditing(r);
        form.setData({
            academic_year_id: r.academic_year_id || academicYearId || '',
            transport_zone_id: r.transport_zone_id || '',
            vehicle_id: r.vehicle_id || '',
            driver_id: r.driver_id || '',
            attendant_id: r.attendant_id || '',
            name: r.name || '',
            code: r.code || '',
            route_type: r.route_type || 'both',
            is_active: Boolean(r.is_active),
            notes: r.notes || '',
            branch_id: r.branch_id || branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            form.put(route('transport.routes.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            form.post(route('transport.routes.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const remove = (r) => {
        if (confirm(`هل أنت متأكد من حذف المسار "${r.name}"؟`)) {
            router.delete(route('transport.routes.destroy', r.id));
        }
    };

    const changeFilter = (patch) => {
        router.get(route('transport.routes.index'), {
            branch_id: branchId,
            academic_year_id: academicYearId,
            search,
            zone_id: filters.zone_id || '',
            route_type: filters.route_type || '',
            status: filters.status || '',
            ...patch,
        }, { preserveState: true, replace: true });
    };

    return (
        <AdminLayout activeMenu="المسارات والمحطات">
            <Head title="المسارات والمحطات" />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Layers size={20} className="text-primary-600" />
                            المسارات والمحطات
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">إدارة خطوط السير وتعيين الحافلات والسائقين والمشرفين مع منع تعارض الفترات</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[170px]"
                                value={branchId || ''}
                                onChange={(val) => changeFilter({ branch_id: val })}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <TransportSelect
                            className="min-w-[150px]"
                            value={academicYearId || ''}
                            onChange={(val) => changeFilter({ academic_year_id: val })}
                            options={academicYears.map((y) => ({ value: y.id, label: y.name }))}
                            placeholder="السنة الدراسية..."
                        />
                        <button onClick={openCreate} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">
                            <Plus size={15} /> إضافة مسار
                        </button>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي المسارات</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{stats.total ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">المسارات النشطة</div>
                        <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{stats.active ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي المشتركين</div>
                        <div className="text-2xl font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{stats.total_subscribers ?? 0}</div>
                    </div>
                    <div className={`bg-white dark:bg-slate-900 border rounded-lg p-3.5 ${(stats.needs_attention ?? 0) > 0 ? 'border-amber-300 dark:border-amber-700' : 'border-slate-200 dark:border-slate-700/80'}`}>
                        <div className="text-xs text-slate-500 flex items-center gap-1">
                            {(stats.needs_attention ?? 0) > 0 && <AlertTriangle size={13} className="text-amber-600" />}
                            تحتاج متابعة / ممتلئة
                        </div>
                        <div className={`text-2xl font-bold mt-1 tabular-nums ${(stats.needs_attention ?? 0) > 0 ? 'text-amber-600' : 'text-emerald-600'}`}>{stats.needs_attention ?? 0}</div>
                    </div>
                </div>

                {/* Filters */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3">
                    <div className="relative">
                        <Search size={14} className="absolute right-3 top-2.5 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && changeFilter({ search })}
                            placeholder="بحث بالمسار، الرمز، الحافلة، السائق..."
                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                        />
                    </div>
                    <TransportSelect
                        value={filters.zone_id || ''}
                        onChange={(val) => changeFilter({ zone_id: val })}
                        options={[{ value: '', label: 'جميع المناطق' }, ...zones.map((z) => ({ value: z.id, label: z.name }))]}
                        placeholder="جميع المناطق"
                    />
                    <TransportSelect
                        value={filters.route_type || ''}
                        onChange={(val) => changeFilter({ route_type: val })}
                        options={[
                            { value: '', label: 'جميع الفترات' },
                            { value: 'both', label: 'صباحي ومسائي' },
                            { value: 'morning', label: 'صباحي فقط' },
                            { value: 'evening', label: 'مسائي فقط' },
                        ]}
                        placeholder="جميع الفترات"
                    />
                    <TransportSelect
                        value={filters.status || ''}
                        onChange={(val) => changeFilter({ status: val })}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشط' },
                            { value: 'inactive', label: 'متوقف' },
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
                                    <th className="px-4 py-2.5 font-semibold">المنطقة</th>
                                    <th className="px-4 py-2.5 font-semibold">الفترة</th>
                                    <th className="px-4 py-2.5 font-semibold">الحافلة</th>
                                    <th className="px-4 py-2.5 font-semibold">الإشغال</th>
                                    <th className="px-4 py-2.5 font-semibold">السائق / المشرف</th>
                                    <th className="px-4 py-2.5 font-semibold">المحطات</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {routes.length === 0 ? (
                                    <tr><td colSpan={9} className="px-4 py-8 text-center text-slate-400">لا توجد مسارات مطابقة</td></tr>
                                ) : routes.map((r) => {
                                    const capacity = Number(r.vehicle?.capacity || 0);
                                    const subsCount = Number(r.active_subscriptions_count || 0);
                                    const isFull = capacity > 0 && subsCount >= capacity;
                                    const missingSetup = r.is_active && (!r.vehicle_id || !r.driver_id || (r.stops_count ?? 0) === 0);

                                    return (
                                        <tr key={r.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5">
                                                <Link href={route('transport.routes.show', r.id)} className="font-bold text-slate-900 dark:text-white hover:text-primary-600">
                                                    {r.name}
                                                </Link>
                                                {r.code && <div className="text-[11px] text-slate-400 font-mono">{r.code}</div>}
                                                {missingSetup && (
                                                    <div className="inline-flex items-center gap-1 mt-1 px-1.5 py-0.5 text-[10px] font-semibold rounded border border-amber-200 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                                        ناقص تجهيز
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-600 dark:text-slate-400 text-xs">{r.zone?.name || '—'}</td>
                                            <td className="px-4 py-2.5 text-xs">{typeLabel(r.route_type)}</td>
                                            <td className="px-4 py-2.5 tabular-nums text-xs">{r.vehicle ? `${r.vehicle.bus_number} (${r.vehicle.plate_number})` : '—'}</td>
                                            <td className="px-4 py-2.5">
                                                <div className="tabular-nums font-semibold text-xs">
                                                    {subsCount} / {capacity > 0 ? capacity : '—'}
                                                </div>
                                                {isFull && (
                                                    <span className="inline-flex mt-0.5 px-1.5 py-0.5 text-[10px] font-semibold rounded border border-rose-200 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800">
                                                        ممتلئ
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400">
                                                <div>سائق: {r.driver?.employee?.user?.name || '—'}</div>
                                                <div>مشرف: {r.attendant?.employee?.user?.name || '—'}</div>
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums text-xs">{r.stops_count ?? 0}</td>
                                            <td className="px-4 py-2.5">
                                                <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${r.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'}`}>
                                                    {r.is_active ? 'نشط' : 'متوقف'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                                <Link href={route('transport.routes.show', r.id)} className="inline-flex p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-primary-600"><Eye size={14} /></Link>
                                                <button onClick={() => openEdit(r)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-primary-600"><Pencil size={14} /></button>
                                                <button onClick={() => remove(r)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-rose-600"><Trash2 size={14} /></button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {modalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-lg overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold">{editing ? 'تعديل المسار' : 'إضافة مسار'}</h3>
                            <button onClick={() => setModalOpen(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submit} className="p-4 space-y-3">
                            {form.errors.academic_year_id && (
                                <p className="text-xs text-rose-600 bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 rounded p-2">{form.errors.academic_year_id}</p>
                            )}
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold mb-1">اسم المسار *</label>
                                    <input type="text" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.name && <p className="text-xs text-rose-600 mt-1">{form.errors.name}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الرمز</label>
                                    <input type="text" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.code && <p className="text-xs text-rose-600 mt-1">{form.errors.code}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">نوع المسار *</label>
                                    <TransportSelect
                                        required
                                        value={form.data.route_type}
                                        onChange={(val) => form.setData('route_type', val)}
                                        options={[
                                            { value: 'both', label: 'صباحي ومسائي' },
                                            { value: 'morning', label: 'صباحي فقط' },
                                            { value: 'evening', label: 'مسائي فقط' },
                                        ]}
                                        placeholder="اختر النوع..."
                                    />
                                    {form.errors.route_type && <p className="text-xs text-rose-600 mt-1">{form.errors.route_type}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">المنطقة</label>
                                    <TransportSelect
                                        value={form.data.transport_zone_id}
                                        onChange={(val) => form.setData('transport_zone_id', val)}
                                        options={[{ value: '', label: 'بدون منطقة' }, ...zones.map((z) => ({ value: z.id, label: z.name }))]}
                                        placeholder="اختر المنطقة..."
                                    />
                                    {form.errors.transport_zone_id && <p className="text-xs text-rose-600 mt-1">{form.errors.transport_zone_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الحافلة</label>
                                    <TransportSelect
                                        value={form.data.vehicle_id}
                                        onChange={(vid) => {
                                            const selectedVeh = vehicles.find((v) => String(v.id) === String(vid));
                                            form.setData({
                                                ...form.data,
                                                vehicle_id: vid,
                                                driver_id: selectedVeh?.driver_id ? String(selectedVeh.driver_id) : form.data.driver_id,
                                            });
                                        }}
                                        options={[
                                            { value: '', label: 'غير محدد' },
                                            ...vehicles.map((v) => ({ value: v.id, label: `${v.bus_number} - ${v.plate_number} (سعة ${v.capacity})` })),
                                        ]}
                                        placeholder="اختر الحافلة..."
                                    />
                                    {form.errors.vehicle_id && <p className="text-xs text-rose-600 mt-1">{form.errors.vehicle_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">السائق</label>
                                    <TransportSelect
                                        value={form.data.driver_id}
                                        onChange={(val) => form.setData('driver_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...drivers.map((d) => ({ value: d.id, label: d.employee?.user?.name || `#${d.id}` }))]}
                                        placeholder="اختر السائق..."
                                    />
                                    {form.errors.driver_id && <p className="text-xs text-rose-600 mt-1">{form.errors.driver_id}</p>}
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="block text-xs font-semibold mb-1">مشرف الحافلة</label>
                                    <TransportSelect
                                        value={form.data.attendant_id}
                                        onChange={(val) => form.setData('attendant_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...attendants.map((a) => ({ value: a.id, label: a.employee?.user?.name || `#${a.id}` }))]}
                                        placeholder="اختر المشرف..."
                                    />
                                    {form.errors.attendant_id && <p className="text-xs text-rose-600 mt-1">{form.errors.attendant_id}</p>}
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="block text-xs font-semibold mb-1">ملاحظات</label>
                                    <textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.notes && <p className="text-xs text-rose-600 mt-1">{form.errors.notes}</p>}
                                </div>
                            </div>
                            <label className="inline-flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} className="rounded border-slate-300" />
                                مسار نشط
                            </label>
                            <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setModalOpen(false)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700">إلغاء</button>
                                <button type="submit" disabled={form.processing} className="px-4 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white disabled:opacity-60">حفظ</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
