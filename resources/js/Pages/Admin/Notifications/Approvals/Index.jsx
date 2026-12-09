import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import NotificationHubHeader from '@/Components/Notifications/NotificationHubHeader';
import Modal from '@/Components/Modal';
import {
    AlertTriangle,
    Battery,
    Bell,
    Check,
    CheckCircle,
    Clock,
    Mail,
    MessageSquare,
    Pencil,
    RotateCcw,
    ShieldCheck,
    Signal,
    Smartphone,
    UserCheck,
    Users,
    Wifi,
    X,
    XCircle,
} from 'lucide-react';

const CHANNEL_TAGS = [
    { key: 'in_app', label: 'داخلي', icon: Bell },
    { key: 'firebase', label: 'جوال', icon: Smartphone },
    { key: 'email', label: 'بريد', icon: Mail },
    { key: 'whatsapp', label: 'واتساب', icon: MessageSquare },
];

export default function ApprovalsIndex({
    tab: initialTab = 'pending',
    counts = {},
    pendingItems = [],
    overdueItems = [],
    approvedItems = [],
    rejectedItems = [],
    myDelegations = [],
    delegatedToMe = [],
    canDelegate = false,
    branchUsers = [],
}) {
    const [activeTab, setActiveTab] = useState(initialTab);
    const [selectedIds, setSelectedIds] = useState([]);
    const [actionModal, setActionModal] = useState(null);
    const [actionInput, setActionInput] = useState('');
    const [editTitle, setEditTitle] = useState('');
    const [editMessage, setEditMessage] = useState('');
    const [showDelegationModal, setShowDelegationModal] = useState(false);

    const delegationForm = useForm({
        delegate_id: '',
        starts_at: '',
        ends_at: '',
        reason: '',
    });

    const currentList =
        activeTab === 'overdue'
            ? overdueItems
            : activeTab === 'approved'
            ? approvedItems
            : activeTab === 'rejected'
            ? rejectedItems
            : pendingItems;

    const isActionableTab = activeTab === 'pending' || activeTab === 'overdue';

    const toggleSelect = (id) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]));
    };

    const toggleSelectAll = () => {
        if (selectedIds.length === currentList.length) {
            setSelectedIds([]);
        } else {
            setSelectedIds(currentList.map((s) => s.id));
        }
    };

    const handleBulkApprove = () => {
        if (selectedIds.length === 0) return;
        router.post(
            route('admin.notifications.approvals.bulk-approve'),
            { step_ids: selectedIds },
            { onSuccess: () => setSelectedIds([]) }
        );
    };

    const openActionModal = (type, step) => {
        setActionModal({ type, step });
        setActionInput('');
        if (type === 'edit') {
            setEditTitle(step.campaign?.title || '');
            setEditMessage(step.campaign?.message || '');
        }
    };

    const submitAction = (e) => {
        e.preventDefault();
        if (!actionModal) return;
        const { type, step } = actionModal;

        if (type === 'approve') {
            router.post(route('admin.notifications.approvals.approve', step.id), { comment: actionInput }, { onSuccess: () => setActionModal(null) });
        } else if (type === 'reject') {
            router.post(route('admin.notifications.approvals.reject', step.id), { reason: actionInput }, { onSuccess: () => setActionModal(null) });
        } else if (type === 'return') {
            router.post(route('admin.notifications.approvals.return', step.id), { comment: actionInput }, { onSuccess: () => setActionModal(null) });
        } else if (type === 'edit') {
            router.post(
                route('admin.notifications.approvals.edit-content', step.id),
                { title: editTitle, message: editMessage },
                { onSuccess: () => setActionModal(null) }
            );
        }
    };

    const submitDelegation = (e) => {
        e.preventDefault();
        delegationForm.post(route('admin.notifications.approvals.delegations.store'), {
            onSuccess: () => {
                setShowDelegationModal(false);
                delegationForm.reset();
            },
        });
    };

    const tabs = [
        { key: 'pending', label: 'بانتظاري', count: counts.pending || 0 },
        { key: 'overdue', label: 'متأخرة (SLA)', count: counts.overdue || 0 },
        { key: 'approved', label: 'اعتمدتها', count: counts.approved || 0 },
        { key: 'rejected', label: 'رفضتها / أعدتها', count: counts.rejected || 0 },
    ];

    return (
        <AdminLayout activeMenu="صندوق الاعتمادات">
            <Head title="صندوق اعتمادات الإشعارات" />

            <div className="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6">
                <NotificationHubHeader
                    title="صندوق اعتمادات الإشعارات"
                    subtitle="مراجعة طلبات الإشعارات المعلّقة، التحقق من صياغتها ومستلميها، واتخاذ القرار الفوري."
                    icon={ShieldCheck}
                    activeKey="approvals"
                    actions={
                        canDelegate && (
                            <button
                                type="button"
                                onClick={() => setShowDelegationModal(true)}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-extrabold bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 hover:bg-indigo-100 transition"
                            >
                                <UserCheck className="w-4 h-4" />
                                <span>تفويض الصلاحية</span>
                            </button>
                        )
                    }
                />

                {/* 4 Metric Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">طلبات بانتظار قرارك</div>
                        <div className="text-3xl font-black mt-1.5">{counts.pending || 0}</div>
                        <Clock className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-rose-500 to-red-700 text-white shadow-md">
                        <div className="flex items-center gap-2 text-xs font-bold text-white/85">
                            {(counts.overdue || 0) > 0 && <span className="w-2 h-2 rounded-full bg-white animate-ping" />}
                            <span>متأخرة عن مهلة SLA</span>
                        </div>
                        <div className="text-3xl font-black mt-1.5">{counts.overdue || 0}</div>
                        <AlertTriangle className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-emerald-500 to-primary-700 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">اعتمدتها</div>
                        <div className="text-3xl font-black mt-1.5">{counts.approved || 0}</div>
                        <CheckCircle className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                    <div className="relative overflow-hidden rounded-2xl p-5 bg-gradient-to-br from-slate-600 to-slate-800 text-white shadow-md">
                        <div className="text-xs font-bold text-white/80">رفضتها أو أعدتها</div>
                        <div className="text-3xl font-black mt-1.5">{counts.rejected || 0}</div>
                        <RotateCcw className="w-12 h-12 text-white/15 absolute left-3 bottom-2" />
                    </div>
                </div>

                {/* Delegations Notice */}
                {(delegatedToMe.length > 0 || myDelegations.some((d) => d.is_active)) && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {delegatedToMe.length > 0 && (
                            <div className="p-4 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 text-indigo-900 dark:text-indigo-200 text-xs space-y-1.5">
                                <div className="font-black flex items-center gap-1.5">
                                    <UserCheck className="w-4 h-4" /> تفويضات فعالة مُسندة إليك
                                </div>
                                {delegatedToMe.map((d) => (
                                    <div key={d.id}>• نيابة عن <strong>{d.delegator?.name}</strong> حتى {new Date(d.ends_at).toLocaleString('ar-EG')}</div>
                                ))}
                            </div>
                        )}
                        {myDelegations.some((d) => d.is_active) && (
                            <div className="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-xs space-y-1.5">
                                <div className="font-black">تفويضاتك الحالية الصادرة للغير</div>
                                {myDelegations.filter((d) => d.is_active).map((d) => (
                                    <div key={d.id} className="flex items-center justify-between gap-2">
                                        <span>إلى: <strong>{d.delegate?.name}</strong> (حتى {new Date(d.ends_at).toLocaleDateString('ar-EG')})</span>
                                        <button
                                            type="button"
                                            onClick={() => router.post(route('admin.notifications.approvals.delegations.revoke', d.id))}
                                            className="px-2.5 py-0.5 rounded-lg bg-rose-100 dark:bg-rose-900/50 text-rose-700 dark:text-rose-300 font-bold hover:bg-rose-200"
                                        >
                                            إلغاء
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* Tabs & Bulk Toolbar */}
                <div className="bg-white dark:bg-slate-900 p-3 rounded-[1.5rem] border border-slate-200/80 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 shadow-sm">
                    <div className="flex flex-wrap gap-1.5">
                        {tabs.map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => {
                                    setActiveTab(t.key);
                                    setSelectedIds([]);
                                }}
                                className={`px-4 py-2 rounded-xl text-xs font-extrabold flex items-center gap-2 transition ${
                                    activeTab === t.key
                                        ? 'bg-primary-600 text-white shadow-sm'
                                        : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                }`}
                            >
                                <span>{t.label}</span>
                                <span className={`px-2 py-0.5 rounded-full text-[10px] ${
                                    activeTab === t.key ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
                                }`}>
                                    {t.count}
                                </span>
                            </button>
                        ))}
                    </div>

                    {isActionableTab && currentList.length > 0 && (
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={toggleSelectAll}
                                className="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200"
                            >
                                {selectedIds.length === currentList.length ? 'إلغاء التحديد' : 'تحديد الكل'}
                            </button>
                            {selectedIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={handleBulkApprove}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm"
                                >
                                    <CheckCircle className="w-4 h-4" />
                                    <span>اعتماد المحدد ({selectedIds.length})</span>
                                </button>
                            )}
                        </div>
                    )}
                </div>

                {/* Request Cards */}
                <div className="space-y-4">
                    {currentList.map((step) => {
                        const c = step.campaign || {};
                        const checked = selectedIds.includes(step.id);
                        const creatorInitial = (c.creator?.name || 'م').trim().slice(0, 1);

                        return (
                            <div
                                key={step.id}
                                className={`relative overflow-hidden bg-white dark:bg-slate-900 rounded-[1.5rem] border p-5 sm:p-6 shadow-sm transition-all ${
                                    checked
                                        ? 'border-primary-500 ring-2 ring-primary-500/20'
                                        : 'border-slate-200/80 dark:border-slate-800 hover:shadow-md'
                                }`}
                            >
                                <div className={`absolute top-0 right-0 bottom-0 w-1.5 ${step.is_overdue ? 'bg-rose-500' : 'bg-primary-500'}`} />

                                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pr-2">
                                    <div className="flex items-start gap-3.5 flex-1 min-w-0">
                                        {isActionableTab && (
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                onChange={() => toggleSelect(step.id)}
                                                className="mt-2 w-4 h-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500"
                                            />
                                        )}

                                        <div className="space-y-3 flex-1 min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="px-2.5 py-1 rounded-lg bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800 text-xs font-extrabold">
                                                    المرحلة {step.step_order}: {step.title || step.approver_value}
                                                </span>
                                                {step.is_overdue && (
                                                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-600 text-white text-xs font-extrabold">
                                                        <Clock className="w-3 h-3" /> متأخر عن SLA
                                                    </span>
                                                )}
                                                {step.on_behalf_of_name && (
                                                    <span className="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-xs font-bold">
                                                        مفوّض نيابة عن: {step.on_behalf_of_name}
                                                    </span>
                                                )}
                                                {step.executive_override && (
                                                    <span className="px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-xs font-bold">
                                                        صلاحية تنفيذية عليا
                                                    </span>
                                                )}
                                            </div>

                                            <div>
                                                <h3 className="text-base sm:text-lg font-black text-slate-900 dark:text-white">{c.title}</h3>
                                                <p className="text-sm text-slate-600 dark:text-slate-300 mt-1 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 leading-relaxed line-clamp-3">
                                                    {c.message}
                                                </p>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-4 text-xs text-slate-500 dark:text-slate-400">
                                                <div className="flex items-center gap-2">
                                                    <div className="w-7 h-7 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-700 dark:text-primary-300 font-black flex items-center justify-center">
                                                        {creatorInitial}
                                                    </div>
                                                    <span>
                                                        <strong className="text-slate-800 dark:text-slate-200">{c.creator?.name}</strong>
                                                        <span className="opacity-75"> ({c.creator?.role?.name || '—'})</span>
                                                    </span>
                                                </div>
                                                {c.branch?.name && <span>الفرع: <strong>{c.branch.name}</strong></span>}
                                                <span className="inline-flex items-center gap-1 font-bold text-slate-700 dark:text-slate-300">
                                                    <Users className="w-3.5 h-3.5 text-primary-600" />
                                                    {c.estimated_recipients} مستلم
                                                </span>
                                                {step.due_at && (
                                                    <span className={step.is_overdue ? 'text-rose-600 font-bold' : ''}>
                                                        SLA: {new Date(step.due_at).toLocaleString('ar-EG')}
                                                    </span>
                                                )}
                                                <div className="flex items-center gap-1">
                                                    {CHANNEL_TAGS.filter((ch) => c.channels?.[ch.key]).map((ch) => {
                                                        const CIcon = ch.icon;
                                                        return (
                                                            <span key={ch.key} className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">
                                                                <CIcon className="w-3 h-3" /> {ch.label}
                                                            </span>
                                                        );
                                                    })}
                                                </div>
                                            </div>

                                            {step.comment && !isActionableTab && (
                                                <div className="text-xs text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700">
                                                    ملاحظتك: <strong>{step.comment}</strong>
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                                        <button
                                            type="button"
                                            onClick={() => openActionModal('preview', step)}
                                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                                        >
                                            <Smartphone className="w-3.5 h-3.5" />
                                            <span>معاينة</span>
                                        </button>

                                        {isActionableTab && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() => openActionModal('edit', step)}
                                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 hover:bg-sky-100 transition"
                                                >
                                                    <Pencil className="w-3.5 h-3.5" />
                                                    <span>تعديل</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openActionModal('return', step)}
                                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 hover:bg-amber-100 transition"
                                                >
                                                    <RotateCcw className="w-3.5 h-3.5" />
                                                    <span>إعادة</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openActionModal('reject', step)}
                                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 hover:bg-rose-100 transition"
                                                >
                                                    <XCircle className="w-3.5 h-3.5" />
                                                    <span>رفض</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openActionModal('approve', step)}
                                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm transition"
                                                >
                                                    <Check className="w-3.5 h-3.5" />
                                                    <span>اعتماد</span>
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })}

                    {currentList.length === 0 && (
                        <div className="bg-white dark:bg-slate-900 rounded-[2rem] border border-dashed border-slate-300 dark:border-slate-700 p-14 text-center space-y-2">
                            <div className="w-16 h-16 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto">
                                <ShieldCheck className="w-8 h-8" />
                            </div>
                            <h3 className="text-base font-black text-slate-800 dark:text-white">صندوقك نظيف</h3>
                            <p className="text-xs text-slate-500 dark:text-slate-400">لا توجد طلبات في هذا التبويب حالياً.</p>
                        </div>
                    )}
                </div>
            </div>

            {/* Action / Preview Modal */}
            <Modal show={Boolean(actionModal)} onClose={() => setActionModal(null)} maxWidth="lg">
                {actionModal && actionModal.type === 'preview' && (
                    <div className="p-6 space-y-4 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <div className="flex items-center justify-between">
                            <h3 className="text-lg font-black">معاينة الإشعار على الجوال</h3>
                            <button onClick={() => setActionModal(null)} className="p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="bg-slate-950 text-white rounded-[2rem] p-5 border-4 border-slate-800 space-y-4">
                            <div className="flex items-center justify-between text-[11px] text-slate-400">
                                <span>9:41</span>
                                <div className="flex items-center gap-1.5">
                                    <Signal className="w-3 h-3" />
                                    <Wifi className="w-3 h-3" />
                                    <Battery className="w-3.5 h-3.5" />
                                </div>
                            </div>
                            <div className="bg-white/10 rounded-2xl p-4 space-y-2 border border-white/15">
                                <div className="flex items-center gap-2 text-xs text-primary-300 font-extrabold">
                                    <Bell className="w-4 h-4" /> المنظومة المدرسية الذكية
                                </div>
                                <div className="text-base font-black">{actionModal.step.campaign?.title}</div>
                                <div className="text-sm text-slate-200 whitespace-pre-line leading-relaxed">{actionModal.step.campaign?.message}</div>
                            </div>
                        </div>
                    </div>
                )}

                {actionModal && actionModal.type !== 'preview' && (
                    <form onSubmit={submitAction} className="p-6 space-y-4 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                        <h3 className="text-lg font-black">
                            {actionModal.type === 'approve' && 'تأكيد اعتماد الإشعار'}
                            {actionModal.type === 'reject' && 'رفض طلب الإشعار'}
                            {actionModal.type === 'return' && 'إعادة الإشعار للتعديل'}
                            {actionModal.type === 'edit' && 'تعديل نص الإشعار من قِبل المعتمِد'}
                        </h3>

                        {actionModal.type === 'edit' ? (
                            <div className="space-y-3">
                                <input
                                    type="text"
                                    required
                                    value={editTitle}
                                    onChange={(e) => setEditTitle(e.target.value)}
                                    className="erp-input w-full rounded-xl"
                                />
                                <textarea
                                    rows={4}
                                    required
                                    value={editMessage}
                                    onChange={(e) => setEditMessage(e.target.value)}
                                    className="erp-input w-full rounded-xl"
                                />
                            </div>
                        ) : (
                            <textarea
                                rows={3}
                                required={actionModal.type !== 'approve'}
                                value={actionInput}
                                onChange={(e) => setActionInput(e.target.value)}
                                placeholder={
                                    actionModal.type === 'approve'
                                        ? 'ملاحظات اختيارية...'
                                        : actionModal.type === 'reject'
                                        ? 'اذكر سبب الرفض (إلزامي)...'
                                        : 'وضح التعديلات المطلوبة (إلزامي)...'
                                }
                                className="erp-input w-full rounded-xl"
                            />
                        )}

                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setActionModal(null)} className="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold">
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                className={`px-5 py-2 rounded-xl text-white text-xs font-extrabold ${
                                    actionModal.type === 'reject' ? 'bg-rose-600' : actionModal.type === 'return' ? 'bg-amber-600' : 'bg-emerald-600'
                                }`}
                            >
                                تنفيذ القرار
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            {/* Delegation Modal */}
            <Modal show={showDelegationModal} onClose={() => setShowDelegationModal(false)} maxWidth="md">
                <form onSubmit={submitDelegation} className="p-6 space-y-4 bg-white dark:bg-slate-900 text-slate-900 dark:text-white" dir="rtl">
                    <h3 className="text-lg font-black">تفويض صلاحية الاعتماد مؤقتاً</h3>
                    <div>
                        <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">المستخدم المفوّض</label>
                        <select
                            required
                            value={delegationForm.data.delegate_id}
                            onChange={(e) => delegationForm.setData('delegate_id', e.target.value)}
                            className="erp-input w-full rounded-xl"
                        >
                            <option value="">-- اختر المستخدم --</option>
                            {branchUsers.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name} {u.role?.name ? `(${u.role.name})` : ''}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">من</label>
                            <input
                                type="datetime-local"
                                required
                                value={delegationForm.data.starts_at}
                                onChange={(e) => delegationForm.setData('starts_at', e.target.value)}
                                className="erp-input w-full rounded-xl"
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">إلى</label>
                            <input
                                type="datetime-local"
                                required
                                value={delegationForm.data.ends_at}
                                onChange={(e) => delegationForm.setData('ends_at', e.target.value)}
                                className="erp-input w-full rounded-xl"
                            />
                        </div>
                    </div>
                    <div>
                        <label className="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">السبب (اختياري)</label>
                        <input
                            type="text"
                            value={delegationForm.data.reason}
                            onChange={(e) => delegationForm.setData('reason', e.target.value)}
                            className="erp-input w-full rounded-xl"
                        />
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => setShowDelegationModal(false)} className="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold">
                            إلغاء
                        </button>
                        <button type="submit" disabled={delegationForm.processing} className="px-5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-extrabold">
                            حفظ التفويض
                        </button>
                    </div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
