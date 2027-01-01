import React, { useState } from 'react';
import { Head, useForm, router, Link } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import SelectInput from '@/Components/SelectInput';
import { Building2, Plus, Edit3, Trash2, Users, Search, X, RotateCcw, Filter } from 'lucide-react';

export default function ExamHallsIndex({ halls, stats = {}, branches = [], isAdmin = false, filters = {} }) {
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);

    const [filterState, setFilterState] = useState({
        search: filters.search || '',
        status: filters.status || '',
        gender_scope: filters.gender_scope || '',
        mixed: filters.mixed || '',
        branch_id: filters.branch_id || '',
    });

    const hallRows = Array.isArray(halls) ? halls : (halls?.data || []);
    const paginationLinks = Array.isArray(halls) ? [] : (halls?.links || []);

    const { data, setData, post, put, processing, errors, reset } = useForm({
        branch_id: filters.branch_id || (branches[0]?.id ?? ''),
        name: '',
        code: '',
        building: '',
        floor: '',
        capacity: 30,
        effective_capacity: 20,
        gender_scope: 'all',
        allow_mixed_grades: true,
        is_active: true,
        notes: '',
    });

    const applyFilters = (nextState) => {
        const clean = {};
        Object.entries(nextState).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined) clean[k] = v;
        });
        router.get(route('academic.exam-halls.index'), clean, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleFilterChange = (key, value) => {
        const next = { ...filterState, [key]: value };
        setFilterState(next);
        if (key !== 'search') {
            applyFilters(next);
        }
    };

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        applyFilters(filterState);
    };

    const resetFilters = () => {
        const empty = { search: '', status: '', gender_scope: '', mixed: '', branch_id: '' };
        setFilterState(empty);
        applyFilters(empty);
    };

    const hasActiveFilters = Object.values(filterState).some((v) => v !== '');

    const openCreate = () => {
        setEditing(null);
        reset();
        setShowModal(true);
    };

    const openEdit = (hall) => {
        setEditing(hall);
        setData({
            branch_id: hall.branch_id || '',
            name: hall.name || '',
            code: hall.code || '',
            building: hall.building || '',
            floor: hall.floor || '',
            capacity: hall.capacity ?? 30,
            effective_capacity: hall.effective_capacity ?? hall.capacity ?? 30,
            gender_scope: hall.gender_scope || 'all',
            allow_mixed_grades: Boolean(hall.allow_mixed_grades),
            is_active: Boolean(hall.is_active),
            notes: hall.notes || '',
        });
        setShowModal(true);
    };

    const submit = (e) => {
        e.preventDefault();
        const opts = { onSuccess: () => { setShowModal(false); reset(); } };
        if (editing) {
            put(route('academic.exam-halls.update', editing.id), opts);
        } else {
            post(route('academic.exam-halls.store'), opts);
        }
    };

    const handleDelete = (hall) => {
        if (!confirm(`هل تريد حذف القاعة "${hall.name}"؟`)) return;
        router.delete(route('academic.exam-halls.destroy', hall.id));
    };

    const genderLabel = (scope) => {
        if (scope === 'male') return 'بنين';
        if (scope === 'female') return 'بنات';
        return 'عام';
    };

    return (
        <AdminLayout>
            <Head title="إدارة قاعات الاختبارات" />

            {/* Unified Horizontal Page Header */}
            <div className="erp-page-header flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="erp-page-header-icon shrink-0">
                        <Building2 className="w-5 h-5" />
                    </div>
                    <div className="min-w-0">
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white truncate">قاعات الاختبارات</h1>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            إدارة القاعات وسعاتها الفعلية مع دعم دمج عدة صفوف/شعب داخل القاعة الواحدة
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        onClick={openCreate}
                        className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-2 text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap"
                    >
                        <Plus className="w-4 h-4" />
                        إضافة قاعة
                    </button>
                </div>
            </div>

            <div className="mt-4 space-y-4">
                {/* Summary KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="stat-card p-4">
                        <p className="text-xs text-slate-500 dark:text-slate-400">إجمالي القاعات</p>
                        <p className="text-xl font-bold text-slate-900 dark:text-white tabular-nums mt-1">{stats.total_halls ?? hallRows.length}</p>
                    </div>
                    <div className="stat-card p-4">
                        <p className="text-xs text-slate-500 dark:text-slate-400">القاعات النشطة</p>
                        <p className="text-xl font-bold text-emerald-700 dark:text-emerald-400 tabular-nums mt-1">{stats.active_halls ?? 0}</p>
                    </div>
                    <div className="stat-card p-4">
                        <p className="text-xs text-slate-500 dark:text-slate-400">السعة الإجمالية</p>
                        <p className="text-xl font-bold text-slate-900 dark:text-white tabular-nums mt-1">{stats.total_capacity ?? 0}</p>
                    </div>
                    <div className="stat-card p-4">
                        <p className="text-xs text-slate-500 dark:text-slate-400">السعة الفعلية (بالتباعد)</p>
                        <p className="text-xl font-bold text-emerald-700 dark:text-emerald-400 tabular-nums mt-1">{stats.total_effective ?? 0}</p>
                    </div>
                </div>

                {/* Modern Filter Bar */}
                <div className="erp-card p-3.5">
                    <form onSubmit={handleSearchSubmit} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 items-center">
                        <div className="relative lg:col-span-2">
                            <Search className="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="text"
                                className="erp-input w-full pr-9 text-xs"
                                placeholder="بحث بالاسم أو الرمز أو المبنى..."
                                value={filterState.search}
                                onChange={(e) => handleFilterChange('search', e.target.value)}
                            />
                        </div>

                        {isAdmin && branches.length > 0 && (
                            <SelectInput
                                value={filterState.branch_id}
                                onChange={(val) => handleFilterChange('branch_id', val ?? '')}
                                options={[
                                    { value: '', label: 'كل الفروع' },
                                    ...branches.map((b) => ({ value: b.id, label: b.name })),
                                ]}
                                placeholder="كل الفروع"
                            />
                        )}

                        <SelectInput
                            value={filterState.status}
                            onChange={(val) => handleFilterChange('status', val ?? '')}
                            options={[
                                { value: '', label: 'كل الحالات' },
                                { value: 'active', label: 'نشطة' },
                                { value: 'inactive', label: 'معطلة' },
                            ]}
                            placeholder="كل الحالات"
                        />

                        <SelectInput
                            value={filterState.mixed}
                            onChange={(val) => handleFilterChange('mixed', val ?? '')}
                            options={[
                                { value: '', label: 'نمط الدمج (الكل)' },
                                { value: '1', label: 'مسموح بالدمج' },
                                { value: '0', label: 'صف واحد فقط' },
                            ]}
                            placeholder="نمط الدمج"
                        />

                        <SelectInput
                            value={filterState.gender_scope}
                            onChange={(val) => handleFilterChange('gender_scope', val ?? '')}
                            options={[
                                { value: '', label: 'النطاق (الكل)' },
                                { value: 'all', label: 'عام' },
                                { value: 'male', label: 'بنين' },
                                { value: 'female', label: 'بنات' },
                            ]}
                            placeholder="النطاق"
                        />

                        <div className="flex items-center gap-2 sm:justify-end">
                            <button
                                type="submit"
                                className="erp-btn bg-slate-900 dark:bg-slate-700 hover:bg-slate-800 text-white px-3 py-2 text-xs font-semibold inline-flex items-center gap-1.5"
                            >
                                <Filter className="w-3.5 h-3.5" />
                                تصفية
                            </button>
                            {hasActiveFilters && (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    className="erp-btn border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 px-2.5 py-2 text-xs inline-flex items-center gap-1"
                                    title="إعادة تعيين الفلاتر"
                                >
                                    <RotateCcw className="w-3.5 h-3.5" />
                                </button>
                            )}
                        </div>
                    </form>
                </div>

                {/* Table */}
                <div className="erp-table-wrapper overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-right text-sm">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-xs text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th className="px-4 py-3 font-semibold">القاعة</th>
                                    <th className="px-4 py-3 font-semibold">الموقع</th>
                                    {isAdmin && <th className="px-4 py-3 font-semibold">الفرع</th>}
                                    <th className="px-4 py-3 font-semibold text-center">النطاق</th>
                                    <th className="px-4 py-3 font-semibold text-center">السعة / الفعلية</th>
                                    <th className="px-4 py-3 font-semibold text-center">دمج الصفوف</th>
                                    <th className="px-4 py-3 font-semibold text-center">الحالة</th>
                                    <th className="px-4 py-3 font-semibold text-center">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200 dark:divide-slate-700/60 bg-white dark:bg-slate-900">
                                {hallRows.map((hall) => (
                                    <tr key={hall.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                        <td className="px-4 py-3">
                                            <div className="font-bold text-slate-900 dark:text-white">{hall.name}</div>
                                            {hall.code && <div className="text-[11px] text-slate-500 font-mono">{hall.code}</div>}
                                        </td>
                                        <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                            {[hall.building, hall.floor].filter(Boolean).join(' • ') || '-'}
                                        </td>
                                        {isAdmin && (
                                            <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{hall.branch?.name || '-'}</td>
                                        )}
                                        <td className="px-4 py-3 text-center">
                                            <span className="erp-badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                {genderLabel(hall.gender_scope)}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-center tabular-nums">
                                            <span className="inline-flex items-center gap-1 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                <Users className="w-3.5 h-3.5 text-slate-400" />
                                                {hall.capacity} / <strong className="text-emerald-700 dark:text-emerald-400">{hall.effective_capacity || hall.capacity}</strong>
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-center">
                                            <span className={`erp-badge ${hall.allow_mixed_grades ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'}`}>
                                                {hall.allow_mixed_grades ? 'مسموح' : 'صف واحد'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-center">
                                            <span className={`erp-badge ${hall.is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300'}`}>
                                                {hall.is_active ? 'نشطة' : 'معطلة'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-center gap-1">
                                                <button onClick={() => openEdit(hall)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300" title="تعديل">
                                                    <Edit3 className="w-3.5 h-3.5" />
                                                </button>
                                                <button onClick={() => handleDelete(hall)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:bg-red-50 dark:hover:bg-red-900/20 text-red-600" title="حذف">
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {hallRows.length === 0 && (
                                    <tr>
                                        <td colSpan={isAdmin ? 8 : 7} className="px-4 py-10 text-center text-xs text-slate-500">
                                            {hasActiveFilters
                                                ? 'لا توجد قاعات مطابقة لخيارات التصفية الحالية.'
                                                : 'لا توجد قاعات مضافة بعد. اضغط «إضافة قاعة» لإنشاء أول قاعة اختبار.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination Footer */}
                    {halls && !Array.isArray(halls) && halls.total > 0 && (
                        <div className="px-4 py-3 bg-slate-50/70 dark:bg-slate-800/40 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-slate-600 dark:text-slate-300">
                            <div className="tabular-nums">
                                عرض <strong>{halls.from}</strong> إلى <strong>{halls.to}</strong> من أصل <strong>{halls.total}</strong> قاعة
                            </div>
                            {paginationLinks.length > 3 && (
                                <div className="flex flex-wrap items-center gap-1">
                                    {paginationLinks.map((link, idx) => {
                                        const label = link.label
                                            .replace('&laquo; Previous', 'السابق')
                                            .replace('Next &raquo;', 'التالي')
                                            .replace('&laquo;', '«')
                                            .replace('&raquo;', '»');
                                        if (!link.url) {
                                            return (
                                                <span key={idx} className="px-2.5 py-1 rounded border border-slate-200 dark:border-slate-700 text-slate-400 cursor-not-allowed">
                                                    {label}
                                                </span>
                                            );
                                        }
                                        return (
                                            <Link
                                                key={idx}
                                                href={link.url}
                                                preserveState
                                                preserveScroll
                                                className={`px-2.5 py-1 rounded border tabular-nums transition-colors ${
                                                    link.active
                                                        ? 'bg-emerald-700 border-emerald-700 text-white font-bold'
                                                        : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300'
                                                }`}
                                            >
                                                {label}
                                            </Link>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>

            {/* Create / Edit Modal */}
            {showModal && (
                <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
                    <div className="erp-modal w-full max-w-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px]">
                        <div className="flex items-center justify-between px-5 py-3.5 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                {editing ? 'تعديل قاعة الاختبار' : 'إضافة قاعة اختبار جديدة'}
                            </h3>
                            <button onClick={() => setShowModal(false)} className="text-slate-400 hover:text-slate-600">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <form onSubmit={submit} className="p-5 space-y-3">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="col-span-2">
                                    <label className="block text-xs font-semibold mb-1">اسم القاعة *</label>
                                    <input className="erp-input w-full" value={data.name} onChange={(e) => setData('name', e.target.value)} required placeholder="مثال: قاعة 1" />
                                    {errors.name && <p className="text-xs text-red-600 mt-1">{errors.name}</p>}
                                </div>
                                {isAdmin && (
                                    <div className="col-span-2">
                                        <label className="block text-xs font-semibold mb-1">الفرع *</label>
                                        <SelectInput
                                            value={data.branch_id}
                                            onChange={(val) => setData('branch_id', val ?? '')}
                                            options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                            placeholder="اختر الفرع..."
                                            required
                                        />
                                    </div>
                                )}
                                <div>
                                    <label className="block text-xs font-semibold mb-1">رمز القاعة</label>
                                    <input className="erp-input w-full" value={data.code} onChange={(e) => setData('code', e.target.value)} placeholder="H-01" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">النطاق</label>
                                    <SelectInput
                                        value={data.gender_scope}
                                        onChange={(val) => setData('gender_scope', val || 'all')}
                                        options={[
                                            { value: 'all', label: 'عام' },
                                            { value: 'male', label: 'بنين' },
                                            { value: 'female', label: 'بنات' },
                                        ]}
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">المبنى</label>
                                    <input className="erp-input w-full" value={data.building} onChange={(e) => setData('building', e.target.value)} placeholder="المبنى الرئيسي" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الدور</label>
                                    <input className="erp-input w-full" value={data.floor} onChange={(e) => setData('floor', e.target.value)} placeholder="الدور الأول" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">السعة الإجمالية *</label>
                                    <input type="number" min="1" className="erp-input w-full tabular-nums" value={data.capacity} onChange={(e) => setData('capacity', e.target.value)} required />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">السعة الفعلية للاختبار (بالتباعد)</label>
                                    <input type="number" min="1" max={data.capacity} className="erp-input w-full tabular-nums" value={data.effective_capacity} onChange={(e) => setData('effective_capacity', e.target.value)} />
                                    {errors.effective_capacity && <p className="text-xs text-red-600 mt-1">{errors.effective_capacity}</p>}
                                </div>
                                <div className="col-span-2 flex flex-wrap gap-4 pt-1">
                                    <label className="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                                        <input type="checkbox" checked={data.allow_mixed_grades} onChange={(e) => setData('allow_mixed_grades', e.target.checked)} className="rounded" />
                                        السماح بدمج طلاب من صفوف/شعب مختلفة في نفس القاعة
                                    </label>
                                    <label className="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                                        <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="rounded" />
                                        القاعة نشطة ومتاحة
                                    </label>
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setShowModal(false)} className="erp-btn border border-slate-200 dark:border-slate-700 px-4 py-2 text-xs">إلغاء</button>
                                <button type="submit" disabled={processing} className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-5 py-2 text-xs font-bold">
                                    {processing ? 'جاري الحفظ...' : 'حفظ'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
