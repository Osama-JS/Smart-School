import React, { useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    TrendingUp, TrendingDown, Eye, CheckCircle2, History,
    Printer, RotateCcw, X, AlertTriangle, Sparkles, Lock,
    FileText, Sliders, Search, Layers, Scale,
} from 'lucide-react';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} ${symbol}`;

const money = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const scopeLabel = (s) => ({
    structures: 'التسعيرات والخطط فقط',
    invoices: 'الفواتير الصادرة فقط',
    both: 'التسعيرات والفواتير معاً',
}[s] || s);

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
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const [activeTab, setActiveTab] = useState(filters.tab || 'wizard');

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

    const [previewData, setPreviewData] = useState(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [previewError, setPreviewError] = useState('');
    const [previewView, setPreviewView] = useState('structures');
    const [previewSearch, setPreviewSearch] = useState('');
    const [executing, setExecuting] = useState(false);

    const [reverseTarget, setReverseTarget] = useState(null);
    const [reverseReason, setReverseReason] = useState('');
    const [reversing, setReversing] = useState(false);

    const filteredGrades = useMemo(
        () => form.section_id ? grades.filter((g) => String(g.section_id) === String(form.section_id)) : grades,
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
        return rows.filter((r) => (r.student_name || '').toLowerCase().includes(q) || (r.invoice_number || '').toLowerCase().includes(q));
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

    const runPreview = async () => {
        setPreviewLoading(true);
        setPreviewError('');
        setPreviewSearch('');
        try {
            const res = await axios.post(route('finance.fee-adjustments.preview'), {
                ...form,
                value: Number(form.value) || 0,
                rounding_step: Number(form.rounding_step) || 0,
                section_id: form.section_id || null,
                grade_id: form.grade_id || null,
                fee_type_id: form.fee_type_id || null,
            });
            const data = res.data?.data || null;
            setPreviewData(data);
            if (data) {
                setPreviewView(data.structure_rows?.length > 0 ? 'structures' : 'invoices');
            }
        } catch (err) {
            setPreviewError(err?.response?.data?.message || 'تعذر تشغيل معاينة الأثر المالي.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const executeDecision = () => {
        if (!form.reason.trim()) {
            setPreviewError('يجب إدخال سبب قرار الرفع أو الخفض قبل التنفيذ.');
            return;
        }
        setExecuting(true);
        router.post(
            route('finance.fee-adjustments.execute'),
            {
                ...form,
                value: Number(form.value) || 0,
                rounding_step: Number(form.rounding_step) || 0,
                section_id: form.section_id || null,
                grade_id: form.grade_id || null,
                fee_type_id: form.fee_type_id || null,
            },
            {
                onFinish: () => setExecuting(false),
                onSuccess: () => {
                    setPreviewData(null);
                    setActiveTab('batches');
                },
            }
        );
    };

    const submitReverse = (e) => {
        e.preventDefault();
        if (!reverseTarget || !reverseReason.trim()) return;
        setReversing(true);
        router.post(
            route('finance.fee-adjustments.reverse', reverseTarget.id),
            { reason: reverseReason.trim() },
            {
                onFinish: () => setReversing(false),
                onSuccess: () => {
                    setReverseTarget(null);
                    setReverseReason('');
                },
            }
        );
    };

    const applyPageFilter = (patch) => {
        router.get(route('finance.fee-adjustments.index'), { ...filters, ...patch, tab: activeTab }, { preserveState: true });
    };

    const wizardStep = previewData ? 3 : (form.reason.trim() || form.grade_id || form.section_id || form.fee_type_id ? 2 : 1);
    const netDelta = Number(summary.net_delta || 0);

    return (
        <AdminLayout activeMenu="رفع وخفض الرسوم">
            <Head title="رفع وخفض الرسوم الدراسية" />

            <div className="space-y-5">
                {flash?.success && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold">{flash.success}</div>}
                {flash?.error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-bold">{flash.error}</div>}

                {/* 1. Executive Hero Header */}
                <div className="relative overflow-hidden rounded-3xl bg-gradient-to-l from-slate-900 via-amber-950/90 to-slate-900 p-6 text-white shadow-lg border border-amber-900/40">
                    <div className="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-amber-500/15 blur-3xl" />
                    <div className="pointer-events-none absolute -bottom-24 right-16 h-56 w-56 rounded-full bg-emerald-500/10 blur-3xl" />

                    <div className="relative flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-bold">
                                    <Sparkles size={13} /> إدارة القرارات والتسويات المالية
                                </span>
                                <span className="px-2.5 py-1 rounded-full bg-white/10 text-slate-200 text-xs font-semibold">
                                    {setting?.currency_code || 'YER'} ({symbol})
                                </span>
                                {setting?.accounting_lock_date && (
                                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-semibold">
                                        <Lock size={12} /> إقفال حتى {String(setting.accounting_lock_date).slice(0, 10)}
                                    </span>
                                )}
                            </div>
                            <h1 className="text-2xl font-black tracking-tight flex items-center gap-3">
                                <span className="p-2.5 rounded-2xl bg-amber-500/20 text-amber-300 border border-amber-400/20">
                                    <Scale size={23} />
                                </span>
                                رفع وخفض الرسوم الدراسية
                            </h1>
                            <p className="text-xs text-slate-300 max-w-2xl">
                                تنفيذ قرارات الزيادة أو التخفيض بنسبة أو مبلغ ثابت مع التقريب الذكي، معاينة الأثر المالي، ومزامنة الفواتير والأقساط ودفتر الأستاذ.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {canSwitchBranches && branches.length > 1 && (
                                <select
                                    value={filters.branch_id || ''}
                                    onChange={(e) => applyPageFilter({ branch_id: e.target.value })}
                                    className="rounded-xl border border-white/20 bg-white/10 backdrop-blur-sm text-sm px-3 py-2.5 text-white"
                                >
                                    {branches.map((b) => <option key={b.id} value={b.id} className="text-slate-900">{b.name}</option>)}
                                </select>
                            )}
                            <select
                                value={filters.academic_year_id || ''}
                                onChange={(e) => applyPageFilter({ academic_year_id: e.target.value })}
                                className="rounded-xl border border-white/20 bg-white/10 backdrop-blur-sm text-sm px-3 py-2.5 text-white"
                            >
                                {academicYears.map((y) => <option key={y.id} value={y.id} className="text-slate-900">{y.name}</option>)}
                            </select>
                            <Link href={route('finance.invoices.index')} className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/10 border border-white/20 text-white text-sm font-bold hover:bg-white/20 transition">
                                <FileText size={15} /> الفواتير
                            </Link>
                            <Link href={route('finance.settings.index')} className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-emerald-500 text-slate-950 text-sm font-extrabold hover:bg-emerald-400 transition">
                                <Sliders size={15} /> التسعيرة
                            </Link>
                        </div>
                    </div>
                </div>

                {/* 2. Summary KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-indigo-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>إجمالي القرارات</span>
                            <History size={16} className="text-indigo-500" />
                        </div>
                        <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">{summary.total_batches ?? 0}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">{summary.reversed_count ?? 0} متراجع عنها</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-amber-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>قرارات الرفع النشطة</span>
                            <TrendingUp size={16} className="text-amber-500" />
                        </div>
                        <p className="text-2xl font-black text-amber-600 mt-1 tabular-nums">{summary.increase_count ?? 0}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">تسعيرات متأثرة: {summary.affected_structures ?? 0}</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-emerald-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>قرارات الخفض النشطة</span>
                            <TrendingDown size={16} className="text-emerald-500" />
                        </div>
                        <p className="text-2xl font-black text-emerald-600 mt-1 tabular-nums">{summary.decrease_count ?? 0}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">فواتير متأثرة: {summary.affected_invoices ?? 0}</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-sky-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>صافي الأثر المالي الفعلي</span>
                            <Scale size={16} className="text-sky-500" />
                        </div>
                        <p className={`text-lg font-black mt-1.5 tabular-nums truncate ${netDelta >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                            {netDelta >= 0 ? '+' : ''}{money(netDelta, symbol)}
                        </p>
                        <p className="text-[11px] text-slate-400 mt-0.5">للعمليات غير المتراجع عنها</p>
                    </div>
                </div>

                {/* 3. Navigation Tabs */}
                <div className="flex flex-wrap gap-2 bg-white dark:bg-slate-900 p-2 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm">
                    <button onClick={() => setActiveTab('wizard')} className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition ${activeTab === 'wizard' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'}`}>
                        <TrendingUp size={16} /> معالج رفع / خفض الرسوم
                    </button>
                    <button onClick={() => setActiveTab('batches')} className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition ${activeTab === 'batches' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'}`}>
                        <History size={16} /> سجل القرارات ({batches?.total ?? 0})
                    </button>
                </div>

                {/* TAB 1: WIZARD */}
                {activeTab === 'wizard' && (
                    <div className="space-y-5">
                        {/* Stepper */}
                        <div className="bg-white dark:bg-slate-900 px-5 py-3.5 rounded-2xl border border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs font-bold">
                            {[
                                [1, '1. الاتجاه ونطاق التطبيق'],
                                [2, '2. القيمة والتقريب والسبب'],
                                [3, '3. معاينة الأثر والاعتماد'],
                            ].map(([num, label]) => (
                                <div key={num} className={`flex items-center gap-2 ${wizardStep >= num ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400'}`}>
                                    <span className={`w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-black ${wizardStep >= num ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        {num}
                                    </span>
                                    <span>{label}</span>
                                </div>
                            ))}
                        </div>

                        <div className="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm space-y-5">
                            {/* Direction Cards */}
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <button
                                    type="button"
                                    onClick={() => updateForm('direction', 'increase')}
                                    className={`text-right p-4 rounded-2xl border-2 transition flex items-start gap-3 ${
                                        form.direction === 'increase'
                                            ? 'border-amber-500 bg-amber-50/70 dark:bg-amber-900/20'
                                            : 'border-slate-100 dark:border-slate-800 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-2.5 rounded-xl ${form.direction === 'increase' ? 'bg-amber-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        <TrendingUp size={18} />
                                    </div>
                                    <div>
                                        <p className="font-extrabold text-sm text-slate-900 dark:text-white">رفع الرسوم الدراسية (+)</p>
                                        <p className="text-[11px] text-slate-500 mt-0.5">زيادة التسعيرات أو إضافة بند تسوية مدين على الفواتير الصادرة وإعادة توزيع الأقساط.</p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => updateForm('direction', 'decrease')}
                                    className={`text-right p-4 rounded-2xl border-2 transition flex items-start gap-3 ${
                                        form.direction === 'decrease'
                                            ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-900/20'
                                            : 'border-slate-100 dark:border-slate-800 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-2.5 rounded-xl ${form.direction === 'decrease' ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        <TrendingDown size={18} />
                                    </div>
                                    <div>
                                        <p className="font-extrabold text-sm text-slate-900 dark:text-white">خفض الرسوم الدراسية (-)</p>
                                        <p className="text-[11px] text-slate-500 mt-0.5">تخفيض التسعيرات أو إصدار تسوية دائنة (`Credit Note`) على الفواتير الصادرة.</p>
                                    </div>
                                </button>
                            </div>

                            {/* Target Scope Cards */}
                            <div>
                                <label className="text-xs font-bold text-slate-500 mb-2 block">أين يُطبّق القرار؟</label>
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
                                            className={`text-right p-3.5 rounded-xl border transition ${
                                                form.target_scope === val
                                                    ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-900/20'
                                                    : 'border-slate-200 dark:border-slate-800 hover:border-slate-300'
                                            }`}
                                        >
                                            <p className="text-xs font-extrabold text-slate-900 dark:text-white">{title}</p>
                                            <p className="text-[11px] text-slate-500 mt-0.5">{desc}</p>
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">نوع التعديل</label>
                                    <select value={form.adjustment_type} onChange={(e) => updateForm('adjustment_type', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                        <option value="percentage">نسبة مئوية (%)</option>
                                        <option value="fixed">مبلغ ثابت ({symbol})</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">القيمة</label>
                                    <input type="number" min={0.01} step="0.01" value={form.value} onChange={(e) => updateForm('value', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm font-bold" />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">التقريب لأقرب</label>
                                    <select value={form.rounding_step} onChange={(e) => updateForm('rounding_step', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                        <option value={0}>بدون تقريب</option>
                                        <option value={100}>100 {symbol}</option>
                                        <option value={500}>500 {symbol}</option>
                                        <option value={1000}>1,000 {symbol}</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">تاريخ السريان</label>
                                    <input type="date" value={form.effective_date} onChange={(e) => updateForm('effective_date', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <select value={form.section_id} onChange={(e) => updateForm('section_id', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">كل المراحل</option>
                                    {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                                <select value={form.grade_id} onChange={(e) => updateForm('grade_id', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">كل الصفوف</option>
                                    {filteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                </select>
                                <select value={form.fee_type_id} onChange={(e) => updateForm('fee_type_id', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">كل بنود الرسوم</option>
                                    {feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}
                                </select>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <input placeholder="رقم القرار الإداري (اختياري)" value={form.decision_ref} onChange={(e) => updateForm('decision_ref', e.target.value)} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                <input required placeholder="سبب قرار الرفع أو الخفض (إلزامي)..." value={form.reason} onChange={(e) => updateForm('reason', e.target.value)} className="md:col-span-2 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                            </div>

                            <div className="flex justify-end pt-2 border-t border-slate-100 dark:border-slate-800">
                                <button type="button" onClick={runPreview} disabled={previewLoading} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 dark:bg-indigo-600 text-white text-sm font-bold disabled:opacity-50 shadow-sm">
                                    <Eye size={16} /> {previewLoading ? 'جارٍ حساب الأثر...' : 'معاينة الأثر المالي قبل الاعتماد'}
                                </button>
                            </div>
                            {previewError && <div className="p-3 rounded-xl bg-rose-50 text-rose-700 text-sm font-semibold border border-rose-200">{previewError}</div>}
                        </div>

                        {/* Preview Results */}
                        {previewData && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-indigo-500">
                                        <div className="text-xs text-slate-500 font-bold">التسعيرات/الخطط</div>
                                        <div className="text-2xl font-black text-indigo-600 tabular-nums mt-1">{previewData.summary.structures_count}</div>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-sky-500">
                                        <div className="text-xs text-slate-500 font-bold">الفواتير الصادرة</div>
                                        <div className="text-2xl font-black text-sky-600 tabular-nums mt-1">{previewData.summary.invoices_count}</div>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-slate-400">
                                        <div className="text-xs text-slate-500 font-bold">الإجمالي قبل</div>
                                        <div className="text-lg font-black tabular-nums mt-1.5">{fmt(previewData.summary.total_before, symbol)}</div>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-slate-700">
                                        <div className="text-xs text-slate-500 font-bold">الإجمالي بعد</div>
                                        <div className="text-lg font-black text-slate-900 dark:text-white tabular-nums mt-1.5">{fmt(previewData.summary.total_after, symbol)}</div>
                                    </div>
                                    <div className={`p-4 rounded-2xl border border-t-4 ${previewData.summary.total_delta >= 0 ? 'bg-amber-50 border-amber-200 border-t-amber-500 text-amber-800' : 'bg-emerald-50 border-emerald-200 border-t-emerald-500 text-emerald-800'}`}>
                                        <div className="text-xs font-extrabold">صافي الفرق المالي</div>
                                        <div className="text-lg font-black tabular-nums mt-1.5">{previewData.summary.total_delta >= 0 ? '+' : ''}{fmt(previewData.summary.total_delta, symbol)}</div>
                                    </div>
                                </div>

                                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 p-4 border-b border-slate-100 dark:border-slate-800">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {previewData.structure_rows.length > 0 && (
                                                <button type="button" onClick={() => setPreviewView('structures')} className={`px-3 py-1.5 rounded-xl text-xs font-bold ${previewView === 'structures' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600'}`}>
                                                    <Layers size={13} className="inline ml-1" /> التسعيرات والخطط ({previewData.structure_rows.length})
                                                </button>
                                            )}
                                            {previewData.invoice_rows.length > 0 && (
                                                <button type="button" onClick={() => setPreviewView('invoices')} className={`px-3 py-1.5 rounded-xl text-xs font-bold ${previewView === 'invoices' ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600'}`}>
                                                    <FileText size={13} className="inline ml-1" /> الفواتير الصادرة ({previewData.invoice_rows.length})
                                                </button>
                                            )}
                                            <div className="relative">
                                                <Search size={13} className="absolute right-2.5 top-2 text-slate-400" />
                                                <input placeholder="بحث..." value={previewSearch} onChange={(e) => setPreviewSearch(e.target.value)} className="pr-7 pl-2.5 py-1 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs" />
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            disabled={executing || (previewData.summary.structures_count + previewData.summary.invoices_count === 0)}
                                            onClick={executeDecision}
                                            className="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 text-white text-sm font-extrabold hover:bg-emerald-700 disabled:opacity-50 shadow-sm"
                                        >
                                            <CheckCircle2 size={16} /> {executing ? 'جارٍ التنفيذ...' : 'اعتماد وتنفيذ القرار الآن'}
                                        </button>
                                    </div>

                                    {previewView === 'structures' && previewData.structure_rows.length > 0 && (
                                        <div className="overflow-x-auto max-h-80">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800 sticky top-0">
                                                    <tr><th className="px-4 py-2.5">التسعيرة / الخطة</th><th className="px-4 py-2.5">القديم</th><th className="px-4 py-2.5">الجديد</th><th className="px-4 py-2.5">الفرق</th></tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {visibleStructureRows.map((r, i) => (
                                                        <tr key={i} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                                            <td className="px-4 py-2.5 font-semibold">{r.label}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">{fmt(r.old_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 font-bold tabular-nums">{fmt(r.new_amount, symbol)}</td>
                                                            <td className={`px-4 py-2.5 font-extrabold tabular-nums ${r.delta_amount >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>{r.delta_amount >= 0 ? '+' : ''}{fmt(r.delta_amount, symbol)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}

                                    {previewView === 'invoices' && previewData.invoice_rows.length > 0 && (
                                        <div className="overflow-x-auto max-h-80">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800 sticky top-0">
                                                    <tr><th className="px-4 py-2.5">رقم الفاتورة</th><th className="px-4 py-2.5">الطالب</th><th className="px-4 py-2.5">الصف</th><th className="px-4 py-2.5">الصافي القديم</th><th className="px-4 py-2.5">الصافي الجديد</th><th className="px-4 py-2.5">الفرق</th></tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {visibleInvoiceRows.map((r, i) => (
                                                        <tr key={i} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                                            <td className="px-4 py-2.5 font-bold tabular-nums">{r.invoice_number}</td>
                                                            <td className="px-4 py-2.5 font-semibold">{r.student_name}</td>
                                                            <td className="px-4 py-2.5 text-slate-500">{r.grade_name}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">{fmt(r.old_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 font-bold tabular-nums">{fmt(r.new_amount, symbol)}</td>
                                                            <td className={`px-4 py-2.5 font-extrabold tabular-nums ${r.delta_amount >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>{r.delta_amount >= 0 ? '+' : ''}{fmt(r.delta_amount, symbol)}</td>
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
                    <div className="space-y-4">
                        <div className="bg-white dark:bg-slate-900 p-3.5 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap gap-1.5 text-xs font-bold">
                                {[
                                    ['', 'الكل'],
                                    ['increase', 'رفع (+)'],
                                    ['decrease', 'خفض (-)'],
                                ].map(([k, lbl]) => (
                                    <button key={k || 'all-dir'} type="button" onClick={() => applyPageFilter({ direction: k })} className={`px-3 py-1.5 rounded-xl ${String(filters.direction || '') === k ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'}`}>
                                        {lbl}
                                    </button>
                                ))}
                            </div>
                            <div className="flex flex-wrap gap-1.5 text-xs font-bold">
                                {[
                                    ['', 'كل الحالات'],
                                    ['completed', 'منفذة'],
                                    ['reversed', 'متراجع عنها'],
                                ].map(([k, lbl]) => (
                                    <button key={k || 'all-st'} type="button" onClick={() => applyPageFilter({ status: k })} className={`px-3 py-1.5 rounded-xl ${String(filters.status || '') === k ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'}`}>
                                        {lbl}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800 text-xs">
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
                                            <tr><td colSpan={7} className="text-center py-10 text-slate-400">لا توجد قرارات رفع أو خفض مسجلة</td></tr>
                                        ) : batches.data.map((b) => (
                                            <tr key={b.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-3 font-extrabold">
                                                    {b.batch_number}
                                                    {b.decision_ref && <span className="block text-[11px] font-normal text-slate-400">قرار: {b.decision_ref}</span>}
                                                    {b.creator?.name && <span className="block text-[11px] font-normal text-slate-400">{b.creator.name}</span>}
                                                </td>
                                                <td className="px-4 py-3 text-xs font-bold">
                                                    <span className={`px-2.5 py-0.5 rounded-full ${b.direction === 'increase' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'}`}>
                                                        {b.direction === 'increase' ? 'رفع' : 'خفض'} {b.value} {b.adjustment_type === 'percentage' ? '%' : symbol}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-xs text-slate-500">{scopeLabel(b.target_scope)}</td>
                                                <td className="px-4 py-3 text-xs tabular-nums">تسعيرات: <strong>{b.affected_structures_count}</strong> | فواتير: <strong>{b.affected_invoices_count}</strong></td>
                                                <td className="px-4 py-3 text-xs font-bold tabular-nums">
                                                    {fmt(b.total_before, '')} → {fmt(b.total_after, '')}
                                                    <span className={`block ${Number(b.total_delta) >= 0 ? 'text-amber-600' : 'text-emerald-600'}`}>
                                                        ({Number(b.total_delta) >= 0 ? '+' : ''}{fmt(b.total_delta, symbol)})
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className={`px-2.5 py-0.5 rounded-full text-xs font-bold ${b.status === 'reversed' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'}`}>
                                                        {b.status === 'reversed' ? 'متراجع عنها' : 'منفذة'}
                                                    </span>
                                                    {b.reversal_reason && <span className="block text-[10px] text-rose-500 mt-0.5 max-w-[150px] truncate" title={b.reversal_reason}>{b.reversal_reason}</span>}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex gap-3">
                                                        <a href={route('finance.fee-adjustments.pdf', b.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-emerald-600 hover:underline"><Printer size={14} /> PDF</a>
                                                        {b.status !== 'reversed' && (
                                                            <button type="button" onClick={() => setReverseTarget(b)} className="inline-flex items-center gap-1 text-xs font-bold text-rose-600 hover:underline"><RotateCcw size={14} /> تراجع</button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {batches?.links && batches.links.length > 3 && (
                                <div className="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                                    <div className="text-slate-500">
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
                                                className={`px-3 py-1.5 rounded-lg font-bold transition ${
                                                    link.active
                                                        ? 'bg-indigo-600 text-white'
                                                        : link.url
                                                            ? 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200'
                                                            : 'text-slate-300 dark:text-slate-600 cursor-not-allowed'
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

            {/* Reverse Modal */}
            {reverseTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form onSubmit={submitReverse} className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-4 shadow-xl">
                        <div className="flex justify-between items-center">
                            <h3 className="font-extrabold flex items-center gap-2 text-rose-600"><AlertTriangle size={18} /> التراجع الآمن عن {reverseTarget.batch_number}</h3>
                            <button type="button" onClick={() => setReverseTarget(null)}><X size={18} /></button>
                        </div>
                        <p className="text-xs text-slate-600 dark:text-slate-300">سيتم استعادة الأسعار الأصلية لجميع التسعيرات والخطط المتأثرة وعكس قيود التسوية على الفواتير الصادرة.</p>
                        <textarea required rows={3} placeholder="اذكر سبب التراجع..." value={reverseReason} onChange={(e) => setReverseReason(e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                        <button type="submit" disabled={reversing} className="w-full py-2.5 rounded-xl bg-rose-600 text-white font-bold text-sm disabled:opacity-50">
                            {reversing ? 'جارٍ التراجع...' : 'تأكيد التراجع الآمن'}
                        </button>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
