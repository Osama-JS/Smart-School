import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { Map, Plus, Pencil, Trash2, X, Search } from 'lucide-react';

export default function TransportZonesIndex({
    zones = [],
    stats = {},
    filters = {},
    currencySymbol = 'ريال',
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters.search || '');

    const form = useForm({
        name: '',
        code: '',
        round_trip_fee: '0',
        one_way_fee: '0',
        is_active: true,
        notes: '',
        branch_id: branchId || '',
    });

    const applyFilters = (patch) => {
        router.get(route('transport.zones.index'), {
            branch_id: branchId,
            search,
            status: filters.status || '',
            ...patch,
        }, { preserveState: true, replace: true });
    };

    const openCreate = () => {
        setEditing(null);
        form.setData({ name: '', code: '', round_trip_fee: '0', one_way_fee: '0', is_active: true, notes: '', branch_id: branchId || '' });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (zone) => {
        setEditing(zone);
        form.setData({
            name: zone.name || '',
            code: zone.code || '',
            round_trip_fee: zone.round_trip_fee ?? '0',
            one_way_fee: zone.one_way_fee ?? '0',
            is_active: Boolean(zone.is_active),
            notes: zone.notes || '',
            branch_id: zone.branch_id || branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            form.put(route('transport.zones.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            form.post(route('transport.zones.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const remove = (zone) => {
        if (confirm(`هل أنت متأكد من حذف منطقة "${zone.name}"؟`)) {
            router.delete(route('transport.zones.destroy', zone.id));
        }
    };

    const fmtMoney = (val) => `${Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currencySymbol}`;

    return (
        <AdminLayout activeMenu="مناطق النقل">
            <Head title="مناطق النقل والتسعير" />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Map size={20} className="text-primary-600" />
                            مناطق النقل والتسعير
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">إدارة الأحياء والمناطق وتحديد رسوم الذهاب والعودة والاتجاه الواحد ومتابعة المشتركين والإيراد المتوقع</p>
                    </div>
                    <div className="flex items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[180px]"
                                value={branchId || ''}
                                onChange={(val) => applyFilters({ branch_id: val })}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <button onClick={openCreate} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">
                            <Plus size={15} /> إضافة منطقة
                        </button>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي المناطق</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{stats.total ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">المناطق النشطة</div>
                        <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{stats.active ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">الطلاب المشتركون</div>
                        <div className="text-2xl font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{stats.total_subscribers ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">الإيراد المتوقع</div>
                        <div className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmtMoney(stats.expected_revenue)}</div>
                    </div>
                </div>

                {/* Filters */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3">
                    <div className="relative">
                        <Search size={14} className="absolute right-3 top-2.5 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && applyFilters({ search })}
                            placeholder="بحث باسم المنطقة أو الرمز..."
                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                        />
                    </div>
                    <TransportSelect
                        value={filters.status || ''}
                        onChange={(val) => applyFilters({ status: val })}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشطة' },
                            { value: 'inactive', label: 'متوقفة' },
                        ]}
                        placeholder="جميع الحالات"
                    />
                </div>

                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">المنطقة</th>
                                    <th className="px-4 py-2.5 font-semibold">ذهاب وعودة</th>
                                    <th className="px-4 py-2.5 font-semibold">اتجاه واحد</th>
                                    <th className="px-4 py-2.5 font-semibold">المسارات المرتبطة</th>
                                    <th className="px-4 py-2.5 font-semibold">المشتركون / الإيراد</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {zones.length === 0 ? (
                                    <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-400">لا توجد مناطق نقل مطابقة</td></tr>
                                ) : zones.map((zone) => {
                                    const zoneRoutes = zone.routes || [];
                                    return (
                                        <tr key={zone.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5">
                                                <div className="font-semibold text-slate-900 dark:text-white">{zone.name}</div>
                                                {zone.code && <div className="text-[11px] text-slate-500 font-mono">{zone.code}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums font-medium">{fmtMoney(zone.round_trip_fee)}</td>
                                            <td className="px-4 py-2.5 tabular-nums font-medium">{fmtMoney(zone.one_way_fee)}</td>
                                            <td className="px-4 py-2.5">
                                                {zoneRoutes.length === 0 ? (
                                                    <span className="text-xs text-slate-400">بدون مسارات</span>
                                                ) : (
                                                    <div className="flex flex-wrap gap-1">
                                                        {zoneRoutes.map((r) => (
                                                            <Link key={r.id} href={route('transport.routes.show', r.id)} className="px-1.5 py-0.5 text-[11px] font-medium rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:border-primary-400 hover:text-primary-600">
                                                                {r.name}
                                                            </Link>
                                                        ))}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-xs">
                                                <div className="font-semibold tabular-nums text-slate-800 dark:text-slate-100">{zone.active_subscriptions_count ?? 0} طالب</div>
                                                <div className="text-slate-500 tabular-nums mt-0.5">{fmtMoney(zone.expected_revenue)}</div>
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${zone.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'}`}>
                                                    {zone.is_active ? 'نشطة' : 'متوقفة'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                                <button onClick={() => openEdit(zone)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-primary-600 hover:border-primary-300"><Pencil size={14} /></button>
                                                <button onClick={() => remove(zone)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-rose-600 hover:border-rose-300"><Trash2 size={14} /></button>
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
                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">{editing ? 'تعديل منطقة النقل' : 'إضافة منطقة نقل'}</h3>
                            <button onClick={() => setModalOpen(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submit} className="p-4 space-y-3">
                            {editing && (editing.active_subscriptions_count ?? 0) > 0 && (
                                <div className="p-2.5 rounded-md border border-sky-200 bg-sky-50 dark:bg-sky-950/30 dark:border-sky-800 text-xs text-sky-800 dark:text-sky-200">
                                    تنبيه: يوجد ({editing.active_subscriptions_count}) اشتراك نشط على هذه المنطقة؛ تعديل الأسعار يُطبّق على الاشتراكات الجديدة فقط.
                                </div>
                            )}
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">اسم المنطقة *</label>
                                    <input type="text" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.name && <p className="text-xs text-rose-600 mt-1">{form.errors.name}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">الرمز</label>
                                    <input type="text" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.code && <p className="text-xs text-rose-600 mt-1">{form.errors.code}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">رسوم ذهاب وعودة ({currencySymbol}) *</label>
                                    <input type="number" step="0.01" min="0" required value={form.data.round_trip_fee} onChange={(e) => form.setData('round_trip_fee', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums" />
                                    {form.errors.round_trip_fee && <p className="text-xs text-rose-600 mt-1">{form.errors.round_trip_fee}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">رسوم اتجاه واحد ({currencySymbol}) *</label>
                                    <input type="number" step="0.01" min="0" required value={form.data.one_way_fee} onChange={(e) => form.setData('one_way_fee', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums" />
                                    {form.errors.one_way_fee && <p className="text-xs text-rose-600 mt-1">{form.errors.one_way_fee}</p>}
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">ملاحظات</label>
                                <textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                {form.errors.notes && <p className="text-xs text-rose-600 mt-1">{form.errors.notes}</p>}
                            </div>
                            <label className="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} className="rounded border-slate-300" />
                                منطقة نشطة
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
