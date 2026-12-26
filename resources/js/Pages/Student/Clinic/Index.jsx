import React, { useState, useEffect } from 'react';
import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import ChildSelector from '@/Components/ChildSelector';
import {
    HeartPulse, AlertTriangle, CheckCircle2, Edit2, Save,
    X, Clock, User, ShieldAlert, LogOut, Activity, FileText
} from 'lucide-react';

const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

export default function ParentClinicIndex({
    student = null,
    children = [],
    activeChildId = null,
    isParent = true,
    medicalRecord = null,
    visits = [],
}) {
    const [isEditing, setIsEditing] = useState(false);

    const form = useForm({
        student_id: student?.id || '',
        height: medicalRecord?.height ?? '',
        weight: medicalRecord?.weight ?? '',
        blood_type: medicalRecord?.blood_type ?? '',
        allergies: medicalRecord?.allergies ?? '',
        chronic_diseases: medicalRecord?.chronic_diseases ?? '',
        regular_medications: medicalRecord?.regular_medications ?? '',
        past_surgeries: medicalRecord?.past_surgeries ?? '',
        consent_given: Boolean(medicalRecord?.consent_given ?? false),
    });

    useEffect(() => {
        setIsEditing(false);
        form.setData({
            student_id: student?.id || '',
            height: medicalRecord?.height ?? '',
            weight: medicalRecord?.weight ?? '',
            blood_type: medicalRecord?.blood_type ?? '',
            allergies: medicalRecord?.allergies ?? '',
            chronic_diseases: medicalRecord?.chronic_diseases ?? '',
            regular_medications: medicalRecord?.regular_medications ?? '',
            past_surgeries: medicalRecord?.past_surgeries ?? '',
            consent_given: Boolean(medicalRecord?.consent_given ?? false),
        });
    }, [student?.id, medicalRecord?.updated_at]);

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(route('parent.clinic.medical-record.update'), {
            preserveScroll: true,
            onSuccess: () => setIsEditing(false),
        });
    };

    const getStatusBadge = (status) => {
        const map = {
            returned_to_class: {
                label: 'عاد للفصل',
                cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:border-emerald-500/30',
                Icon: CheckCircle2,
            },
            sent_home: {
                label: 'غادر للمنزل',
                cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/30',
                Icon: LogOut,
            },
            emergency: {
                label: 'حالة طارئة',
                cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:border-rose-500/30',
                Icon: ShieldAlert,
            },
        };
        const info = map[status] || map.returned_to_class;
        const Icon = info.Icon;
        return (
            <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded border text-xs font-semibold ${info.cls}`}>
                <Icon size={12} />
                {info.label}
            </span>
        );
    };

    return (
        <AdminLayout activeMenu="العيادة والملف الطبي">
            <Head title="العيادة والملف الطبي" />

            <div className="space-y-4">
                {isParent && <ChildSelector children={children} activeChildId={activeChildId} />}

                <div className="erp-page-header flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="erp-page-header-icon">
                            <HeartPulse size={22} strokeWidth={1.8} />
                        </div>
                        <div>
                            <h1 className="text-lg font-bold text-slate-900 dark:text-white">
                                العيادة والملف الطبي {student?.name ? `— ${student.name}` : ''}
                            </h1>
                            {student?.grade && (
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    {student.grade}{student.division ? ` — ${student.division}` : ''}
                                </p>
                            )}
                        </div>
                    </div>

                    {student && isParent && !isEditing && (
                        <button
                            type="button"
                            onClick={() => setIsEditing(true)}
                            className="erp-btn erp-btn-primary text-xs"
                        >
                            <Edit2 size={14} />
                            <span>{medicalRecord ? 'تحديث الملف الطبي' : 'إضافة البيانات الطبية'}</span>
                        </button>
                    )}
                </div>

                {!student ? (
                    <div className="erp-card p-10 text-center text-slate-400">
                        <HeartPulse size={34} className="mx-auto mb-2 opacity-40" />
                        <p className="text-sm font-medium">لا يوجد طالب مرتبط بهذا الحساب حالياً.</p>
                    </div>
                ) : (
                    <>
                        {/* Medical Record Summary / Edit Form */}
                        <div className="erp-card p-5 space-y-4">
                            <div className="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-slate-800">
                                <div className="flex items-center gap-2">
                                    <FileText size={16} className="text-primary-600" />
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white">الملف الطبي الأساسي</h2>
                                </div>
                                {medicalRecord?.updated_at && (
                                    <span className="text-[11px] text-slate-500 tabular-nums" dir="ltr">
                                        آخر تحديث: {medicalRecord.updated_at}
                                    </span>
                                )}
                            </div>

                            {isEditing ? (
                                <form onSubmit={handleSubmit} className="space-y-4">
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">الطول (سم)</label>
                                            <input
                                                type="number" step="0.1" min="30" max="250"
                                                value={form.data.height}
                                                onChange={(e) => form.setData('height', e.target.value)}
                                                className="erp-input tabular-nums"
                                            />
                                            {form.errors.height && <p className="text-[11px] text-rose-600 mt-1">{form.errors.height}</p>}
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">الوزن (كجم)</label>
                                            <input
                                                type="number" step="0.1" min="10" max="200"
                                                value={form.data.weight}
                                                onChange={(e) => form.setData('weight', e.target.value)}
                                                className="erp-input tabular-nums"
                                            />
                                            {form.errors.weight && <p className="text-[11px] text-rose-600 mt-1">{form.errors.weight}</p>}
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">فصيلة الدم</label>
                                            <select
                                                value={form.data.blood_type}
                                                onChange={(e) => form.setData('blood_type', e.target.value)}
                                                className="erp-input"
                                            >
                                                <option value="">غير محددة</option>
                                                {BLOOD_TYPES.map((bt) => (
                                                    <option key={bt} value={bt}>{bt}</option>
                                                ))}
                                            </select>
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">الحساسية (أطعمة / أدوية)</label>
                                            <textarea
                                                rows={2}
                                                value={form.data.allergies}
                                                onChange={(e) => form.setData('allergies', e.target.value)}
                                                className="erp-input"
                                                placeholder="مثال: حساسية من البنسلين أو المكسرات..."
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">الأمراض المزمنة</label>
                                            <textarea
                                                rows={2}
                                                value={form.data.chronic_diseases}
                                                onChange={(e) => form.setData('chronic_diseases', e.target.value)}
                                                className="erp-input"
                                                placeholder="مثال: الربو، السكري..."
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">الأدوية الدائمة</label>
                                            <textarea
                                                rows={2}
                                                value={form.data.regular_medications}
                                                onChange={(e) => form.setData('regular_medications', e.target.value)}
                                                className="erp-input"
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">العمليات الجراحية السابقة</label>
                                            <textarea
                                                rows={2}
                                                value={form.data.past_surgeries}
                                                onChange={(e) => form.setData('past_surgeries', e.target.value)}
                                                className="erp-input"
                                            />
                                        </div>
                                    </div>

                                    <label className="flex items-center gap-2.5 p-3 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/40 text-xs font-medium text-slate-700 dark:text-slate-200 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={form.data.consent_given}
                                            onChange={(e) => form.setData('consent_given', e.target.checked)}
                                            className="rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                                        />
                                        <span>أوافق على تقديم الإسعافات الأولية والأدوية الأساسية لابني/ابنتي عند الحاجة في العيادة المدرسية.</span>
                                    </label>

                                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                                        <button
                                            type="button"
                                            onClick={() => setIsEditing(false)}
                                            className="erp-btn erp-btn-secondary text-xs"
                                        >
                                            <X size={14} />
                                            <span>إلغاء</span>
                                        </button>
                                        <button type="submit" disabled={form.processing} className="erp-btn erp-btn-primary text-xs">
                                            <Save size={14} />
                                            <span>{form.processing ? 'جاري الحفظ...' : 'حفظ التغييرات'}</span>
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <>
                                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                            <p className="text-slate-500">فصيلة الدم</p>
                                            <p className="text-base font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                                {medicalRecord?.blood_type || '—'}
                                            </p>
                                        </div>
                                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                            <p className="text-slate-500">الطول</p>
                                            <p className="text-base font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                                {medicalRecord?.height ? `${medicalRecord.height} سم` : '—'}
                                            </p>
                                        </div>
                                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                            <p className="text-slate-500">الوزن</p>
                                            <p className="text-base font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                                {medicalRecord?.weight ? `${medicalRecord.weight} كجم` : '—'}
                                            </p>
                                        </div>
                                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                            <p className="text-slate-500">مؤشر كتلة الجسم (BMI)</p>
                                            <p className="text-base font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                                {medicalRecord?.bmi ?? '—'}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                        <div className="p-3 rounded-md border border-slate-200 dark:border-slate-700">
                                            <p className="font-bold text-rose-700 dark:text-rose-400 flex items-center gap-1.5 mb-1">
                                                <AlertTriangle size={13} /> الحساسية
                                            </p>
                                            <p className="text-slate-700 dark:text-slate-300">{medicalRecord?.allergies || 'لا توجد حساسية مسجّلة'}</p>
                                        </div>
                                        <div className="p-3 rounded-md border border-slate-200 dark:border-slate-700">
                                            <p className="font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1.5 mb-1">
                                                <Activity size={13} /> الأمراض المزمنة
                                            </p>
                                            <p className="text-slate-700 dark:text-slate-300">{medicalRecord?.chronic_diseases || 'لا توجد أمراض مزمنة مسجّلة'}</p>
                                        </div>
                                        <div className="p-3 rounded-md border border-slate-200 dark:border-slate-700">
                                            <p className="font-bold text-slate-700 dark:text-slate-300 mb-1">الأدوية الدائمة</p>
                                            <p className="text-slate-700 dark:text-slate-300">{medicalRecord?.regular_medications || '—'}</p>
                                        </div>
                                        <div className="p-3 rounded-md border border-slate-200 dark:border-slate-700">
                                            <p className="font-bold text-slate-700 dark:text-slate-300 mb-1">العمليات الجراحية السابقة</p>
                                            <p className="text-slate-700 dark:text-slate-300">{medicalRecord?.past_surgeries || '—'}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-400 pt-1">
                                        {medicalRecord?.consent_given ? (
                                            <span className="inline-flex items-center gap-1.5 text-emerald-700 dark:text-emerald-400">
                                                <CheckCircle2 size={14} /> تمت الموافقة على تقديم الإسعافات الأولية
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center gap-1.5 text-amber-700 dark:text-amber-400">
                                                <AlertTriangle size={14} /> لم تُمنح الموافقة المسبقة على الإسعافات الأولية بعد
                                            </span>
                                        )}
                                    </div>
                                </>
                            )}
                        </div>

                        {/* Clinic Visits History */}
                        <div className="erp-table-wrapper">
                            <div className="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <Clock size={16} className="text-slate-500" />
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white">سجل زيارات العيادة</h2>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300 tabular-nums">
                                        {visits.length}
                                    </span>
                                </div>
                            </div>

                            <div className="erp-table-scroll">
                                <table className="erp-table">
                                    <thead>
                                        <tr>
                                            <th>التاريخ والوقت</th>
                                            <th>الأعراض / الشكوى</th>
                                            <th>الإجراء المتخذ</th>
                                            <th>الحالة</th>
                                            <th>الممرض / المسجّل</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {visits.length > 0 ? (
                                            visits.map((v) => (
                                                <tr key={v.id}>
                                                    <td className="whitespace-nowrap text-xs tabular-nums" dir="ltr">
                                                        {v.visited_at ? new Date(v.visited_at).toLocaleString('en-CA', { hour12: false }).slice(0, 16) : '—'}
                                                    </td>
                                                    <td className="text-xs text-slate-700 dark:text-slate-300">{v.symptoms || '—'}</td>
                                                    <td className="text-xs text-slate-700 dark:text-slate-300">{v.action_taken || '—'}</td>
                                                    <td className="whitespace-nowrap">{getStatusBadge(v.status)}</td>
                                                    <td className="whitespace-nowrap text-xs text-slate-600 dark:text-slate-400">
                                                        <span className="inline-flex items-center gap-1">
                                                            <User size={12} /> {v.nurse_name || '—'}
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan="5" className="py-10 text-center text-slate-400 text-xs">
                                                    لا توجد زيارات للعيادة المدرسية مسجّلة حتى الآن.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </AdminLayout>
    );
}
