import React, { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, useForm } from '@inertiajs/react';
import {
    Megaphone, Send, Users, Building2, CheckCircle2, Eye,
    Bell, Clock, ChevronDown, ChevronUp, Loader2, Sparkles
} from 'lucide-react';

export default function Announcements({
    branches = [],
    circulars = [],
    stats = {},
}) {
    const [expandedId, setExpandedId] = useState(null);

    const { data, setData, post, processing, errors, reset } = useForm({
        title: '',
        message: '',
        audience: 'branch_managers',
        branch_id: 'all',
        send_push: true,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('executive.announcements.store'), {
            preserveScroll: true,
            onSuccess: () => reset('title', 'message'),
        });
    };

    const audienceOptions = [
        { value: 'branch_managers', label: 'مدراء الفروع والقيادات' },
        { value: 'all_employees', label: 'جميع الموظفين والمعلمين' },
        { value: 'teachers', label: 'جميع المعلمين فقط' },
        { value: 'all_users', label: 'جميع مستخدمي المنظومة (موظفون وطلاب وأولياء أمور)' },
    ];

    return (
        <AdminLayout activeMenu="التعميمات والقرارات">
            <Head title="التعميمات والقرارات الإدارية للفروع" />

            <div className="space-y-6 pb-10" dir="rtl">
                {/* Header */}
                <div className="rounded-3xl bg-gradient-to-l from-[#1e293b] via-[#143d22] to-[#0f172a] text-white p-6 md:p-8 shadow-lg">
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-amber-300 text-xs font-bold mb-2.5">
                                <Sparkles size={14} />
                                <span>صادر من مكتب رئيس مجلس الإدارة</span>
                            </div>
                            <h1 className="text-2xl md:text-3xl font-black">التعميمات والقرارات الإدارية للفروع</h1>
                            <p className="text-slate-200/85 text-sm font-medium mt-1">
                                أرسل تعميماً رسمياً أو قراراً إدارياً لجميع الفروع أو لفرع محدد وتابع نسبة القراءة والعلم لحظياً.
                            </p>
                        </div>

                        <div className="flex items-center gap-3">
                            <div className="px-4 py-2.5 rounded-2xl bg-white/10 border border-white/15 text-center">
                                <div className="text-xl font-black text-white">{stats.total_circulars ?? 0}</div>
                                <div className="text-[11px] font-bold text-slate-300">إجمالي التعميمات</div>
                            </div>
                            <div className="px-4 py-2.5 rounded-2xl bg-white/10 border border-white/15 text-center">
                                <div className="text-xl font-black text-emerald-300">{stats.avg_read_rate ?? 0}%</div>
                                <div className="text-[11px] font-bold text-slate-300">متوسط نسبة القراءة</div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Split Layout: Composer + Sent Circulars */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    {/* Compose Circular Form */}
                    <form
                        onSubmit={handleSubmit}
                        className="lg:col-span-5 bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-4"
                    >
                        <h2 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
                            <Megaphone size={18} className="text-amber-500" />
                            إصدار تعميم أو قرار إداري جديد
                        </h2>

                        <div>
                            <label className="block text-xs font-black text-slate-700 dark:text-slate-300 mb-1.5">
                                الفئة المستهدفة
                            </label>
                            <select
                                value={data.audience}
                                onChange={(e) => setData('audience', e.target.value)}
                                className="w-full rounded-2xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold focus:border-emerald-500 focus:ring-emerald-500"
                            >
                                {audienceOptions.map((opt) => (
                                    <option key={opt.value} value={opt.value}>{opt.label}</option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-xs font-black text-slate-700 dark:text-slate-300 mb-1.5">
                                نطاق الفروع
                            </label>
                            <select
                                value={data.branch_id}
                                onChange={(e) => setData('branch_id', e.target.value)}
                                className="w-full rounded-2xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold focus:border-emerald-500 focus:ring-emerald-500"
                            >
                                <option value="all">جميع فروع المدرسة</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)}>{b.name}</option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-xs font-black text-slate-700 dark:text-slate-300 mb-1.5">
                                عنوان التعميم / القرار
                            </label>
                            <input
                                type="text"
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                placeholder="مثال: تعميم بشأن مواعيد الاختبارات والدوام الرسمي..."
                                className="w-full rounded-2xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-sm font-bold focus:border-emerald-500 focus:ring-emerald-500"
                            />
                            {errors.title && <p className="text-xs font-bold text-rose-500 mt-1">{errors.title}</p>}
                        </div>

                        <div>
                            <label className="block text-xs font-black text-slate-700 dark:text-slate-300 mb-1.5">
                                نص التعميم والقرار الإداري
                            </label>
                            <textarea
                                rows={5}
                                value={data.message}
                                onChange={(e) => setData('message', e.target.value)}
                                placeholder="اكتب تفاصيل التعميم والتوجيهات المطلوب تنفيذها في الفروع..."
                                className="w-full rounded-2xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:border-emerald-500 focus:ring-emerald-500"
                            />
                            {errors.message && <p className="text-xs font-bold text-rose-500 mt-1">{errors.message}</p>}
                        </div>

                        <label className="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-slate-700 dark:text-slate-300 pt-1">
                            <input
                                type="checkbox"
                                checked={data.send_push}
                                onChange={(e) => setData('send_push', e.target.checked)}
                                className="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                            />
                            <Bell size={14} className="text-amber-500" />
                            إرسال إشعار فوري لتطبيقات الجوال (Push Notification)
                        </label>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full inline-flex items-center justify-center gap-2 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-black shadow-lg shadow-emerald-600/20 disabled:opacity-50 transition-all"
                        >
                            {processing ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}
                            {processing ? 'جاري الإرسال...' : 'إصدار وإرسال التعميم الآن'}
                        </button>
                    </form>

                    {/* Sent Circulars & Read Tracking */}
                    <div className="lg:col-span-7 space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-base font-black text-slate-800 dark:text-white flex items-center gap-2">
                                <Eye size={18} className="text-emerald-600" />
                                سجل التعميمات الصادرة ومؤشر القراءة والعلم
                            </h2>
                            <span className="text-xs font-bold text-slate-400">
                                إجمالي القراءات: {stats.total_reads ?? 0} / {stats.total_recipients ?? 0}
                            </span>
                        </div>

                        {circulars.length === 0 ? (
                            <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-12 text-center">
                                <Megaphone size={36} className="mx-auto text-slate-300 mb-3" />
                                <p className="text-sm font-black text-slate-600 dark:text-slate-300">لم تُصدر أي تعميمات إدارية بعد</p>
                                <p className="text-xs font-semibold text-slate-400 mt-1">استخدم النموذج على اليمين لإصدار أول تعميم للفروع.</p>
                            </div>
                        ) : (
                            circulars.map((c) => {
                                const isExpanded = expandedId === c.id;
                                return (
                                    <div
                                        key={c.id}
                                        className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-sm space-y-3"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div>
                                                <h3 className="text-sm font-black text-slate-900 dark:text-white">{c.title}</h3>
                                                <div className="flex flex-wrap items-center gap-2 mt-1.5 text-[11px] font-bold">
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300">
                                                        <Building2 size={11} /> {c.branch_name}
                                                    </span>
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300">
                                                        <Users size={11} /> {c.target_role}
                                                    </span>
                                                    <span className="inline-flex items-center gap-1 text-slate-400">
                                                        <Clock size={11} /> {c.human_time}
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="text-left shrink-0">
                                                <div className="text-lg font-black text-emerald-600">{c.read_rate}%</div>
                                                <div className="text-[10px] font-bold text-slate-400">نسبة القراءة</div>
                                            </div>
                                        </div>

                                        <p className="text-xs font-semibold text-slate-600 dark:text-slate-300 leading-relaxed whitespace-pre-line">
                                            {c.message}
                                        </p>

                                        {/* Read Progress Bar */}
                                        <div className="space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800">
                                            <div className="flex items-center justify-between text-[11px] font-bold">
                                                <span className="text-emerald-700 dark:text-emerald-400 flex items-center gap-1">
                                                    <CheckCircle2 size={12} /> قرأه: {c.read_count} من أصل {c.total_recipients}
                                                </span>
                                                <span className="text-slate-400">لم يقرأ بعد: {c.unread_count}</span>
                                            </div>
                                            <div className="w-full h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                <div
                                                    className="h-full rounded-full bg-gradient-to-l from-emerald-500 to-teal-500 transition-all"
                                                    style={{ width: `${Math.min(100, c.read_rate)}%` }}
                                                />
                                            </div>
                                        </div>

                                        {c.readers && c.readers.length > 0 && (
                                            <div>
                                                <button
                                                    type="button"
                                                    onClick={() => setExpandedId(isExpanded ? null : c.id)}
                                                    className="inline-flex items-center gap-1 text-[11px] font-black text-slate-500 hover:text-emerald-600 transition-colors"
                                                >
                                                    {isExpanded ? <ChevronUp size={13} /> : <ChevronDown size={13} />}
                                                    {isExpanded ? 'إخفاء قائمة القراء' : `عرض من قرأ التعميم (${c.readers.length})`}
                                                </button>
                                                {isExpanded && (
                                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                                        {c.readers.map((r, idx) => (
                                                            <span key={idx} className="px-2.5 py-1 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                                                {r.name} <span className="text-slate-400 font-normal">({r.read_at})</span>
                                                            </span>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
