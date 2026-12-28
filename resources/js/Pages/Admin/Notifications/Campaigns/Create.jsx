import React, { useEffect, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import NotificationHubHeader from '@/Components/Notifications/NotificationHubHeader';
import Select from 'react-select';
import axios from 'axios';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Battery,
    Bell,
    Building2,
    Calendar,
    Check,
    CheckCircle,
    Clock,
    FileText,
    Info,
    Layers,
    Lock,
    Mail,
    MessageSquare,
    Send,
    Shield,
    ShieldCheck,
    Signal,
    Smartphone,
    Sparkles,
    UserCheck,
    Users,
    Wifi,
    Zap,
} from 'lucide-react';

const STEPS = [
    { id: 1, title: 'المحتوى والقالب', desc: 'العنوان، النص والأهمية', icon: FileText },
    { id: 2, title: 'الجمهور المستهدف', desc: 'تحديد نطاق المستلمين', icon: Users },
    { id: 3, title: 'القنوات والجدولة', desc: 'وسائل التوصيل والتوقيت', icon: Smartphone },
    { id: 4, title: 'المراجعة والتقديم', desc: 'التدقيق والاعتماد', icon: ShieldCheck },
];

const TARGET_TYPE_META = {
    all: { label: 'جميع مستخدمي الفرع', desc: 'بث شامل لكافة الحسابات النشطة بالفرع', icon: Users, color: 'primary' },
    role: { label: 'حسب الدور الوظيفي', desc: 'استهداف دور محدد مثل المعلمين أو الموجهين', icon: Shield, color: 'amber' },
    users: { label: 'مستخدمون محددون', desc: 'اختيار أفراد بعينهم من القائمة', icon: UserCheck, color: 'emerald' },
    divisions: { label: 'حسب الشعب / الفصول', desc: 'تحديد شعب دراسية معينة وأولياء أمورها', icon: Layers, color: 'sky' },
    own_class_parents: { label: 'أولياء أمور طلاب فصولي', desc: 'أولياء أمور الطلاب المسجلين بشعبك فقط', icon: Users, color: 'indigo' },
    multi_branch: { label: 'عدة فروع', desc: 'بث تنفيذي يشمل فروعاً متعددة', icon: Building2, color: 'purple' },
};

const getTargetTypeMeta = (tt, audienceScope) => {
    const base = TARGET_TYPE_META[tt] || { label: tt, desc: '', icon: Users };
    if (audienceScope === 'own_subordinates') {
        if (tt === 'all') {
            return { ...base, label: 'جميع التابعين تحت إدارتي', desc: 'كافة المعلمين والموظفين المرتبطين بك كمدير مباشر فقط' };
        }
        if (tt === 'role') {
            return { ...base, label: 'حسب الدور (ضمن التابعين لك)', desc: 'استهداف دور محدد من الموظفين تحت إدارتك فقط' };
        }
        if (tt === 'users') {
            return { ...base, label: 'أفراد محددون (من التابعين لك)', desc: 'اختيار معلمين أو موظفين محددين تحت إدارتك فقط' };
        }
    }
    return base;
};

const CHANNEL_META = [
    { key: 'in_app', label: 'إشعار داخل المنصة والتطبيق', desc: 'يظهر فوراً في جرس التنبيهات وصندوق الوارد', icon: Bell, accent: 'primary' },
    { key: 'firebase', label: 'إشعار فوري للجوال (Firebase)', desc: 'تنبيه Push مباشر لهواتف المستلمين', icon: Smartphone, accent: 'indigo' },
    { key: 'email', label: 'البريد الإلكتروني (Email)', desc: 'رسالة رسمية إلى البريد المسجل', icon: Mail, accent: 'emerald' },
    { key: 'whatsapp', label: 'رسائل واتساب', desc: 'إرسال تنبيه مباشر عبر قناة واتساب', icon: MessageSquare, accent: 'green' },
    { key: 'sms', label: 'رسالة نصية SMS', desc: 'تصل للمستلم حتى بدون إنترنت عبر بوابة المدرسة', icon: Smartphone, accent: 'sky' },
];

const TYPE_META = [
    {
        key: 'general',
        label: 'إشعار عادي',
        desc: 'للتنبيهات والأخبار اليومية الاعتيادية',
        icon: Info,
        activeCls: 'border-sky-500 bg-sky-50/70 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 ring-2 ring-sky-500/20',
        iconCls: 'bg-sky-500 text-white',
        phoneBg: 'from-sky-500/20 to-blue-500/10 border-sky-400/30 text-sky-300',
    },
    {
        key: 'important',
        label: 'إشعار هام',
        desc: 'يظهر بأولوية عالية وتنبيه مميز',
        icon: Sparkles,
        activeCls: 'border-amber-500 bg-amber-50/70 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300 ring-2 ring-amber-500/20',
        iconCls: 'bg-amber-500 text-white',
        phoneBg: 'from-amber-500/20 to-orange-500/10 border-amber-400/30 text-amber-300',
    },
    {
        key: 'warning',
        label: 'تنبيه تحذيري',
        desc: 'للحالات العاجلة والتنبيهات الحرجة',
        icon: AlertTriangle,
        activeCls: 'border-rose-500 bg-rose-50/70 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 ring-2 ring-rose-500/20',
        iconCls: 'bg-rose-500 text-white',
        phoneBg: 'from-rose-500/25 to-red-500/10 border-rose-400/30 text-rose-300',
    },
];

