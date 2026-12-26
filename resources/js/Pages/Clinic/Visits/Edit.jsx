import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    HeartPulse, ArrowRight, Save, AlertTriangle, Clock,
    User, ShieldAlert, CheckCircle2, LogOut, Bell
} from 'lucide-react';

export default function EditVisit({ visit }) {
    const { data, setData, put, processing, errors } = useForm({
        visited_at: visit.visited_at || '',
        symptoms: visit.symptoms || '',
        action_taken: visit.action_taken || '',
        status: visit.status || 'returned_to_class',
        notify_parent: false,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        put(route('clinic.visits.update', visit.id));
    };

    const statusOptions = [
        {
            value: 'returned_to_class',
            label: 'عاد للفصل',
            desc: 'حالة مستقرة وعاد الطالب إلى صفه الدراسي',
            icon: CheckCircle2,
            activeCls: 'border-emerald-500 bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        },
        {
            value: 'sent_home',
            label: 'غادر للمنزل',
            desc: 'تم إشعار ولي الأمر وغادر الطالب المدرسة',
            icon: LogOut,
            activeCls: 'border-amber-500 bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300',
        },
        {
            value: 'emergency',
            label: 'حالة طارئة',
            desc: 'حالة حرجة تتطلب تدخلاً عاجلاً أو تحويلاً طبياً',
            icon: ShieldAlert,
            activeCls: 'border-rose-500 bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300',
        },
    ];

    const record = visit.student?.medical_record;

    return (
        <AdminLayout activeMenu="لوحة العيادة">
            <Head title={`تعديل زيارة العيادة #${visit.id}`} />

            <div className="max-w-4xl space-y-4">
                <div className="erp-page-header flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="erp-page-header-icon">
                            <HeartPulse size={22} strokeWidth={1.8} />
                        </div>
                        <div>
                            <h1 className="text-lg font-bold text-slate-900 dark:text-white">
                                تعديل زيارة العيادة <span className="font-mono text-slate-500">#{visit.id}</span>
                            </h1>
                            <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                الطالب: {visit.student?.name} {visit.student?.grade ? `— ${visit.student.grade}` : ''} {visit.student?.division ? `(${visit.student.division})` : ''}
                            </p>
                        </div>
                    </div>

                    <Link href={route('clinic.index')} className="erp-btn erp-btn-secondary">
                        <ArrowRight size={15} />
                        <span>العودة للوحة العيادة</span>
                    </Link>
                </div>

                {/* Medical alert banner if student has allergies or chronic diseases */}
                {(record?.allergies || record?.chronic_diseases) && (
                    <div className="bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-lg p-3.5 flex items-start gap-2.5 text-xs">
                        <AlertTriangle size={16} className="text-amber-600 shrink-0 mt-0.5" />
                        <div className="space-y-1 text-amber-800 dark:text-amber-200">
                            {record.allergies && (
                                <p><span className="font-bold">حساسية مسجلة:</span> {record.allergies}</p>
                            )}
                            {record.chronic_diseases && (
                                <p><span className="font-bold">أمراض مزمنة:</span> {record.chronic_diseases}</p>
                            )}
                        </div>
                    </div>
                )}

                <form onSubmit={handleSubmit} className="erp-card p-5 space-y-5">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pb-4 border-b border-slate-200 dark:border-slate-800">
                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">
                                تاريخ ووقت الزيارة
                            </label>
                            <div className="relative">
                                <Clock size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <input
                                    type="datetime-local"
                                    value={data.visited_at}
                                    onChange={(e) => setData('visited_at', e.target.value)}
                                    className="erp-input pr-9 tabular-nums"
                                />
                            </div>
                            {errors.visited_at && <p className="text-xs text-rose-600 mt-1">{errors.visited_at}</p>}
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">
                                الممرض / المسجّل
                            </label>
                            <div className="flex items-center gap-2 px-3 py-2 rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-xs font-semibold text-slate-700 dark:text-slate-200 min-h-[38px]">
                                <User size={14} className="text-slate-400" />
                                <span>{visit.nurse_name || '—'}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                            الشكوى / الأعراض <span className="text-rose-500">*</span>
                        </label>
                        <textarea
                            rows={3}
                            value={data.symptoms}
                            onChange={(e) => setData('symptoms', e.target.value)}
                            className="erp-input"
                            placeholder="اكتب الأعراض التي اشتكى منها الطالب..."
                            required
                        />
                        {errors.symptoms && <p className="text-xs text-rose-600 mt-1">{errors.symptoms}</p>}
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                            الإجراء المتخذ / الإسعاف الأولي <span className="text-rose-500">*</span>
                        </label>
                        <textarea
                            rows={3}
                            value={data.action_taken}
                            onChange={(e) => setData('action_taken', e.target.value)}
                            className="erp-input"
                            placeholder="اكتب الإجراء الطبي أو الإسعاف المتخذ..."
                            required
                        />
                        {errors.action_taken && <p className="text-xs text-rose-600 mt-1">{errors.action_taken}</p>}
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-2">
                            تصنيف الحالة النهائية <span className="text-rose-500">*</span>
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            {statusOptions.map((opt) => {
                                const Icon = opt.icon;
                                const active = data.status === opt.value;
                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        onClick={() => setData('status', opt.value)}
                                        className={`text-right p-3 rounded-md border transition-colors ${
                                            active
                                                ? opt.activeCls
                                                : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800/60 text-slate-700 dark:text-slate-300'
                                        }`}
                                    >
                                        <div className="flex items-center gap-2 font-bold text-xs">
                                            <Icon size={15} />
                                            <span>{opt.label}</span>
                                        </div>
                                        <p className="text-[11px] opacity-80 mt-1">{opt.desc}</p>
                                    </button>
                                );
                            })}
                        </div>
                        {errors.status && <p className="text-xs text-rose-600 mt-1">{errors.status}</p>}
                    </div>

                    <label className="flex items-center gap-2.5 p-3 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 cursor-pointer text-xs font-medium text-slate-700 dark:text-slate-200">
                        <input
                            type="checkbox"
                            checked={data.notify_parent}
                            onChange={(e) => setData('notify_parent', e.target.checked)}
                            className="rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                        />
                        <Bell size={14} className="text-primary-600" />
                        <span>إعادة إشعار ولي الأمر بهذا التحديث (يُرسل تلقائياً عند تصعيد الحالة إلى طارئة أو مغادرة للمنزل)</span>
                    </label>

                    <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-800">
                        <Link href={route('clinic.index')} className="erp-btn erp-btn-secondary">
                            إلغاء
                        </Link>
                        <button type="submit" disabled={processing} className="erp-btn erp-btn-primary">
                            <Save size={15} />
                            <span>{processing ? 'جاري الحفظ...' : 'حفظ التعديلات'}</span>
                        </button>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
