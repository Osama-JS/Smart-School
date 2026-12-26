import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    Download,
    Eye,
    FileText,
    History,
    Layers,
    Lock,
    Printer,
    RefreshCw,
    RotateCcw,
    Scale,
    Search,
    Sliders,
    TrendingDown,
    TrendingUp,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}${symbol ? ` ${symbol}` : ''}`;

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const scopeLabel = (s) => ({
    structures: 'التسعيرات والخطط فقط',
    invoices: 'الفواتير الصادرة فقط',
    both: 'التسعيرات والفواتير معاً',
}[s] || s);

const itemTypeLabel = (t) => ({
    structure: 'تسعيرة صف',
    plan_item: 'بند خطة رسوم',
    invoice: 'فاتورة طالب',
}[t] || t);

const FieldError = ({ message }) =>
    message ? (
        <p className="mt-1 text-xs font-medium text-rose-600 dark:text-rose-400 flex items-center gap-1">
            <AlertCircle size={12} className="shrink-0" />
            <span>{message}</span>
        </p>
    ) : null;

export default function FinanceFeeAdjustmentsIndex({
    batches,
    summary = {},
    academicYears = [],
    sections = [],
    grades = [],
    feeTypes = [],
    setting,
    branches = [],
    canSwitchBranches = false,
    can = {},
    filters = {},
}) {
    const { flash = {}, errors = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';

    const [activeTab, setActiveTab] = useState(filters.tab || 'wizard');
    const [dismissedFlash, setDismissedFlash] = useState(false);
    const [batchSearch, setBatchSearch] = useState(filters.search || '');

    const [form, setForm] = useState({
        branch_id: filters.branch_id || '',
        academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
        direction: 'increase',
        adjustment_type: 'percentage',
        value: 10,
        rounding_step: 500,
        target_scope: 'both',
        section_id: '',
        grade_id: '',
        fee_type_id: '',
        effective_date: new Date().toISOString().slice(0, 10),
        decision_ref: '',
        reason: '',
    });

    const prevContextRef = useRef({
        branch_id: String(filters.branch_id || ''),
        academic_year_id: String(filters.academic_year_id || academicYears[0]?.id || ''),
    });

    const [previewData, setPreviewData] = useState(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [previewError, setPreviewError] = useState('');
    const [previewView, setPreviewView] = useState('structures');
    const [previewSearch, setPreviewSearch] = useState('');

    const [showConfirmModal, setShowConfirmModal] = useState(false);
    const [executing, setExecuting] = useState(false);

    const [detailsTarget, setDetailsTarget] = useState(null);
    const [detailsLoading, setDetailsLoading] = useState(false);
    const [detailsError, setDetailsError] = useState('');

    const [reverseTarget, setReverseTarget] = useState(null);
    const [reverseReason, setReverseReason] = useState('');
    const [reversing, setReversing] = useState(false);

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        setBatchSearch(filters.search || '');
    }, [filters.search]);

    useEffect(() => {
        if (filters?.tab && filters.tab !== activeTab) {
            setActiveTab(filters.tab);
        }
    }, [filters?.tab]);

    // Keep wizard branch & academic year strictly synchronized with header selectors
    useEffect(() => {
        const nextBranch = String(filters.branch_id || '');
        const nextYear = String(filters.academic_year_id || academicYears[0]?.id || '');
        const prev = prevContextRef.current;

        if (prev.branch_id !== nextBranch || prev.academic_year_id !== nextYear) {
            prevContextRef.current = { branch_id: nextBranch, academic_year_id: nextYear };
            setForm((old) => ({
                ...old,
                branch_id: filters.branch_id || '',
                academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
                section_id: '',
                grade_id: '',
                fee_type_id: '',
            }));
            setPreviewData(null);
            setPreviewError('');
            setShowConfirmModal(false);
        }
    }, [filters.branch_id, filters.academic_year_id, academicYears]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setShowConfirmModal(false);
                setReverseTarget(null);
                setDetailsTarget(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const filteredGrades = useMemo(
        () => (form.section_id ? grades.filter((g) => String(g.section_id) === String(form.section_id)) : grades),
        [grades, form.section_id]
    );

    const visibleStructureRows = useMemo(() => {
        const rows = previewData?.structure_rows || [];
        const q = previewSearch.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter((r) => (r.label || '').toLowerCase().includes(q));
    }, [previewData, previewSearch]);

    const visibleInvoiceRows = useMemo(() => {
        const rows = previewData?.invoice_rows || [];
        const q = previewSearch.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter(
            (r) =>
                (r.student_name || '').toLowerCase().includes(q)
                || (r.invoice_number || '').toLowerCase().includes(q)
        );
    }, [previewData, previewSearch]);

    const updateForm = (key, value) => {
        setForm((prev) => ({
            ...prev,
            [key]: value,
            ...(key === 'section_id' ? { grade_id: '' } : {}),
        }));
        setPreviewData(null);
        setPreviewError('');
    };

    const buildPayload = () => ({
        ...form,
        branch_id: filters.branch_id || form.branch_id,
        academic_year_id: filters.academic_year_id || form.academic_year_id,
        value: Number(form.value) || 0,
        rounding_step: Number(form.rounding_step) || 0,
        section_id: form.section_id || null,
        grade_id: form.grade_id || null,
        fee_type_id: form.fee_type_id || null,
    });

    const runPreview = async () => {
        setPreviewLoading(true);
        setPreviewError('');
        setPreviewSearch('');
        try {
            const res = await axios.post(route('finance.fee-adjustments.preview'), buildPayload());
            const data = res.data?.data || null;
            setPreviewData(data);
            if (data) {
                setPreviewView(data.structure_rows?.length > 0 ? 'structures' : 'invoices');
            }
        } catch (err) {
            const firstValidation = err?.response?.data?.errors
                ? Object.values(err.response.data.errors).flat()[0]
                : null;
            setPreviewError(
                err?.response?.data?.message
                || firstValidation
                || 'تعذر تشغيل معاينة الأثر المالي.'
            );
        } finally {
            setPreviewLoading(false);
        }
    };

    const openConfirmExecution = () => {
        if (!previewData) return;
        if (previewData.summary?.is_date_locked) {
            setPreviewError(previewData.summary?.lock_warning || 'تاريخ السريان يقع ضمن فترة مقفلة.');
            return;
        }
        if (!form.reason.trim()) {
            setPreviewError('يجب إدخال سبب قرار الرفع أو الخفض قبل التنفيذ.');
            return;
        }
        setPreviewError('');
        setShowConfirmModal(true);
    };

    const executeDecision = () => {
        setExecuting(true);
        router.post(route('finance.fee-adjustments.execute'), buildPayload(), {
            preserveScroll: true,
            onFinish: () => setExecuting(false),
            onSuccess: () => {
                setShowConfirmModal(false);
                setPreviewData(null);
                setActiveTab('batches');
            },
            onError: () => {
                setShowConfirmModal(false);
            },
        });
    };

    const openDetailsModal = async (batch) => {
        setDetailsTarget(batch);
        setDetailsLoading(true);
        setDetailsError('');
        try {
            const res = await axios.get(route('finance.fee-adjustments.items', batch.id));
            if (res.data?.batch) {
                setDetailsTarget(res.data.batch);
            }
        } catch (err) {
            setDetailsError(err?.response?.data?.message || 'تعذر تحميل تفاصيل بنود القرار.');
        } finally {
            setDetailsLoading(false);
        }
    };

    const submitReverse = (e) => {
        e.preventDefault();
        if (!reverseTarget || !reverseReason.trim()) return;
        setReversing(true);
        router.post(
            route('finance.fee-adjustments.reverse', reverseTarget.id),
            { reason: reverseReason.trim() },
            {
                preserveScroll: true,
                onFinish: () => setReversing(false),
                onSuccess: () => {
                    setReverseTarget(null);
                    setReverseReason('');
                },
            }
        );
    };

    const applyPageFilter = (patch, tabOverride) => {
        const nextTab = tabOverride || activeTab;
        const next = {
            ...filters,
            ...patch,
            tab: nextTab,
        };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined) {
                delete next[k];
            }
        });
        router.get(route('finance.fee-adjustments.index'), next, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const switchTab = (tab) => {
        setActiveTab(tab);
        applyPageFilter({}, tab);
    };

    const totalPreviewCount =
        (previewData?.summary?.structures_count || 0) + (previewData?.summary?.invoices_count || 0);
    const wizardStep = previewData
        ? 3
        : (form.reason.trim() || form.grade_id || form.section_id || form.fee_type_id ? 2 : 1);
    const netDelta = Number(summary.net_delta || 0);

    return (
        <AdminLayout activeMenu="رفع وخفض الرسوم">
            <Head title="رفع وخفض الرسوم الدراسية" />

            <div className="space-y-4">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <CheckCircle2 size={17} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors"
                            aria-label="إغلاق التنبيه"
                        >
                            <X size={15} />
                        </button>
                    </div>
                )}

                {!dismissedFlash && flash?.error && (
                    <div className="flex items-start justify-between gap-3 px-4 py-3 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <AlertCircle size={17} className="text-rose-600 dark:text-rose-400 shrink-0" />
                            <span>{flash.error}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors"
                            aria-label="إغلاق التنبيه"
                        >
                            <X size={15} />
                        </button>
                    </div>
                )}

                {/* 1. Flat Enterprise Header */}
                <div className="erp-page-header flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2 text-xs font-medium">
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60">
                                إدارة القرارات والتسويات المالية
                            </span>
                            <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 tabular-nums">
                                {setting?.currency_code || 'YER'} ({symbol})
                            </span>
                            {setting?.accounting_lock_date && (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 tabular-nums font-mono">
                                    <Lock size={11} className="text-slate-400" />
                                    إقفال حتى {String(setting.accounting_lock_date).slice(0, 10)}
                                </span>
                            )}
                        </div>

                        <div className="flex items-start sm:items-center gap-3">
                            <div className="p-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-amber-600 dark:text-amber-400 border border-slate-200 dark:border-slate-700 shrink-0">
                                <Scale size={21} />
                            </div>
                            <div>
                                <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                                    رفع وخفض الرسوم الدراسية
                                </h1>
                                <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                    تنفيذ قرارات الزيادة أو التخفيض بنسبة أو مبلغ ثابت مع التقريب الذكي، معاينة الأثر المالي، ومزامنة الفواتير والأقساط ودفتر الأستاذ.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        {canSwitchBranches && branches.length > 1 && (
                            <FinanceSelect
                                value={filters.branch_id || ''}
                                onChange={(e) => applyPageFilter({ branch_id: e.target.value, academic_year_id: '' })}
                                className="rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm px-3 py-2 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            >
                                {branches.map((b) => (
                                    <option key={b.id} value={b.id}>{b.name}</option>
                                ))}
                            </FinanceSelect>
                        )}
                        <FinanceSelect
                            value={filters.academic_year_id || ''}
                            onChange={(e) => applyPageFilter({ academic_year_id: e.target.value })}
                            className="rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm px-3 py-2 font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                        >
                            {academicYears.map((y) => (
                                <option key={y.id} value={y.id}>{y.name}</option>
                            ))}
                        </FinanceSelect>
                        <Link
                            href={route('finance.invoices.index')}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors"
                        >
                            <FileText size={15} /> الفواتير
                        </Link>
                        <Link
                            href={route('finance.settings.index')}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors"
                        >
                            <Sliders size={15} /> التسعيرة
                        </Link>
                    </div>
                </div>

                {/* 2. Summary KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
                            <span>إجمالي القرارات</span>
                            <History size={15} className="text-slate-400" />
                        </div>
                        <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{summary.total_batches ?? 0}</p>
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{summary.reversed_count ?? 0} متراجع عنها</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
                            <span>قرارات الرفع النشطة</span>
                            <TrendingUp size={15} className="text-amber-600 dark:text-amber-400" />
                        </div>
                        <p className="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{summary.increase_count ?? 0}</p>
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">تسعيرات متأثرة: {summary.affected_structures ?? 0}</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
                            <span>قرارات الخفض النشطة</span>
                            <TrendingDown size={15} className="text-emerald-600 dark:text-emerald-400" />
                        </div>
                        <p className="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{summary.decrease_count ?? 0}</p>
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">فواتير متأثرة: {summary.affected_invoices ?? 0}</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
                            <span>صافي الأثر المالي الفعلي</span>
                            <Scale size={15} className="text-sky-600 dark:text-sky-400" />
                        </div>
                        <p className={`text-lg font-bold mt-1.5 tabular-nums truncate ${netDelta >= 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'}`}>
                            {netDelta >= 0 ? '+' : ''}{money(netDelta, symbol)}
                        </p>
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">للعمليات غير المتراجع عنها</p>
                    </div>
                </div>

                {/* 3. Navigation Tabs */}
                <div className="inline-flex p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 w-fit">
                    <button
                        type="button"
                        onClick={() => switchTab('wizard')}
                        className={`inline-flex items-center gap-2 px-3.5 py-1.5 rounded-md text-sm font-semibold transition-colors ${
                            activeTab === 'wizard'
                                ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 border border-slate-200/80 dark:border-slate-700'
                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-transparent'
                        }`}
                    >
                        <TrendingUp size={15} /> معالج رفع / خفض الرسوم
                    </button>
                    <button
                        type="button"
                        onClick={() => switchTab('batches')}
                        className={`inline-flex items-center gap-2 px-3.5 py-1.5 rounded-md text-sm font-semibold transition-colors ${
                            activeTab === 'batches'
                                ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 border border-slate-200/80 dark:border-slate-700'
                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-transparent'
                        }`}
                    >
                        <History size={15} /> سجل القرارات
                        <span className="px-1.5 py-0.5 rounded text-[11px] bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-200 tabular-nums">
                            {batches?.total ?? 0}
                        </span>
                    </button>
                </div>

                {/* TAB 1: WIZARD */}
                {activeTab === 'wizard' && (
                    <div className="space-y-4">
                        {/* Stepper */}
                        <div className="bg-white dark:bg-slate-900 px-4 py-3 rounded-lg border border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs font-semibold">
                            {[
                                [1, 'الاتجاه ونطاق التطبيق'],
                                [2, 'القيمة والتقريب والسبب'],
                                [3, 'معاينة الأثر والاعتماد'],
                            ].map(([num, label]) => (
                                <div key={num} className={`flex items-center gap-2 ${wizardStep >= num ? 'text-indigo-700 dark:text-indigo-400' : 'text-slate-400'}`}>
                                    <span className={`w-6 h-6 rounded flex items-center justify-center text-[11px] font-bold tabular-nums ${wizardStep >= num ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 border border-slate-200 dark:border-slate-700'}`}>
                                        {num}
                                    </span>
                                    <span>{label}</span>
                                </div>
                            ))}
                        </div>

                        <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200 dark:border-slate-800 space-y-4">
                            <FieldError message={errors?.academic_year_id} />

                            {/* Direction Cards */}
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <button
                                    type="button"
                                    onClick={() => updateForm('direction', 'increase')}
                                    className={`text-right p-4 rounded-lg border transition-colors flex items-start gap-3 ${
                                        form.direction === 'increase'
                                            ? 'border-amber-500 bg-amber-50/60 dark:bg-amber-950/20'
                                            : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                                    }`}
                                >
                                    <div className={`p-2 rounded-md border ${form.direction === 'increase' ? 'bg-amber-600 text-white border-amber-600' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-700'}`}>
                                        <TrendingUp size={17} />
                                    </div>
                                    <div>
                                        <p className="font-bold text-sm text-slate-900 dark:text-white">رفع الرسوم الدراسية (+)</p>
                                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">زيادة التسعيرات أو إضافة بند تسوية مدين على الفواتير الصادرة وإعادة توزيع الأقساط.</p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => updateForm('direction', 'decrease')}
                                    className={`text-right p-4 rounded-lg border transition-colors flex items-start gap-3 ${
                                        form.direction === 'decrease'
                                            ? 'border-emerald-500 bg-emerald-50/60 dark:bg-emerald-950/20'
                                            : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                                    }`}
                                >
                                    <div className={`p-2 rounded-md border ${form.direction === 'decrease' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-700'}`}>
                                        <TrendingDown size={17} />
                                    </div>
                                    <div>
                                        <p className="font-bold text-sm text-slate-900 dark:text-white">خفض الرسوم الدراسية (-)</p>
                                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">تخفيض التسعيرات أو إصدار تسوية دائنة (Credit Note) على الفواتير الصادرة.</p>
                                    </div>
                                </button>
                            </div>

                            {/* Target Scope Cards */}
                            <div>
                                <label className="text-xs font-semibold text-slate-600 dark:text-slate-300 mb-2 block">أين يُطبّق القرار؟</label>
                                <div className="grid grid-cols-1 md:grid-cols-3 gap-2.5">
                                    {[
                                        ['structures', 'التسعيرات والخطط فقط', 'يعدّل مصفوفة الصفوف وخطط الرسوم للفواتير القادمة'],
                                        ['invoices', 'الفواتير الصادرة فقط', 'يصدر تسويات محاسبية على فواتير الطلاب الحالية'],
                                        ['both', 'التسعيرات والفواتير معاً', 'يوحّد التسعيرات المستقبلية والفواتير الصادرة في قرار واحد'],
                                    ].map(([val, title, desc]) => (
                                        <button
                                            key={val}
                                            type="button"
                                            onClick={() => updateForm('target_scope', val)}
                                            className={`text-right p-3 rounded-lg border transition-colors ${
                                                form.target_scope === val
                                                    ? 'border-indigo-500 bg-indigo-50/60 dark:bg-indigo-950/20'
                                                    : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                                            }`}
                                        >
                                            <p className="text-xs font-bold text-slate-900 dark:text-white">{title}</p>
                                            <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{desc}</p>
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <label className="text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1 block">نوع التعديل</label>
                                    <FinanceSelect
                                        value={form.adjustment_type}
                                        onChange={(e) => updateForm('adjustment_type', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                    >
                                        <option value="percentage">نسبة مئوية (%)</option>
                                        <option value="fixed">مبلغ ثابت ({symbol})</option>
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className="text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1 block">القيمة</label>
                                    <input
                                        type="number"
                                        min={0.01}
                                        max={form.direction === 'decrease' && form.adjustment_type === 'percentage' ? 100 : undefined}
                                        step="0.01"
                                        value={form.value}
                                        onChange={(e) => updateForm('value', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm font-bold tabular-nums focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                    />
                                    <FieldError message={errors?.value} />
                                </div>
                                <div>
                                    <label className="text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1 block">التقريب لأقرب</label>
                                    <FinanceSelect
                                        value={form.rounding_step}
                                        onChange={(e) => updateForm('rounding_step', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                    >
                                        <option value={0}>بدون تقريب</option>
                                        <option value={100}>100 {symbol}</option>
                                        <option value={500}>500 {symbol}</option>
                                        <option value={1000}>1,000 {symbol}</option>
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className="text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1 block">تاريخ السريان</label>
                                    <FinanceDateInput
                                        type="date"
                                        value={form.effective_date}
                                        onChange={(e) => updateForm('effective_date', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                    />
                                    <FieldError message={errors?.effective_date} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <FinanceSelect
                                        value={form.section_id}
                                        onChange={(e) => updateForm('section_id', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"
                                    >
                                        <option value="">كل المراحل</option>
                                        {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </FinanceSelect>
                                    <FieldError message={errors?.section_id} />
                                </div>
                                <div>
                                    <FinanceSelect
                                        value={form.grade_id}
                                        onChange={(e) => updateForm('grade_id', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"
                                    >
                                        <option value="">كل الصفوف</option>
                                        {filteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                    </FinanceSelect>
                                    <FieldError message={errors?.grade_id} />
                                </div>
                                <div>
                                    <FinanceSelect
                                        value={form.fee_type_id}
                                        onChange={(e) => updateForm('fee_type_id', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"
                                    >
                                        <option value="">كل بنود الرسوم</option>
                                        {feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}
                                    </FinanceSelect>
                                    <FieldError message={errors?.fee_type_id} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <input
                                    placeholder="رقم القرار الإداري (اختياري)"
                                    value={form.decision_ref}
                                    onChange={(e) => updateForm('decision_ref', e.target.value)}
                                    className="rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"
                                />
                                <div className="md:col-span-2">
                                    <input
                                        required
                                        placeholder="سبب قرار الرفع أو الخفض (إلزامي)..."
                                        value={form.reason}
                                        onChange={(e) => updateForm('reason', e.target.value)}
                                        className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"
                                    />
                                    <FieldError message={errors?.reason} />
                                </div>
                            </div>

                            <div className="flex justify-end pt-3 border-t border-slate-200 dark:border-slate-800">
                                <button
                                    type="button"
                                    onClick={runPreview}
                                    disabled={previewLoading}
                                    className="inline-flex items-center gap-2 px-4 py-2 rounded-md bg-slate-900 dark:bg-indigo-600 hover:bg-slate-800 dark:hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-50 transition-colors"
                                >
                                    {previewLoading ? <RefreshCw size={15} className="animate-spin" /> : <Eye size={15} />}
                                    {previewLoading ? 'جارٍ حساب الأثر...' : 'معاينة الأثر المالي قبل الاعتماد'}
                                </button>
                            </div>

                            {previewError && (
                                <div className="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-sm font-medium border border-rose-200 dark:border-rose-800/60 flex items-center gap-2">
                                    <AlertCircle size={16} className="shrink-0" />
                                    <span>{previewError}</span>
                                </div>
                            )}
                        </div>

                        {/* Preview Results */}
                        {previewData && (
                            <div className="space-y-3">
                                {previewData.summary?.is_date_locked && (
                                    <div className="p-3.5 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200 text-sm font-semibold flex items-center gap-2">
                                        <Lock size={16} className="shrink-0" />
                                        <span>{previewData.summary.lock_warning} يرجى تغيير تاريخ السريان قبل التنفيذ.</span>
                                    </div>
                                )}

                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                                        <div className="text-xs text-slate-500 font-medium">التسعيرات والخطط المتأثرة</div>
                                        <div className="text-2xl font-bold text-indigo-600 dark:text-indigo-400 tabular-nums mt-1">
                                            {previewData.summary.structures_count}
                                        </div>
                                        <div className={`text-xs font-semibold tabular-nums mt-0.5 ${(previewData.summary.structures_delta ?? 0) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                            أثر الكتالوج: {(previewData.summary.structures_delta ?? 0) >= 0 ? '+' : ''}{fmt(previewData.summary.structures_delta ?? 0, symbol)}
                                        </div>
                                    </div>

                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                                        <div className="text-xs text-slate-500 font-medium">الفواتير الصادرة المتأثرة</div>
                                        <div className="text-2xl font-bold text-sky-600 dark:text-sky-400 tabular-nums mt-1">
                                            {previewData.summary.invoices_count}
                                        </div>
                                        <div className={`text-xs font-semibold tabular-nums mt-0.5 ${(previewData.summary.invoices_delta ?? 0) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                            أثر الفواتير: {(previewData.summary.invoices_delta ?? 0) >= 0 ? '+' : ''}{fmt(previewData.summary.invoices_delta ?? 0, symbol)}
                                        </div>
                                    </div>

                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-800">
                                        <div className="text-xs text-slate-500 font-medium">الإجمالي قبل → بعد</div>
                                        <div className="text-sm font-semibold text-slate-500 dark:text-slate-400 tabular-nums mt-1.5">
                                            {fmt(previewData.summary.total_before, symbol)}
                                        </div>
                                        <div className="text-base font-bold text-slate-900 dark:text-white tabular-nums">
                                            {fmt(previewData.summary.total_after, symbol)}
                                        </div>
                                    </div>

                                    <div className={`p-4 rounded-lg border ${previewData.summary.total_delta >= 0 ? 'bg-amber-50/70 dark:bg-amber-950/20 border-amber-200 dark:border-amber-800/60 text-amber-800 dark:text-amber-300' : 'bg-emerald-50/70 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-300'}`}>
                                        <div className="text-xs font-semibold">إجمالي صافي الفرق</div>
                                        <div className="text-xl font-bold tabular-nums mt-1.5">
                                            {previewData.summary.total_delta >= 0 ? '+' : ''}{fmt(previewData.summary.total_delta, symbol)}
                                        </div>
                                        <div className="text-[11px] opacity-80 mt-0.5">{scopeLabel(form.target_scope)}</div>
                                    </div>
                                </div>

                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 p-3.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {previewData.structure_rows.length > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={() => setPreviewView('structures')}
                                                    className={`px-3 py-1.5 rounded-md text-xs font-semibold border transition-colors ${
                                                        previewView === 'structures'
                                                            ? 'bg-indigo-600 text-white border-indigo-600'
                                                            : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                                    }`}
                                                >
                                                    <Layers size={13} className="inline ml-1" /> التسعيرات والخطط ({previewData.structure_rows.length})
                                                </button>
                                            )}
                                            {previewData.invoice_rows.length > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={() => setPreviewView('invoices')}
                                                    className={`px-3 py-1.5 rounded-md text-xs font-semibold border transition-colors ${
                                                        previewView === 'invoices'
                                                            ? 'bg-sky-600 text-white border-sky-600'
                                                            : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                                    }`}
                                                >
                                                    <FileText size={13} className="inline ml-1" /> الفواتير الصادرة ({previewData.invoice_rows.length})
                                                </button>
                                            )}
                                            <div className="relative">
                                                <Search size={13} className="absolute right-2.5 top-2 text-slate-400" />
                                                <input
                                                    placeholder="تصفية النتائج..."
                                                    value={previewSearch}
                                                    onChange={(e) => setPreviewSearch(e.target.value)}
                                                    className="pr-7 pl-2.5 py-1 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs"
                                                />
                                            </div>
                                        </div>

                                        <button
                                            type="button"
                                            disabled={executing || totalPreviewCount === 0 || Boolean(previewData.summary?.is_date_locked)}
                                            onClick={openConfirmExecution}
                                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                                        >
                                            <CheckCircle2 size={15} />
                                            اعتماد وتنفيذ القرار الآن
                                        </button>
                                    </div>

                                    {totalPreviewCount === 0 && (
                                        <div className="p-8 text-center text-sm text-slate-500">
                                            لا توجد تسعيرات أو فواتير مطابقة تتأثر بهذا التعديل وفق المعايير المختارة.
                                        </div>
                                    )}

                                    {previewView === 'structures' && previewData.structure_rows.length > 0 && (
                                        <div className="overflow-x-auto max-h-80">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 sticky top-0 text-slate-600 dark:text-slate-300 font-bold">
                                                    <tr>
                                                        <th className="px-4 py-2.5">التسعيرة / الخطة</th>
                                                        <th className="px-4 py-2.5">القديم</th>
                                                        <th className="px-4 py-2.5">الجديد</th>
                                                        <th className="px-4 py-2.5">الفرق</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {visibleStructureRows.map((r, i) => (
                                                        <tr key={i} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                            <td className="px-4 py-2.5 font-semibold">{r.label}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">{fmt(r.old_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 font-bold tabular-nums">{fmt(r.new_amount, symbol)}</td>
                                                            <td className={`px-4 py-2.5 font-bold tabular-nums ${r.delta_amount >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                                                {r.delta_amount >= 0 ? '+' : ''}{fmt(r.delta_amount, symbol)}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}

                                    {previewView === 'invoices' && previewData.invoice_rows.length > 0 && (
                                        <div className="overflow-x-auto max-h-80">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 sticky top-0 text-slate-600 dark:text-slate-300 font-bold">
                                                    <tr>
                                                        <th className="px-4 py-2.5">رقم الفاتورة</th>
                                                        <th className="px-4 py-2.5">الطالب</th>
                                                        <th className="px-4 py-2.5">الصف</th>
                                                        <th className="px-4 py-2.5">الصافي القديم</th>
                                                        <th className="px-4 py-2.5">الصافي الجديد</th>
                                                        <th className="px-4 py-2.5">الفرق</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {visibleInvoiceRows.map((r, i) => (
                                                        <tr key={i} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                            <td className="px-4 py-2.5 font-bold font-mono tabular-nums">{r.invoice_number}</td>
                                                            <td className="px-4 py-2.5 font-semibold">{r.student_name}</td>
                                                            <td className="px-4 py-2.5 text-slate-500">{r.grade_name}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">{fmt(r.old_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 font-bold tabular-nums">{fmt(r.new_amount, symbol)}</td>
                                                            <td className={`px-4 py-2.5 font-bold tabular-nums ${r.delta_amount >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                                                {r.delta_amount >= 0 ? '+' : ''}{fmt(r.delta_amount, symbol)}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB 2: BATCHES LOG */}
                {activeTab === 'batches' && (
                    <div className="space-y-3">
                        <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="flex gap-1 text-xs font-semibold">
                                    {[
                                        ['', 'الكل'],
                                        ['increase', 'رفع (+)'],
                                        ['decrease', 'خفض (-)'],
                                    ].map(([k, lbl]) => (
                                        <button
                                            key={k || 'all-dir'}
                                            type="button"
                                            onClick={() => applyPageFilter({ direction: k })}
                                            className={`px-2.5 py-1.5 rounded-md border transition-colors ${
                                                String(filters.direction || '') === k
                                                    ? 'bg-indigo-600 text-white border-indigo-600'
                                                    : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                            }`}
                                        >
                                            {lbl}
                                        </button>
                                    ))}
                                </div>
                                <div className="flex gap-1 text-xs font-semibold">
                                    {[
                                        ['', 'كل الحالات'],
                                        ['completed', 'منفذة'],
                                        ['reversed', 'متراجع عنها'],
                                    ].map(([k, lbl]) => (
                                        <button
                                            key={k || 'all-st'}
                                            type="button"
                                            onClick={() => applyPageFilter({ status: k })}
                                            className={`px-2.5 py-1.5 rounded-md border transition-colors ${
                                                String(filters.status || '') === k
                                                    ? 'bg-emerald-600 text-white border-emerald-600'
                                                    : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                            }`}
                                        >
                                            {lbl}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="flex gap-1.5 w-full lg:w-80">
                                <div className="relative flex-1">
                                    <Search size={14} className="absolute right-2.5 top-2 text-slate-400 pointer-events-none" />
                                    <input
                                        placeholder="رقم الدفعة، المرجع، أو السبب..."
                                        value={batchSearch}
                                        onChange={(e) => setBatchSearch(e.target.value)}
                                        onKeyDown={(e) => e.key === 'Enter' && applyPageFilter({ search: batchSearch })}
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs"
                                    />
                                    {batchSearch && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setBatchSearch('');
                                                if (filters.search) applyPageFilter({ search: '' });
                                            }}
                                            className="absolute left-2 top-2 text-slate-400 hover:text-slate-600"
                                            aria-label="مسح البحث"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                                <button
                                    type="button"
                                    onClick={() => applyPageFilter({ search: batchSearch })}
                                    className="px-3 py-1.5 rounded-md bg-slate-900 dark:bg-indigo-600 text-white text-xs font-semibold shrink-0"
                                >
                                    بحث
                                </button>
                            </div>
                        </div>

                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3">رقم الدفعة</th>
                                            <th className="px-4 py-3">الاتجاه / القيمة</th>
                                            <th className="px-4 py-3">الهدف</th>
                                            <th className="px-4 py-3">المتأثر</th>
                                            <th className="px-4 py-3">قبل → بعد</th>
                                            <th className="px-4 py-3">الحالة</th>
                                            <th className="px-4 py-3">إجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {(batches?.data || []).length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="text-center py-12 text-slate-400 text-sm">
                                                    لا توجد قرارات رفع أو خفض مسجلة
                                                </td>
                                            </tr>
                                        ) : (
                                            batches.data.map((b) => (
                                                <tr key={b.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3 font-bold font-mono text-[13px]">
                                                        {b.batch_number}
                                                        {b.decision_ref && (
                                                            <span className="block text-[11px] font-sans font-normal text-slate-400">
                                                                قرار: {b.decision_ref}
                                                            </span>
                                                        )}
                                                        {b.creator?.name && (
                                                            <span className="block text-[11px] font-sans font-normal text-slate-400">
                                                                {b.creator.name}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-semibold">
                                                        <span className={`px-2 py-0.5 rounded border tabular-nums ${
                                                            b.direction === 'increase'
                                                                ? 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/50'
                                                                : 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/50'
                                                        }`}>
                                                            {b.direction === 'increase' ? 'رفع' : 'خفض'} {b.value} {b.adjustment_type === 'percentage' ? '%' : symbol}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">
                                                        {scopeLabel(b.target_scope)}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums">
                                                        تسعيرات: <strong>{b.affected_structures_count}</strong> | فواتير: <strong>{b.affected_invoices_count}</strong>
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-semibold tabular-nums">
                                                        {fmt(b.total_before, '')} → {fmt(b.total_after, '')}
                                                        <span className={`block ${Number(b.total_delta) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                                            ({Number(b.total_delta) >= 0 ? '+' : ''}{fmt(b.total_delta, symbol)})
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <span className={`px-2 py-0.5 rounded text-xs font-semibold border ${
                                                            b.status === 'reversed'
                                                                ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/50'
                                                                : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800/50'
                                                        }`}>
                                                            {b.status === 'reversed' ? 'متراجع عنها' : 'منفذة'}
                                                        </span>
                                                        {b.reversal_reason && (
                                                            <span className="block text-[10px] text-rose-500 mt-0.5 max-w-[160px] truncate" title={b.reversal_reason}>
                                                                {b.reversal_reason}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex flex-wrap items-center gap-2.5 text-xs font-semibold">
                                                            <button
                                                                type="button"
                                                                onClick={() => openDetailsModal(b)}
                                                                className="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 hover:underline"
                                                            >
                                                                <Eye size={13} /> تفاصيل
                                                            </button>
                                                            <a
                                                                href={route('finance.fee-adjustments.csv', b.id)}
                                                                className="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300 hover:underline"
                                                            >
                                                                <Download size={13} /> CSV
                                                            </a>
                                                            <a
                                                                href={route('finance.fee-adjustments.pdf', b.id)}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 hover:underline"
                                                            >
                                                                <Printer size={13} /> PDF
                                                            </a>
                                                            {can.reverse && b.status !== 'reversed' && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setReverseTarget(b)}
                                                                    className="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 hover:underline"
                                                                >
                                                                    <RotateCcw size={13} /> تراجع
                                                                </button>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {batches?.links && batches.links.length > 3 && (
                                <div className="px-4 py-3 border-t border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                                    <div className="text-slate-500 tabular-nums">
                                        عرض <strong>{batches.from || 0}</strong> إلى <strong>{batches.to || 0}</strong> من أصل <strong>{batches.total || 0}</strong> قرار
                                    </div>
                                    <div className="flex flex-wrap gap-1">
                                        {batches.links.map((link, idx) => (
                                            <button
                                                key={idx}
                                                type="button"
                                                disabled={!link.url || link.active}
                                                onClick={() => link.url && router.visit(link.url, { preserveState: true })}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                                className={`px-2.5 py-1 rounded-md font-semibold border transition-colors ${
                                                    link.active
                                                        ? 'bg-indigo-600 text-white border-indigo-600'
                                                        : link.url
                                                            ? 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-50'
                                                            : 'text-slate-300 dark:text-slate-600 border-transparent cursor-not-allowed'
                                                }`}
                                            />
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* Confirm Execution Modal */}
            {showConfirmModal && previewData && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
                    onClick={(e) => e.target === e.currentTarget && !executing && setShowConfirmModal(false)}
                >
                    <div className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-lg border border-slate-200 dark:border-slate-700 overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800">
                            <h3 className="font-bold text-sm text-slate-900 dark:text-white flex items-center gap-2">
                                <AlertTriangle size={16} className="text-amber-600" />
                                تأكيد اعتماد وتنفيذ قرار تعديل الرسوم
                            </h3>
                            <button
                                type="button"
                                disabled={executing}
                                onClick={() => setShowConfirmModal(false)}
                                className="p-1 rounded-md text-slate-400 hover:text-slate-600"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="p-5 space-y-3 text-xs">
                            <div className="grid grid-cols-2 gap-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/70 rounded-lg p-3">
                                <div>
                                    <span className="text-slate-400 block">الاتجاه والقيمة</span>
                                    <span className="font-bold text-slate-900 dark:text-white tabular-nums">
                                        {form.direction === 'increase' ? 'رفع' : 'خفض'} {form.value} {form.adjustment_type === 'percentage' ? '%' : symbol}
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">النطاق</span>
                                    <span className="font-bold text-slate-900 dark:text-white">{scopeLabel(form.target_scope)}</span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">التقريب</span>
                                    <span className="font-bold text-slate-900 dark:text-white tabular-nums">
                                        {Number(form.rounding_step) > 0 ? `لأقرب ${Number(form.rounding_step).toLocaleString('en-US')} ${symbol}` : 'بدون تقريب'}
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">تاريخ السريان</span>
                                    <span className="font-bold font-mono text-slate-900 dark:text-white tabular-nums">{form.effective_date}</span>
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-800">
                                    <span className="text-slate-500 block">تسعيرات/خطط ({previewData.summary.structures_count})</span>
                                    <span className={`font-bold text-sm tabular-nums ${(previewData.summary.structures_delta ?? 0) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                        {(previewData.summary.structures_delta ?? 0) >= 0 ? '+' : ''}{fmt(previewData.summary.structures_delta ?? 0, symbol)}
                                    </span>
                                </div>
                                <div className="p-3 rounded-lg border border-slate-200 dark:border-slate-800">
                                    <span className="text-slate-500 block">فواتير صادرة ({previewData.summary.invoices_count})</span>
                                    <span className={`font-bold text-sm tabular-nums ${(previewData.summary.invoices_delta ?? 0) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                        {(previewData.summary.invoices_delta ?? 0) >= 0 ? '+' : ''}{fmt(previewData.summary.invoices_delta ?? 0, symbol)}
                                    </span>
                                </div>
                            </div>

                            <div className="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/70">
                                <span className="text-slate-400 block mb-0.5">سبب القرار:</span>
                                <span className="font-medium text-slate-800 dark:text-slate-200">{form.reason}</span>
                            </div>
                        </div>

                        <div className="flex justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-800">
                            <button
                                type="button"
                                disabled={executing}
                                onClick={() => setShowConfirmModal(false)}
                                className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                إلغاء
                            </button>
                            <button
                                type="button"
                                disabled={executing}
                                onClick={executeDecision}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold disabled:opacity-50"
                            >
                                {executing && <RefreshCw size={13} className="animate-spin" />}
                                {executing ? 'جارٍ التنفيذ...' : 'نعم، اعتمد ونفّذ القرار'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Batch Details Modal */}
            {detailsTarget && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
                    onClick={(e) => e.target === e.currentTarget && setDetailsTarget(null)}
                >
                    <div className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-3xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800">
                            <div>
                                <h3 className="font-bold text-sm text-slate-900 dark:text-white font-mono">
                                    تفاصيل الدفعة {detailsTarget.batch_number}
                                </h3>
                                <p className="text-[11px] text-slate-500 mt-0.5">{detailsTarget.reason}</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setDetailsTarget(null)}
                                className="p-1 rounded-md text-slate-400 hover:text-slate-600"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="p-5 max-h-[65vh] overflow-y-auto space-y-3">
                            {detailsLoading && (
                                <div className="py-10 text-center text-sm text-slate-500 flex items-center justify-center gap-2">
                                    <RefreshCw size={16} className="animate-spin" />
                                    جارٍ تحميل البنود...
                                </div>
                            )}

                            {!detailsLoading && detailsError && (
                                <div className="p-3 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 text-xs font-medium">
                                    {detailsError}
                                </div>
                            )}

                            {!detailsLoading && !detailsError && (
                                <div className="rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                                    <table className="w-full text-xs text-right">
                                        <thead className="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 font-bold">
                                            <tr>
                                                <th className="px-3 py-2.5">النوع</th>
                                                <th className="px-3 py-2.5">الوصف</th>
                                                <th className="px-3 py-2.5">قبل</th>
                                                <th className="px-3 py-2.5">بعد</th>
                                                <th className="px-3 py-2.5">الفرق</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {(detailsTarget.items || []).length === 0 ? (
                                                <tr>
                                                    <td colSpan={5} className="text-center py-6 text-slate-400">
                                                        لا توجد بنود مسجلة لهذه الدفعة.
                                                    </td>
                                                </tr>
                                            ) : (
                                                detailsTarget.items.map((item) => (
                                                    <tr key={item.id}>
                                                        <td className="px-3 py-2 whitespace-nowrap">
                                                            <span className="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[11px] font-medium">
                                                                {itemTypeLabel(item.item_type)}
                                                            </span>
                                                        </td>
                                                        <td className="px-3 py-2 font-medium">{item.label}</td>
                                                        <td className="px-3 py-2 tabular-nums">{fmt(item.old_amount, symbol)}</td>
                                                        <td className="px-3 py-2 font-bold tabular-nums">{fmt(item.new_amount, symbol)}</td>
                                                        <td className={`px-3 py-2 font-bold tabular-nums ${Number(item.delta_amount) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                                            {Number(item.delta_amount) >= 0 ? '+' : ''}{fmt(item.delta_amount, symbol)}
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <div className="flex items-center justify-between gap-2 px-5 py-3 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-800">
                            <div className="flex items-center gap-2">
                                <a
                                    href={route('finance.fee-adjustments.csv', detailsTarget.id)}
                                    className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold text-slate-700 dark:text-slate-200"
                                >
                                    <Download size={13} /> تصدير CSV
                                </a>
                                <a
                                    href={route('finance.fee-adjustments.pdf', detailsTarget.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-emerald-200 bg-emerald-50 text-emerald-800 text-xs font-semibold"
                                >
                                    <Printer size={13} /> PDF
                                </a>
                            </div>
                            <button
                                type="button"
                                onClick={() => setDetailsTarget(null)}
                                className="px-3.5 py-1.5 rounded-md bg-slate-900 dark:bg-slate-700 text-white text-xs font-semibold"
                            >
                                إغلاق
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Reverse Modal */}
            {reverseTarget && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
                    onClick={(e) => e.target === e.currentTarget && !reversing && setReverseTarget(null)}
                >
                    <form
                        onSubmit={submitReverse}
                        className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md border border-slate-200 dark:border-slate-700 overflow-hidden"
                    >
                        <div className="flex justify-between items-center px-5 py-3.5 bg-rose-50/70 dark:bg-rose-950/30 border-b border-rose-200 dark:border-rose-800/50">
                            <h3 className="font-bold text-sm flex items-center gap-2 text-rose-700 dark:text-rose-300">
                                <AlertTriangle size={16} /> التراجع الآمن عن {reverseTarget.batch_number}
                            </h3>
                            <button
                                type="button"
                                disabled={reversing}
                                onClick={() => setReverseTarget(null)}
                                className="p-1 rounded-md text-slate-400 hover:text-slate-600"
                            >
                                <X size={16} />
                            </button>
                        </div>
                        <div className="p-5 space-y-3">
                            <p className="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                                سيتم استعادة الأسعار الأصلية لجميع التسعيرات والخطط المتأثرة وعكس قيود التسوية على الفواتير الصادرة.
                            </p>
                            <div>
                                <textarea
                                    required
                                    rows={3}
                                    placeholder="اذكر سبب التراجع..."
                                    value={reverseReason}
                                    onChange={(e) => setReverseReason(e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"
                                />
                                <FieldError message={errors?.reason} />
                            </div>
                        </div>
                        <div className="flex justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-800">
                            <button
                                type="button"
                                disabled={reversing}
                                onClick={() => setReverseTarget(null)}
                                className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={reversing || !reverseReason.trim()}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs disabled:opacity-50"
                            >
                                {reversing && <RefreshCw size={13} className="animate-spin" />}
                                {reversing ? 'جارٍ التراجع...' : 'تأكيد التراجع الآمن'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