export default function CampaignCreate({
    campaign = null,
    selectedUsers = [],
    roles = [],
    divisions = [],
    branches = [],
    templates = [],
    capabilities = {},
}) {
    const isEdit = Boolean(campaign?.id);
    const allowedTargetTypes = capabilities.allowedTargetTypes || ['users'];
    const allowedChannels = capabilities.allowedChannels || ['in_app'];
    const allowedTypes = capabilities.allowedTypes || ['general'];

    const defaultTargetType = campaign?.target_type || allowedTargetTypes[0] || 'users';

    const [step, setStep] = useState(1);
    const [usersOptions, setUsersOptions] = useState(selectedUsers);
    const [loadingUsers, setLoadingUsers] = useState(false);
    const [preview, setPreview] = useState(null);
    const [previewLoading, setPreviewLoading] = useState(false);

    const { data, setData, post, put, processing, errors, transform } = useForm({
        template_id: campaign?.template_id || '',
        title: campaign?.title || '',
        message: campaign?.message || '',
        type: campaign?.type || allowedTypes[0] || 'general',
        target_type: defaultTargetType,
        target_role: campaign?.target_role || '',
        target_payload: campaign?.target_payload || {
            user_ids: [],
            division_ids: [],
            branch_ids: [],
            audience_group: 'parents',
        },
        channels: campaign?.channels || {
            in_app: allowedChannels.includes('in_app'),
            firebase: allowedChannels.includes('firebase'),
            email: false,
            whatsapp: false,
            sms: false,
        },
        is_emergency: Boolean(campaign?.is_emergency),
        emergency_reason: campaign?.emergency_reason || '',
        scheduled_at: campaign?.scheduled_at ? campaign.scheduled_at.slice(0, 16) : '',
        submit_now: true,
    });

    const loadSelectableUsers = async (search = '') => {
        setLoadingUsers(true);
        try {
            const res = await axios.get(route('admin.notifications.campaigns.selectable-users'), {
                params: { search },
            });
            const opts = (res.data || []).map((u) => ({
                value: u.id,
                label: u.role?.name ? `${u.name} (${u.role.name})` : u.name,
            }));
            setUsersOptions(opts);
        } finally {
            setLoadingUsers(false);
        }
    };

    useEffect(() => {
        if (data.target_type === 'users' && usersOptions.length === 0) {
            loadSelectableUsers('');
        }
    }, [data.target_type]);

    const runPreview = async () => {
        setPreviewLoading(true);
        try {
            const res = await axios.post(route('admin.notifications.campaigns.preview'), {
                template_id: data.template_id || null,
                title: data.title,
                message: data.message,
                type: data.type,
                target_type: data.target_type,
                target_role: data.target_role || null,
                target_payload: data.target_payload,
                channels: data.channels,
                is_emergency: data.is_emergency,
                emergency_reason: data.emergency_reason,
                scheduled_at: data.scheduled_at || null,
            });
            setPreview(res.data);
        } catch (err) {
            setPreview(null);
        } finally {
            setPreviewLoading(false);
        }
    };

    useEffect(() => {
        const timer = setTimeout(() => {
            runPreview();
        }, 350);
        return () => clearTimeout(timer);
    }, [
        data.template_id,
        data.title,
        data.message,
        data.type,
        data.target_type,
        data.target_role,
        JSON.stringify(data.target_payload),
        JSON.stringify(data.channels),
        data.is_emergency,
        data.emergency_reason,
        data.scheduled_at,
    ]);

    const selectedTemplate = templates.find((t) => String(t.id) === String(data.template_id));
    const isContentLocked = Boolean(selectedTemplate?.lock_content);
    const activeTypeMeta = TYPE_META.find((t) => t.key === data.type) || TYPE_META[0];

    const handleTemplateSelect = (templateId) => {
        if (!templateId) {
            setData('template_id', '');
            return;
        }
        const tpl = templates.find((t) => String(t.id) === String(templateId));
        if (!tpl) return;
        setData((prev) => ({
            ...prev,
            template_id: tpl.id,
            title: tpl.title,
            message: tpl.message,
            type: allowedTypes.includes(tpl.type) ? tpl.type : prev.type,
            channels: tpl.default_channels || prev.channels,
        }));
    };

    const submitForm = (submitNow) => {
        transform((current) => ({
            ...current,
            template_id: current.template_id || null,
            target_role: current.target_type === 'role' || current.target_type === 'multi_branch' ? (current.target_role || null) : null,
            scheduled_at: current.scheduled_at || null,
            submit_now: submitNow,
        }));

        if (isEdit) {
            put(route('admin.notifications.campaigns.update', campaign.id));
        } else {
            post(route('admin.notifications.campaigns.store'));
        }
    };

    const updatePayloadField = (key, value) => {
        setData('target_payload', {
            ...data.target_payload,
            [key]: value,
        });
    };

    return (
        <AdminLayout activeMenu="إنشاء إشعار وطلباتي">
            <Head title={isEdit ? 'تعديل طلب إشعار' : 'إنشاء إشعار جديد'} />

            <div className="space-y-6">
                <NotificationHubHeader
                    title={isEdit ? 'تعديل طلب الإشعار' : 'معالج إنشاء الإشعارات'}
                    subtitle="صمّم إشعارك عبر 4 خطوات واضحة، راقب المستلمين ومسار الاعتماد لحظياً قبل الإرسال."
                    icon={Send}
                    activeKey="create"
                    badgeText={capabilities.dailyQuota ? `الحصة اليومية: ${capabilities.usedToday || 0} / ${capabilities.dailyQuota}` : null}
                    actions={
                        <Link
                            href={route('admin.notifications.campaigns.index')}
                            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-extrabold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                        >
                            <ArrowRight className="w-4 h-4" />
                            <span>العودة لطلباتي</span>
                        </Link>
                    }
                />

                {/* Connected Visual Stepper */}
                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 shadow-sm">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        {STEPS.map((s) => {
                            const Icon = s.icon;
                            const active = step === s.id;
                            const completed = step > s.id;
                            return (
                                <button
                                    key={s.id}
                                    type="button"
                                    onClick={() => setStep(s.id)}
                                    className={`relative flex items-center gap-3 p-3.5 rounded-2xl border text-right transition-all duration-200 ${
                                        active
                                            ? 'bg-gradient-to-l from-primary-600 to-primary-700 text-white border-primary-600 shadow-lg shadow-primary-500/20'
                                            : completed
                                            ? 'bg-emerald-50/80 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/70'
                                            : 'bg-slate-50/70 dark:bg-slate-800/50 text-slate-600 dark:text-slate-400 border-slate-200/80 dark:border-slate-700/70 hover:bg-slate-100/70 dark:hover:bg-slate-800'
                                    }`}
                                >
                                    <div
                                        className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 transition ${
                                            active
                                                ? 'bg-white/20 text-white'
                                                : completed
                                                ? 'bg-emerald-500 text-white shadow-sm'
                                                : 'bg-white dark:bg-slate-900 text-slate-400 border border-slate-200 dark:border-slate-700'
                                        }`}
                                    >
                                        {completed ? <Check className="w-4 h-4" /> : <Icon className="w-4 h-4" />}
                                    </div>
                                    <div className="min-w-0">
                                        <div className={`text-[10px] font-bold ${active ? 'text-white/80' : 'text-slate-400'}`}>
                                            الخطوة {s.id} من 4
                                        </div>
                                        <div className="text-sm font-black truncate">{s.title}</div>
                                        <div className={`text-[11px] truncate hidden sm:block ${active ? 'text-white/75' : 'text-slate-400'}`}>
                                            {s.desc}
                                        </div>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Main Workspace */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    {/* Form Panel */}
                    <div className="lg:col-span-8 bg-white dark:bg-slate-900 rounded-lg border border-slate-200/80 dark:border-slate-800 p-6 sm:p-8 shadow-sm space-y-6">
                        {Object.keys(errors).length > 0 && (
                            <div className="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-sm space-y-1.5">
                                {Object.values(errors).map((err, i) => (
                                    <div key={i} className="flex items-center gap-2 font-bold">
                                        <AlertTriangle className="w-4 h-4 shrink-0" />
                                        <span>{err}</span>
                                    </div>
                                ))}
                            </div>
                        )}

                        {step === 1 && (
                            <div className="space-y-6">
                                <div className="flex items-center gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                                    <div className="w-10 h-10 rounded-xl bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                        <FileText className="w-5 h-5" />
                                    </div>
                                    <div>
                                        <h2 className="text-lg font-black text-slate-900 dark:text-white">محتوى الإشعار والقالب</h2>
                                        <p className="text-xs text-slate-500 dark:text-slate-400">اختر قالباً معتمداً أو اكتب رسالتك وحدد مستوى أولويتها.</p>
                                    </div>
                                </div>

                                {templates.length > 0 && (
                                    <div className="space-y-2.5">
                                        <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300">
                                            القوالب الجاهزة (القوالب المعتمدة مسبقاً تُرسل فوراً دون انتظار)
                                        </label>
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <button
                                                type="button"
                                                onClick={() => handleTemplateSelect('')}
                                                className={`p-3.5 rounded-2xl border text-right transition ${
                                                    !data.template_id
                                                        ? 'border-primary-500 bg-primary-50/60 dark:bg-primary-950/30 text-primary-800 dark:text-primary-300'
                                                        : 'border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/40 text-slate-600 dark:text-slate-400'
                                                }`}
                                            >
                                                <div className="text-xs font-black">رسالة مخصصة</div>
                                                <div className="text-[11px] opacity-75 mt-0.5">كتابة عنوان ونص جديدين بحرية</div>
                                            </button>
                                            {templates.map((tpl) => {
                                                const active = String(data.template_id) === String(tpl.id);
                                                return (
                                                    <button
                                                        key={tpl.id}
                                                        type="button"
                                                        onClick={() => handleTemplateSelect(tpl.id)}
                                                        className={`p-3.5 rounded-2xl border text-right transition ${
                                                            active
                                                                ? 'border-primary-500 bg-primary-50/60 dark:bg-primary-950/30 text-primary-800 dark:text-primary-300 ring-2 ring-primary-500/20'
                                                                : 'border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/40 text-slate-700 dark:text-slate-300 hover:border-slate-300'
                                                        }`}
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            <span className="text-xs font-black truncate">{tpl.name}</span>
                                                            <div className="flex items-center gap-1 shrink-0">
                                                                {tpl.lock_content && <Lock className="w-3 h-3 text-slate-400" />}
                                                                {tpl.is_pre_approved && (
                                                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300">
                                                                        معتمد
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                        <div className="text-[11px] opacity-75 truncate mt-1">{tpl.title}</div>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                <div>
                                    <div className="flex items-center justify-between mb-1.5">
                                        <label className="text-xs font-extrabold text-slate-700 dark:text-slate-300">
                                            عنوان الإشعار *
                                        </label>
                                        <span className="text-[11px] text-slate-400 font-semibold">{data.title.length} / 255</span>
                                    </div>
                                    <input
                                        type="text"
                                        maxLength={255}
                                        value={data.title}
                                        disabled={isContentLocked}
                                        onChange={(e) => setData('title', e.target.value)}
                                        placeholder="مثال: تذكير بموعد اجتماع أولياء الأمور"
                                        className="erp-input w-full rounded-xl disabled:opacity-60"
                                    />
                                </div>

                                <div>
                                    <div className="flex items-center justify-between mb-1.5">
                                        <label className="text-xs font-extrabold text-slate-700 dark:text-slate-300">
                                            نص الرسالة *
                                        </label>
                                        <span className="text-[11px] text-slate-400 font-semibold">{data.message.length} حرف</span>
                                    </div>
                                    <textarea
                                        rows={5}
                                        value={data.message}
                                        disabled={isContentLocked}
                                        onChange={(e) => setData('message', e.target.value)}
                                        placeholder="اكتب نص الإشعار بوضوح وإيجاز..."
                                        className="erp-input w-full rounded-xl disabled:opacity-60 leading-relaxed"
                                    />
                                    {isContentLocked && (
                                        <div className="inline-flex items-center gap-1.5 text-xs text-emerald-600 dark:text-emerald-400 mt-1.5 font-bold">
                                            <Lock className="w-3.5 h-3.5" />
                                            <span>محتوى هذا القالب مقفل ومعتمد مسبقاً.</span>
                                        </div>
                                    )}
                                </div>

                                <div>
                                    <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300 mb-2">
                                        تصنيف الأهمية
                                    </label>
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        {TYPE_META.filter((t) => allowedTypes.includes(t.key)).map((t) => {
                                            const TIcon = t.icon;
                                            const active = data.type === t.key;
                                            return (
                                                <button
                                                    key={t.key}
                                                    type="button"
                                                    onClick={() => setData('type', t.key)}
                                                    className={`p-4 rounded-2xl border text-right transition-all ${
                                                        active
                                                            ? t.activeCls
                                                            : 'bg-slate-50/70 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-slate-300'
                                                    }`}
                                                >
                                                    <div className="flex items-center gap-2.5 mb-1.5">
                                                        <div className={`w-8 h-8 rounded-lg flex items-center justify-center ${active ? t.iconCls : 'bg-slate-200 dark:bg-slate-700 text-slate-500 dark:text-slate-300'}`}>
                                                            <TIcon className="w-4 h-4" />
                                                        </div>
                                                        <span className="text-sm font-black">{t.label}</span>
                                                    </div>
                                                    <p className="text-[11px] opacity-80 leading-snug">{t.desc}</p>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            </div>
                        )}

                        {step === 2 && (
                            <div className="space-y-6">
                                <div className="flex items-center gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                                    <div className="w-10 h-10 rounded-xl bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                        <Users className="w-5 h-5" />
                                    </div>
                                    <div>
                                        <h2 className="text-lg font-black text-slate-900 dark:text-white">تحديد الجمهور المستهدف</h2>
                                        <p className="text-xs text-slate-500 dark:text-slate-400">الخيارات المعروضة مقيدة تلقائياً بصلاحياتك ونطاق دورك.</p>
                                    </div>
                                </div>

                                {capabilities.audienceScope === 'own_subordinates' && (
                                    <div className="p-4 rounded-2xl bg-teal-50/80 dark:bg-teal-950/30 border border-teal-200 dark:border-teal-800/70 flex items-start gap-3">
                                        <ShieldCheck className="w-5 h-5 text-teal-600 dark:text-teal-400 shrink-0 mt-0.5" />
                                        <div className="text-xs text-teal-800 dark:text-teal-200 leading-relaxed">
                                            <span className="font-black block mb-0.5">نطاق التبعية الإدارية المباشرة مفعّل</span>
                                            <span>يقتصر جمهورك على المعلمين والموظفين المرتبطين بك كمدير مباشر (<code className="px-1 py-0.5 rounded bg-teal-100 dark:bg-teal-900/60 font-mono">manager_id</code>) فقط، ولا يشمل بقية معلمي الفرع.</span>
                                        </div>
                                    </div>
                                )}

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    {allowedTargetTypes.map((tt) => {
                                        const meta = getTargetTypeMeta(tt, capabilities.audienceScope);
                                        const MIcon = meta.icon;
                                        const active = data.target_type === tt;
                                        return (
                                            <button
                                                key={tt}
                                                type="button"
                                                onClick={() => setData('target_type', tt)}
                                                className={`p-4 rounded-2xl border text-right transition-all flex items-start gap-3 ${
                                                    active
                                                        ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-500 text-primary-800 dark:text-primary-200 ring-2 ring-primary-500/15'
                                                        : 'bg-slate-50/70 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:border-slate-300'
                                                }`}
                                            >
                                                <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${
                                                    active ? 'bg-primary-600 text-white shadow-sm' : 'bg-white dark:bg-slate-900 text-slate-400 border border-slate-200 dark:border-slate-700'
                                                }`}>
                                                    <MIcon className="w-5 h-5" />
                                                </div>
                                                <div className="min-w-0">
                                                    <div className="text-sm font-black">{meta.label}</div>
                                                    {meta.desc && <div className="text-[11px] opacity-75 mt-0.5 leading-snug">{meta.desc}</div>}
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>

                                {data.target_type === 'role' && (
                                    <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                        <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300 mb-2">
                                            اختر الدور المستهدف *
                                        </label>
                                        <select
                                            value={data.target_role}
                                            onChange={(e) => setData('target_role', e.target.value)}
                                            className="erp-input w-full rounded-xl"
                                        >
                                            <option value="">-- اختر الدور الوظيفي --</option>
                                            {roles.map((r) => (
                                                <option key={r.id} value={r.name}>{r.name}</option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                {data.target_type === 'users' && (
                                    <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-2">
                                        <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300">
                                            اختر المستخدمين المستهدفين (ضمن نطاقك المسموح)
                                        </label>
                                        <Select
                                            isMulti
                                            isLoading={loadingUsers}
                                            options={usersOptions}
                                            value={usersOptions.filter((opt) => (data.target_payload?.user_ids || []).includes(opt.value))}
                                            onInputChange={(val) => {
                                                if (val.length >= 2) loadSelectableUsers(val);
                                            }}
                                            onChange={(opts) => updatePayloadField('user_ids', (opts || []).map((o) => o.value))}
                                            placeholder="ابحث بالاسم لإضافة مستلمين..."
                                            noOptionsMessage={() => 'لا توجد نتائج مطابقة'}
                                        />
                                    </div>
                                )}

                                {(data.target_type === 'divisions' || data.target_type === 'own_class_parents') && (
                                    <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <label className="text-xs font-extrabold text-slate-700 dark:text-slate-300">
                                                الشعب الدراسية ({(data.target_payload?.division_ids || []).length === 0 ? 'جميع شعبك المتاحة' : `${(data.target_payload?.division_ids || []).length} محددة`})
                                            </label>
                                            {divisions.length > 0 && (
                                                <div className="flex items-center gap-2 text-[11px] font-bold">
                                                    <button
                                                        type="button"
                                                        onClick={() => updatePayloadField('division_ids', divisions.map((d) => d.id))}
                                                        className="text-primary-600 dark:text-primary-400 hover:underline"
                                                    >
                                                        تحديد الكل
                                                    </button>
                                                    <span className="text-slate-300">|</span>
                                                    <button
                                                        type="button"
                                                        onClick={() => updatePayloadField('division_ids', [])}
                                                        className="text-slate-500 hover:underline"
                                                    >
                                                        افتراضي (الكل)
                                                    </button>
                                                </div>
                                            )}
                                        </div>

                                        <div className="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-52 overflow-y-auto p-1">
                                            {divisions.map((div) => {
                                                const selected = (data.target_payload?.division_ids || []).includes(div.id);
                                                return (
                                                    <button
                                                        key={div.id}
                                                        type="button"
                                                        onClick={() => {
                                                            const current = data.target_payload?.division_ids || [];
                                                            const next = selected ? current.filter((id) => id !== div.id) : [...current, div.id];
                                                            updatePayloadField('division_ids', next);
                                                        }}
                                                        className={`px-3 py-2.5 rounded-xl text-xs font-bold border text-right flex items-center justify-between gap-2 transition ${
                                                            selected
                                                                ? 'bg-primary-600 text-white border-primary-600 shadow-sm'
                                                                : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-primary-300'
                                                        }`}
                                                    >
                                                        <span className="truncate">{div.name}</span>
                                                        {selected && <Check className="w-3.5 h-3.5 shrink-0" />}
                                                    </button>
                                                );
                                            })}
                                            {divisions.length === 0 && (
                                                <div className="col-span-full text-xs text-slate-400 p-3 text-center">
                                                    لا توجد شعب دراسية مرتبطة بحسابك حالياً.
                                                </div>
                                            )}
                                        </div>

                                        {data.target_type === 'divisions' && capabilities.canTargetStudents && (
                                            <div>
                                                <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300 mb-1.5">
                                                    الفئة المستهدفة في الشعب
                                                </label>
                                                <select
                                                    value={data.target_payload?.audience_group || 'parents'}
                                                    onChange={(e) => updatePayloadField('audience_group', e.target.value)}
                                                    className="erp-input w-full rounded-xl"
                                                >
                                                    <option value="parents">أولياء الأمور فقط</option>
                                                    <option value="students">الطلاب فقط</option>
                                                    <option value="both">الطلاب وأولياء الأمور</option>
                                                </select>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {data.target_type === 'multi_branch' && (
                                    <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-4">
                                        <div>
                                            <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300 mb-2">
                                                الفروع المستهدفة ({(data.target_payload?.branch_ids || []).length} محددة)
                                            </label>
                                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                                {branches.map((b) => {
                                                    const selected = (data.target_payload?.branch_ids || []).includes(b.id);
                                                    return (
                                                        <button
                                                            key={b.id}
                                                            type="button"
                                                            onClick={() => {
                                                                const current = data.target_payload?.branch_ids || [];
                                                                const next = selected ? current.filter((id) => id !== b.id) : [...current, b.id];
                                                                updatePayloadField('branch_ids', next);
                                                            }}
                                                            className={`px-3 py-2.5 rounded-xl text-xs font-bold border flex items-center justify-between gap-2 transition ${
                                                                selected
                                                                    ? 'bg-primary-600 text-white border-primary-600 shadow-sm'
                                                                    : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                                            }`}
                                                        >
                                                            <span className="truncate">{b.name}</span>
                                                            {selected && <Check className="w-3.5 h-3.5 shrink-0" />}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>

                                        <div>
                                            <label className="block text-xs font-extrabold text-slate-700 dark:text-slate-300 mb-1.5">
                                                تصفية بدور محدد (اختياري)
                                            </label>
                                            <select
                                                value={data.target_role}
                                                onChange={(e) => setData('target_role', e.target.value)}
                                                className="erp-input w-full rounded-xl"
                                            >
                                                <option value="">جميع الأدوار في الفروع المحددة</option>
                                                {roles.map((r) => (
                                                    <option key={r.id} value={r.name}>{r.name}</option>
                                                ))}
                                            </select>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        {step === 3 && (
                            <div className="space-y-6">
                                <div className="flex items-center gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                                    <div className="w-10 h-10 rounded-xl bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                        <Smartphone className="w-5 h-5" />
                                    </div>
                                    <div>
                                        <h2 className="text-lg font-black text-slate-900 dark:text-white">قنوات التوصيل والجدولة</h2>
                                        <p className="text-xs text-slate-500 dark:text-slate-400">اختر وسائل الإرسال واضبط توقيت التنفيذ أو خيار الطوارئ.</p>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                    {CHANNEL_META.filter((ch) => allowedChannels.includes(ch.key)).map((ch) => {
                                        const Icon = ch.icon;
                                        const enabled = Boolean(data.channels?.[ch.key]);
                                        return (
                                            <button
                                                key={ch.key}
                                                type="button"
                                                onClick={() => setData('channels', { ...data.channels, [ch.key]: !enabled })}
                                                className={`p-4 rounded-2xl border flex items-start justify-between gap-3 text-right transition-all ${
                                                    enabled
                                                        ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-500 text-primary-900 dark:text-primary-200 ring-2 ring-primary-500/15'
                                                        : 'bg-slate-50/70 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-slate-300'
                                                }`}
                                            >
                                                <div className="flex items-start gap-3">
                                                    <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${
                                                        enabled ? 'bg-primary-600 text-white' : 'bg-white dark:bg-slate-900 text-slate-400 border border-slate-200 dark:border-slate-700'
                                                    }`}>
                                                        <Icon className="w-5 h-5" />
                                                    </div>
                                                    <div>
                                                        <div className="text-sm font-black">{ch.label}</div>
                                                        <div className="text-[11px] opacity-75 mt-0.5">{ch.desc}</div>
                                                    </div>
                                                </div>
                                                <span className={`w-6 h-6 rounded-full flex items-center justify-center shrink-0 mt-1 transition ${
                                                    enabled ? 'bg-primary-600 text-white' : 'bg-slate-200 dark:bg-slate-700'
                                                }`}>
                                                    {enabled && <Check className="w-3.5 h-3.5" />}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>

                                {Boolean(data.channels?.sms) && (() => {
                                    const fullText = `${data.title || ''}\n${data.message || ''}`.trim();
                                    const length = Array.from(fullText).length;
                                    const isUnicode = /[^\x20-\x7E\r\n]/.test(fullText);
                                    const maxSingle = isUnicode ? 70 : 160;
                                    const maxMulti = isUnicode ? 67 : 153;
                                    const segments = length === 0 ? 0 : (length <= maxSingle ? 1 : Math.ceil(length / maxMulti));
                                    return (
                                        <div className="rounded-md border border-sky-200 dark:border-sky-500/30 bg-sky-50/70 dark:bg-sky-500/10 px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <span className="font-bold text-sky-900 dark:text-sky-200">
                                                مؤشر تكلفة رسالة SMS ({isUnicode ? 'عربي UCS-2: 70/67 حرفاً' : 'إنجليزي GSM-7: 160/153 حرفاً'})
                                            </span>
                                            <span className="font-bold tabular-nums text-sky-700 dark:text-sky-300">
                                                {length} حرف · {segments} {segments > 1 ? 'أجزاء لكل مستلم' : 'رسالة لكل مستلم'}
                                            </span>
                                        </div>
                                    );
                                })()}

                                {capabilities.canSchedule && (
                                    <div className="p-5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 space-y-3">
                                        <div className="flex items-center justify-between flex-wrap gap-2">
                                            <label className="flex items-center gap-2 text-sm font-black text-slate-800 dark:text-white">
                                                <Calendar className="w-4 h-4 text-primary-600" />
                                                <span>جدولة وقت الإرسال (اختياري)</span>
                                            </label>
                                            {data.scheduled_at && (
                                                <button
                                                    type="button"
                                                    onClick={() => setData('scheduled_at', '')}
                                                    className="text-xs font-bold text-rose-600 hover:underline"
                                                >
                                                    إلغاء الجدولة (إرسال فوري)
                                                </button>
                                            )}
                                        </div>
                                        <input
                                            type="datetime-local"
                                            value={data.scheduled_at}
                                            onChange={(e) => setData('scheduled_at', e.target.value)}
                                            className="erp-input w-full sm:w-80 rounded-xl"
                                        />
                                        <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                            اترك الحقل فارغاً للإرسال المباشر بمجرد اكتمال الاعتماد.
                                        </p>
                                    </div>
                                )}

                                {capabilities.canSendEmergency && (
                                    <div className="p-5 rounded-2xl bg-rose-50/70 dark:bg-rose-950/25 border border-rose-200 dark:border-rose-900 space-y-3">
                                        <label className="flex items-center gap-3 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={data.is_emergency}
                                                onChange={(e) => setData('is_emergency', e.target.checked)}
                                                className="w-4 h-4 rounded border-rose-300 text-rose-600 focus:ring-rose-500"
                                            />
                                            <span className="text-sm font-black text-rose-700 dark:text-rose-300 flex items-center gap-1.5">
                                                <Zap className="w-4 h-4" />
                                                إرسال طارئ (يتجاوز الاعتماد المسبق مع إشعار الإدارة للمراجعة)
                                            </span>
                                        </label>
                                        {data.is_emergency && (
                                            <textarea
                                                rows={2}
                                                value={data.emergency_reason}
                                                onChange={(e) => setData('emergency_reason', e.target.value)}
                                                placeholder="اذكر مبرر الإرسال الطارئ بشكل إلزامي..."
                                                className="erp-input w-full rounded-xl"
                                            />
                                        )}
                                    </div>
                                )}
                            </div>
                        )}

                        {step === 4 && (
                            <div className="space-y-6">
                                <div className="flex items-center gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                                    <div className="w-10 h-10 rounded-xl bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                        <ShieldCheck className="w-5 h-5" />
                                    </div>
                                    <div>
                                        <h2 className="text-lg font-black text-slate-900 dark:text-white">المراجعة النهائية والتقديم</h2>
                                        <p className="text-xs text-slate-500 dark:text-slate-400">راجع تفاصيل الإشعار ومسار الاعتماد المتوقع قبل التأكيد.</p>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                    <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 flex items-start justify-between gap-2">
                                        <div>
                                            <div className="text-[11px] text-slate-400 font-bold mb-1">العنوان</div>
                                            <div className="font-black text-slate-900 dark:text-white">{data.title || '—'}</div>
                                        </div>
                                        <button type="button" onClick={() => setStep(1)} className="text-xs font-bold text-primary-600 hover:underline">تعديل</button>
                                    </div>

                                    <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 flex items-start justify-between gap-2">
                                        <div>
                                            <div className="text-[11px] text-slate-400 font-bold mb-1">الجمهور المستهدف</div>
                                            <div className="font-black text-slate-900 dark:text-white">
                                                {getTargetTypeMeta(data.target_type, capabilities.audienceScope).label}
                                                {data.target_role ? ` (${data.target_role})` : ''}
                                            </div>
                                        </div>
                                        <button type="button" onClick={() => setStep(2)} className="text-xs font-bold text-primary-600 hover:underline">تعديل</button>
                                    </div>

                                    <div className="sm:col-span-2 p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-2">
                                        <div className="flex items-center justify-between">
                                            <div className="text-[11px] text-slate-400 font-bold">نص الرسالة</div>
                                            <button type="button" onClick={() => setStep(1)} className="text-xs font-bold text-primary-600 hover:underline">تعديل</button>
                                        </div>
                                        <div className="text-slate-700 dark:text-slate-300 whitespace-pre-line leading-relaxed">{data.message || '—'}</div>
                                    </div>

                                    <div className="sm:col-span-2 p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-[11px] text-slate-400 font-bold">القنوات:</span>
                                            {CHANNEL_META.filter((c) => data.channels?.[c.key]).map((c) => (
                                                <span key={c.key} className="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200">
                                                    {c.label}
                                                </span>
                                            ))}
                                            {data.scheduled_at && (
                                                <span className="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 text-xs font-bold">
                                                    مجدول: {new Date(data.scheduled_at).toLocaleString('ar-EG')}
                                                </span>
                                            )}
                                        </div>
                                        <button type="button" onClick={() => setStep(3)} className="text-xs font-bold text-primary-600 hover:underline">تعديل</button>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                                    <button
                                        type="button"
                                        disabled={processing}
                                        onClick={() => submitForm(false)}
                                        className="px-5 py-2.5 rounded-xl font-extrabold text-sm border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition"
                                    >
                                        حفظ كمسودة
                                    </button>
                                    <button
                                        type="button"
                                        disabled={processing || (preview && !preview.allowed)}
                                        onClick={() => submitForm(true)}
                                        className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl font-extrabold text-sm bg-gradient-to-l from-primary-600 to-primary-700 text-white hover:from-primary-700 hover:to-primary-800 disabled:opacity-50 shadow-lg shadow-primary-500/25 transition"
                                    >
                                        <Send className="w-4 h-4" />
                                        <span>
                                            {preview?.requires_approval
                                                ? 'تقديم للاعتماد'
                                                : data.scheduled_at
                                                ? 'اعتماد وجدولة الإرسال'
                                                : 'إرسال الآن'}
                                        </span>
                                    </button>
                                </div>
                            </div>
                        )}

                        {/* Step Navigation Footer */}
                        <div className="flex items-center justify-between pt-5 border-t border-slate-100 dark:border-slate-800">
                            <button
                                type="button"
                                disabled={step === 1}
                                onClick={() => setStep((s) => Math.max(1, s - 1))}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-40 transition"
                            >
                                <ArrowRight className="w-4 h-4" />
                                <span>السابق</span>
                            </button>
                            {step < 4 && (
                                <button
                                    type="button"
                                    onClick={() => setStep((s) => Math.min(4, s + 1))}
                                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-extrabold text-white bg-primary-600 hover:bg-primary-700 shadow-sm transition"
                                >
                                    <span>التالي</span>
                                    <ArrowLeft className="w-4 h-4" />
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Sticky Live Preview & Governance Panel */}
                    <div className="lg:col-span-4 space-y-5 lg:sticky lg:top-6">
                        {/* Governance & Audience Live Card */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200/80 dark:border-slate-800 p-5 shadow-sm space-y-4">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-black text-slate-900 dark:text-white flex items-center gap-2">
                                    <ShieldCheck className="w-4 h-4 text-primary-600" />
                                    <span>ملخص الجمهور والاعتماد</span>
                                </h3>
                                {previewLoading && (
                                    <span className="text-[11px] text-primary-600 font-bold animate-pulse">جارٍ الفحص...</span>
                                )}
                            </div>

                            {preview ? (
                                <div className="space-y-3.5">
                                    <div className="p-4 rounded-2xl bg-gradient-to-l from-primary-50 to-emerald-50/70 dark:from-primary-950/40 dark:to-emerald-950/30 border border-primary-200/60 dark:border-primary-800/60 flex items-center justify-between">
                                        <div>
                                            <div className="text-xs font-bold text-primary-700 dark:text-primary-300">المستلمون المتوقعون</div>
                                            <div className="text-[11px] text-primary-600/80 dark:text-primary-400/80">مطابقون لشروط الفرع والنطاق</div>
                                        </div>
                                        <span className="text-3xl font-black text-primary-700 dark:text-primary-300">{preview.estimated_recipients}</span>
                                    </div>

                                    {!preview.allowed && preview.errors && (
                                        <div className="p-3.5 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-bold space-y-1">
                                            {Object.values(preview.errors).map((err, idx) => (
                                                <div key={idx}>• {err}</div>
                                            ))}
                                        </div>
                                    )}

                                    <div
                                        className={`p-4 rounded-2xl border text-xs space-y-3 ${
                                            preview.requires_approval
                                                ? 'bg-amber-50/80 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200'
                                                : 'bg-emerald-50/80 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800 text-emerald-900 dark:text-emerald-200'
                                        }`}
                                    >
                                        <div className="font-black flex items-center gap-2">
                                            {preview.requires_approval ? <Clock className="w-4 h-4" /> : <CheckCircle className="w-4 h-4" />}
                                            <span>{preview.requires_approval ? 'يتطلب سلسلة اعتماد مسبقة' : 'جاهز للإرسال المباشر'}</span>
                                        </div>
                                        <div className="opacity-85 font-semibold">{preview.rule_name}</div>

                                        {preview.steps?.length > 0 && (
                                            <div className="pt-2.5 border-t border-amber-200/70 dark:border-amber-800/60 space-y-2">
                                                {preview.steps.map((st, idx) => (
                                                    <div key={st.step_order} className="flex items-center gap-2.5">
                                                        <span className="w-6 h-6 rounded-full bg-amber-500 text-white flex items-center justify-center text-[11px] font-black shrink-0">
                                                            {st.step_order}
                                                        </span>
                                                        <div className="min-w-0 flex-1">
                                                            <div className="font-extrabold truncate">{st.title || st.approver_value}</div>
                                                            {st.sla_hours && (
                                                                <div className="text-[10px] opacity-75">مهلة SLA: {st.sla_hours} ساعة</div>
                                                            )}
                                                        </div>
                                                        {idx < preview.steps.length - 1 && (
                                                            <span className="text-[10px] opacity-60">←</span>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <p className="text-xs text-slate-400">أكمل البيانات لعرض المعاينة الحية.</p>
                            )}
                        </div>

                        {/* Realistic Smartphone Lockscreen Preview */}
                        <div className="bg-slate-950 rounded-lg p-4 text-white shadow-2xl border-4 border-slate-800 space-y-4">
                            {/* Notch & Status Bar */}
                            <div className="flex items-center justify-between px-2 pt-1 text-[11px] text-slate-300 font-semibold">
                                <span>9:41</span>
                                <div className="w-20 h-4 bg-black rounded-full border border-slate-800" />
                                <div className="flex items-center gap-1.5">
                                    <Signal className="w-3 h-3" />
                                    <Wifi className="w-3 h-3" />
                                    <Battery className="w-3.5 h-3.5" />
                                </div>
                            </div>

                            {/* Time & Date */}
                            <div className="text-center py-2">
                                <div className="text-3xl font-black tracking-tight text-white/95">09:41</div>
                                <div className="text-[11px] text-slate-400 mt-0.5">معاينة الإشعار على شاشة القفل</div>
                            </div>

                            {/* Notification Card */}
                            <div className={`bg-gradient-to-br ${activeTypeMeta.phoneBg} backdrop-blur-xl rounded-2xl p-4 space-y-2 border`}>
                                <div className="flex items-center justify-between text-[11px]">
                                    <div className="flex items-center gap-1.5 font-extrabold">
                                        <div className="w-5 h-5 rounded-md bg-primary-600 text-white flex items-center justify-center">
                                            <Bell className="w-3 h-3" />
                                        </div>
                                        <span>مدارس القيم الذكية</span>
                                    </div>
                                    <span className="text-slate-400">الآن</span>
                                </div>
                                <div className="text-sm font-black text-white leading-snug">
                                    {data.title || 'عنوان الإشعار يظهر هنا'}
                                </div>
                                <div className="text-xs text-slate-200/90 leading-relaxed line-clamp-4 whitespace-pre-line">
                                    {data.message || 'سيظهر نص الإشعار هنا كما يراه ولي الأمر أو الموظف على هاتفه.'}
                                </div>
                            </div>

                            <div className="flex justify-center pt-1 pb-1">
                                <div className="w-24 h-1 rounded-full bg-slate-700" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
