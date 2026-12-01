import React, { useState, useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Printer, Filter, Calendar, Users, Briefcase, FileDown, Search, ArrowRight, X, AlertTriangle, ChevronDown, XCircle, Clock, CheckCircle, UserCheck, Loader2 } from 'lucide-react';
import ReportPrintLayout from '@/Components/Reports/ReportPrintLayout';
import Select from 'react-select';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, Legend, ResponsiveContainer } from 'recharts';
import Pagination from '@/Components/Pagination';

const formatDateStr = (dateString) => {
    if (!dateString) return '';
    const parts = dateString.split('-');
    if (parts.length === 3) {
        return `${parts[2]}/${parts[1]}/${parts[0]}`; // DD/MM/YYYY
    }
    return dateString;
};

export default function TeacherAbsences({ absences, kpis, departmentChartData, teachers, departments, filters }) {
    const safeTeachers = Array.isArray(teachers) ? teachers : (teachers ? Object.values(teachers) : []);
    const safeDepartments = Array.isArray(departments) ? departments : (departments ? Object.values(departments) : []);
    const safeChartData = Array.isArray(departmentChartData) ? departmentChartData : (departmentChartData ? Object.values(departmentChartData) : []);

    const [startDate, setStartDate] = useState(filters?.start_date || '');
    const [endDate, setEndDate] = useState(filters?.end_date || '');
    const [selectedDepartment, setSelectedDepartment] = useState(
        filters?.department_id ? { value: filters.department_id, label: safeDepartments.find(d => d.id == filters.department_id)?.name } : null
    );
    const [selectedTeacher, setSelectedTeacher] = useState(
        filters?.employee_id ? { value: filters.employee_id, label: safeTeachers.find(t => t.id == filters.employee_id)?.name } : null
    );
    const [isGeneratingPdf, setIsGeneratingPdf] = useState(false);

    const statusOptions = [
        { value: 'absent', label: 'غياب بدون عذر' },
        { value: 'late', label: 'تأخير' },
        { value: 'excused', label: 'استئذان' },
        { value: 'leave', label: 'إجازة / مرضي' }
    ];

    const initialStatuses = filters.statuses 
        ? (Array.isArray(filters.statuses) ? filters.statuses : filters.statuses.split(',')).map(v => statusOptions.find(o => o.value === v)).filter(Boolean)
        : statusOptions;

    const [selectedStatuses, setSelectedStatuses] = useState(initialStatuses);
    const [violatorsOnly, setViolatorsOnly] = useState(filters.violators_only === true || filters.violators_only === 'true');
    
    const [roleCategory, setRoleCategory] = useState(filters?.role_category || 'teachers');

    const [showFilters, setShowFilters] = useState(false);
    
    // Print Settings State
    const [printSettings, setPrintSettings] = useState(() => {
        const defaultSettings = {
            title: 'تقرير حضور وانصراف المعلمين',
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
            const saved = localStorage.getItem('teacherAbsencesPrintSettings');
            if (saved) return { ...defaultSettings, ...JSON.parse(saved) };
        } catch (e) {}
        return defaultSettings;
    });

    useEffect(() => {
        localStorage.setItem('teacherAbsencesPrintSettings', JSON.stringify(printSettings));
    }, [printSettings]);

    const getPaperDimensions = () => {
        if (printSettings.orientation === 'landscape') {
            return printSettings.paperSize === 'A4' ? { maxWidth: '297mm', minHeight: '210mm' } : { maxWidth: '420mm', minHeight: '297mm' };
        }
        return printSettings.paperSize === 'A4' ? { maxWidth: '210mm', minHeight: '297mm' } : { maxWidth: '297mm', minHeight: '420mm' };
    };
    const paperDims = getPaperDimensions();

    // KPIs Calculations (from backend)
    const totalAbsences = kpis?.total_absent || 0;
    const totalLates = kpis?.total_late || 0;
    const uniqueTeachers = kpis?.unique_teachers || 0;
    
    const chartData = safeChartData || [];
    const mostAbsentDept = chartData.length > 0 && (chartData[0].absent > 0 || chartData[0].late > 0) ? chartData[0].name : 'لا يوجد';

    // Process backend data (already grouped by teacher in the backend)
    const safeAbsences = Array.isArray(absences) ? absences : (absences?.data ? absences.data : []);
    
    let sortedGroupedAbsences = safeAbsences.map(emp => [
        emp.employee_name,
        {
            employee_name: emp.employee_name,
            department: emp.department,
            records: emp.records || []
        }
    ]);

    const handleFilter = (e) => {
        if(e) e.preventDefault();
        router.get(route('hr.reports.teacher-absences'), {
            start_date: startDate,
            end_date: endDate,
            department_id: selectedDepartment?.value || '',
            employee_id: selectedTeacher?.value || '',
            statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
            violators_only: violatorsOnly,
            role_category: roleCategory
        }, { preserveState: true });
    };

    const handleTabChange = (category) => {
        setRoleCategory(category);
        router.get(route('hr.reports.teacher-absences'), {
            start_date: startDate,
            end_date: endDate,
            department_id: selectedDepartment?.value || '',
            employee_id: selectedTeacher?.value || '',
            statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
            violators_only: violatorsOnly,
            role_category: category
        }, { preserveState: true });
    };

    const clearFilters = () => {
        setStartDate('');
        setEndDate('');
        setSelectedDepartment(null);
        setSelectedTeacher(null);
        setSelectedStatuses(statusOptions);
        setViolatorsOnly(false);
        router.get(route('hr.reports.teacher-absences'), { role_category: roleCategory });
    };

    const removeFilter = (filterId) => {
        if (filterId === 'violators') {
            setViolatorsOnly(false);
            router.get(route('hr.reports.teacher-absences'), {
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
        let newDept = selectedDepartment;
        let newTeacher = selectedTeacher;
        let newStatuses = selectedStatuses;

        if (filterId === 'date') { newStartDate = ''; newEndDate = ''; setStartDate(''); setEndDate(''); }
        if (filterId === 'dept') { newDept = null; setSelectedDepartment(null); }
        if (filterId === 'teacher') { newTeacher = null; setSelectedTeacher(null); }
        if (filterId === 'status') { newStatuses = statusOptions; setSelectedStatuses(statusOptions); }

        router.get(route('hr.reports.teacher-absences'), {
            start_date: newStartDate,
            end_date: newEndDate,
            department_id: newDept?.value || '',
            employee_id: newTeacher?.value || '',
            statuses: newStatuses && newStatuses.length < statusOptions.length ? newStatuses.map(s => s.value).join(',') : '',
            role_category: roleCategory
        }, { preserveState: true });
    };

    const activeFilters = [];
    if (startDate || endDate) activeFilters.push({ id: 'date', label: `التاريخ: ${startDate || 'الكل'} إلى ${endDate || 'الكل'}` });
    if (selectedDepartment) activeFilters.push({ id: 'dept', label: `القسم: ${selectedDepartment.label}` });
    if (selectedTeacher) activeFilters.push({ id: 'teacher', label: `المعلم: ${selectedTeacher.label}` });
    if (selectedStatuses && selectedStatuses.length > 0 && selectedStatuses.length < statusOptions.length) {
        activeFilters.push({ id: 'status', label: `الحالات: ${selectedStatuses.map(s => s.label).join(', ')}` });
    }
    if (violatorsOnly) activeFilters.push({ id: 'violators', label: `المتجاوزين فقط` });

    const setPresetDate = (preset) => {
        const today = new Date();
        let start = new Date(today);
        let end = new Date(today);
        
        if (preset === 'today') {
            // Already today
        } else if (preset === 'week') {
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

    const handlePrintClick = () => {
        window.print();
    };

    const handleDownloadPDF = async () => {
        setIsGeneratingPdf(true);
        try {
            const params = new URLSearchParams({
                start_date: startDate || '',
                end_date: endDate || '',
                department_id: selectedDepartment?.value || '',
                employee_id: selectedTeacher?.value || '',
                statuses: selectedStatuses ? selectedStatuses.map(s => s.value).join(',') : '',
                violators_only: violatorsOnly ? '1' : '0',
                role_category: roleCategory,
                printSettings: JSON.stringify(printSettings)
            });

            const url = route('hr.reports.teacher-absences.pdf') + '?' + params.toString();
            window.location.href = url;
            
        } catch (error) {
            console.error('Error generating PDF:', error);
            alert('حدث خطأ أثناء طلب الملف.');
        } finally {
            setIsGeneratingPdf(false);
        }
    };

    const customStyles = {
        control: (provided, state) => ({
            ...provided,
            borderRadius: '0.75rem',
            borderColor: state.isFocused ? '#10b981' : '#e2e8f0',
            backgroundColor: state.isFocused ? '#ffffff' : 'rgba(248, 250, 252, 0.5)',
            padding: '0px 2px',
            boxShadow: state.isFocused ? '0 0 0 2px rgba(16, 185, 129, 0.2)' : 'none',
            minHeight: '42px',
            transition: 'all 0.2s ease',
            '&:hover': {
                borderColor: state.isFocused ? '#10b981' : '#cbd5e1'
            }
        }),
        menuPortal: base => ({ ...base, zIndex: 9999 }),
        menu: (provided) => ({
            ...provided,
            borderRadius: '0.75rem',
            boxShadow: '0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05)',
            border: '1px solid #e2e8f0',
            overflow: 'hidden',
            zIndex: 50
        }),
        menuList: (provided) => ({
            ...provided,
            maxHeight: 200,
            padding: '4px',
        }),
        option: (provided, state) => ({
            ...provided,
            backgroundColor: state.isSelected 
                ? '#ecfdf5' 
                : state.isFocused 
                    ? '#f8fafc' 
                    : 'transparent',
            color: state.isSelected ? '#047857' : '#334155',
            cursor: 'pointer',
            fontWeight: state.isSelected ? '600' : '500',
            fontSize: '0.875rem',
            padding: '10px 12px',
            '&:active': {
                backgroundColor: '#d1fae5'
            }
        }),
        multiValue: (provided) => ({
            ...provided,
            backgroundColor: '#eff6ff',
            borderRadius: '0.5rem',
            border: '1px solid #bfdbfe'
        }),
        multiValueLabel: (provided) => ({
            ...provided,
            color: '#1d4ed8',
            fontWeight: '600',
            fontSize: '0.75rem'
        }),
        multiValueRemove: (provided) => ({
            ...provided,
            color: '#3b82f6',
            '&:hover': {
                backgroundColor: '#dbeafe',
                color: '#1e40af'
            }
        }),
        placeholder: (provided) => ({
            ...provided,
            color: '#94a3b8',
            fontSize: '0.875rem'
        }),
        singleValue: (provided) => ({
            ...provided,
            color: '#334155',
            fontSize: '0.875rem',
            fontWeight: '500'
        })
    };

    const renderImpactBar = (absencesCount, latesCount) => {
        const total = absencesCount + latesCount;
        const maxSegments = 5;
        const filledSegments = Math.min(total, maxSegments);
        
        let colorClass = 'bg-slate-200';
        if (total === 1 || total === 2) colorClass = 'bg-amber-400';
        if (total === 3 || total === 4) colorClass = 'bg-orange-500';
        if (total >= 5) colorClass = 'bg-red-600';
        
        return (
            <div className="flex items-center gap-1.5 print:hidden mr-4">
                <div className="flex gap-1" dir="ltr">
                    {[...Array(maxSegments)].map((_, i) => (
                        <div 
                            key={i} 
                            className={`h-2 w-4 rounded-sm transition-colors duration-300 ${i < filledSegments ? colorClass : 'bg-slate-200'}`}
                        ></div>
                    ))}
                </div>
                {total >= 5 && <AlertTriangle size={16} className="text-red-500 animate-pulse ml-1" />}
            </div>
        );
    };

    return (
        <AdminLayout activeMenu="التقارير">
            <Head title="تقرير غياب وتأخير الموظفين والمعلمين" />

            <div className="space-y-6">
                <div className="print:hidden relative overflow-hidden bg-white p-6 rounded-2xl shadow-sm border border-slate-200 mb-2 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-5">
                    {/* Decorative Top Line */}
                    <div className="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-primary-600 to-primary-400 z-20"></div>

                    {/* Background decoration */}
                    <div className="absolute top-0 right-0 w-64 h-full bg-gradient-to-l from-primary-50 to-transparent pointer-events-none"></div>
                    
                    <div className="flex items-center gap-4 relative z-10">
                        <div className="p-3.5 bg-white border border-primary-100 shadow-sm rounded-xl text-primary-600 flex-shrink-0 relative overflow-hidden group">
                            <div className="absolute inset-0 bg-primary-50 opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                            <Calendar size={28} strokeWidth={2} className="relative z-10" />
                        </div>
                        <div>
                            <h1 className="text-[22px] font-black text-slate-800 tracking-tight mb-1">
                                تقرير غياب وتأخير الموظفين والمعلمين
                            </h1>
                            <p className="text-[13.5px] font-bold text-slate-500">عرض وطباعة سجلات الغياب، التأخير، والاستئذان للكادر التعليمي والإداري</p>
                        </div>
                    </div>
                </div>

                {/* Tabs Section */}
                <div className="flex bg-slate-100/80 p-1.5 rounded-xl border border-slate-200 w-full sm:w-fit mb-6">
                    <button 
                        onClick={() => handleTabChange('teachers')}
                        className={`flex-1 sm:flex-none px-8 py-3 text-[15px] font-bold rounded-lg transition-all flex items-center justify-center gap-2 ${roleCategory === 'teachers' ? 'bg-white text-primary-700 shadow-sm' : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'}`}
                    >
                        <span className="text-xl leading-none">👨‍🏫</span>
                        كادر المعلمين
                    </button>
                    <button 
                        onClick={() => handleTabChange('administrative')}
                        className={`flex-1 sm:flex-none px-8 py-3 text-[15px] font-bold rounded-lg transition-all flex items-center justify-center gap-2 ${roleCategory === 'administrative' ? 'bg-white text-primary-700 shadow-sm' : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'}`}
                    >
                        <span className="text-xl leading-none">👨‍💼</span>
                        الكادر الإداري
                    </button>
                </div>

                <div className="print:hidden bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden relative mb-6">
                    {/* Decorative Top Line */}
                    <div className="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-primary-600 to-primary-400"></div>
                    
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
                                <button onClick={() => setPresetDate('today')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all focus:bg-white focus:shadow-sm focus:text-primary-700">اليوم</button>
                                <button onClick={() => setPresetDate('week')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all focus:bg-white focus:shadow-sm focus:text-primary-700">هذا الأسبوع</button>
                                <button onClick={() => setPresetDate('month')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all focus:bg-white focus:shadow-sm focus:text-primary-700">هذا الشهر</button>
                                <button onClick={() => setPresetDate('last_month')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all focus:bg-white focus:shadow-sm focus:text-primary-700">الشهر الماضي</button>
                                <button onClick={() => setPresetDate('semester')} className="whitespace-nowrap px-5 py-2 text-sm font-bold rounded-lg text-slate-600 hover:text-primary-700 hover:bg-white hover:shadow-sm transition-all focus:bg-white focus:shadow-sm focus:text-primary-700">الفصل الدراسي</button>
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
                                    <Select
                                        options={safeDepartments.map(d => ({ value: d.id, label: d.name }))}
                                        value={selectedDepartment}
                                        onChange={setSelectedDepartment}
                                        placeholder="اختر القسم..."
                                        isClearable
                                        classNamePrefix="custom-select"
                                        styles={customStyles}
                                        noOptionsMessage={() => 'لا يوجد أقسام'}
                                        menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-semibold text-slate-700 mb-1.5">{roleCategory === 'administrative' ? 'الموظف' : 'المعلم'}</label>
                                    <Select
                                        options={safeTeachers.map(t => ({ value: t.id, label: t.name }))}
                                        value={selectedTeacher}
                                        onChange={setSelectedTeacher}
                                        placeholder={`ابحث عن ${roleCategory === 'administrative' ? 'موظف' : 'معلم'}...`}
                                        isClearable
                                        classNamePrefix="custom-select"
                                        styles={customStyles}
                                        noOptionsMessage={() => 'لا توجد نتائج'}
                                        menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                    />
                                </div>
                                
                                <div className="xl:col-span-4">
                                    <label className="block text-sm font-semibold text-slate-700 mb-1.5">نوع الحالة</label>
                                    <Select
                                        isMulti
                                        options={statusOptions}
                                        value={selectedStatuses}
                                        onChange={setSelectedStatuses}
                                        placeholder="جميع الحالات..."
                                        isClearable
                                        classNamePrefix="custom-select"
                                        styles={customStyles}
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
                                                <div className={`font-bold text-[15px] leading-none mb-1 ${violatorsOnly ? 'text-rose-700' : 'text-slate-700'}`}>عرض المتجاوزين فقط</div>
                                                <div className={`text-xs font-semibold ${violatorsOnly ? 'text-rose-500' : 'text-slate-500'}`}>من تجاوز 3 غيابات/تأخيرات</div>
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

            <ReportPrintLayout
                title={printSettings.title}
                printSettings={printSettings}
                setPrintSettings={setPrintSettings}
                onPrint={handlePrintClick}
                onDownloadPdf={handleDownloadPDF}
                isGeneratingPdf={isGeneratingPdf}
                startDate={startDate}
                endDate={endDate}
                documentNumberPrefix="HR"
                schoolInfo={{ department: 'قسم شؤون المعلمين' }}
            >
                <div className="w-full">
{printSettings.showKPIs && sortedGroupedAbsences.length > 0 && (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4 gap-3 mb-8">
                            {/* Card 1 */}
                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1" style={{ backgroundColor: `${printSettings.brandColor}15`, color: printSettings.brandColor }}>
                                    <XCircle size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">إجمالي الغياب</p>
                                    <p className="text-lg font-black leading-none text-slate-800">{totalAbsences}</p>
                                </div>
                            </div>
                            
                            {/* Card 2 */}
                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1" style={{ backgroundColor: `${printSettings.brandColor}15`, color: printSettings.brandColor }}>
                                    <Clock size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">إجمالي التأخير</p>
                                    <p className="text-lg font-black leading-none text-slate-800">{totalLates}</p>
                                </div>
                            </div>
                            
                            {/* Card 3 */}
                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1" style={{ backgroundColor: `${printSettings.brandColor}15`, color: printSettings.brandColor }}>
                                    <Users size={18} />
                                </div>
                                <div>
                                    <p className="text-slate-500 text-xs font-bold mb-0.5">المعلمين المخالفين</p>
                                    <p className="text-lg font-black leading-none text-slate-800">{uniqueTeachers}</p>
                                </div>
                            </div>
                            
                            {/* Card 4 */}
                            <div className="bg-white border border-slate-200 rounded-xl p-3 flex items-center gap-3 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                                <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                                <div className="w-9 h-9 rounded-lg flex items-center justify-center mr-1" style={{ backgroundColor: `${printSettings.brandColor}15`, color: printSettings.brandColor }}>
                                    <AlertTriangle size={18} />
                                </div>
                                <div className="overflow-hidden">
                                    <p className="text-slate-500 text-xs font-bold mb-0.5 truncate">القسم الأكثر مخالفة</p>
                                    <p className="text-sm font-black leading-tight text-slate-800 truncate" title={mostAbsentDept}>{mostAbsentDept}</p>
                                </div>
                            </div>
                        </div>
                    )}
                    
                    {/* Graphical Executive Summary (Bar Chart) */}
                    {printSettings.showKPIs && chartData.length > 0 && (
                        <div className="mt-4 bg-white border border-slate-200 rounded-xl p-5 shadow-sm print:shadow-none print:border-slate-300 relative overflow-hidden">
                            <div className="absolute top-0 right-0 bottom-0 w-1 opacity-80" style={{ backgroundColor: printSettings.brandColor }}></div>
                            <h4 className="text-[15px] font-black text-slate-800 mb-5 flex items-center gap-2">
                                الإحصائيات حسب الأقسام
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
                                        <Bar dataKey="absent" name="غياب" stackId="a" fill="#ef4444" radius={[0, 0, 4, 4]} barSize={28} />
                                        <Bar dataKey="late" name="تأخير" stackId="a" fill="#f59e0b" radius={[0, 0, 0, 0]} />
                                        <Bar dataKey="excused" name="استئذان" stackId="a" fill="#3b82f6" radius={[0, 0, 0, 0]} />
                                        <Bar dataKey="leave" name="إجازة" stackId="a" fill="#8b5cf6" radius={[4, 4, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                        </div>
                    )}

                    {sortedGroupedAbsences.length > 0 ? (
                        <div className="overflow-x-auto mt-4 rounded-xl border border-slate-200 shadow-sm print:shadow-none print:border-none print:rounded-none bg-white">
                            <table className="w-full text-right border-collapse text-sm">
                                <thead className={`${printSettings.ecoMode ? 'bg-slate-100 text-slate-800 border-b-2 border-slate-800' : 'text-white'}`} style={!printSettings.ecoMode ? { backgroundColor: printSettings.brandColor } : {}}>
                                    <tr>
                                        <th className="py-3 px-4 font-bold text-center w-12 border-l border-white/20 first:rounded-tr-xl print:first:rounded-none">م</th>
                                        <th className="py-3 px-4 font-bold border-l border-white/20">اليوم</th>
                                        <th className="py-3 px-4 font-bold text-center w-32 border-l border-white/20">التاريخ</th>
                                        <th className="py-3 px-4 font-bold text-center w-32 border-l border-white/20 last:rounded-tl-xl print:last:rounded-none">الحالة</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sortedGroupedAbsences.map(([teacherName, data]) => (
                                        <TeacherRowGroup 
                                            key={teacherName} 
                                            teacherName={teacherName} 
                                            data={data} 
                                            printSettings={printSettings}
                                        />
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="text-center py-16 bg-slate-50 rounded-2xl border border-slate-100 border-dashed print:hidden">
                            <Calendar className="mx-auto h-12 w-12 text-slate-300 mb-4" />
                            <h3 className="text-lg font-bold text-slate-800 mb-1">لا توجد سجلات غياب</h3>
                            <p className="text-slate-500">لم يتم العثور على أي حالات غياب تطابق الفلاتر المحددة.</p>
                        </div>
                    )}
                </div>
            </ReportPrintLayout>
        </div>
    </AdminLayout>
    );
}

const TeacherRowGroup = ({ teacherName, data, printSettings }) => {
    const [isExpanded, setIsExpanded] = useState(false);
    const recordsArray = Array.isArray(data?.records) ? data.records : (data?.records ? Object.values(data.records) : []);
    const absentRecords = recordsArray.filter(r => r.status_code === 'absent');
    const lateRecords = recordsArray.filter(r => r.status_code === 'late');
    const teacherAbsencesCount = absentRecords.length;
    const teacherLatesCount = lateRecords.length;
    const isWarning = teacherAbsencesCount >= 3 || teacherLatesCount >= 3;
    const totalLateMinutes = lateRecords.reduce((sum, r) => sum + (r.late_minutes || 0), 0);

    return (
        <React.Fragment>
            <tr 
                className={`group cursor-pointer border-y ${isWarning ? 'bg-red-50/30 border-red-100 hover:bg-red-50/60' : 'bg-slate-50/50 border-slate-100 hover:bg-slate-50'} transition-all duration-300 break-inside-avoid print:break-inside-avoid`}
                onClick={() => setIsExpanded(!isExpanded)}
            >
                <td colSpan="4" className={`py-3.5 px-4 border-r-[3px] ${isWarning ? 'border-r-red-500' : ''}`} style={!isWarning ? { borderRightColor: printSettings.brandColor } : {}}>
                    <div className="flex justify-between items-center">
                        <div className="flex items-center gap-3">
                            <div className={`p-2 rounded-xl transition-transform duration-300 ${isExpanded ? 'bg-slate-200/50 rotate-180 text-slate-600' : 'bg-white shadow-sm text-slate-400 border border-slate-200 group-hover:border-slate-300'} print:hidden`}>
                                <ChevronDown size={16} />
                            </div>
                            
                            <div className="flex items-center gap-3">
                                <div className={`w-10 h-10 rounded-full flex items-center justify-center border-2 ${isWarning ? 'bg-red-100 border-red-200 text-red-600' : 'bg-slate-100 border-slate-200 text-slate-600'}`}>
                                    <Users size={18} />
                                </div>
                                <div>
                                    <div className="flex items-center gap-2">
                                        <span className={`font-black text-lg ${isWarning ? 'text-red-900' : 'text-slate-800'}`}>{teacherName}</span>
                                        {isWarning && <AlertTriangle size={16} className="text-red-500 animate-pulse print:animate-none print:text-red-700 hidden print:block" />}
                                    </div>
                                    <div className={`text-xs font-medium mt-0.5 ${isWarning ? 'text-red-600/80' : 'text-slate-500'}`}>
                                        قسم {data.department}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div className="flex gap-2 items-center">
                            {teacherAbsencesCount > 0 && (
                                <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-sm font-bold bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/10 print:bg-transparent print:ring-red-700">
                                    <XCircle size={14} className="print:hidden text-red-500" />
                                    <span>غياب: {teacherAbsencesCount}</span>
                                </div>
                            )}
                            {teacherLatesCount > 0 && (
                                <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-sm font-bold bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 print:bg-transparent print:ring-amber-700">
                                    <Clock size={14} className="print:hidden text-amber-500" />
                                    <div className="flex flex-col sm:flex-row items-center sm:gap-1.5">
                                        <span>تأخير: {teacherLatesCount}</span>
                                        {totalLateMinutes > 0 && (
                                            <span className="text-xs sm:border-r sm:border-amber-700/20 sm:pr-2 opacity-90">
                                                {totalLateMinutes} دقيقة
                                                {totalLateMinutes >= 180 && <span className="text-red-600 font-black mr-1 pr-1.5 border-r border-amber-700/20">(تجاوز الحد!)</span>}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            )}
                            {teacherAbsencesCount === 0 && teacherLatesCount === 0 && (
                                <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-sm font-bold bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 print:bg-transparent print:ring-emerald-700">
                                    <CheckCircle size={14} className="print:hidden text-emerald-500" />
                                    <span>استئذانات: {recordsArray.length}</span>
                                </div>
                            )}
                        </div>
                    </div>
                </td>
            </tr>
            {recordsArray.map((absence, index) => (
                <tr 
                    key={absence.id} 
                    className={`border-b border-slate-100 hover:bg-slate-50/60 transition-colors print:border-slate-300 ${isExpanded ? '' : 'hidden print:table-row'} bg-white break-inside-avoid print:break-inside-avoid`}
                >
                    <td className="py-3 px-4 text-slate-400 text-sm text-center font-medium">{index + 1}</td>
                    <td className="py-3 px-4 text-slate-700 font-bold">{absence.day}</td>
                    <td className="py-3 px-4 text-center" dir="ltr">
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-50 border border-slate-100 text-slate-600 font-mono text-xs tracking-wider shadow-sm print:shadow-none print:bg-transparent print:border-none print:p-0">
                            <Calendar size={12} className="text-slate-400 print:hidden" />
                            <span>{formatDateStr(absence.date)}</span>
                        </div>
                    </td>
                    <td className="py-3 px-4 text-center">
                        {absence.status_code === 'absent' && <span className="inline-flex items-center gap-1 justify-center px-2 py-1 text-xs font-bold rounded-md bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/10 print:bg-transparent print:ring-red-700"><XCircle size={12} className="print:hidden"/> {absence.status}</span>}
                        {absence.status_code === 'late' && <span className="inline-flex items-center gap-1 justify-center px-2 py-1 text-xs font-bold rounded-md bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 print:bg-transparent print:ring-amber-700"><Clock size={12} className="print:hidden"/> {absence.status} {absence.late_minutes ? `(${absence.late_minutes} د)` : ''}</span>}
                        {absence.status_code === 'excused' && <span className="inline-flex items-center gap-1 justify-center px-2 py-1 text-xs font-bold rounded-md bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-600/20 print:bg-transparent print:ring-blue-700"><UserCheck size={12} className="print:hidden"/> {absence.status}</span>}
                        {absence.status_code === 'leave' && <span className="inline-flex items-center gap-1 justify-center px-2 py-1 text-xs font-bold rounded-md bg-teal-50 text-teal-700 ring-1 ring-inset ring-teal-600/20 print:bg-transparent print:ring-teal-700"><Calendar size={12} className="print:hidden"/> {absence.status}</span>}
                        {!['absent', 'late', 'excused', 'leave'].includes(absence.status_code) && <span>{absence.status}</span>}
                    </td>
                </tr>
            ))}
        </React.Fragment>
    );
};
