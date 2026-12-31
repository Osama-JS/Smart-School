import React, { useState, useEffect, useCallback } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2, XCircle, ClipboardList, Calendar, Star, BookOpen,
    FileText, Building2, Filter, Loader2, X, ExternalLink, ShieldCheck,
    Search, CheckSquare, Square, ChevronRight, ChevronLeft, Layers,
    Percent, History, Eye, Paperclip, Clock, RotateCcw, AlertCircle
} from 'lucide-react';

const HISTORY_TYPE_OPTIONS = [
    { value: 'all', label: 'جميع الأنواع' },
    { value: 'employee_requests', label: 'طلبات الموظفين' },
    { value: 'leaves', label: 'الإجازات' },
    { value: 'employee_appraisals', label: 'التقييمات النهائية' },
    { value: 'study_plans', label: 'الخطط الدراسية' },
    { value: 'reports', label: 'التقارير والمجالس' },
    { value: 'student_discounts', label: 'الخصومات والمنح المالية' },
];

const HISTORY_DECISION_OPTIONS = [
    { value: 'all', label: 'جميع القرارات' },
    { value: 'approve', label: 'اعتماد' },
    { value: 'reject', label: 'رفض / إعادة' },
];

function statusBadgeClass(status) {
    if (status === 'approved' || status === 'completed') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800';
    }
    if (status === 'rejected' || status === 'returned') {
        return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800';
    }
    return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300';
}

