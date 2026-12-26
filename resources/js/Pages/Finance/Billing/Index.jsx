import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import AdminLayout from '@/Layouts/AdminLayout';
import FinanceExcelButton from '@/Components/Finance/FinanceExcelButton';
import { exportFinanceExcelFromRows } from '@/Utils/financeExcel';
import toast from 'react-hot-toast';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    Bell,
    CheckCircle2,
    CheckSquare,
    Download,
    Eye,
    FileSpreadsheet,
    FileText,
    Filter,
    History,
    Layers,
    Loader2,
    Lock,
    Percent,
    PlusCircle,
    Printer,
    RefreshCw,
    RotateCcw,
    Search,
    Sliders,
    Users,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';
const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-colors duration-150';
const labelCls = 'block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1';

const batchStatusBadge = (status) => {
    const map = {
        completed: ['مكتملة', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60'],
        partially_reversed: ['تراجع جزئي', 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60'],
        reversed: ['متراجع عنها', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60'],
    };
    const [label, cls] = map[status] || [status, 'bg-slate-100 text-slate-600 border-slate-200'];
    return <span className={`inline-flex px-2 py-0.5 rounded border text-[11px] font-bold ${cls}`}>{label}</span>;
};

const rowStatusBadge = (status, label) => {
    const map = {
        ready: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60',
        already_billed: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        no_pricing: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300 dark:border-amber-800/60',
        no_active_invoice: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60',
    };
    return <span className={`inline-flex px-2 py-0.5 rounded border text-[11px] font-bold ${map[status] || 'bg-slate-100 text-slate-600 border-slate-200'}`}>{label}</span>;
};

const fmt = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
const money = (n, symbol = 'ريال') => `${Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

function ModalShell({ title, subtitle, onClose, children }) {
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-[2px]" onClick={onClose}>
            <div onClick={(e) => e.stopPropagation()} className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md max-h-[92vh] flex flex-col shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex items-center justify-between gap-3">
                    <div>
                        <h3 className="font-bold text-slate-900 dark:text-white text-sm">{title}</h3>
                        {subtitle && <p className="text-[11px] text-slate-500 mt-0.5">{subtitle}</p>}
                    </div>
                    <button type="button" onClick={onClose} className="p-1.5 rounded text-slate-400 hover:bg-slate-200/70 dark:hover:bg-slate-700">
                        <X size={16} />
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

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
    can = {},
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const [activeTab, setActiveTab] = useState(filters.tab || 'wizard');
    const [dismissedFlash, setDismissedFlash] = useState(false);
    const symbol = setting?.currency_symbol || 'ريال';
    const today = new Date().toISOString().slice(0, 10);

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
        issue_date: today,
        due_date: today,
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
    const [showExecuteConfirm, setShowExecuteConfirm] = useState(false);

    // Preview table local filters
    const [previewStatusFilter, setPreviewStatusFilter] = useState('all');
    const [previewSearch, setPreviewSearch] = useState('');

    // Unbilled local search & selection
    const [unbilledSearch, setUnbilledSearch] = useState('');
    const [selectedUnbilledIds, setSelectedUnbilledIds] = useState([]);

    // Reverse & Notify modals
    const [reverseTarget, setReverseTarget] = useState(null);
    const [reverseReason, setReverseReason] = useState('');
    const [reversing, setReversing] = useState(false);
    const [notifyTarget, setNotifyTarget] = useState(null);
    const [notifying, setNotifying] = useState(false);

    useEffect(() => setDismissedFlash(false), [flash?.success, flash?.error]);
    useEffect(() => setActiveTab(filters.tab || 'wizard'), [filters.tab]);

    useEffect(() => {
        setForm((prev) => ({
            ...prev,
            branch_id: filters.branch_id || '',
            academic_year_id: filters.academic_year_id || academicYears[0]?.id || '',
            section_id: '',
            grade_id: '',
            division_id: '',
            fee_plan_id: '',
            discount_plan_id: discountPlans.find((p) => p.is_default)?.id || '',
            installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
            student_ids: [],
        }));
        setPreviewData(null);
        setPreviewError('');
        setExcludedIds([]);
        setSelectedUnbilledIds([]);
    }, [filters.branch_id, filters.academic_year_id]);

    const filteredGrades = useMemo(
        () => (form.section_id ? grades.filter((g) => String(g.section_id) === String(form.section_id)) : grades),
        [grades, form.section_id]
    );
    const filteredDivisions = useMemo(
        () => (form.grade_id ? divisions.filter((d) => String(d.grade_id) === String(form.grade_id)) : divisions),
        [divisions, form.grade_id]
    );

    const unbilledFilteredGrades = useMemo(
        () => (filters.unbilled_section_id ? grades.filter((g) => String(g.section_id) === String(filters.unbilled_section_id)) : grades),
        [grades, filters.unbilled_section_id]
    );
    const unbilledFilteredDivisions = useMemo(
        () => (filters.unbilled_grade_id ? divisions.filter((d) => String(d.grade_id) === String(filters.unbilled_grade_id)) : divisions),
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

    const excludedReadyCount = useMemo(
        () => (previewData?.rows || []).filter((r) => r.status === 'ready' && excludedIds.includes(r.student_id)).length,
        [previewData, excludedIds]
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

    const runPreview = async (sourceForm = null) => {
        const target = sourceForm || form;
        setPreviewLoading(true);
        setPreviewError('');
        setExcludedIds([]);
        setPreviewStatusFilter('all');
        setPreviewSearch('');
        try {
            const payload = {
                ...target,
                student_ids: target.student_ids || [],
                fee_plan_id: target.fee_plan_id || null,
                discount_plan_id: target.discount_plan_id || null,
                installment_plan_id: target.installment_plan_id || null,
                section_id: target.section_id || null,
                grade_id: target.grade_id || null,
                division_id: target.division_id || null,
                fee_type_id: target.fee_type_id || null,
                amount: target.amount === '' ? null : Number(target.amount),
                proration_percent: Number(target.proration_percent) || 100,
            };
            const res = await axios.post(route('finance.billing.preview'), payload);
            setPreviewData(res.data?.data || null);
        } catch (err) {
            const serverErrors = err?.response?.data?.errors;
            const firstErr = serverErrors ? Object.values(serverErrors).flat()[0] : null;
            setPreviewError(firstErr || err?.response?.data?.message || 'تعذر تشغيل المعاينة. تحقق من المدخلات.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const [exportingPreview, setExportingPreview] = useState(false);

    const exportPreviewExcel = async () => {
        if (!visiblePreviewRows.length || exportingPreview) return;
        setExportingPreview(true);
        const toastId = toast.loading('جاري تجهيز ملف Excel...');
        try {
            const headers = ['الطالب', 'اسم المستخدم', 'الصف', 'الشعبة', 'الحالة', 'البنود', 'الإجمالي', 'الخصم', 'الصافي', 'مستثنى'];
            const rows = visiblePreviewRows.map((row) => [
                row.student_name,
                row.username || '',
                row.grade_name,
                row.division_name,
                row.status_label,
                row.items_summary || '',
                row.subtotal,
                row.discount,
                row.net,
                excludedIds.includes(row.student_id) ? 'نعم' : 'لا',
            ]);
            const name = await exportFinanceExcelFromRows({
                reportKey: 'billing-preview',
                headers,
                rows,
                branchId: filters.branch_id,
            });
            toast.success(`تم تصدير ${name}`, { id: toastId });
        } catch (err) {
            console.error('Billing preview Excel export failed:', err);
            toast.error('تعذر تصدير ملف Excel. يرجى المحاولة مرة أخرى.', { id: toastId });
        } finally {
            setExportingPreview(false);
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

    const confirmExecuteBatch = () => {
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
                    setShowExecuteConfirm(false);
                    setPreviewData(null);
                    setExcludedIds([]);
                    setForm((prev) => ({ ...prev, student_ids: [] }));
                    setActiveTab('batches');
                },
            }
        );
    };

    const applyPageFilter = (patch) => {
        const next = { ...filters, ...patch, tab: patch.tab ?? activeTab };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined) delete next[k];
        });
        router.get(route('finance.billing.index'), next, { preserveState: true, preserveScroll: true });
    };

    const transferUnbilledToWizard = () => {
        if (selectedUnbilledIds.length === 0) return;
        const ids = [...selectedUnbilledIds];
        const nextForm = {
            ...form,
            mode: 'annual',
            section_id: '',
            grade_id: '',
            division_id: '',
            student_ids: ids,
        };
        setForm(nextForm);
        setActiveTab('wizard');
        runPreview(nextForm);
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

    const confirmNotifyBatch = () => {
        if (!notifyTarget) return;
        setNotifying(true);
        router.post(
            route('finance.billing.batches.notify', notifyTarget.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setNotifying(false),
                onSuccess: () => setNotifyTarget(null),
            }
        );
    };

    const wizardStep = previewData ? 3 : (form.fee_plan_id || form.fee_type_id || form.grade_id || form.section_id || form.student_ids.length > 0 ? 2 : 1);

    const unbilledCsvUrl = route('finance.billing.unbilled.csv', {
        branch_id: filters.branch_id || undefined,
        academic_year_id: filters.academic_year_id || undefined,
        unbilled_section_id: filters.unbilled_section_id || undefined,
        unbilled_grade_id: filters.unbilled_grade_id || undefined,
        unbilled_division_id: filters.unbilled_division_id || undefined,
    });

    return (
        <AdminLayout activeMenu="إنزال الرسوم الدراسية">
            <Head title="إنزال الرسوم الدراسية والدفعات" />

            <div className="space-y-4">
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-center justify-between gap-2 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">
                        <span className="flex items-center gap-2"><CheckCircle2 size={16} /> {flash.success}</span>
                        <button type="button" onClick={() => setDismissedFlash(true)}><X size={15} /></button>
                    </div>
                )}
                {!dismissedFlash && flash?.error && (
                    <div className="flex items-center justify-between gap-2 px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold">
                        <span className="flex items-center gap-2"><AlertCircle size={16} /> {flash.error}</span>
                        <button type="button" onClick={() => setDismissedFlash(true)}><X size={15} /></button>
                    </div>
                )}

                {/* Header */}
                <div className="erp-page-header flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                    <div className="flex items-start gap-3">
                        <div className="p-2.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-400 border border-indigo-200/80 dark:border-indigo-800/60">
                            <Layers size={22} />
                        </div>
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">إنزال الرسوم الدراسية والدفعات</h1>
                                <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                    {setting?.currency_code || 'YER'} ({symbol})
                                </span>
                                {setting?.accounting_lock_date && (
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold">
                                        <Lock size={11} /> إقفال حتى {String(setting.accounting_lock_date).slice(0, 10)}
                                    </span>
                                )}
                            </div>
                            <p className="text-xs text-slate-500 mt-0.5">
                                معاينة الأثر المالي قبل التنفيذ (Dry-Run)، إنزال أساسي أو بنود إضافية، احتساب جزئي، متابعة غير المفوترين، والتراجع الآمن.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 1 && (
                            <FinanceSelect
                                value={filters.branch_id || ''}
                                onChange={(e) =>
                                    applyPageFilter({
                                        branch_id: e.target.value,
                                        academic_year_id: '',
                                        unbilled_section_id: '',
                                        unbilled_grade_id: '',
                                        unbilled_division_id: '',
                                        batch_status: '',
                                    })
                                }
                                className={`${inputCls} text-xs w-44`}
                            >
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </FinanceSelect>
                        )}
                        <FinanceSelect
                            value={filters.academic_year_id || ''}
                            onChange={(e) => applyPageFilter({ academic_year_id: e.target.value })}
                            className={`${inputCls} text-xs w-40`}
                        >
                            {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                        </FinanceSelect>
                        <Link href={route('finance.invoices.index', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id })} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 transition-colors">
                            <FileText size={14} /> الفواتير
                        </Link>
                        <Link href={route('finance.settings.index', { branch_id: filters.branch_id })} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors">
                            <Sliders size={14} /> التسعيرة والخطط
                        </Link>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className={`${cardCls} p-4 border-t-2 border-t-indigo-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>دفعات الإنزال</span>
                            <History size={14} className="text-indigo-600" />
                        </div>
                        <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{batchSummary.total_batches ?? 0}</p>
                        <p className="text-[11px] text-emerald-700 font-semibold mt-0.5 tabular-nums">{batchSummary.completed_batches ?? 0} مكتملة</p>
                    </div>

                    <div className={`${cardCls} p-4 border-t-2 border-t-sky-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>الفواتير المُصدرة / المُحدّثة</span>
                            <FileText size={14} className="text-sky-600" />
                        </div>
                        <p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">
                            {batchSummary.total_created_invoices ?? 0}
                            <span className="text-xs font-semibold text-slate-400 mr-2">(+{batchSummary.total_updated_invoices ?? 0} تحديث)</span>
                        </p>
                        <p className="text-[11px] text-slate-400 mt-0.5">عبر دفعات العام المحدد</p>
                    </div>

                    <div className={`${cardCls} p-4 border-t-2 border-t-emerald-500`}>
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>إجمالي المبالغ المُنزلة</span>
                            <CheckCircle2 size={14} className="text-emerald-600" />
                        </div>
                        <p className="text-base font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums truncate">{money(batchSummary.total_billed_amount, symbol)}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">صافي الدفعات الفعالة</p>
                    </div>

                    <button
                        type="button"
                        onClick={() => setActiveTab('unbilled')}
                        className={`text-right ${cardCls} p-4 border-t-2 border-t-amber-500 hover:border-amber-300 transition-colors`}
                    >
                        <div className="flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>طلاب غير مفوترين</span>
                            <Users size={14} className="text-amber-600" />
                        </div>
                        <p className="text-xl font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">{unbilledStudents.length}</p>
                        <p className="text-[11px] text-slate-400 mt-0.5">
                            {batchSummary.pending_notifications_count > 0
                                ? `${batchSummary.pending_notifications_count} دفعة بإشعارات مؤجلة`
                                : 'انقر لعرض القائمة وإنزال رسومهم'}
                        </p>
                    </button>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 w-fit gap-1">
                    {[
                        ['wizard', 'معالج إنزال الرسوم', Layers],
                        ['unbilled', `الطلاب غير المفوترين (${unbilledStudents.length})`, Users],
                        ['batches', `سجل دفعات الإنزال (${batches?.total ?? 0})`, History],
                    ].map(([id, label, Icon]) => (
                        <button
                            key={id}
                            type="button"
                            onClick={() => setActiveTab(id)}
                            className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded text-xs font-bold transition-colors ${
                                activeTab === id
                                    ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Icon size={14} /> {label}
                        </button>
                    ))}
                </div>

                {/* TAB 1: WIZARD */}
                {activeTab === 'wizard' && (
                    <div className="space-y-4">
                        {/* Stepper */}
                        <div className={`${cardCls} px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-xs font-bold`}>
                            {[
                                [1, '1. نوع الإنزال والنطاق'],
                                [2, '2. الخطط والاحتساب الجزئي'],
                                [3, '3. المعاينة والاستثناء والاعتماد'],
                            ].map(([num, label]) => (
                                <div key={num} className={`flex items-center gap-2 ${wizardStep >= num ? 'text-indigo-700 dark:text-indigo-400' : 'text-slate-400'}`}>
                                    <span className={`w-5 h-5 rounded flex items-center justify-center text-[11px] font-bold ${wizardStep >= num ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        {num}
                                    </span>
                                    <span>{label}</span>
                                </div>
                            ))}
                        </div>

                        <div className={`${cardCls} p-5 space-y-4`}>
                            {/* Mode Selector */}
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <button
                                    type="button"
                                    onClick={() => updateForm('mode', 'annual')}
                                    className={`text-right p-4 rounded-lg border transition-colors flex items-start gap-3 ${
                                        form.mode === 'annual'
                                            ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-900/20'
                                            : 'border-slate-200 dark:border-slate-700 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-2 rounded-md ${form.mode === 'annual' ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        <Layers size={16} />
                                    </div>
                                    <div>
                                        <p className="font-bold text-sm text-slate-900 dark:text-white">إنزال رسوم أساسية (سنوية / فصلية)</p>
                                        <p className="text-[11px] text-slate-500 mt-0.5">إصدار فواتير جديدة للطلاب غير المفوترين وفق خطة الرسوم أو مصفوفة الصفوف.</p>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => updateForm('mode', 'supplementary')}
                                    className={`text-right p-4 rounded-lg border transition-colors flex items-start gap-3 ${
                                        form.mode === 'supplementary'
                                            ? 'border-sky-500 bg-sky-50/70 dark:bg-sky-900/20'
                                            : 'border-slate-200 dark:border-slate-700 hover:border-slate-300'
                                    }`}
                                >
                                    <div className={`p-2 rounded-md ${form.mode === 'supplementary' ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'}`}>
                                        <PlusCircle size={16} />
                                    </div>
                                    <div>
                                        <p className="font-bold text-sm text-slate-900 dark:text-white">إنزال بند إضافي جماعي</p>
                                        <p className="text-[11px] text-slate-500 mt-0.5">إضافة بند مواصلات أو نشاط أو رحلة على فواتير قائمة أو كفواتير ملحقة مستقلة.</p>
                                    </div>
                                </button>
                            </div>

                            {form.student_ids.length > 0 && (
                                <div className="flex items-center justify-between px-3.5 py-2.5 rounded-md bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 text-xs font-bold border border-amber-200 dark:border-amber-800">
                                    <span>نطاق محدد يدوياً: {form.student_ids.length} طالب (من قائمة غير المفوترين)</span>
                                    <button type="button" onClick={() => updateForm('student_ids', [])} className="inline-flex items-center gap-1 hover:text-rose-600"><X size={13} /> إلغاء التحديد اليدوي</button>
                                </div>
                            )}

                            {/* Scope Fields */}
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <label className={labelCls}>المرحلة</label>
                                    <FinanceSelect value={form.section_id} onChange={(e) => updateForm('section_id', e.target.value)} className={inputCls}>
                                        <option value="">كل المراحل</option>
                                        {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>الصف</label>
                                    <FinanceSelect value={form.grade_id} onChange={(e) => updateForm('grade_id', e.target.value)} className={inputCls}>
                                        <option value="">كل الصفوف</option>
                                        {filteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>الشعبة</label>
                                    <FinanceSelect value={form.division_id} onChange={(e) => updateForm('division_id', e.target.value)} className={inputCls}>
                                        <option value="">كل الشعب</option>
                                        {filteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>تاريخ الإصدار</label>
                                    <FinanceDateInput type="date" value={form.issue_date} onChange={(e) => updateForm('issue_date', e.target.value)} className={inputCls} />
                                </div>
                            </div>

                            {form.mode === 'annual' ? (
                                <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                    <div>
                                        <label className={labelCls}>خطة الرسوم (اختياري)</label>
                                        <FinanceSelect value={form.fee_plan_id} onChange={(e) => updateForm('fee_plan_id', e.target.value)} className={inputCls}>
                                            <option value="">حسب مصفوفة تسعيرة الصف تلقائياً</option>
                                            {feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}
                                        </FinanceSelect>
                                    </div>
                                    <div>
                                        <label className={labelCls}>خطة التخفيضات</label>
                                        <FinanceSelect value={form.discount_plan_id} onChange={(e) => updateForm('discount_plan_id', e.target.value)} className={inputCls}>
                                            <option value="">السياسة الافتراضية للفرع</option>
                                            {discountPlans.map((dp) => <option key={dp.id} value={dp.id}>{dp.name}</option>)}
                                        </FinanceSelect>
                                    </div>
                                    <div>
                                        <label className={labelCls}>خطة التقسيط</label>
                                        <FinanceSelect value={form.installment_plan_id} onChange={(e) => updateForm('installment_plan_id', e.target.value)} className={inputCls}>
                                            <option value="">الافتراضية / دفعة واحدة</option>
                                            {installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                        </FinanceSelect>
                                    </div>
                                    <div>
                                        <label className={`${labelCls} flex items-center gap-1`}><Percent size={11} /> الاحتساب الجزئي (يستثني المرة الواحدة)</label>
                                        <div className="flex gap-1">
                                            {[100, 50, 25].map((pct) => (
                                                <button
                                                    key={pct}
                                                    type="button"
                                                    onClick={() => updateForm('proration_percent', pct)}
                                                    className={`px-2.5 py-2 rounded-md text-xs font-bold border ${Number(form.proration_percent) === pct ? 'bg-indigo-600 text-white border-indigo-600' : 'border-slate-200 dark:border-slate-700'}`}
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
                                                className="w-16 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-900 px-2 py-2 text-sm text-center tabular-nums"
                                            />
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
                                    <div>
                                        <label className={labelCls}>بند الرسوم الإضافي *</label>
                                        <FinanceSelect value={form.fee_type_id} onChange={(e) => updateForm('fee_type_id', e.target.value)} className={inputCls}>
                                            <option value="">اختر البند...</option>
                                            {feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}
                                        </FinanceSelect>
                                    </div>
                                    <div>
                                        <label className={labelCls}>المبلغ (فارغ = من التسعيرة)</label>
                                        <input type="number" min={0} step="0.01" placeholder="تلقائي من التسعيرة" value={form.amount} onChange={(e) => updateForm('amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                                    </div>
                                    <div>
                                        <label className={labelCls}>طريقة الإنزال</label>
                                        <FinanceSelect value={form.supplementary_mode} onChange={(e) => updateForm('supplementary_mode', e.target.value)} className={inputCls}>
                                            <option value="append_existing">إضافة على الفاتورة النشطة الحالية</option>
                                            <option value="separate_invoice">إصدار فاتورة ملحقة مستقلة</option>
                                        </FinanceSelect>
                                    </div>
                                    <div>
                                        <label className={labelCls}>وصف البند (اختياري)</label>
                                        <input type="text" placeholder="مثال: رحلة الفصل الأول" value={form.item_description} onChange={(e) => updateForm('item_description', e.target.value)} className={inputCls} />
                                    </div>
                                </div>
                            )}

                            <div className="flex flex-wrap items-center justify-between gap-4 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <div className="flex flex-wrap gap-4 text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    {form.mode === 'annual' && (
                                        <>
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input type="checkbox" checked={form.apply_sibling_discount} onChange={(e) => updateForm('apply_sibling_discount', e.target.checked)} className="rounded border-slate-300" />
                                                تطبيق سياسة التخفيضات التلقائية
                                            </label>
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input type="checkbox" checked={form.include_carry_forward} onChange={(e) => updateForm('include_carry_forward', e.target.checked)} className="rounded border-slate-300" />
                                                ترحيل المتأخرات السابقة
                                            </label>
                                        </>
                                    )}
                                    <label className="flex items-center gap-2 cursor-pointer text-indigo-700 dark:text-indigo-400">
                                        <input type="checkbox" checked={form.notify_parents} onChange={(e) => updateForm('notify_parents', e.target.checked)} className="rounded border-slate-300" />
                                        إرسال إشعارات أولياء الأمور فوراً (ألغِ للتأجيل)
                                    </label>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => runPreview()}
                                    disabled={previewLoading}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 dark:bg-indigo-600 text-white text-xs font-bold hover:opacity-90 disabled:opacity-50"
                                >
                                    {previewLoading ? <RefreshCw size={14} className="animate-spin" /> : <Eye size={14} />}
                                    {previewLoading ? 'جارٍ تشغيل المعاينة...' : 'معاينة الأثر المالي قبل الإنزال'}
                                </button>
                            </div>
                            {previewError && (
                                <div className="p-3 rounded-md bg-rose-50 text-rose-700 text-xs font-semibold border border-rose-200">{previewError}</div>
                            )}
                        </div>

                        {/* Preview Result */}
                        {previewData && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
                                    <div className={`${cardCls} p-3.5 border-t-2 border-t-emerald-500`}>
                                        <div className="text-[11px] text-slate-500 font-bold">المؤهلون للإنزال</div>
                                        <div className="text-xl font-bold text-emerald-700 tabular-nums mt-1">{readyRowsAfterExclusions.length}</div>
                                    </div>
                                    <div className={`${cardCls} p-3.5 border-t-2 border-t-slate-400`}>
                                        <div className="text-[11px] text-slate-500 font-bold">مفوترون مسبقاً</div>
                                        <div className="text-xl font-bold text-slate-600 tabular-nums mt-1">{previewData.summary.already_billed_count}</div>
                                    </div>
                                    <div className={`${cardCls} p-3.5 border-t-2 border-t-amber-500`}>
                                        <div className="text-[11px] text-slate-500 font-bold">بدون تسعيرة / فاتورة</div>
                                        <div className="text-xl font-bold text-amber-700 tabular-nums mt-1">{previewData.summary.no_pricing_count + previewData.summary.no_active_invoice_count}</div>
                                    </div>
                                    <div className={`${cardCls} p-3.5 border-t-2 border-t-sky-500`}>
                                        <div className="text-[11px] text-slate-500 font-bold">إجمالي الخصومات</div>
                                        <div className="text-base font-bold text-sky-700 tabular-nums mt-1.5">{fmt(previewData.summary.total_discount)} {symbol}</div>
                                    </div>
                                    <div className="bg-emerald-50 dark:bg-emerald-900/20 p-3.5 rounded-lg border border-emerald-200 dark:border-emerald-800 border-t-2 border-t-emerald-600">
                                        <div className="text-[11px] text-emerald-800 dark:text-emerald-300 font-bold">الصافي الفعلي للدفعة</div>
                                        <div className="text-base font-bold text-emerald-800 dark:text-emerald-300 tabular-nums mt-1.5">{fmt(dynamicNetAfterExclusions)} {symbol}</div>
                                    </div>
                                </div>

                                <div className={`${cardCls} overflow-hidden`}>
                                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 p-3.5 border-b border-slate-200 dark:border-slate-700/80">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {[
                                                ['all', `الكل (${previewData.rows.length})`],
                                                ['ready', `جاهز (${previewData.summary.ready_count})`],
                                                ['already_billed', `مفوتر (${previewData.summary.already_billed_count})`],
                                                ['no_pricing', `بلا تسعيرة (${previewData.summary.no_pricing_count})`],
                                                ...(previewData.summary.no_active_invoice_count > 0
                                                    ? [['no_active_invoice', `بلا فاتورة نشطة (${previewData.summary.no_active_invoice_count})`]]
                                                    : []),
                                            ].map(([k, lbl]) => (
                                                <button
                                                    key={k}
                                                    type="button"
                                                    onClick={() => setPreviewStatusFilter(k)}
                                                    className={`px-2.5 py-1 rounded text-xs font-bold border transition-colors ${
                                                        previewStatusFilter === k
                                                            ? 'bg-indigo-600 text-white border-indigo-600'
                                                            : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'
                                                    }`}
                                                >
                                                    {lbl}
                                                </button>
                                            ))}
                                            <div className="relative">
                                                <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                                <input
                                                    placeholder="تصفية بالاسم..."
                                                    value={previewSearch}
                                                    onChange={(e) => setPreviewSearch(e.target.value)}
                                                    className="pr-7 pl-2.5 py-1 rounded-md border border-slate-200 dark:border-slate-700 dark:bg-slate-900 text-xs"
                                                />
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                onClick={exportPreviewExcel}
                                                disabled={exportingPreview || !visiblePreviewRows.length}
                                                className="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border border-emerald-700/30 bg-emerald-50/80 text-emerald-900 hover:bg-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/60 text-xs font-bold disabled:opacity-50"
                                            >
                                                {exportingPreview ? <Loader2 size={13} className="animate-spin" /> : <FileSpreadsheet size={13} />}
                                                <span>{exportingPreview ? 'جاري التصدير...' : 'تصدير المعاينة Excel (.xlsx)'}</span>
                                            </button>
                                            <button type="button" onClick={selectAllReady} className="px-2.5 py-1.5 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold hover:bg-slate-200/70">تحديد الجاهزين</button>
                                            <button type="button" onClick={clearAllReady} className="px-2.5 py-1.5 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold hover:bg-slate-200/70">إلغاء الكل</button>
                                            <button
                                                type="button"
                                                disabled={executing || readyRowsAfterExclusions.length === 0}
                                                onClick={() => setShowExecuteConfirm(true)}
                                                className="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-md bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 disabled:opacity-50"
                                            >
                                                <CheckCircle2 size={14} /> اعتماد وإنزال الرسوم ({readyRowsAfterExclusions.length})
                                            </button>
                                        </div>
                                    </div>

                                    <div className="overflow-x-auto max-h-[460px]">
                                        <table className="w-full text-xs text-right">
                                            <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 font-bold sticky top-0">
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
                                                        <tr key={row.student_id} className={isExcluded ? 'opacity-45 line-through bg-slate-50/50' : 'hover:bg-slate-50 dark:hover:bg-slate-800/40'}>
                                                            <td className="px-3 py-2">
                                                                {isReady && (
                                                                    <input type="checkbox" checked={!isExcluded} onChange={() => toggleExclude(row.student_id)} className="rounded border-slate-300" />
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-2 font-semibold">{row.student_name}</td>
                                                            <td className="px-3 py-2 text-slate-500">{row.grade_name} / {row.division_name}</td>
                                                            <td className="px-3 py-2">
                                                                {row.is_new ? <span className="px-1.5 py-0.5 rounded border border-sky-200 bg-sky-50 text-sky-700 ml-1">مستجد</span> : <span className="px-1.5 py-0.5 rounded border border-slate-200 bg-slate-100 text-slate-600 ml-1">قديم</span>}
                                                                {row.has_transport && <span className="px-1.5 py-0.5 rounded border border-amber-200 bg-amber-50 text-amber-700">نقل</span>}
                                                            </td>
                                                            <td className="px-3 py-2 text-slate-500 max-w-[200px] truncate" title={row.items_summary}>{row.items_summary || '—'}</td>
                                                            <td className="px-3 py-2 tabular-nums">{fmt(row.subtotal)}</td>
                                                            <td className="px-3 py-2 text-sky-700 tabular-nums">{fmt(row.discount)}</td>
                                                            <td className="px-3 py-2 font-bold text-emerald-700 tabular-nums">{fmt(row.net)} {symbol}</td>
                                                            <td className="px-3 py-2">{rowStatusBadge(row.status, row.status_label)}</td>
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
                        <div className={`${cardCls} p-3.5 flex flex-wrap items-center justify-between gap-3`}>
                            <div className="flex flex-wrap gap-2 items-center">
                                <Filter size={15} className="text-slate-400" />
                                <div className="relative">
                                    <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                    <input
                                        placeholder="بحث باسم الطالب أو المعرف..."
                                        value={unbilledSearch}
                                        onChange={(e) => setUnbilledSearch(e.target.value)}
                                        className={`${inputCls} pr-8 text-xs w-56`}
                                    />
                                </div>
                                <FinanceSelect value={filters.unbilled_section_id || ''} onChange={(e) => applyPageFilter({ unbilled_section_id: e.target.value, unbilled_grade_id: '', unbilled_division_id: '' })} className={`${inputCls} text-xs w-40`}>
                                    <option value="">كل المراحل</option>
                                    {sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </FinanceSelect>
                                <FinanceSelect value={filters.unbilled_grade_id || ''} onChange={(e) => applyPageFilter({ unbilled_grade_id: e.target.value, unbilled_division_id: '' })} className={`${inputCls} text-xs w-40`}>
                                    <option value="">كل الصفوف</option>
                                    {unbilledFilteredGrades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                                </FinanceSelect>
                                <FinanceSelect value={filters.unbilled_division_id || ''} onChange={(e) => applyPageFilter({ unbilled_division_id: e.target.value })} className={`${inputCls} text-xs w-40`}>
                                    <option value="">كل الشعب</option>
                                    {unbilledFilteredDivisions.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                </FinanceSelect>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <FinanceExcelButton
                                    reportKey="unbilled"
                                    csvUrl={unbilledCsvUrl}
                                    branchId={filters.branch_id}
                                />
                                <button
                                    type="button"
                                    disabled={selectedUnbilledIds.length === 0}
                                    onClick={transferUnbilledToWizard}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 disabled:opacity-50"
                                >
                                    <CheckSquare size={14} /> إنزال الرسوم للمحددين ({selectedUnbilledIds.length}) <ArrowLeft size={13} />
                                </button>
                            </div>
                        </div>

                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold">
                                        <tr>
                                            <th className="px-4 py-3">
                                                <input
                                                    type="checkbox"
                                                    checked={visibleUnbilledStudents.length > 0 && visibleUnbilledStudents.every((s) => selectedUnbilledIds.includes(s.student_id))}
                                                    onChange={(e) => setSelectedUnbilledIds(e.target.checked ? visibleUnbilledStudents.map((s) => s.student_id) : [])}
                                                    className="rounded border-slate-300"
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
                                            <tr><td colSpan={6} className="text-center py-10 text-emerald-700 font-bold text-xs">ممتاز! لا يوجد طلاب غير مفوترين مطابقين للبحث.</td></tr>
                                        ) : (
                                            visibleUnbilledStudents.map((st) => (
                                                <tr key={st.enrollment_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-2.5">
                                                        <input
                                                            type="checkbox"
                                                            checked={selectedUnbilledIds.includes(st.student_id)}
                                                            onChange={() => setSelectedUnbilledIds((prev) =>
                                                                prev.includes(st.student_id) ? prev.filter((id) => id !== st.student_id) : [...prev, st.student_id]
                                                            )}
                                                            className="rounded border-slate-300"
                                                        />
                                                    </td>
                                                    <td className="px-4 py-2.5 font-semibold">{st.student_name}</td>
                                                    <td className="px-4 py-2.5 font-mono text-slate-500 text-xs">{st.username || '—'}</td>
                                                    <td className="px-4 py-2.5 text-xs">{st.section_name}</td>
                                                    <td className="px-4 py-2.5 text-xs">{st.grade_name} / {st.division_name}</td>
                                                    <td className="px-4 py-2.5">{st.has_transport ? <span className="px-2 py-0.5 rounded border border-amber-200 bg-amber-50 text-amber-800 text-[11px] font-bold">مشترك</span> : '—'}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* TAB 3: BATCHES LOG */}
                {activeTab === 'batches' && (
                    <div className="space-y-4">
                        <div className={`${cardCls} p-3 flex flex-wrap items-center justify-between gap-2`}>
                            <div className="flex flex-wrap gap-1 p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 text-xs font-bold">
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
                                        className={`px-3 py-1 rounded transition-colors ${
                                            String(filters.batch_status || '') === k
                                                ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                                : 'text-slate-600 dark:text-slate-300'
                                        }`}
                                    >
                                        {lbl}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold">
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
                                            <tr><td colSpan={9} className="text-center py-10 text-slate-400 text-xs">لا توجد دفعات إنزال مسجلة لهذه السنة</td></tr>
                                        ) : (
                                            batches.data.map((b) => (
                                                <tr key={b.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3 font-bold font-mono text-xs">
                                                        {b.batch_number}
                                                        {b.creator?.name && <span className="block font-sans text-[11px] font-normal text-slate-400">{b.creator.name}</span>}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-bold">
                                                        {b.mode === 'annual' ? 'رسوم أساسية' : `إضافي: ${b.fee_type?.name || ''}`}
                                                        {Number(b.proration_percent) < 100 && <span className="block text-indigo-600 tabular-nums">{Number(b.proration_percent)}%</span>}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-slate-500">{b.scope_summary || '—'}</td>
                                                    <td className="px-4 py-3 text-xs font-mono tabular-nums">{String(b.issue_date || '').slice(0, 10)}</td>
                                                    <td className="px-4 py-3 text-xs tabular-nums">
                                                        أُصدر: <strong>{b.created_count}</strong> | حُدّث: <strong>{b.updated_count}</strong> | تخطي: <strong>{b.skipped_count}</strong>
                                                    </td>
                                                    <td className="px-4 py-3 font-bold text-xs text-emerald-700 tabular-nums">{fmt(b.total_amount)} {symbol}</td>
                                                    <td className="px-4 py-3 text-xs">
                                                        {b.notified_at
                                                            ? <span className="px-2 py-0.5 rounded border border-emerald-200 bg-emerald-50 text-emerald-700 text-[10px] font-bold">مُرسلة</span>
                                                            : <span className="px-2 py-0.5 rounded border border-amber-200 bg-amber-50 text-amber-800 text-[10px] font-bold">مؤجلة</span>}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {batchStatusBadge(b.status)}
                                                        {b.reversal_reason && <span className="block text-[10px] text-rose-500 mt-0.5 max-w-[140px] truncate" title={b.reversal_reason}>{b.reversal_reason}</span>}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex flex-wrap gap-1.5 whitespace-nowrap">
                                                            <a href={route('finance.billing.batches.pdf', b.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-100">
                                                                <Printer size={12} /> PDF
                                                            </a>
                                                            {can.notify && !b.notified_at && b.status !== 'reversed' && b.created_count > 0 && (
                                                                <button type="button" onClick={() => setNotifyTarget(b)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-sky-50 border border-sky-200 text-xs font-bold text-sky-700 hover:bg-sky-100">
                                                                    <Bell size={12} /> إشعار
                                                                </button>
                                                            )}
                                                            {can.reverse && b.status === 'completed' && b.created_count > 0 && (
                                                                <button type="button" onClick={() => { setReverseReason(''); setReverseTarget(b); }} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700 hover:bg-rose-600 hover:text-white transition-colors">
                                                                    <RotateCcw size={12} /> تراجع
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
                                <div className="px-4 py-3 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                                    <div className="text-slate-500 tabular-nums">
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
                                                className={`px-2.5 py-1 rounded border text-xs font-bold transition-colors ${
                                                    link.active
                                                        ? 'bg-indigo-600 text-white border-indigo-600'
                                                        : link.url
                                                            ? 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50'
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

            {/* Confirm Execute Batch Modal */}
            {showExecuteConfirm && (
                <ModalShell title="تأكيد تنفيذ دفعة الإنزال" subtitle={form.mode === 'annual' ? 'رسوم أساسية (سنوية / فصلية)' : 'بند إضافي جماعي'} onClose={() => setShowExecuteConfirm(false)}>
                    <div className="space-y-4">
                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs space-y-1.5">
                            <div className="flex justify-between"><span>عدد الطلاب الجاهزين للتنفيذ:</span><strong className="tabular-nums text-emerald-700">{readyRowsAfterExclusions.length}</strong></div>
                            <div className="flex justify-between"><span>عدد المستثنين يدوياً:</span><strong className="tabular-nums">{excludedReadyCount}</strong></div>
                            <div className="flex justify-between"><span>صافي المبلغ المتوقع للدفعة:</span><strong className="tabular-nums text-emerald-700">{money(dynamicNetAfterExclusions, symbol)}</strong></div>
                            <div className="flex justify-between pt-1.5 border-t border-slate-200 dark:border-slate-700">
                                <span>إشعار أولياء الأمور:</span>
                                <strong className={form.notify_parents ? 'text-indigo-700' : 'text-amber-700'}>
                                    {form.notify_parents ? 'إرسال فوري بعد الإنزال' : 'مؤجل (يدوي لاحقاً)'}
                                </strong>
                            </div>
                        </div>
                        <div className="flex gap-2">
                            <button type="button" onClick={confirmExecuteBatch} disabled={executing} className="flex-1 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold disabled:opacity-50">
                                {executing && <RefreshCw size={13} className="inline animate-spin ml-1" />} تأكيد تنفيذ الدفعة
                            </button>
                            <button type="button" onClick={() => setShowExecuteConfirm(false)} className="px-4 py-2.5 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">إلغاء</button>
                        </div>
                    </div>
                </ModalShell>
            )}

            {/* Confirm Notify Batch Modal */}
            {notifyTarget && (
                <ModalShell title="تأكيد إرسال إشعارات الدفعة" subtitle={notifyTarget.batch_number} onClose={() => setNotifyTarget(null)}>
                    <div className="space-y-4">
                        <p className="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                            سيتم إرسال إشعارات إصدار الفواتير لأولياء الأمور لجميع الفواتير النشطة ضمن الدفعة <strong>{notifyTarget.batch_number}</strong> ({notifyTarget.created_count} فاتورة).
                        </p>
                        <div className="flex gap-2">
                            <button type="button" onClick={confirmNotifyBatch} disabled={notifying} className="flex-1 py-2.5 rounded-md bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold disabled:opacity-50">
                                {notifying && <RefreshCw size={13} className="inline animate-spin ml-1" />} تأكيد الإرسال
                            </button>
                            <button type="button" onClick={() => setNotifyTarget(null)} className="px-4 py-2.5 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">إلغاء</button>
                        </div>
                    </div>
                </ModalShell>
            )}

            {/* Safe Reverse Modal */}
            {reverseTarget && (
                <ModalShell title="التراجع الآمن عن الدفعة" subtitle={reverseTarget.batch_number} onClose={() => setReverseTarget(null)}>
                    <form onSubmit={submitReverse} className="space-y-3">
                        <div className="p-2.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-start gap-2">
                            <AlertTriangle size={14} className="shrink-0 mt-0.5" />
                            <span>سيتم إلغاء الفواتير <strong>غير المسددة وغير المرتبطة بكفالات نشطة</strong> فقط. الفواتير المحمية أو المسددة ستُتخطّى تلقائياً.</span>
                        </div>
                        <div>
                            <label className={labelCls}>سبب التراجع الإلزامي *</label>
                            <textarea
                                required
                                rows={3}
                                placeholder="اذكر سبب التراجع عن دفعة الإنزال..."
                                value={reverseReason}
                                onChange={(e) => setReverseReason(e.target.value)}
                                className={inputCls}
                            />
                        </div>
                        <div className="flex gap-2 justify-end">
                            <button type="button" onClick={() => setReverseTarget(null)} className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-xs font-bold">إلغاء</button>
                            <button type="submit" disabled={reversing} className="px-4 py-2 rounded-md bg-rose-600 text-white text-xs font-bold hover:bg-rose-700 disabled:opacity-50">
                                {reversing ? 'جارٍ التراجع...' : 'تأكيد التراجع الآمن'}
                            </button>
                        </div>
                    </form>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
