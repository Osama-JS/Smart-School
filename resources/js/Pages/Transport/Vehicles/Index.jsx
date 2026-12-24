import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { Bus, Plus, Pencil, Trash2, X, User, Search, AlertTriangle, ShieldAlert } from 'lucide-react';

export default function TransportVehiclesIndex({
    vehicles = [],
    stats = {},
    filters = {},
    employees = [],
    jobGrades = [],
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters.search || '');

    const form = useForm({
        bus_number: '',
        school_bus_number: '',
        plate_number: '',
        card_number: '',
        card_issue_place: '',
        card_issue_date: '',
        card_expiry_date: '',
        model: '',
        manufacture_year: '',
        capacity: '30',
        status: 'active',
        license_expiry_date: '',
        insurance_expiry_date: '',
        notes: '',
        driver_employee_id: '',
        driver_job_grade_id: '',
        driver_license_number: '',
        driver_license_expiry_date: '',
        driver_emergency_phone: '',
        branch_id: branchId || '',
    });

    const formatDate = (val) => (val ? String(val).slice(0, 10) : '');

    const applyFilters = (patch) => {
        router.get(route('transport.vehicles.index'), {
            branch_id: branchId,
            search,
            status: filters.status || '',
            docs_status: filters.docs_status || '',
            job_grade_id: filters.job_grade_id || '',
            ...patch,
        }, { preserveState: true, replace: true });
    };

    const filteredEmployees = form.data.driver_job_grade_id
        ? employees.filter((emp) => String(emp.job_grade_id) === String(form.data.driver_job_grade_id))
        : employees;

    const handleJobGradeChange = (gradeId) => {
        const currentEmp = employees.find((e) => String(e.id) === String(form.data.driver_employee_id));
        const stillMatches = !gradeId || (currentEmp && String(currentEmp.job_grade_id) === String(gradeId));

        if (stillMatches) {
            form.setData('driver_job_grade_id', gradeId);
            return;
        }

        form.setData({
            ...form.data,
            driver_job_grade_id: gradeId,
            driver_employee_id: '',
            driver_license_number: '',
            driver_license_expiry_date: '',
            driver_emergency_phone: '',
        });
    };

    const handleDriverEmployeeChange = (empId) => {
        const emp = employees.find((e) => String(e.id) === String(empId));
        form.setData({
            ...form.data,
            driver_employee_id: empId,
            driver_job_grade_id: emp?.job_grade_id ? String(emp.job_grade_id) : form.data.driver_job_grade_id,
            driver_license_number: emp?.driver_license_number || '',
            driver_license_expiry_date: emp?.driver_license_expiry_date || '',
            driver_emergency_phone: emp?.driver_emergency_phone || emp?.phone || '',
        });
    };

    const openCreate = () => {
        setEditing(null);
        form.setData({
            bus_number: '',
            school_bus_number: '',
            plate_number: '',
            card_number: '',
            card_issue_place: '',
            card_issue_date: '',
            card_expiry_date: '',
            model: '',
            manufacture_year: '',
            capacity: '30',
            status: 'active',
            license_expiry_date: '',
            insurance_expiry_date: '',
            notes: '',
            driver_employee_id: '',
            driver_job_grade_id: '',
            driver_license_number: '',
            driver_license_expiry_date: '',
            driver_emergency_phone: '',
            branch_id: branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (v) => {
        setEditing(v);
        form.setData({
            bus_number: v.bus_number || '',
            school_bus_number: v.school_bus_number || '',
            plate_number: v.plate_number || '',
            card_number: v.card_number || '',
            card_issue_place: v.card_issue_place || '',
            card_issue_date: formatDate(v.card_issue_date),
            card_expiry_date: formatDate(v.card_expiry_date),
            model: v.model || '',
            manufacture_year: v.manufacture_year ?? '',
            capacity: v.capacity ?? '30',
            status: v.status || 'active',
            license_expiry_date: formatDate(v.license_expiry_date),
            insurance_expiry_date: formatDate(v.insurance_expiry_date),
            notes: v.notes || '',
            driver_employee_id: v.driver?.employee_id ? String(v.driver.employee_id) : '',
            driver_job_grade_id: v.driver?.employee?.job_grade_id ? String(v.driver.employee.job_grade_id) : '',
            driver_license_number: v.driver?.license_number || '',
            driver_license_expiry_date: formatDate(v.driver?.license_expiry_date),
            driver_emergency_phone: v.driver?.emergency_phone || '',
            branch_id: v.branch_id || branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            form.put(route('transport.vehicles.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            form.post(route('transport.vehicles.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const remove = (v) => {
        if (confirm(`هل أنت متأكد من حذف الحافلة "${v.bus_number}"؟`)) {
            router.delete(route('transport.vehicles.destroy', v.id));
        }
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
                {dateVal && <span className="text-slate-400 tabular-nums">{formatDate(dateVal)}</span>}
            </div>
        );
    };

    const docsAlertCount = stats.docs_alert_count ?? 0;

    return (
        <AdminLayout activeMenu="الحافلات">
            <Head title="الحافلات والسائقون" />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Bus size={20} className="text-primary-600" />
                            إدارة الحافلات والسائقين
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">تسجيل الحافلات وبيانات الكرت والوثائق وتعيين السائق الإلزامي ومزامنة المسارات تلقائياً</p>
                    </div>
                    <div className="flex items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[170px]"
                                value={branchId || ''}
                                onChange={(val) => applyFilters({ branch_id: val })}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <button onClick={openCreate} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">
                            <Plus size={15} /> إضافة حافلة
                        </button>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي الحافلات</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{stats.total ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">الحافلات النشطة</div>
                        <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{stats.active ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">الإشغال / السعة النشطة</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">
                            {stats.occupied_seats ?? 0}
                            <span className="text-sm font-normal text-slate-400"> / {stats.total_capacity ?? 0}</span>
                        </div>
                    </div>
                    <div className={`bg-white dark:bg-slate-900 border rounded-lg p-3.5 ${docsAlertCount > 0 ? 'border-amber-300 dark:border-amber-700' : 'border-slate-200 dark:border-slate-700/80'}`}>
                        <div className="text-xs text-slate-500 flex items-center gap-1">
                            {docsAlertCount > 0 && <AlertTriangle size={13} className="text-amber-600" />}
                            وثائق منتهية / قريبة
                        </div>
                        <div className={`text-2xl font-bold mt-1 tabular-nums ${docsAlertCount > 0 ? 'text-amber-600' : 'text-emerald-600'}`}>{docsAlertCount}</div>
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
                            placeholder="بحث برقم الحافلة، اللوحة، الكرت، السائق، الدرجة..."
                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                        />
                    </div>
                    <TransportSelect
                        value={filters.job_grade_id || ''}
                        onChange={(val) => applyFilters({ job_grade_id: val })}
                        options={[{ value: '', label: 'جميع الدرجات الوظيفية' }, ...jobGrades.map((jg) => ({ value: jg.id, label: jg.name }))]}
                        placeholder="جميع الدرجات الوظيفية"
                    />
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
                    <TransportSelect
                        value={filters.docs_status || ''}
                        onChange={(val) => applyFilters({ docs_status: val })}
                        options={[
                            { value: '', label: 'جميع حالات الوثائق' },
                            { value: 'expired', label: 'وثائق منتهية' },
                            { value: 'expiring_soon', label: 'قريبة الانتهاء (30 يوماً)' },
                            { value: 'valid', label: 'وثائق سارية' },
                        ]}
                        placeholder="جميع حالات الوثائق"
                    />
                </div>

                {/* Table */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">الحافلة</th>
                                    <th className="px-4 py-2.5 font-semibold">السائق والرخصة</th>
                                    <th className="px-4 py-2.5 font-semibold">وثائق الحافلة والكرت</th>
                                    <th className="px-4 py-2.5 font-semibold">الإشغال والمسارات</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {vehicles.length === 0 ? (
                                    <tr><td colSpan={6} className="px-4 py-8 text-center text-slate-400">لا توجد حافلات مطابقة</td></tr>
                                ) : vehicles.map((v) => {
                                    const activeRoutes = (v.routes || []).filter((r) => r.is_active);
                                    return (
                                        <tr key={v.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td className="px-4 py-2.5">
                                                <div className="font-bold text-slate-900 dark:text-white tabular-nums">
                                                    {v.bus_number}
                                                    {v.school_bus_number && (
                                                        <span className="text-xs font-normal text-slate-500 mr-1.5">(مدرسي: {v.school_bus_number})</span>
                                                    )}
                                                </div>
                                                <div className="text-xs text-slate-500 mt-0.5">{v.plate_number}{v.model ? ` — ${v.model}` : ''}{v.manufacture_year ? ` (${v.manufacture_year})` : ''}</div>
                                            </td>
                                            <td className="px-4 py-2.5 text-xs">
                                                {v.driver ? (
                                                    <div className="space-y-1">
                                                        <div className="font-semibold text-slate-900 dark:text-white">{v.driver.employee?.user?.name || '—'}</div>
                                                        <div className="text-[11px] text-slate-500">
                                                            الدرجة الوظيفية: <span className="font-medium text-slate-700 dark:text-slate-300">{v.driver.employee?.job_grade?.name || 'غير محدد'}</span>
                                                        </div>
                                                        <div className="text-slate-500 tabular-nums" dir="ltr">{v.driver.emergency_phone || v.driver.employee?.user?.phone || ''}</div>
                                                        {docBadge('الرخصة', v.driver.license_status, v.driver.license_expiry_date)}
                                                        {!v.driver_has_trips_permission && (
                                                            <div className="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold rounded border border-amber-200 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                                                <ShieldAlert size={11} /> بدون صلاحية رحلات الجوال
                                                            </div>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="px-1.5 py-0.5 text-[10px] font-semibold rounded border border-rose-200 bg-rose-50 text-rose-700">غير معين</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 space-y-1">
                                                <div className="text-[11px] text-slate-600 dark:text-slate-300">
                                                    {v.card_number ? `كرت: ${v.card_number}` : 'كرت: غير مسجل'}{v.card_issue_place ? ` — ${v.card_issue_place}` : ''}
                                                </div>
                                                {docBadge('الكرت', v.card_status, v.card_expiry_date)}
                                                {docBadge('رخصة', v.license_status, v.license_expiry_date)}
                                                {docBadge('تأمين', v.insurance_status, v.insurance_expiry_date)}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <div className="text-xs font-bold tabular-nums text-slate-800 dark:text-slate-100">
                                                    {v.occupied_seats ?? 0} / {v.capacity} مقعد
                                                </div>
                                                {activeRoutes.length > 0 ? (
                                                    <div className="flex flex-wrap gap-1 mt-1">
                                                        {activeRoutes.map((r) => (
                                                            <Link key={r.id} href={route('transport.routes.show', r.id)} className="px-1.5 py-0.5 text-[11px] font-medium rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:border-primary-400 hover:text-primary-600">
                                                                {r.name}
                                                            </Link>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <div className="text-[11px] text-slate-400 mt-0.5">غير مرتبطة بمسار</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${v.status === 'active' ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'}`}>
                                                    {v.status === 'active' ? 'نشطة' : 'متوقفة'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                                <button onClick={() => openEdit(v)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-primary-600"><Pencil size={14} /></button>
                                                <button onClick={() => remove(v)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 hover:text-rose-600"><Trash2 size={14} /></button>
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
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 overflow-y-auto">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-2xl overflow-hidden my-6">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">{editing ? 'تعديل الحافلة والسائق' : 'إضافة حافلة جديدة'}</h3>
                            <button onClick={() => setModalOpen(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submit} className="p-4 space-y-4 max-h-[80vh] overflow-y-auto">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold mb-1">رقم الحافلة *</label>
                                    <input type="text" required value={form.data.bus_number} onChange={(e) => form.setData('bus_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.bus_number && <p className="text-xs text-rose-600 mt-1">{form.errors.bus_number}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الرقم المدرسي للحافلة</label>
                                    <input type="text" value={form.data.school_bus_number} onChange={(e) => form.setData('school_bus_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.school_bus_number && <p className="text-xs text-rose-600 mt-1">{form.errors.school_bus_number}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">رقم اللوحة *</label>
                                    <input type="text" required value={form.data.plate_number} onChange={(e) => form.setData('plate_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.plate_number && <p className="text-xs text-rose-600 mt-1">{form.errors.plate_number}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">السعة القصوى للمقاعد *</label>
                                    <input type="number" min="1" max="200" required value={form.data.capacity} onChange={(e) => form.setData('capacity', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums" />
                                    {form.errors.capacity && <p className="text-xs text-rose-600 mt-1">{form.errors.capacity}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">رقم الكرت</label>
                                    <input type="text" value={form.data.card_number} onChange={(e) => form.setData('card_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.card_number && <p className="text-xs text-rose-600 mt-1">{form.errors.card_number}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">مكان الإصدار</label>
                                    <input type="text" value={form.data.card_issue_place} onChange={(e) => form.setData('card_issue_place', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.card_issue_place && <p className="text-xs text-rose-600 mt-1">{form.errors.card_issue_place}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ الإصدار</label>
                                    <input type="date" value={form.data.card_issue_date} onChange={(e) => form.setData('card_issue_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.card_issue_date && <p className="text-xs text-rose-600 mt-1">{form.errors.card_issue_date}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ الانتهاء</label>
                                    <input type="date" value={form.data.card_expiry_date} onChange={(e) => form.setData('card_expiry_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.card_expiry_date && <p className="text-xs text-rose-600 mt-1">{form.errors.card_expiry_date}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الموديل</label>
                                    <input type="text" value={form.data.model} onChange={(e) => form.setData('model', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.model && <p className="text-xs text-rose-600 mt-1">{form.errors.model}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">سنة الصنع</label>
                                    <input type="number" min="1990" max="2100" value={form.data.manufacture_year} onChange={(e) => form.setData('manufacture_year', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums" />
                                    {form.errors.manufacture_year && <p className="text-xs text-rose-600 mt-1">{form.errors.manufacture_year}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ انتهاء رخصة الحافلة</label>
                                    <input type="date" value={form.data.license_expiry_date} onChange={(e) => form.setData('license_expiry_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.license_expiry_date && <p className="text-xs text-rose-600 mt-1">{form.errors.license_expiry_date}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ انتهاء التأمين</label>
                                    <input type="date" value={form.data.insurance_expiry_date} onChange={(e) => form.setData('insurance_expiry_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.insurance_expiry_date && <p className="text-xs text-rose-600 mt-1">{form.errors.insurance_expiry_date}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الحالة *</label>
                                    <TransportSelect
                                        required
                                        value={form.data.status}
                                        onChange={(val) => form.setData('status', val)}
                                        options={[
                                            { value: 'active', label: 'نشطة' },
                                            { value: 'inactive', label: 'متوقفة' },
                                        ]}
                                        placeholder="اختر الحالة..."
                                    />
                                </div>
                            </div>

                            {/* Mandatory Driver Section */}
                            <div className="p-3.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 space-y-3">
                                <h4 className="text-xs font-bold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                    <User size={14} className="text-primary-600" />
                                    بيانات سائق الحافلة (إلزامي)
                                </h4>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold mb-1">الدرجة الوظيفية</label>
                                        <TransportSelect
                                            value={form.data.driver_job_grade_id}
                                            onChange={(val) => handleJobGradeChange(val)}
                                            options={[{ value: '', label: 'جميع الدرجات الوظيفية' }, ...jobGrades.map((jg) => ({ value: String(jg.id), label: jg.name }))]}
                                            placeholder="جميع الدرجات الوظيفية"
                                        />
                                        {form.errors.driver_job_grade_id && <p className="text-xs text-rose-600 mt-1">{form.errors.driver_job_grade_id}</p>}
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold mb-1">السائق (من الموظفين) *</label>
                                        <TransportSelect
                                            required
                                            value={form.data.driver_employee_id}
                                            onChange={(val) => handleDriverEmployeeChange(val)}
                                            options={filteredEmployees.map((emp) => {
                                                const assigned = emp.assigned_active_bus;
                                                const conflict = assigned && (!editing || assigned.vehicle_id !== editing.id);
                                                const disabled = conflict && form.data.status === 'active';
                                                const meta = [emp.job_grade_name, emp.job_title, emp.role_name].filter(Boolean).join(' — ');
                                                return {
                                                    value: String(emp.id),
                                                    label: `${emp.name}${meta ? ` (${meta})` : ''}${conflict ? ` [معيّن على حافلة ${assigned.bus_number}]` : ''}`,
                                                    isDisabled: Boolean(disabled),
                                                };
                                            })}
                                            placeholder={filteredEmployees.length === 0 ? 'لا يوجد موظفون في هذه الدرجة الوظيفية' : 'اختر السائق...'}
                                            noOptionsMessage={() => 'لا يوجد موظفون في هذه الدرجة الوظيفية'}
                                        />
                                        {form.errors.driver_employee_id && <p className="text-xs text-rose-600 mt-1">{form.errors.driver_employee_id}</p>}
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold mb-1">رقم رخصة القيادة *</label>
                                        <input type="text" required value={form.data.driver_license_number} onChange={(e) => form.setData('driver_license_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                        {form.errors.driver_license_number && <p className="text-xs text-rose-600 mt-1">{form.errors.driver_license_number}</p>}
                                    </div>
                                    <div>
                                        <label className="block text-xs font-semibold mb-1">تاريخ انتهاء رخصة القيادة *</label>
                                        <input type="date" required value={form.data.driver_license_expiry_date} onChange={(e) => form.setData('driver_license_expiry_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                        {form.errors.driver_license_expiry_date && <p className="text-xs text-rose-600 mt-1">{form.errors.driver_license_expiry_date}</p>}
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs font-semibold mb-1">هاتف طوارئ السائق</label>
                                        <input type="text" dir="ltr" value={form.data.driver_emergency_phone} onChange={(e) => form.setData('driver_emergency_phone', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                        {form.errors.driver_emergency_phone && <p className="text-xs text-rose-600 mt-1">{form.errors.driver_emergency_phone}</p>}
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label className="block text-xs font-semibold mb-1">ملاحظات</label>
                                <textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                {form.errors.notes && <p className="text-xs text-rose-600 mt-1">{form.errors.notes}</p>}
                            </div>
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
