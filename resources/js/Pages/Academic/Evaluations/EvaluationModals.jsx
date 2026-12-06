import React, { useState, useEffect } from 'react';
import { router, useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import { Plus, Edit2, Trash2, X, Check, Settings, Sliders, ListChecks, ToggleLeft, ToggleRight, Sparkles, Bell, RotateCcw, Calendar } from 'lucide-react';
import Swal from 'sweetalert2';

function ModalHeader({ icon: Icon, title, onClose }) {
    return (
        <div className="relative -mx-6 -mt-6 mb-5 px-6 py-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/60">
            <div className="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-emerald-500 to-teal-500" />
            <div className="flex items-center justify-between">
                <h3 className="text-base md:text-lg font-black text-slate-800 dark:text-white flex items-center gap-2.5">
                    <div className="w-9 h-9 rounded-xl bg-primary-100 dark:bg-primary-500/20 text-primary-600 dark:text-primary-400 flex items-center justify-center shrink-0">
                        <Icon size={18} />
                    </div>
                    {title}
                </h3>
                <button
                    type="button"
                    onClick={onClose}
                    className="w-8 h-8 rounded-xl bg-white dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700 text-slate-400 hover:text-rose-500 flex items-center justify-center transition-colors"
                >
                    <X size={16} />
                </button>
            </div>
        </div>
    );
}

export function CriteriaModal({ isOpen, onClose, allCriteria = [] }) {
    const [targetTab, setTargetTab] = useState('teacher');
    const [editingId, setEditingId] = useState(null);

    const form = useForm({
        name: '',
        target_type: 'teacher',
        sort_order: 1,
        is_active: true,
    });

    const filteredCriteria = allCriteria.filter((c) => c.target_type === targetTab);

    const startEdit = (item) => {
        setEditingId(item.id);
        form.setData({
            name: item.name,
            target_type: item.target_type,
            sort_order: item.sort_order ?? 1,
            is_active: Boolean(item.is_active),
        });
        form.clearErrors();
    };

    const resetForm = (nextTarget = targetTab) => {
        setEditingId(null);
        form.setData({
            name: '',
            target_type: nextTarget,
            sort_order: (allCriteria.filter((c) => c.target_type === nextTarget).length || 0) + 1,
            is_active: true,
        });
        form.clearErrors();
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (editingId) {
            form.put(route('academic.evaluations.criteria.update', editingId), {
                preserveScroll: true,
                onSuccess: () => {
                    resetForm(targetTab);
                    Swal.fire({ icon: 'success', title: 'تم التحديث', text: 'تم تحديث معيار التقييم بنجاح.', timer: 1600, showConfirmButton: false });
                },
            });
        } else {
            form.post(route('academic.evaluations.criteria.store'), {
                preserveScroll: true,
                onSuccess: () => {
                    resetForm(targetTab);
                    Swal.fire({ icon: 'success', title: 'تمت الإضافة', text: 'تم إضافة معيار التقييم بنجاح.', timer: 1600, showConfirmButton: false });
                },
            });
        }
    };

    const handleToggle = (item) => {
        router.patch(route('academic.evaluations.criteria.toggle', item.id), {}, { preserveScroll: true });
    };

    const handleDelete = (item) => {
        Swal.fire({
            title: 'تأكيد الحذف',
            text: `هل تريد حذف معيار "${item.name}"؟ (سيتم تعطيله إذا كان مرتبطاً بتقييمات سابقة)`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'نعم، متابعة',
            cancelButtonText: 'إلغاء',
        }).then((res) => {
            if (res.isConfirmed) {
                router.delete(route('academic.evaluations.criteria.destroy', item.id), { preserveScroll: true });
            }
        });
    };

    return (
        <Modal show={isOpen} onClose={onClose} maxWidth="2xl">
            <div className="p-6 space-y-5 max-h-[85vh] overflow-y-auto" dir="rtl">
                <ModalHeader icon={ListChecks} title="إدارة معايير التقييم" onClose={onClose} />

                <div className="flex gap-2 bg-slate-100 dark:bg-slate-800/70 p-1 rounded-xl w-fit">
                    {[
                        { key: 'teacher', label: 'معايير المعلمين' },
                        { key: 'student', label: 'معايير الطلاب' },
                    ].map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => {
                                setTargetTab(t.key);
                                resetForm(t.key);
                            }}
                            className={`px-4 py-2 rounded-lg text-xs font-black transition-all ${
                                targetTab === t.key
                                    ? 'bg-white dark:bg-slate-700 text-primary-600 dark:text-white shadow-sm'
                                    : 'text-slate-500 dark:text-slate-400'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                <form onSubmit={handleSubmit} className="bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-800 rounded-2xl p-4 space-y-3">
                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div className="sm:col-span-3">
                            <InputLabel value={editingId ? 'تعديل اسم المعيار' : 'إضافة معيار جديد'} />
                            <input
                                type="text"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="مثال: الانضباط الوظيفي، الواجبات..."
                                className="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3.5 py-2 text-xs font-bold dark:text-white outline-none focus:border-primary-500"
                                required
                            />
                            <InputError message={form.errors.name} className="mt-1" />
                        </div>
                        <div>
                            <InputLabel value="الترتيب" />
                            <input
                                type="number"
                                min="0"
                                value={form.data.sort_order}
                                onChange={(e) => form.setData('sort_order', e.target.value)}
                                className="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold dark:text-white outline-none focus:border-primary-500"
                            />
                        </div>
                    </div>
                    <div className="flex items-center justify-end gap-2">
                        {editingId && (
                            <button
                                type="button"
                                onClick={() => resetForm(targetTab)}
                                className="px-4 py-2 rounded-xl bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold"
                            >
                                إلغاء التعديل
                            </button>
                        )}
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-black shadow-sm"
                        >
                            {editingId ? <Check size={14} /> : <Plus size={14} />}
                            {editingId ? 'حفظ التعديل' : 'إضافة المعيار'}
                        </button>
                    </div>
                </form>

                <div className="divide-y divide-slate-100 dark:divide-slate-800 border border-slate-200/70 dark:border-slate-800 rounded-2xl overflow-hidden">
                    {filteredCriteria.map((item) => (
                        <div key={item.id} className="flex items-center justify-between gap-3 px-4 py-3 bg-white dark:bg-slate-900/40 hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                            <div className="flex items-center gap-3 min-w-0">
                                <span className="w-7 h-7 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-black flex items-center justify-center shrink-0">
                                    {item.sort_order}
                                </span>
                                <div className="min-w-0">
                                    <p className={`text-sm font-bold truncate ${item.is_active ? 'text-slate-800 dark:text-white' : 'text-slate-400 line-through'}`}>
                                        {item.name}
                                    </p>
                                </div>
                            </div>
                            <div className="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    onClick={() => handleToggle(item)}
                                    title={item.is_active ? 'تعطيل' : 'تفعيل'}
                                    className={`p-1.5 rounded-lg transition-colors ${item.is_active ? 'text-emerald-600 bg-emerald-50 dark:bg-emerald-500/10' : 'text-slate-400 bg-slate-100 dark:bg-slate-800'}`}
                                >
                                    {item.is_active ? <ToggleRight size={18} /> : <ToggleLeft size={18} />}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => startEdit(item)}
                                    title="تعديل"
                                    className="p-1.5 rounded-lg text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-500/10"
                                >
                                    <Edit2 size={15} />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleDelete(item)}
                                    title="حذف"
                                    className="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/10"
                                >
                                    <Trash2 size={15} />
                                </button>
                            </div>
                        </div>
                    ))}
                    {filteredCriteria.length === 0 && (
                        <p className="text-center text-xs text-slate-400 py-8">لا توجد معايير مسجلة لهذا القسم</p>
                    )}
                </div>
            </div>
        </Modal>
    );
}

function SettingToggleRow({ checked, onChange, title, subtitle }) {
    return (
        <label className="flex items-center justify-between gap-4 p-3.5 rounded-2xl bg-slate-50/90 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-800 cursor-pointer hover:border-primary-300 dark:hover:border-primary-500/40 transition-colors">
            <div className="min-w-0">
                <p className="text-xs font-black text-slate-700 dark:text-slate-200">{title}</p>
                {subtitle && <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-0.5">{subtitle}</p>}
            </div>
            <input
                type="checkbox"
                checked={Boolean(checked)}
                onChange={(e) => onChange(e.target.checked)}
                className="w-4 h-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500 shrink-0"
            />
        </label>
    );
}

const buildSettingsState = (settings = {}) => ({
    period_type: settings?.period_type || 'weekly',
    week_start_day: settings?.week_start_day || 'saturday',
    entry_window_days: settings?.entry_window_days ?? 7,
    allow_late_entry: Boolean(settings?.allow_late_entry ?? true),
    allow_teacher_student_eval: Boolean(settings?.allow_teacher_student_eval ?? true),
    allow_supervisor_teacher_eval: Boolean(settings?.allow_supervisor_teacher_eval ?? true),
    require_note_on_weak: Boolean(settings?.require_note_on_weak ?? false),
    auto_sync_gradebook_homework_oral: Boolean(settings?.auto_sync_gradebook_homework_oral ?? true),
    lock_gradebook_criteria: Boolean(settings?.lock_gradebook_criteria ?? false),
    gradebook_thresholds: {
        4: settings?.gradebook_thresholds?.[4] ?? 5,
        3: settings?.gradebook_thresholds?.[3] ?? 4,
        2: settings?.gradebook_thresholds?.[2] ?? 3,
    },
    auto_suggest_teacher_scores: Boolean(settings?.auto_suggest_teacher_scores ?? true),
    teacher_pct_thresholds: {
        4: settings?.teacher_pct_thresholds?.[4] ?? 90,
        3: settings?.teacher_pct_thresholds?.[3] ?? 75,
        2: settings?.teacher_pct_thresholds?.[2] ?? 60,
    },
    notify_teacher_on_eval: Boolean(settings?.notify_teacher_on_eval ?? false),
    show_student_eval_to_parent: Boolean(settings?.show_student_eval_to_parent ?? true),
    rating_labels: {
        4: settings?.rating_labels?.[4] || 'ممتاز',
        3: settings?.rating_labels?.[3] || 'جيد جداً',
        2: settings?.rating_labels?.[2] || 'جيد',
        1: settings?.rating_labels?.[1] || 'ضعيف',
    },
});

const SETTINGS_TABS = [
    { key: 'general', label: 'عام والمسميات', icon: Calendar },
    { key: 'entry', label: 'صلاحيات الإدخال', icon: Sliders },
    { key: 'automation', label: 'الربط والعتبات', icon: Sparkles },
    { key: 'notifications', label: 'الإشعارات والظهور', icon: Bell },
];

export function EntrySettingsModal({ isOpen, onClose, settings }) {
    return (
        <GeneralSettingsModal
            isOpen={isOpen}
            onClose={onClose}
            settings={settings}
            initialTab="entry"
        />
    );
}

export function GeneralSettingsModal({ isOpen, onClose, settings, initialTab = 'general' }) {
    const [activeTab, setActiveTab] = useState(initialTab);
    const [resetting, setResetting] = useState(false);
    const form = useForm(buildSettingsState(settings));

    useEffect(() => {
        if (isOpen) {
            setActiveTab(initialTab);
            form.setData(buildSettingsState(settings));
            form.clearErrors();
        }
    }, [isOpen, initialTab, settings]);

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(route('academic.evaluations.settings.update'), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                Swal.fire({ icon: 'success', title: 'تم الحفظ', text: 'تم حفظ إعدادات التقييم بنجاح.', timer: 1600, showConfirmButton: false });
            },
        });
    };

    const handleResetDefaults = () => {
        Swal.fire({
            title: 'استعادة الإعدادات الافتراضية',
            text: 'سيتم إرجاع جميع إعدادات التقييم (الفترات، الصلاحيات، الربط، والعتبات) إلى القيم الافتراضية. هل تريد المتابعة؟',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'نعم، استعادة الافتراضي',
            cancelButtonText: 'إلغاء',
        }).then((res) => {
            if (!res.isConfirmed) return;
            setResetting(true);
            router.post(
                route('academic.evaluations.settings.reset'),
                {},
                {
                    preserveScroll: true,
                    onFinish: () => setResetting(false),
                    onSuccess: () => {
                        onClose();
                        Swal.fire({ icon: 'success', title: 'تمت الاستعادة', text: 'تمت استعادة الإعدادات الافتراضية بنجاح.', timer: 1600, showConfirmButton: false });
                    },
                }
            );
        });
    };

    return (
        <Modal show={isOpen} onClose={onClose} maxWidth="2xl">
            <div className="p-6 space-y-5 max-h-[88vh] overflow-y-auto" dir="rtl">
                <ModalHeader icon={Settings} title="إعدادات التقييم الشاملة" onClose={onClose} />

                <div className="flex flex-wrap gap-1.5 bg-slate-100 dark:bg-slate-800/70 p-1.5 rounded-2xl">
                    {SETTINGS_TABS.map((tab) => {
                        const TabIcon = tab.icon;
                        const active = activeTab === tab.key;
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveTab(tab.key)}
                                className={`flex-1 min-w-[125px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-black transition-all ${
                                    active
                                        ? 'bg-white dark:bg-slate-700 text-primary-600 dark:text-white shadow-sm'
                                        : 'text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'
                                }`}
                            >
                                <TabIcon size={14} />
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                <form onSubmit={handleSubmit} className="space-y-4">
                    {activeTab === 'general' && (
                        <div className="space-y-4">
                            <div>
                                <InputLabel value="نوع فترة التقييم الافتراضية" />
                                <div className="grid grid-cols-2 gap-2.5 mt-1.5">
                                    {[
                                        { value: 'weekly', label: 'أسبوعية' },
                                        { value: 'monthly', label: 'شهرية' },
                                    ].map((opt) => (
                                        <button
                                            key={opt.value}
                                            type="button"
                                            onClick={() => form.setData('period_type', opt.value)}
                                            className={`px-3.5 py-2.5 rounded-xl text-xs font-black border transition-all ${
                                                form.data.period_type === opt.value
                                                    ? 'bg-primary-50 border-primary-500 text-primary-700 dark:bg-primary-500/15 dark:text-primary-300'
                                                    : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'
                                            }`}
                                        >
                                            {opt.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {form.data.period_type === 'weekly' && (
                                <div>
                                    <InputLabel value="يوم بداية الأسبوع الدراسي" />
                                    <div className="grid grid-cols-2 gap-2.5 mt-1.5">
                                        {[
                                            { value: 'saturday', label: 'السبت (السبت - الجمعة)' },
                                            { value: 'sunday', label: 'الأحد (الأحد - السبت)' },
                                        ].map((opt) => (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                onClick={() => form.setData('week_start_day', opt.value)}
                                                className={`px-3.5 py-2 rounded-xl text-xs font-bold border transition-all ${
                                                    form.data.week_start_day === opt.value
                                                        ? 'bg-emerald-50 border-emerald-500 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                                        : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'
                                                }`}
                                            >
                                                {opt.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <div className="space-y-2.5">
                                <InputLabel value="مسميات مستويات التقييم" />
                                <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                    {[
                                        { key: '4', title: 'المستوى 4 (الأعلى)' },
                                        { key: '3', title: 'المستوى 3' },
                                        { key: '2', title: 'المستوى 2' },
                                        { key: '1', title: 'المستوى 1 (الأدنى)' },
                                    ].map((lvl) => (
                                        <div key={lvl.key}>
                                            <label className="text-[11px] font-bold text-slate-500 block mb-1">{lvl.title}</label>
                                            <input
                                                type="text"
                                                value={form.data.rating_labels[lvl.key]}
                                                onChange={(e) =>
                                                    form.setData('rating_labels', {
                                                        ...form.data.rating_labels,
                                                        [lvl.key]: e.target.value,
                                                    })
                                                }
                                                className="w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold dark:text-white outline-none focus:border-primary-500"
                                            />
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <SettingToggleRow
                                checked={form.data.require_note_on_weak}
                                onChange={(val) => form.setData('require_note_on_weak', val)}
                                title={`إلزام كتابة ملاحظة عند اختيار تقييم "${form.data.rating_labels[1] || 'ضعيف'}"`}
                                subtitle="يطالب المشرف بكتابة سبب أو توجيه عند منح أدنى تقييم لأي معلم قبل الحفظ"
                            />
                        </div>
                    )}

                    {activeTab === 'entry' && (
                        <div className="space-y-3.5">
                            <div>
                                <InputLabel value="مدة السماح لإدخال التقييم بعد نهاية الفترة (بالأيام)" />
                                <input
                                    type="number"
                                    min="1"
                                    max="60"
                                    value={form.data.entry_window_days}
                                    onChange={(e) => form.setData('entry_window_days', e.target.value)}
                                    className="mt-1 w-full bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3.5 py-2.5 text-sm font-bold dark:text-white outline-none focus:border-primary-500"
                                />
                                <p className="text-[11px] text-slate-400 mt-1">تُغلق الفترات الأقدم من هذه المدة للمعلمين والمشرفين عند تعطيل الإدخال المتأخر (مع بقاء صلاحية الإدارة).</p>
                            </div>

                            <SettingToggleRow
                                checked={form.data.allow_late_entry}
                                onChange={(val) => form.setData('allow_late_entry', val)}
                                title="السماح بالإدخال المتأخر للفترات السابقة"
                                subtitle="عند الإيقاف، يُمنع حفظ أو تعديل التقييم بعد انتهاء المهلة المحددة أعلاه"
                            />
                            <SettingToggleRow
                                checked={form.data.allow_teacher_student_eval}
                                onChange={(val) => form.setData('allow_teacher_student_eval', val)}
                                title="تمكين المعلم من تقييم طلابه"
                                subtitle="فتح أو إغلاق شاشة رصد تقييم الطلاب للمعلمين والموجهين"
                            />
                            <SettingToggleRow
                                checked={form.data.allow_supervisor_teacher_eval}
                                onChange={(val) => form.setData('allow_supervisor_teacher_eval', val)}
                                title="تمكين المشرف من تقييم المعلمين"
                                subtitle="فتح أو إغلاق شاشة رصد تقييم المعلمين للمشرفين التربويين"
                            />
                        </div>
                    )}

                    {activeTab === 'automation' && (
                        <div className="space-y-4">
                            <div className="p-4 rounded-2xl bg-emerald-50/50 dark:bg-emerald-500/5 border border-emerald-200/60 dark:border-emerald-500/20 space-y-3">
                                <div className="text-xs font-black text-emerald-700 dark:text-emerald-300">ربط سجل درجات الطالب (الواجبات والشفهي)</div>
                                <SettingToggleRow
                                    checked={form.data.auto_sync_gradebook_homework_oral}
                                    onChange={(val) => form.setData('auto_sync_gradebook_homework_oral', val)}
                                    title="جلب الواجبات والشفهي تلقائياً من سجل درجات الطالب"
                                    subtitle="يعبئ تقارير وشاشة رصد الطلاب تلقائياً من جدول الدرجات الشهرية"
                                />
                                <SettingToggleRow
                                    checked={form.data.lock_gradebook_criteria}
                                    onChange={(val) => form.setData('lock_gradebook_criteria', val)}
                                    title="قفل تعديل الواجبات والشفهي يدوياً عند توفرها في السجل"
                                    subtitle="يمنع المعلم من تغيير التقييم المستورد تلقائياً من سجل الدرجات (يُستثنى المدير)"
                                />

                                <div>
                                    <InputLabel value="عتبات تحويل درجة السجل إلى تقييم طالب" />
                                    <div className="grid grid-cols-3 gap-2.5 mt-1.5">
                                        {[
                                            { key: '4', label: `${form.data.rating_labels[4] || 'ممتاز'} (≥)` },
                                            { key: '3', label: `${form.data.rating_labels[3] || 'جيد جداً'} (≥)` },
                                            { key: '2', label: `${form.data.rating_labels[2] || 'جيد'} (≥)` },
                                        ].map((item) => (
                                            <div key={item.key}>
                                                <label className="text-[11px] font-bold text-slate-500 block mb-1">{item.label}</label>
                                                <input
                                                    type="number"
                                                    step="0.5"
                                                    min="0"
                                                    max="100"
                                                    value={form.data.gradebook_thresholds[item.key]}
                                                    onChange={(e) =>
                                                        form.setData('gradebook_thresholds', {
                                                            ...form.data.gradebook_thresholds,
                                                            [item.key]: e.target.value,
                                                        })
                                                    }
                                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold dark:text-white outline-none focus:border-emerald-500"
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    <p className="text-[11px] text-slate-500 mt-1">
                                        ما دون {form.data.gradebook_thresholds[2]} يُحسب تلقائياً كـ "{form.data.rating_labels[1] || 'ضعيف'}" (الافتراضي: 5 ممتاز، 4 جيد جداً، 3 جيد، 2 أو 1 ضعيف).
                                    </p>
                                </div>
                            </div>

                            <div className="p-4 rounded-2xl bg-primary-50/50 dark:bg-primary-500/5 border border-primary-200/60 dark:border-primary-500/20 space-y-3">
                                <div className="text-xs font-black text-primary-700 dark:text-primary-300">الاقتراح التلقائي لتقييم المعلمين</div>
                                <SettingToggleRow
                                    checked={form.data.auto_suggest_teacher_scores}
                                    onChange={(val) => form.setData('auto_suggest_teacher_scores', val)}
                                    title="اقتراح تقييم المعلمين تلقائياً من الحضور والزيارات ودفاتر المتابعة"
                                    subtitle="يعبئ التقييمات المبدئية للمعلم قبل اعتمادها من المشرف"
                                />
                                <div>
                                    <InputLabel value="نسب التحويل المئوية لتقييم المعلمين (%)" />
                                    <div className="grid grid-cols-3 gap-2.5 mt-1.5">
                                        {[
                                            { key: '4', label: `${form.data.rating_labels[4] || 'ممتاز'} (≥ %)` },
                                            { key: '3', label: `${form.data.rating_labels[3] || 'جيد جداً'} (≥ %)` },
                                            { key: '2', label: `${form.data.rating_labels[2] || 'جيد'} (≥ %)` },
                                        ].map((item) => (
                                            <div key={item.key}>
                                                <label className="text-[11px] font-bold text-slate-500 block mb-1">{item.label}</label>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    value={form.data.teacher_pct_thresholds[item.key]}
                                                    onChange={(e) =>
                                                        form.setData('teacher_pct_thresholds', {
                                                            ...form.data.teacher_pct_thresholds,
                                                            [item.key]: e.target.value,
                                                        })
                                                    }
                                                    className="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs font-bold dark:text-white outline-none focus:border-primary-500"
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    <p className="text-[11px] text-slate-500 mt-1">
                                        أقل من {form.data.teacher_pct_thresholds[2]}% يُقترح كـ "{form.data.rating_labels[1] || 'ضعيف'}".
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'notifications' && (
                        <div className="space-y-3.5">
                            <SettingToggleRow
                                checked={form.data.notify_teacher_on_eval}
                                onChange={(val) => form.setData('notify_teacher_on_eval', val)}
                                title="إرسال إشعار داخلي للمعلم عند اعتماد تقييمه"
                                subtitle="يصل إشعار فوري لحساب المعلم عند حفظ أو تحديث تقييمه من المشرف"
                            />
                            <SettingToggleRow
                                checked={form.data.show_student_eval_to_parent}
                                onChange={(val) => form.setData('show_student_eval_to_parent', val)}
                                title="إظهار تقييم الطالب لولي الأمر"
                                subtitle="السماح بعرض نتائج التقييم الأسبوعية والشهرية في بوابة وتطبيق ولي الأمر"
                            />
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={handleResetDefaults}
                            disabled={resetting || form.processing}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/10 dark:hover:bg-rose-500/20 text-rose-600 dark:text-rose-400 text-xs font-bold transition-colors disabled:opacity-50"
                        >
                            <RotateCcw size={13} />
                            استعادة الافتراضي
                        </button>

                        <div className="flex items-center gap-2">
                            <button type="button" onClick={onClose} className="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold">
                                إلغاء
                            </button>
                            <button type="submit" disabled={form.processing || resetting} className="px-5 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-black shadow-sm disabled:opacity-50">
                                {form.processing ? 'جاري الحفظ...' : 'حفظ الإعدادات'}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
