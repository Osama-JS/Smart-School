import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { Users, Plus, Pencil, Trash2, X, Search, ShieldAlert } from 'lucide-react';

export default function TransportStaffIndex({
    staff = [],
    stats = {},
    filters = {},
    employees = [],
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters.search || '');

    const form = useForm({
        employee_id: '',
        emergency_phone: '',
        is_active: true,
        notes: '',
        branch_id: branchId || '',
    });

    const applyFilters = (patch) => {
        router.get(route('transport.staff.index'), {
            branch_id: branchId,
            search,
            status: filters.status || '',
            assignment: filters.assignment || '',
            mobile_access: filters.mobile_access || '',
            ...patch,
        }, { preserveState: true, replace: true });
    };

    const routeTypeLabel = (t) => ({ morning: 'صباحي', evening: 'مسائي', both: 'مزدوج' }[t] || t);
    const selectedEmployee = employees.find((e) => String(e.id) === String(form.data.employee_id));

    const handleEmployeeChange = (empId) => {
        const emp = employees.find((e) => String(e.id) === String(empId));
        form.setData({
            ...form.data,
            employee_id: empId,
            emergency_phone: emp?.phone || '',
        });
    };

    const openCreate = () => {
        setEditing(null);
        form.setData({ employee_id: '', emergency_phone: '', is_active: true, notes: '', branch_id: branchId || '' });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (item) => {
        setEditing(item);
        form.setData({
            employee_id: item.employee_id,
            emergency_phone: item.emergency_phone || '',
            is_active: Boolean(item.is_active),
            notes: item.notes || '',
            branch_id: item.branch_id || branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            form.put(route('transport.staff.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            form.post(route('transport.staff.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const remove = (item) => {
        if (confirm(`هل أنت متأكد من حذف مشرف الحافلة "${item.employee?.user?.name || ''}"؟`)) {
            router.delete(route('transport.staff.destroy', item.id));
        }
    };

    return (
        <AdminLayout activeMenu="مشرفو الحافلات">
            <Head title="مشرفو الحافلات" />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Users size={20} className="text-primary-600" />
                            مشرفو الحافلات
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">
                            إدارة مشرفي الباصات فقط — يتم إضافة وإدارة السائقين من صفحة{' '}
                            <Link href={route('transport.vehicles.index')} className="text-primary-600 hover:underline font-semibold">
                                إدارة الحافلات
                            </Link>
                        </p>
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
                            <Plus size={15} /> إضافة مشرف حافلة
                        </button>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي المشرفين</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{stats.total ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">النشطون</div>
                        <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{stats.active ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">مسندون لمسارات</div>
                        <div className="text-2xl font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{stats.assigned_to_routes ?? 0}</div>
                    </div>
                    <div className={`bg-white dark:bg-slate-900 border rounded-lg p-3.5 ${(stats.missing_mobile_permission ?? 0) > 0 ? 'border-amber-300 dark:border-amber-700' : 'border-slate-200 dark:border-slate-700/80'}`}>
                        <div className="text-xs text-slate-500">بدون صلاحية رحلات الجوال</div>
                        <div className={`text-2xl font-bold mt-1 tabular-nums ${(stats.missing_mobile_permission ?? 0) > 0 ? 'text-amber-600' : 'text-emerald-600'}`}>{stats.missing_mobile_permission ?? 0}</div>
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
                            onKeyDown={(e) => e.key === 'Enter' && applyFilters({ search })}
                            placeholder="بحث بالاسم أو الهاتف..."
                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                        />
                    </div>
                    <TransportSelect
                        value={filters.status || ''}
                        onChange={(val) => applyFilters({ status: val })}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشط' },
                            { value: 'inactive', label: 'متوقف' },
                        ]}
                        placeholder="جميع الحالات"
                    />
                    <TransportSelect
                        value={filters.assignment || ''}
                        onChange={(val) => applyFilters({ assignment: val })}
                        options={[
                            { value: '', label: 'جميع الإسنادات' },
                            { value: 'assigned', label: 'مسند لمسار' },
                            { value: 'unassigned', label: 'غير مسند' },
                        ]}
                        placeholder="جميع الإسنادات"
                    />
                    <TransportSelect
                        value={filters.mobile_access || ''}
                        onChange={(val) => applyFilters({ mobile_access: val })}
                        options={[
                            { value: '', label: 'صلاحية الجوال (الكل)' },
                            { value: 'has_permission', label: 'يملك صلاحية الرحلات' },
                            { value: 'missing_permission', label: 'بدون صلاحية الرحلات' },
                        ]}
                        placeholder="صلاحية الجوال (الكل)"
                    />
                </div>

                {/* Table */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">المشرف</th>
                                    <th className="px-4 py-2.5 font-semibold">هاتف الطوارئ</th>
                                    <th className="px-4 py-2.5 font-semibold">المسارات المسندة</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {staff.length === 0 ? (
                                    <tr><td colSpan={5} className="px-4 py-8 text-center text-slate-400">لا يوجد مشرفو حافلات مسجلون</td></tr>
                                ) : staff.map((item) => {
                                    const assignedRoutes = item.attendant_routes || [];
                                    const tripsCount = item.attendant_trips_count ?? 0;

                                    return (
                                        <tr key={item.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5">
                                                <div className="font-semibold text-slate-900 dark:text-white">{item.employee?.user?.name || `#${item.employee_id}`}</div>
                                                <div className="text-[11px] text-slate-500">{item.employee?.user?.role?.name || '—'}</div>
                                                <div className="flex flex-wrap gap-1 mt-1">
                                                    {item.employee?.user && !item.employee.user.is_active && (
                                                        <span className="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold rounded border border-rose-200 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800">
                                                            حساب المستخدم موقوف
                                                        </span>
                                                    )}
                                                    {!item.has_trips_permission && (
                                                        <span className="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold rounded border border-amber-200 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                                            <ShieldAlert size={11} /> بدون صلاحية رحلات الجوال
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums text-xs" dir="ltr">{item.emergency_phone || item.employee?.user?.phone || '—'}</td>
                                            <td className="px-4 py-2.5">
                                                {assignedRoutes.length === 0 ? (
                                                    <span className="text-xs text-slate-400">غير مسند</span>
                                                ) : (
                                                    <div className="flex flex-wrap gap-1">
                                                        {assignedRoutes.map((r) => (
                                                            <Link key={r.id} href={route('transport.routes.show', r.id)} className="px-1.5 py-0.5 text-[11px] font-medium rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:border-primary-400 hover:text-primary-600">
                                                                {r.name}
                                                                <span className="text-[10px] text-slate-400 mr-1">
                                                                    ({routeTypeLabel(r.route_type)}{r.vehicle?.bus_number ? ` · حافلة ${r.vehicle.bus_number}` : ''})
                                                                </span>
                                                            </Link>
                                                        ))}
                                                    </div>
                                                )}
                                                {tripsCount > 0 && (
                                                    <div className="text-[11px] text-slate-400 mt-1 tabular-nums">{tripsCount} رحلة مسجلة</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${item.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'}`}>
                                                    {item.is_active ? 'نشط' : 'متوقف'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                                <button onClick={() => openEdit(item)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-primary-600"><Pencil size={14} /></button>
                                                <button onClick={() => remove(item)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-rose-600"><Trash2 size={14} /></button>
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
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-md overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">{editing ? 'تعديل بيانات مشرف الحافلة' : 'إضافة مشرف حافلة'}</h3>
                            <button onClick={() => setModalOpen(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submit} className="p-4 space-y-3">
                            {!editing && (
                                <div className="space-y-2">
                                    <div>
                                        <label className="block text-xs font-semibold mb-1">الموظف *</label>
                                        <TransportSelect
                                            required
                                            value={form.data.employee_id}
                                            onChange={(val) => handleEmployeeChange(val)}
                                            options={employees.map((emp) => {
                                                const meta = [emp.job_title, emp.role_name].filter(Boolean).join(' — ');
                                                return {
                                                    value: emp.id,
                                                    label: `${emp.name}${meta ? ` (${meta})` : ''}${emp.is_already_attendant ? ' [مسجل كمشرف]' : ''}`,
                                                    isDisabled: Boolean(emp.is_already_attendant),
                                                };
                                            })}
                                            placeholder="اختر الموظف..."
                                        />
                                        {form.errors.employee_id && <p className="text-xs text-rose-600 mt-1">{form.errors.employee_id}</p>}
                                    </div>
                                    {selectedEmployee && !selectedEmployee.has_trips_permission && (
                                        <div className="flex items-start gap-1.5 p-2 rounded-md border border-amber-200 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-800 text-[11px] text-amber-800 dark:text-amber-200">
                                            <ShieldAlert size={14} className="shrink-0 mt-0.5" />
                                            <span>هذا الموظف لا يملك حالياً صلاحية «إدارة الرحلات والتحضير» في تطبيق الجوال — يمكنك إسنادها له من صفحة الصلاحيات والأدوار.</span>
                                        </div>
                                    )}
                                </div>
                            )}
                            <div>
                                <label className="block text-xs font-semibold mb-1">هاتف الطوارئ</label>
                                <input type="text" dir="ltr" value={form.data.emergency_phone} onChange={(e) => form.setData('emergency_phone', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                {form.errors.emergency_phone && <p className="text-xs text-rose-600 mt-1">{form.errors.emergency_phone}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold mb-1">ملاحظات</label>
                                <textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                {form.errors.notes && <p className="text-xs text-rose-600 mt-1">{form.errors.notes}</p>}
                            </div>
                            <label className="inline-flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} className="rounded border-slate-300" />
                                نشط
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
