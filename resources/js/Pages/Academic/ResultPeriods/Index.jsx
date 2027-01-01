import React, { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, useForm, router, Link } from '@inertiajs/react';
import {
    Plus, Edit2, Trash2, Calendar as CalendarIcon, Search, X, Save,
    RotateCcw, ChevronRight, ChevronLeft
} from 'lucide-react';
import Modal from '@/Components/Modal';
import SelectInput from '@/Components/SelectInput';
import FlatpickrInput from '@/Components/FlatpickrInput';

export default function ResultPeriods({ periods, semesters = [], branches = [], isAdmin, filters = {} }) {
    const [showModal, setShowModal] = useState(false);
    const [editingPeriod, setEditingPeriod] = useState(null);

    // Filter State
    const [search, setSearch] = useState(filters.search || '');
    const [periodType, setPeriodType] = useState(filters.period_type || '');
    const [semesterId, setSemesterId] = useState(filters.semester_id || '');
    const [status, setStatus] = useState(filters.status || '');
    const [branchId, setBranchId] = useState(filters.branch_id || '');

    const rows = Array.isArray(periods) ? periods : (periods?.data || []);
    const links = Array.isArray(periods) ? [] : (periods?.links || []);
    const totalCount = Array.isArray(periods) ? periods.length : (periods?.total ?? rows.length);
    const fromCount = Array.isArray(periods) ? (rows.length ? 1 : 0) : (periods?.from ?? 0);
    const toCount = Array.isArray(periods) ? rows.length : (periods?.to ?? 0);

    const applyFilters = (overrides = {}) => {
        const params = {
            search,
            period_type: periodType,
            semester_id: semesterId,
            status,
            branch_id: branchId,
            ...overrides,
        };
        const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v != null));
        router.get(route('academic.result-periods.index'), clean, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilters = () => {
        setSearch('');
        setPeriodType('');
        setSemesterId('');
        setStatus('');
        setBranchId('');
        router.get(route('academic.result-periods.index'), {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const hasActiveFilters = Boolean(search || periodType || semesterId || status || branchId);

    const defaultWeeks = Array(4).fill(null).map((_, i) => ({
        name: `الأسبوع ${i + 1}`,
        start_date: '',
        end_date: ''
    }));

    const { data, setData, post, put, delete: destroy, processing, errors, reset } = useForm({
        semester_id: '',
        period_type: 'monthly',
        month_name: '',
        fill_start_date: '',
        fill_end_date: '',
        branch_id: '',
        weeks_dates: defaultWeeks,
    });

    const calculateWeeks = (start, end) => {
        if (!start || !end) return defaultWeeks;
        const startDate = new Date(start);
        const endDate = new Date(end);
        if (startDate >= endDate) return defaultWeeks;

        const totalDays = Math.floor((endDate - startDate) / (1000 * 60 * 60 * 24)) + 1;
        const daysPerWeek = Math.floor(totalDays / 4);
        let currentStart = new Date(startDate);

        return Array(4).fill(null).map((_, i) => {
            const weekStart = new Date(currentStart);
            let weekEnd = new Date(currentStart);

            if (i === 3) {
                weekEnd = new Date(endDate);
            } else {
                weekEnd.setDate(weekStart.getDate() + daysPerWeek - 1);
            }

            currentStart = new Date(weekEnd);
            currentStart.setDate(currentStart.getDate() + 1);

            return {
                name: `الأسبوع ${i + 1}`,
                start_date: weekStart.toISOString().split('T')[0],
                end_date: weekEnd.toISOString().split('T')[0]
            };
        });
    };

    const normalizeDateStr = (val) => (val ? String(val).slice(0, 10) : '');

    const formatSemesterLabel = (s, includeBranch = false) => {
        const yName = s.academic_year?.name || s.academic_year?.year_name;
        const bName = s.academic_year?.branch?.name;
        return `${s.name}${yName ? ` — ${yName}` : ''}${includeBranch && bName ? ` (${bName})` : ''}`;
    };

    const filterSemesters = isAdmin && branchId
        ? semesters.filter((s) => String(s.academic_year?.branch_id) === String(branchId))
        : semesters;

    const openModal = (period = null) => {
        setEditingPeriod(period);
        if (period) {
            setData({
                semester_id: period.semester_id,
                period_type: period.period_type || 'monthly',
                month_name: period.month_name,
                fill_start_date: normalizeDateStr(period.fill_start_date),
                fill_end_date: normalizeDateStr(period.fill_end_date),
                branch_id: period.branch_id || '',
                weeks_dates: period.weeks_dates || defaultWeeks,
            });
        } else {
            reset();
            if (isAdmin && branchId) {
                setData((prev) => ({ ...prev, branch_id: branchId, semester_id: '' }));
            }
        }
        setShowModal(true);
    };

    const closeModal = () => {
        setShowModal(false);
        setEditingPeriod(null);
        reset();
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (editingPeriod) {
            put(route('academic.result-periods.update', editingPeriod.id), {
                onSuccess: () => closeModal(),
            });
        } else {
            post(route('academic.result-periods.store'), {
                onSuccess: () => closeModal(),
            });
        }
    };

    const handleDelete = (id) => {
        if (confirm('هل أنت متأكد من حذف هذه الفترة؟')) {
            destroy(route('academic.result-periods.destroy', id));
        }
    };

    return (
        <AdminLayout activeMenu="فترات الرصد">
            <Head title="إدارة فترات الرصد" />

            <div className="space-y-6 animate-fade-in">
                {/* Unified Header */}
                <div className="erp-page-header">
                    <div className="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div className="erp-page-header-icon">
                                <CalendarIcon size={24} strokeWidth={1.8} />
                            </div>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                                        فترات الرصد
                                    </h1>
                                    <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/25 tabular-nums">
                                        {totalCount} فترة
                                    </span>
                                </div>
                                <p className="text-xs sm:text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                    إدارة الفترات الزمنية المسموح فيها برصد الدرجات ومواعيد الاختبارات
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={() => openModal()}
                            className="erp-btn erp-btn-primary shrink-0"
                        >
                            <Plus size={16} />
                            <span>إضافة فترة رصد</span>
                        </button>
                    </div>
                </div>

                {/* Filters Bar */}
                <div className="erp-card p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className={`grid grid-cols-1 sm:grid-cols-2 ${isAdmin ? 'xl:grid-cols-6' : 'xl:grid-cols-5'} gap-3 items-end`}
                    >
                        <div className="sm:col-span-2 xl:col-span-1">
                            <label className="erp-label text-xs">بحث بالاسم</label>
                            <div className="relative">
                                <Search size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="اسم الفترة..."
                                    className="erp-input pr-9 !min-h-[38px] !py-1.5 text-sm"
                                />
                            </div>
                        </div>

                        <div>
                            <label className="erp-label text-xs">نوع الفترة</label>
                            <SelectInput
                                value={periodType}
                                onChange={(val) => {
                                    setPeriodType(val ?? '');
                                    applyFilters({ period_type: val ?? '' });
                                }}
                                options={[
                                    { value: '', label: 'الكل' },
                                    { value: 'monthly', label: 'رصد درجات شهري' },
                                    { value: 'midterm', label: 'اختبار نصفي' },
                                    { value: 'semester_final', label: 'اختبار نهاية الفصل' },
                                    { value: 'exam', label: 'موعد امتحانات (عام)' },
                                ]}
                                placeholder="الكل"
                            />
                        </div>

                        <div>
                            <label className="erp-label text-xs">الفصل الدراسي</label>
                            <SelectInput
                                value={semesterId}
                                onChange={(val) => {
                                    setSemesterId(val ?? '');
                                    applyFilters({ semester_id: val ?? '' });
                                }}
                                options={[
                                    { value: '', label: 'جميع الفصول' },
                                    ...filterSemesters.map((s) => ({
                                        value: s.id,
                                        label: formatSemesterLabel(s, isAdmin && !branchId),
                                    })),
                                ]}
                                placeholder="جميع الفصول"
                            />
                        </div>

                        <div>
                            <label className="erp-label text-xs">الحالة</label>
                            <SelectInput
                                value={status}
                                onChange={(val) => {
                                    setStatus(val ?? '');
                                    applyFilters({ status: val ?? '' });
                                }}
                                options={[
                                    { value: '', label: 'جميع الحالات' },
                                    { value: 'open', label: 'مفتوحة للرصد' },
                                    { value: 'scheduled', label: 'مجدولة' },
                                    { value: 'closed', label: 'مغلقة' },
                                ]}
                                placeholder="جميع الحالات"
                            />
                        </div>

                        {isAdmin && (
                            <div>
                                <label className="erp-label text-xs">الفرع</label>
                                <SelectInput
                                    value={branchId}
                                    onChange={(val) => {
                                        setBranchId(val ?? '');
                                        setSemesterId('');
                                        applyFilters({ branch_id: val ?? '', semester_id: '' });
                                    }}
                                    options={[
                                        { value: '', label: 'جميع الفروع' },
                                        ...branches.map((b) => ({ value: b.id, label: b.name })),
                                    ]}
                                    placeholder="جميع الفروع"
                                />
                            </div>
                        )}

                        <div className="flex items-center gap-2">
                            <button type="submit" className="erp-btn erp-btn-primary flex-1 !min-h-[38px] !py-1.5 text-xs">
                                <Search size={14} />
                                <span>بحث</span>
                            </button>
                            {hasActiveFilters && (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    title="إعادة ضبط الفلاتر"
                                    className="erp-btn erp-btn-secondary !min-h-[38px] !py-1.5 !px-3 text-xs"
                                >
                                    <RotateCcw size={14} />
                                </button>
                            )}
                        </div>
                    </form>
                </div>

                {/* Table */}
                <div className="erp-table-wrapper">
                    <div className="erp-table-scroll">
                        <table className="erp-table">
                            <thead>
                                <tr>
                                    <th>اسم الفترة</th>
                                    <th>النوع</th>
                                    <th>الفصل الدراسي</th>
                                    {isAdmin && <th>الفرع</th>}
                                    <th className="text-center">بداية الرصد</th>
                                    <th className="text-center">نهاية الرصد</th>
                                    <th className="text-center">الحالة</th>
                                    <th className="text-center">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((period) => {
                                    const now = new Date().toISOString().split('T')[0];
                                    const startDate = normalizeDateStr(period.fill_start_date);
                                    const endDate = normalizeDateStr(period.fill_end_date);
                                    const isOpen = now >= startDate && now <= endDate;
                                    const isPast = now > endDate;
                                    const isFuture = now < startDate;
                                    const yearName = period.semester?.academic_year?.name || period.semester?.academic_year?.year_name;

                                    return (
                                        <tr key={period.id}>
                                            <td className="font-bold text-slate-900 dark:text-white whitespace-nowrap">
                                                {period.month_name}
                                            </td>
                                            <td className="whitespace-nowrap">
                                                <span className={`inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border ${
                                                    period.period_type === 'monthly'
                                                        ? 'bg-primary-50 text-primary-700 border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/25'
                                                        : period.period_type === 'midterm'
                                                        ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25'
                                                        : period.period_type === 'semester_final'
                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25'
                                                        : 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/25'
                                                }`}>
                                                    {period.period_type === 'monthly'
                                                        ? 'رصد درجات شهري'
                                                        : period.period_type === 'midterm'
                                                        ? 'اختبار نصفي'
                                                        : period.period_type === 'semester_final'
                                                        ? 'اختبار نهاية الفصل'
                                                        : 'موعد امتحانات (عام)'}
                                                </span>
                                            </td>
                                            <td className="whitespace-nowrap">
                                                {period.semester?.name}{yearName ? ` (${yearName})` : ''}
                                            </td>
                                            {isAdmin && (
                                                <td className="whitespace-nowrap">{period.branch?.name || '-'}</td>
                                            )}
                                            <td className="text-center font-mono text-xs tabular-nums whitespace-nowrap">
                                                {startDate}
                                            </td>
                                            <td className="text-center font-mono text-xs tabular-nums whitespace-nowrap">
                                                {endDate}
                                            </td>
                                            <td className="text-center whitespace-nowrap">
                                                {isOpen && (
                                                    <span className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25">
                                                        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" />
                                                        مفتوحة للرصد
                                                    </span>
                                                )}
                                                {isPast && (
                                                    <span className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                        <span className="w-1.5 h-1.5 rounded-full bg-slate-400" />
                                                        مغلقة
                                                    </span>
                                                )}
                                                {isFuture && (
                                                    <span className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/25">
                                                        <span className="w-1.5 h-1.5 rounded-full bg-sky-500" />
                                                        مجدولة
                                                    </span>
                                                )}
                                            </td>
                                            <td className="text-center whitespace-nowrap">
                                                <div className="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => openModal(period)}
                                                        className="erp-action-btn edit"
                                                        title="تعديل"
                                                    >
                                                        <Edit2 size={14} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(period.id)}
                                                        className="erp-action-btn delete"
                                                        title="حذف"
                                                    >
                                                        <Trash2 size={14} />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}

                                {rows.length === 0 && (
                                    <tr>
                                        <td colSpan={isAdmin ? 8 : 7} className="px-6 py-12 text-center text-slate-500 dark:text-slate-400">
                                            لا توجد فترات رصد مطابقة.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    {links.length > 3 && (
                        <div className="px-5 py-3.5 border-t border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/40 flex flex-col sm:flex-row items-center justify-between gap-3">
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                                عرض <span className="font-bold text-slate-800 dark:text-white">{fromCount}</span> إلى{' '}
                                <span className="font-bold text-slate-800 dark:text-white">{toCount}</span> من أصل{' '}
                                <span className="font-bold text-slate-800 dark:text-white">{totalCount}</span> فترة
                            </p>

                            <nav className="flex flex-wrap items-center gap-1" aria-label="التنقل بين الصفحات">
                                {links.map((link, idx) => {
                                    const labelText = link.label
                                        .replace('&laquo; Previous', 'السابق')
                                        .replace('Next &raquo;', 'التالي')
                                        .replace('&laquo;', '')
                                        .replace('&raquo;', '')
                                        .trim();

                                    if (!link.url) {
                                        return (
                                            <span
                                                key={idx}
                                                className="px-2.5 py-1.5 rounded text-xs font-semibold text-slate-300 dark:text-slate-600 border border-slate-200/60 dark:border-slate-800 cursor-not-allowed select-none"
                                            >
                                                {labelText}
                                            </span>
                                        );
                                    }

                                    return (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            preserveScroll
                                            preserveState
                                            className={`px-2.5 py-1.5 rounded text-xs font-bold border transition-colors tabular-nums ${
                                                link.active
                                                    ? 'bg-primary-600 text-white border-primary-600'
                                                    : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'
                                            }`}
                                        >
                                            {labelText}
                                        </Link>
                                    );
                                })}
                            </nav>
                        </div>
                    )}
                </div>
            </div>

            {/* Add / Edit Modal */}
            <Modal show={showModal} onClose={closeModal} maxWidth="2xl">
                <form onSubmit={handleSubmit} className="flex flex-col max-h-[90vh]">
                    <div className="flex justify-between items-center px-6 py-4 border-b border-slate-200 dark:border-slate-800 shrink-0 bg-slate-50 dark:bg-slate-900/50 sticky top-0 z-10">
                        <h2 className="text-base font-black text-slate-900 dark:text-white">
                            {editingPeriod ? 'تعديل فترة الرصد' : 'إضافة فترة رصد'}
                        </h2>
                        <button
                            type="button"
                            onClick={closeModal}
                            className="w-8 h-8 rounded-md flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 dark:hover:bg-slate-800 transition-colors"
                        >
                            <X className="w-5 h-5" />
                        </button>
                    </div>

                    <div className="p-6 overflow-y-auto space-y-4 grow">
                        {Object.keys(errors).length > 0 && (
                            <div className="rounded-lg border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-950/60 p-3 text-xs font-bold text-red-800 dark:text-red-200 space-y-1">
                                <div>يرجى مراجعة الأخطاء التالية:</div>
                                <ul className="list-disc pr-4 space-y-0.5 font-semibold">
                                    {Object.values(errors).map((err, idx) => (
                                        <li key={idx}>{Array.isArray(err) ? err[0] : String(err)}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {isAdmin && (
                            <div>
                                <label className="erp-label">الفرع</label>
                                <SelectInput
                                    value={data.branch_id}
                                    onChange={(val) => {
                                        const nextBranchId = val ?? '';
                                        setData((prev) => {
                                            const currentSem = semesters.find((s) => String(s.id) === String(prev.semester_id));
                                            const keepSem = currentSem && String(currentSem.academic_year?.branch_id) === String(nextBranchId);
                                            return {
                                                ...prev,
                                                branch_id: nextBranchId,
                                                semester_id: keepSem ? prev.semester_id : '',
                                            };
                                        });
                                    }}
                                    options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                    placeholder="اختر الفرع..."
                                />
                                {errors.branch_id && <p className="mt-1 text-xs font-bold text-rose-500">{errors.branch_id}</p>}
                            </div>
                        )}

                        <div>
                            <label className="erp-label">الفصل الدراسي</label>
                            <SelectInput
                                value={data.semester_id}
                                onChange={(val) => setData('semester_id', val)}
                                options={(isAdmin
                                    ? (data.branch_id
                                        ? semesters.filter((s) => String(s.academic_year?.branch_id) === String(data.branch_id))
                                        : [])
                                    : semesters
                                ).map((s) => ({ value: s.id, label: formatSemesterLabel(s, false) }))}
                                placeholder={isAdmin && !data.branch_id ? 'اختر الفرع أولاً...' : 'اختر الفصل الدراسي...'}
                            />
                            {errors.semester_id && <p className="mt-1 text-xs font-bold text-rose-500">{errors.semester_id}</p>}
                        </div>

                        <div>
                            <label className="erp-label">نوع الفترة</label>
                            <SelectInput
                                value={data.period_type}
                                onChange={(val) => {
                                    setData((prev) => ({
                                        ...prev,
                                        period_type: val,
                                        weeks_dates:
                                            val === 'monthly' && prev.fill_start_date && prev.fill_end_date
                                                ? prev.weeks_dates && prev.weeks_dates[0]?.start_date
                                                    ? prev.weeks_dates
                                                    : calculateWeeks(prev.fill_start_date, prev.fill_end_date)
                                                : prev.weeks_dates,
                                    }));
                                }}
                                options={[
                                    { value: 'monthly', label: 'رصد درجات شهري' },
                                    { value: 'midterm', label: 'اختبار نصفي' },
                                    { value: 'semester_final', label: 'اختبار نهاية الفصل' },
                                    { value: 'exam', label: 'موعد امتحانات (عام)' },
                                ]}
                                placeholder="اختر نوع الفترة..."
                            />
                            {errors.period_type && <p className="mt-1 text-xs font-bold text-rose-500">{errors.period_type}</p>}
                        </div>

                        <div>
                            <label className="erp-label">اسم الفترة (مثال: الشهر الأول، منتصف الفصل)</label>
                            <input
                                type="text"
                                value={data.month_name}
                                onChange={(e) => setData('month_name', e.target.value)}
                                className="erp-input font-semibold"
                                placeholder="أدخل اسم الفترة..."
                            />
                            {errors.month_name && <p className="mt-1 text-xs font-bold text-rose-500">{errors.month_name}</p>}
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label className="erp-label">بداية فترة الرصد</label>
                                <FlatpickrInput
                                    type="date"
                                    value={data.fill_start_date || ''}
                                    onChange={(date) => {
                                        setData((prev) => ({
                                            ...prev,
                                            fill_start_date: date,
                                            weeks_dates:
                                                prev.period_type === 'monthly' && prev.fill_end_date
                                                    ? calculateWeeks(date, prev.fill_end_date)
                                                    : prev.weeks_dates,
                                        }));
                                    }}
                                    className="erp-input font-semibold"
                                />
                                {errors.fill_start_date && <p className="mt-1 text-xs font-bold text-rose-500">{errors.fill_start_date}</p>}
                            </div>
                            <div>
                                <label className="erp-label">نهاية فترة الرصد (إغلاق نهائي)</label>
                                <FlatpickrInput
                                    type="date"
                                    value={data.fill_end_date || ''}
                                    onChange={(date) => {
                                        setData((prev) => ({
                                            ...prev,
                                            fill_end_date: date,
                                            weeks_dates:
                                                prev.period_type === 'monthly' && prev.fill_start_date
                                                    ? calculateWeeks(prev.fill_start_date, date)
                                                    : prev.weeks_dates,
                                        }));
                                    }}
                                    className="erp-input font-semibold"
                                />
                                {errors.fill_end_date && <p className="mt-1 text-xs font-bold text-rose-500">{errors.fill_end_date}</p>}
                            </div>
                        </div>

                        {data.period_type === 'monthly' && (
                            <div className="pt-4 border-t border-slate-200 dark:border-slate-700">
                                <h3 className="font-bold text-sm text-slate-800 dark:text-white mb-3">
                                    تقسيم أسابيع الشهر (إلزامي 4 أسابيع)
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    {data.weeks_dates.map((week, idx) => (
                                        <div
                                            key={idx}
                                            className="bg-slate-50 dark:bg-slate-900/50 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700"
                                        >
                                            <p className="font-bold text-xs text-slate-600 dark:text-slate-300 mb-2.5">{week.name}</p>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-500 mb-1">البداية</label>
                                                    <FlatpickrInput
                                                        type="date"
                                                        value={week.start_date || ''}
                                                        onChange={(date) => {
                                                            const newWeeks = [...data.weeks_dates];
                                                            newWeeks[idx].start_date = date;
                                                            setData('weeks_dates', newWeeks);
                                                        }}
                                                        className="erp-input !min-h-[36px] !py-1.5 text-xs"
                                                    />
                                                    {errors[`weeks_dates.${idx}.start_date`] && (
                                                        <p className="mt-1 text-[11px] font-bold text-rose-500">
                                                            {errors[`weeks_dates.${idx}.start_date`]}
                                                        </p>
                                                    )}
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-500 mb-1">النهاية</label>
                                                    <FlatpickrInput
                                                        type="date"
                                                        value={week.end_date || ''}
                                                        onChange={(date) => {
                                                            const newWeeks = [...data.weeks_dates];
                                                            newWeeks[idx].end_date = date;
                                                            setData('weeks_dates', newWeeks);
                                                        }}
                                                        className="erp-input !min-h-[36px] !py-1.5 text-xs"
                                                    />
                                                    {errors[`weeks_dates.${idx}.end_date`] && (
                                                        <p className="mt-1 text-[11px] font-bold text-rose-500">
                                                            {errors[`weeks_dates.${idx}.end_date`]}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="px-6 py-4 flex justify-end gap-2 border-t border-slate-200 dark:border-slate-800 shrink-0 bg-slate-50 dark:bg-slate-900/50 sticky bottom-0 z-10">
                        <button type="button" onClick={closeModal} className="erp-btn erp-btn-secondary">
                            إلغاء
                        </button>
                        <button type="submit" disabled={processing} className="erp-btn erp-btn-primary disabled:opacity-60">
                            <Save size={15} />
                            <span>{processing ? 'جاري الحفظ...' : 'حفظ'}</span>
                        </button>
                    </div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
