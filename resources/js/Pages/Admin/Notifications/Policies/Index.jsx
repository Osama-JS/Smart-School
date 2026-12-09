import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import NotificationHubHeader from '@/Components/Notifications/NotificationHubHeader';
import Modal from '@/Components/Modal';
import {
    CheckCircle,
    Clock,
    FileText,
    Layers,
    Lock,
    Pencil,
    Plus,
    Shield,
    ShieldCheck,
    Sliders,
    Trash2,
    X,
} from 'lucide-react';

const SCOPE_LABELS = {
    branch: { label: 'داخل الفرع', cls: 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800' },
    own_classes: { label: 'فصول المعلم فقط', cls: 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800' },
    own_department: { label: 'القسم فقط', cls: 'bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800' },
    own_subordinates: { label: 'التابعون المباشرون فقط', cls: 'bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 border-teal-200 dark:border-teal-800' },
    all_branches: { label: 'جميع الفروع', cls: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' },
};

const APPROVAL_MODE_LABELS = {
    always: { label: 'اعتماد دائم', cls: 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800' },
    by_rules: { label: 'حسب القواعد', cls: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' },
    never: { label: 'مباشر دون اعتماد', cls: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' },
};

const TARGET_TYPES = [
    { key: 'all', label: 'الكل (ضمن النطاق)' },
    { key: 'role', label: 'حسب الدور' },
    { key: 'users', label: 'أفراد' },
    { key: 'divisions', label: 'الشعب' },
    { key: 'own_class_parents', label: 'أولياء أمور فصولي' },
    { key: 'multi_branch', label: 'عدة فروع' },
];

const CHANNELS = [
    { key: 'in_app', label: 'داخلي' },
    { key: 'firebase', label: 'Firebase' },
    { key: 'email', label: 'بريد' },
    { key: 'whatsapp', label: 'واتساب' },
];

const TYPES = [
    { key: 'general', label: 'عادي' },
    { key: 'important', label: 'هام' },
    { key: 'warning', label: 'تحذيري' },
];

const TIMEOUT_LABELS = {
    escalate: 'تصعيد تلقائي',
    auto_approve: 'اعتماد تلقائي',
    auto_reject: 'رفض تلقائي',
    none: 'تذكير فقط',
};

function buildConditionPills(cond = {}) {
    const pills = [];
    if (cond.source === 'automatic') pills.push('مصدر: تلقائي');
    if (cond.auto_type_keys?.length) pills.push(`أنواع تلقائية: ${cond.auto_type_keys.join('، ')}`);
    if (cond.sender_roles?.length) pills.push(`المرسل: ${cond.sender_roles.join('، ')}`);
    if (cond.exclude_sender_roles?.length) pills.push(`باستثناء: ${cond.exclude_sender_roles.length} أدوار`);
    if (cond.target_types?.length) pills.push(`الاستهداف: ${cond.target_types.join('، ')}`);
    if (cond.types?.length) pills.push(`الأهمية: ${cond.types.join('، ')}`);
    if (cond.channels?.length) pills.push(`القناة: ${cond.channels.join('، ')}`);
    if (cond.min_recipients) pills.push(`المستلمون ≥ ${cond.min_recipients}`);
    if (cond.multi_branch) pills.push('متعدد الفروع');
    if (cond.sender_has_direct_permission) pills.push('يمتلك صلاحية الإرسال المباشر');
    return pills;
}

export default function PoliciesIndex({
    roles = [],
    rules = [],
    templates = [],
    branches = [],
    permissionsList = [],
    users = [],
    canManagePolicies = false,
    canManageTemplates = false,
}) {
    const [activeTab, setActiveTab] = useState(canManagePolicies ? 'rules' : 'templates');
    const [editingRolePolicy, setEditingRolePolicy] = useState(null);
    const [editingRule, setEditingRule] = useState(null);
    const [editingTemplate, setEditingTemplate] = useState(null);

    const openRolePolicy = (role) => {
        const p = role.policy || {
            allowed_target_types: ['users'],
            allowed_target_roles: [],
            audience_scope: 'branch',
            allowed_channels: ['in_app', 'firebase'],
            allowed_types: ['general'],
            max_recipients_without_approval: 0,
            daily_quota: 10,
            requires_approval: 'by_rules',
            is_active: true,
        };
        setEditingRolePolicy({ role, form: { ...p } });
    };

    const saveRolePolicy = (e) => {
        e.preventDefault();
        if (!editingRolePolicy) return;
        router.post(
            route('admin.notifications.policies.sender.save', editingRolePolicy.role.id),
            editingRolePolicy.form,
            { onSuccess: () => setEditingRolePolicy(null) }
        );
    };

    const openNewRule = () => {
        setEditingRule({
            id: null,
            name: '',
            description: '',
            branch_id: '',
            priority: 50,
            is_fallback: false,
            is_active: true,
            conditions: { sender_roles: [], target_types: [], types: [], channels: [], multi_branch: false },
            steps: [
                {
                    title: 'اعتماد المرحلة 1',
                    approver_type: 'role',
                    approver_value: 'موجه',
                    decision_mode: 'any',
                    sla_hours: 12,
                    timeout_action: 'escalate',
                    escalate_to_type: 'role',
                    escalate_to_value: 'مدير الفرع',
                },
            ],
        });
    };

    const openEditRule = (rule) => {
        setEditingRule({
            id: rule.id,
            name: rule.name,
            description: rule.description || '',
            branch_id: rule.branch_id || '',
            priority: rule.priority,
            is_fallback: Boolean(rule.is_fallback),
            is_active: Boolean(rule.is_active),
            conditions: rule.conditions || {},
            steps: (rule.steps || []).map((s) => ({ ...s })),
        });
    };

    const saveRule = (e) => {
        e.preventDefault();
        if (!editingRule) return;

        const cleanCond = {};
        if (editingRule.conditions?.sender_roles?.length) cleanCond.sender_roles = editingRule.conditions.sender_roles;
        if (editingRule.conditions?.target_types?.length) cleanCond.target_types = editingRule.conditions.target_types;
        if (editingRule.conditions?.types?.length) cleanCond.types = editingRule.conditions.types;
        if (editingRule.conditions?.channels?.length) cleanCond.channels = editingRule.conditions.channels;
        if (editingRule.conditions?.min_recipients) cleanCond.min_recipients = Number(editingRule.conditions.min_recipients);
        if (editingRule.conditions?.multi_branch) cleanCond.multi_branch = true;

        const payload = {
            ...editingRule,
            branch_id: editingRule.branch_id || null,
            conditions: cleanCond,
        };

        if (editingRule.id) {
            router.put(route('admin.notifications.policies.rules.update', editingRule.id), payload, {
                onSuccess: () => setEditingRule(null),
            });
        } else {
            router.post(route('admin.notifications.policies.rules.store'), payload, {
                onSuccess: () => setEditingRule(null),
            });
        }
    };

    const openNewTemplate = () => {
        setEditingTemplate({
            id: null,
            branch_id: '',
            name: '',
            category: 'general',
            title: '',
            message: '',
            type: 'general',
            is_pre_approved: true,
            lock_content: true,
            is_active: true,
        });
    };

    const saveTemplate = (e) => {
        e.preventDefault();
        if (!editingTemplate) return;
        const payload = { ...editingTemplate, branch_id: editingTemplate.branch_id || null };
        if (editingTemplate.id) {
            router.put(route('admin.notifications.policies.templates.update', editingTemplate.id), payload, {
                onSuccess: () => setEditingTemplate(null),
            });
        } else {
            router.post(route('admin.notifications.policies.templates.store'), payload, {
                onSuccess: () => setEditingTemplate(null),
            });
        }
    };

    const toggleArrayItem = (arr, item) => {
        const list = arr || [];
        return list.includes(item) ? list.filter((i) => i !== item) : [...list, item];
    };

    return (
        <AdminLayout activeMenu="سياسات الاعتماد">
            <Head title="سياسات الإشعارات وقواعد الاعتماد" />

            <div className="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6">
                <NotificationHubHeader
                    title="سياسات الإشعارات وقواعد الاعتماد"
                    subtitle="اضبط صلاحيات وحدود الإرسال لكل دور، وصمّم مسارات الاعتماد متعددة المستويات والقوالب المعتمدة."
                    icon={Sliders}
                    activeKey="policies"
                />

                {/* 3-Tab Switcher */}
                <div className="bg-white dark:bg-slate-900 p-2 rounded-[1.5rem] border border-slate-200/80 dark:border-slate-800 flex flex-wrap gap-2 shadow-sm">
                    {canManagePolicies && (
                        <>
                            <button
                                type="button"
                                onClick={() => setActiveTab('rules')}
                                className={`px-4 py-2.5 rounded-xl text-xs font-extrabold flex items-center gap-2 transition ${
                                    activeTab === 'rules'
                                        ? 'bg-primary-600 text-white shadow-sm'
                                        : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                }`}
                            >
                                <Layers className="w-4 h-4" />
                                <span>قواعد ومسارات الاعتماد ({rules.length})</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => setActiveTab('policies')}
                                className={`px-4 py-2.5 rounded-xl text-xs font-extrabold flex items-center gap-2 transition ${
                                    activeTab === 'policies'
                                        ? 'bg-primary-600 text-white shadow-sm'
                                        : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                }`}
                            >
                                <Shield className="w-4 h-4" />
                                <span>سياسات المرسلين حسب الدور ({roles.length})</span>
                            </button>
                        </>
                    )}
                    {(canManageTemplates || canManagePolicies) && (
                        <button
                            type="button"
                            onClick={() => setActiveTab('templates')}
                            className={`px-4 py-2.5 rounded-xl text-xs font-extrabold flex items-center gap-2 transition ${
                                activeTab === 'templates'
                                    ? 'bg-primary-600 text-white shadow-sm'
                                    : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                            }`}
                        >
                            <FileText className="w-4 h-4" />
                            <span>القوالب المعتمدة ({templates.length})</span>
                        </button>
                    )}
                </div>

                {/* Rules Tab */}
                {activeTab === 'rules' && canManagePolicies && (
                    <div className="space-y-4">
                        <div className="flex justify-end">
                            <button
                                type="button"
                                onClick={openNewRule}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-l from-primary-600 to-primary-700 text-white text-xs font-extrabold hover:from-primary-700 hover:to-primary-800 shadow-md shadow-primary-500/20"
                            >
                                <Plus className="w-4 h-4" />
                                <span>إضافة قاعدة اعتماد</span>
                            </button>
                        </div>

                        {rules.map((rule) => {
                            const condPills = buildConditionPills(rule.conditions || {});
                            return (
                                <div
                                    key={rule.id}
                                    className="relative overflow-hidden bg-white dark:bg-slate-900 rounded-[1.5rem] border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6 shadow-sm space-y-4"
                                >
                                    <div className={`absolute top-0 right-0 bottom-0 w-1.5 ${rule.is_active ? 'bg-primary-500' : 'bg-slate-300 dark:bg-slate-700'}`} />

                                    <div className="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pr-2">
                                        <div className="space-y-2.5 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="px-2.5 py-1 rounded-lg bg-slate-900 dark:bg-slate-800 text-white text-xs font-black">
                                                    أولوية #{rule.priority}
                                                </span>
                                                <span className="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold">
                                                    {rule.branch?.name || 'جميع الفروع'}
                                                </span>
                                                {rule.is_fallback && (
                                                    <span className="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-xs font-bold">
                                                        قاعدة احتياطية
                                                    </span>
                                                )}
                                                <span className={`px-2.5 py-1 rounded-lg text-xs font-extrabold ${
                                                    rule.is_active
                                                        ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800'
                                                        : 'bg-gray-100 dark:bg-gray-800 text-gray-500'
                                                }`}>
                                                    {rule.is_active ? 'مفعلة' : 'معطلة'}
                                                </span>
                                            </div>

                                            <h3 className="text-base sm:text-lg font-black text-slate-900 dark:text-white">{rule.name}</h3>
                                            {rule.description && <p className="text-xs text-slate-500 dark:text-slate-400">{rule.description}</p>}

                                            {/* Condition Pills */}
                                            {condPills.length > 0 && (
                                                <div className="flex flex-wrap gap-1.5">
                                                    {condPills.map((p, idx) => (
                                                        <span key={idx} className="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-[11px] font-bold">
                                                            {p}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}

                                            {/* Horizontal Flowchart of Steps */}
                                            <div className="flex flex-wrap items-center gap-2 pt-2">
                                                {rule.steps?.length > 0 ? (
                                                    <>
                                                        {rule.steps.map((s) => (
                                                            <React.Fragment key={s.id}>
                                                                <div className="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-indigo-50/80 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 text-indigo-800 dark:text-indigo-200 text-xs font-extrabold">
                                                                    <span className="w-5 h-5 rounded-full bg-indigo-600 text-white text-[10px] font-black flex items-center justify-center">
                                                                        {s.step_order}
                                                                    </span>
                                                                    <span>{s.title || s.approver_value}</span>
                                                                    {s.sla_hours && (
                                                                        <span className="text-[10px] text-indigo-500 dark:text-indigo-300 flex items-center gap-0.5">
                                                                            <Clock className="w-3 h-3" /> {s.sla_hours}س
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <span className="text-slate-300 dark:text-slate-600 font-bold">←</span>
                                                            </React.Fragment>
                                                        ))}
                                                        <span className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-extrabold">
                                                            <CheckCircle className="w-3.5 h-3.5" /> إرسال
                                                        </span>
                                                    </>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-extrabold">
                                                        <CheckCircle className="w-3.5 h-3.5" /> إرسال مباشر بدون اعتماد مسبق
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-2 shrink-0">
                                            <button
                                                type="button"
                                                onClick={() => router.post(route('admin.notifications.policies.rules.toggle', rule.id))}
                                                className="px-3.5 py-2 rounded-xl text-xs font-extrabold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700"
                                            >
                                                {rule.is_active ? 'تعطيل' : 'تفعيل'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => openEditRule(rule)}
                                                className="p-2 rounded-xl bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 hover:bg-sky-100"
                                            >
                                                <Pencil className="w-4 h-4" />
                                            </button>
                                            {!rule.is_fallback && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.delete(route('admin.notifications.policies.rules.destroy', rule.id))}
                                                    className="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 hover:bg-rose-100"
                                                >
                                                    <Trash2 className="w-4 h-4" />
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                {/* Sender Policies Tab */}
                {activeTab === 'policies' && canManagePolicies && (
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {roles.map((role) => {
                            const scopeMeta = SCOPE_LABELS[role.policy?.audience_scope] || { label: role.policy?.audience_scope || 'غير محدد', cls: 'bg-slate-100 text-slate-600' };
                            const modeMeta = APPROVAL_MODE_LABELS[role.policy?.requires_approval] || { label: role.policy?.requires_approval || 'افتراضي', cls: 'bg-slate-100 text-slate-600' };

                            return (
                                <div key={role.id} className="bg-white dark:bg-slate-900 rounded-[1.5rem] border border-slate-200/80 dark:border-slate-800 p-5 shadow-sm hover:shadow-md transition space-y-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2.5">
                                            <div className="w-9 h-9 rounded-xl bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                                <Shield className="w-4 h-4" />
                                            </div>
                                            <h3 className="text-base font-black text-slate-900 dark:text-white">{role.name}</h3>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => openRolePolicy(role)}
                                            className="px-3 py-1.5 rounded-xl bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800 text-xs font-extrabold hover:bg-primary-100 transition"
                                        >
                                            ضبط السياسة
                                        </button>
                                    </div>

                                    {role.policy ? (
                                        <div className="space-y-3 text-xs">
                                            <div className="flex flex-wrap gap-1.5">
                                                <span className={`px-2.5 py-1 rounded-lg border font-bold ${scopeMeta.cls}`}>
                                                    {scopeMeta.label}
                                                </span>
                                                <span className={`px-2.5 py-1 rounded-lg border font-bold ${modeMeta.cls}`}>
                                                    {modeMeta.label}
                                                </span>
                                            </div>

                                            <div className="grid grid-cols-2 gap-2 pt-1">
                                                <div className="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                                                    <div className="text-[10px] text-slate-400 font-bold">الحصة اليومية</div>
                                                    <div className="font-black text-slate-800 dark:text-slate-200 mt-0.5">{role.policy.daily_quota || 'غير محدودة'}</div>
                                                </div>
                                                <div className="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                                                    <div className="text-[10px] text-slate-400 font-bold">بدون اعتماد حتى</div>
                                                    <div className="font-black text-slate-800 dark:text-slate-200 mt-0.5">
                                                        {role.policy.max_recipients_without_approval ?? 'غير محدد'}
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap gap-1">
                                                {(role.policy.allowed_channels || []).map((ch) => (
                                                    <span key={ch} className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">
                                                        {CHANNELS.find((c) => c.key === ch)?.label || ch}
                                                    </span>
                                                ))}
                                            </div>
                                        </div>
                                    ) : (
                                        <p className="text-xs text-slate-400 py-4 text-center bg-slate-50/70 dark:bg-slate-800/30 rounded-xl">
                                            لا توجد سياسة مخصصة (يُطبّق الافتراضي).
                                        </p>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}

                {/* Templates Tab */}
                {activeTab === 'templates' && (
                    <div className="space-y-4">
                        <div className="flex justify-end">
                            <button
                                type="button"
                                onClick={openNewTemplate}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-l from-primary-600 to-primary-700 text-white text-xs font-extrabold hover:from-primary-700 hover:to-primary-800 shadow-md shadow-primary-500/20"
                            >
                                <Plus className="w-4 h-4" />
                                <span>إضافة قالب جديد</span>
                            </button>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            {templates.map((tpl) => (
                                <div key={tpl.id} className="bg-white dark:bg-slate-900 rounded-[1.5rem] border border-slate-200/80 dark:border-slate-800 p-5 shadow-sm space-y-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {tpl.is_pre_approved && (
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[11px] font-extrabold">
                                                        <ShieldCheck className="w-3 h-3" /> معتمد مسبقاً
                                                    </span>
                                                )}
                                                {tpl.lock_content && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">
                                                        <Lock className="w-3 h-3" /> مقفل النص
                                                    </span>
                                                )}
                                            </div>
                                            <h3 className="text-base font-black text-slate-900 dark:text-white">{tpl.name}</h3>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() => setEditingTemplate({ ...tpl, branch_id: tpl.branch_id || '' })}
                                                className="p-2 rounded-xl bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300"
                                            >
                                                <Pencil className="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => router.delete(route('admin.notifications.policies.templates.destroy', tpl.id))}
                                                className="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                    <div className="text-xs font-extrabold text-slate-700 dark:text-slate-300">{tpl.title}</div>
                                    <div className="text-xs text-slate-500 dark:text-slate-400 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 line-clamp-2">{tpl.message}</div>
                                </div>
                            ))}
                            {templates.length === 0 && (
                                <div className="col-span-full bg-white dark:bg-slate-900 rounded-[2rem] border border-dashed border-slate-300 dark:border-slate-700 p-12 text-center text-xs text-slate-400">
                                    لا توجد قوالب إشعارات مضافة بعد.
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* Role Policy Modal */}
            <Modal show={Boolean(editingRolePolicy)} onClose={() => setEditingRolePolicy(null)} maxWidth="lg">
                {editingRolePolicy && (
                    <form onSubmit={saveRolePolicy} className="p-6 space-y-4 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <div className="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                            <h3 className="text-lg font-black">سياسة الإرسال لدور: {editingRolePolicy.role.name}</h3>
                            <button type="button" onClick={() => setEditingRolePolicy(null)} className="p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500">
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">نطاق الجمهور</label>
                                <select
                                    value={editingRolePolicy.form.audience_scope}
                                    onChange={(e) => setEditingRolePolicy((p) => ({ ...p, form: { ...p.form, audience_scope: e.target.value } }))}
                                    className="erp-input w-full rounded-xl"
                                >
                                    {Object.entries(SCOPE_LABELS).map(([k, v]) => (
                                        <option key={k} value={k}>{v.label}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">نمط الاعتماد</label>
                                <select
                                    value={editingRolePolicy.form.requires_approval}
                                    onChange={(e) => setEditingRolePolicy((p) => ({ ...p, form: { ...p.form, requires_approval: e.target.value } }))}
                                    className="erp-input w-full rounded-xl"
                                >
                                    <option value="always">يتطلب اعتماداً دائماً</option>
                                    <option value="by_rules">حسب قواعد الاعتماد</option>
                                    <option value="never">بدون اعتماد (مباشر)</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">الحد اليومي (اختياري)</label>
                                <input
                                    type="number"
                                    min="1"
                                    value={editingRolePolicy.form.daily_quota ?? ''}
                                    onChange={(e) => setEditingRolePolicy((p) => ({ ...p, form: { ...p.form, daily_quota: e.target.value || null } }))}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">أقصى عدد مستلمين بدون اعتماد</label>
                                <input
                                    type="number"
                                    min="0"
                                    value={editingRolePolicy.form.max_recipients_without_approval ?? ''}
                                    onChange={(e) => setEditingRolePolicy((p) => ({ ...p, form: { ...p.form, max_recipients_without_approval: e.target.value === '' ? null : Number(e.target.value) } }))}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">أنواع الاستهداف المسموحة</label>
                            <div className="flex flex-wrap gap-2">
                                {TARGET_TYPES.map((t) => {
                                    const active = (editingRolePolicy.form.allowed_target_types || []).includes(t.key);
                                    return (
                                        <button
                                            key={t.key}
                                            type="button"
                                            onClick={() => setEditingRolePolicy((p) => ({
                                                ...p,
                                                form: { ...p.form, allowed_target_types: toggleArrayItem(p.form.allowed_target_types, t.key) },
                                            }))}
                                            className={`px-3 py-1.5 rounded-xl text-xs font-bold border ${active ? 'bg-primary-600 text-white border-primary-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                                        >
                                            {t.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">القنوات المسموحة</label>
                            <div className="flex flex-wrap gap-2">
                                {CHANNELS.map((c) => {
                                    const active = (editingRolePolicy.form.allowed_channels || []).includes(c.key);
                                    return (
                                        <button
                                            key={c.key}
                                            type="button"
                                            onClick={() => setEditingRolePolicy((p) => ({
                                                ...p,
                                                form: { ...p.form, allowed_channels: toggleArrayItem(p.form.allowed_channels, c.key) },
                                            }))}
                                            className={`px-3 py-1.5 rounded-xl text-xs font-bold border ${active ? 'bg-primary-600 text-white border-primary-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                                        >
                                            {c.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">مستويات الأهمية المسموحة</label>
                            <div className="flex flex-wrap gap-2">
                                {TYPES.map((t) => {
                                    const active = (editingRolePolicy.form.allowed_types || []).includes(t.key);
                                    return (
                                        <button
                                            key={t.key}
                                            type="button"
                                            onClick={() => setEditingRolePolicy((p) => ({
                                                ...p,
                                                form: { ...p.form, allowed_types: toggleArrayItem(p.form.allowed_types, t.key) },
                                            }))}
                                            className={`px-3 py-1.5 rounded-xl text-xs font-bold border ${active ? 'bg-primary-600 text-white border-primary-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                                        >
                                            {t.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" onClick={() => setEditingRolePolicy(null)} className="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold">
                                إلغاء
                            </button>
                            <button type="submit" className="px-5 py-2 rounded-xl bg-primary-600 text-white text-xs font-extrabold">
                                حفظ السياسة
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            {/* Rule Builder Modal */}
            <Modal show={Boolean(editingRule)} onClose={() => setEditingRule(null)} maxWidth="2xl">
                {editingRule && (
                    <form onSubmit={saveRule} className="p-6 space-y-4 max-h-[85vh] overflow-y-auto bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <div className="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                            <h3 className="text-lg font-black">
                                {editingRule.id ? 'تعديل قاعدة الاعتماد' : 'إنشاء قاعدة اعتماد جديدة'}
                            </h3>
                            <button type="button" onClick={() => setEditingRule(null)} className="p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500">
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div className="sm:col-span-2">
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">اسم القاعدة *</label>
                                <input
                                    type="text"
                                    required
                                    value={editingRule.name}
                                    onChange={(e) => setEditingRule((r) => ({ ...r, name: e.target.value }))}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">الأولوية</label>
                                <input
                                    type="number"
                                    required
                                    min="1"
                                    value={editingRule.priority}
                                    onChange={(e) => setEditingRule((r) => ({ ...r, priority: Number(e.target.value) }))}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">نطاق الفرع</label>
                                <select
                                    value={editingRule.branch_id}
                                    onChange={(e) => setEditingRule((r) => ({ ...r, branch_id: e.target.value }))}
                                    className="erp-input w-full rounded-xl"
                                >
                                    <option value="">جميع الفروع</option>
                                    {branches.map((b) => (
                                        <option key={b.id} value={b.id}>{b.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">حد أدنى للمستلمين (اختياري)</label>
                                <input
                                    type="number"
                                    min="1"
                                    value={editingRule.conditions?.min_recipients || ''}
                                    onChange={(e) => setEditingRule((r) => ({
                                        ...r,
                                        conditions: { ...r.conditions, min_recipients: e.target.value },
                                    }))}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">أدوار المرسل (اتركها فارغة للجميع)</label>
                            <div className="flex flex-wrap gap-1.5">
                                {roles.map((role) => {
                                    const active = (editingRule.conditions?.sender_roles || []).includes(role.name);
                                    return (
                                        <button
                                            key={role.id}
                                            type="button"
                                            onClick={() => setEditingRule((r) => ({
                                                ...r,
                                                conditions: { ...r.conditions, sender_roles: toggleArrayItem(r.conditions?.sender_roles, role.name) },
                                            }))}
                                            className={`px-2.5 py-1 rounded-lg text-xs font-bold border ${active ? 'bg-primary-600 text-white border-primary-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'}`}
                                        >
                                            {role.name}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="space-y-3 border-t border-slate-100 dark:border-slate-800 pt-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-black text-slate-700 dark:text-slate-300">سلسلة مراحل الاعتماد</span>
                                <button
                                    type="button"
                                    onClick={() => setEditingRule((r) => ({
                                        ...r,
                                        steps: [
                                            ...(r.steps || []),
                                            {
                                                title: `اعتماد المرحلة ${(r.steps?.length || 0) + 1}`,
                                                approver_type: 'role',
                                                approver_value: 'مدير الفرع',
                                                decision_mode: 'any',
                                                sla_hours: 24,
                                                timeout_action: 'escalate',
                                                escalate_to_type: 'role',
                                                escalate_to_value: 'رئيس مجلس الإدارة',
                                            },
                                        ],
                                    }))}
                                    className="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 text-xs font-extrabold"
                                >
                                    + إضافة مستوى
                                </button>
                            </div>

                            {(editingRule.steps || []).map((st, idx) => (
                                <div key={idx} className="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 space-y-2">
                                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-2 items-end">
                                        <div>
                                            <label className="text-[11px] font-bold text-slate-500">المستوى {idx + 1}</label>
                                            <input
                                                type="text"
                                                value={st.title || ''}
                                                onChange={(e) => {
                                                    const steps = [...editingRule.steps];
                                                    steps[idx] = { ...steps[idx], title: e.target.value };
                                                    setEditingRule((r) => ({ ...r, steps }));
                                                }}
                                                placeholder="عنوان المرحلة"
                                                className="erp-input w-full text-xs rounded-xl"
                                            />
                                        </div>
                                        <div>
                                            <label className="text-[11px] font-bold text-slate-500">نوع المعتمِد</label>
                                            <select
                                                value={st.approver_type}
                                                onChange={(e) => {
                                                    const steps = [...editingRule.steps];
                                                    steps[idx] = { ...steps[idx], approver_type: e.target.value };
                                                    setEditingRule((r) => ({ ...r, steps }));
                                                }}
                                                className="erp-input w-full text-xs rounded-xl"
                                            >
                                                <option value="role">دور وظيفي</option>
                                                <option value="permission">صلاحية</option>
                                                <option value="user">مستخدم محدد</option>
                                                <option value="direct_manager">المدير المباشر</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label className="text-[11px] font-bold text-slate-500">القيمة</label>
                                            {st.approver_type === 'role' ? (
                                                <select
                                                    value={st.approver_value || ''}
                                                    onChange={(e) => {
                                                        const steps = [...editingRule.steps];
                                                        steps[idx] = { ...steps[idx], approver_value: e.target.value };
                                                        setEditingRule((r) => ({ ...r, steps }));
                                                    }}
                                                    className="erp-input w-full text-xs rounded-xl"
                                                >
                                                    {roles.map((ro) => (
                                                        <option key={ro.id} value={ro.name}>{ro.name}</option>
                                                    ))}
                                                </select>
                                            ) : st.approver_type === 'permission' ? (
                                                <select
                                                    value={st.approver_value || ''}
                                                    onChange={(e) => {
                                                        const steps = [...editingRule.steps];
                                                        steps[idx] = { ...steps[idx], approver_value: e.target.value };
                                                        setEditingRule((r) => ({ ...r, steps }));
                                                    }}
                                                    className="erp-input w-full text-xs rounded-xl"
                                                >
                                                    {permissionsList.map((perm) => (
                                                        <option key={perm.name} value={perm.name}>{perm.name}</option>
                                                    ))}
                                                </select>
                                            ) : st.approver_type === 'user' ? (
                                                <select
                                                    value={st.approver_value || ''}
                                                    onChange={(e) => {
                                                        const steps = [...editingRule.steps];
                                                        steps[idx] = { ...steps[idx], approver_value: e.target.value };
                                                        setEditingRule((r) => ({ ...r, steps }));
                                                    }}
                                                    className="erp-input w-full text-xs rounded-xl"
                                                >
                                                    <option value="">-- اختر --</option>
                                                    {users.map((u) => (
                                                        <option key={u.id} value={String(u.id)}>{u.name}</option>
                                                    ))}
                                                </select>
                                            ) : (
                                                <input type="text" disabled value="تلقائي" className="erp-input w-full text-xs rounded-xl opacity-60" />
                                            )}
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <input
                                                type="number"
                                                min="1"
                                                value={st.sla_hours || ''}
                                                onChange={(e) => {
                                                    const steps = [...editingRule.steps];
                                                    steps[idx] = { ...steps[idx], sla_hours: e.target.value ? Number(e.target.value) : null };
                                                    setEditingRule((r) => ({ ...r, steps }));
                                                }}
                                                placeholder="SLA س"
                                                className="erp-input w-20 text-xs rounded-xl"
                                            />
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const steps = editingRule.steps.filter((_, i) => i !== idx);
                                                    setEditingRule((r) => ({ ...r, steps }));
                                                }}
                                                className="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-600"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                                        <div>
                                            <label className="text-[11px] font-bold text-slate-500">إجراء انتهاء مهلة SLA</label>
                                            <select
                                                value={st.timeout_action || 'escalate'}
                                                onChange={(e) => {
                                                    const steps = [...editingRule.steps];
                                                    steps[idx] = { ...steps[idx], timeout_action: e.target.value };
                                                    setEditingRule((r) => ({ ...r, steps }));
                                                }}
                                                className="erp-input w-full text-xs rounded-xl"
                                            >
                                                {Object.entries(TIMEOUT_LABELS).map(([k, v]) => (
                                                    <option key={k} value={k}>{v}</option>
                                                ))}
                                            </select>
                                        </div>
                                        {(st.timeout_action || 'escalate') === 'escalate' && (
                                            <div>
                                                <label className="text-[11px] font-bold text-slate-500">التصعيد إلى دور</label>
                                                <select
                                                    value={st.escalate_to_value || 'رئيس مجلس الإدارة'}
                                                    onChange={(e) => {
                                                        const steps = [...editingRule.steps];
                                                        steps[idx] = { ...steps[idx], escalate_to_type: 'role', escalate_to_value: e.target.value };
                                                        setEditingRule((r) => ({ ...r, steps }));
                                                    }}
                                                    className="erp-input w-full text-xs rounded-xl"
                                                >
                                                    {roles.map((ro) => (
                                                        <option key={ro.id} value={ro.name}>{ro.name}</option>
                                                    ))}
                                                </select>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" onClick={() => setEditingRule(null)} className="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold">
                                إلغاء
                            </button>
                            <button type="submit" className="px-5 py-2 rounded-xl bg-primary-600 text-white text-xs font-extrabold">
                                حفظ القاعدة
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            {/* Template Modal */}
            <Modal show={Boolean(editingTemplate)} onClose={() => setEditingTemplate(null)} maxWidth="lg">
                {editingTemplate && (
                    <form onSubmit={saveTemplate} className="p-6 space-y-4 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <div className="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                            <h3 className="text-lg font-black">
                                {editingTemplate.id ? 'تعديل القالب' : 'إضافة قالب إشعار'}
                            </h3>
                            <button type="button" onClick={() => setEditingTemplate(null)} className="p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">اسم القالب *</label>
                                <input
                                    type="text"
                                    required
                                    value={editingTemplate.name}
                                    onChange={(e) => setEditingTemplate((t) => ({ ...t, name: e.target.value }))}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">التصنيف</label>
                                <select
                                    value={editingTemplate.type}
                                    onChange={(e) => setEditingTemplate((t) => ({ ...t, type: e.target.value }))}
                                    className="erp-input w-full rounded-xl"
                                >
                                    <option value="general">عادي</option>
                                    <option value="important">هام</option>
                                    <option value="warning">تحذيري</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">عنوان الإشعار *</label>
                            <input
                                type="text"
                                required
                                value={editingTemplate.title}
                                onChange={(e) => setEditingTemplate((t) => ({ ...t, title: e.target.value }))}
                                className="erp-input w-full rounded-xl"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">نص القالب *</label>
                            <textarea
                                rows={4}
                                required
                                value={editingTemplate.message}
                                onChange={(e) => setEditingTemplate((t) => ({ ...t, message: e.target.value }))}
                                className="erp-input w-full rounded-xl"
                            />
                        </div>
                        <div className="flex flex-wrap gap-4 text-xs font-bold text-slate-700 dark:text-slate-300">
                            <label className="flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={Boolean(editingTemplate.is_pre_approved)}
                                    onChange={(e) => setEditingTemplate((t) => ({ ...t, is_pre_approved: e.target.checked }))}
                                    className="rounded border-slate-300 text-primary-600"
                                />
                                <span>معتمد مسبقاً (يتجاوز مسار الاعتماد)</span>
                            </label>
                            <label className="flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={Boolean(editingTemplate.lock_content)}
                                    onChange={(e) => setEditingTemplate((t) => ({ ...t, lock_content: e.target.checked }))}
                                    className="rounded border-slate-300 text-primary-600"
                                />
                                <span>قفل تعديل النص</span>
                            </label>
                        </div>
                        <div className="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" onClick={() => setEditingTemplate(null)} className="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold">
                                إلغاء
                            </button>
                            <button type="submit" className="px-5 py-2 rounded-xl bg-primary-600 text-white text-xs font-extrabold">
                                حفظ القالب
                            </button>
                        </div>
                    </form>
                )}
            </Modal>
        </AdminLayout>
    );
}
