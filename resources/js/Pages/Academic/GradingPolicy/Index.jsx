import React from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import SelectInput from '@/Components/SelectInput';
import { SlidersHorizontal, Save, Info } from 'lucide-react';

export default function GradingPolicyIndex({ policy, branches = [], isAdmin = false, filters = {} }) {
    const { data, setData, post, processing, errors } = useForm({
        branch_id: filters.branch_id || '',
        weekly_oral_max: policy?.weekly_oral_max ?? 5,
        weekly_homework_max: policy?.weekly_homework_max ?? 5,
        monthly_behavior_max: policy?.monthly_behavior_max ?? 10,
        monthly_exam_max: policy?.monthly_exam_max ?? 50,
        weeks_per_month: policy?.weeks_per_month ?? 4,
        semester_aggregate_max: policy?.semester_aggregate_max ?? 20,
        final_exam_max: policy?.final_exam_max ?? 80,
    });

    const monthlyTotal =
        Number(data.weeks_per_month || 0) * (Number(data.weekly_oral_max || 0) + Number(data.weekly_homework_max || 0)) +
        Number(data.monthly_behavior_max || 0) +
        Number(data.monthly_exam_max || 0);
    const semesterTotal = Number(data.semester_aggregate_max || 0) + Number(data.final_exam_max || 0);

    const handleBranchChange = (branchId) => {
        router.get(route('academic.grading-policy.index'), { branch_id: branchId || undefined }, { preserveState: false });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('academic.grading-policy.save'));
    };

    return (
        <AdminLayout>
            <Head title="سياسة الدرجات الموحدة" />

            <div className="erp-page-header">
                <div className="flex items-center gap-3">
                    <div className="erp-page-header-icon">
                        <SlidersHorizontal className="w-5 h-5" />
                    </div>
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white">سياسة الدرجات الموحدة</h1>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            توزيع وحدود الدرجات المعتمدة لجميع المواد الدراسية دون الحاجة لتخصيص كل مادة على حدة
                        </p>
                    </div>
                </div>
            </div>

            <div className="mt-4 space-y-4">
                {isAdmin && branches.length > 0 && (
                    <div className="erp-card p-4 flex flex-wrap items-center gap-3">
                        <label className="text-xs font-semibold text-slate-700 dark:text-slate-300">نطاق السياسة:</label>
                        <div className="w-72">
                            <SelectInput
                                value={data.branch_id}
                                onChange={(val) => handleBranchChange(val)}
                                options={[
                                    { value: '', label: 'السياسة العامة (الافتراضية لجميع الفروع)' },
                                    ...branches.map((b) => ({ value: b.id, label: `فرع: ${b.name}` })),
                                ]}
                                placeholder="اختر النطاق..."
                            />
                        </div>
                    </div>
                )}

                <div className="rounded-lg border border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/40 p-3 flex items-start gap-2.5 text-xs text-slate-600 dark:text-slate-300">
                    <Info className="w-4 h-4 text-emerald-700 dark:text-emerald-400 shrink-0 mt-0.5" />
                    <span>
                        تُطبَّق هذه القيم تلقائياً في التحقق من الحد الأعلى عند رصد الدرجات الشهرية والفصلية، وفي حساب المحصلة الفصلية الديناميكية لجميع المواد.
                    </span>
                </div>

                <form onSubmit={handleSubmit} className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    {/* Monthly limits */}
                    <div className="erp-card p-5 space-y-4">
                        <div className="flex items-center justify-between border-b border-slate-200 dark:border-slate-700/80 pb-3">
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white">حدود التقييم الشهري</h2>
                            <span className="erp-badge bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 tabular-nums">
                                المجموع الشهري: {monthlyTotal}
                            </span>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">عدد الأسابيع الافتراضي بالشهر</label>
                                <input type="number" min="1" max="6" className="erp-input w-full tabular-nums" value={data.weeks_per_month} onChange={(e) => setData('weeks_per_month', e.target.value)} />
                                {errors.weeks_per_month && <p className="text-xs text-red-600 mt-1">{errors.weeks_per_month}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">الشفهي (لكل أسبوع)</label>
                                <input type="number" step="0.5" min="0" className="erp-input w-full tabular-nums" value={data.weekly_oral_max} onChange={(e) => setData('weekly_oral_max', e.target.value)} />
                                {errors.weekly_oral_max && <p className="text-xs text-red-600 mt-1">{errors.weekly_oral_max}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">الواجبات (لكل أسبوع)</label>
                                <input type="number" step="0.5" min="0" className="erp-input w-full tabular-nums" value={data.weekly_homework_max} onChange={(e) => setData('weekly_homework_max', e.target.value)} />
                                {errors.weekly_homework_max && <p className="text-xs text-red-600 mt-1">{errors.weekly_homework_max}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">السلوك والمواظبة (شهري)</label>
                                <input type="number" step="0.5" min="0" className="erp-input w-full tabular-nums" value={data.monthly_behavior_max} onChange={(e) => setData('monthly_behavior_max', e.target.value)} />
                                {errors.monthly_behavior_max && <p className="text-xs text-red-600 mt-1">{errors.monthly_behavior_max}</p>}
                            </div>
                            <div className="col-span-2">
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">الاختبار الشهري / النصفي</label>
                                <input type="number" step="0.5" min="0" className="erp-input w-full tabular-nums" value={data.monthly_exam_max} onChange={(e) => setData('monthly_exam_max', e.target.value)} />
                                {errors.monthly_exam_max && <p className="text-xs text-red-600 mt-1">{errors.monthly_exam_max}</p>}
                            </div>
                        </div>
                    </div>

                    {/* Semester limits */}
                    <div className="erp-card p-5 space-y-4">
                        <div className="flex items-center justify-between border-b border-slate-200 dark:border-slate-700/80 pb-3">
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white">حدود النتيجة الفصلية</h2>
                            <span className="erp-badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200 tabular-nums">
                                المجموع الفصلي: {semesterTotal}
                            </span>
                        </div>

                        <div className="grid grid-cols-1 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">المحصلة الفصلية (من مجموع الأشهر المرفوعة)</label>
                                <input type="number" step="0.5" min="0" className="erp-input w-full tabular-nums" value={data.semester_aggregate_max} onChange={(e) => setData('semester_aggregate_max', e.target.value)} />
                                {errors.semester_aggregate_max && <p className="text-xs text-red-600 mt-1">{errors.semester_aggregate_max}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">درجة اختبار نهاية الفصل</label>
                                <input type="number" step="0.5" min="0" className="erp-input w-full tabular-nums" value={data.final_exam_max} onChange={(e) => setData('final_exam_max', e.target.value)} />
                                {errors.final_exam_max && <p className="text-xs text-red-600 mt-1">{errors.final_exam_max}</p>}
                            </div>
                        </div>

                        <div className="pt-3 border-t border-slate-200 dark:border-slate-700/80 flex justify-end">
                            <button type="submit" disabled={processing} className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-5 py-2 flex items-center gap-2 text-xs font-bold">
                                <Save className="w-4 h-4" />
                                {processing ? 'جاري الحفظ...' : 'حفظ السياسة الموحدة'}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
