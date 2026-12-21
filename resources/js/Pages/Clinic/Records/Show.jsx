import React, { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    HeartPulse, ArrowRight, User, AlertTriangle, Save, Activity,
    FileText, FileSignature, Stethoscope, Droplet, Weight, Ruler,
    Pill, ShieldAlert, Plus
} from 'lucide-react';
import InputError from '@/Components/InputError';
import { Tab } from '@headlessui/react';

function classNames(...classes) {
    return classes.filter(Boolean).join(' ');
}

export default function Show({ student }) {
    const medicalRecord = student.medicalRecord || {};

    const { data, setData, post, processing, errors } = useForm({
        height: medicalRecord.height || '',
        weight: medicalRecord.weight || '',
        blood_type: medicalRecord.blood_type || '',
        allergies: medicalRecord.allergies || '',
        chronic_diseases: medicalRecord.chronic_diseases || '',
        regular_medications: medicalRecord.regular_medications || '',
        past_surgeries: medicalRecord.past_surgeries || '',
        consent_given: medicalRecord.consent_given || false,
    });

    const [isEditing, setIsEditing] = useState(false);
    const [selectedIndex, setSelectedIndex] = useState(0);

    const submit = (e) => {
        e.preventDefault();
        post(route('clinic.records.update', student.id), {
            preserveScroll: true,
            onSuccess: () => setIsEditing(false),
        });
    };

    const getInitials = (name) => {
        if (!name) return 'ط';
        const parts = name.trim().split(/\s+/);
        if (parts.length >= 2) return `${parts[0][0]}${parts[1][0]}`;
        return name.substring(0, 2);
    };

    const calculateBMI = () => {
        if (!data.height || !data.weight || parseFloat(data.height) <= 0) return null;
        const hInMeters = parseFloat(data.height) / 100;
        const bmiVal = (parseFloat(data.weight) / (hInMeters * hInMeters)).toFixed(1);

        if (bmiVal < 18.5) {
            return {
                val: bmiVal,
                label: 'نقص وزن',
                badge: 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30',
                wrap: 'bg-sky-50/60 dark:bg-sky-500/10 border-sky-200 dark:border-sky-500/25',
                text: 'وزن أقل من الطبيعي',
            };
        }
        if (bmiVal <= 24.9) {
            return {
                val: bmiVal,
                label: 'وزن طبيعي',
                badge: 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
                wrap: 'bg-emerald-50/60 dark:bg-emerald-500/10 border-emerald-200 dark:border-emerald-500/25',
                text: 'وزن مثالي وطبيعي',
            };
        }
        if (bmiVal <= 29.9) {
            return {
                val: bmiVal,
                label: 'زيادة وزن',
                badge: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30',
                wrap: 'bg-amber-50/60 dark:bg-amber-500/10 border-amber-200 dark:border-amber-500/25',
                text: 'وزن زائد عن الطبيعي',
            };
        }
        return {
            val: bmiVal,
            label: 'سمنة',
            badge: 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30',
            wrap: 'bg-rose-50/60 dark:bg-rose-500/10 border-rose-200 dark:border-rose-500/25',
            text: 'سمنة تجب متابعتها',
        };
    };

    const bmiInfo = calculateBMI();

    const tabItems = [
        { label: 'المؤشرات الحيوية', icon: Activity },
        { label: 'الحساسية والأمراض المزمنة', icon: FileText },
        { label: 'الأدوية والعمليات', icon: Pill },
        { label: 'الإقرارات والموافقات', icon: FileSignature },
    ];

    return (
        <AdminLayout activeMenu="لوحة العيادة">
            <Head title={`الملف الطبي - ${student.name} | النظام الإداري`} />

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
                                    الملف الطبي للطالب
                                </h1>
                                <p className="text-xs sm:text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                    استعراض وتحديث المؤشرات الحيوية والتاريخ الطبي وإقرارات ولي الأمر
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                            <Link href={route('clinic.index')} className="erp-btn erp-btn-secondary">
                                <ArrowRight size={16} />
                                <span>العودة</span>
                            </Link>
                            <Link
                                href={route('clinic.visits.create', { student_id: student.id })}
                                className="erp-btn erp-btn-primary"
                            >
                                <Plus size={16} />
                                <span>تسجيل زيارة</span>
                            </Link>
                        </div>
                    </div>
                </div>

                {/* Medical Alert Banner (restrained, no animate-pulse) */}
                {(data.allergies || data.chronic_diseases) && (
                    <div className="bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 rounded-lg p-4 flex items-start gap-3">
                        <div className="w-9 h-9 rounded-md bg-rose-100 dark:bg-rose-500/20 text-rose-600 dark:text-rose-300 flex items-center justify-center shrink-0">
                            <ShieldAlert size={19} />
                        </div>
                        <div className="space-y-1.5 min-w-0">
                            <h3 className="text-sm font-bold text-rose-900 dark:text-rose-200">
                                تنبيه طبي مهم للطبيب / الممرض
                            </h3>
                            <div className="flex flex-wrap gap-2 text-xs font-bold">
                                {data.allergies && (
                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white dark:bg-[#121820] text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30">
                                        <AlertTriangle size={13} />
                                        الحساسية: {data.allergies}
                                    </span>
                                )}
                                {data.chronic_diseases && (
                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white dark:bg-[#121820] text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30">
                                        <HeartPulse size={13} />
                                        الأمراض المزمنة: {data.chronic_diseases}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* Patient Summary Card */}
                <div className="erp-card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div className="flex items-center gap-4 min-w-0">
                        <div className="h-14 w-14 rounded-full bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-500/30 flex items-center justify-center font-black text-lg shrink-0">
                            {getInitials(student.name)}
                        </div>
                        <div className="min-w-0">
                            <h2 className="text-xl font-black text-slate-900 dark:text-white truncate">{student.name}</h2>
                            <div className="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200">
                                    {student.grade?.name || '-'}
                                    {student.division?.name ? ` - ${student.division.name}` : ''}
                                </span>
                                {student.national_id && (
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-mono tabular-nums">
                                        الهوية: {student.national_id}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>

                    <div
                        className={classNames(
                            'inline-flex items-center gap-2 px-3 py-1.5 rounded-md border text-xs font-bold shrink-0',
                            data.consent_given
                                ? 'bg-emerald-50 dark:bg-emerald-500/10 border-emerald-200 dark:border-emerald-500/25 text-emerald-700 dark:text-emerald-300'
                                : 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'
                        )}
                    >
                        <FileSignature size={15} />
                        <span>{data.consent_given ? 'موافقة ولي الأمر متوفرة' : 'لا توجد موافقة مسجلة'}</span>
                    </div>
                </div>

                {/* Medical Form & Tabs */}
                <form onSubmit={submit} className="erp-card overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/50 flex flex-wrap justify-between items-center gap-3">
                        <h3 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Stethoscope className="text-primary-600" size={17} />
                            السجل الصحي المعتمد
                        </h3>

                        {!isEditing ? (
                            <button
                                type="button"
                                onClick={() => setIsEditing(true)}
                                className="erp-btn erp-btn-primary !min-h-[36px] !py-1.5 !px-3.5 text-xs"
                            >
                                <User size={14} />
                                <span>تعديل البيانات الطبية</span>
                            </button>
                        ) : (
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setIsEditing(false);
                                        setData({
                                            height: medicalRecord.height || '',
                                            weight: medicalRecord.weight || '',
                                            blood_type: medicalRecord.blood_type || '',
                                            allergies: medicalRecord.allergies || '',
                                            chronic_diseases: medicalRecord.chronic_diseases || '',
                                            regular_medications: medicalRecord.regular_medications || '',
                                            past_surgeries: medicalRecord.past_surgeries || '',
                                            consent_given: medicalRecord.consent_given || false,
                                        });
                                    }}
                                    className="erp-btn erp-btn-secondary !min-h-[36px] !py-1.5 !px-3.5 text-xs"
                                >
                                    إلغاء
                                </button>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="erp-btn erp-btn-primary !min-h-[36px] !py-1.5 !px-4 text-xs"
                                >
                                    <Save size={14} />
                                    <span>حفظ التعديلات</span>
                                </button>
                            </div>
                        )}
                    </div>

                    <div className="p-5">
                        <Tab.Group selectedIndex={selectedIndex} onChange={setSelectedIndex}>
                            <Tab.List className="flex gap-1.5 overflow-x-auto pb-1 mb-5 border-b border-slate-200 dark:border-slate-800">
                                {tabItems.map((t) => {
                                    const Icon = t.icon;
                                    return (
                                        <Tab
                                            key={t.label}
                                            className={({ selected }) =>
                                                classNames(
                                                    'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md text-xs font-bold whitespace-nowrap transition-colors focus:outline-none mb-2',
                                                    selected
                                                        ? 'bg-primary-600 text-white'
                                                        : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                                )
                                            }
                                        >
                                            <Icon size={15} />
                                            <span>{t.label}</span>
                                        </Tab>
                                    );
                                })}
                            </Tab.List>

                            <Tab.Panels>
                                {/* 1. Vitals */}
                                <Tab.Panel className="focus:outline-none space-y-4">
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                        <div className="stat-card primary">
                                            <div className="flex items-center gap-2.5 mb-3">
                                                <div className="w-8 h-8 rounded-md bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                                    <Ruler size={16} />
                                                </div>
                                                <div>
                                                    <h4 className="text-xs font-bold text-slate-900 dark:text-white">الطول</h4>
                                                    <span className="text-[11px] text-slate-400">بالسنتيمتر</span>
                                                </div>
                                            </div>
                                            {isEditing ? (
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    className="erp-input tabular-nums font-bold"
                                                    value={data.height}
                                                    onChange={(e) => setData('height', e.target.value)}
                                                    placeholder="140"
                                                />
                                            ) : (
                                                <div className="text-2xl font-black text-slate-900 dark:text-white tabular-nums">
                                                    {data.height || '---'}
                                                    {data.height && <span className="text-xs font-semibold text-slate-400 mr-1.5">سم</span>}
                                                </div>
                                            )}
                                            <InputError message={errors.height} className="mt-1.5" />
                                        </div>

                                        <div className="stat-card success">
                                            <div className="flex items-center gap-2.5 mb-3">
                                                <div className="w-8 h-8 rounded-md bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                                                    <Weight size={16} />
                                                </div>
                                                <div>
                                                    <h4 className="text-xs font-bold text-slate-900 dark:text-white">الوزن</h4>
                                                    <span className="text-[11px] text-slate-400">بالكيلوجرام</span>
                                                </div>
                                            </div>
                                            {isEditing ? (
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    className="erp-input tabular-nums font-bold"
                                                    value={data.weight}
                                                    onChange={(e) => setData('weight', e.target.value)}
                                                    placeholder="45"
                                                />
                                            ) : (
                                                <div className="text-2xl font-black text-slate-900 dark:text-white tabular-nums">
                                                    {data.weight || '---'}
                                                    {data.weight && <span className="text-xs font-semibold text-slate-400 mr-1.5">كجم</span>}
                                                </div>
                                            )}
                                            <InputError message={errors.weight} className="mt-1.5" />
                                        </div>

                                        <div className="stat-card danger">
                                            <div className="flex items-center gap-2.5 mb-3">
                                                <div className="w-8 h-8 rounded-md bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                                                    <Droplet size={16} />
                                                </div>
                                                <div>
                                                    <h4 className="text-xs font-bold text-slate-900 dark:text-white">فصيلة الدم</h4>
                                                    <span className="text-[11px] text-slate-400">نوع الفصيلة</span>
                                                </div>
                                            </div>
                                            {isEditing ? (
                                                <select
                                                    className="erp-select font-bold"
                                                    value={data.blood_type}
                                                    onChange={(e) => setData('blood_type', e.target.value)}
                                                >
                                                    <option value="">غير محدد</option>
                                                    {['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'].map((type) => (
                                                        <option key={type} value={type}>{type}</option>
                                                    ))}
                                                </select>
                                            ) : (
                                                <div className="text-2xl font-black text-slate-900 dark:text-white font-mono">
                                                    {data.blood_type || '---'}
                                                </div>
                                            )}
                                            <InputError message={errors.blood_type} className="mt-1.5" />
                                        </div>
                                    </div>

                                    {bmiInfo && (
                                        <div className={classNames('p-4 rounded-lg border flex flex-wrap items-center justify-between gap-4', bmiInfo.wrap)}>
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <h4 className="text-sm font-bold text-slate-900 dark:text-white">مؤشر كتلة الجسم (BMI)</h4>
                                                    <span className={classNames('px-2 py-0.5 rounded text-[11px] font-bold border', bmiInfo.badge)}>
                                                        {bmiInfo.label}
                                                    </span>
                                                </div>
                                                <p className="text-xs text-slate-600 dark:text-slate-300 mt-1">{bmiInfo.text}</p>
                                            </div>
                                            <div className="text-left">
                                                <span className="text-2xl font-black font-mono tabular-nums text-slate-900 dark:text-white">
                                                    {bmiInfo.val}
                                                </span>
                                                <span className="block text-[11px] text-slate-500 dark:text-slate-400">kg/m²</span>
                                            </div>
                                        </div>
                                    )}
                                </Tab.Panel>

                                {/* 2. Allergies & Chronic */}
                                <Tab.Panel className="focus:outline-none space-y-4">
                                    <div>
                                        <label htmlFor="allergies" className="erp-label">
                                            الحساسية المعروفة (أدوية، أطعمة، بيئية)
                                        </label>
                                        <textarea
                                            id="allergies"
                                            className="erp-input disabled:bg-slate-50 dark:disabled:bg-slate-900/40"
                                            rows="3"
                                            value={data.allergies}
                                            onChange={(e) => setData('allergies', e.target.value)}
                                            disabled={!isEditing}
                                            placeholder="أدخل أي نوع حساسية يعاني منها الطالب..."
                                        />
                                        <InputError message={errors.allergies} className="mt-1.5" />
                                    </div>

                                    <div>
                                        <label htmlFor="chronic_diseases" className="erp-label">
                                            الأمراض المزمنة (ربو، سكري، ضغط، إلخ)
                                        </label>
                                        <textarea
                                            id="chronic_diseases"
                                            className="erp-input disabled:bg-slate-50 dark:disabled:bg-slate-900/40"
                                            rows="3"
                                            value={data.chronic_diseases}
                                            onChange={(e) => setData('chronic_diseases', e.target.value)}
                                            disabled={!isEditing}
                                            placeholder="أدخل الأمراض المزمنة إن وجدت..."
                                        />
                                        <InputError message={errors.chronic_diseases} className="mt-1.5" />
                                    </div>
                                </Tab.Panel>

                                {/* 3. Medications & Surgeries */}
                                <Tab.Panel className="focus:outline-none">
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label htmlFor="regular_medications" className="erp-label">
                                                الأدوية المعتادة والمتكررة
                                            </label>
                                            <textarea
                                                id="regular_medications"
                                                className="erp-input disabled:bg-slate-50 dark:disabled:bg-slate-900/40"
                                                rows="4"
                                                value={data.regular_medications}
                                                onChange={(e) => setData('regular_medications', e.target.value)}
                                                disabled={!isEditing}
                                                placeholder="الأدوية الموصوفة للطالب بشكل دائم..."
                                            />
                                            <InputError message={errors.regular_medications} className="mt-1.5" />
                                        </div>

                                        <div>
                                            <label htmlFor="past_surgeries" className="erp-label">
                                                العمليات الجراحية والعمليات السابقة
                                            </label>
                                            <textarea
                                                id="past_surgeries"
                                                className="erp-input disabled:bg-slate-50 dark:disabled:bg-slate-900/40"
                                                rows="4"
                                                value={data.past_surgeries}
                                                onChange={(e) => setData('past_surgeries', e.target.value)}
                                                disabled={!isEditing}
                                                placeholder="تفاصيل أي عمليات جراحية خضع لها الطالب..."
                                            />
                                            <InputError message={errors.past_surgeries} className="mt-1.5" />
                                        </div>
                                    </div>
                                </Tab.Panel>

                                {/* 4. Consent */}
                                <Tab.Panel className="focus:outline-none">
                                    <label
                                        className={classNames(
                                            'flex items-start gap-3 p-4 border rounded-lg transition-colors',
                                            isEditing ? 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50' : 'cursor-default',
                                            data.consent_given
                                                ? 'border-emerald-300 dark:border-emerald-500/35 bg-emerald-50/50 dark:bg-emerald-500/10'
                                                : 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/40'
                                        )}
                                    >
                                        <input
                                            type="checkbox"
                                            className="mt-1 h-4 w-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500 disabled:opacity-50"
                                            checked={data.consent_given}
                                            onChange={(e) => setData('consent_given', e.target.checked)}
                                            disabled={!isEditing}
                                        />
                                        <div>
                                            <span className="block text-sm font-bold text-slate-900 dark:text-white">
                                                موافقة ولي الأمر الطبية المعتمدة
                                            </span>
                                            <span className="block text-xs text-slate-600 dark:text-slate-300 mt-1 leading-relaxed">
                                                إقرار وموافقة رسمية مسجلة من ولي الأمر تتيح لعيادة المدرسة تقديم الإسعافات الأولية الأساسية وإعطاء الخافض أو المسكن البسيط عند الحاجة أثناء تواجد الطالب في المدرسة.
                                            </span>
                                        </div>
                                    </label>
                                    <InputError message={errors.consent_given} className="mt-2" />
                                </Tab.Panel>
                            </Tab.Panels>
                        </Tab.Group>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
