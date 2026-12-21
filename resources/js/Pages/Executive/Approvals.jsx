import React, { useState, useMemo, useEffect } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2, XCircle, ClipboardList, Calendar, Star, BookOpen,
    FileText, Building2, Filter, Loader2, X, ExternalLink, ShieldCheck,
    Search, CheckSquare, Square, ChevronRight, ChevronLeft, Layers, Percent
} from 'lucide-react';

const PAGE_SIZE = 15;

export default function Approvals({
    branches = [],
    selectedBranch = 'all',
    search = '',
    items = {},
    counts = {},
}) {
    const [activeTab, setActiveTab] = useState('requests');
    const [searchInput, setSearchInput] = useState(search || '');
    const [page, setPage] = useState(1);
    const [selectedIds, setSelectedIds] = useState([]);
    const [decisionModal, setDecisionModal] = useState(null); // { mode: 'single'|'bulk', item?, items?, decision }
    const [notes, setNotes] = useState('');
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        setSearchInput(search || '');
    }, [search]);

    const tabs = [
        { id: 'requests', label: 'طلبات الموظفين', count: counts.requests ?? 0, icon: ClipboardList },
        { id: 'leaves', label: 'الإجازات', count: counts.leaves ?? 0, icon: Calendar },
        { id: 'appraisals', label: 'التقييمات النهائية', count: counts.appraisals ?? 0, icon: Star },
        { id: 'study_plans', label: 'الخطط الدراسية', count: counts.study_plans ?? 0, icon: BookOpen },
        { id: 'reports', label: 'التقارير والمجالس', count: counts.reports ?? 0, icon: FileText },
        { id: 'discounts', label: 'الخصومات والمنح المالية', count: counts.discounts ?? 0, icon: Percent },
    ];

    const currentList = items[activeTab] || [];

    const filteredList = useMemo(() => {
        const q = searchInput.trim().toLowerCase();
        if (!q) return currentList;
        return currentList.filter((item) =>
            [item.title, item.person_name, item.branch_name, item.summary]
                .filter(Boolean)
                .some((val) => String(val).toLowerCase().includes(q))
        );
    }, [currentList, searchInput]);

    const totalPages = Math.max(1, Math.ceil(filteredList.length / PAGE_SIZE));
    const safePage = Math.min(page, totalPages);
    const pagedList = useMemo(() => {
        const start = (safePage - 1) * PAGE_SIZE;
        return filteredList.slice(start, start + PAGE_SIZE);
    }, [filteredList, safePage]);

    const pageIds = useMemo(() => pagedList.map((i) => i.id), [pagedList]);
    const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

    const handleTabChange = (tabId) => {
        setActiveTab(tabId);
        setPage(1);
        setSelectedIds([]);
    };

    const handleBranchFilter = (branchId) => {
        setPage(1);
        setSelectedIds([]);
        router.get(
            route('executive.approvals'),
            { branch_id: branchId, search: searchInput.trim() || undefined },
            { preserveState: true, preserveScroll: true }
        );
    };

    const handleServerSearch = (e) => {
        e.preventDefault();
        setPage(1);
        setSelectedIds([]);
        router.get(
            route('executive.approvals'),
            { branch_id: selectedBranch, search: searchInput.trim() || undefined },
            { preserveState: true, preserveScroll: true }
        );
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

    const openDecision = (item, decision) => {
        setDecisionModal({ mode: 'single', item, decision });
        setNotes('');
    };

    const openBulkDecision = (decision) => {
        const chosen = currentList.filter((item) => selectedIds.includes(item.id));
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

            <div className="space-y-6 pb-10" dir="rtl">
                {/* Header Banner */}
                <div className="rounded-3xl bg-gradient-to-l from-[#143d22] via-[#1b4d2b] to-[#0f2918] text-white p-6 md:p-8 shadow-lg">
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-emerald-200 text-xs font-bold mb-2.5">
                                <ShieldCheck size={14} />
                                <span>صلاحية الاعتماد والقرار المركزي — جميع الفروع</span>
                            </div>
                            <h1 className="text-2xl md:text-3xl font-black">مركز الاعتمادات والقرارات الموحد</h1>
                            <p className="text-emerald-100/85 text-sm font-medium mt-1">
                                اعتمد أو ارفض الطلبات والإجازات والتقييمات والخطط والتقارير لجميع فروع المدرسة من شاشة واحدة بضغطة زر.
                            </p>
                        </div>

                        <div className="flex items-center gap-3 flex-wrap">
                            <div className="px-4 py-2.5 rounded-2xl bg-white/10 border border-white/15 text-center">
                                <div className="text-xl font-black text-amber-300">{counts.total ?? 0}</div>
                                <div className="text-[11px] font-bold text-emerald-100">بانتظار القرار</div>
                            </div>

                            <div className="flex items-center gap-2 bg-white/10 border border-white/15 rounded-2xl px-3 py-2">
                                <Filter size={15} className="text-emerald-300" />
                                <select
                                    value={selectedBranch}
                                    onChange={(e) => handleBranchFilter(e.target.value)}
                                    className="bg-transparent border-none text-white text-xs font-black focus:ring-0 pr-1 pl-6 cursor-pointer"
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
                </div>

                {/* Category Tabs */}
                <div className="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                    <div className="px-4 pt-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap gap-2">
                        {tabs.map((tab) => {
                            const Icon = tab.icon;
                            const active = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => handleTabChange(tab.id)}
                                    className={`inline-flex items-center gap-2 px-4 py-3 text-xs font-black border-b-2 transition-all ${
                                        active
                                            ? 'border-emerald-600 text-emerald-700 dark:text-emerald-400'
                                            : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400'
                                    }`}
                                >
                                    <Icon size={15} />
                                    <span>{tab.label}</span>
                                    <span className={`px-2 py-0.5 rounded-full text-[11px] font-black ${
                                        tab.count > 0
                                            ? active
                                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                : 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'
                                            : 'bg-slate-100 text-slate-400 dark:bg-slate-800'
                                    }`}>
                                        {tab.count}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    {/* Search & Bulk Actions Toolbar */}
                    <div className="px-5 py-3.5 bg-slate-50/60 dark:bg-slate-800/30 border-b border-slate-100 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <form onSubmit={handleServerSearch} className="flex items-center gap-2 flex-1 max-w-md">
                            <div className="relative flex-1">
                                <Search size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={searchInput}
                                    onChange={(e) => {
                                        setSearchInput(e.target.value);
                                        setPage(1);
                                    }}
                                    placeholder="بحث بالاسم أو العنوان أو الفرع..."
                                    className="w-full pr-9 pl-3 py-2 rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-900 text-xs font-bold focus:border-emerald-500 focus:ring-emerald-500"
                                />
                            </div>
                            <button
                                type="submit"
                                className="px-3.5 py-2 rounded-xl bg-slate-800 dark:bg-slate-700 hover:bg-slate-900 text-white text-xs font-black transition-colors"
                            >
                                بحث
                            </button>
                        </form>

                        <div className="flex flex-wrap items-center gap-2">
                            {pagedList.length > 0 && (
                                <button
                                    type="button"
                                    onClick={toggleSelectPage}
                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-black text-slate-700 dark:text-slate-200 hover:bg-slate-100"
                                >
                                    {allPageSelected ? <CheckSquare size={14} className="text-emerald-600" /> : <Square size={14} className="text-slate-400" />}
                                    <span>تحديد الكل في الصفحة</span>
                                </button>
                            )}

                            {selectedIds.length > 0 && (
                                <div className="flex items-center gap-2 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 px-3 py-1.5 rounded-xl">
                                    <span className="inline-flex items-center gap-1 text-xs font-black text-emerald-800 dark:text-emerald-300">
                                        <Layers size={13} />
                                        محدد: {selectedIds.length}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => openBulkDecision('approve')}
                                        className="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-black"
                                    >
                                        اعتماد المحدد
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => openBulkDecision('reject')}
                                        className="px-3 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-black"
                                    >
                                        رفض المحدد
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setSelectedIds([])}
                                        className="px-2 py-1 rounded-lg text-[11px] font-bold text-slate-500 hover:text-slate-700"
                                    >
                                        إلغاء
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Items List */}
                    <div className="p-5">
                        {pagedList.length === 0 ? (
                            <div className="py-14 text-center">
                                <CheckCircle2 size={42} className="mx-auto text-emerald-400 mb-3 opacity-75" />
                                <h3 className="text-base font-black text-slate-700 dark:text-slate-200">
                                    لا توجد عناصر معلقة في هذا القسم
                                </h3>
                                <p className="text-xs font-semibold text-slate-400 mt-1">
                                    جميع الطلبات في النطاق المختار تمت معالجتها أو لا توجد نتائج مطابقة للبحث.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                {pagedList.map((item) => {
                                    const isSelected = selectedIds.includes(item.id);
                                    return (
                                        <div
                                            key={`${item.item_type}-${item.id}`}
                                            className={`py-4 flex flex-col md:flex-row md:items-center justify-between gap-4 px-3 rounded-2xl transition-colors ${
                                                isSelected
                                                    ? 'bg-emerald-50/50 dark:bg-emerald-950/20'
                                                    : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/30'
                                            }`}
                                        >
                                            <div className="flex items-start gap-3 min-w-0">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleSelectItem(item.id)}
                                                    className="mt-1 shrink-0 text-slate-400 hover:text-emerald-600"
                                                    aria-label="تحديد العنصر"
                                                >
                                                    {isSelected ? (
                                                        <CheckSquare size={18} className="text-emerald-600" />
                                                    ) : (
                                                        <Square size={18} />
                                                    )}
                                                </button>
                                                <div className="space-y-1 min-w-0">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <span className="text-sm font-black text-slate-800 dark:text-white">
                                                            {item.title}
                                                        </span>
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-black">
                                                            <Building2 size={11} />
                                                            {item.branch_name}
                                                        </span>
                                                    </div>
                                                    <div className="text-xs font-bold text-slate-600 dark:text-slate-300">
                                                        صاحب الطلب: <span className="text-slate-900 dark:text-white">{item.person_name}</span>
                                                        <span className="text-slate-400 mx-2">•</span>
                                                        <span className="text-slate-400">{item.human_time}</span>
                                                    </div>
                                                    {item.summary && (
                                                        <p className="text-xs text-slate-500 dark:text-slate-400 font-medium line-clamp-2">
                                                            {item.summary}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-2 shrink-0">
                                                {item.view_url && (
                                                    <Link
                                                        href={item.view_url}
                                                        className="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-700 dark:text-slate-200 text-xs font-black transition-colors"
                                                    >
                                                        <ExternalLink size={13} />
                                                        معاينة
                                                    </Link>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => openDecision(item, 'approve')}
                                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-sm transition-colors"
                                                >
                                                    <CheckCircle2 size={14} />
                                                    اعتماد
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openDecision(item, 'reject')}
                                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-900/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-black transition-colors"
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

                        {/* Pagination Bar */}
                        {filteredList.length > PAGE_SIZE && (
                            <div className="mt-5 pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs font-bold text-slate-500">
                                <span>
                                    عرض {(safePage - 1) * PAGE_SIZE + 1} - {Math.min(safePage * PAGE_SIZE, filteredList.length)} من أصل {filteredList.length}
                                </span>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        disabled={safePage <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 disabled:opacity-40 hover:bg-slate-50 dark:hover:bg-slate-800"
                                    >
                                        <ChevronRight size={14} />
                                        السابق
                                    </button>
                                    <span className="px-2 font-black text-slate-700 dark:text-slate-200">
                                        {safePage} / {totalPages}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={safePage >= totalPages}
                                        onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 disabled:opacity-40 hover:bg-slate-50 dark:hover:bg-slate-800"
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

            {/* Decision Confirmation Modal */}
            {decisionModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" dir="rtl">
                    <div
                        className="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"
                        onClick={() => !processing && setDecisionModal(null)}
                    />
                    <form
                        onSubmit={submitDecision}
                        className="relative z-10 w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden animate-scale-in"
                    >
                        <div className={`h-1.5 w-full ${decisionModal.decision === 'approve' ? 'bg-emerald-500' : 'bg-rose-500'}`} />
                        <div className="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                            <h3 className="text-base font-black text-slate-800 dark:text-white">
                                {decisionModal.decision === 'approve' ? 'تأكيد الاعتماد القيادي' : 'تأكيد الرفض / الإعادة'}
                            </h3>
                            <button
                                type="button"
                                disabled={processing}
                                onClick={() => setDecisionModal(null)}
                                className="p-1.5 rounded-xl text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800"
                            >
                                <X size={18} />
                            </button>
                        </div>
                        <div className="p-6 space-y-4">
                            <div className="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs space-y-1">
                                {decisionModal.mode === 'bulk' ? (
                                    <>
                                        <div className="font-black text-slate-800 dark:text-white">
                                            قرار جماعي على ({decisionModal.items.length}) عنصر محدد
                                        </div>
                                        <div className="font-semibold text-slate-500">
                                            سيُطبَّق القرار وتُسجَّل الملاحظة في سجل التدقيق لكل عنصر مؤهل.
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <div className="font-black text-slate-800 dark:text-white">{decisionModal.item.title}</div>
                                        <div className="font-semibold text-slate-500">
                                            {decisionModal.item.person_name} • {decisionModal.item.branch_name}
                                        </div>
                                    </>
                                )}
                            </div>

                            <div>
                                <label className="block text-xs font-black text-slate-700 dark:text-slate-300 mb-1.5">
                                    ملاحظة / توجيه رئيس مجلس الإدارة (اختياري)
                                </label>
                                <textarea
                                    rows={3}
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder={decisionModal.decision === 'approve' ? 'مثال: يعتمد ويُنفذ حسب اللائحة...' : 'يرجى ذكر سبب الرفض أو التعديل المطلوب...'}
                                    className="w-full rounded-2xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold focus:border-emerald-500 focus:ring-emerald-500"
                                />
                            </div>

                            <div className="flex items-center justify-end gap-2.5 pt-2">
                                <button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => setDecisionModal(null)}
                                    className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800"
                                >
                                    إلغاء
                                </button>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className={`inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-black text-white shadow-md disabled:opacity-50 ${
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
