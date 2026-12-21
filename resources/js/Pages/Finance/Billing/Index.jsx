import React, { useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    Layers, Eye, CheckCircle2, AlertTriangle, Users, History,
    Printer, Bell, RotateCcw, PlusCircle, X, Filter, ArrowLeft,
    Sparkles, Lock, FileText, Sliders, Search, CheckSquare, Percent,
} from 'lucide-react';

const batchStatusBadge = (status) => {
    const map = {
        completed: ['مكتملة', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'],
        partially_reversed: ['تراجع جزئي', 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'],
        reversed: ['متراجع عنها', 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'],
    };
    const [label, cls] = map[status] || [status, 'bg-slate-100 text-slate-600'];
    return <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold ${cls}`}>{label}</span>;
};

const rowStatusBadge = (status, label) => {
    const map = {
        ready: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
        already_billed: 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
        no_pricing: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        no_active_invoice: 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
    };
    return <span className={`px-2 py-0.5 rounded-full text-[11px] font-bold ${map[status] || 'bg-slate-100 text-slate-600'}`}>{label}</span>;
};

const fmt = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
const money = (n, symbol = 'ريال') => `${Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

export default function FinanceBillingIndex({
    batches,
    batchSummary = {},
    unbilledStudents = [],
    academicYears = [],
    sections = [],
    grades = [],
    divisions = [],
    feePlans = [],
    discountPlans = [],
    installmentPlans = [],
    feeTypes = [],
    setting,
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const [activeTab, setActiveTab] = useState(filters.tab || 'wizard');
    const symbol = setting?.currency_symbol || 'ريال';

    const [form, setForm] = useState({
        branch_id: filters.branch_id || '',
        academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
        mode: 'annual',
        supplementary_mode: 'append_existing',
        section_id: '',
        grade_id: '',
        division_id: '',
        fee_plan_id: '',
        discount_plan_id: discountPlans.find((p) => p.is_default)?.id || '',
        installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        fee_type_id: '',
        amount: '',
        item_description: '',
        issue_date: new Date().toISOString().slice(0, 10),
        due_date: new Date().toISOString().slice(0, 10),
        proration_percent: 100,
        apply_sibling_discount: true,
        include_carry_forward: false,
        notify_parents: true,
        notes: '',
        student_ids: [],
    });

    const [previewData, setPreviewData] = useState(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [previewError, setPreviewError] = useState('');
    const [excludedIds, setExcludedIds] = useState([]);
    const [executing, setExecuting] = useState(false);

    // Preview table local filters
    const [previewStatusFilter, setPreviewStatusFilter] = useState('all');
    const [previewSearch, setPreviewSearch] = useState('');

    // Unbilled local search & selection
    const [unbilledSearch, setUnbilledSearch] = useState('');
    const [selectedUnbilledIds, setSelectedUnbilledIds] = useState([]);

    // Reverse modal
    const [reverseTarget, setReverseTarget] = useState(null);
    const [reverseReason, setReverseReason] = useState('');
    const [reversing, setReversing] = useState(false);

    const filteredGrades = useMemo(
        () => form.section_id ? grades.filter((g) => String(g.section_id) === String(form.section_id)) : grades,
        [grades, form.section_id]
    );
    const filteredDivisions = useMemo(
        () => form.grade_id ? divisions.filter((d) => String(d.grade_id) === String(form.grade_id)) : divisions,
        [divisions, form.grade_id]
    );

    const unbilledFilteredGrades = useMemo(
        () => filters.unbilled_section_id ? grades.filter((g) => String(g.section_id) === String(filters.unbilled_section_id)) : grades,
        [grades, filters.unbilled_section_id]
    );
    const unbilledFilteredDivisions = useMemo(
        () => filters.unbilled_grade_id ? divisions.filter((d) => String(d.grade_id) === String(filters.unbilled_grade_id)) : divisions,
        [divisions, filters.unbilled_grade_id]
    );

    const visibleUnbilledStudents = useMemo(() => {
        const q = unbilledSearch.trim().toLowerCase();
        if (!q) return unbilledStudents;
        return unbilledStudents.filter(
            (s) => (s.student_name || '').toLowerCase().includes(q) || (s.username || '').toLowerCase().includes(q)
        );
    }, [unbilledStudents, unbilledSearch]);

    const visiblePreviewRows = useMemo(() => {
        if (!previewData?.rows) return [];
        const q = previewSearch.trim().toLowerCase();
        return previewData.rows.filter((r) => {
            if (previewStatusFilter !== 'all' && r.status !== previewStatusFilter) return false;
            if (q && !(r.student_name || '').toLowerCase().includes(q) && !(r.username || '').toLowerCase().includes(q)) return false;
            return true;
        });
    }, [previewData, previewStatusFilter, previewSearch]);

    const readyRowsAfterExclusions = useMemo(
        () => (previewData?.rows || []).filter((r) => r.status === 'ready' && !excludedIds.includes(r.student_id)),
        [previewData, excludedIds]
    );

    const dynamicNetAfterExclusions = useMemo(
        () => readyRowsAfterExclusions.reduce((acc, r) => acc + Number(r.net || 0), 0),
        [readyRowsAfterExclusions]
    );

    const updateForm = (key, value) => {
        setForm((prev) => ({
            ...prev,
            [key]: value,
            ...(key === 'section_id' ? { grade_id: '', division_id: '' } : {}),
            ...(key === 'grade_id' ? { division_id: '' } : {}),
        }));
        setPreviewData(null);
        setPreviewError('');
    };

    const runPreview = async (overrideStudentIds = null) => {
        setPreviewLoading(true);
        setPreviewError('');
        setExcludedIds([]);
        setPreviewStatusFilter('all');
        setPreviewSearch('');
        try {
            const payload = {
                ...form,
                student_ids: overrideStudentIds !== null ? overrideStudentIds : form.student_ids,
                fee_plan_id: form.fee_plan_id || null,
                discount_plan_id: form.discount_plan_id || null,
                installment_plan_id: form.installment_plan_id || null,
                section_id: form.section_id || null,
                grade_id: form.grade_id || null,
                division_id: form.division_id || null,
                fee_type_id: form.fee_type_id || null,
                amount: form.amount === '' ? null : Number(form.amount),
                proration_percent: Number(form.proration_percent) || 100,
            };
            const res = await axios.post(route('finance.billing.preview'), payload);
            setPreviewData(res.data?.data || null);
        } catch (err) {
            setPreviewError(err?.response?.data?.message || 'تعذر تشغيل المعاينة. تحقق من المدخلات.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const toggleExclude = (studentId) => {
        setExcludedIds((prev) =>
            prev.includes(studentId) ? prev.filter((id) => id !== studentId) : [...prev, studentId]
        );
    };

    const selectAllReady = () => setExcludedIds([]);
    const clearAllReady = () => {
        const allReadyIds = (previewData?.rows || []).filter((r) => r.status === 'ready').map((r) => r.student_id);
        setExcludedIds(allReadyIds);
    };

    const executeBatch = () => {
        if (readyRowsAfterExclusions.length === 0) return;

        setExecuting(true);
        router.post(
            route('finance.billing.execute'),
            {
                ...form,
                fee_plan_id: form.fee_plan_id || null,
                discount_plan_id: form.discount_plan_id || null,
                installment_plan_id: form.installment_plan_id || null,
                section_id: form.section_id || null,
                grade_id: form.grade_id || null,
                division_id: form.division_id || null,
                fee_type_id: form.fee_type_id || null,
                amount: form.amount === '' ? null : Number(form.amount),
                proration_percent: Number(form.proration_percent) || 100,
                excluded_student_ids: excludedIds,
            },
            {
                onFinish: () => setExecuting(false),
                onSuccess: () => {
                    setPreviewData(null);
                    setExcludedIds([]);
                    setForm((prev) => ({ ...prev, student_ids: [] }));
                    setActiveTab('batches');
                },
            }
        );
    };

    const applyPageFilter = (patch) => {
        router.get(route('finance.billing.index'), { ...filters, ...patch, tab: activeTab }, { preserveState: true });
    };

    const transferUnbilledToWizard = () => {
        if (selectedUnbilledIds.length === 0) return;
        const ids = [...selectedUnbilledIds];
        setForm((prev) => ({
            ...prev,
            mode: 'annual',
            section_id: '',
            grade_id: '',
            division_id: '',
            student_ids: ids,
        }));
        setActiveTab('wizard');
        setTimeout(() => runPreview(ids), 50);
    };

    const submitReverse = (e) => {
        e.preventDefault();
        if (!reverseTarget || !reverseReason.trim()) return;
        setReversing(true);
        router.post(
            route('finance.billing.batches.reverse', reverseTarget.id),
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

    const notifyBatch = (batch) => {
        router.post(route('finance.billing.batches.notify', batch.id), {}, { preserveScroll: true });
    };

    const wizardStep = previewData ? 3 : (form.fee_plan_id || form.fee_type_id || form.grade_id || form.section_id || form.student_ids.length > 0 ? 2 : 1);

    return (
        <AdminLayout activeMenu="إنزال الرسوم الدراسية">
            <Head title="إنزال الرسوم الدراسية والدفعات" />

            <div className="space-y-5">
                {flash?.success && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold">{flash.success}</div>}
                {flash?.error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-bold">{flash.error}</div>}

                {/* 1. Executive Hero Header */}
                <div className="relative overflow-hidden rounded-3xl bg-gradient-to-l from-slate-900 via-indigo-950 to-slate-900 p-6 text-white shadow-lg border border-indigo-900/40">
                    <div className="pointer-events-none absolute -top-24 -left-24 h-64 w-64 rounded-full bg-indigo-500/15 blur-3xl" />
                    <div className="pointer-events-none absolute -bottom-24 right-16 h-56 w-56 rounded-full bg-emerald-500/10 blur-3xl" />

                    <div className="relative flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-indigo-500/20 border border-indigo-400/30 text-indigo-200 text-xs font-bold">
                                    <Sparkles size={13} /> محرك الإنزال الآمن والدفعات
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
                                <span className="p-2.5 rounded-2xl bg-indigo-500/20 text-indigo-300 border border-indigo-400/20">
                                    <Layers size={23} />
                                </span>
                                إنزال الرسوم الدراسية والدفعات
                            </h1>
                            <p className="text-xs text-slate-300 max-w-2xl">
                                معاينة الأثر المالي قبل التنفيذ (Dry-Run)، إنزال أساسي أو بنود إضافية، احتساب جزئي، متابعة غير المفوترين، والتراجع الآمن.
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
                                <Sliders size={15} /> التسعيرة والخطط
                            </Link>
                        </div>
                    </div>
                </div>

                {/* 2. Summary KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-indigo-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>دفعات الإنزال</span>
                            <History size={16} className="text-indigo-500" />
                        </div>
                        <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">{batchSummary.total_batches ?? 0}</p>
                        <p className="text-[11px] text-emerald-600 font-bold mt-0.5">{batchSummary.completed_batches ?? 0} مكتملة</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-sky-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>الفواتير المُصدرة / المُحدّثة</span>
                            <FileText size={16} className="text-sky-500" />
                        </div>
                        <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">
                            {batchSummary.total_created_invoices ?? 0}
                            <span className="text-xs font-bold text-slate-400 mr-2">(+{batchSummary.total_updated_invoices ?? 0} تحديث)</span>
                        </p>
                        <p className="text-[11px] text-slate-400 mt-0.5">عبر دفعات العام المحدد</p>
                    </div>

                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-emerald-500 shadow-sm">
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>إجمالي المبالغ المُنزلة</span>
                            <CheckCircle2 size={16} className="text-emerald-500" />
                        </div>
                        <p className="text-lg font-black text-emerald-600 mt-1.5 tabular-nums truncate">{money(batchSummary.total_billed_amount, symbol)}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">صافي الدفعات الفعالة</p>
                    </div>

                    <button
                        type="button"
                        onClick={() => setActiveTab('unbilled')}
                        className="text-right bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-amber-500 shadow-sm hover:shadow-md transition"
                    >
                        <div className="flex items-center justify-between text-xs text-slate-500 font-bold">
                            <span>طلاب غير مفوترين</span>
                            <Users size={16} className="text-amber-500" />
                        </div>
                        <p className="text-2xl font-black text-amber-600 mt-1 tabular-nums">{unbilledStudents.length}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">
                            {batchSummary.pending_notifications_count > 0
                                ? `${batchSummary.pending_notifications_count} دفعة بإشعارات مؤجلة`
                                : 'انقر لعرض القائمة وإنزال رسومهم'}
                        </p>
                    </button>
                </div>

                {/* 3. Navigation Tabs */}
                <div className="flex flex-wrap gap-2 bg-white dark:bg-slate-900 p-2 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm">
                    {[
                        ['wizard', 'معالج إنزال الرسوم', Layers],
                        ['unbilled', `الطلاب غير المفوترين (${unbilledStudents.length})`, Users],
                        ['batches', `سجل دفعات الإنزال (${batches?.total ?? 0})`, History],
                    ].map(([id, label, Icon]) => (
                        <button
                            key={id}
                            onClick={() => setActiveTab(id)}
                            className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition ${
                                activeTab === id
                                    ? 'bg-indigo-600 text-white shadow-sm'
                                    : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                            }`}
                        >
                            <Icon size={16} /> {label}
                        </button>
                    ))}
                </div>

                {/* TAB 1: WIZARD */}
                {activeTab === 'wizard' && (
                    <div className="space-y-5">
                        {/* Stepper */}
                        <div className="bg-white dark:bg-slate-900 px-5 py-3.5 rounded-2xl border border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs font-bold">
                            {[
                                [1, '1. نوع الإنزال والنطاق'],
                                [2, '2. الخطط والاحتساب الجزئي'],
                                [3, '3. المعاينة والاستثناء والاعتماد'],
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
                            {/* Mode Cards */}
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <button
                                    type="button"
                                    onClick={() => updateForm('mode', 'annual')}
                                    className={`text-right p-4 rounded-2xl border-2 transition flex items-start gap-3 ${
                                        form.mode === 'annual'
                                            ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-900/20'
                                            : 'border-slate-100 dark:border-slate-800 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-2.5 rounded-xl ${form.mode === 'annual' ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        <Layers size={18} />
                                    </div>
                                    <div>
                                        <p className="font-extrabold text-sm text-slate-900 dark:text-white">إنزال رسوم أساسية (سنوية / فصلية)</p>
                                        <p className="text-[11px] text-slate-500 mt-0.5">إصدار فواتير جديدة للطلاب غير المفوترين وفق خطة الرسوم أو مصفوفة الصفوف.</p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => updateForm('mode', 'supplementary')}
                                    className={`text-right p-4 rounded-2xl border-2 transition flex items-start gap-3 ${
                                        form.mode === 'supplementary'
                                            ? 'border-sky-500 bg-sky-50/70 dark:bg-sky-900/20'
                                            : 'border-slate-100 dark:border-slate-800 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-2.5 rounded-xl ${form.mode === 'supplementary' ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        <PlusCircle size={18} />
                                    </div>
                                    <div>
                                        <p className="font-extrabold text-sm text-slate-900 dark:text-white">إنزال بند إضافي جماعي</p>
                                        <p className="text-[11px] text-slate-500 mt-0.5">إضافة بند مواصلات أو نشاط أو رحلة على فواتير قائمة أو كفواتير ملحقة مستقلة.</p>
                                    </div>
                                </button>
                            </div>

                            {form.student_ids.length > 0 && (
                                <div className="flex items-center justify-between px-4 py-2.5 rounded-xl bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 text-xs font-bold border border-amber-200 dark:border-amber-800">
                                    <span>نطاق محدد يدوياً: {form.student_ids.length} طالب (من قائمة غير المفوترين)</span>
                                    <button type="button" onClick={() => updateForm('student_ids', [])} className="inline-flex items-center gap-1 hover:text-rose-600"><X size={14} /> إلغاء التحديد اليدوي</button>
                                </div>
                            )}

                            {/* Scope Fields */}
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">المرحلة</label>
                                    <select value={form.section_id} onChange={(e) => updateForm('section_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                        <option value="">كل المراحل</option>
                                        {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">الصف</label>
                                    <select value={form.grade_id} onChange={(e) => updateForm('grade_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                        <option value="">كل الصفوف</option>
                                        {filteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">الشعبة</label>
                                    <select value={form.division_id} onChange={(e) => updateForm('division_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                        <option value="">كل الشعب</option>
                                        {filteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-slate-500 mb-1 block">تاريخ الإصدار</label>
                                    <input type="date" value={form.issue_date} onChange={(e) => updateForm('issue_date', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                </div>
                            </div>

                            {form.mode === 'annual' ? (
                                <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">خطة الرسوم (اختياري)</label>
                                        <select value={form.fee_plan_id} onChange={(e) => updateForm('fee_plan_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                            <option value="">حسب مصفوفة تسعيرة الصف تلقائياً</option>
                                            {feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">خطة التخفيضات</label>
                                        <select value={form.discount_plan_id} onChange={(e) => updateForm('discount_plan_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                            <option value="">السياسة الافتراضية للفرع</option>
                                            {discountPlans.map((dp) => <option key={dp.id} value={dp.id}>{dp.name}</option>)}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">خطة التقسيط</label>
                                        <select value={form.installment_plan_id} onChange={(e) => updateForm('installment_plan_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                            <option value="">الافتراضية / دفعة واحدة</option>
                                            {installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 flex items-center gap-1"><Percent size={12} /> الاحتساب الجزئي (يستثني المرة الواحدة)</label>
                                        <div className="flex gap-1">
                                            {[100, 50, 25].map((pct) => (
                                                <button
                                                    key={pct}
                                                    type="button"
                                                    onClick={() => updateForm('proration_percent', pct)}
                                                    className={`px-2.5 py-2 rounded-xl text-xs font-bold border ${Number(form.proration_percent) === pct ? 'bg-indigo-600 text-white border-indigo-600' : 'border-slate-200 dark:border-slate-700'}`}
                                                >
                                                    {pct}%
                                                </button>
                                            ))}
                                            <input
                                                type="number"
                                                min={1}
                                                max={100}
                                                value={form.proration_percent}
                                                onChange={(e) => updateForm('proration_percent', e.target.value)}
                                                className="w-16 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-2 py-2 text-sm text-center"
                                            />
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">بند الرسوم الإضافي</label>
                                        <select value={form.fee_type_id} onChange={(e) => updateForm('fee_type_id', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                            <option value="">اختر البند...</option>
                                            {feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">المبلغ (فارغ = من التسعيرة)</label>
                                        <input type="number" min={0} step="0.01" placeholder="تلقائي من التسعيرة" value={form.amount} onChange={(e) => updateForm('amount', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                    </div>
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">طريقة الإنزال</label>
                                        <select value={form.supplementary_mode} onChange={(e) => updateForm('supplementary_mode', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                            <option value="append_existing">إضافة على الفاتورة النشطة الحالية</option>
                                            <option value="separate_invoice">إصدار فاتورة ملحقة مستقلة</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label className="text-xs font-bold text-slate-500 mb-1 block">وصف البند (اختياري)</label>
                                        <input type="text" placeholder="مثال: رحلة الفصل الأول" value={form.item_description} onChange={(e) => updateForm('item_description', e.target.value)} className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm" />
                                    </div>
                                </div>
                            )}

                            <div className="flex flex-wrap items-center justify-between gap-4 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <div className="flex flex-wrap gap-4 text-xs font-semibold">
                                    {form.mode === 'annual' && (
                                        <>
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input type="checkbox" checked={form.apply_sibling_discount} onChange={(e) => updateForm('apply_sibling_discount', e.target.checked)} />
                                                تطبيق سياسة التخفيضات التلقائية
                                            </label>
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input type="checkbox" checked={form.include_carry_forward} onChange={(e) => updateForm('include_carry_forward', e.target.checked)} />
                                                ترحيل المتأخرات السابقة
                                            </label>
                                        </>
                                    )}
                                    <label className="flex items-center gap-2 cursor-pointer text-indigo-700 dark:text-indigo-400">
                                        <input type="checkbox" checked={form.notify_parents} onChange={(e) => updateForm('notify_parents', e.target.checked)} />
                                        إرسال إشعارات أولياء الأمور فوراً (ألغِ للتأجيل)
                                    </label>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => runPreview()}
                                    disabled={previewLoading}
                                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 dark:bg-indigo-600 text-white text-sm font-bold hover:opacity-90 disabled:opacity-50 shadow-sm"
                                >
                                    <Eye size={16} /> {previewLoading ? 'جارٍ تشغيل المعاينة...' : 'معاينة الأثر المالي قبل الإنزال'}
                                </button>
                            </div>
                            {previewError && (
                                <div className="p-3 rounded-xl bg-rose-50 text-rose-700 text-sm font-semibold border border-rose-200">{previewError}</div>
                            )}
                        </div>

                        {/* Preview Result */}
                        {previewData && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-emerald-500">
                                        <div className="text-xs text-slate-500 font-bold">المؤهلون للإنزال</div>
                                        <div className="text-2xl font-black text-emerald-600 tabular-nums mt-1">{readyRowsAfterExclusions.length}</div>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-slate-400">
                                        <div className="text-xs text-slate-500 font-bold">مفوترون مسبقاً</div>
                                        <div className="text-2xl font-black text-slate-500 tabular-nums mt-1">{previewData.summary.already_billed_count}</div>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-amber-500">
                                        <div className="text-xs text-slate-500 font-bold">بدون تسعيرة / فاتورة</div>
                                        <div className="text-2xl font-black text-amber-600 tabular-nums mt-1">{previewData.summary.no_pricing_count + previewData.summary.no_active_invoice_count}</div>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 border-t-4 border-t-sky-500">
                                        <div className="text-xs text-slate-500 font-bold">إجمالي الخصومات</div>
                                        <div className="text-lg font-black text-sky-600 tabular-nums mt-1.5">{fmt(previewData.summary.total_discount)} {symbol}</div>
                                    </div>
                                    <div className="bg-emerald-50 dark:bg-emerald-900/20 p-4 rounded-2xl border border-emerald-200 dark:border-emerald-800 border-t-4 border-t-emerald-600">
                                        <div className="text-xs text-emerald-700 dark:text-emerald-300 font-extrabold">الصافي الفعلي للدفعة</div>
                                        <div className="text-lg font-black text-emerald-700 dark:text-emerald-300 tabular-nums mt-1.5">{fmt(dynamicNetAfterExclusions)} {symbol}</div>
                                    </div>
                                </div>

                                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden">
                                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 p-4 border-b border-slate-100 dark:border-slate-800">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {[
                                                ['all', `الكل (${previewData.rows.length})`],
                                                ['ready', `جاهز (${previewData.summary.ready_count})`],
                                                ['already_billed', `مفوتر (${previewData.summary.already_billed_count})`],
                                                ['no_pricing', `بلا تسعيرة (${previewData.summary.no_pricing_count})`],
                                            ].map(([k, lbl]) => (
                                                <button
                                                    key={k}
                                                    type="button"
                                                    onClick={() => setPreviewStatusFilter(k)}
                                                    className={`px-3 py-1 rounded-xl text-xs font-bold ${previewStatusFilter === k ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'}`}
                                                >
                                                    {lbl}
                                                </button>
                                            ))}
                                            <div className="relative">
                                                <Search size={13} className="absolute right-2.5 top-2 text-slate-400" />
                                                <input
                                                    placeholder="تصفية بالاسم..."
                                                    value={previewSearch}
                                                    onChange={(e) => setPreviewSearch(e.target.value)}
                                                    className="pr-7 pl-2.5 py-1 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs"
                                                />
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            <button type="button" onClick={selectAllReady} className="px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-xs font-bold hover:bg-slate-200">تحديد كل الجاهزين</button>
                                            <button type="button" onClick={clearAllReady} className="px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-xs font-bold hover:bg-slate-200">إلغاء الكل</button>
                                            <button
                                                type="button"
                                                disabled={executing || readyRowsAfterExclusions.length === 0}
                                                onClick={executeBatch}
                                                className="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 text-white text-sm font-extrabold hover:bg-emerald-700 disabled:opacity-50 shadow-sm"
                                            >
                                                <CheckCircle2 size={16} /> {executing ? 'جارٍ التنفيذ...' : `اعتماد وإنزال الرسوم (${readyRowsAfterExclusions.length})`}
                                            </button>
                                        </div>
                                    </div>

                                    <div className="overflow-x-auto max-h-[460px]">
                                        <table className="w-full text-sm text-right">
                                            <thead className="bg-slate-50 dark:bg-slate-800 text-xs sticky top-0">
                                                <tr>
                                                    <th className="px-3 py-2.5">شمل</th>
                                                    <th className="px-3 py-2.5">الطالب</th>
                                                    <th className="px-3 py-2.5">الصف / الشعبة</th>
                                                    <th className="px-3 py-2.5">الوصف</th>
                                                    <th className="px-3 py-2.5">البنود</th>
                                                    <th className="px-3 py-2.5">الإجمالي</th>
                                                    <th className="px-3 py-2.5">الخصم</th>
                                                    <th className="px-3 py-2.5">الصافي</th>
                                                    <th className="px-3 py-2.5">الحالة</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {visiblePreviewRows.map((row) => {
                                                    const isReady = row.status === 'ready';
                                                    const isExcluded = excludedIds.includes(row.student_id);
                                                    return (
                                                        <tr key={row.student_id} className={isExcluded ? 'opacity-45 line-through bg-slate-50/50' : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/40'}>
                                                            <td className="px-3 py-2.5">
                                                                {isReady && (
                                                                    <input type="checkbox" checked={!isExcluded} onChange={() => toggleExclude(row.student_id)} />
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-2.5 font-semibold">{row.student_name}</td>
                                                            <td className="px-3 py-2.5 text-slate-500 text-xs">{row.grade_name} / {row.division_name}</td>
                                                            <td className="px-3 py-2.5 text-xs">
                                                                {row.is_new ? <span className="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 ml-1">مستجد</span> : <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 ml-1">قديم</span>}
                                                                {row.has_transport && <span className="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700">نقل</span>}
                                                            </td>
                                                            <td className="px-3 py-2.5 text-xs text-slate-500 max-w-[200px] truncate" title={row.items_summary}>{row.items_summary || '—'}</td>
                                                            <td className="px-3 py-2.5 tabular-nums">{fmt(row.subtotal)}</td>
                                                            <td className="px-3 py-2.5 text-sky-600 tabular-nums">{fmt(row.discount)}</td>
                                                            <td className="px-3 py-2.5 font-bold text-emerald-700 tabular-nums">{fmt(row.net)} {symbol}</td>
                                                            <td className="px-3 py-2.5">{rowStatusBadge(row.status, row.status_label)}</td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB 2: UNBILLED STUDENTS */}
                {activeTab === 'unbilled' && (
                    <div className="space-y-4">
                        <div className="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap gap-2 items-center">
                                <Filter size={16} className="text-slate-400" />
                                <div className="relative">
                                    <Search size={14} className="absolute right-3 top-2.5 text-slate-400" />
                                    <input
                                        placeholder="بحث باسم الطالب أو المعرف..."
                                        value={unbilledSearch}
                                        onChange={(e) => setUnbilledSearch(e.target.value)}
                                        className="pr-8 pl-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-sm"
                                    />
                                </div>
                                <select value={filters.unbilled_section_id || ''} onChange={(e) => applyPageFilter({ unbilled_section_id: e.target.value, unbilled_grade_id: '', unbilled_division_id: '' })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">كل المراحل</option>
                                    {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                                <select value={filters.unbilled_grade_id || ''} onChange={(e) => applyPageFilter({ unbilled_grade_id: e.target.value, unbilled_division_id: '' })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">كل الصفوف</option>
                                    {unbilledFilteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                </select>
                                <select value={filters.unbilled_division_id || ''} onChange={(e) => applyPageFilter({ unbilled_division_id: e.target.value })} className="rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm">
                                    <option value="">كل الشعب</option>
                                    {unbilledFilteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                </select>
                            </div>
                            <button
                                type="button"
                                disabled={selectedUnbilledIds.length === 0}
                                onClick={transferUnbilledToWizard}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-bold hover:bg-emerald-700 disabled:opacity-50"
                            >
                                <CheckSquare size={15} /> إنزال الرسوم للمحددين ({selectedUnbilledIds.length}) <ArrowLeft size={14} />
                            </button>
                        </div>

                        <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800 text-xs">
                                    <tr>
                                        <th className="px-4 py-3">
                                            <input
                                                type="checkbox"
                                                checked={visibleUnbilledStudents.length > 0 && visibleUnbilledStudents.every((s) => selectedUnbilledIds.includes(s.student_id))}
                                                onChange={(e) => setSelectedUnbilledIds(e.target.checked ? visibleUnbilledStudents.map((s) => s.student_id) : [])}
                                            />
                                        </th>
                                        <th className="px-4 py-3">الطالب</th>
                                        <th className="px-4 py-3">اسم المستخدم</th>
                                        <th className="px-4 py-3">المرحلة</th>
                                        <th className="px-4 py-3">الصف / الشعبة</th>
                                        <th className="px-4 py-3">المواصلات</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {visibleUnbilledStudents.length === 0 ? (
                                        <tr><td colSpan={6} className="text-center py-10 text-emerald-600 font-bold">ممتاز! لا يوجد طلاب غير مفوترين مطابقين للبحث.</td></tr>
                                    ) : (
                                        visibleUnbilledStudents.map((st) => (
                                            <tr key={st.enrollment_id} className="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-3">
                                                    <input
                                                        type="checkbox"
                                                        checked={selectedUnbilledIds.includes(st.student_id)}
                                                        onChange={() => setSelectedUnbilledIds((prev) =>
                                                            prev.includes(st.student_id) ? prev.filter((id) => id !== st.student_id) : [...prev, st.student_id]
                                                        )}
                                                    />
                                                </td>
                                                <td className="px-4 py-3 font-semibold">{st.student_name}</td>
                                                <td className="px-4 py-3 text-slate-500 text-xs">{st.username || '—'}</td>
                                                <td className="px-4 py-3 text-xs">{st.section_name}</td>
                                                <td className="px-4 py-3 text-xs">{st.grade_name} / {st.division_name}</td>
                                                <td className="px-4 py-3">{st.has_transport ? <span className="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">مشترك</span> : '—'}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* TAB 3: BATCHES LOG */}
                {activeTab === 'batches' && (
                    <div className="space-y-4">
                        <div className="bg-white dark:bg-slate-900 p-3.5 rounded-2xl border border-slate-100 dark:border-slate-800 shadow-sm flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap gap-1.5 text-xs font-bold">
                                {[
                                    ['', 'الكل'],
                                    ['completed', 'مكتملة'],
                                    ['partially_reversed', 'تراجع جزئي'],
                                    ['reversed', 'متراجع عنها'],
                                ].map(([k, lbl]) => (
                                    <button
                                        key={k || 'all'}
                                        type="button"
                                        onClick={() => applyPageFilter({ batch_status: k })}
                                        className={`px-3 py-1.5 rounded-xl transition ${String(filters.batch_status || '') === k ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'}`}
                                    >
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
                                            <th className="px-4 py-3">النوع</th>
                                            <th className="px-4 py-3">النطاق</th>
                                            <th className="px-4 py-3">تاريخ الإصدار</th>
                                            <th className="px-4 py-3">النتائج</th>
                                            <th className="px-4 py-3">الإجمالي</th>
                                            <th className="px-4 py-3">الإشعارات</th>
                                            <th className="px-4 py-3">الحالة</th>
                                            <th className="px-4 py-3">إجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {(batches?.data || []).length === 0 ? (
                                            <tr><td colSpan={9} className="text-center py-10 text-slate-400">لا توجد دفعات إنزال مسجلة لهذه السنة</td></tr>
                                        ) : (
                                            batches.data.map((b) => (
                                                <tr key={b.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3 font-extrabold">
                                                        {b.batch_number}
                                                        {b.creator?.name && <span className="block text-[11px] font-normal text-slate-400">{b.creator.name}</span>}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-bold">
                                                        {b.mode === 'annual' ? 'رسوم أساسية' : `إضافي: ${b.fee_type?.name || ''}`}
                                                        {Number(b.proration_percent) < 100 && <span className="block text-indigo-600">{Number(b.proration_percent)}%</span>}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-slate-500">{b.scope_summary || '—'}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums">{String(b.issue_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums">
                                                        أُصدر: <strong>{b.created_count}</strong> | حُدّث: <strong>{b.updated_count}</strong> | تخطي: <strong>{b.skipped_count}</strong>
                                                    </td>
                                                    <td className="px-4 py-3 font-bold text-emerald-700 tabular-nums">{fmt(b.total_amount)} {symbol}</td>
                                                    <td className="px-4 py-3 text-xs">
                                                        {b.notified_at
                                                            ? <span className="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">مُرسلة</span>
                                                            : <span className="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold">مؤجلة</span>}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {batchStatusBadge(b.status)}
                                                        {b.reversal_reason && <span className="block text-[10px] text-rose-500 mt-0.5 max-w-[140px] truncate" title={b.reversal_reason}>{b.reversal_reason}</span>}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex flex-wrap gap-2">
                                                            <a href={route('finance.billing.batches.pdf', b.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-emerald-600 hover:underline">
                                                                <Printer size={14} /> PDF
                                                            </a>
                                                            {!b.notified_at && b.status !== 'reversed' && b.created_count > 0 && (
                                                                <button type="button" onClick={() => notifyBatch(b)} className="inline-flex items-center gap-1 text-xs font-bold text-sky-600 hover:underline">
                                                                    <Bell size={14} /> إشعار
                                                                </button>
                                                            )}
                                                            {b.status === 'completed' && b.created_count > 0 && (
                                                                <button type="button" onClick={() => setReverseTarget(b)} className="inline-flex items-center gap-1 text-xs font-bold text-rose-600 hover:underline">
                                                                    <RotateCcw size={14} /> تراجع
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
                                <div className="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                                    <div className="text-slate-500">
                                        عرض <strong>{batches.from || 0}</strong> إلى <strong>{batches.to || 0}</strong> من أصل <strong>{batches.total || 0}</strong> دفعة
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

            {/* Safe Reverse Modal */}
            {reverseTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
                    <form onSubmit={submitReverse} className="bg-white dark:bg-slate-900 rounded-2xl w-full max-w-md p-6 space-y-4 shadow-xl">
                        <div className="flex items-center justify-between">
                            <h3 className="font-extrabold flex items-center gap-2 text-rose-600"><AlertTriangle size={18} /> التراجع الآمن عن الدفعة {reverseTarget.batch_number}</h3>
                            <button type="button" onClick={() => setReverseTarget(null)}><X size={18} /></button>
                        </div>
                        <p className="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                            سيتم إلغاء جميع الفواتير <strong>غير المسددة فقط</strong> في هذه الدفعة مع تسجيل قيود عكسية وإعادة تقييم الحجب المالي. الفواتير التي تحتوي على مدفوعات سيتم تخطيها تلقائياً.
                        </p>
                        <textarea
                            required
                            rows={3}
                            placeholder="اذكر سبب التراجع عن دفعة الإنزال..."
                            value={reverseReason}
                            onChange={(e) => setReverseReason(e.target.value)}
                            className="w-full rounded-xl border border-slate-200 dark:border-slate-700 dark:bg-slate-800 px-3 py-2 text-sm"
                        />
                        <div className="flex gap-2 justify-end">
                            <button type="button" onClick={() => setReverseTarget(null)} className="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-sm font-bold">إلغاء</button>
                            <button type="submit" disabled={reversing} className="px-4 py-2 rounded-xl bg-rose-600 text-white text-sm font-bold hover:bg-rose-700 disabled:opacity-50">
                                {reversing ? 'جارٍ التراجع...' : 'تأكيد التراجع الآمن'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
