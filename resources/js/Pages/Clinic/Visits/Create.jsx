import React, { useEffect, useRef, useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight, User, Search, Save, AlertTriangle, CheckCircle2,
    ChevronLeft, ChevronRight, Stethoscope, Activity, Home, Ambulance
} from 'lucide-react';
import InputError from '@/Components/InputError';
import axios from 'axios';
import debounce from 'lodash/debounce';

function classNames(...classes) {
    return classes.filter(Boolean).join(' ');
}

export default function Create({ student }) {
    const { data, setData, post, processing, errors } = useForm({
        student_id: student?.id || '',
        symptoms: '',
        action_taken: '',
        status: 'returned_to_class',
    });

    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState([]);
    const [selectedStudent, setSelectedStudent] = useState(student || null);
    const [isSearching, setIsSearching] = useState(false);
    const [currentStep, setCurrentStep] = useState(student ? 2 : 1);

    const commonSymptoms = ['صداع', 'مغص في البطن', 'ارتفاع في الحرارة', 'جرح سطحي', 'غثيان', 'إرهاق وتعب', 'ألم في الأسنان'];
    const commonActions = ['إعطاء مسكن بسيط', 'تطهير وتضميد الجرح', 'قياس الحرارة والضغط', 'راحة في العيادة 15 دقيقة', 'كمادات باردة'];

    const handleSearch = useRef(
        debounce(async (query) => {
            if (!query || query.length < 2) {
                setSearchResults([]);
                return;
            }
            setIsSearching(true);
            try {
                const response = await axios.get(route('clinic.search-students'), { params: { query } });
                setSearchResults(response.data);
            } catch (error) {
                console.error('Error searching students', error);
            } finally {
                setIsSearching(false);
            }
        }, 300)
    ).current;

    useEffect(() => () => handleSearch.cancel(), [handleSearch]);

    const onSearchChange = (e) => {
        const value = e.target.value;
        setSearchQuery(value);
        if (value.length < 2) setSearchResults([]);
        handleSearch(value);
    };

    const selectStudent = (std) => {
        setSelectedStudent(std);
        setData('student_id', std.id);
        setSearchQuery('');
        setSearchResults([]);
        setCurrentStep(2);
    };

    const addSymptomTag = (tag) => {
        if (data.symptoms.includes(tag)) return;
        setData('symptoms', data.symptoms ? `${data.symptoms}، ${tag}` : tag);
    };

    const addActionTag = (tag) => {
        if (data.action_taken.includes(tag)) return;
        setData('action_taken', data.action_taken ? `${data.action_taken}، ${tag}` : tag);
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('clinic.visits.store'));
    };

    const steps = [
        { id: 1, name: 'تحديد الطالب', icon: User, desc: 'البحث وعرض التنبيهات' },
        { id: 2, name: 'الأعراض والشكوى', icon: Stethoscope, desc: 'توثيق شكوى الطالب' },
        { id: 3, name: 'الإجراء وقرار الخروج', icon: Activity, desc: 'تحديد الحالة النهائية' },
    ];

    const getInitials = (name) => {
        if (!name) return 'ط';
        const parts = name.trim().split(/\s+/);
        if (parts.length >= 2) return `${parts[0][0]}${parts[1][0]}`;
        return name.substring(0, 2);
    };

    const isStepValid = (step) => {
        if (step === 1) return !!selectedStudent;
        if (step === 2) return data.symptoms.trim().length > 0;
        if (step === 3) return data.action_taken.trim().length > 0 && !!data.status;
        return true;
    };

    const dispositionOptions = [
        {
            value: 'returned_to_class',
            label: 'عودة للفصل',
            desc: 'الحالة مستقرة ويمكن إكمال اليوم الدراسي',
            icon: CheckCircle2,
            activeCls: 'bg-emerald-50 dark:bg-emerald-500/10 border-emerald-500 text-emerald-900 dark:text-emerald-200',
            iconActiveCls: 'bg-emerald-600 text-white',
            iconIdleCls: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
        },
        {
            value: 'sent_home',
            label: 'مغادرة للمنزل',
            desc: 'استدعاء ولي الأمر لاصطحاب الطالب',
            icon: Home,
            activeCls: 'bg-amber-50 dark:bg-amber-500/10 border-amber-500 text-amber-900 dark:text-amber-200',
            iconActiveCls: 'bg-amber-500 text-white',
            iconIdleCls: 'bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400',
        },
        {
            value: 'emergency',
            label: 'حالة طارئة',
            desc: 'طلب إسعاف عاجل ونقل للمستشفى',
            icon: Ambulance,
            activeCls: 'bg-rose-50 dark:bg-rose-500/10 border-rose-500 text-rose-900 dark:text-rose-200',
            iconActiveCls: 'bg-rose-600 text-white',
            iconIdleCls: 'bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400',
        },
    ];

    return (
        <AdminLayout activeMenu="لوحة العيادة">
            <Head title="تسجيل زيارة عيادة | النظام الإداري" />

            <div className="space-y-6 animate-fade-in">
                {/* Unified Page Header */}
                <div className="erp-page-header">
                    <div className="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div className="erp-page-header-icon">
                                <Stethoscope size={24} strokeWidth={1.8} />
                            </div>
                            <div>
                                <h1 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                                    تسجيل زيارة عيادة جديدة
                                </h1>
                                <p className="text-xs sm:text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                    توثيق مراجعة الطالب للعيادة، الأعراض، الإجراء المتخذ وقرار الخروج
                                </p>
                            </div>
                        </div>

                        <Link href={route('clinic.index')} className="erp-btn erp-btn-secondary shrink-0">
                            <ArrowRight size={16} />
                            <span>العودة للعيادة</span>
                        </Link>
                    </div>
                </div>

                {/* Stepper Bar */}
                <div className="erp-card p-3 sm:p-4">
                    <nav aria-label="خطوات تسجيل الزيارة">
                        <ol className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            {steps.map((step) => {
                                const isDone = step.id < currentStep;
                                const isCurrent = step.id === currentStep;
                                const Icon = step.icon;
                                return (
                                    <li key={step.id}>
                                        <div
                                            className={classNames(
                                                'flex items-center gap-3 p-2.5 rounded-md border transition-colors',
                                                isCurrent
                                                    ? 'bg-primary-50/70 dark:bg-primary-500/10 border-primary-300 dark:border-primary-500/40'
                                                    : isDone
                                                    ? 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700'
                                                    : 'bg-transparent border-transparent'
                                            )}
                                        >
                                            <div
                                                className={classNames(
                                                    'flex h-9 w-9 items-center justify-center rounded-md border text-sm font-bold shrink-0',
                                                    isDone
                                                        ? 'bg-primary-600 border-primary-600 text-white'
                                                        : isCurrent
                                                        ? 'bg-white dark:bg-slate-900 border-primary-500 text-primary-600 dark:text-primary-400'
                                                        : 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-400'
                                                )}
                                            >
                                                {isDone ? <CheckCircle2 size={17} /> : <Icon size={17} />}
                                            </div>
                                            <div className="min-w-0">
                                                <span
                                                    className={classNames(
                                                        'block text-xs font-bold truncate',
                                                        step.id <= currentStep
                                                            ? 'text-slate-900 dark:text-white'
                                                            : 'text-slate-400 dark:text-slate-500'
                                                    )}
                                                >
                                                    {step.id}. {step.name}
                                                </span>
                                                <span className="block text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                                    {step.desc}
                                                </span>
                                            </div>
                                        </div>
                                    </li>
                                );
                            })}
                        </ol>
                    </nav>
                </div>

                {/* Wizard Form Card */}
                <form onSubmit={submit} className="erp-card overflow-hidden">
                    <div className="p-5 sm:p-6 min-h-[340px]">
                        {/* STEP 1: Student Search & Selection */}
                        {currentStep === 1 && (
                            <div className="space-y-6 max-w-2xl mx-auto py-4">
                                <div className="text-center">
                                    <h2 className="text-lg font-bold text-slate-900 dark:text-white">البحث عن الطالب</h2>
                                    <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                                        أدخل اسم الطالب أو رقم الهوية للبدء بتسجيل الزيارة وعرض التنبيهات الطبية
                                    </p>
                                </div>

                                <div className="relative">
                                    <div className="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                        {isSearching ? (
                                            <div className="animate-spin h-4 w-4 border-2 border-primary-600 border-t-transparent rounded-full" />
                                        ) : (
                                            <Search className="h-4 w-4 text-slate-400" />
                                        )}
                                    </div>
                                    <input
                                        type="text"
                                        className="erp-input pr-9"
                                        placeholder="اكتب اسم الطالب أو رقم الهوية..."
                                        value={searchQuery}
                                        onChange={onSearchChange}
                                    />

                                    {searchQuery.length >= 2 && searchResults.length === 0 && !isSearching && (
                                        <div className="absolute z-20 w-full mt-1.5 bg-white dark:bg-[#121820] border border-slate-200 dark:border-slate-700 rounded-lg shadow-lg p-5 text-center">
                                            <p className="text-sm text-slate-500 dark:text-slate-400 font-semibold">
                                                لا يوجد طالب بهذا الاسم أو الرقم
                                            </p>
                                        </div>
                                    )}

                                    {searchResults.length > 0 && (
                                        <ul className="absolute z-20 w-full mt-1.5 bg-white dark:bg-[#121820] border border-slate-200 dark:border-slate-700 rounded-lg shadow-lg overflow-hidden max-h-72 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                            {searchResults.map((std) => (
                                                <li key={std.id}>
                                                    <button
                                                        type="button"
                                                        onClick={() => selectStudent(std)}
                                                        className="w-full text-right px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors flex items-center justify-between gap-3"
                                                    >
                                                        <div className="flex items-center gap-3 min-w-0">
                                                            <div className="h-9 w-9 rounded-full bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-500/25 flex items-center justify-center font-bold text-xs shrink-0">
                                                                {getInitials(std.name)}
                                                            </div>
                                                            <div className="min-w-0">
                                                                <p className="font-bold text-slate-900 dark:text-white text-sm truncate">
                                                                    {std.name}
                                                                </p>
                                                                <p className="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">
                                                                    {std.grade?.name || '-'}
                                                                    {std.division?.name ? ` - ${std.division.name}` : ''}
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <ChevronLeft size={16} className="text-slate-400 shrink-0" />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <InputError message={errors.student_id} className="mt-2 text-center" />
                                </div>

                                {selectedStudent && (
                                    <div className="p-4 border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50/50 dark:bg-emerald-500/10 rounded-lg space-y-3">
                                        <div className="flex items-center justify-between gap-3">
                                            <div className="flex items-center gap-3 min-w-0">
                                                <div className="h-10 w-10 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold text-sm shrink-0">
                                                    {getInitials(selectedStudent.name)}
                                                </div>
                                                <div className="min-w-0">
                                                    <span className="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 block">
                                                        الطالب المحدد
                                                    </span>
                                                    <h4 className="text-base font-black text-slate-900 dark:text-white truncate">
                                                        {selectedStudent.name}
                                                    </h4>
                                                    <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold">
                                                        {selectedStudent.grade?.name} - {selectedStudent.division?.name}
                                                    </p>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setSelectedStudent(null);
                                                    setData('student_id', '');
                                                }}
                                                className="erp-btn erp-btn-secondary !min-h-[34px] !py-1.5 !px-3 text-xs shrink-0"
                                            >
                                                تغيير
                                            </button>
                                        </div>

                                        {selectedStudent.medical_record &&
                                        (selectedStudent.medical_record.allergies ||
                                            selectedStudent.medical_record.chronic_diseases) ? (
                                            <div className="p-3 bg-white dark:bg-[#121820] rounded-md border border-amber-200 dark:border-amber-500/30 space-y-2">
                                                <div className="flex items-center gap-1.5 text-amber-800 dark:text-amber-300 font-bold text-xs">
                                                    <AlertTriangle size={15} className="text-amber-600" />
                                                    <span>تنبيه طبي خاص بالطالب:</span>
                                                </div>
                                                <div className="flex flex-wrap gap-2 text-xs font-bold">
                                                    {selectedStudent.medical_record.allergies && (
                                                        <span className="bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300 px-2 py-0.5 rounded border border-rose-200 dark:border-rose-500/25">
                                                            حساسية: {selectedStudent.medical_record.allergies}
                                                        </span>
                                                    )}
                                                    {selectedStudent.medical_record.chronic_diseases && (
                                                        <span className="bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-500/25">
                                                            مرض مزمن: {selectedStudent.medical_record.chronic_diseases}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        ) : (
                                            <div className="text-xs text-emerald-800 dark:text-emerald-300 font-semibold flex items-center gap-1.5 bg-white/80 dark:bg-[#121820]/60 px-3 py-2 rounded-md border border-emerald-200/70 dark:border-emerald-500/20">
                                                <CheckCircle2 size={14} className="text-emerald-600" />
                                                لا توجد تنبيهات أو حساسية مسبقة مسجلة.
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}

                        {/* STEP 2: Symptoms */}
                        {currentStep === 2 && (
                            <div className="space-y-5">
                                {selectedStudent && (
                                    <div className="bg-slate-50 dark:bg-slate-800/60 px-4 py-3 rounded-lg border border-slate-200 dark:border-slate-700 flex flex-wrap justify-between items-center gap-3">
                                        <div className="flex items-center gap-3">
                                            <div className="h-9 w-9 bg-primary-600 text-white rounded-full flex items-center justify-center font-bold text-xs shrink-0">
                                                {getInitials(selectedStudent.name)}
                                            </div>
                                            <div>
                                                <p className="font-bold text-sm text-slate-900 dark:text-white">
                                                    {selectedStudent.name}
                                                </p>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    {selectedStudent.grade?.name || '-'}
                                                    {selectedStudent.division?.name ? ` - ${selectedStudent.division.name}` : ''}
                                                </p>
                                            </div>
                                        </div>
                                        <Link
                                            href={route('clinic.records.show', selectedStudent.id)}
                                            target="_blank"
                                            className="erp-btn erp-btn-secondary !min-h-[34px] !py-1.5 !px-3 text-xs"
                                        >
                                            فتح الملف الطبي الكامل
                                        </Link>
                                    </div>
                                )}

                                <div>
                                    <label htmlFor="symptoms" className="erp-label text-sm">
                                        الأعراض أو شكوى الطالب <span className="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        id="symptoms"
                                        className="erp-input resize-none"
                                        rows="4"
                                        value={data.symptoms}
                                        onChange={(e) => setData('symptoms', e.target.value)}
                                        placeholder="صف الأعراض التي يشكو منها الطالب بدقة..."
                                        required
                                    />

                                    <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
                                        <span className="text-xs font-semibold text-slate-500 dark:text-slate-400 ml-1">
                                            اختيارات سريعة:
                                        </span>
                                        {commonSymptoms.map((sym) => (
                                            <button
                                                key={sym}
                                                type="button"
                                                onClick={() => addSymptomTag(sym)}
                                                className="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-primary-50 dark:hover:bg-primary-500/15 text-slate-700 dark:text-slate-200 hover:text-primary-700 dark:hover:text-primary-300 text-xs font-semibold transition-colors border border-slate-200 dark:border-slate-700 hover:border-primary-300"
                                            >
                                                + {sym}
                                            </button>
                                        ))}
                                    </div>
                                    <InputError message={errors.symptoms} className="mt-2" />
                                </div>
                            </div>
                        )}

                        {/* STEP 3: Treatment Action & Disposition */}
                        {currentStep === 3 && (
                            <div className="space-y-6">
                                <div>
                                    <label htmlFor="action_taken" className="erp-label text-sm">
                                        الإجراء المتخذ (الإسعاف أو العلاج) <span className="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        id="action_taken"
                                        className="erp-input resize-none"
                                        rows="3"
                                        value={data.action_taken}
                                        onChange={(e) => setData('action_taken', e.target.value)}
                                        placeholder="اكتب الإسعافات أو الإجراءات المقدمة للطالب..."
                                        required
                                    />

                                    <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
                                        <span className="text-xs font-semibold text-slate-500 dark:text-slate-400 ml-1">
                                            إجراءات متكررة:
                                        </span>
                                        {commonActions.map((act) => (
                                            <button
                                                key={act}
                                                type="button"
                                                onClick={() => addActionTag(act)}
                                                className="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-primary-50 dark:hover:bg-primary-500/15 text-slate-700 dark:text-slate-200 hover:text-primary-700 dark:hover:text-primary-300 text-xs font-semibold transition-colors border border-slate-200 dark:border-slate-700 hover:border-primary-300"
                                            >
                                                + {act}
                                            </button>
                                        ))}
                                    </div>
                                    <InputError message={errors.action_taken} className="mt-2" />
                                </div>

                                <div>
                                    <span className="erp-label text-sm mb-2.5">
                                        قرار الخروج والحالة النهائية <span className="text-rose-500">*</span>
                                    </span>
                                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        {dispositionOptions.map((opt) => {
                                            const selected = data.status === opt.value;
                                            const Icon = opt.icon;
                                            return (
                                                <label
                                                    key={opt.value}
                                                    className={classNames(
                                                        'cursor-pointer rounded-lg border p-4 flex items-start gap-3 transition-colors',
                                                        selected
                                                            ? opt.activeCls
                                                            : 'bg-white dark:bg-[#121820] border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600'
                                                    )}
                                                >
                                                    <input
                                                        type="radio"
                                                        className="sr-only"
                                                        name="status"
                                                        value={opt.value}
                                                        checked={selected}
                                                        onChange={(e) => setData('status', e.target.value)}
                                                    />
                                                    <div
                                                        className={classNames(
                                                            'w-10 h-10 rounded-md flex items-center justify-center shrink-0',
                                                            selected ? opt.iconActiveCls : opt.iconIdleCls
                                                        )}
                                                    >
                                                        <Icon size={20} />
                                                    </div>
                                                    <div>
                                                        <span className="block font-bold text-sm text-slate-900 dark:text-white">
                                                            {opt.label}
                                                        </span>
                                                        <span className="block text-xs text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                                            {opt.desc}
                                                        </span>
                                                    </div>
                                                </label>
                                            );
                                        })}
                                    </div>
                                    <InputError message={errors.status} className="mt-2" />
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Footer Controls */}
                    <div className="px-5 py-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/50 flex items-center justify-between gap-3">
                        {currentStep > 1 ? (
                            <button
                                type="button"
                                onClick={() => setCurrentStep((prev) => prev - 1)}
                                className="erp-btn erp-btn-secondary"
                            >
                                <ChevronRight size={17} />
                                <span>السابق</span>
                            </button>
                        ) : (
                            <div />
                        )}

                        {currentStep < 3 ? (
                            <button
                                type="button"
                                onClick={() => setCurrentStep((prev) => prev + 1)}
                                disabled={!isStepValid(currentStep)}
                                className="erp-btn erp-btn-primary disabled:opacity-40 disabled:cursor-not-allowed"
                            >
                                <span>التالي</span>
                                <ChevronLeft size={17} />
                            </button>
                        ) : (
                            <button
                                type="submit"
                                disabled={processing || !isStepValid(3)}
                                className="erp-btn erp-btn-primary disabled:opacity-40 disabled:cursor-not-allowed"
                            >
                                <Save size={17} />
                                <span>حفظ وإنهاء الزيارة</span>
                            </button>
                        )}
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
