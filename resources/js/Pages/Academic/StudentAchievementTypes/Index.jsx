import React, { useState, useMemo } from 'react';
import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    Plus, Edit2, Trash2, X, Award, Star, Trophy, Target, Search,
    Layers, Activity, Gift
} from 'lucide-react';

export default function StudentAchievementTypes({ achievementTypes = [] }) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [editingType, setEditingType] = useState(null);
    const [searchQuery, setSearchQuery] = useState('');
    const [activeTab, setActiveTab] = useState('الكل');

    const { data, setData, post, put, delete: destroy, reset, processing, errors, clearErrors } = useForm({
        name: '',
        category: 'أكاديمي',
        description: '',
        default_points: 0,
        suggested_reward: '',
        is_active: true,
    });

    const categories = ['الكل', 'أكاديمي', 'قيمي', 'رياضي', 'مهاري', 'أخرى'];

    const openModal = (type = null) => {
        clearErrors();
        if (type) {
            setEditingType(type);
            setData({
                name: type.name,
                category: type.category,
                description: type.description || '',
                default_points: type.default_points,
                suggested_reward: type.suggested_reward || '',
                is_active: type.is_active,
            });
        } else {
            setEditingType(null);
            reset();
            setData('is_active', true);
            setData('category', 'أكاديمي');
        }
        setIsModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editingType) {
            put(route('academic.achievement-types.update', editingType.id), {
                onSuccess: () => setIsModalOpen(false),
            });
        } else {
            post(route('academic.achievement-types.store'), {
                onSuccess: () => setIsModalOpen(false),
            });
        }
    };

    const confirmDelete = (type) => {
        setEditingType(type);
        setIsDeleteModalOpen(true);
    };

    const deleteType = () => {
        destroy(route('academic.achievement-types.destroy', editingType.id), {
            onSuccess: () => setIsDeleteModalOpen(false),
        });
    };

    const getCategoryStyles = (category) => {
        switch (category) {
            case 'أكاديمي':
                return {
                    icon: <Target size={14} />,
                    badge: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/10 dark:text-sky-300 dark:border-sky-500/25',
                    stripe: 'bg-sky-600',
                    points: 'text-sky-700 dark:text-sky-400',
                };
            case 'رياضي':
                return {
                    icon: <Trophy size={14} />,
                    badge: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/25',
                    stripe: 'bg-amber-500',
                    points: 'text-amber-700 dark:text-amber-400',
                };
            case 'مهاري':
                return {
                    icon: <Star size={14} />,
                    badge: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:border-emerald-500/25',
                    stripe: 'bg-emerald-600',
                    points: 'text-emerald-700 dark:text-emerald-400',
                };
            case 'قيمي':
                return {
                    icon: <Award size={14} />,
                    badge: 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:border-violet-500/25',
                    stripe: 'bg-violet-600',
                    points: 'text-violet-700 dark:text-violet-400',
                };
            default:
                return {
                    icon: <Layers size={14} />,
                    badge: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                    stripe: 'bg-slate-500',
                    points: 'text-slate-700 dark:text-slate-300',
                };
        }
    };

    const filteredTypes = useMemo(() => {
        return achievementTypes.filter((type) => {
            const q = searchQuery.toLowerCase();
            const matchesSearch =
                type.name.toLowerCase().includes(q) ||
                (type.description || '').toLowerCase().includes(q) ||
                (type.suggested_reward || '').toLowerCase().includes(q);
            const matchesCategory = activeTab === 'الكل' || type.category === activeTab;
            return matchesSearch && matchesCategory;
        });
    }, [achievementTypes, searchQuery, activeTab]);

    const totalPoints = achievementTypes.reduce((acc, curr) => acc + Number(curr.default_points || 0), 0);
    const activeCount = achievementTypes.filter((t) => t.is_active).length;
    const topCategory =
        achievementTypes.length > 0
            ? Object.entries(
                  achievementTypes.reduce((acc, curr) => {
                      acc[curr.category] = (acc[curr.category] || 0) + 1;
                      return acc;
                  }, {})
              ).sort((a, b) => b[1] - a[1])[0][0]
            : 'لا يوجد';

    return (
        <AdminLayout activeMenu="أنواع إنجازات الطلاب">
            <Head title="أنواع إنجازات الطلاب" />

            <div className="space-y-6 animate-fade-in">
                {/* Unified Page Header (matches academic/students) */}
                <div className="erp-page-header">
                    <div className="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div className="erp-page-header-icon">
                                <Award size={24} strokeWidth={1.8} />
                            </div>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                                        أنواع إنجازات الطلاب
                                    </h1>
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/25 tabular-nums">
                                        {achievementTypes.length} نوع
                                    </span>
                                </div>
                                <p className="text-xs sm:text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                    إدارة كتالوج الإنجازات المتاحة للطلاب وتحديد النقاط والمكافآت المقترحة
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                onClick={() => openModal()}
                                className="erp-btn erp-btn-primary"
                            >
                                <Plus size={16} />
                                <span>إضافة إنجاز جديد</span>
                            </button>
                        </div>
                    </div>
                </div>

                {/* Stats Row */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div className="stat-card primary flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الأنواع (مفعل)</p>
                            <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">
                                {achievementTypes.length}
                                <span className="text-xs font-semibold text-slate-400 mr-1.5">({activeCount} مفعل)</span>
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 border border-primary-100 dark:border-primary-500/20 flex items-center justify-center shrink-0">
                            <Layers size={19} />
                        </div>
                    </div>

                    <div className="stat-card warning flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي النقاط المتاحة</p>
                            <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">{totalPoints}</p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-100 dark:border-amber-500/20 flex items-center justify-center shrink-0">
                            <Star size={19} />
                        </div>
                    </div>

                    <div className="stat-card success flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الفئة الأكثر استخداماً</p>
                            <p className="text-2xl font-black text-slate-900 dark:text-white mt-1">{topCategory}</p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-500/20 flex items-center justify-center shrink-0">
                            <Activity size={19} />
                        </div>
                    </div>
                </div>

                {/* Filter Tabs & Search Bar */}
                <div className="bg-white dark:bg-[#121820] p-2.5 rounded-lg border border-slate-200 dark:border-slate-800 shadow-sm flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3">
                    <div className="flex items-center gap-1 overflow-x-auto pb-1 lg:pb-0 no-scrollbar">
                        {categories.map((cat) => (
                            <button
                                key={cat}
                                type="button"
                                onClick={() => setActiveTab(cat)}
                                className={`px-3.5 py-2 rounded-md text-xs font-bold whitespace-nowrap transition-colors duration-150 ${
                                    activeTab === cat
                                        ? 'bg-primary-600 text-white'
                                        : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                }`}
                            >
                                {cat}
                            </button>
                        ))}
                    </div>

                    <div className="relative w-full lg:w-80 shrink-0">
                        <Search
                            className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"
                            size={16}
                        />
                        <input
                            type="text"
                            placeholder="ابحث باسم الإنجاز أو الوصف أو المكافأة..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="erp-input pr-9 !min-h-[38px] !py-1.5 text-sm"
                        />
                    </div>
                </div>

                {/* Cards Grid — Clean Human-Crafted Enterprise Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                    {filteredTypes.map((type) => {
                        const style = getCategoryStyles(type.category);
                        return (
                            <article
                                key={type.id}
                                className={`group relative flex flex-col bg-white dark:bg-[#121820] rounded-lg border transition-colors duration-150 overflow-hidden ${
                                    type.is_active
                                        ? 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                                        : 'border-slate-200/80 dark:border-slate-800/80 bg-slate-50/70 dark:bg-slate-900/40 opacity-75'
                                }`}
                            >
                                {/* Subtle top accent strip */}
                                <div className={`h-[3px] w-full ${type.is_active ? style.stripe : 'bg-slate-300 dark:bg-slate-700'}`} />

                                <div className="p-4 flex flex-col flex-1">
                                    {/* Top row: category badge + actions */}
                                    <div className="flex items-center justify-between gap-2 mb-3">
                                        <span
                                            className={`inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold border ${style.badge}`}
                                        >
                                            {style.icon}
                                            <span>{type.category}</span>
                                        </span>

                                        <div className="flex items-center gap-1">
                                            <button
                                                type="button"
                                                onClick={() => openModal(type)}
                                                title="تعديل"
                                                className="w-7 h-7 inline-flex items-center justify-center rounded border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-primary-600 hover:border-primary-300 hover:bg-primary-50 dark:hover:bg-primary-500/10 transition-colors"
                                            >
                                                <Edit2 size={13} />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => confirmDelete(type)}
                                                title="حذف"
                                                className="w-7 h-7 inline-flex items-center justify-center rounded border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-rose-600 hover:border-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition-colors"
                                            >
                                                <Trash2 size={13} />
                                            </button>
                                        </div>
                                    </div>

                                    {/* Title & description */}
                                    <h3 className="text-[15px] font-bold text-slate-900 dark:text-white leading-snug mb-1.5">
                                        {type.name}
                                    </h3>
                                    <p className="text-xs text-slate-500 dark:text-slate-400 leading-relaxed line-clamp-2 flex-1 min-h-[2.5rem]">
                                        {type.description || 'لا يوجد وصف تفصيلي لهذا الإنجاز.'}
                                    </p>

                                    {/* Suggested Reward */}
                                    {type.suggested_reward && (
                                        <div className="mt-3 flex items-center gap-1.5 px-2.5 py-1.5 rounded bg-amber-50/80 dark:bg-amber-900/15 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/40 text-[11px] font-semibold">
                                            <Gift size={13} className="shrink-0 text-amber-600 dark:text-amber-400" />
                                            <span className="truncate">{type.suggested_reward}</span>
                                        </div>
                                    )}

                                    {/* Footer: points & status */}
                                    <div className="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                                        <div className="flex items-baseline gap-1">
                                            <span className={`text-lg font-black tabular-nums ${style.points}`}>
                                                {type.default_points}
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-400">نقطة</span>
                                        </div>

                                        <span
                                            className={`inline-flex items-center gap-1.5 text-[11px] font-bold px-2 py-0.5 rounded border ${
                                                type.is_active
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:border-emerald-500/25'
                                                    : 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'
                                            }`}
                                        >
                                            <span className={`w-1.5 h-1.5 rounded-full ${type.is_active ? 'bg-emerald-500' : 'bg-slate-400'}`} />
                                            {type.is_active ? 'مفعل' : 'معطل'}
                                        </span>
                                    </div>
                                </div>
                            </article>
                        );
                    })}
                </div>

                {/* Empty State */}
                {filteredTypes.length === 0 && (
                    <div className="text-center py-14 px-4 bg-white dark:bg-[#121820] rounded-lg border border-slate-200 dark:border-slate-800">
                        <div className="w-12 h-12 bg-slate-100 dark:bg-slate-800 rounded-md border border-slate-200 dark:border-slate-700 flex items-center justify-center mx-auto mb-3">
                            <Search className="text-slate-400" size={22} />
                        </div>
                        <h3 className="text-base font-bold text-slate-800 dark:text-white mb-1">
                            لا توجد إنجازات تطابق بحثك
                        </h3>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            جرب البحث بكلمة مختلفة أو اختر فئة أخرى.
                        </p>
                    </div>
                )}

                {/* Add / Edit Modal */}
                {isModalOpen && (
                    <div className="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[2px] overflow-y-auto">
                        <div className="bg-white dark:bg-[#121820] rounded-[10px] w-full max-w-xl shadow-xl overflow-hidden border border-slate-200 dark:border-slate-800 my-auto">
                            <div className="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center bg-slate-50 dark:bg-slate-900/50">
                                <div className="flex items-center gap-3">
                                    <div className="w-9 h-9 rounded-md bg-primary-50 dark:bg-primary-500/15 text-primary-600 dark:text-primary-400 border border-primary-100 dark:border-primary-500/25 flex items-center justify-center">
                                        <Award size={18} />
                                    </div>
                                    <div>
                                        <h3 className="text-base font-black text-slate-900 dark:text-white">
                                            {editingType ? 'تعديل بيانات الإنجاز' : 'إضافة إنجاز جديد للكتالوج'}
                                        </h3>
                                        <p className="text-xs text-slate-500 dark:text-slate-400">
                                            تحديد تصنيف الإنجاز وقيمته النقطية والمكافأة المقترحة
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setIsModalOpen(false)}
                                    className="w-8 h-8 flex items-center justify-center text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800 hover:text-slate-700 dark:hover:text-slate-200 rounded-md transition-colors"
                                >
                                    <X size={18} />
                                </button>
                            </div>

                            <form id="typeForm" onSubmit={submit} className="p-6 space-y-4">
                                <div>
                                    <label className="erp-label">
                                        اسم الإنجاز <span className="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        required
                                        placeholder="مثال: الفوز في مسابقة الرياضيات الكبرى"
                                        className="erp-input"
                                    />
                                    {errors.name && <p className="text-xs text-rose-500 font-semibold mt-1">{errors.name}</p>}
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label className="erp-label">
                                            التصنيف (الفئة) <span className="text-rose-500">*</span>
                                        </label>
                                        <select
                                            value={data.category}
                                            onChange={(e) => setData('category', e.target.value)}
                                            required
                                            className="erp-select"
                                        >
                                            <option value="أكاديمي">أكاديمي</option>
                                            <option value="رياضي">رياضي</option>
                                            <option value="مهاري">مهاري</option>
                                            <option value="قيمي">قيمي</option>
                                            <option value="أخرى">أخرى</option>
                                        </select>
                                        {errors.category && <p className="text-xs text-rose-500 font-semibold mt-1">{errors.category}</p>}
                                    </div>

                                    <div>
                                        <label className="erp-label">
                                            النقاط المستحقة <span className="text-rose-500">*</span>
                                        </label>
                                        <input
                                            type="number"
                                            min="0"
                                            value={data.default_points}
                                            onChange={(e) => setData('default_points', e.target.value)}
                                            required
                                            className="erp-input font-bold tabular-nums"
                                        />
                                        {errors.default_points && (
                                            <p className="text-xs text-rose-500 font-semibold mt-1">{errors.default_points}</p>
                                        )}
                                    </div>
                                </div>

                                <div>
                                    <label className="erp-label">المكافأة المقترحة (اختياري)</label>
                                    <input
                                        type="text"
                                        value={data.suggested_reward}
                                        onChange={(e) => setData('suggested_reward', e.target.value)}
                                        maxLength={255}
                                        placeholder="مثال: شهادة تقدير، وسام التميز، جائزة عينية..."
                                        className="erp-input"
                                    />
                                    {errors.suggested_reward && (
                                        <p className="text-xs text-rose-500 font-semibold mt-1">{errors.suggested_reward}</p>
                                    )}
                                </div>

                                <div>
                                    <label className="erp-label">الوصف التعريفي (اختياري)</label>
                                    <textarea
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                        rows="3"
                                        className="erp-input"
                                        placeholder="اكتب وصفاً موجزاً لمعايير هذا الإنجاز..."
                                    />
                                </div>

                                <label
                                    htmlFor="is_active"
                                    className="flex items-start gap-3 p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-md border border-slate-200 dark:border-slate-700 cursor-pointer"
                                >
                                    <input
                                        type="checkbox"
                                        id="is_active"
                                        checked={data.is_active}
                                        onChange={(e) => setData('is_active', e.target.checked)}
                                        className="mt-0.5 w-4 h-4 text-primary-600 bg-white border-slate-300 rounded focus:ring-primary-500"
                                    />
                                    <div>
                                        <span className="block text-sm font-bold text-slate-800 dark:text-white">
                                            حالة الإنجاز (مفعل)
                                        </span>
                                        <span className="block text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                            إذا تم تعطيله، لن يتمكن المعلمون من اختياره للطلاب الجدد.
                                        </span>
                                    </div>
                                </label>
                            </form>

                            <div className="px-6 py-4 border-t border-slate-200 dark:border-slate-800 flex justify-end gap-2 bg-slate-50 dark:bg-slate-900/50">
                                <button
                                    type="button"
                                    onClick={() => setIsModalOpen(false)}
                                    className="erp-btn erp-btn-secondary"
                                >
                                    إلغاء
                                </button>
                                <button
                                    type="submit"
                                    form="typeForm"
                                    disabled={processing}
                                    className="erp-btn erp-btn-primary"
                                >
                                    {editingType ? 'حفظ التعديلات' : 'اعتماد الإنجاز'}
                                </button>
                            </div>
                        </div>
                    </div>
                )}

                {/* Delete Confirmation Modal */}
                {isDeleteModalOpen && (
                    <div className="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[2px]">
                        <div className="bg-white dark:bg-[#121820] rounded-[10px] w-full max-w-sm p-6 text-center shadow-xl border border-slate-200 dark:border-slate-800">
                            <div className="w-12 h-12 bg-rose-50 dark:bg-rose-500/10 text-rose-600 border border-rose-200 dark:border-rose-500/25 rounded-md flex items-center justify-center mx-auto mb-4">
                                <Trash2 size={22} />
                            </div>
                            <h3 className="text-lg font-black text-slate-900 dark:text-white mb-1.5">تأكيد الحذف</h3>
                            <p className="text-sm text-slate-500 dark:text-slate-400 mb-5">
                                هل أنت متأكد من حذف هذا الإنجاز من الكتالوج؟
                                <span className="block text-xs text-rose-600 dark:text-rose-400 mt-2 font-semibold">
                                    يفضّل تعطيل الإنجاز بدلاً من حذفه إن كان قد استُخدم سابقاً.
                                </span>
                            </p>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => setIsDeleteModalOpen(false)}
                                    className="erp-btn erp-btn-secondary flex-1"
                                >
                                    تراجع
                                </button>
                                <button
                                    type="button"
                                    onClick={deleteType}
                                    className="erp-btn erp-btn-danger flex-1"
                                >
                                    نعم، احذف
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
