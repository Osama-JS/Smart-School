import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import axios from 'axios';
import {
    AlertCircle,
    ArrowRight,
    Bell,
    Building2,
    Calculator,
    Calendar,
    CheckCircle2,
    Copy,
    Hash,
    Landmark,
    Layers,
    Package,
    Pencil,
    Percent,
    Plus,
    Printer,
    RefreshCw,
    Save,
    ShieldCheck,
    Sliders,
    Trash2,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const TABS = [
    { key: 'general', label: 'الإعدادات الأساسية والترحيل', icon: Sliders },
    { key: 'fee_types', label: 'بنود الرسوم', icon: Layers },
    { key: 'fee_structures', label: 'مصفوفة التسعيرة', icon: Building2 },
    { key: 'fee_plans', label: 'خطط الرسوم والحاسبة', icon: Package },
    { key: 'installment_plans', label: 'خطط التقسيط', icon: Calendar },
    { key: 'discount_rules', label: 'بنود وخطط التخفيضات', icon: Percent },
];

const FREQ_LABELS = { annual: 'سنوي', semester: 'فصلي', monthly: 'شهري', one_time: 'مرة واحدة' };
const SCOPE_LABELS = { all: 'جميع الطلاب', new_only: 'المستجدون فقط', returning_only: 'المستمرون فقط', transport_only: 'مشتركو النقل' };
const RULE_KIND_LABELS = {
    manual: 'يدوي',
    sibling: 'إخوة (شرائح)',
    staff_child: 'أبناء الموظفين',
    merit: 'تفوق دراسي',
    early_payment: 'سداد مبكر',
};
const STACK_LABELS = {
    highest_only: 'الأعلى فقط',
    additive: 'تراكمي جمعي',
    compounded: 'تراكمي متتابع',
};

const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-colors disabled:opacity-50';
const labelCls = 'block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1';
const cardCls =
    'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800';
const chipCheckCls =
    'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 hover:border-emerald-300 dark:hover:border-emerald-700 text-xs font-medium text-slate-700 dark:text-slate-200 cursor-pointer transition-colors';

function SectionHeader({ icon: Icon, tone = 'emerald', title, subtitle, action }) {
    const tones = {
        emerald: 'bg-emerald-50 text-emerald-600 border border-emerald-200/70 dark:bg-emerald-900/25 dark:text-emerald-400 dark:border-emerald-800/50',
        sky: 'bg-sky-50 text-sky-600 border border-sky-200/70 dark:bg-sky-900/25 dark:text-sky-400 dark:border-sky-800/50',
        indigo: 'bg-indigo-50 text-indigo-600 border border-indigo-200/70 dark:bg-indigo-900/25 dark:text-indigo-400 dark:border-indigo-800/50',
        amber: 'bg-amber-50 text-amber-600 border border-amber-200/70 dark:bg-amber-900/25 dark:text-amber-400 dark:border-amber-800/50',
    };
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
            <div className="flex items-center gap-2.5">
                <div className={`p-2 rounded-md ${tones[tone] || tones.emerald}`}>
                    <Icon size={16} />
                </div>
                <div>
                    <h2 className="font-bold text-sm text-slate-900 dark:text-white">{title}</h2>
                    {subtitle && <p className="text-[11px] text-slate-500 dark:text-slate-400">{subtitle}</p>}
                </div>
            </div>
            {action}
        </div>
    );
}

