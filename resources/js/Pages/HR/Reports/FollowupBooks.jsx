import React, { useState, useEffect } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    Filter, Calendar, Users, Search, X,
    AlertTriangle, ChevronDown, XCircle, Clock, CheckCircle, Loader2,
    ClipboardList, Settings, Download, Monitor, Smartphone
} from 'lucide-react';
import Select from 'react-select';
import ReportPrintLayout from '@/Components/Reports/ReportPrintLayout';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, Legend, ResponsiveContainer } from 'recharts';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import FlatpickrInput from '@/Components/FlatpickrInput';
import Swal from 'sweetalert2';

const formatDateStr = (dateString) => {
    if (!dateString) return '';
    const parts = dateString.split('-');
    if (parts.length === 3) {
        return `${parts[2]}/${parts[1]}/${parts[0]}`;
    }
    return dateString;
};

export default function FollowupBooksReport({
    auth,
    teachers = [],
    kpis = {},
    departmentChartData = [],
    departments = [],
    allTeachers = [],
    timeLimit = '14:00',
    periodStart = '',
    periodEnd = '',
    filters = {}
}) {
    const safeTeachers = Array.isArray(teachers) ? teachers : (teachers ? Object.values(teachers) : []);
    const safeDepartments = Array.isArray(departments) ? departments : (departments ? Object.values(departments) : []);
    const safeAllTeachers = Array.isArray(allTeachers) ? allTeachers : (allTeachers ? Object.values(allTeachers) : []);
    const safeChartData = Array.isArray(departmentChartData) ? departmentChartData : (departmentChartData ? Object.values(departmentChartData) : []);

    const [startDate, setStartDate] = useState(filters?.start_date || periodStart || '');
    const [endDate, setEndDate] = useState(filters?.end_date || periodEnd || '');
    const [selectedDepartment, setSelectedDepartment] = useState(
        filters?.department_id ? { value: filters.department_id, label: safeDepartments.find(d => d.id == filters.department_id)?.name } : null
    );
    const [selectedTeacher, setSelectedTeacher] = useState(
        filters?.employee_id ? { value: filters.employee_id, label: safeAllTeachers.find(t => t.id == filters.employee_id)?.name } : null
    );
    const [isGeneratingPdf, setIsGeneratingPdf] = useState(false);
    const [isSettingsModalOpen, setIsSettingsModalOpen] = useState(false);

    const statusOptions = [
        { value: 'uploaded', label: 'مرفوع في الوقت' },
        { value: 'late', label: 'مرفوع متأخر' },
        { value: 'pending', label: 'غير مرفوع (تقصير)' }
    ];

    const initialStatuses = filters.statuses
        ? (Array.isArray(filters.statuses) ? filters.statuses : filters.statuses.split(',')).map(v => statusOptions.find(o => o.value === v)).filter(Boolean)
        : statusOptions;

    const [selectedStatuses, setSelectedStatuses] = useState(initialStatuses);
    const [violatorsOnly, setViolatorsOnly] = useState(filters.violators_only === true || filters.violators_only === 'true');
    const [showFilters, setShowFilters] = useState(false);

    const { data: settingsData, setData: setSettingsData, post: postSettings, processing: settingsProcessing, errors: settingsErrors, reset: resetSettings } = useForm({
        time_limit: timeLimit || '14:00',
    });

    const [printSettings, setPrintSettings] = useState(() => {
        const defaultSettings = {
            title: 'تقرير رفع دفاتر المتابعة',
            showKPIs: true,
            showDetails: true,
            orientation: 'portrait',
            ecoMode: false,
            watermark: 'none',
            paperSize: 'A4',
            margins: 'normal',
            scale: 1,
            pagesPerSheet: 1,
            brandColor: '#63a22f',
        };
        try {
            const saved = localStorage.getItem('followupBooksReportPrintSettings');
            if (saved) return { ...defaultSettings, ...JSON.parse(saved) };
        } catch (e) {}
        return defaultSettings;
    });

    useEffect(() => {
        localStorage.setItem('followupBooksReportPrintSettings', JSON.stringify(printSettings));
    }, [printSettings]);

    const totalExpected = kpis?.total_expected || 0;
    const totalDashboard = kpis?.total_dashboard || 0;
    const totalApp = kpis?.total_app || 0;
    const totalLate = kpis?.total_late || 0;
    const totalDeficit = kpis?.total_deficit || 0;

    const chartData = safeChartData || [];

    let sortedTeachers = [...safeTeachers].sort((a, b) => (b.deficit_count + b.late_uploads) - (a.deficit_count + a.late_uploads));

    if (violatorsOnly) {
        sortedTeachers = sortedTeachers.filter(t => t.deficit_count > 0 || t.late_uploads > 0);
    }

    const getTargetRoute = () => route('hr.reports.followup-books');

    const handleFilter = (e) => {
        if (e) e.preventDefault();
        router.get(getTargetRoute(), {
            start_date: startDate,
            end_date: endDate,
            department_id: selectedDepartment?.value || '',
            employee_id: selectedTeacher?.value || '',
            statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
            violators_only: violatorsOnly,
            search: filters.search || ''
        }, { preserveState: true });
    };

    const clearFilters = () => {
        setStartDate('');
        setEndDate('');
        setSelectedDepartment(null);
        setSelectedTeacher(null);
        setSelectedStatuses(statusOptions);
        setViolatorsOnly(false);
        router.get(getTargetRoute());
    };

    const removeFilter = (filterId) => {
        if (filterId === 'violators') {
            setViolatorsOnly(false);
            router.get(getTargetRoute(), {
                start_date: startDate,
                end_date: endDate,
                department_id: selectedDepartment?.value || '',
                employee_id: selectedTeacher?.value || '',
                statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
                violators_only: false
            }, { preserveState: true });
            return;
        }

        let newStartDate = startDate;
        let newEndDate = endDate;
        let newDepartment = selectedDepartment;
        let newTeacher = selectedTeacher;
        let newStatuses = selectedStatuses;

        if (filterId === 'date') { newStartDate = ''; newEndDate = ''; setStartDate(''); setEndDate(''); }
        if (filterId === 'department') { newDepartment = null; setSelectedDepartment(null); }
        if (filterId === 'teacher') { newTeacher = null; setSelectedTeacher(null); }
        if (filterId === 'status') { newStatuses = statusOptions; setSelectedStatuses(statusOptions); }

        router.get(getTargetRoute(), {
            start_date: newStartDate,
            end_date: newEndDate,
            department_id: newDepartment?.value || '',
            employee_id: newTeacher?.value || '',
            statuses: newStatuses && newStatuses.length < statusOptions.length ? newStatuses.map(s => s.value).join(',') : '',
            violators_only: violatorsOnly
        }, { preserveState: true });
    };

    const activeFilters = [];
    if (startDate || endDate) activeFilters.push({ id: 'date', label: `التاريخ: ${startDate || 'الكل'} إلى ${endDate || 'الكل'}` });
    if (selectedDepartment) activeFilters.push({ id: 'department', label: `القسم: ${selectedDepartment.label}` });
    if (selectedTeacher) activeFilters.push({ id: 'teacher', label: `المعلم: ${selectedTeacher.label}` });
    if (selectedStatuses && selectedStatuses.length > 0 && selectedStatuses.length < statusOptions.length) {
        activeFilters.push({ id: 'status', label: `الحالات: ${selectedStatuses.map(s => s.label).join(', ')}` });
    }
    if (violatorsOnly) activeFilters.push({ id: 'violators', label: `المتقاعسين / غير المنضبطين فقط` });

    const setPresetDate = (preset) => {
        const today = new Date();
        let start = new Date(today);
        let end = new Date(today);

        if (preset === 'week') {
            start.setDate(today.getDate() - today.getDay());
        } else if (preset === 'month') {
            start.setDate(1);
        } else if (preset === 'last_month') {
            start.setMonth(today.getMonth() - 1);
            start.setDate(1);
            end = new Date(today.getFullYear(), today.getMonth(), 0);
        } else if (preset === 'semester') {
            start.setMonth(today.getMonth() - 4);
        }

        const formatDate = (d) => {
            let month = '' + (d.getMonth() + 1);
            let day = '' + d.getDate();
            const year = d.getFullYear();
            if (month.length < 2) month = '0' + month;
            if (day.length < 2) day = '0' + day;
            return [year, month, day].join('-');
        };
        setStartDate(formatDate(start));
        setEndDate(formatDate(end));
    };

    const handleExportCSV = () => {
        const queryParams = new URLSearchParams({
            search: filters.search || '',
            start_date: startDate || '',
            end_date: endDate || '',
            department_id: selectedDepartment?.value || filters.department_id || '',
            employee_id: selectedTeacher?.value || '',
            statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
            violators_only: violatorsOnly ? '1' : '0',
        }).toString();
        window.location.href = `${route('hr.reports.followup-books.export')}?${queryParams}`;
    };

    const openSettingsModal = () => setIsSettingsModalOpen(true);
    const closeSettingsModal = () => { setIsSettingsModalOpen(false); resetSettings(); };

    const submitSettings = (e) => {
        e.preventDefault();
        postSettings(route('academic.followup-books.settings'), {
            onSuccess: () => {
                closeSettingsModal();
                Swal.fire({
                    icon: 'success',
                    title: 'تم الحفظ',
                    text: 'تم حفظ موعد تسليم دفاتر المتابعة اليومي بنجاح',
                    confirmButtonText: 'حسناً',
                    confirmButtonColor: '#10b981',
                });
            },
        });
    };

    const handleDownloadPDF = async () => {
        if (!selectedTeacher?.value) {
            const startStr = startDate || periodStart;
            const endStr = endDate || periodEnd;
            if (startStr && endStr) {
                const start = new Date(startStr);
                const end = new Date(endStr);
                const diffTime = Math.abs(end - start);
                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

                if (diffDays > 15) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'نطاق زمني كبير جداً',
                        text: 'لا يمكن تصدير التقرير كملف PDF لجميع المعلمين لنطاق زمني يتجاوز 15 يوماً دفعة واحدة لتجنب الضغط على الخادم. يرجى تضييق النطاق الزمني أو اختيار معلم محدد.',
                        confirmButtonText: 'حسناً فهمت',
                        confirmButtonColor: '#f59e0b',
                    });
                    return;
                }
            }
        }

        setIsGeneratingPdf(true);
        try {
            const params = new URLSearchParams({
                search: filters.search || '',
                start_date: startDate || '',
                end_date: endDate || '',
                department_id: selectedDepartment?.value || filters.department_id || '',
                employee_id: selectedTeacher?.value || '',
                statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
                violators_only: violatorsOnly ? '1' : '0',
                printSettings: JSON.stringify(printSettings)
            });

            window.location.href = route('hr.reports.followup-books.pdf') + '?' + params.toString();
        } catch (error) {
            console.error('Error generating PDF:', error);
            alert('حدث خطأ أثناء طلب الملف.');
        } finally {
            setIsGeneratingPdf(false);
        }
    };

    const customSelectStyles = {
        control: (base, state) => ({
            ...base,
            minHeight: '42px',
            borderRadius: '0.75rem',
            borderColor: state.isFocused ? '#10b981' : '#e2e8f0',
            backgroundColor: state.isFocused ? '#ffffff' : '#f8fafc',
            boxShadow: state.isFocused ? '0 0 0 2px rgba(16, 185, 129, 0.2)' : 'none',
            '&:hover': { borderColor: state.isFocused ? '#10b981' : '#cbd5e1' }
        }),
        menuPortal: base => ({ ...base, zIndex: 9999 }),
        menu: (provided) => ({
            ...provided,
            borderRadius: '0.75rem',
            boxShadow: '0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)',
            overflow: 'hidden',
            border: '1px solid #e2e8f0',
            marginTop: '4px'
        }),
        option: (provided, state) => ({
            ...provided,
            backgroundColor: state.isSelected ? '#ecfdf5' : state.isFocused ? '#f8fafc' : 'white',
            color: state.isSelected ? '#047857' : '#334155',
            cursor: 'pointer',
            fontWeight: state.isSelected ? '700' : '500',
            padding: '10px 12px',
            '&:active': { backgroundColor: '#d1fae5' }
        }),
        singleValue: (provided) => ({ ...provided, color: '#334155', fontWeight: '600' }),
        placeholder: (provided) => ({ ...provided, color: '#94a3b8', fontSize: '14px' }),
        multiValue: (base) => ({ ...base, backgroundColor: '#ecfdf5', borderRadius: '0.5rem' }),
        multiValueLabel: (base) => ({ ...base, color: '#047857', fontWeight: 'bold', fontSize: '0.75rem' }),
        multiValueRemove: (base) => ({
            ...base,
            color: '#047857',
            ':hover': { backgroundColor: '#d1fae5', color: '#064e3b', borderRadius: '0 0.5rem 0.5rem 0' },
        }),
    };

    return (
        <AdminLayout user={auth?.user} activeMenu="التقارير">
            <Head title="تقرير رفع دفاتر المتابعة" />

            <div className="space-y-6">
                {/* Header Card */}
                <div className="print:hidden relative overflow-hidden bg-white p-6 rounded-2xl shadow-sm border border-slate-200 mb-2 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-5">
                    <div className="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-primary-600 to-emerald-500 z-20"></div>
                    <div className="absolute top-0 right-0 w-64 h-full bg-gradient-to-l from-primary-50 to-transparent pointer-events-none"></div>

                    <div className="flex items-center gap-4 relative z-10">
                        <div className="p-3.5 bg-white border border-primary-100 shadow-sm rounded-xl text-primary-600 flex-shrink-0 relative overflow-hidden group">
                            <div className="absolute inset-0 bg-primary-50 opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                            <ClipboardList size={28} strokeWidth={2} className="relative z-10" />
                        </div>
                        <div>
                            <h1 className="text-[22px] font-black text-slate-800 tracking-tight mb-1">
                                تقرير رفع دفاتر المتابعة
                            </h1>
                            <p className="text-[13.5px] font-bold text-slate-500">
                                متابعة التزام المعلمين برفع دفاتر المتابعة اليومية ومصدر الرفع والتأخر والتقصير (موعد التسليم: <span className="text-primary-600 font-black" dir="ltr">{timeLimit}</span>)
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5 relative z-10">
                        <button
                            type="button"
                            onClick={handleExportCSV}
                            className="flex items-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all"
                        >
                            <Download size={16} />
                            <span>تصدير CSV</span>
                        </button>
                        <button
                            type="button"
                            onClick={openSettingsModal}
                            className="flex items-center gap-2 px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold shadow-sm transition-all"
                        >
                            <Settings size={16} />
                            <span>موعد التسليم اليومي</span>
                        </button>
                    </div>
                </div>

                {/* Filters Section */}
                <div className="print:hidden bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden relative mb-6">
                    <div className="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-primary-600 to-emerald-500"></div>

                    <div className="p-6">
                        <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-5">
                            <div className="flex items-center gap-4 w-full xl:w-auto">
                                <button
                                    onClick={() => setShowFilters(!showFilters)}
                                    className={`flex items-center gap-3 font-bold px-6 py-3 rounded-xl transition-all duration-300 w-full xl:w-auto ${
                                        showFilters
                                            ? 'bg-primary-50 text-primary-700 shadow-inner'
                                            : 'bg-slate-50 border border-slate-200 text-slate-700 hover:bg-slate-100 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-1.5 rounded-lg transition-colors ${showFilters ? 'bg-primary-100 text-primary-600' : 'bg-white shadow-sm text-slate-500'}`}>
                                        <Filter size={18} strokeWidth={2.5} />
                                    </div>
                                    <span className="text-[15px]">خيارات التصفية المتقدمة</span>
                                    {activeFilters.length > 0 && (
                                        <span className="flex items-center justify-center bg-primary-500 text-white text-xs font-black w-6 h-6 rounded-full mr-2 shadow-sm">
                                            {activeFilters.length}
                                        </span>
                                    )}
                                    <svg className={`w-5 h-5 mr-auto transition-transform duration-300 ${showFilters ? 'rotate-180 text-primary-600' : 'text-slate-400'}`} fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2.5} d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                            </div>

                            <div className="flex bg-slate-100/80 p-1.5 rounded-xl border border-slate-200 overflow-x-auto hide-scrollbar w-full xl:w-auto shadow-inner">
                                <button onClick={() => setPresetDate('today')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all">اليوم</button>
                                <button onClick={() => setPresetDate('week')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all">هذا الأسبوع</button>
                                <button onClick={() => setPresetDate('month')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all">هذا الشهر</button>
                                <button onClick={() => setPresetDate('last_month')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all">الشهر الماضي</button>
                                <button onClick={() => setPresetDate('semester')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all">الفصل الدراسي</button>
                            </div>
                        </div>

                        {activeFilters.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 mt-5 pt-5 border-t border-slate-100">
                                <span className="text-sm font-bold text-slate-500 ml-2">الفلاتر النشطة:</span>
                                {activeFilters.map(filter => (
                                    <span key={filter.id} className="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white border border-primary-200 text-primary-700 text-sm font-bold shadow-sm group">
                                        {filter.label}
                                        <button type="button" onClick={() => removeFilter(filter.id)} className="p-0.5 rounded-full hover:bg-red-50 text-slate-400 group-hover:text-red-500 transition-colors">
                                            <X size={14} strokeWidth={2.5} />
                                        </button>
                                    </span>
                                ))}
                                <button onClick={clearFilters} className="text-sm text-slate-400 hover:text-red-600 font-bold px-3 transition-colors mr-auto flex items-center gap-1">
                                    <X size={14} strokeWidth={2.5} /> مسح جميع الفلاتر
                                </button>
                            </div>
                        )}

                        <div className={`grid transition-all duration-300 ease-in-out ${showFilters ? 'grid-rows-[1fr] opacity-100 mt-6 pt-6 border-t border-slate-100' : 'grid-rows-[0fr] opacity-0'}`}>
                            <div className="overflow-hidden">
                                <form onSubmit={handleFilter} className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5">
                                    <div>
                                        <label className="block text-sm font-semibold text-slate-700 mb-1.5">من تاريخ</label>
                                        <input
                                            type="date"
                                            className="w-full border-slate-200 bg-slate-50/50 rounded-xl focus:bg-white focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all text-sm h-[42px]"
                                            value={startDate}
                                            onChange={(e) => setStartDate(e.target.value)}
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-semibold text-slate-700 mb-1.5">إلى تاريخ</label>
                                        <input
                                            type="date"
                                            className="w-full border-slate-200 bg-slate-50/50 rounded-xl focus:bg-white focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all text-sm h-[42px]"
                                            value={endDate}
                                            onChange={(e) => setEndDate(e.target.value)}
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-semibold text-slate-700 mb-1.5">القسم</label>
                                        <Select classNamePrefix="custom-select"
                                            options={safeDepartments.map(d => ({ value: d.id, label: d.name }))}
                                            value={selectedDepartment}
                                            onChange={setSelectedDepartment}
                                            placeholder="جميع الأقسام..."
                                            isClearable
                                            styles={customSelectStyles}
                                            menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-semibold text-slate-700 mb-1.5">المعلم</label>
                                        <Select classNamePrefix="custom-select"
                                            options={safeAllTeachers.map(t => ({ value: t.id, label: t.name }))}
                                            value={selectedTeacher}
                                            onChange={setSelectedTeacher}
                                            placeholder="ابحث عن معلم..."
                                            isClearable
                                            styles={customSelectStyles}
                                            menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                        />
                                    </div>

                                    <div className="xl:col-span-2">
                                        <label className="block text-sm font-semibold text-slate-700 mb-1.5">حالة الرفع</label>
                                        <Select classNamePrefix="custom-select"
                                            isMulti
                                            options={statusOptions}
                                            value={selectedStatuses}
                                            onChange={setSelectedStatuses}
                                            placeholder="جميع الحالات..."
                                            styles={customSelectStyles}
                                            menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                        />
                                    </div>

                                    <div className="xl:col-span-4 flex flex-col xl:flex-row justify-between items-center gap-4 mt-2">
                                        <div
                                            className={`flex items-center justify-between p-4 rounded-2xl border transition-all duration-300 cursor-pointer w-full xl:w-auto ${violatorsOnly ? 'bg-rose-50/50 border-rose-200 shadow-sm' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'}`}
                                            onClick={() => setViolatorsOnly(!violatorsOnly)}
                                        >
                                            <div className="flex items-center gap-4">
                                                <div className={`relative w-12 h-6 rounded-full transition-colors duration-300 ${violatorsOnly ? 'bg-rose-500' : 'bg-slate-300'}`}>
                                                    <div className={`absolute top-1 bg-white w-4 h-4 rounded-full shadow-sm transition-all duration-300 ${violatorsOnly ? 'left-1' : 'right-1'}`}></div>
                                                </div>
                                                <div>
                                                    <div className={`font-bold text-[15px] leading-none mb-1 ${violatorsOnly ? 'text-rose-700' : 'text-slate-700'}`}>عرض المتقاعسين / غير المنضبطين فقط</div>
                                                    <div className={`text-xs font-semibold ${violatorsOnly ? 'text-rose-500' : 'text-slate-500'}`}>من لديهم تقصير أو تأخير في رفع دفتر المتابعة</div>
                                                </div>
                                            </div>
                                        </div>

                                        <div className="flex gap-3 w-full xl:w-auto">
                                            <button
                                                type="button"
                                                onClick={clearFilters}
                                                className="px-6 py-3 text-slate-500 bg-white border border-slate-200 hover:bg-slate-50 hover:text-slate-700 rounded-xl transition-all font-bold flex items-center justify-center gap-2 flex-1 xl:flex-none shadow-sm"
                                            >
                                                <X size={18} strokeWidth={2.5} />
                                                مسح الفلاتر
                                            </button>
                                            <button
                                                type="submit"
                                                className="px-8 py-3 bg-gradient-to-r from-primary-600 to-primary-500 text-white hover:from-primary-700 hover:to-primary-600 hover:shadow-md hover:-translate-y-0.5 rounded-xl transition-all font-bold shadow-sm flex items-center justify-center gap-2 flex-1 xl:flex-none"
                                            >
                                                <Search size={18} strokeWidth={2.5} />
                                                تطبيق الفلاتر
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Main Content Area */}
                <ReportPrintLayout
                    title={printSettings.title}
                    printSettings={printSettings}
                    setPrintSettings={setPrintSettings}
                    onPrint={() => window.print()}
                    onDownloadPdf={handleDownloadPDF}
                    isGeneratingPdf={isGeneratingPdf}
                    startDate={startDate}
                    endDate={endDate}
                >
                    {/* Executive KPI Summary Cards */}
                    {printSettings.showKPIs && sortedTeachers.length > 0 && (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 print:grid-cols-5 gap-3 mb-8">
                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1" style={{ backgroundColor: `${printSettings.brandColor}15`, color: printSettings.brandColor }}>
                                    <ClipboardList size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">إجمالي الحصص</p>
                                    <p className="text-lg font-black leading-none text-slate-800">{totalExpected}</p>
                                </div>
                            </div>

                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1 bg-sky-50 text-sky-600">
                                    <Monitor size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">الرفع من لوحة التحكم</p>
                                    <p className="text-lg font-black leading-none text-sky-700">{totalDashboard}</p>
                                </div>
                            </div>

                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1 bg-indigo-50 text-indigo-600">
                                    <Smartphone size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">الرفع من التطبيق</p>
                                    <p className="text-lg font-black leading-none text-indigo-700">{totalApp}</p>
                                </div>
                            </div>

                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1 bg-amber-50 text-amber-600">
                                    <Clock size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">الرفع المتأخر</p>
                                    <p className="text-lg font-black leading-none text-amber-700">{totalLate}</p>
                                </div>
                            </div>

                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1 bg-rose-50 text-rose-600">
                                    <AlertTriangle size={18} />
                                </div>
                                <div className="overflow-hidden">
                                    <p className="text-slate-500 text-xs font-bold mb-0.5 truncate">التقصير (غير مرفوع)</p>
                                    <p className="text-lg font-black leading-none text-rose-700">{totalDeficit}</p>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Graphical Executive Summary (Bar Chart) */}
                    {printSettings.showKPIs && chartData.length > 0 && (
                        <div className="mt-4 bg-white border border-slate-200 rounded-xl p-5 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden mb-6">
                            <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                            <h4 className="text-[15px] font-black text-slate-800 mb-5 flex items-center gap-2">
                                إحصائيات رفع دفاتر المتابعة حسب الأقسام
                            </h4>
                            <div className="h-[240px] w-full" dir="ltr">
                                <ResponsiveContainer width="100%" height="100%">
                                    <BarChart data={chartData} margin={{ top: 5, right: 0, left: -20, bottom: 5 }}>
                                        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f1f5f9" />
                                        <XAxis dataKey="name" axisLine={false} tickLine={false} tick={{ fill: '#64748b', fontSize: 12, fontWeight: 600 }} dy={10} />
                                        <YAxis axisLine={false} tickLine={false} tick={{ fill: '#94a3b8', fontSize: 12, fontWeight: 500 }} />
                                        <Tooltip
                                            cursor={{ fill: '#f8fafc' }}
                                            contentStyle={{ borderRadius: '1rem', border: 'none', boxShadow: '0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1)', textAlign: 'right', direction: 'rtl', padding: '12px 16px' }}
                                            itemStyle={{ fontWeight: 'bold', fontSize: '13px', padding: '4px 0' }}
                                            labelStyle={{ color: '#475569', fontWeight: '900', marginBottom: '8px', borderBottom: '1px solid #f1f5f9', paddingBottom: '8px' }}
                                        />
                                        <Legend wrapperStyle={{ paddingTop: '15px', fontSize: '13px', fontWeight: '600' }} iconType="circle" />
                                        <Bar dataKey="uploaded" name="مرفوع في الوقت" stackId="a" fill="#10b981" radius={[0, 0, 4, 4]} barSize={28} />
                                        <Bar dataKey="late" name="مرفوع متأخر" stackId="a" fill="#f59e0b" radius={[0, 0, 0, 0]} />
                                        <Bar dataKey="pending" name="غير مرفوع (تقصير)" stackId="a" fill="#ef4444" radius={[4, 4, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                        </div>
                    )}

                    {/* Teacher Summary Table (6 required columns) */}
                    {sortedTeachers.length > 0 ? (
                        <div className="space-y-6">
                            <div className="overflow-x-auto rounded-xl border border-slate-200 shadow-sm print:shadow-none print:border-slate-300 bg-white">
                                <table className="w-full text-right border-collapse text-sm">
                                    <thead className={`${printSettings.ecoMode ? 'bg-slate-100 text-slate-800 border-b-2 border-slate-800' : 'text-white'}`} style={!printSettings.ecoMode ? { backgroundColor: printSettings.brandColor } : {}}>
                                        <tr>
                                            <th className="py-3 px-4 font-bold text-center w-12 border-l border-white/20">م</th>
                                            <th className="py-3 px-4 font-bold border-l border-white/20">اسم المعلم</th>
                                            <th className="py-3 px-4 font-bold text-center border-l border-white/20">إجمالي الحصص</th>
                                            <th className="py-3 px-4 font-bold text-center border-l border-white/20">إجمالي الرفع من لوحة التحكم</th>
                                            <th className="py-3 px-4 font-bold text-center border-l border-white/20">إجمالي الرفع من التطبيق</th>
                                            <th className="py-3 px-4 font-bold text-center border-l border-white/20">الرفع المتأخر</th>
                                            <th className="py-3 px-4 font-bold text-center border-l border-white/20">التقصير</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {sortedTeachers.map((teacher, idx) => (
                                            <tr key={teacher.id} className="hover:bg-slate-50/70 transition-colors">
                                                <td className="py-3 px-4 text-center text-slate-400 font-bold">{idx + 1}</td>
                                                <td className="py-3 px-4 font-black text-slate-800">
                                                    <div>{teacher.employee_name || teacher.name}</div>
                                                    <div className="text-[11px] font-semibold text-slate-400">{teacher.department}</div>
                                                </td>
                                                <td className="py-3 px-4 text-center font-black text-slate-700">{teacher.total_lessons}</td>
                                                <td className="py-3 px-4 text-center font-black text-sky-700">{teacher.dashboard_uploads}</td>
                                                <td className="py-3 px-4 text-center font-black text-indigo-700">{teacher.app_uploads}</td>
                                                <td className="py-3 px-4 text-center font-black text-amber-600">{teacher.late_uploads}</td>
                                                <td className="py-3 px-4 text-center font-black text-rose-600">{teacher.deficit_count}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="bg-slate-100/90 border-t-2 border-slate-200 font-black text-slate-800">
                                            <td colSpan="2" className="py-3 px-4">الإجمالي الكلي</td>
                                            <td className="py-3 px-4 text-center">{totalExpected}</td>
                                            <td className="py-3 px-4 text-center text-sky-700">{totalDashboard}</td>
                                            <td className="py-3 px-4 text-center text-indigo-700">{totalApp}</td>
                                            <td className="py-3 px-4 text-center text-amber-700">{totalLate}</td>
                                            <td className="py-3 px-4 text-center text-rose-700">{totalDeficit}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            {/* Optional Daily Details Breakdown */}
                            {printSettings.showDetails && (
                                <div className="overflow-x-auto rounded-xl border border-slate-200 shadow-sm print:shadow-none print:border-none print:rounded-none bg-white">
                                    <table className="w-full text-right border-collapse text-sm">
                                        <thead className={`${printSettings.ecoMode ? 'bg-slate-100 text-slate-800 border-b-2 border-slate-800' : 'text-white'}`} style={!printSettings.ecoMode ? { backgroundColor: printSettings.brandColor } : {}}>
                                            <tr>
                                                <th className="py-3 px-4 font-bold text-center w-12 border-l border-white/20">م</th>
                                                <th className="py-3 px-4 font-bold border-l border-white/20">اليوم</th>
                                                <th className="py-3 px-4 font-bold text-center w-32 border-l border-white/20">التاريخ</th>
                                                <th className="py-3 px-4 font-bold border-l border-white/20">المادة والصف</th>
                                                <th className="py-3 px-4 font-bold border-l border-white/20">عنوان الدرس</th>
                                                <th className="py-3 px-4 font-bold text-center w-28 border-l border-white/20">المصدر</th>
                                                <th className="py-3 px-4 font-bold text-center w-36 border-l border-white/20">الحالة ووقت الرفع</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {sortedTeachers.map((teacher) => (
                                                <TeacherRowGroup
                                                    key={teacher.id}
                                                    teacher={teacher}
                                                    printSettings={printSettings}
                                                />
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="text-center py-16 bg-slate-50 rounded-2xl border border-slate-100 border-dashed print:hidden">
                            <ClipboardList className="mx-auto h-12 w-12 text-slate-300 mb-4" />
                            <h3 className="text-lg font-bold text-slate-800 mb-1">لا توجد بيانات دفاتر متابعة</h3>
                            <p className="text-slate-500">لم يتم العثور على أي سجلات دفاتر متابعة تطابق الفلاتر المحددة.</p>
                        </div>
                    )}
                </ReportPrintLayout>
            </div>

            {/* Time Settings Modal */}
            <Modal show={isSettingsModalOpen} onClose={closeSettingsModal} maxWidth="md">
                <div className="p-6">
                    <div className="flex items-center justify-between mb-4 border-b border-slate-100 pb-3">
                        <h2 className="text-lg font-bold text-slate-800 flex items-center gap-2">
                            <Settings className="text-primary-600" size={20} />
                            إعدادات وقت تسليم دفاتر المتابعة
                        </h2>
                        <button onClick={closeSettingsModal} className="text-slate-400 hover:text-slate-600">
                            <X size={20} />
                        </button>
                    </div>

                    <form onSubmit={submitSettings} className="space-y-4">
                        <div>
                            <InputLabel htmlFor="time_limit" value="أقصى وقت يومي لرفع دفتر المتابعة (الموعد النهائي)" />
                            <div className="mt-1">
                                <FlatpickrInput
                                    id="time_limit"
                                    value={settingsData.time_limit}
                                    onChange={(date, dateStr) => setSettingsData('time_limit', dateStr)}
                                    options={{
                                        enableTime: true,
                                        noCalendar: true,
                                        dateFormat: 'H:i',
                                        time_24hr: true
                                    }}
                                    className="w-full border-slate-200 rounded-xl"
                                />
                            </div>
                            <p className="text-xs text-slate-500 mt-1">يُعتبر دفتر المتابعة المرفوع بعد هذا الوقت في يوم الحصة "مرفوعاً متأخراً".</p>
                            <InputError message={settingsErrors.time_limit} className="mt-2" />
                        </div>

                        <div className="mt-6 flex justify-end gap-3">
                            <button
                                type="button"
                                onClick={closeSettingsModal}
                                className="px-4 py-2 bg-slate-100 text-slate-700 rounded-xl hover:bg-slate-200 font-bold"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={settingsProcessing}
                                className="px-5 py-2 bg-primary-600 text-white rounded-xl hover:bg-primary-700 font-bold flex items-center gap-2"
                            >
                                {settingsProcessing && <Loader2 size={16} className="animate-spin" />}
                                حفظ التغييرات
                            </button>
                        </div>
                    </form>
                </div>
            </Modal>
        </AdminLayout>
    );
}

const TeacherRowGroup = ({ teacher, printSettings }) => {
    const [isExpanded, setIsExpanded] = useState(false);
    const recordsArray = Array.isArray(teacher?.records) ? teacher.records : (teacher?.records ? Object.values(teacher.records) : []);
    const dashboardCount = teacher.dashboard_uploads || 0;
    const appCount = teacher.app_uploads || 0;
    const lateCount = teacher.late_uploads || 0;
    const deficitCount = teacher.deficit_count || 0;

    const isWarning = deficitCount > 0 || lateCount > 0;

    return (
        <React.Fragment>
            <tr
                className={`group cursor-pointer border-y ${isWarning ? 'bg-amber-50/30 border-amber-100 hover:bg-amber-50/60' : 'bg-slate-50/50 border-slate-100 hover:bg-slate-50'} transition-all duration-300 break-inside-avoid print:break-inside-avoid`}
                onClick={() => setIsExpanded(!isExpanded)}
            >
                <td colSpan="7" className={`py-3.5 px-4 border-r-[3px] ${isWarning ? 'border-r-amber-500' : ''}`} style={!isWarning ? { borderRightColor: printSettings.brandColor } : {}}>
                    <div className="flex justify-between items-center flex-wrap gap-3">
                        <div className="flex items-center gap-3">
                            <div className={`p-2 rounded-xl transition-transform duration-300 ${isExpanded ? 'bg-slate-200/50 rotate-180 text-slate-600' : 'bg-white shadow-sm text-slate-400 border border-slate-200 group-hover:border-slate-300'} print:hidden`}>
                                <ChevronDown size={16} />
                            </div>

                            <div className="flex items-center gap-3">
                                <div className={`w-10 h-10 rounded-full flex items-center justify-center border-2 ${isWarning ? 'bg-amber-100 border-amber-200 text-amber-600' : 'bg-slate-100 border-slate-200 text-slate-600'}`}>
                                    <Users size={18} />
                                </div>
                                <div>
                                    <div className="flex items-center gap-2">
                                        <span className={`font-black text-base ${isWarning ? 'text-amber-900' : 'text-slate-800'}`}>{teacher.employee_name || teacher.name}</span>
                                        {isWarning && <AlertTriangle size={16} className="text-amber-500 hidden print:block" />}
                                    </div>
                                    <div className={`text-xs font-medium mt-0.5 ${isWarning ? 'text-amber-700/80' : 'text-slate-500'}`}>
                                        قسم {teacher.department} • إجمالي الحصص: {teacher.total_lessons || recordsArray.length}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap gap-2 items-center">
                            <div className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20">
                                <Monitor size={12} className="print:hidden" />
                                <span>لوحة التحكم: {dashboardCount}</span>
                            </div>
                            <div className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20">
                                <Smartphone size={12} className="print:hidden" />
                                <span>التطبيق: {appCount}</span>
                            </div>
                            {lateCount > 0 && (
                                <div className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                    <Clock size={12} className="print:hidden" />
                                    <span>متأخر: {lateCount}</span>
                                </div>
                            )}
                            {deficitCount > 0 && (
                                <div className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20">
                                    <XCircle size={12} className="print:hidden" />
                                    <span>تقصير: {deficitCount}</span>
                                </div>
                            )}
                        </div>
                    </div>
                </td>
            </tr>

            {recordsArray.map((record, index) => (
                <tr
                    key={record.id}
                    className={`border-b border-slate-100 hover:bg-slate-50/60 transition-colors print:border-slate-300 ${isExpanded ? '' : 'hidden print:table-row'} bg-white break-inside-avoid print:break-inside-avoid`}
                >
                    <td className="py-3 px-4 text-slate-400 text-sm text-center font-medium">{index + 1}</td>
                    <td className="py-3 px-4 text-slate-700 font-bold">{record.day}</td>
                    <td className="py-3 px-4 text-center" dir="ltr">
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-50 border border-slate-100 text-slate-600 font-mono text-xs tracking-wider shadow-sm print:shadow-none print:bg-transparent print:border-none print:p-0">
                            <Calendar size={12} className="text-slate-400 print:hidden" />
                            <span>{formatDateStr(record.date)}</span>
                        </div>
                    </td>
                    <td className="py-3 px-4 text-slate-800 font-semibold">
                        {record.subject_name} {record.grade_name ? `(${record.grade_name} ${record.division_name ? '- ' + record.division_name : ''})` : ''}
                        {record.period_name ? ` • ${record.period_name}` : ''}
                    </td>
                    <td className="py-3 px-4 text-slate-600">{record.lesson_title || 'غير محدد'}</td>
                    <td className="py-3 px-4 text-center">
                        {record.status_code === 'pending' ? (
                            <span className="text-xs text-slate-400">-</span>
                        ) : record.upload_source === 'app' ? (
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-bold bg-indigo-50 text-indigo-700">
                                <Smartphone size={12} className="print:hidden" /> التطبيق
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-bold bg-sky-50 text-sky-700">
                                <Monitor size={12} className="print:hidden" /> لوحة التحكم
                            </span>
                        )}
                    </td>
                    <td className="py-3 px-4 text-center">
                        {record.status_code === 'uploaded' && (
                            <span className="inline-flex items-center gap-1 justify-center px-2.5 py-1 text-xs font-bold rounded-md bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 print:bg-transparent print:ring-emerald-700">
                                <CheckCircle size={12} className="print:hidden" /> {record.status} ({record.uploaded_at})
                            </span>
                        )}
                        {record.status_code === 'late' && (
                            <span className="inline-flex items-center gap-1 justify-center px-2.5 py-1 text-xs font-bold rounded-md bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 print:bg-transparent print:ring-amber-700">
                                <Clock size={12} className="print:hidden" /> {record.status} ({record.uploaded_at})
                            </span>
                        )}
                        {record.status_code === 'pending' && (
                            <span className="inline-flex items-center gap-1 justify-center px-2.5 py-1 text-xs font-bold rounded-md bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 print:bg-transparent print:ring-rose-700">
                                <XCircle size={12} className="print:hidden" /> {record.status}
                            </span>
                        )}
                    </td>
                </tr>
            ))}
        </React.Fragment>
    );
};