function ApprovalDetailsDrawer({ target, onClose, onRequestDecision }) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [details, setDetails] = useState(null);

    const loadDetails = useCallback(() => {
        if (!target?.itemType || !target?.itemId) return;
        setLoading(true);
        setError(null);
        window.axios
            .get(route('executive.approvals.details', { itemType: target.itemType, itemId: target.itemId }))
            .then((res) => {
                setDetails(res.data);
            })
            .catch((err) => {
                const msg = err?.response?.data?.message || 'تعذّر تحميل تفاصيل المعاملة. يرجى المحاولة مرة أخرى.';
                setError(msg);
            })
            .finally(() => setLoading(false));
    }, [target?.itemType, target?.itemId]);

    useEffect(() => {
        if (!target) {
            setDetails(null);
            setError(null);
            return;
        }
        loadDetails();
    }, [target, loadDetails]);

    if (!target) return null;

    const workflowSteps = details?.sections?.workflow_steps || [];
    const kpiScores = details?.sections?.kpi_scores || [];
    const narrative = details?.sections?.narrative || [];
    const reportFields = details?.sections?.report_fields || [];
    const metaRows = details?.meta_rows || [];
    const attachments = details?.attachments || [];

    return (
        <div className="fixed inset-0 z-50 flex justify-end" dir="rtl">
            <div
                className="absolute inset-0 bg-slate-900/40"
                onClick={onClose}
            />
            <aside className="relative z-10 w-full max-w-xl bg-white dark:bg-slate-900 h-full border-r border-slate-200 dark:border-slate-700/80 flex flex-col">
                {/* Drawer Header */}
                <div className="px-5 py-4 border-b border-slate-200 dark:border-slate-700/80 flex items-start justify-between gap-3 bg-slate-50 dark:bg-slate-800/40">
                    <div className="min-w-0 space-y-1">
                        <div className="flex items-center gap-2 flex-wrap">
                            <h2 className="text-base font-bold text-slate-900 dark:text-white truncate">
                                {details?.title || target.fallbackTitle || 'تفاصيل المعاملة'}
                            </h2>
                            {details?.status_label && (
                                <span className={`inline-flex items-center px-2 py-0.5 rounded border text-[11px] font-bold ${statusBadgeClass(details.status)}`}>
                                    {details.status_label}
                                </span>
                            )}
                        </div>
                        {details && (
                            <div className="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-2 flex-wrap">
                                <span className="font-bold text-slate-700 dark:text-slate-200">{details.person_name}</span>
                                {details.person_meta && <span>• {details.person_meta}</span>}
                                <span>•</span>
                                <span className="inline-flex items-center gap-1">
                                    <Building2 size={12} />
                                    {details.branch_name}
                                </span>
                            </div>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="إغلاق المعاينة"
                        className="p-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        <X size={16} />
                    </button>
                </div>

                {/* Drawer Body */}
                <div className="flex-1 overflow-y-auto p-5 space-y-5">
                    {loading && (
                        <div className="py-16 flex flex-col items-center justify-center gap-2 text-slate-500 text-xs font-bold">
                            <Loader2 size={24} className="animate-spin text-emerald-600" />
                            <span>جاري تحميل تفاصيل المعاملة...</span>
                        </div>
                    )}

                    {!loading && error && (
                        <div className="p-4 rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 flex items-start gap-3">
                            <AlertCircle size={18} className="text-rose-600 shrink-0 mt-0.5" />
                            <div className="flex-1 space-y-2">
                                <p className="text-xs font-bold text-rose-800 dark:text-rose-200">{error}</p>
                                <button
                                    type="button"
                                    onClick={loadDetails}
                                    className="px-3 py-1.5 rounded-md bg-white dark:bg-slate-900 border border-rose-200 dark:border-rose-700 text-xs font-bold text-rose-700 dark:text-rose-300 hover:bg-rose-50"
                                >
                                    إعادة المحاولة
                                </button>
                            </div>
                        </div>
                    )}

                    {!loading && !error && details && (
                        <>
                            {/* Timestamps */}
                            <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                <Clock size={13} />
                                <span className="tabular-nums">{details.created_at}</span>
                                {details.human_time && <span>({details.human_time})</span>}
                                <span className="mx-1">•</span>
                                <span className="tabular-nums font-bold">#{details.id}</span>
                            </div>

                            {/* Key-value metadata grid */}
                            {metaRows.length > 0 && (
                                <section className="rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="px-4 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-700 dark:text-slate-200">
                                        البيانات الأساسية
                                    </div>
                                    <dl className="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 divide-slate-100 dark:divide-slate-800">
                                        {metaRows.map((row, idx) => (
                                            <div
                                                key={`${row.label}-${idx}`}
                                                className="px-4 py-2.5 border-b border-slate-100 dark:border-slate-800/80"
                                            >
                                                <dt className="text-[11px] font-bold text-slate-500 dark:text-slate-400">{row.label}</dt>
                                                <dd className="text-xs font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums break-words">
                                                    {row.value}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </section>
                            )}

                            {/* Notes */}
                            {details.notes && (
                                <section className="rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 bg-slate-50/50 dark:bg-slate-800/30 space-y-1.5">
                                    <h3 className="text-xs font-bold text-slate-700 dark:text-slate-200">الوصف / الملاحظات</h3>
                                    <p className="text-xs text-slate-700 dark:text-slate-300 leading-relaxed whitespace-pre-line">
                                        {details.notes}
                                    </p>
                                </section>
                            )}

                            {/* Attachments */}
                            {attachments.length > 0 && (
                                <section className="space-y-2">
                                    <h3 className="text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1.5">
                                        <Paperclip size={13} />
                                        المرفقات والروابط
                                    </h3>
                                    <div className="space-y-2">
                                        {attachments.map((att, idx) => (
                                            <a
                                                key={`${att.url}-${idx}`}
                                                href={att.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-md border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold text-slate-800 dark:text-slate-200 transition-colors"
                                            >
                                                <span className="truncate">{att.label}</span>
                                                <ExternalLink size={13} className="text-slate-400 shrink-0" />
                                            </a>
                                        ))}
                                    </div>
                                </section>
                            )}

                            {/* Workflow Steps (Employee Requests) */}
                            {workflowSteps.length > 0 && (
                                <section className="rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="px-4 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-700 dark:text-slate-200">
                                        مسار الاعتمادات السابقة
                                    </div>
                                    <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {workflowSteps.map((step, idx) => (
                                            <div key={idx} className="px-4 py-3 space-y-1">
                                                <div className="flex items-center justify-between gap-2 flex-wrap">
                                                    <div className="text-xs font-bold text-slate-900 dark:text-white">
                                                        {step.stage_label}
                                                        <span className="text-slate-400 font-normal mx-1.5">•</span>
                                                        <span className="text-slate-600 dark:text-slate-300 font-semibold">{step.actor_name}</span>
                                                    </div>
                                                    <span className={`px-2 py-0.5 rounded border text-[11px] font-bold ${statusBadgeClass(step.decision)}`}>
                                                        {step.decision_label}
                                                    </span>
                                                </div>
                                                {step.notes && (
                                                    <p className="text-xs text-slate-600 dark:text-slate-400">{step.notes}</p>
                                                )}
                                                {step.decided_at && (
                                                    <div className="text-[11px] text-slate-400 tabular-nums">{step.decided_at}</div>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}

                            {/* KPI Scores Table (Appraisals) */}
                            {kpiScores.length > 0 && (
                                <section className="rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="px-4 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-700 dark:text-slate-200">
                                        بنود ومعايير التقييم ({kpiScores.length})
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-right text-xs">
                                            <thead className="bg-slate-50 dark:bg-slate-800/40 text-[11px] text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700/80">
                                                <tr>
                                                    <th className="px-3 py-2 font-bold">المعيار</th>
                                                    <th className="px-3 py-2 font-bold text-center">الوزن</th>
                                                    <th className="px-3 py-2 font-bold text-center">الذاتي</th>
                                                    <th className="px-3 py-2 font-bold text-center">المدير</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {kpiScores.map((s, idx) => (
                                                    <tr key={idx}>
                                                        <td className="px-3 py-2">
                                                            <div className="font-bold text-slate-800 dark:text-white">{s.kpi_name}</div>
                                                            {s.manager_note && (
                                                                <div className="text-[11px] text-slate-500 mt-0.5">{s.manager_note}</div>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums text-slate-600 dark:text-slate-300">
                                                            {s.weight ?? '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums text-slate-600 dark:text-slate-300">
                                                            {s.self_score ?? '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-center tabular-nums font-bold text-slate-900 dark:text-white">
                                                            {s.manager_score ?? '—'}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            )}

                            {/* Narrative Comments (Appraisals) */}
                            {narrative.length > 0 && (
                                <section className="rounded-lg border border-slate-200 dark:border-slate-700/80 divide-y divide-slate-100 dark:divide-slate-800">
                                    {narrative.map((n, idx) => (
                                        <div key={idx} className="px-4 py-3 space-y-1">
                                            <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400">{n.label}</div>
                                            <p className="text-xs text-slate-800 dark:text-slate-200 whitespace-pre-line">{n.value}</p>
                                        </div>
                                    ))}
                                </section>
                            )}

                            {/* Report Fields */}
                            {reportFields.length > 0 && (
                                <section className="rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="px-4 py-2 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-700 dark:text-slate-200">
                                        بيانات التقرير المرفوع
                                    </div>
                                    <dl className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {reportFields.map((f, idx) => (
                                            <div key={idx} className="px-4 py-2.5 space-y-0.5">
                                                <dt className="text-[11px] font-bold text-slate-500 dark:text-slate-400">{f.label}</dt>
                                                <dd className="text-xs text-slate-900 dark:text-white whitespace-pre-line break-words">{f.value}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                </section>
                            )}

                            {/* External full view link */}
                            {details.external_url && (
                                <div>
                                    <Link
                                        href={details.external_url}
                                        className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                                    >
                                        <ExternalLink size={13} />
                                        فتح الصفحة الكاملة في النظام
                                    </Link>
                                </div>
                            )}
                        </>
                    )}
                </div>

                {/* Drawer Footer */}
                <div className="px-5 py-3.5 border-t border-slate-200 dark:border-slate-700/80 bg-slate-50 dark:bg-slate-800/40 flex items-center justify-between gap-2">
                    <button
                        type="button"
                        onClick={onClose}
                        className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        إغلاق
                    </button>

                    {target.canDecide && details && (
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => onRequestDecision({
                                    id: details.id,
                                    item_type: details.item_type,
                                    title: details.title,
                                    person_name: details.person_name,
                                    branch_name: details.branch_name,
                                }, 'approve')}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                            >
                                <CheckCircle2 size={14} />
                                اعتماد
                            </button>
                            <button
                                type="button"
                                onClick={() => onRequestDecision({
                                    id: details.id,
                                    item_type: details.item_type,
                                    title: details.title,
                                    person_name: details.person_name,
                                    branch_name: details.branch_name,
                                }, 'reject')}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-xs font-bold transition-colors"
                            >
                                <XCircle size={14} />
                                رفض
                            </button>
                        </div>
                    )}
                </div>
            </aside>
        </div>
    );
}

export default function Approvals({
    branches = [],
    selectedBranch = 'all',
    search = '',
    activeTab = 'requests',
    filters = {},
    paginator = { data: [], current_page: 1, last_page: 1, per_page: 15, total: 0, from: 0, to: 0 },
    counts = {},
}) {
    const [searchInput, setSearchInput] = useState(search || '');
    const [selectedIds, setSelectedIds] = useState([]);
    const [decisionModal, setDecisionModal] = useState(null);
    const [detailsTarget, setDetailsTarget] = useState(null);
    const [notes, setNotes] = useState('');
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        setSearchInput(search || '');
    }, [search]);

    const isHistoryTab = activeTab === 'history';
    const rows = paginator?.data || [];
    const currentPage = paginator?.current_page || 1;
    const lastPage = paginator?.last_page || 1;
    const totalRows = paginator?.total || 0;
    const fromRow = paginator?.from || 0;
    const toRow = paginator?.to || 0;

    const tabs = [
        { id: 'requests', label: 'طلبات الموظفين', count: counts.requests ?? 0, icon: ClipboardList },
        { id: 'leaves', label: 'الإجازات', count: counts.leaves ?? 0, icon: Calendar },
        { id: 'appraisals', label: 'التقييمات النهائية', count: counts.appraisals ?? 0, icon: Star },
        { id: 'study_plans', label: 'الخطط الدراسية', count: counts.study_plans ?? 0, icon: BookOpen },
        { id: 'reports', label: 'التقارير والمجالس', count: counts.reports ?? 0, icon: FileText },
        { id: 'discounts', label: 'الخصومات والمنح المالية', count: counts.discounts ?? 0, icon: Percent },
        { id: 'history', label: 'سجل القرارات السابقة', count: counts.history ?? 0, icon: History },
    ];

    const visitApprovals = (overrides = {}) => {
        const raw = {
            tab: activeTab,
            branch_id: selectedBranch,
            search: searchInput.trim(),
            history_type: filters.history_type || 'all',
            history_decision: filters.history_decision || 'all',
            date_from: filters.date_from || '',
            date_to: filters.date_to || '',
            page: 1,
            ...overrides,
        };

        const params = {};
        if (raw.tab && raw.tab !== 'requests') params.tab = raw.tab;
        if (raw.branch_id && raw.branch_id !== 'all') params.branch_id = raw.branch_id;
        if (raw.search) params.search = raw.search;
        if (raw.page && raw.page > 1) params.page = raw.page;

        if (raw.tab === 'history') {
            if (raw.history_type && raw.history_type !== 'all') params.history_type = raw.history_type;
            if (raw.history_decision && raw.history_decision !== 'all') params.history_decision = raw.history_decision;
            if (raw.date_from) params.date_from = raw.date_from;
            if (raw.date_to) params.date_to = raw.date_to;
        }

        router.get(route('executive.approvals'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const pageIds = rows.map((i) => i.id);
    const allPageSelected = !isHistoryTab && pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

    const handleTabChange = (tabId) => {
        setSelectedIds([]);
        setDetailsTarget(null);
        visitApprovals({ tab: tabId, page: 1 });
    };

    const handleBranchFilter = (branchId) => {
        setSelectedIds([]);
        visitApprovals({ branch_id: branchId, page: 1 });
    };

    const handleServerSearch = (e) => {
        e.preventDefault();
        setSelectedIds([]);
        visitApprovals({ search: searchInput.trim(), page: 1 });
    };

    const handleHistoryFilterChange = (key, value) => {
        visitApprovals({ [key]: value, page: 1 });
    };

    const resetHistoryFilters = () => {
        setSearchInput('');
        visitApprovals({
            search: '',
            branch_id: 'all',
            history_type: 'all',
            history_decision: 'all',
            date_from: '',
            date_to: '',
            page: 1,
        });
    };

    const toggleSelectItem = (id) => {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]
        );
    };

    const toggleSelectPage = () => {
        if (allPageSelected) {
            setSelectedIds((prev) => prev.filter((id) => !pageIds.includes(id)));
        } else {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...pageIds])));
        }
    };

    const openDetails = (item, canDecide = true) => {
        const targetId = isHistoryTab ? item.item_id : item.id;
        if (!item.item_type || !targetId) return;
        setDetailsTarget({
            itemType: item.item_type,
            itemId: targetId,
            fallbackTitle: item.title,
            canDecide,
        });
    };

    const openDecision = (item, decision) => {
        setDetailsTarget(null);
        setDecisionModal({ mode: 'single', item, decision });
        setNotes('');
    };

    const openBulkDecision = (decision) => {
        const chosen = rows.filter((item) => selectedIds.includes(item.id));
        if (chosen.length === 0) return;
        setDecisionModal({ mode: 'bulk', items: chosen, decision });
        setNotes('');
    };

    const submitDecision = (e) => {
        e.preventDefault();
        if (!decisionModal || processing) return;

        if (decisionModal.mode === 'bulk') {
            router.post(
                route('executive.approvals.bulk-decide'),
                {
                    items: decisionModal.items.map((i) => ({
                        item_type: i.item_type,
                        item_id: i.id,
                    })),
                    decision: decisionModal.decision,
                    notes: notes.trim() || null,
                },
                {
                    preserveScroll: true,
                    onStart: () => setProcessing(true),
                    onSuccess: () => {
                        setDecisionModal(null);
                        setNotes('');
                        setSelectedIds([]);
                    },
                    onFinish: () => setProcessing(false),
                }
            );
            return;
        }

        router.post(
            route('executive.approvals.decide'),
            {
                item_type: decisionModal.item.item_type,
                item_id: decisionModal.item.id,
                decision: decisionModal.decision,
                notes: notes.trim() || null,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onSuccess: () => {
                    setDecisionModal(null);
                    setNotes('');
                },
                onFinish: () => setProcessing(false),
            }
        );
    };

    return (
        <AdminLayout activeMenu="مركز الاعتمادات الموحد">
            <Head title="مركز الاعتمادات والقرارات الموحد" />

            <div className="space-y-5 pb-10" dir="rtl">
                {/* Header */}
                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold">
                            <ShieldCheck size={13} />
                            <span>صلاحية الاعتماد والقرار المركزي — جميع الفروع</span>
                        </div>
                        <h1 className="text-xl font-bold text-slate-900 dark:text-white">
                            مركز الاعتمادات والقرارات الموحد
                        </h1>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            راجع تفاصيل المعاملات والمرفقات واعتمد أو ارفض الطلبات لجميع الفروع مع متابعة سجل القرارات السابقة.
                        </p>
                    </div>

                    <div className="flex items-center gap-3 flex-wrap">
                        <div className="px-4 py-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-center">
                            <div className="text-lg font-bold text-amber-600 dark:text-amber-400 tabular-nums">{counts.total ?? 0}</div>
                            <div className="text-[11px] font-bold text-slate-500 dark:text-slate-400">بانتظار القرار</div>
                        </div>

                        <div className="flex items-center gap-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-md px-3 py-2">
                            <Filter size={14} className="text-slate-400" />
                            <select
                                value={selectedBranch}
                                onChange={(e) => handleBranchFilter(e.target.value)}
                                className="bg-transparent border-none text-slate-800 dark:text-slate-100 text-xs font-bold focus:ring-0 pr-1 pl-6 cursor-pointer"
                            >
                                <option value="all" className="text-slate-900">جميع الفروع</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)} className="text-slate-900">
                                        {b.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                </div>

                {/* Main Panel */}
                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                    {/* Category Tabs */}
                    <div className="px-3 pt-2 border-b border-slate-200 dark:border-slate-700/80 flex flex-wrap gap-1 bg-slate-50/70 dark:bg-slate-800/30">
                        {tabs.map((tab) => {
                            const Icon = tab.icon;
                            const active = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => handleTabChange(tab.id)}
                                    className={`inline-flex items-center gap-1.5 px-3.5 py-2.5 text-xs font-bold border-b-2 transition-colors ${
                                        active
                                            ? 'border-emerald-600 text-emerald-700 dark:text-emerald-400 bg-white dark:bg-slate-900 rounded-t-md'
                                            : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200'
                                    }`}
                                >
                                    <Icon size={14} />
                                    <span>{tab.label}</span>
                                    <span className={`px-1.5 py-0.5 rounded text-[11px] font-bold tabular-nums ${
                                        tab.count > 0
                                            ? active
                                                ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                                : tab.id === 'history'
                                                    ? 'bg-slate-200/80 text-slate-700 dark:bg-slate-700 dark:text-slate-200'
                                                    : 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300'
                                            : 'bg-slate-100 text-slate-400 dark:bg-slate-800'
                                    }`}>
                                        {tab.count}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    {/* Toolbar */}
                    <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 flex flex-col gap-3">
                        <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
                            <form onSubmit={handleServerSearch} className="flex items-center gap-2 flex-1 max-w-md">
                                <div className="relative flex-1">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="text"
                                        value={searchInput}
                                        onChange={(e) => setSearchInput(e.target.value)}
                                        placeholder={isHistoryTab ? 'بحث في القرارات أو الملاحظات أو الفرع...' : 'بحث بالاسم أو العنوان أو الفرع...'}
                                        className="w-full pr-9 pl-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-medium focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    className="px-3.5 py-1.5 rounded-md bg-slate-800 dark:bg-slate-700 hover:bg-slate-900 text-white text-xs font-bold transition-colors"
                                >
                                    بحث
                                </button>
                            </form>

                            {!isHistoryTab && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {rows.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={toggleSelectPage}
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                                        >
                                            {allPageSelected ? <CheckSquare size={14} className="text-emerald-600" /> : <Square size={14} className="text-slate-400" />}
                                            <span>تحديد الكل في الصفحة</span>
                                        </button>
                                    )}

                                    {selectedIds.length > 0 && (
                                        <div className="flex items-center gap-2 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 px-3 py-1 rounded-md">
                                            <span className="inline-flex items-center gap-1 text-xs font-bold text-emerald-800 dark:text-emerald-300 tabular-nums">
                                                <Layers size={13} />
                                                محدد: {selectedIds.length}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => openBulkDecision('approve')}
                                                className="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold"
                                            >
                                                اعتماد المحدد
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => openBulkDecision('reject')}
                                                className="px-2.5 py-1 rounded bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold"
                                            >
                                                رفض المحدد
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setSelectedIds([])}
                                                className="px-1.5 py-1 rounded text-[11px] font-bold text-slate-500 hover:text-slate-700"
                                            >
                                                إلغاء
                                            </button>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        {/* History Extra Filters */}
                        {isHistoryTab && (
                            <div className="pt-2 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center gap-2.5 text-xs">
                                <select
                                    value={filters.history_type || 'all'}
                                    onChange={(e) => handleHistoryFilterChange('history_type', e.target.value)}
                                    className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold focus:border-emerald-500 focus:ring-emerald-500"
                                >
                                    {HISTORY_TYPE_OPTIONS.map((opt) => (
                                        <option key={opt.value} value={opt.value}>{opt.label}</option>
                                    ))}
                                </select>

                                <select
                                    value={filters.history_decision || 'all'}
                                    onChange={(e) => handleHistoryFilterChange('history_decision', e.target.value)}
                                    className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold focus:border-emerald-500 focus:ring-emerald-500"
                                >
                                    {HISTORY_DECISION_OPTIONS.map((opt) => (
                                        <option key={opt.value} value={opt.value}>{opt.label}</option>
                                    ))}
                                </select>

                                <div className="flex items-center gap-1.5">
                                    <span className="text-[11px] font-bold text-slate-500">من:</span>
                                    <input
                                        type="date"
                                        value={filters.date_from || ''}
                                        onChange={(e) => handleHistoryFilterChange('date_from', e.target.value)}
                                        className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs tabular-nums focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>

                                <div className="flex items-center gap-1.5">
                                    <span className="text-[11px] font-bold text-slate-500">إلى:</span>
                                    <input
                                        type="date"
                                        value={filters.date_to || ''}
                                        onChange={(e) => handleHistoryFilterChange('date_to', e.target.value)}
                                        className="px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs tabular-nums focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>

                                <button
                                    type="button"
                                    onClick={resetHistoryFilters}
                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold transition-colors"
                                >
                                    <RotateCcw size={12} />
                                    مسح الفلاتر
                                </button>
                            </div>
                        )}
                    </div>

                    {/* Items List */}
                    <div className="p-4">
                        {rows.length === 0 ? (
                            <div className="py-14 text-center">
                                {isHistoryTab ? (
                                    <History size={38} className="mx-auto text-slate-300 dark:text-slate-600 mb-3" />
                                ) : (
                                    <CheckCircle2 size={38} className="mx-auto text-emerald-500/70 mb-3" />
                                )}
                                <h3 className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                    {isHistoryTab ? 'لا توجد قرارات سابقة مطابقة للبحث' : 'لا توجد عناصر معلقة في هذا القسم'}
                                </h3>
                                <p className="text-xs text-slate-400 mt-1">
                                    {isHistoryTab
                                        ? 'جرّب تعديل فلاتر الفرع أو النوع أو الفترة الزمنية.'
                                        : 'جميع الطلبات في النطاق المختار تمت معالجتها أو لا توجد نتائج مطابقة للبحث.'}
                                </p>
                            </div>
                        ) : isHistoryTab ? (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.map((log) => (
                                    <div
                                        key={`history-${log.id}`}
                                        className="py-3.5 px-2.5 flex flex-col md:flex-row md:items-center justify-between gap-3 hover:bg-slate-50/70 dark:hover:bg-slate-800/30 rounded-md transition-colors"
                                    >
                                        <div className="space-y-1 min-w-0">
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded border text-[11px] font-bold ${
                                                    log.decision === 'approve'
                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'
                                                        : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'
                                                }`}>
                                                    {log.decision === 'approve' ? <CheckCircle2 size={11} /> : <XCircle size={11} />}
                                                    {log.decision === 'approve' ? 'اعتماد' : 'رفض / إعادة'}
                                                </span>
                                                <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">
                                                    {log.item_type_label}
                                                </span>
                                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-[11px] font-bold">
                                                    <Building2 size={11} />
                                                    {log.branch_name}
                                                </span>
                                                <span className="text-sm font-bold text-slate-900 dark:text-white">
                                                    {log.title}
                                                    {log.item_id ? <span className="text-slate-400 font-normal mr-1 tabular-nums">#{log.item_id}</span> : null}
                                                </span>
                                            </div>
                                            <div className="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-2 flex-wrap">
                                                <span>بواسطة: <strong className="text-slate-700 dark:text-slate-200">{log.decider_name}</strong></span>
                                                <span>•</span>
                                                <span className="tabular-nums">{log.created_at}</span>
                                                <span>({log.human_time})</span>
                                            </div>
                                            {log.notes && (
                                                <p className="text-xs text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/50 border border-slate-200/70 dark:border-slate-700/70 rounded px-2.5 py-1.5 mt-1">
                                                    {log.notes}
                                                </p>
                                            )}
                                        </div>

                                        {log.item_id && log.item_type && (
                                            <button
                                                type="button"
                                                onClick={() => openDetails(log, false)}
                                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold shrink-0 transition-colors"
                                            >
                                                <Eye size={13} />
                                                معاينة
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.map((item) => {
                                    const isSelected = selectedIds.includes(item.id);
                                    return (
                                        <div
                                            key={`${item.item_type}-${item.id}`}
                                            className={`py-3.5 px-2.5 flex flex-col md:flex-row md:items-center justify-between gap-4 rounded-md transition-colors ${
                                                isSelected
                                                    ? 'bg-emerald-50/50 dark:bg-emerald-950/20'
                                                    : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/30'
                                            }`}
                                        >
                                            <div className="flex items-start gap-3 min-w-0">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleSelectItem(item.id)}
                                                    className="mt-0.5 shrink-0 text-slate-400 hover:text-emerald-600"
                                                    aria-label="تحديد العنصر"
                                                >
                                                    {isSelected ? (
                                                        <CheckSquare size={17} className="text-emerald-600" />
                                                    ) : (
                                                        <Square size={17} />
                                                    )}
                                                </button>
                                                <div className="space-y-1 min-w-0">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <span className="text-sm font-bold text-slate-900 dark:text-white">
                                                            {item.title}
                                                        </span>
                                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200/80 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold">
                                                            <Building2 size={11} />
                                                            {item.branch_name}
                                                        </span>
                                                    </div>
                                                    <div className="text-xs text-slate-600 dark:text-slate-300">
                                                        صاحب الطلب: <strong className="text-slate-900 dark:text-white">{item.person_name}</strong>
                                                        <span className="text-slate-400 mx-2">•</span>
                                                        <span className="text-slate-400">{item.human_time}</span>
                                                    </div>
                                                    {item.summary && (
                                                        <p className="text-xs text-slate-500 dark:text-slate-400 line-clamp-2">
                                                            {item.summary}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-2 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => openDetails(item, true)}
                                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                                                >
                                                    <Eye size={13} />
                                                    تفاصيل
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openDecision(item, 'approve')}
                                                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                                                >
                                                    <CheckCircle2 size={14} />
                                                    اعتماد
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openDecision(item, 'reject')}
                                                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md bg-white dark:bg-slate-900 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-bold transition-colors"
                                                >
                                                    <XCircle size={14} />
                                                    رفض
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {/* Server-Side Pagination Bar */}
                        {lastPage > 1 && (
                            <div className="mt-4 pt-3.5 border-t border-slate-200 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-3 text-xs font-bold text-slate-500">
                                <span className="tabular-nums">
                                    عرض {fromRow} - {toRow} من أصل {totalRows}
                                </span>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        disabled={currentPage <= 1}
                                        onClick={() => {
                                            setSelectedIds([]);
                                            visitApprovals({ page: Math.max(1, currentPage - 1) });
                                        }}
                                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 disabled:opacity-40 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                                    >
                                        <ChevronRight size={14} />
                                        السابق
                                    </button>
                                    <span className="px-2 font-bold text-slate-700 dark:text-slate-200 tabular-nums">
                                        {currentPage} / {lastPage}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={currentPage >= lastPage}
                                        onClick={() => {
                                            setSelectedIds([]);
                                            visitApprovals({ page: Math.min(lastPage, currentPage + 1) });
                                        }}
                                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 disabled:opacity-40 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                                    >
                                        التالي
                                        <ChevronLeft size={14} />
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Details Preview Slide-Over Drawer */}
            <ApprovalDetailsDrawer
                target={detailsTarget}
                onClose={() => setDetailsTarget(null)}
                onRequestDecision={openDecision}
            />

            {/* Decision Confirmation Modal */}
            {decisionModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" dir="rtl">
                    <div
                        className="absolute inset-0 bg-slate-900/50"
                        onClick={() => !processing && setDecisionModal(null)}
                    />
                    <form
                        onSubmit={submitDecision}
                        className="relative z-10 w-full max-w-md bg-white dark:bg-slate-900 rounded-[10px] border border-slate-200 dark:border-slate-700/80 overflow-hidden"
                    >
                        <div className={`h-1 w-full ${decisionModal.decision === 'approve' ? 'bg-emerald-600' : 'bg-rose-600'}`} />
                        <div className="flex items-center justify-between px-5 py-3.5 border-b border-slate-200 dark:border-slate-700/80">
                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                {decisionModal.decision === 'approve' ? 'تأكيد الاعتماد القيادي' : 'تأكيد الرفض / الإعادة'}
                            </h3>
                            <button
                                type="button"
                                disabled={processing}
                                onClick={() => setDecisionModal(null)}
                                className="p-1 rounded-md text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800"
                            >
                                <X size={16} />
                            </button>
                        </div>
                        <div className="p-5 space-y-4">
                            <div className="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs space-y-1">
                                {decisionModal.mode === 'bulk' ? (
                                    <>
                                        <div className="font-bold text-slate-900 dark:text-white tabular-nums">
                                            قرار جماعي على ({decisionModal.items.length}) عنصر محدد
                                        </div>
                                        <div className="text-slate-500">
                                            سيُطبَّق القرار وتُسجَّل الملاحظة في سجل التدقيق لكل عنصر مؤهل.
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <div className="font-bold text-slate-900 dark:text-white">{decisionModal.item.title}</div>
                                        <div className="text-slate-500">
                                            {decisionModal.item.person_name} • {decisionModal.item.branch_name}
                                        </div>
                                    </>
                                )}
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">
                                    ملاحظة / توجيه رئيس مجلس الإدارة (اختياري)
                                </label>
                                <textarea
                                    rows={3}
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder={decisionModal.decision === 'approve' ? 'مثال: يعتمد ويُنفذ حسب اللائحة...' : 'يرجى ذكر سبب الرفض أو التعديل المطلوب...'}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-medium focus:border-emerald-500 focus:ring-emerald-500"
                                />
                            </div>

                            <div className="flex items-center justify-end gap-2 pt-1">
                                <button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => setDecisionModal(null)}
                                    className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800"
                                >
                                    إلغاء
                                </button>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-md text-xs font-bold text-white disabled:opacity-50 ${
                                        decisionModal.decision === 'approve'
                                            ? 'bg-emerald-600 hover:bg-emerald-700'
                                            : 'bg-rose-600 hover:bg-rose-700'
                                    }`}
                                >
                                    {processing && <Loader2 size={14} className="animate-spin" />}
                                    {decisionModal.decision === 'approve' ? 'اعتماد الآن' : 'تنفيذ الرفض'}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