function ModalShell({ title, subtitle, tone = 'emerald', maxWidth = 'max-w-md', onClose, children }) {
    const headerTones = {
        emerald: 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-800',
        indigo: 'bg-indigo-50/50 dark:bg-indigo-950/25 border-indigo-200 dark:border-indigo-800/50',
        rose: 'bg-rose-50/60 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800/50',
    };
    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50"
            onClick={onClose}
        >
            <div
                onClick={(e) => e.stopPropagation()}
                className={`bg-white dark:bg-slate-900 rounded-[10px] w-full ${maxWidth} max-h-[90vh] flex flex-col border border-slate-200 dark:border-slate-700 overflow-hidden`}
            >
                <div className={`px-5 py-3.5 border-b flex items-center justify-between gap-3 ${headerTones[tone] || headerTones.emerald}`}>
                    <div>
                        <h3 className="font-bold text-slate-900 dark:text-white text-sm">{title}</h3>
                        {subtitle && <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{subtitle}</p>}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-200/60 dark:hover:bg-slate-700 transition-colors"
                    >
                        <X size={16} />
                    </button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

export default function FinanceSettingsIndex({
    setting,
    feeTypes = [],
    feeStructures = [],
    installmentPlans = [],
    discountRules = [],
    discountPlans = [],
    feePlans = [],
    academicYears = [],
    sections = [],
    grades = [],
    branches = [],
    canSwitchBranches = false,
    filters = {},
}) {
    const { flash = {}, errors = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';

    const [tab, setTab] = useState(filters?.tab || 'general');
    const [dismissedFlash, setDismissedFlash] = useState(false);
    const [newReminderDay, setNewReminderDay] = useState('');
    const [showCloneModal, setShowCloneModal] = useState(false);
    const [editingFeeType, setEditingFeeType] = useState(null);
    const [editingStructure, setEditingStructure] = useState(null);
    const [editingPlan, setEditingPlan] = useState(null);
    const [editingDiscount, setEditingDiscount] = useState(null);
    const [editingDiscountPlan, setEditingDiscountPlan] = useState(null);
    const [editSubmitting, setEditSubmitting] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const [discSimParams, setDiscSimParams] = useState({
        branch_id: filters.branch_id,
        academic_year_id: academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '',
        discount_plan_id: discountPlans.find((p) => p.is_default)?.id || '',
        tuition_amount: 100000,
        sibling_rank: 2,
        selected_rule_ids: [],
        as_of_date: new Date().toISOString().slice(0, 10),
    });
    const [discSimResult, setDiscSimResult] = useState(null);
    const [discSimLoading, setDiscSimLoading] = useState(false);
    const [discSimError, setDiscSimError] = useState('');

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        if (filters?.tab && filters.tab !== tab) {
            setTab(filters.tab);
        }
    }, [filters?.tab]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setShowCloneModal(false);
                setEditingFeeType(null);
                setEditingStructure(null);
                setEditingPlan(null);
                setEditingDiscount(null);
                setEditingDiscountPlan(null);
                setConfirmDelete(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const switchTab = (nextTab) => {
        setTab(nextTab);
        router.get(
            route('finance.settings.index'),
            { branch_id: filters.branch_id, tab: nextTab },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const executeConfirmedDelete = () => {
        if (!confirmDelete?.url) return;
        setDeleting(true);
        router.delete(confirmDelete.url, {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setConfirmDelete(null);
            },
        });
    };

    const runDiscountSimulator = async () => {
        setDiscSimLoading(true);
        setDiscSimError('');
        try {
            const res = await axios.post(route('finance.discount-plans.simulate'), {
                ...discSimParams,
                discount_plan_id: discSimParams.discount_plan_id || null,
                tuition_amount: Number(discSimParams.tuition_amount) || 0,
                sibling_rank: Number(discSimParams.sibling_rank) || 1,
            });
            setDiscSimResult(res.data?.data || null);
        } catch (err) {
            const firstErr = err?.response?.data?.errors
                ? Object.values(err.response.data.errors).flat()[0]
                : null;
            setDiscSimError(err?.response?.data?.message || firstErr || 'تعذر تشغيل محاكي التخفيضات.');
        } finally {
            setDiscSimLoading(false);
        }
    };

    const activeYearId = academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '';
    const [matrixYearId, setMatrixYearId] = useState(activeYearId);
    const [matrixViewMode, setMatrixViewMode] = useState('matrix');
    const [matrixValues, setMatrixValues] = useState(() => {
        const init = {};
        feeStructures.forEach((fs) => {
            if (fs.grade_id && String(fs.academic_year_id) === String(activeYearId) && fs.is_active) {
                init[`${fs.grade_id}_${fs.fee_type_id}`] = String(fs.amount);
            }
        });
        return init;
    });

    const loadMatrixForYear = (yearId) => {
        setMatrixYearId(yearId);
        const next = {};
        feeStructures.forEach((fs) => {
            if (fs.grade_id && String(fs.academic_year_id) === String(yearId) && fs.is_active) {
                next[`${fs.grade_id}_${fs.fee_type_id}`] = String(fs.amount);
            }
        });
        setMatrixValues(next);
    };

    const handleSaveMatrix = () => {
        const cells = [];
        grades.forEach((g) => {
            feeTypes.filter((ft) => ft.is_active).forEach((ft) => {
                const raw = matrixValues[`${g.id}_${ft.id}`];
                cells.push({
                    grade_id: g.id,
                    fee_type_id: ft.id,
                    amount: raw === '' || raw === undefined ? null : Number(raw),
                });
            });
        });
        router.post(route('finance.fee-structures.matrix'), {
            branch_id: filters.branch_id,
            academic_year_id: matrixYearId,
            cells,
        });
    };

    const applyRowToSection = (sourceGrade) => {
        const sameSectionGrades = grades.filter((g) => g.section_id === sourceGrade.section_id);
        const next = { ...matrixValues };
        feeTypes.filter((ft) => ft.is_active).forEach((ft) => {
            const val = matrixValues[`${sourceGrade.id}_${ft.id}`];
            sameSectionGrades.forEach((target) => {
                if (val !== undefined) {
                    next[`${target.id}_${ft.id}`] = val;
                }
            });
        });
        setMatrixValues(next);
    };

    const feePlanForm = useForm({
        branch_id: filters.branch_id,
        academic_year_id: activeYearId,
        section_id: '',
        grade_id: '',
        default_installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        name: '',
        code: '',
        description: '',
        is_default: false,
        is_active: true,
        items: feeTypes.slice(0, 1).map((ft) => ({ fee_type_id: ft.id, amount: '', is_optional: false })),
    });

    const [simParams, setSimParams] = useState({
        branch_id: filters.branch_id,
        academic_year_id: activeYearId,
        grade_id: grades[0]?.id || '',
        fee_plan_id: '',
        installment_plan_id: installmentPlans.find((p) => p.is_default)?.id || '',
        is_new_student: true,
        has_transport: false,
        has_siblings: false,
        is_tax_exempt: false,
    });
    const [simResult, setSimResult] = useState(null);
    const [simLoading, setSimLoading] = useState(false);
    const [simError, setSimError] = useState('');

    const runSimulator = async () => {
        setSimLoading(true);
        setSimError('');
        try {
            const res = await axios.post(route('finance.fee-plans.simulate'), simParams);
            setSimResult(res.data?.data || null);
        } catch (err) {
            const firstErr = err?.response?.data?.errors
                ? Object.values(err.response.data.errors).flat()[0]
                : null;
            setSimError(err?.response?.data?.message || firstErr || 'تعذر تشغيل حاسبة خطة الرسوم.');
        } finally {
            setSimLoading(false);
        }
    };

    const settingsForm = useForm({
        branch_id: filters.branch_id,
        currency_code: setting?.currency_code || 'YER',
        currency_symbol: setting?.currency_symbol || 'ريال',
        currency_subunit: setting?.currency_subunit || 'فلس',
        vat_enabled: Boolean(setting?.vat_enabled),
        vat_rate: setting?.vat_rate ?? 0,
        tax_registration_number: setting?.tax_registration_number || '',
        invoice_prefix: setting?.invoice_prefix || 'INV',
        receipt_prefix: setting?.receipt_prefix || 'REC',
        refund_prefix: setting?.refund_prefix || 'REF',
        numbering_reset_yearly: setting?.numbering_reset_yearly !== false,
        accounting_lock_date: setting?.accounting_lock_date ? String(setting.accounting_lock_date).slice(0, 10) : '',
        allow_backdated_payments: setting?.allow_backdated_payments !== false,
        voucher_posting_mode: setting?.voucher_posting_mode || 'auto_post',
        posting_approval_threshold: setting?.posting_approval_threshold ?? 0,
        require_daily_cashbox_closing: Boolean(setting?.require_daily_cashbox_closing),
        auto_block_enabled: Boolean(setting?.auto_block_enabled),
        auto_block_overdue_days: setting?.auto_block_overdue_days ?? 15,
        auto_block_min_amount: setting?.auto_block_min_amount ?? 0,
        reminder_days_before: Array.isArray(setting?.reminder_days_before) ? setting.reminder_days_before : [7, 3],
        bank_accounts: setting?.bank_accounts || [],
        invoice_footer_notes: setting?.invoice_footer_notes || '',
    });

    const cloneForm = useForm({
        branch_id: filters.branch_id,
        source_year_id: academicYears[1]?.id || academicYears[0]?.id || '',
        target_year_id: academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '',
        percent_adjustment: 0,
    });

    const feeTypeForm = useForm({
        branch_id: filters.branch_id, name: '', code: '', category: 'tuition',
        billing_frequency: 'annual', student_scope: 'all',
        is_taxable: false, is_mandatory: true, is_discountable: true, is_refundable: true, is_active: true, sort_order: 0,
    });

    const structureForm = useForm({
        branch_id: filters.branch_id,
        academic_year_id: academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '',
        fee_type_id: feeTypes[0]?.id || '',
        section_id: '', grade_id: '', amount: '', tax_rate_override: '',
        applies_only_to_transport_subscribers: false, is_active: true,
    });

    const planForm = useForm({
        branch_id: filters.branch_id,
        academic_year_id: academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '',
        name: '', description: '', is_default: false, is_active: true,
        items: [
            { title: 'القسط الأول', percentage: 50, due_date: '' },
            { title: 'القسط الثاني', percentage: 50, due_date: '' },
        ],
    });

    const discountForm = useForm({
        branch_id: filters.branch_id, name: '', code: '', type: 'percentage', value: 10,
        rule_kind: 'manual', sibling_min_count: 2, sibling_tiers: [],
        max_amount: '', applicable_fee_type_ids: [], valid_from: '', valid_until: '',
        requires_approval: true, is_stackable: false, auto_apply: false, priority: 10, is_active: true,
    });

    const discountPlanForm = useForm({
        branch_id: filters.branch_id,
        academic_year_id: activeYearId,
        name: '',
        code: '',
        stacking_policy: 'highest_only',
        max_total_discount_percent: '',
        max_total_discount_amount: '',
        budget_cap: '',
        is_default: false,
        is_active: true,
        description: '',
        rules: [],
    });

    // Synchronize forms, matrix, and simulators whenever branch or server data changes
    useEffect(() => {
        const nextYearId = academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '';
        const effectiveYearId = academicYears.some((y) => String(y.id) === String(matrixYearId))
            ? matrixYearId
            : nextYearId;

        setMatrixYearId(effectiveYearId);
        const nextMatrix = {};
        feeStructures.forEach((fs) => {
            if (fs.grade_id && String(fs.academic_year_id) === String(effectiveYearId) && fs.is_active) {
                nextMatrix[`${fs.grade_id}_${fs.fee_type_id}`] = String(fs.amount);
            }
        });
        setMatrixValues(nextMatrix);
    }, [feeStructures, filters.branch_id, academicYears]);

    useEffect(() => {
        settingsForm.setData({
            branch_id: filters.branch_id,
            currency_code: setting?.currency_code || 'YER',
            currency_symbol: setting?.currency_symbol || 'ريال',
            currency_subunit: setting?.currency_subunit || 'فلس',
            vat_enabled: Boolean(setting?.vat_enabled),
            vat_rate: setting?.vat_rate ?? 0,
            tax_registration_number: setting?.tax_registration_number || '',
            invoice_prefix: setting?.invoice_prefix || 'INV',
            receipt_prefix: setting?.receipt_prefix || 'REC',
            refund_prefix: setting?.refund_prefix || 'REF',
            numbering_reset_yearly: setting?.numbering_reset_yearly !== false,
            accounting_lock_date: setting?.accounting_lock_date ? String(setting.accounting_lock_date).slice(0, 10) : '',
            allow_backdated_payments: setting?.allow_backdated_payments !== false,
            voucher_posting_mode: setting?.voucher_posting_mode || 'auto_post',
            posting_approval_threshold: setting?.posting_approval_threshold ?? 0,
            require_daily_cashbox_closing: Boolean(setting?.require_daily_cashbox_closing),
            auto_block_enabled: Boolean(setting?.auto_block_enabled),
            auto_block_overdue_days: setting?.auto_block_overdue_days ?? 15,
            auto_block_min_amount: setting?.auto_block_min_amount ?? 0,
            reminder_days_before: Array.isArray(setting?.reminder_days_before) ? setting.reminder_days_before : [7, 3],
            bank_accounts: setting?.bank_accounts || [],
            invoice_footer_notes: setting?.invoice_footer_notes || '',
        });

        const nextYearId = academicYears.find((y) => y.is_active)?.id || academicYears[0]?.id || '';
        const defaultInstId = installmentPlans.find((p) => p.is_default)?.id || '';
        const defaultDiscPlanId = discountPlans.find((p) => p.is_default)?.id || '';

        cloneForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            source_year_id: academicYears[1]?.id || academicYears[0]?.id || '',
            target_year_id: nextYearId,
        }));
        feeTypeForm.setData('branch_id', filters.branch_id);
        structureForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: nextYearId,
            fee_type_id: feeTypes[0]?.id || '',
        }));
        planForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: nextYearId,
        }));
        discountForm.setData('branch_id', filters.branch_id);
        discountPlanForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: nextYearId,
        }));
        feePlanForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: nextYearId,
            default_installment_plan_id: defaultInstId,
        }));
        setSimParams((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: nextYearId,
            grade_id: grades[0]?.id || '',
            installment_plan_id: defaultInstId,
        }));
        setDiscSimParams((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: nextYearId,
            discount_plan_id: defaultDiscPlanId,
            selected_rule_ids: [],
        }));
    }, [filters.branch_id, setting?.updated_at]);

    const toggleRuleFeeType = (currentIds, ftId) => {
        const list = Array.isArray(currentIds) ? currentIds.map(Number) : [];
        return list.includes(Number(ftId)) ? list.filter((id) => id !== Number(ftId)) : [...list, Number(ftId)];
    };

    const togglePlanRule = (formState, setFn, ruleId) => {
        const current = Array.isArray(formState.rules) ? [...formState.rules] : [];
        const existsIdx = current.findIndex((r) => Number(r.discount_rule_id) === Number(ruleId));
        if (existsIdx >= 0) {
            current.splice(existsIdx, 1);
        } else {
            current.push({ discount_rule_id: Number(ruleId), override_value: '', sort_order: current.length });
        }
        setFn({ ...formState, rules: current });
    };

    const currentYear = new Date().getFullYear();
    const previewNum = (prefix) =>
        settingsForm.data.numbering_reset_yearly ? `${prefix || 'DOC'}-${currentYear}-0001` : `${prefix || 'DOC'}-0001`;

    const addReminderDay = () => {
        const val = parseInt(newReminderDay, 10);
        if (Number.isNaN(val) || val < 0 || val > 90) return;
        const current = settingsForm.data.reminder_days_before || [];
        if (!current.includes(val)) {
            settingsForm.setData('reminder_days_before', [...current, val].sort((a, b) => b - a));
        }
        setNewReminderDay('');
    };

    const removeReminderDay = (day) => {
        settingsForm.setData('reminder_days_before', (settingsForm.data.reminder_days_before || []).filter((d) => d !== day));
    };

    const addBankAccount = () => {
        settingsForm.setData('bank_accounts', [
            ...(settingsForm.data.bank_accounts || []),
            { bank_name: '', account_name: '', account_number: '', iban: '', is_active: true },
        ]);
    };

    const removeBankAccount = (idx) => {
        settingsForm.setData('bank_accounts', settingsForm.data.bank_accounts.filter((_, i) => i !== idx));
    };

    const updateBankAccount = (idx, field, val) => {
        const next = [...settingsForm.data.bank_accounts];
        next[idx] = { ...next[idx], [field]: val };
        settingsForm.setData('bank_accounts', next);
    };

    const applyInstallmentPreset = (presetKey) => {
        if (presetKey === 'single') {
            planForm.setData({ ...planForm.data, name: 'دفعة واحدة (سنوي)', items: [{ title: 'دفعة كاملة', percentage: 100, due_date: '' }] });
        } else if (presetKey === 'two') {
            planForm.setData({ ...planForm.data, name: 'دفعتان (فصلان دراسيان)', items: [{ title: 'القسط الأول (الفصل الأول)', percentage: 50, due_date: '' }, { title: 'القسط الثاني (الفصل الثاني)', percentage: 50, due_date: '' }] });
        } else if (presetKey === 'four') {
            planForm.setData({ ...planForm.data, name: '4 دفعات ربع سنوية', items: [1, 2, 3, 4].map((n) => ({ title: `القسط ${n}`, percentage: 25, due_date: '' })) });
        } else if (presetKey === 'ten') {
            planForm.setData({ ...planForm.data, name: '10 أقساط شهرية', items: Array.from({ length: 10 }, (_, idx) => ({ title: `القسط الشهري ${idx + 1}`, percentage: 10, due_date: '' })) });
        }
    };

    const addPlanItem = () => planForm.setData('items', [...planForm.data.items, { title: '', percentage: 0, due_date: '' }]);
    const updatePlanItem = (idx, field, val) => {
        const next = [...planForm.data.items];
        next[idx] = { ...next[idx], [field]: val };
        planForm.setData('items', next);
    };
    const planPctTotal = planForm.data.items.reduce((sum, i) => sum + Number(i.percentage || 0), 0);
    const planPctValid = Math.abs(planPctTotal - 100) < 0.01;

    const tabCount = {
        fee_types: feeTypes.length,
        fee_structures: feeStructures.length,
        fee_plans: feePlans.length,
        installment_plans: installmentPlans.length,
        discount_rules: discountRules.length + discountPlans.length,
    };

    const activeFeeTypes = feeTypes.filter((ft) => ft.is_active);

    return (
        <AdminLayout activeMenu="إعدادات الرسوم والخطط">
            <Head title="إعدادات الرسوم والخطط" />

            <div className="space-y-5 pb-6">
                {/* Flash & Validation Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 p-4 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200">
                        <div className="flex items-center gap-2.5 text-sm font-bold">
                            <CheckCircle2 size={18} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/50">
                            <X size={16} />
                        </button>
                    </div>
                )}
                {!dismissedFlash && flash?.error && (
                    <div className="flex items-start justify-between gap-3 p-4 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200">
                        <div className="flex items-center gap-2.5 text-sm font-bold">
                            <AlertCircle size={18} className="text-rose-600 dark:text-rose-400 shrink-0" />
                            <span>{flash.error}</span>
                        </div>
                        <button type="button" onClick={() => setDismissedFlash(true)} className="p-1 rounded-lg hover:bg-rose-100 dark:hover:bg-rose-900/50">
                            <X size={16} />
                        </button>
                    </div>
                )}
                {Object.keys(errors || {}).length > 0 && (
                    <div className="p-4 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200 text-xs font-bold space-y-1">
                        {Object.values(errors).map((err, i) => <p key={i}>• {err}</p>)}
                    </div>
                )}

                {/* Hero Header Card */}
                <div className="erp-page-header">
                    <div className="p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400">
                                <Link href={route('finance.payments.index')} className="inline-flex items-center gap-1 hover:text-emerald-600 dark:hover:text-emerald-400 transition-colors">
                                    <ArrowRight size={13} />
                                    المالية وسندات القبض
                                </Link>
                                <span className="text-slate-300 dark:text-slate-700">/</span>
                                <span className="text-emerald-600 dark:text-emerald-400">إعدادات الرسوم والخطط المالية</span>
                            </div>

                            <div className="flex items-start sm:items-center gap-3.5">
                                <div className="p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-900/25 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60 shrink-0">
                                    <Sliders size={24} />
                                </div>
                                <div>
                                    <h1 className="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                        إعدادات الرسوم والخطط المالية
                                    </h1>
                                    <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                        إدارة العملة والترقيم وسياسة ترحيل السندات وإقفال الفترة المحاسبية ومصفوفة التسعيرة وخطط التقسيط والتخفيضات.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            <button
                                type="button"
                                onClick={() => setShowCloneModal(true)}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-md bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 dark:hover:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-800/50 text-xs font-bold transition-colors"
                            >
                                <Copy size={15} />
                                نسخ من سنة سابقة
                            </button>
                            {canSwitchBranches && branches.length > 1 && (
                                <div className="relative">
                                    <Building2 size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <FinanceSelect
                                        value={filters.branch_id || ''}
                                        onChange={(e) => router.get(route('finance.settings.index'), { branch_id: e.target.value, tab })}
                                        className="pr-9 pl-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-medium focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                    >
                                        {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                    </FinanceSelect>
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Quick Summary Strip */}
                    <div className="px-5 sm:px-6 pb-4 grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        {[
                            { key: 'fee_types', label: 'بنود الرسوم', count: feeTypes.length, cls: 'text-sky-600 dark:text-sky-400 bg-sky-50/70 dark:bg-sky-900/20' },
                            { key: 'fee_plans', label: 'خطط الرسوم', count: feePlans.length, cls: 'text-emerald-600 dark:text-emerald-400 bg-emerald-50/70 dark:bg-emerald-900/20' },
                            { key: 'installment_plans', label: 'خطط التقسيط', count: installmentPlans.length, cls: 'text-amber-600 dark:text-amber-400 bg-amber-50/70 dark:bg-amber-900/20' },
                            { key: 'discount_rules', label: 'بنود التخفيضات', count: discountRules.length, cls: 'text-indigo-600 dark:text-indigo-400 bg-indigo-50/70 dark:bg-indigo-900/20' },
                        ].map((s) => (
                            <button
                                key={s.key}
                                type="button"
                                onClick={() => switchTab(s.key)}
                                className="flex items-center justify-between px-3.5 py-2.5 rounded-md border border-slate-100 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 bg-slate-50/60 dark:bg-slate-800/40 transition-colors"
                            >
                                <span className="text-[11px] font-bold text-slate-600 dark:text-slate-300">{s.label}</span>
                                <span className={`px-2 py-0.5 rounded-lg text-xs font-extrabold tabular-nums ${s.cls}`}>{s.count}</span>
                            </button>
                        ))}
                    </div>
                </div>

                {/* Segmented Tabs Bar */}
                <div className="overflow-x-auto pb-1">
                    <div className="inline-flex p-1.5 rounded-lg bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/60 gap-1 min-w-max">
                        {TABS.map((t) => {
                            const active = tab === t.key;
                            const count = tabCount[t.key];
                            return (
                                <button
                                    key={t.key}
                                    type="button"
                                    onClick={() => switchTab(t.key)}
                                    className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-md text-xs sm:text-sm font-bold transition-all whitespace-nowrap ${
                                        active
                                            ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400'
                                            : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <t.icon size={15} />
                                    <span>{t.label}</span>
                                    {count !== undefined && (
                                        <span className={`px-1.5 py-0.5 rounded-md text-[10px] tabular-nums ${
                                            active
                                                ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                                : 'bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-300'
                                        }`}>
                                            {count}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* ==================== TAB 1: GENERAL SETTINGS ==================== */}
                {tab === 'general' && (
                    <form onSubmit={(e) => { e.preventDefault(); settingsForm.put(route('finance.settings.update')); }} className="space-y-5">
                        {/* Card 1: Currency & Tax */}
                        <div className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader icon={Building2} tone="emerald" title="العملة والتفقيط والضريبة" subtitle="إعداد العملة الرسمية وإعدادات ضريبة القيمة المضافة" />
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label className={labelCls}>رمز العملة (Code)</label>
                                    <input value={settingsForm.data.currency_code} onChange={(e) => settingsForm.setData('currency_code', e.target.value)} className={inputCls} />
                                </div>
                                <div>
                                    <label className={labelCls}>اسم العملة (في السندات والتفقيط)</label>
                                    <input value={settingsForm.data.currency_symbol} onChange={(e) => settingsForm.setData('currency_symbol', e.target.value)} className={inputCls} />
                                </div>
                                <div>
                                    <label className={labelCls}>الوحدة الفرعية (فلس / هللة)</label>
                                    <input value={settingsForm.data.currency_subunit} onChange={(e) => settingsForm.setData('currency_subunit', e.target.value)} className={inputCls} />
                                </div>
                                <div>
                                    <label className={labelCls}>الرقم الضريبي للمدرسة (اختياري)</label>
                                    <input value={settingsForm.data.tax_registration_number} onChange={(e) => settingsForm.setData('tax_registration_number', e.target.value)} className={`${inputCls} font-mono`} />
                                </div>
                                <div>
                                    <label className={labelCls}>نسبة الضريبة (%)</label>
                                    <input type="number" step="0.01" value={settingsForm.data.vat_rate} onChange={(e) => settingsForm.setData('vat_rate', e.target.value)} className={`${inputCls} tabular-nums`} />
                                </div>
                                <div className="flex items-end">
                                    <label className={`${chipCheckCls} w-full py-2.5 justify-center`}>
                                        <input type="checkbox" className="rounded text-emerald-600 focus:ring-emerald-500" checked={settingsForm.data.vat_enabled} onChange={(e) => settingsForm.setData('vat_enabled', e.target.checked)} />
                                        تفعيل ضريبة القيمة المضافة (VAT)
                                    </label>
                                </div>
                            </div>
                        </div>

                        {/* Card 2: Sequential Numbering & Live Preview */}
                        <div className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader icon={Hash} tone="sky" title="الترقيم التسلسلي والمعاينة الحية" subtitle="تخصيص بادئات الفواتير وسندات القبض والاسترداد" />
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label className={labelCls}>بادئة الفواتير</label>
                                    <input value={settingsForm.data.invoice_prefix} onChange={(e) => settingsForm.setData('invoice_prefix', e.target.value)} className={`${inputCls} font-mono`} />
                                    <div className="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-sky-900/25 text-[11px] font-bold text-sky-700 dark:text-sky-300">
                                        معاينة: <span className="font-mono">{previewNum(settingsForm.data.invoice_prefix)}</span>
                                    </div>
                                </div>
                                <div>
                                    <label className={labelCls}>بادئة سندات القبض</label>
                                    <input value={settingsForm.data.receipt_prefix} onChange={(e) => settingsForm.setData('receipt_prefix', e.target.value)} className={`${inputCls} font-mono`} />
                                    <div className="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-900/25 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                                        معاينة: <span className="font-mono">{previewNum(settingsForm.data.receipt_prefix)}</span>
                                    </div>
                                </div>
                                <div>
                                    <label className={labelCls}>بادئة سندات الاسترداد</label>
                                    <input value={settingsForm.data.refund_prefix} onChange={(e) => settingsForm.setData('refund_prefix', e.target.value)} className={`${inputCls} font-mono`} />
                                    <div className="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-50 dark:bg-rose-900/25 text-[11px] font-bold text-rose-700 dark:text-rose-300">
                                        معاينة: <span className="font-mono">{previewNum(settingsForm.data.refund_prefix)}</span>
                                    </div>
                                </div>
                            </div>
                            <label className={chipCheckCls}>
                                <input type="checkbox" className="rounded text-sky-600 focus:ring-sky-500" checked={settingsForm.data.numbering_reset_yearly} onChange={(e) => settingsForm.setData('numbering_reset_yearly', e.target.checked)} />
                                إدراج السنة وتجديد التسلسل سنوياً
                            </label>
                        </div>

                        {/* Card 3: Voucher Posting Policy & Accounting Lock */}
                        <div className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader icon={ShieldCheck} tone="indigo" title="سياسة ترحيل السندات وإقفال الفترة المحاسبية" subtitle="التحكم في آلية الترحيل وتاريخ الإقفال لمنع التعديل بأثر رجعي" />
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label className={labelCls}>آلية ترحيل السندات</label>
                                    <FinanceSelect value={settingsForm.data.voucher_posting_mode} onChange={(e) => settingsForm.setData('voucher_posting_mode', e.target.value)} className={inputCls}>
                                        <option value="auto_post">ترحيل فوري عند التسجيل (Auto Post)</option>
                                        <option value="draft_then_post">حفظ كمسودة ثم مراجعة وترحيل (Draft → Post)</option>
                                        <option value="threshold_post">ترحيل فوري تحت حد مبلغ (Threshold)</option>
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>حد الترحيل الفوري (لوضعية Threshold)</label>
                                    <input type="number" step="0.01" disabled={settingsForm.data.voucher_posting_mode !== 'threshold_post'} value={settingsForm.data.posting_approval_threshold} onChange={(e) => settingsForm.setData('posting_approval_threshold', e.target.value)} className={`${inputCls} tabular-nums`} />
                                </div>
                                <div>
                                    <label className={labelCls}>تاريخ إقفال الفترة المحاسبية</label>
                                    <FinanceDateInput type="date" value={settingsForm.data.accounting_lock_date} onChange={(e) => settingsForm.setData('accounting_lock_date', e.target.value)} className={inputCls} />
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2.5">
                                <label className={chipCheckCls}>
                                    <input type="checkbox" className="rounded text-indigo-600 focus:ring-indigo-500" checked={settingsForm.data.allow_backdated_payments} onChange={(e) => settingsForm.setData('allow_backdated_payments', e.target.checked)} />
                                    السماح بتسجيل سندات بتاريخ سابق لليوم
                                </label>
                                <label className={chipCheckCls}>
                                    <input type="checkbox" className="rounded text-indigo-600 focus:ring-indigo-500" checked={settingsForm.data.require_daily_cashbox_closing} onChange={(e) => settingsForm.setData('require_daily_cashbox_closing', e.target.checked)} />
                                    تفعيل نظام إقفال الصندوق اليومي
                                </label>
                            </div>
                        </div>

                        {/* Card 4: Auto Block & Reminders */}
                        <div className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader icon={Bell} tone="amber" title="الحجب التلقائي وأيام التذكير قبل الاستحقاق" subtitle="تنبيهات الأقساط الاستباقية وضوابط حجب النتائج عند التأخر" />
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label className={labelCls}>أيام التأخير قبل الحجب التلقائي</label>
                                    <input type="number" value={settingsForm.data.auto_block_overdue_days} onChange={(e) => settingsForm.setData('auto_block_overdue_days', e.target.value)} className={`${inputCls} tabular-nums`} />
                                </div>
                                <div>
                                    <label className={labelCls}>الحد الأدنى للمتأخرات للحجب</label>
                                    <input type="number" step="0.01" value={settingsForm.data.auto_block_min_amount} onChange={(e) => settingsForm.setData('auto_block_min_amount', e.target.value)} className={`${inputCls} tabular-nums`} />
                                </div>
                                <div className="flex items-end">
                                    <label className={`${chipCheckCls} w-full py-2.5 justify-center`}>
                                        <input type="checkbox" className="rounded text-amber-600 focus:ring-amber-500" checked={settingsForm.data.auto_block_enabled} onChange={(e) => settingsForm.setData('auto_block_enabled', e.target.checked)} />
                                        تفعيل الحجب التلقائي عند التأخر
                                    </label>
                                </div>
                            </div>
                            <div className="space-y-2 pt-1">
                                <label className={labelCls}>أيام إرسال التذكير قبل تاريخ استحقاق القسط:</label>
                                <div className="flex flex-wrap items-center gap-2">
                                    {(settingsForm.data.reminder_days_before || []).map((day) => (
                                        <span key={day} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-amber-50 dark:bg-amber-900/25 border border-amber-200 dark:border-amber-800/60 text-amber-800 dark:text-amber-300 text-xs font-bold tabular-nums">
                                            قبل {day} يوم
                                            <button type="button" onClick={() => removeReminderDay(day)} className="text-amber-600 hover:text-rose-600 transition-colors">
                                                <X size={12} />
                                            </button>
                                        </span>
                                    ))}
                                    <div className="inline-flex items-center gap-1.5">
                                        <input
                                            type="number"
                                            min="0"
                                            max="90"
                                            placeholder="عدد الأيام"
                                            value={newReminderDay}
                                            onChange={(e) => setNewReminderDay(e.target.value)}
                                            onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), addReminderDay())}
                                            className="w-24 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-2.5 py-1.5 text-xs"
                                        />
                                        <button type="button" onClick={addReminderDay} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md bg-slate-100 hover:bg-amber-50 text-slate-700 hover:text-amber-700 dark:bg-slate-800 dark:text-slate-200 text-xs font-bold transition-colors">
                                            <Plus size={13} /> إضافة
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Card 5: Bank Accounts & Footer */}
                        <div className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader
                                icon={Landmark}
                                tone="emerald"
                                title="البنوك والحسابات البنكية المعتمدة"
                                subtitle="تظهر أسماء البنوك المفعّلة تلقائياً كقائمة منسدلة عند اختيار «تحويل بنكي» أو «شيك» في التحصيل وبوابة ولي الأمر"
                                action={
                                    <button type="button" onClick={addBankAccount} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 text-xs font-bold transition-colors">
                                        <Plus size={14} /> إضافة بنك / حساب
                                    </button>
                                }
                            />
                            {settingsForm.data.bank_accounts.length === 0 ? (
                                <div className="text-center py-6 rounded-lg border border-dashed border-slate-200 dark:border-slate-700 text-xs text-slate-400">
                                    لا توجد بنوك أو حسابات بنكية مضافة بعد — اضغط «إضافة بنك / حساب» للبدء.
                                </div>
                            ) : (
                                <div className="space-y-2.5">
                                    {settingsForm.data.bank_accounts.map((acc, idx) => {
                                        const isActive = acc.is_active !== false;
                                        return (
                                            <div key={idx} className={`grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center p-3 rounded-lg border transition-colors ${isActive ? 'bg-slate-50/70 dark:bg-slate-800/40 border-slate-200 dark:border-slate-700/80' : 'bg-slate-100/70 dark:bg-slate-900 border-slate-200/60 dark:border-slate-800 opacity-70'}`}>
                                                <input required placeholder="اسم البنك *" value={acc.bank_name || ''} onChange={(e) => updateBankAccount(idx, 'bank_name', e.target.value)} className={`${inputCls} md:col-span-3 !rounded-md`} />
                                                <input placeholder="اسم صاحب الحساب (اختياري)" value={acc.account_name || ''} onChange={(e) => updateBankAccount(idx, 'account_name', e.target.value)} className={`${inputCls} md:col-span-3 !rounded-md`} />
                                                <input placeholder="رقم الحساب (اختياري)" value={acc.account_number || ''} onChange={(e) => updateBankAccount(idx, 'account_number', e.target.value)} className={`${inputCls} md:col-span-2 font-mono !rounded-md`} />
                                                <input placeholder="IBAN (اختياري)" value={acc.iban || ''} onChange={(e) => updateBankAccount(idx, 'iban', e.target.value)} className={`${inputCls} md:col-span-2 font-mono !rounded-md`} />
                                                <div className="md:col-span-2 flex items-center justify-end gap-2">
                                                    <label className="inline-flex items-center gap-1 text-[11px] font-bold text-slate-600 dark:text-slate-300 cursor-pointer whitespace-nowrap" title="إظهار البنك في القوائم المنسدلة">
                                                        <input
                                                            type="checkbox"
                                                            className="rounded text-emerald-600"
                                                            checked={isActive}
                                                            onChange={(e) => updateBankAccount(idx, 'is_active', e.target.checked)}
                                                        />
                                                        مفعّل
                                                    </label>
                                                    <button type="button" onClick={() => removeBankAccount(idx)} className="p-1.5 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/30 rounded-md transition-colors" title="حذف البنك">
                                                        <Trash2 size={15} />
                                                    </button>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                            <div>
                                <label className={labelCls}>ملاحظات تذييل الفاتورة</label>
                                <textarea rows={2} value={settingsForm.data.invoice_footer_notes} onChange={(e) => settingsForm.setData('invoice_footer_notes', e.target.value)} placeholder="ملاحظة تظهر أسفل الفواتير وسندات القبض..." className={inputCls} />
                            </div>
                        </div>

                        {/* Sticky Save Bar */}
                        <div className="sticky bottom-3 z-20 flex items-center justify-between gap-3 px-5 py-3.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
                            <span className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                تأكد من حفظ التغييرات لتطبيقها على جميع العمليات المالية في هذا الفرع.
                            </span>
                            <button
                                type="submit"
                                disabled={settingsForm.processing}
                                className="inline-flex items-center gap-2 px-6 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50 shrink-0 transition-colors"
                            >
                                {settingsForm.processing ? <RefreshCw size={16} className="animate-spin" /> : <Save size={16} />}
                                حفظ جميع الإعدادات
                            </button>
                        </div>
                    </form>
                )}

                {/* ==================== TAB 2: FEE TYPES ==================== */}
                {tab === 'fee_types' && (
                    <div className="space-y-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                feeTypeForm.post(route('finance.fee-types.store'), { onSuccess: () => feeTypeForm.reset('name', 'code') });
                            }}
                            className={`${cardCls} p-5 space-y-4`}
                        >
                            <SectionHeader icon={Layers} tone="sky" title="إضافة بند رسوم جديد" subtitle="تعريف بنود الرسوم وخصائصها المحاسبية (إلزامي، قابل للخصم، مسترد، ضريبي)" />
                            <div className="grid grid-cols-1 md:grid-cols-5 gap-3">
                                <div>
                                    <label className={labelCls}>اسم البند</label>
                                    <input placeholder="مثال: الرسوم الدراسية" required value={feeTypeForm.data.name} onChange={(e) => feeTypeForm.setData('name', e.target.value)} className={inputCls} />
                                </div>
                                <div>
                                    <label className={labelCls}>الكود</label>
                                    <input placeholder="TUITION" required value={feeTypeForm.data.code} onChange={(e) => feeTypeForm.setData('code', e.target.value)} className={`${inputCls} font-mono`} />
                                </div>
                                <div>
                                    <label className={labelCls}>الفئة</label>
                                    <FinanceSelect value={feeTypeForm.data.category} onChange={(e) => feeTypeForm.setData('category', e.target.value)} className={inputCls}>
                                        <option value="tuition">رسوم دراسية</option>
                                        <option value="registration">تسجيل</option>
                                        <option value="books">كتب</option>
                                        <option value="transport">نقل</option>
                                        <option value="uniform">زي مدرسي</option>
                                        <option value="activity">أنشطة</option>
                                        <option value="other">أخرى</option>
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>الدورية</label>
                                    <FinanceSelect value={feeTypeForm.data.billing_frequency} onChange={(e) => feeTypeForm.setData('billing_frequency', e.target.value)} className={inputCls}>
                                        <option value="annual">سنوي</option>
                                        <option value="semester">فصلي</option>
                                        <option value="monthly">شهري</option>
                                        <option value="one_time">مرة واحدة</option>
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>نطاق الشمول</label>
                                    <FinanceSelect value={feeTypeForm.data.student_scope} onChange={(e) => feeTypeForm.setData('student_scope', e.target.value)} className={inputCls}>
                                        <option value="all">جميع الطلاب</option>
                                        <option value="new_only">المستجدون فقط</option>
                                        <option value="returning_only">المستمرون فقط</option>
                                        <option value="transport_only">مشتركو النقل فقط</option>
                                    </FinanceSelect>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                <div className="flex flex-wrap gap-2">
                                    <label className={chipCheckCls}><input type="checkbox" className="rounded text-sky-600" checked={feeTypeForm.data.is_mandatory} onChange={(e) => feeTypeForm.setData('is_mandatory', e.target.checked)} /> إلزامي</label>
                                    <label className={chipCheckCls}><input type="checkbox" className="rounded text-emerald-600" checked={feeTypeForm.data.is_discountable} onChange={(e) => feeTypeForm.setData('is_discountable', e.target.checked)} /> قابل للخصم</label>
                                    <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={feeTypeForm.data.is_refundable} onChange={(e) => feeTypeForm.setData('is_refundable', e.target.checked)} /> قابل للاسترداد</label>
                                    <label className={chipCheckCls}><input type="checkbox" className="rounded text-amber-600" checked={feeTypeForm.data.is_taxable} onChange={(e) => feeTypeForm.setData('is_taxable', e.target.checked)} /> خاضع للضريبة</label>
                                </div>
                                <button type="submit" disabled={feeTypeForm.processing} className="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition-colors">
                                    <Plus size={16} /> إضافة بند رسم
                                </button>
                            </div>
                        </form>

                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3.5">البند</th>
                                            <th className="px-4 py-3.5">الدورية</th>
                                            <th className="px-4 py-3.5">نطاق الشمول</th>
                                            <th className="px-4 py-3.5">الخصائص المحاسبية</th>
                                            <th className="px-4 py-3.5 text-center">إجراء</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {feeTypes.length === 0 ? (
                                            <tr><td colSpan={5} className="text-center py-12 text-slate-400 text-sm">لا توجد بنود رسوم مضافة بعد</td></tr>
                                        ) : feeTypes.map((ft) => (
                                            <tr key={ft.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                                                <td className="px-4 py-3.5">
                                                    <div className="font-bold text-slate-900 dark:text-white">{ft.name}</div>
                                                    <div className="text-[11px] font-mono text-slate-400 mt-0.5">{ft.code}</div>
                                                </td>
                                                <td className="px-4 py-3.5 text-xs font-semibold text-slate-600 dark:text-slate-300">{FREQ_LABELS[ft.billing_frequency] || ft.billing_frequency}</td>
                                                <td className="px-4 py-3.5 text-xs">
                                                    <span className="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-bold">{SCOPE_LABELS[ft.student_scope] || ft.student_scope}</span>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <div className="flex flex-wrap gap-1 text-[10px] font-bold">
                                                        {ft.is_mandatory && <span className="px-2 py-0.5 rounded bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300">إلزامي</span>}
                                                        {ft.is_discountable ? <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">قابل للخصم</span> : <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-500 dark:bg-slate-800">لا يُخصم</span>}
                                                        {ft.is_refundable ? <span className="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">مسترد</span> : <span className="px-2 py-0.5 rounded bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300">غير مسترد</span>}
                                                        {ft.is_taxable && <span className="px-2 py-0.5 rounded bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">ضريبي</span>}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <div className="flex items-center justify-center gap-2">
                                                        <button type="button" onClick={() => setEditingFeeType({ ...ft })} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-xs font-bold transition-colors">
                                                            <Pencil size={12} /> تعديل
                                                        </button>
                                                        <button type="button" onClick={() => setConfirmDelete({ title: 'حذف بند الرسم', message: `هل أنت متأكد من حذف بند الرسم «${ft.name}»؟`, url: route('finance.fee-types.destroy', ft.id) })} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-300 text-xs font-semibold transition-colors">
                                                            <Trash2 size={12} /> حذف
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 3: PRICING MATRIX ==================== */}
                {tab === 'fee_structures' && (
                    <div className="space-y-4">
                        <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                            <div className="flex flex-wrap items-center gap-2.5">
                                <FinanceSelect value={matrixYearId} onChange={(e) => loadMatrixForYear(e.target.value)} className="rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2 text-sm font-bold focus:ring-2 focus:ring-emerald-500/20">
                                    {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                                </FinanceSelect>
                                <div className="inline-flex p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700/60">
                                    <button type="button" onClick={() => setMatrixViewMode('matrix')} className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${matrixViewMode === 'matrix' ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400' : 'text-slate-500'}`}>عرض المصفوفة</button>
                                    <button type="button" onClick={() => setMatrixViewMode('list')} className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${matrixViewMode === 'list' ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400' : 'text-slate-500'}`}>عرض القائمة</button>
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a href={`${route('finance.fee-plans.guide.pdf')}?branch_id=${filters.branch_id}&academic_year_id=${matrixYearId}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 dark:bg-slate-700 hover:opacity-90 text-white text-xs font-bold">
                                    <Printer size={14} /> طباعة دليل الرسوم PDF
                                </a>
                                {matrixViewMode === 'matrix' && (
                                    <button type="button" onClick={handleSaveMatrix} className="inline-flex items-center gap-1.5 px-5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors">
                                        <Save size={14} /> حفظ المصفوفة بالكامل
                                    </button>
                                )}
                            </div>
                        </div>

                        {matrixViewMode === 'matrix' ? (
                            <div className={`${cardCls} overflow-hidden`}>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-xs text-right">
                                        <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800">
                                            <tr>
                                                <th className="px-4 py-3.5 font-extrabold text-slate-700 dark:text-slate-200 sticky right-0 bg-slate-50 dark:bg-slate-800 z-10 min-w-[140px]">الصف الدراسي</th>
                                                {activeFeeTypes.map((ft) => (
                                                    <th key={ft.id} className="px-3 py-3 text-center whitespace-nowrap">
                                                        <div className="font-extrabold text-slate-700 dark:text-slate-200">{ft.name}</div>
                                                        <div className="text-[10px] font-semibold text-slate-400 mt-0.5">{SCOPE_LABELS[ft.student_scope] || ''}</div>
                                                    </th>
                                                ))}
                                                <th className="px-3 py-3 text-center font-extrabold text-emerald-700 dark:text-emerald-400 whitespace-nowrap">الإجمالي</th>
                                                <th className="px-3 py-3 text-center font-extrabold text-slate-600 dark:text-slate-300 whitespace-nowrap">نسخ للمرحلة</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                            {grades.map((g) => {
                                                const rowSum = activeFeeTypes.reduce((sum, ft) => sum + Number(matrixValues[`${g.id}_${ft.id}`] || 0), 0);
                                                return (
                                                    <tr key={g.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                                        <td className="px-4 py-2.5 font-extrabold text-slate-800 dark:text-slate-100 whitespace-nowrap sticky right-0 bg-white dark:bg-slate-900 z-10 border-l border-slate-100 dark:border-slate-800">{g.name}</td>
                                                        {activeFeeTypes.map((ft) => (
                                                            <td key={ft.id} className="px-2 py-2 text-center">
                                                                <input
                                                                    type="number"
                                                                    step="0.01"
                                                                    min="0"
                                                                    placeholder="0"
                                                                    value={matrixValues[`${g.id}_${ft.id}`] ?? ''}
                                                                    onChange={(e) => setMatrixValues({ ...matrixValues, [`${g.id}_${ft.id}`]: e.target.value })}
                                                                    className="w-24 text-center rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 px-2 py-1.5 text-xs tabular-nums transition-all"
                                                                />
                                                            </td>
                                                        ))}
                                                        <td className="px-3 py-2.5 text-center font-extrabold text-emerald-600 dark:text-emerald-400 whitespace-nowrap tabular-nums">
                                                            {rowSum.toLocaleString('en-US')} {symbol}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-center">
                                                            <button type="button" onClick={() => applyRowToSection(g)} className="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold whitespace-nowrap transition-colors">
                                                                تطبيق على المرحلة
                                                            </button>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        ) : (
                            <>
                                <form onSubmit={(e) => { e.preventDefault(); structureForm.post(route('finance.fee-structures.store'), { onSuccess: () => structureForm.reset('amount', 'tax_rate_override') }); }} className={`${cardCls} p-5 grid grid-cols-1 md:grid-cols-6 gap-3 items-end`}>
                                    <div><label className={labelCls}>السنة</label><FinanceSelect value={structureForm.data.academic_year_id} onChange={(e) => structureForm.setData('academic_year_id', e.target.value)} className={inputCls}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect></div>
                                    <div><label className={labelCls}>نوع الرسم</label><FinanceSelect value={structureForm.data.fee_type_id} onChange={(e) => structureForm.setData('fee_type_id', e.target.value)} className={inputCls}>{feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}</FinanceSelect></div>
                                    <div><label className={labelCls}>الصف</label><FinanceSelect value={structureForm.data.grade_id} onChange={(e) => structureForm.setData('grade_id', e.target.value)} className={inputCls}><option value="">كل الصفوف</option>{grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</FinanceSelect></div>
                                    <div><label className={labelCls}>المبلغ</label><input type="number" step="0.01" required placeholder="0.00" value={structureForm.data.amount} onChange={(e) => structureForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                    <label className={`${chipCheckCls} py-2.5 justify-center`}><input type="checkbox" className="rounded" checked={structureForm.data.applies_only_to_transport_subscribers} onChange={(e) => structureForm.setData('applies_only_to_transport_subscribers', e.target.checked)} /> للنقل فقط</label>
                                    <button type="submit" className="px-4 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition-colors">إضافة تسعيرة</button>
                                </form>

                                <div className={`${cardCls} overflow-hidden`}>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm text-right">
                                            <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                                <tr><th className="px-4 py-3.5">السنة</th><th className="px-4 py-3.5">نوع الرسم</th><th className="px-4 py-3.5">الصف</th><th className="px-4 py-3.5">المبلغ</th><th className="px-4 py-3.5 text-center">إجراء</th></tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                                {feeStructures.map((fs) => (
                                                    <tr key={fs.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                                        <td className="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{fs.academic_year?.name}</td>
                                                        <td className="px-4 py-3 font-bold text-slate-900 dark:text-white">{fs.fee_type?.name}</td>
                                                        <td className="px-4 py-3 text-xs">{fs.grade?.name || fs.section?.name || 'جميع الصفوف'}</td>
                                                        <td className="px-4 py-3 font-extrabold text-emerald-600 dark:text-emerald-400 tabular-nums">{Number(fs.amount).toLocaleString('en-US')} {symbol}</td>
                                                        <td className="px-4 py-3">
                                                            <div className="flex items-center justify-center gap-2">
                                                                <button type="button" onClick={() => setEditingStructure({ ...fs })} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 text-xs font-bold"><Pencil size={12} /> تعديل</button>
                                                                <button type="button" onClick={() => setConfirmDelete({ title: 'حذف تسعيرة الرسم', message: `هل أنت متأكد من حذف تسعيرة «${fs.fee_type?.name || ''}» للصف «${fs.grade?.name || fs.section?.name || 'جميع الصفوف'}»؟`, url: route('finance.fee-structures.destroy', fs.id) })} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 text-xs font-semibold"><Trash2 size={12} /> حذف</button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                )}

                {/* ==================== TAB 4: FEE PLANS & SIMULATOR ==================== */}
                {tab === 'fee_plans' && (
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
                        <div className="space-y-4">
                            <form onSubmit={(e) => { e.preventDefault(); feePlanForm.post(route('finance.fee-plans.store'), { onSuccess: () => feePlanForm.reset('name', 'code', 'description') }); }} className={`${cardCls} p-5 space-y-4`}>
                                <SectionHeader icon={Package} tone="emerald" title="إنشاء خطة رسوم مسمّاة" subtitle="تجميع بنود الرسوم في باقة مخصصة لصف أو مسار" />
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div><label className={labelCls}>اسم الخطة</label><input required placeholder="مثال: المسار العام" value={feePlanForm.data.name} onChange={(e) => feePlanForm.setData('name', e.target.value)} className={inputCls} /></div>
                                    <div><label className={labelCls}>السنة الدراسية</label><FinanceSelect value={feePlanForm.data.academic_year_id} onChange={(e) => feePlanForm.setData('academic_year_id', e.target.value)} className={inputCls}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect></div>
                                    <div><label className={labelCls}>الصف المستهدف</label><FinanceSelect value={feePlanForm.data.grade_id} onChange={(e) => feePlanForm.setData('grade_id', e.target.value)} className={inputCls}><option value="">جميع الصفوف</option>{grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</FinanceSelect></div>
                                    <div><label className={labelCls}>خطة التقسيط الافتراضية</label><FinanceSelect value={feePlanForm.data.default_installment_plan_id} onChange={(e) => feePlanForm.setData('default_installment_plan_id', e.target.value)} className={inputCls}><option value="">بدون (دفعة واحدة)</option>{installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</FinanceSelect></div>
                                </div>
                                <div className="space-y-2">
                                    <label className={labelCls}>بنود الخطة ومبالغها</label>
                                    {feePlanForm.data.items.map((item, idx) => (
                                        <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                                            <FinanceSelect value={item.fee_type_id} onChange={(e) => { const items = [...feePlanForm.data.items]; items[idx] = { ...items[idx], fee_type_id: e.target.value }; feePlanForm.setData('items', items); }} className={`${inputCls} col-span-6 text-xs`}>
                                                {feeTypes.map((ft) => <option key={ft.id} value={ft.id}>{ft.name}</option>)}
                                            </FinanceSelect>
                                            <input required type="number" step="0.01" placeholder="المبلغ" value={item.amount} onChange={(e) => { const items = [...feePlanForm.data.items]; items[idx] = { ...items[idx], amount: e.target.value }; feePlanForm.setData('items', items); }} className={`${inputCls} col-span-4 text-xs tabular-nums`} />
                                            <button type="button" onClick={() => feePlanForm.setData('items', feePlanForm.data.items.filter((_, i) => i !== idx))} className="col-span-2 flex justify-center p-2 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/30 rounded-md"><Trash2 size={15} /></button>
                                        </div>
                                    ))}
                                    <button type="button" onClick={() => feePlanForm.setData('items', [...feePlanForm.data.items, { fee_type_id: feeTypes[0]?.id || '', amount: '', is_optional: false }])} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-xs font-bold transition-colors">
                                        <Plus size={13} /> إضافة بند
                                    </button>
                                </div>
                                <button type="submit" disabled={feePlanForm.processing} className="w-full py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition-colors">
                                    حفظ خطة الرسوم
                                </button>
                            </form>

                            <div className="space-y-3">
                                {feePlans.map((fp) => (
                                    <div key={fp.id} className={`${cardCls} p-4 space-y-2.5 hover:border-emerald-200 dark:hover:border-emerald-800/60 transition-colors`}>
                                        <div className="flex justify-between items-start gap-2">
                                            <div>
                                                <p className="font-extrabold text-sm text-slate-900 dark:text-white">{fp.name}</p>
                                                <p className="text-[11px] text-slate-500 mt-0.5">{fp.academic_year?.name} • {fp.grade?.name || 'كل الصفوف'} • {fp.default_installment_plan?.name || 'دفعة واحدة'}</p>
                                            </div>
                                            <button type="button" onClick={() => setConfirmDelete({ title: 'حذف خطة الرسوم', message: `هل أنت متأكد من حذف خطة الرسوم «${fp.name}»؟`, url: route('finance.fee-plans.destroy', fp.id) })} className="p-1.5 rounded-md text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/30"><Trash2 size={14} /></button>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5 text-[11px]">
                                            {(fp.items || []).map((it) => (
                                                <span key={it.id} className="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 font-bold text-slate-700 dark:text-slate-200 tabular-nums">
                                                    {it.fee_type?.name}: {Number(it.amount).toLocaleString('en-US')}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Live Simulator */}
                        <div className={`${cardCls} p-5 space-y-4 lg:sticky lg:top-4`}>
                            <SectionHeader icon={Calculator} tone="indigo" title="حاسبة ومعاينة خطة الرسوم" subtitle="محاكاة فورية للفاتورة وجدول الأقساط قبل الإصدار" />
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div><label className={labelCls}>السنة</label><FinanceSelect value={simParams.academic_year_id} onChange={(e) => setSimParams({ ...simParams, academic_year_id: e.target.value })} className={`${inputCls} text-xs`}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect></div>
                                <div><label className={labelCls}>الصف</label><FinanceSelect value={simParams.grade_id} onChange={(e) => setSimParams({ ...simParams, grade_id: e.target.value })} className={`${inputCls} text-xs`}>{grades.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</FinanceSelect></div>
                                <div><label className={labelCls}>خطة الرسوم</label><FinanceSelect value={simParams.fee_plan_id} onChange={(e) => setSimParams({ ...simParams, fee_plan_id: e.target.value })} className={`${inputCls} text-xs`}><option value="">تسعيرة الصف التلقائية</option>{feePlans.map((fp) => <option key={fp.id} value={fp.id}>{fp.name}</option>)}</FinanceSelect></div>
                                <div><label className={labelCls}>خطة التقسيط</label><FinanceSelect value={simParams.installment_plan_id} onChange={(e) => setSimParams({ ...simParams, installment_plan_id: e.target.value })} className={`${inputCls} text-xs`}><option value="">خطة التقسيط الافتراضية</option>{installmentPlans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</FinanceSelect></div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={simParams.is_new_student} onChange={(e) => setSimParams({ ...simParams, is_new_student: e.target.checked })} /> طالب مستجد</label>
                                <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={simParams.has_transport} onChange={(e) => setSimParams({ ...simParams, has_transport: e.target.checked })} /> مشترك نقل</label>
                                <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={simParams.has_siblings} onChange={(e) => setSimParams({ ...simParams, has_siblings: e.target.checked })} /> لديه إخوة</label>
                                <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={simParams.is_tax_exempt} onChange={(e) => setSimParams({ ...simParams, is_tax_exempt: e.target.checked })} /> معفى من الضريبة</label>
                            </div>
                            <button type="button" onClick={runSimulator} disabled={simLoading} className="w-full inline-flex items-center justify-center gap-2 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm disabled:opacity-60 transition-colors">
                                {simLoading ? <RefreshCw size={15} className="animate-spin" /> : <Calculator size={15} />}
                                {simLoading ? 'جارٍ الحساب...' : 'معاينة الفاتورة والأقساط'}
                            </button>

                            {simError && (
                                <div className="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium flex items-center gap-2">
                                    <AlertCircle size={14} className="shrink-0" />
                                    <span>{simError}</span>
                                </div>
                            )}

                            {simResult && (
                                <div className="border-t border-slate-100 dark:border-slate-800 pt-4 space-y-3 text-xs">
                                    <div className="space-y-1.5">
                                        {simResult.items.map((it, idx) => (
                                            <div key={idx} className="flex justify-between items-center p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/70">
                                                <span className="font-semibold text-slate-700 dark:text-slate-200">{it.name} {!it.is_discountable && <em className="text-[10px] text-slate-400 not-italic">(لا يُخصم)</em>}</span>
                                                <span className="font-extrabold tabular-nums">{Number(it.line_total).toLocaleString('en-US')} {simResult.currency_symbol}</span>
                                            </div>
                                        ))}
                                    </div>
                                    <div className="p-4 rounded-md bg-emerald-50/80 dark:bg-emerald-950/30 border border-emerald-200/70 dark:border-emerald-800/60 space-y-1.5">
                                        <div className="flex justify-between text-slate-600 dark:text-slate-300"><span>المجموع الفرعي:</span><span className="tabular-nums font-bold">{Number(simResult.subtotal).toLocaleString('en-US')}</span></div>
                                        <div className="flex justify-between text-slate-600 dark:text-slate-300"><span>الجزء القابل للخصم:</span><span className="tabular-nums font-bold">{Number(simResult.discountable_subtotal).toLocaleString('en-US')}</span></div>
                                        <div className="flex justify-between text-rose-600 dark:text-rose-400"><span>خصم الإخوة:</span><span className="tabular-nums font-bold">-{Number(simResult.sibling_discount).toLocaleString('en-US')}</span></div>
                                        <div className="flex justify-between font-extrabold text-sm text-emerald-700 dark:text-emerald-300 pt-2 border-t border-emerald-200/80 dark:border-emerald-800"><span>الصافي المستحق:</span><span className="tabular-nums">{Number(simResult.net_total).toLocaleString('en-US')} {simResult.currency_symbol}</span></div>
                                    </div>
                                    <div className="space-y-1">
                                        <p className="font-extrabold text-slate-800 dark:text-slate-100 mb-1.5">جدول الأقساط ({simResult.installment_plan_name}):</p>
                                        {simResult.installments.map((inst) => (
                                            <div key={inst.installment_number} className="flex justify-between p-2 rounded-lg border-b border-slate-100 dark:border-slate-800 last:border-0">
                                                <span className="font-semibold">{inst.installment_number}. {inst.title} <span className="text-slate-400">({inst.percentage}%)</span></span>
                                                <span className="font-extrabold tabular-nums">{Number(inst.amount).toLocaleString('en-US')}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* ==================== TAB 5: INSTALLMENT PLANS ==================== */}
                {tab === 'installment_plans' && (
                    <div className="space-y-4">
                        <form onSubmit={(e) => { e.preventDefault(); planForm.post(route('finance.installment-plans.store')); }} className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader
                                icon={Calendar}
                                tone="amber"
                                title="إنشاء خطة تقسيط جديدة"
                                subtitle="توزيع نسبة السداد بحيث يكون المجموع 100% بالضبط"
                                action={
                                    <div className="flex flex-wrap gap-1.5 items-center">
                                        <span className="text-[11px] font-bold text-slate-400">قوالب جاهزة:</span>
                                        {[['single', 'دفعة واحدة'], ['two', 'فصلان (50%×2)'], ['four', '4 دفعات'], ['ten', '10 أقساط']].map(([k, lbl]) => (
                                            <button key={k} type="button" onClick={() => applyInstallmentPreset(k)} className="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-50 text-slate-600 hover:text-emerald-700 dark:bg-slate-800 dark:text-slate-300 text-[11px] font-bold transition-colors">{lbl}</button>
                                        ))}
                                    </div>
                                }
                            />
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                                <div><label className={labelCls}>السنة الدراسية</label><FinanceSelect value={planForm.data.academic_year_id} onChange={(e) => planForm.setData('academic_year_id', e.target.value)} className={inputCls}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect></div>
                                <div><label className={labelCls}>اسم الخطة</label><input required placeholder="مثال: دفعتان فصليتان" value={planForm.data.name} onChange={(e) => planForm.setData('name', e.target.value)} className={inputCls} /></div>
                                <label className={`${chipCheckCls} py-2.5 justify-center`}><input type="checkbox" className="rounded text-emerald-600" checked={planForm.data.is_default} onChange={(e) => planForm.setData('is_default', e.target.checked)} /> جعلها خطة افتراضية</label>
                            </div>
                            <div className="space-y-2">
                                {planForm.data.items.map((item, idx) => (
                                    <div key={idx} className="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center p-2.5 rounded-md bg-slate-50/70 dark:bg-slate-800/40 border border-slate-200/60 dark:border-slate-700/60">
                                        <span className="hidden md:flex col-span-1 justify-center items-center w-6 h-6 rounded bg-white dark:bg-slate-800 text-[11px] font-extrabold text-slate-500 border border-slate-200 dark:border-slate-700">{idx + 1}</span>
                                        <input required placeholder="اسم القسط" value={item.title} onChange={(e) => updatePlanItem(idx, 'title', e.target.value)} className={`${inputCls} md:col-span-5`} />
                                        <input required type="number" step="0.01" placeholder="النسبة %" value={item.percentage} onChange={(e) => updatePlanItem(idx, 'percentage', e.target.value)} className={`${inputCls} md:col-span-2 tabular-nums`} />
                                        <FinanceDateInput type="date" value={item.due_date || ''} onChange={(e) => updatePlanItem(idx, 'due_date', e.target.value)} className={`${inputCls} md:col-span-3`} />
                                        <div className="md:col-span-1 flex justify-end">
                                            <button type="button" onClick={() => planForm.setData('items', planForm.data.items.filter((_, i) => i !== idx))} className="p-2 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/30 rounded-md"><Trash2 size={15} /></button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                <div className="flex flex-wrap items-center gap-3">
                                    <button type="button" onClick={addPlanItem} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-xs font-bold transition-colors"><Plus size={13} /> إضافة قسط</button>
                                    <div className="flex items-center gap-2">
                                        <div className="w-28 h-2 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                            <div className={`h-full transition-all ${planPctValid ? 'bg-emerald-500' : 'bg-rose-500'}`} style={{ width: `${Math.min(100, Math.max(0, planPctTotal))}%` }} />
                                        </div>
                                        <span className={`text-xs font-extrabold tabular-nums ${planPctValid ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}`}>
                                            {planPctTotal.toFixed(2)}%
                                        </span>
                                    </div>
                                </div>
                                <button type="submit" disabled={planForm.processing} className="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition-colors">
                                    <Save size={15} /> حفظ خطة التقسيط
                                </button>
                            </div>
                        </form>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            {installmentPlans.map((plan) => (
                                <div key={plan.id} className={`${cardCls} p-5 space-y-3`}>
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <p className="font-extrabold text-slate-900 dark:text-white">{plan.name}</p>
                                                {plan.is_default && <span className="text-[10px] bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 px-2 py-0.5 rounded font-bold">افتراضية</span>}
                                            </div>
                                            <p className="text-xs text-slate-500 mt-0.5">{plan.academic_year?.name}</p>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <button type="button" onClick={() => setEditingPlan({ ...plan, items: (plan.items || []).map((i) => ({ title: i.title, percentage: i.percentage, due_date: i.due_date ? String(i.due_date).slice(0, 10) : '' })) })} className="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 text-xs font-bold">تعديل</button>
                                            <button type="button" onClick={() => setConfirmDelete({ title: 'حذف خطة التقسيط', message: `هل أنت متأكد من حذف خطة التقسيط «${plan.name}»؟`, url: route('finance.installment-plans.destroy', plan.id) })} className="px-2.5 py-1 rounded-md bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 text-xs font-semibold">حذف</button>
                                        </div>
                                    </div>
                                    <div className="space-y-1.5 text-xs">
                                        {(plan.items || []).map((i) => (
                                            <div key={i.id} className="flex items-center justify-between p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60">
                                                <span className="font-bold text-slate-700 dark:text-slate-200">{i.installment_number}. {i.title}</span>
                                                <div className="flex items-center gap-2">
                                                    <span className="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 font-extrabold tabular-nums">{i.percentage}%</span>
                                                    <span className="text-slate-400 font-mono text-[11px]">{i.due_date ? String(i.due_date).slice(0, 10) : 'حسب الإصدار'}</span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {/* ==================== TAB 6: DISCOUNT RULES & PLANS ==================== */}
                {tab === 'discount_rules' && (
                    <div className="space-y-6">
                        {/* Section A: Discount Rules */}
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-base font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                    <span className="inline-flex items-center justify-center w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 text-xs font-extrabold">1</span>
                                    بنود التخفيضات والمنح
                                </h2>
                                <a
                                    href={route('finance.discount-plans.policy.pdf', { branch_id: filters.branch_id, academic_year_id: activeYearId })}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 dark:bg-slate-700 text-white text-xs font-bold hover:opacity-90"
                                >
                                    <Printer size={14} /> طباعة لائحة التخفيضات PDF
                                </a>
                            </div>

                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    discountForm.post(route('finance.discount-rules.store'), {
                                        onSuccess: () => discountForm.reset('name', 'code', 'max_amount', 'valid_from', 'valid_until', 'applicable_fee_type_ids', 'sibling_tiers'),
                                    });
                                }}
                                className={`${cardCls} p-5 space-y-4`}
                            >
                                <div className="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
                                    <div><label className={labelCls}>اسم البند</label><input required placeholder="خصم الإخوة" value={discountForm.data.name} onChange={(e) => discountForm.setData('name', e.target.value)} className={inputCls} /></div>
                                    <div>
                                        <label className={labelCls}>الفئة</label>
                                        <FinanceSelect value={discountForm.data.rule_kind} onChange={(e) => {
                                            const kind = e.target.value;
                                            discountForm.setData({
                                                ...discountForm.data,
                                                rule_kind: kind,
                                                sibling_tiers: kind === 'sibling' && discountForm.data.sibling_tiers.length === 0
                                                    ? [{ rank: 2, value: 5 }, { rank: 3, value: 10 }, { rank: 4, value: 15 }]
                                                    : discountForm.data.sibling_tiers,
                                            });
                                        }} className={inputCls}>
                                            <option value="manual">يدوي</option><option value="sibling">إخوة (شرائح)</option><option value="staff_child">أبناء الموظفين</option><option value="merit">تفوق دراسي</option><option value="early_payment">سداد مبكر</option>
                                        </FinanceSelect>
                                    </div>
                                    <div><label className={labelCls}>النوع</label><FinanceSelect value={discountForm.data.type} onChange={(e) => discountForm.setData('type', e.target.value)} className={inputCls}><option value="percentage">نسبة %</option><option value="fixed">مبلغ ثابت</option></FinanceSelect></div>
                                    <div><label className={labelCls}>القيمة</label><input required type="number" step="0.01" value={discountForm.data.value} onChange={(e) => discountForm.setData('value', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                    <div><label className={labelCls}>الحد الأقصى</label><input type="number" step="0.01" placeholder="اختياري" value={discountForm.data.max_amount} onChange={(e) => discountForm.setData('max_amount', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                    <div><label className={labelCls}>الأولوية</label><input type="number" min={1} max={999} value={discountForm.data.priority} onChange={(e) => discountForm.setData('priority', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                                    <div><label className={labelCls}>صالح من</label><FinanceDateInput type="date" value={discountForm.data.valid_from} onChange={(e) => discountForm.setData('valid_from', e.target.value)} className={inputCls} /></div>
                                    <div><label className={labelCls}>صالح إلى</label><FinanceDateInput type="date" value={discountForm.data.valid_until} onChange={(e) => discountForm.setData('valid_until', e.target.value)} className={inputCls} /></div>
                                    <div className="flex flex-wrap gap-2">
                                        <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={discountForm.data.requires_approval} onChange={(e) => discountForm.setData('requires_approval', e.target.checked)} /> يتطلب اعتماداً</label>
                                        <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={discountForm.data.is_stackable} onChange={(e) => discountForm.setData('is_stackable', e.target.checked)} /> تراكمي</label>
                                        <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={discountForm.data.auto_apply} onChange={(e) => discountForm.setData('auto_apply', e.target.checked)} /> تلقائي</label>
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <div className={labelCls}>بنود الرسوم المستهدفة (اتركها فارغة لتشمل كل البنود القابلة للخصم):</div>
                                    <div className="flex flex-wrap gap-2">
                                        {activeFeeTypes.map((ft) => (
                                            <label key={ft.id} className={chipCheckCls}>
                                                <input
                                                    type="checkbox"
                                                    className="rounded text-emerald-600"
                                                    checked={(discountForm.data.applicable_fee_type_ids || []).includes(Number(ft.id))}
                                                    onChange={() => discountForm.setData('applicable_fee_type_ids', toggleRuleFeeType(discountForm.data.applicable_fee_type_ids, ft.id))}
                                                />
                                                {ft.name}
                                            </label>
                                        ))}
                                    </div>
                                </div>

                                {discountForm.data.rule_kind === 'sibling' && (
                                    <div className="p-4 rounded-md bg-indigo-50/70 dark:bg-indigo-900/20 border border-indigo-200/70 dark:border-indigo-800/60 space-y-2.5">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-extrabold text-indigo-700 dark:text-indigo-300">شرائح خصم الإخوة التصاعدية</span>
                                            <button type="button" onClick={() => discountForm.setData('sibling_tiers', [...discountForm.data.sibling_tiers, { rank: (discountForm.data.sibling_tiers.length + 2), value: 10 }])} className="text-xs font-bold text-indigo-600 hover:underline">+ إضافة شريحة</button>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {discountForm.data.sibling_tiers.map((tier, idx) => (
                                                <div key={idx} className="inline-flex items-center gap-1.5 bg-white dark:bg-slate-800 px-3 py-1.5 rounded-md border border-indigo-200/60 dark:border-slate-700 text-xs">
                                                    <span className="font-semibold">الأخ رقم</span>
                                                    <input type="number" min={2} max={10} value={tier.rank} onChange={(e) => { const next = [...discountForm.data.sibling_tiers]; next[idx] = { ...next[idx], rank: Number(e.target.value) }; discountForm.setData('sibling_tiers', next); }} className="w-12 rounded-lg border border-slate-200 dark:border-slate-600 px-1 py-0.5 text-center tabular-nums" />
                                                    <span className="font-semibold">القيمة:</span>
                                                    <input type="number" step="0.01" min={0} value={tier.value} onChange={(e) => { const next = [...discountForm.data.sibling_tiers]; next[idx] = { ...next[idx], value: Number(e.target.value) }; discountForm.setData('sibling_tiers', next); }} className="w-16 rounded-lg border border-slate-200 dark:border-slate-600 px-1 py-0.5 text-center tabular-nums" />
                                                    <button type="button" onClick={() => discountForm.setData('sibling_tiers', discountForm.data.sibling_tiers.filter((_, i) => i !== idx))} className="text-rose-500"><X size={13} /></button>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                <div className="flex justify-end">
                                    <button type="submit" className="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition-colors">
                                        <Plus size={15} /> إضافة بند التخفيض
                                    </button>
                                </div>
                            </form>

                            <div className={`${cardCls} overflow-hidden`}>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm text-right">
                                        <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                            <tr>
                                                <th className="px-4 py-3.5">البند</th>
                                                <th className="px-4 py-3.5">الفئة</th>
                                                <th className="px-4 py-3.5">القيمة / الشرائح</th>
                                                <th className="px-4 py-3.5">الصلاحية</th>
                                                <th className="px-4 py-3.5">الخصائص</th>
                                                <th className="px-4 py-3.5 text-center">إجراء</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                            {discountRules.map((dr) => (
                                                <tr key={dr.id} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3.5 font-bold text-slate-900 dark:text-white">{dr.name}</td>
                                                    <td className="px-4 py-3.5 text-xs font-semibold text-slate-600 dark:text-slate-300">{RULE_KIND_LABELS[dr.rule_kind] || dr.rule_kind}</td>
                                                    <td className="px-4 py-3.5 font-extrabold text-emerald-600 dark:text-emerald-400 text-xs tabular-nums">
                                                        {Array.isArray(dr.sibling_tiers) && dr.sibling_tiers.length > 0
                                                            ? dr.sibling_tiers.map((t) => `أخ${t.rank}: ${t.value}%`).join(' | ')
                                                            : `${dr.value} ${dr.type === 'percentage' ? '%' : symbol}`}
                                                    </td>
                                                    <td className="px-4 py-3.5 text-xs text-slate-500 font-mono">
                                                        {dr.valid_from || dr.valid_until ? `${String(dr.valid_from || '…').slice(0, 10)} → ${String(dr.valid_until || '…').slice(0, 10)}` : 'طوال العام'}
                                                    </td>
                                                    <td className="px-4 py-3.5 text-[10px]">
                                                        <div className="flex flex-wrap gap-1 font-bold">
                                                            <span className={`px-2 py-0.5 rounded ${dr.auto_apply ? 'bg-sky-100 text-sky-700 dark:bg-sky-900/35 dark:text-sky-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'}`}>{dr.auto_apply ? 'تلقائي' : 'يدوي'}</span>
                                                            <span className={`px-2 py-0.5 rounded ${dr.is_stackable ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/35 dark:text-indigo-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'}`}>{dr.is_stackable ? 'تراكمي' : 'منفرد'}</span>
                                                            <span className={`px-2 py-0.5 rounded ${dr.requires_approval ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/35 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/35 dark:text-emerald-300'}`}>{dr.requires_approval ? 'باعتماد' : 'مباشر'}</span>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3.5">
                                                        <div className="flex items-center justify-center gap-2">
                                                            <button type="button" onClick={() => setEditingDiscount({ ...dr, valid_from: dr.valid_from ? String(dr.valid_from).slice(0, 10) : '', valid_until: dr.valid_until ? String(dr.valid_until).slice(0, 10) : '', applicable_fee_type_ids: dr.applicable_fee_type_ids || [], sibling_tiers: dr.sibling_tiers || [] })} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 text-xs font-bold"><Pencil size={12} /> تعديل</button>
                                                            <button type="button" onClick={() => setConfirmDelete({ title: 'حذف بند التخفيض', message: `هل أنت متأكد من حذف بند التخفيض «${dr.name}»؟`, url: route('finance.discount-rules.destroy', dr.id) })} className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 text-xs font-semibold"><Trash2 size={12} /> حذف</button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        {/* Section B: Annual Discount Plans */}
                        <div className="space-y-4 pt-3 border-t border-slate-200/80 dark:border-slate-800">
                            <h2 className="text-base font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                <span className="inline-flex items-center justify-center w-6 h-6 rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 text-xs font-extrabold">2</span>
                                خطط وسياسات التخفيضات السنوية
                            </h2>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    discountPlanForm.post(route('finance.discount-plans.store'), {
                                        onSuccess: () => discountPlanForm.reset('name', 'code', 'max_total_discount_percent', 'max_total_discount_amount', 'budget_cap', 'rules'),
                                    });
                                }}
                                className={`${cardCls} p-5 space-y-4`}
                            >
                                <div className="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
                                    <div><label className={labelCls}>السنة</label><FinanceSelect required value={discountPlanForm.data.academic_year_id} onChange={(e) => discountPlanForm.setData('academic_year_id', e.target.value)} className={inputCls}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect></div>
                                    <div><label className={labelCls}>اسم الخطة</label><input required placeholder="سياسة 2026" value={discountPlanForm.data.name} onChange={(e) => discountPlanForm.setData('name', e.target.value)} className={inputCls} /></div>
                                    <div><label className={labelCls}>سياسة التراكم</label><FinanceSelect value={discountPlanForm.data.stacking_policy} onChange={(e) => discountPlanForm.setData('stacking_policy', e.target.value)} className={inputCls}><option value="highest_only">الأعلى فقط</option><option value="additive">تراكمي جمعي</option><option value="compounded">تراكمي متتابع</option></FinanceSelect></div>
                                    <div><label className={labelCls}>سقف الطالب %</label><input type="number" step="0.01" min={0} max={100} placeholder="%" value={discountPlanForm.data.max_total_discount_percent} onChange={(e) => discountPlanForm.setData('max_total_discount_percent', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                    <div><label className={labelCls}>سقف الطالب (مبلغ)</label><input type="number" step="0.01" min={0} placeholder="مبلغ" value={discountPlanForm.data.max_total_discount_amount} onChange={(e) => discountPlanForm.setData('max_total_discount_amount', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                    <div><label className={labelCls}>ميزانية الخطة</label><input type="number" step="0.01" min={0} placeholder="الميزانية" value={discountPlanForm.data.budget_cap} onChange={(e) => discountPlanForm.setData('budget_cap', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                                </div>

                                <div className="space-y-2">
                                    <div className={labelCls}>البنود المشمولة في الخطة (مع إمكانية تجاوز القيمة اختيارياً):</div>
                                    <div className="flex flex-wrap gap-2">
                                        {discountRules.filter((dr) => dr.is_active).map((dr) => {
                                            const attached = (discountPlanForm.data.rules || []).find((r) => Number(r.discount_rule_id) === Number(dr.id));
                                            return (
                                                <div key={dr.id} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/50 text-xs">
                                                    <input type="checkbox" className="rounded text-indigo-600" checked={Boolean(attached)} onChange={() => togglePlanRule(discountPlanForm.data, (next) => discountPlanForm.setData(next), dr.id)} />
                                                    <span className="font-semibold">{dr.name}</span>
                                                    {attached && (
                                                        <input type="number" step="0.01" placeholder="تجاوز" value={attached.override_value ?? ''} onChange={(e) => { const rules = discountPlanForm.data.rules.map((r) => Number(r.discount_rule_id) === Number(dr.id) ? { ...r, override_value: e.target.value } : r); discountPlanForm.setData('rules', rules); }} className="w-16 rounded-lg border border-slate-300 dark:border-slate-600 px-1.5 py-0.5 text-center tabular-nums" />
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={discountPlanForm.data.is_default} onChange={(e) => discountPlanForm.setData('is_default', e.target.checked)} /> جعلها الخطة الافتراضية للسنة</label>
                                    <button type="submit" className="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm transition-colors">
                                        <Plus size={15} /> إنشاء خطة التخفيضات
                                    </button>
                                </div>
                            </form>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {discountPlans.map((dp) => {
                                    const usage = dp.budget_usage || {};
                                    const stackLabel = STACK_LABELS[dp.stacking_policy] || dp.stacking_policy;
                                    return (
                                        <div key={dp.id} className={`${cardCls} p-5 space-y-3`}>
                                            <div className="flex justify-between items-start gap-2">
                                                <div>
                                                    <div className="flex items-center gap-2">
                                                        <p className="font-extrabold text-slate-900 dark:text-white">{dp.name}</p>
                                                        {dp.is_default && <span className="text-[10px] bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 px-2 py-0.5 rounded font-bold">افتراضية</span>}
                                                    </div>
                                                    <p className="text-xs text-slate-500 mt-0.5">{dp.academic_year?.name} • {stackLabel}</p>
                                                </div>
                                                <div className="flex gap-1.5 text-xs font-bold">
                                                    <button type="button" onClick={() => setEditingDiscountPlan({ ...dp, rules: (dp.plan_rules || []).map((pr) => ({ discount_rule_id: pr.discount_rule_id, override_value: pr.override_value ?? '', sort_order: pr.sort_order ?? 0 })) })} className="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">تعديل</button>
                                                    <button type="button" onClick={() => setConfirmDelete({ title: 'حذف خطة التخفيضات', message: `هل أنت متأكد من حذف خطة التخفيضات «${dp.name}»؟`, url: route('finance.discount-plans.destroy', dp.id) })} className="px-2.5 py-1 rounded-md bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300">حذف</button>
                                                </div>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5 text-[11px]">
                                                {dp.max_total_discount_percent && <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-bold tabular-nums">سقف: {dp.max_total_discount_percent}%</span>}
                                                {dp.max_total_discount_amount && <span className="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-bold tabular-nums">سقف: {Number(dp.max_total_discount_amount).toLocaleString()} {symbol}</span>}
                                                {(dp.plan_rules || []).map((pr) => (
                                                    <span key={pr.id} className="px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-semibold">{pr.discount_rule?.name}</span>
                                                ))}
                                            </div>
                                            {usage.budget_cap !== null && usage.budget_cap !== undefined && (
                                                <div className="space-y-1.5 pt-1">
                                                    <div className="flex justify-between text-[11px] font-bold">
                                                        <span className="tabular-nums">استهلاك الميزانية: {Number(usage.approved_used || 0).toLocaleString()} / {Number(usage.budget_cap).toLocaleString()} {symbol}</span>
                                                        <span className={usage.is_exceeded ? 'text-rose-600' : 'text-emerald-600'}>{usage.usage_percent}%</span>
                                                    </div>
                                                    <div className="h-2 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                        <div className={`h-full rounded ${usage.is_exceeded ? 'bg-rose-500' : 'bg-emerald-500'}`} style={{ width: `${Math.min(100, usage.usage_percent || 0)}%` }} />
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Section C: Discount Policy Simulator */}
                        <div className={`${cardCls} p-5 space-y-4`}>
                            <SectionHeader icon={Calculator} tone="indigo" title="3. حاسبة سياسة التخفيضات (محاكاة فورية)" subtitle="اختبر تأثير قواعد التراكم والسقوف وشرائح الإخوة على مبلغ معيّن" />
                            <div className="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                                <div><label className={labelCls}>الخطة</label><FinanceSelect value={discSimParams.discount_plan_id} onChange={(e) => setDiscSimParams({ ...discSimParams, discount_plan_id: e.target.value })} className={inputCls}><option value="">السياسة الافتراضية</option>{discountPlans.map((dp) => <option key={dp.id} value={dp.id}>{dp.name}</option>)}</FinanceSelect></div>
                                <div><label className={labelCls}>مبلغ الرسوم</label><input type="number" min={0} value={discSimParams.tuition_amount} onChange={(e) => setDiscSimParams({ ...discSimParams, tuition_amount: e.target.value })} className={`${inputCls} tabular-nums`} /></div>
                                <div><label className={labelCls}>ترتيب الأخ</label><FinanceSelect value={discSimParams.sibling_rank} onChange={(e) => setDiscSimParams({ ...discSimParams, sibling_rank: e.target.value })} className={inputCls}>{[1, 2, 3, 4, 5].map((r) => <option key={r} value={r}>ترتيب الأخ: {r}</option>)}</FinanceSelect></div>
                                <div><label className={labelCls}>تاريخ الحساب</label><FinanceDateInput type="date" value={discSimParams.as_of_date} onChange={(e) => setDiscSimParams({ ...discSimParams, as_of_date: e.target.value })} className={inputCls} /></div>
                                <button type="button" onClick={runDiscountSimulator} disabled={discSimLoading} className="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 dark:bg-slate-700 hover:bg-slate-800 text-white font-semibold text-sm disabled:opacity-60">
                                    {discSimLoading ? <RefreshCw size={15} className="animate-spin" /> : <Calculator size={15} />}
                                    احسب التخفيض
                                </button>
                            </div>
                            {discSimError && (
                                <div className="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium flex items-center gap-2">
                                    <AlertCircle size={14} className="shrink-0" />
                                    <span>{discSimError}</span>
                                </div>
                            )}
                            <div className="flex flex-wrap gap-2 items-center">
                                <span className="text-[11px] font-bold text-slate-500">إضافة بنود أخرى للاختبار:</span>
                                {discountRules.filter((dr) => dr.is_active).map((dr) => (
                                    <label key={dr.id} className={chipCheckCls}>
                                        <input
                                            type="checkbox"
                                            className="rounded text-indigo-600"
                                            checked={discSimParams.selected_rule_ids.includes(dr.id)}
                                            onChange={() => setDiscSimParams({
                                                ...discSimParams,
                                                selected_rule_ids: discSimParams.selected_rule_ids.includes(dr.id)
                                                    ? discSimParams.selected_rule_ids.filter((id) => id !== dr.id)
                                                    : [...discSimParams.selected_rule_ids, dr.id],
                                            })}
                                        />
                                        {dr.name}
                                    </label>
                                ))}
                            </div>
                            {discSimResult && (
                                <div className="p-4 rounded-lg bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200/80 dark:border-emerald-800/60 grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
                                    <div><div className="text-[11px] font-bold text-slate-500">الإجمالي قبل الخصم</div><div className="font-extrabold text-slate-900 dark:text-white mt-0.5 tabular-nums">{Number(discSimResult.gross_total).toLocaleString()} {symbol}</div></div>
                                    <div><div className="text-[11px] font-bold text-slate-500">إجمالي الخصم ({STACK_LABELS[discSimResult.stacking_policy] || discSimResult.stacking_policy})</div><div className="font-extrabold text-sky-700 dark:text-sky-400 mt-0.5 tabular-nums">{Number(discSimResult.total_discount).toLocaleString()} {symbol} {discSimResult.cap_applied && <span className="text-[10px] text-amber-600">(مقصوص عند السقف)</span>}</div></div>
                                    <div><div className="text-[11px] font-bold text-slate-500">الصافي بعد الخصم</div><div className="font-extrabold text-emerald-700 dark:text-emerald-400 text-base mt-0.5 tabular-nums">{Number(discSimResult.net_total).toLocaleString()} {symbol}</div></div>
                                    <div className="text-xs">
                                        <div className="font-extrabold text-slate-700 dark:text-slate-200 mb-1">البنود المطبّقة:</div>
                                        {(discSimResult.applied || []).length === 0 ? <span className="text-slate-400">لا يوجد</span> : discSimResult.applied.map((a, i) => <div key={i} className="tabular-nums">• {a.title}: <strong>{Number(a.calculated_amount).toLocaleString()}</strong></div>)}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* ==================== MODALS ==================== */}
            {showCloneModal && (
                <ModalShell title="نسخ الرسوم والخطط من سنة سابقة" subtitle="استيراد هياكل الرسوم مع إمكانية تعديل الأسعار بنسبة مئوية" tone="indigo" onClose={() => setShowCloneModal(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); cloneForm.post(route('finance.settings.clone-year'), { onSuccess: () => setShowCloneModal(false) }); }} className="space-y-4">
                        <div>
                            <label className={labelCls}>من سنة (المصدر)</label>
                            <FinanceSelect value={cloneForm.data.source_year_id} onChange={(e) => cloneForm.setData('source_year_id', e.target.value)} className={inputCls}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>إلى سنة (الهدف)</label>
                            <FinanceSelect value={cloneForm.data.target_year_id} onChange={(e) => cloneForm.setData('target_year_id', e.target.value)} className={inputCls}>{academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</FinanceSelect>
                        </div>
                        <div>
                            <label className={labelCls}>نسبة تعديل الأسعار % (0 للنسخ المطابق، أو 10 لزيادة 10%)</label>
                            <input type="number" step="0.01" value={cloneForm.data.percent_adjustment} onChange={(e) => cloneForm.setData('percent_adjustment', e.target.value)} className={`${inputCls} tabular-nums`} />
                        </div>
                        <button type="submit" disabled={cloneForm.processing} className="w-full py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm transition-colors">تنفيذ النسخ الآن</button>
                    </form>
                </ModalShell>
            )}

            {editingFeeType && (
                <ModalShell title="تعديل بند الرسم" subtitle={editingFeeType.code} onClose={() => !editSubmitting && setEditingFeeType(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); setEditSubmitting(true); router.put(route('finance.fee-types.update', editingFeeType.id), editingFeeType, { preserveScroll: true, onFinish: () => setEditSubmitting(false), onSuccess: () => setEditingFeeType(null) }); }} className="space-y-3.5">
                        {Object.keys(errors || {}).length > 0 && (
                            <div className="p-2.5 rounded-md bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium space-y-0.5">
                                {Object.values(errors).map((err, i) => <p key={i}>• {err}</p>)}
                            </div>
                        )}
                        <div><label className={labelCls}>اسم البند</label><input required value={editingFeeType.name} onChange={(e) => setEditingFeeType({ ...editingFeeType, name: e.target.value })} className={inputCls} /></div>
                        <div><label className={labelCls}>الكود</label><input required value={editingFeeType.code} onChange={(e) => setEditingFeeType({ ...editingFeeType, code: e.target.value })} className={`${inputCls} font-mono`} /></div>
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>الدورية</label><FinanceSelect value={editingFeeType.billing_frequency || 'annual'} onChange={(e) => setEditingFeeType({ ...editingFeeType, billing_frequency: e.target.value })} className={inputCls}><option value="annual">سنوي</option><option value="semester">فصلي</option><option value="monthly">شهري</option><option value="one_time">مرة واحدة</option></FinanceSelect></div>
                            <div><label className={labelCls}>نطاق الشمول</label><FinanceSelect value={editingFeeType.student_scope || 'all'} onChange={(e) => setEditingFeeType({ ...editingFeeType, student_scope: e.target.value })} className={inputCls}><option value="all">جميع الطلاب</option><option value="new_only">المستجدون فقط</option><option value="returning_only">المستمرون فقط</option><option value="transport_only">مشتركو النقل</option></FinanceSelect></div>
                        </div>
                        <div className="flex flex-wrap gap-2 pt-1">
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingFeeType.is_mandatory)} onChange={(e) => setEditingFeeType({ ...editingFeeType, is_mandatory: e.target.checked })} /> إلزامي</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingFeeType.is_discountable)} onChange={(e) => setEditingFeeType({ ...editingFeeType, is_discountable: e.target.checked })} /> قابل للخصم</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingFeeType.is_refundable)} onChange={(e) => setEditingFeeType({ ...editingFeeType, is_refundable: e.target.checked })} /> مسترد</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingFeeType.is_taxable)} onChange={(e) => setEditingFeeType({ ...editingFeeType, is_taxable: e.target.checked })} /> ضريبي</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingFeeType.is_active)} onChange={(e) => setEditingFeeType({ ...editingFeeType, is_active: e.target.checked })} /> نشط</label>
                        </div>
                        <button type="submit" disabled={editSubmitting} className="w-full py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm disabled:opacity-50 transition-colors">{editSubmitting ? 'جارٍ الحفظ...' : 'حفظ التعديلات'}</button>
                    </form>
                </ModalShell>
            )}

            {editingStructure && (
                <ModalShell title="تعديل تسعيرة الرسم" onClose={() => !editSubmitting && setEditingStructure(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); setEditSubmitting(true); router.put(route('finance.fee-structures.update', editingStructure.id), editingStructure, { preserveScroll: true, onFinish: () => setEditSubmitting(false), onSuccess: () => setEditingStructure(null) }); }} className="space-y-3.5">
                        {Object.keys(errors || {}).length > 0 && (
                            <div className="p-2.5 rounded-md bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium space-y-0.5">
                                {Object.values(errors).map((err, i) => <p key={i}>• {err}</p>)}
                            </div>
                        )}
                        <div><label className={labelCls}>المبلغ</label><input required type="number" step="0.01" value={editingStructure.amount} onChange={(e) => setEditingStructure({ ...editingStructure, amount: e.target.value })} className={`${inputCls} tabular-nums`} /></div>
                        <div><label className={labelCls}>نسبة ضريبة خاصة (اختياري)</label><input type="number" step="0.01" placeholder="%" value={editingStructure.tax_rate_override ?? ''} onChange={(e) => setEditingStructure({ ...editingStructure, tax_rate_override: e.target.value || null })} className={`${inputCls} tabular-nums`} /></div>
                        <div className="flex flex-wrap gap-2">
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingStructure.applies_only_to_transport_subscribers)} onChange={(e) => setEditingStructure({ ...editingStructure, applies_only_to_transport_subscribers: e.target.checked })} /> لمشتركي النقل فقط</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingStructure.is_active)} onChange={(e) => setEditingStructure({ ...editingStructure, is_active: e.target.checked })} /> نشطة</label>
                        </div>
                        <button type="submit" disabled={editSubmitting} className="w-full py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm disabled:opacity-50 transition-colors">{editSubmitting ? 'جارٍ الحفظ...' : 'حفظ التعديلات'}</button>
                    </form>
                </ModalShell>
            )}

            {editingPlan && (
                <ModalShell title="تعديل خطة التقسيط" maxWidth="max-w-lg" onClose={() => !editSubmitting && setEditingPlan(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); setEditSubmitting(true); router.put(route('finance.installment-plans.update', editingPlan.id), editingPlan, { preserveScroll: true, onFinish: () => setEditSubmitting(false), onSuccess: () => setEditingPlan(null) }); }} className="space-y-3.5">
                        {Object.keys(errors || {}).length > 0 && (
                            <div className="p-2.5 rounded-md bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium space-y-0.5">
                                {Object.values(errors).map((err, i) => <p key={i}>• {err}</p>)}
                            </div>
                        )}
                        <div><label className={labelCls}>اسم الخطة</label><input required value={editingPlan.name} onChange={(e) => setEditingPlan({ ...editingPlan, name: e.target.value })} className={inputCls} /></div>
                        <label className={chipCheckCls}><input type="checkbox" className="rounded text-emerald-600" checked={Boolean(editingPlan.is_default)} onChange={(e) => setEditingPlan({ ...editingPlan, is_default: e.target.checked })} /> خطة افتراضية</label>
                        <div className="space-y-2">
                            {(editingPlan.items || []).map((item, idx) => (
                                <div key={idx} className="grid grid-cols-3 gap-2">
                                    <input required value={item.title} onChange={(e) => { const items = [...editingPlan.items]; items[idx] = { ...items[idx], title: e.target.value }; setEditingPlan({ ...editingPlan, items }); }} className={`${inputCls} text-xs`} />
                                    <input required type="number" step="0.01" value={item.percentage} onChange={(e) => { const items = [...editingPlan.items]; items[idx] = { ...items[idx], percentage: e.target.value }; setEditingPlan({ ...editingPlan, items }); }} className={`${inputCls} text-xs tabular-nums`} />
                                    <FinanceDateInput type="date" value={item.due_date || ''} onChange={(e) => { const items = [...editingPlan.items]; items[idx] = { ...items[idx], due_date: e.target.value }; setEditingPlan({ ...editingPlan, items }); }} className={`${inputCls} text-xs`} />
                                </div>
                            ))}
                        </div>
                        <button type="submit" disabled={editSubmitting} className="w-full py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm disabled:opacity-50 transition-colors">{editSubmitting ? 'جارٍ الحفظ...' : 'حفظ تعديلات الخطة'}</button>
                    </form>
                </ModalShell>
            )}

            {editingDiscount && (
                <ModalShell title="تعديل بند التخفيض" maxWidth="max-w-lg" onClose={() => !editSubmitting && setEditingDiscount(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); setEditSubmitting(true); router.put(route('finance.discount-rules.update', editingDiscount.id), editingDiscount, { preserveScroll: true, onFinish: () => setEditSubmitting(false), onSuccess: () => setEditingDiscount(null) }); }} className="space-y-3.5">
                        {Object.keys(errors || {}).length > 0 && (
                            <div className="p-2.5 rounded-md bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium space-y-0.5">
                                {Object.values(errors).map((err, i) => <p key={i}>• {err}</p>)}
                            </div>
                        )}
                        <div><label className={labelCls}>اسم البند</label><input required value={editingDiscount.name} onChange={(e) => setEditingDiscount({ ...editingDiscount, name: e.target.value })} className={inputCls} /></div>
                        <div className="grid grid-cols-3 gap-2.5">
                            <div><label className={labelCls}>النوع</label><FinanceSelect value={editingDiscount.type} onChange={(e) => setEditingDiscount({ ...editingDiscount, type: e.target.value })} className={inputCls}><option value="percentage">نسبة %</option><option value="fixed">مبلغ ثابت</option></FinanceSelect></div>
                            <div><label className={labelCls}>القيمة</label><input required type="number" step="0.01" max={editingDiscount.type === 'percentage' ? 100 : undefined} value={editingDiscount.value} onChange={(e) => setEditingDiscount({ ...editingDiscount, value: e.target.value })} className={`${inputCls} tabular-nums`} /></div>
                            <div><label className={labelCls}>الأولوية</label><input type="number" min={1} max={999} value={editingDiscount.priority ?? 10} onChange={(e) => setEditingDiscount({ ...editingDiscount, priority: e.target.value })} className={`${inputCls} tabular-nums`} /></div>
                        </div>
                        <div className="grid grid-cols-2 gap-2.5">
                            <div><label className={labelCls}>صالح من</label><FinanceDateInput type="date" value={editingDiscount.valid_from || ''} onChange={(e) => setEditingDiscount({ ...editingDiscount, valid_from: e.target.value })} className={inputCls} /></div>
                            <div><label className={labelCls}>صالح إلى</label><FinanceDateInput type="date" value={editingDiscount.valid_until || ''} onChange={(e) => setEditingDiscount({ ...editingDiscount, valid_until: e.target.value })} className={inputCls} /></div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingDiscount.requires_approval)} onChange={(e) => setEditingDiscount({ ...editingDiscount, requires_approval: e.target.checked })} /> يتطلب اعتماداً</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingDiscount.is_stackable)} onChange={(e) => setEditingDiscount({ ...editingDiscount, is_stackable: e.target.checked })} /> قابل للتراكم</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingDiscount.auto_apply)} onChange={(e) => setEditingDiscount({ ...editingDiscount, auto_apply: e.target.checked })} /> تطبيق تلقائي</label>
                            <label className={chipCheckCls}><input type="checkbox" className="rounded" checked={Boolean(editingDiscount.is_active)} onChange={(e) => setEditingDiscount({ ...editingDiscount, is_active: e.target.checked })} /> نشط</label>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {activeFeeTypes.map((ft) => (
                                <label key={ft.id} className={chipCheckCls}>
                                    <input type="checkbox" className="rounded" checked={(editingDiscount.applicable_fee_type_ids || []).map(Number).includes(Number(ft.id))} onChange={() => setEditingDiscount({ ...editingDiscount, applicable_fee_type_ids: toggleRuleFeeType(editingDiscount.applicable_fee_type_ids, ft.id) })} />
                                    {ft.name}
                                </label>
                            ))}
                        </div>
                        <button type="submit" disabled={editSubmitting} className="w-full py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm disabled:opacity-50 transition-colors">{editSubmitting ? 'جارٍ الحفظ...' : 'حفظ التعديلات'}</button>
                    </form>
                </ModalShell>
            )}

            {editingDiscountPlan && (
                <ModalShell title="تعديل خطة التخفيضات" tone="indigo" maxWidth="max-w-lg" onClose={() => !editSubmitting && setEditingDiscountPlan(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); setEditSubmitting(true); router.put(route('finance.discount-plans.update', editingDiscountPlan.id), editingDiscountPlan, { preserveScroll: true, onFinish: () => setEditSubmitting(false), onSuccess: () => setEditingDiscountPlan(null) }); }} className="space-y-3.5">
                        {Object.keys(errors || {}).length > 0 && (
                            <div className="p-2.5 rounded-md bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-medium space-y-0.5">
                                {Object.values(errors).map((err, i) => <p key={i}>• {err}</p>)}
                            </div>
                        )}
                        <div><label className={labelCls}>اسم الخطة</label><input required value={editingDiscountPlan.name} onChange={(e) => setEditingDiscountPlan({ ...editingDiscountPlan, name: e.target.value })} className={inputCls} /></div>
                        <div className="grid grid-cols-2 gap-2.5">
                            <div><label className={labelCls}>سياسة التراكم</label><FinanceSelect value={editingDiscountPlan.stacking_policy} onChange={(e) => setEditingDiscountPlan({ ...editingDiscountPlan, stacking_policy: e.target.value })} className={inputCls}><option value="highest_only">الأعلى فقط</option><option value="additive">تراكمي جمعي</option><option value="compounded">تراكمي متتابع</option></FinanceSelect></div>
                            <div><label className={labelCls}>ميزانية الخطة</label><input type="number" step="0.01" value={editingDiscountPlan.budget_cap ?? ''} onChange={(e) => setEditingDiscountPlan({ ...editingDiscountPlan, budget_cap: e.target.value || null })} className={`${inputCls} tabular-nums`} /></div>
                        </div>
                        <div className="grid grid-cols-2 gap-2.5">
                            <div><label className={labelCls}>سقف الطالب %</label><input type="number" step="0.01" value={editingDiscountPlan.max_total_discount_percent ?? ''} onChange={(e) => setEditingDiscountPlan({ ...editingDiscountPlan, max_total_discount_percent: e.target.value || null })} className={`${inputCls} tabular-nums`} /></div>
                            <div><label className={labelCls}>سقف الطالب (مبلغ)</label><input type="number" step="0.01" value={editingDiscountPlan.max_total_discount_amount ?? ''} onChange={(e) => setEditingDiscountPlan({ ...editingDiscountPlan, max_total_discount_amount: e.target.value || null })} className={`${inputCls} tabular-nums`} /></div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {discountRules.filter((dr) => dr.is_active).map((dr) => {
                                const attached = (editingDiscountPlan.rules || []).find((r) => Number(r.discount_rule_id) === Number(dr.id));
                                return (
                                    <label key={dr.id} className={chipCheckCls}>
                                        <input type="checkbox" className="rounded text-indigo-600" checked={Boolean(attached)} onChange={() => togglePlanRule(editingDiscountPlan, setEditingDiscountPlan, dr.id)} />
                                        {dr.name}
                                    </label>
                                );
                            })}
                        </div>
                        <label className={chipCheckCls}><input type="checkbox" className="rounded text-indigo-600" checked={Boolean(editingDiscountPlan.is_default)} onChange={(e) => setEditingDiscountPlan({ ...editingDiscountPlan, is_default: e.target.checked })} /> خطة افتراضية</label>
                        <button type="submit" disabled={editSubmitting} className="w-full py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm disabled:opacity-50 transition-colors">{editSubmitting ? 'جارٍ الحفظ...' : 'حفظ التعديلات'}</button>
                    </form>
                </ModalShell>
            )}

            {confirmDelete && (
                <ModalShell
                    title={confirmDelete.title || 'تأكيد الحذف'}
                    tone="rose"
                    maxWidth="max-w-md"
                    onClose={() => !deleting && setConfirmDelete(null)}
                >
                    <div className="space-y-4">
                        <p className="text-sm text-slate-700 dark:text-slate-300 leading-relaxed">{confirmDelete.message}</p>
                        <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                            <button
                                type="button"
                                disabled={deleting}
                                onClick={() => setConfirmDelete(null)}
                                className="px-3.5 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                إلغاء
                            </button>
                            <button
                                type="button"
                                disabled={deleting}
                                onClick={executeConfirmedDelete}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold disabled:opacity-50"
                            >
                                {deleting && <RefreshCw size={13} className="animate-spin" />}
                                {deleting ? 'جارٍ الحذف...' : 'تأكيد الحذف'}
                            </button>
                        </div>
                    </div>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
